<?php
/**
 * Pemeriksa tenggat: mengirim pengingat dan pemberitahuan terlambat.
 *
 * Dijalankan WP-Cron, yang hanya bergerak saat ada yang membuka situs. Jadi emailnya bisa
 * telat, sedangkan status Terlambat tidak, karena selalu dihitung (N-4).
 */

namespace Pikat\Pemeriksa;

use Pikat\Database;
use Pikat\Email;
use Pikat\Gagal;
use Pikat\Pengaturan;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

const HOOK = 'pikat_periksa_tenggat';

/** Supaya satu permintaan tidak habis waktunya untuk mengirim email. Sisanya jam berikutnya. */
const SEKALI_JALAN = 50;

/** Dipasang di init, karena hook aktivasi tidak berjalan saat plugin diperbarui. */
function jadwalkan(): void {
	if ( ! wp_next_scheduled( HOOK ) ) {
		wp_schedule_event( time(), 'hourly', HOOK );
	}
}

function lepas_jadwal(): void {
	wp_clear_scheduled_hook( HOOK );
}

function jalankan(): void {
	// Sebelum pembaruan strukturnya selesai, yang sudah lama terlambat belum ditandai dan akan dikirimi semua.
	// Kalau strukturnya lebih baru dari kode ini, arti kolomnya bisa sudah berubah (U-6).
	if ( Database\VERSI !== get_option( 'pikat_versi_db' ) ) {
		return;
	}
	$sekarang = Waktu\sekarang();
	hapus_impor_lama( $sekarang );
	$telat    = perlu_dikirimi( 'ditegur_untuk', '1970-01-01 00:00:00', $sekarang, SEKALI_JALAN );
	kabari( $telat, 'ditegur_untuk', 'Pikat\\Email\\terlambat' );

	$jarak = Pengaturan\nilai( 'pikat_ingatkan_jam' );
	$sisa  = SEKALI_JALAN - count( $telat );
	if ( $jarak > 0 && $sisa > 0 ) {
		kabari( perlu_dikirimi( 'diingatkan_untuk', $sekarang, Waktu\geser( $sekarang, $jarak ), $sisa ), 'diingatkan_untuk', 'Pikat\\Email\\pengingat' );
	}
}

/** Pratinjau impor yang ditinggalkan bisa berisi nomor WhatsApp, jadi tidak disimpan lebih dari sehari. */
function hapus_impor_lama( string $sekarang ): void {
	global $wpdb;
	try {
		Database\tulis( static fn() => $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE dibuat_pada < %s', Database\tabel( 'impor' ), Waktu\geser( $sekarang, -24 ) ) ) );
	} catch ( Gagal $e ) {
		// Dicoba lagi jam berikutnya. Email tenggatnya tetap harus jalan.
		return;
	}
}

/**
 * Diklaim dulu, baru dikirim (N-3). Selama email dimatikan tetap diklaim, supaya
 * menyalakannya lagi tidak mengirimi semua yang sudah lama lewat.
 */
function kabari( array $daftar, string $kolom, callable $kirim ): void {
	foreach ( $daftar as $pinjaman ) {
		if ( klaim( $kolom, (int) $pinjaman->id, $pinjaman->tenggat ) ) {
			$kirim( $pinjaman );
		}
	}
}

/**
 * Pinjaman yang tenggatnya lebih dari $dari sampai $sampai dan belum dikirimi untuk tenggat itu.
 *
 * Yang tidak punya email disaring di sini, supaya tidak menghabiskan jatah setiap jam. Yang
 * tambah waktunya masih menunggu ditunda kalau tenggatnya sudah lewat, karena belum tentu terlambat (W-2).
 */
function perlu_dikirimi( string $kolom, string $dari, string $sampai, int $batas ): array {
	global $wpdb;
	return $wpdb->get_results(
		$wpdb->prepare(
			"SELECT p.id, p.tenggat, u.nomor, u.nama AS nama_unit, t.nama AS tempat_asal, o.email, o.user_id
			FROM %i p
			JOIN %i u ON u.id = p.unit_id
			LEFT JOIN %i t ON t.id = u.tempat_asal_id
			JOIN %i o ON o.id = p.peminjam_id
			LEFT JOIN %i a ON a.ID = o.user_id
			LEFT JOIN %i w ON w.kunci_pinjaman_id = p.id
			WHERE p.status = 'dipinjam' AND p.tenggat > %s AND p.tenggat <= %s AND NOT ( p.%i <=> p.tenggat )
				AND ( o.email <> '' OR a.user_email <> '' ) AND ( w.id IS NULL OR p.tenggat > %s )
			ORDER BY p.tenggat, p.id LIMIT %d",
			Database\tabel( 'pinjaman' ),
			Database\tabel( 'unit' ),
			Database\tabel( 'tempat' ),
			Database\tabel( 'peminjam' ),
			$wpdb->users,
			Database\tabel( 'tambah_waktu' ),
			$dari,
			$sampai,
			$kolom,
			Waktu\sekarang(),
			$batas
		)
	);
}

/**
 * Dua pemeriksa bisa membaca pinjaman yang sama, tapi hanya satu yang berhasil mengubah
 * barisnya, dan hanya dia yang mengirim. <=> dipakai karena <> terhadap NULL hasilnya NULL.
 *
 * @param string $kolom diingatkan_untuk atau ditegur_untuk.
 */
function klaim( string $kolom, int $id, string $tenggat ): bool {
	global $wpdb;
	try {
		return 1 === Database\tulis(
			static fn() => $wpdb->query( $wpdb->prepare( "UPDATE %i SET %i = tenggat WHERE id = %d AND status = 'dipinjam' AND tenggat = %s AND NOT ( %i <=> tenggat )", Database\tabel( 'pinjaman' ), $kolom, $id, $tenggat, $kolom ) )
		);
	} catch ( Gagal $e ) {
		// Belum diklaim, jadi dicoba lagi jam berikutnya.
		return false;
	}
}

/**
 * Ikut disimpan setiap kali tenggat ditetapkan. Pinjaman 3 jam sudah berada di dalam jarak
 * pengingat sejak diserahkan, jadi mengingatkannya sesaat kemudian tidak ada gunanya.
 *
 * @return array Kolom tambahan untuk tabel pinjaman.
 */
function tandai_pendek( string $tenggat ): array {
	return $tenggat <= Waktu\geser( Waktu\sekarang(), Pengaturan\nilai( 'pikat_ingatkan_jam' ) ) ? array( 'diingatkan_untuk' => $tenggat ) : array();
}
