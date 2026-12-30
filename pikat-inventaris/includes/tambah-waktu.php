<?php
/**
 * Permintaan tambah waktu dari peminjam. Tenggat lama berlaku sampai petugas menyetujuinya (W-2).
 */

namespace Pikat\TambahWaktu;

use Pikat\Database;
use Pikat\Email;
use Pikat\Gagal;
use Pikat\Pemeriksa;
use Pikat\Pinjaman;
use Pikat\Teks;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

const PILIH = 'SELECT w.*, p.peminjam_id, p.peminjam_nama, p.tenggat, p.status AS status_pinjaman, u.nomor, u.nama AS nama_unit, u.jenis_id, orang.kelompok AS peminjam_kelompok
	FROM %i w JOIN %i p ON p.id = w.pinjaman_id JOIN %i u ON u.id = p.unit_id LEFT JOIN %i orang ON orang.id = p.peminjam_id ';

/** @return string[] Nama tabel untuk PILIH, menurut urutannya. */
function tabel_pilih(): array {
	return array_map( 'Pikat\\Database\\tabel', array( 'tambah_waktu', 'pinjaman', 'unit', 'peminjam' ) );
}

/**
 * @param int    $peminjam_id Selalu dari akun yang login, tidak pernah dari form.
 * @param string $tenggat     Isian datetime-local.
 * @return int ID permintaan.
 */
function minta( int $pinjaman_id, int $peminjam_id, string $tenggat, string $alasan ): int {
	// Kepemilikan dicek paling awal, supaya pesan apa pun sesudahnya tidak memberi tahu
	// bahwa pinjaman orang lain itu ada (J-3).
	if ( ! milik( $pinjaman_id, $peminjam_id ) ) {
		Gagal::lempar( __( 'Pinjaman tidak ditemukan.', 'pikat-inventaris' ) );
	}
	$tenggat = Pinjaman\tenggat_sah( $tenggat );
	$alasan  = Teks\wajib( $alasan, __( 'Alasan', 'pikat-inventaris' ), 255 );

	$id = Pinjaman\urus(
		$pinjaman_id,
		array( 'disiapkan', 'dipinjam', 'hilang', 'diterima', 'selesai', 'dibatalkan' ),
		static function ( object $pinjaman ) use ( $tenggat, $alasan ): int {
			$halangan = halangan( $pinjaman );
			if ( '' !== $halangan ) {
				Gagal::lempar( $halangan );
			}
			pastikan_lebih_lama( $tenggat, $pinjaman );
			$id = Database\sisip(
				'tambah_waktu',
				array(
					'pinjaman_id'       => $pinjaman->id,
					// Kunci unik: selama terisi, database menolak permintaan kedua (W-1).
					'kunci_pinjaman_id' => $pinjaman->id,
					'tenggat_lama'      => $pinjaman->tenggat,
					'tenggat_diminta'   => $tenggat,
					'alasan'            => $alasan,
					'dibuat_pada'       => Waktu\sekarang(),
				),
				__( 'Permintaanmu sebelumnya masih menunggu jawaban petugas.', 'pikat-inventaris' )
			);
			Database\catat( 'minta_waktu', 'tambah_waktu', $id, array( 'pinjaman_id' => (int) $pinjaman->id ) );
			return $id;
		}
	);
	Email\waktu_diminta( $id );
	return $id;
}

/** Pinjaman ini kalau memang milik orangnya. */
function milik( int $pinjaman_id, int $peminjam_id ): ?object {
	$pinjaman = Pinjaman\ambil( $pinjaman_id );
	return $pinjaman && null !== $pinjaman->peminjam_id && (int) $pinjaman->peminjam_id === $peminjam_id ? $pinjaman : null;
}

/** Kenapa pinjaman ini tidak bisa dimintakan tambah waktu. Kosong kalau bisa. */
function halangan( object $pinjaman ): string {
	if ( 'dipinjam' !== $pinjaman->status ) {
		return __( 'Unit ini tidak sedang dipinjam, jadi tenggatnya tidak bisa ditambah.', 'pikat-inventaris' );
	}
	if ( $pinjaman->tenggat <= Waktu\sekarang() ) {
		return __( 'Tenggatnya sudah lewat. Kembalikan unitnya, atau hubungi petugas.', 'pikat-inventaris' );
	}
	return '';
}

function pastikan_lebih_lama( string $tenggat, object $pinjaman ): void {
	if ( $tenggat <= $pinjaman->tenggat ) {
		/* translators: %s: tenggat yang berlaku sekarang. */
		Gagal::lempar( sprintf( __( 'Tenggat baru harus setelah tenggat sekarang, %s.', 'pikat-inventaris' ), Waktu\tampil_kalimat( $pinjaman->tenggat ) ) );
	}
}

/** Boleh memberi waktu yang berbeda dari yang diminta (W-3). */
function setujui( int $id, string $tenggat ): void {
	$tenggat = Pinjaman\tenggat_sah( $tenggat );
	putuskan(
		$id,
		static function ( object $pinjaman ) use ( $id, $tenggat ): array {
			pastikan_lebih_lama( $tenggat, $pinjaman );
			Database\perbarui( 'pinjaman', array( 'tenggat' => $tenggat ) + Pemeriksa\tandai_pendek( $tenggat ), array( 'id' => $pinjaman->id ) );
			Database\catat(
				'setujui_waktu',
				'tambah_waktu',
				$id,
				array(
					'pinjaman_id' => (int) $pinjaman->id,
					'dari'        => $pinjaman->tenggat,
					'ke'          => $tenggat,
				)
			);
			return array(
				'status'            => 'disetujui',
				'tenggat_diberikan' => $tenggat,
			);
		}
	);
}

function tolak( int $id, string $jawaban ): void {
	$jawaban = Teks\wajib( $jawaban, __( 'Alasan', 'pikat-inventaris' ), 255 );
	putuskan(
		$id,
		static function ( object $pinjaman ) use ( $id, $jawaban ): array {
			Database\catat( 'tolak_waktu', 'tambah_waktu', $id, array( 'pinjaman_id' => (int) $pinjaman->id ) );
			return array(
				'status'  => 'ditolak',
				'jawaban' => $jawaban,
			);
		}
	);
}

/** @param callable $kerja Menerima baris pinjaman terbaru, mengembalikan isi keputusannya. */
function putuskan( int $id, callable $kerja ): void {
	$awal = ambil( $id );
	if ( ! $awal ) {
		Gagal::lempar( pesan_tidak_ditemukan() );
	}
	if ( 'menunggu' !== $awal->status ) {
		Gagal::lempar( pesan_sudah_diputuskan() );
	}
	Pinjaman\urus(
		(int) $awal->pinjaman_id,
		'dipinjam',
		static function ( object $pinjaman ) use ( $id, $kerja ): void {
			// Dicek lagi setelah terkunci, karena petugas lain bisa saja baru memutuskannya.
			if ( 'menunggu' !== Database\kunci_baris( 'tambah_waktu', $id, pesan_tidak_ditemukan() )->status ) {
				Gagal::lempar( pesan_sudah_diputuskan() );
			}
			tutup( $id, $kerja( $pinjaman ) );
		}
	);
	Email\waktu_diputuskan( $id );
}

/**
 * Dipanggil di dalam transaksi yang sudah mengunci pinjamannya, setiap kali pinjaman itu
 * diurus dengan cara lain. Tanpa ini permintaannya menggantung di Meja selamanya (W-9).
 */
function gugurkan( int $pinjaman_id ): void {
	global $wpdb;
	$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE kunci_pinjaman_id = %d', Database\tabel( 'tambah_waktu' ), $pinjaman_id ) );
	if ( $id ) {
		tutup( $id, array( 'status' => 'gugur' ) );
		Database\catat( 'gugur_waktu', 'tambah_waktu', $id, array( 'pinjaman_id' => $pinjaman_id ) );
	}
}

function tutup( int $id, array $data ): void {
	Database\perbarui(
		'tambah_waktu',
		$data + array(
			'kunci_pinjaman_id' => null,
			'diputus_pada'      => Waktu\sekarang(),
			'diputus_oleh'      => get_current_user_id(),
		),
		array( 'id' => $id )
	);
}

/** Beserta unit dan nama peminjamnya. */
function ambil( int $id ): ?object {
	global $wpdb;
	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- PILIH teks tetap dari berkas ini, isiannya lewat placeholder.
	return $wpdb->get_row( $wpdb->prepare( PILIH . 'WHERE w.id = %d', ...array( ...tabel_pilih(), $id ) ) );
}

/** Semua yang menunggu keputusan, terlama lebih dulu. */
function menunggu(): array {
	global $wpdb;
	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- PILIH teks tetap dari berkas ini, dan placeholdernya ada di sana.
	return $wpdb->get_results( $wpdb->prepare( PILIH . "WHERE w.status = 'menunggu' ORDER BY w.dibuat_pada, w.id", ...tabel_pilih() ) );
}

function jumlah_menunggu(): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'menunggu'", Database\tabel( 'tambah_waktu' ) ) );
}

/** @param object[] $daftar Hasil menunggu(). */
function cari( array $daftar, string $kata ): array {
	return '' === $kata ? $daftar : array_filter( $daftar, static fn( $w ) => false !== mb_stripos( $w->nomor . "\n" . $w->nama_unit . "\n" . $w->peminjam_nama, $kata ) );
}

/**
 * Permintaan terakhir untuk setiap pinjaman satu orang, dengan satu kueri.
 *
 * @return array<int, object> ID pinjaman => permintaannya.
 */
function terakhir_milik( int $peminjam_id ): array {
	global $wpdb;
	return array_column(
		$wpdb->get_results(
			$wpdb->prepare(
				'SELECT w.* FROM %i w JOIN %i p ON p.id = w.pinjaman_id WHERE p.peminjam_id = %d ORDER BY w.id',
				Database\tabel( 'tambah_waktu' ),
				Database\tabel( 'pinjaman' ),
				$peminjam_id
			)
		),
		null,
		'pinjaman_id'
	);
}

/** Yang masih menunggu untuk satu pinjaman. */
function menunggu_untuk( int $pinjaman_id ): ?object {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE kunci_pinjaman_id = %d', Database\tabel( 'tambah_waktu' ), $pinjaman_id ) );
}

function nama_status( string $kode ): string {
	return array(
		'menunggu'  => __( 'Menunggu keputusan', 'pikat-inventaris' ),
		'disetujui' => __( 'Disetujui', 'pikat-inventaris' ),
		'ditolak'   => __( 'Ditolak', 'pikat-inventaris' ),
		'gugur'     => __( 'Tidak berlaku lagi, karena pinjamannya sudah diurus dengan cara lain', 'pikat-inventaris' ),
	)[ $kode ] ?? $kode;
}

function pesan_tidak_ditemukan(): string {
	return __( 'Permintaan tambah waktu tidak ditemukan.', 'pikat-inventaris' );
}

function pesan_sudah_diputuskan(): string {
	return __( 'Permintaan ini sudah diputuskan atau tidak berlaku lagi. Lihat keadaan terbarunya di bawah.', 'pikat-inventaris' );
}
