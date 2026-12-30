<?php
/**
 * Catatan setiap kali petugas menghubungi peminjam.
 *
 * Sengaja tidak ada fungsi ubah atau hapus. Kalau salah, tambah catatan baru (T-1).
 */

namespace Pikat\TindakLanjut;

use Pikat\Database;
use Pikat\Gagal;
use Pikat\Penerimaan;
use Pikat\Pinjaman;
use Pikat\Teks;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

const CARA = array( 'whatsapp', 'telepon', 'email', 'langsung' );

/** Yang dibatalkan tidak pernah benar-benar terjadi (T-2), dan yang disiapkan belum dibawa siapa pun. */
const BISA_DITINDAKLANJUTI = array( 'dipinjam', 'hilang', 'diterima', 'selesai' );

/** @param string $janji Isian datetime-local, boleh kosong. Tidak mengubah tenggat (T-4). */
function tambah( int $pinjaman_id, string $cara, string $hasil, string $janji ): void {
	if ( ! in_array( $cara, CARA, true ) ) {
		Gagal::lempar( __( 'Pilih lewat apa kamu menghubunginya.', 'pikat-inventaris' ) );
	}
	$data = array(
		'pinjaman_id'   => $pinjaman_id,
		'cara'          => $cara,
		'hasil'         => Teks\wajib( $hasil, __( 'Hasil', 'pikat-inventaris' ), 5000 ),
		'janji_kembali' => janji_sah( $janji ),
		'dibuat_oleh'   => get_current_user_id(),
	);

	Pinjaman\urus(
		$pinjaman_id,
		array( ...BISA_DITINDAKLANJUTI, 'dibatalkan' ),
		static function ( object $pinjaman ) use ( $data ): void {
			if ( 'dibatalkan' === $pinjaman->status ) {
				Gagal::lempar( __( 'Pinjaman ini sudah dibatalkan, jadi tidak perlu ditindaklanjuti.', 'pikat-inventaris' ) );
			}
			pastikan_bukan_kembaran( $data );
			$id = Database\sisip( 'tindak_lanjut', $data + array( 'dibuat_pada' => Waktu\sekarang() ) );
			// Hanya ID. Isi catatannya cukup tersimpan di satu tempat.
			Database\catat( 'tindak_lanjut', 'pinjaman', (int) $pinjaman->id, array( 'tindak_lanjut_id' => $id ) );
		}
	);
}

function janji_sah( string $isian ): ?string {
	if ( '' === $isian ) {
		return null;
	}
	$janji = Waktu\dari_form( $isian, __( 'Janji kembali', 'pikat-inventaris' ) );
	if ( $janji <= Waktu\sekarang() ) {
		Gagal::lempar( __( 'Janji kembali harus setelah waktu sekarang.', 'pikat-inventaris' ) );
	}
	return $janji;
}

/** Tombol yang tertekan dua kali akan meninggalkan catatan kembar yang tidak bisa dihapus. */
function pastikan_bukan_kembaran( array $data ): void {
	$akhir = riwayat( $data['pinjaman_id'] )[0] ?? null;
	if ( ! $akhir || strtotime( Waktu\sekarang() ) - strtotime( $akhir->dibuat_pada ) > MINUTE_IN_SECONDS ) {
		return;
	}
	foreach ( $data as $kolom => $nilai ) {
		if ( (string) $nilai !== (string) $akhir->$kolom ) {
			return;
		}
	}
	Gagal::lempar( __( 'Catatan yang sama baru saja disimpan. Lihat di Riwayat.', 'pikat-inventaris' ) );
}

/** Yang terbaru di atas. */
function riwayat( int $pinjaman_id ): array {
	global $wpdb;
	return $wpdb->get_results(
		$wpdb->prepare( 'SELECT * FROM %i WHERE pinjaman_id = %d ORDER BY id DESC', Database\tabel( 'tindak_lanjut' ), $pinjaman_id )
	);
}

/**
 * Catatan terakhir untuk banyak pinjaman, dengan satu kueri.
 *
 * @param int[] $pinjaman_id
 * @return array<int, object> ID pinjaman => catatan terakhirnya.
 */
function terakhir( array $pinjaman_id ): array {
	global $wpdb;
	if ( ! $pinjaman_id ) {
		return array();
	}
	$tempat = implode( ', ', array_fill( 0, count( $pinjaman_id ), '%d' ) );
	$baris  = $wpdb->get_results(
		// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- sebanyak $pinjaman_id.
		$wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $tempat hanya berisi %d.
			"SELECT * FROM %i WHERE id IN ( SELECT MAX(id) FROM %i WHERE pinjaman_id IN ( {$tempat} ) GROUP BY pinjaman_id )",
			Database\tabel( 'tindak_lanjut' ),
			Database\tabel( 'tindak_lanjut' ),
			...$pinjaman_id
		)
	);
	return array_column( $baris, null, 'pinjaman_id' );
}

/**
 * Hanya nama, unit, tenggat, dan kelengkapan yang kurang. Catatan petugas tidak
 * pernah ikut, karena pesan ini dibaca peminjamnya (T-6).
 */
function pesan_whatsapp( object $pinjaman, string $nama ): string {
	if ( in_array( $pinjaman->status, Penerimaan\BISA_DITERIMA, true ) ) {
		/* translators: 1: nama peminjam, 2: nomor unit, 3: tenggat. */
		return sprintf( __( 'Halo %1$s, %2$s yang kamu pinjam tenggatnya %3$s. Kapan bisa dikembalikan?', 'pikat-inventaris' ), $nama, $pinjaman->nomor, Waktu\tampil_lengkap( $pinjaman->tenggat ) );
	}
	$kurang = array_filter( Pinjaman\kelengkapan( (int) $pinjaman->id ), static fn( $b ) => 'belum_kembali' === $b->status );
	if ( $kurang ) {
		$daftar = implode( ', ', array_map( static fn( $b ) => sprintf( '%s (%d)', $b->nama, Penerimaan\sisa( $b ) ), $kurang ) );
		/* translators: 1: nama peminjam, 2: nomor unit, 3: daftar kelengkapan. */
		return sprintf( __( 'Halo %1$s, kelengkapan %2$s yang belum kembali: %3$s. Kapan bisa dikembalikan?', 'pikat-inventaris' ), $nama, $pinjaman->nomor, $daftar );
	}
	/* translators: 1: nama peminjam, 2: nomor unit. */
	return sprintf( __( 'Halo %1$s, ini tentang %2$s yang kamu pinjam.', 'pikat-inventaris' ), $nama, $pinjaman->nomor );
}

/** rawurlencode() membuat tanda & dan # di nama tidak memotong tautannya. */
function tautan_whatsapp( string $nomor, string $pesan ): string {
	return 'https://wa.me/' . $nomor . '?text=' . rawurlencode( $pesan );
}

function nama_cara( string $kode ): string {
	return array(
		'whatsapp' => __( 'WhatsApp', 'pikat-inventaris' ),
		'telepon'  => __( 'Telepon', 'pikat-inventaris' ),
		'email'    => __( 'Email', 'pikat-inventaris' ),
		'langsung' => __( 'Langsung', 'pikat-inventaris' ),
	)[ $kode ];
}
