<?php
/**
 * Pengajuan dari peminjam: meminta beberapa jenis barang, lalu menunggu keputusan petugas.
 */

namespace Pikat\Pengajuan;

use Pikat\Database;
use Pikat\Gagal;
use Pikat\Jenis;
use Pikat\Peminjam;
use Pikat\Pinjaman;
use Pikat\Teks;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

/** Untuk semua golongan (J-5). */
const UNIT_SEKALIGUS = 20;

/** Pinjaman yang masih memakai jatah peminjamnya (J-5). Yang sudah diterima tidak lagi dipegang. */
const MASIH_DIPEGANG = array( 'disiapkan', 'dipinjam', 'hilang' );

/**
 * @param int   $peminjam_id Selalu dari akun yang login, tidak pernah dari form.
 * @param array $isian       jumlah (ID jenis => jumlah), keperluan, tenggat.
 * @return int ID pengajuan.
 */
function ajukan( int $peminjam_id, array $isian ): int {
	$jumlah = array_filter( $isian['jumlah'], static fn( int $n ) => $n > 0 );
	if ( ! $jumlah ) {
		throw new Gagal( __( 'Pilih barangnya dulu, minimal satu.', 'pikat-pinjam-alat' ) );
	}
	if ( array_sum( $jumlah ) > UNIT_SEKALIGUS ) {
		/* translators: %d: jumlah unit terbanyak. */
		throw new Gagal( sprintf( __( 'Satu pengajuan paling banyak %d unit.', 'pikat-pinjam-alat' ), UNIT_SEKALIGUS ) );
	}
	$data = array(
		'keperluan'       => Teks\wajib( $isian['keperluan'], __( 'Keperluan', 'pikat-pinjam-alat' ), 255 ),
		'tenggat_diminta' => Pinjaman\tenggat_sah( $isian['tenggat'] ),
	);

	return Database\transaksi(
		static function () use ( $peminjam_id, $jumlah, $data ): int {
			// Dikunci dulu baru dihitung, supaya dua pengajuan bersamaan tidak sama-sama lolos batas (J-5).
			$orang    = Peminjam\kunci_aktif( $peminjam_id );
			$dipegang = dipegang( $peminjam_id );
			$id       = Database\sisip( 'pengajuan', $data + array( 'peminjam_id' => $peminjam_id, 'dibuat_pada' => Waktu\sekarang() ) );
			foreach ( $jumlah as $jenis_id => $diminta ) {
				$jenis = Jenis\ambil( $jenis_id );
				// Yang tidak ada dan yang ditutup dijawab sama, supaya daftar barang tertutup tidak bocor.
				if ( ! $jenis || ! Jenis\boleh_diajukan( $jenis, $orang->golongan ) ) {
					throw new Gagal( __( 'Ada barang yang tidak bisa diajukan. Pilih lagi dari daftar Barang.', 'pikat-pinjam-alat' ) );
				}
				if ( 'khusus' !== $orang->golongan ) {
					periksa_batas( $jenis, $diminta, $dipegang[ $jenis_id ] ?? 0 );
				}
				Database\sisip(
					'pengajuan_isi',
					array(
						'pengajuan_id'   => $id,
						'jenis_id'       => $jenis_id,
						'nama_jenis'     => $jenis->nama,
						'jumlah_diminta' => $diminta,
					)
				);
			}
			Database\catat( 'ajukan', 'pengajuan', $id );
			return $id;
		}
	);
}

function periksa_batas( object $jenis, int $diminta, int $dipegang ): void {
	$batas = Jenis\batas_orang( $jenis );
	if ( $diminta + $dipegang <= $batas ) {
		return;
	}
	if ( 0 === $dipegang ) {
		/* translators: 1: nama jenis, 2: jumlah unit. */
		throw new Gagal( sprintf( __( '%1$s paling banyak %2$d per orang.', 'pikat-pinjam-alat' ), $jenis->nama, $batas ) );
	}
	$sisa = max( 0, $batas - $dipegang );
	throw new Gagal(
		$sisa
			/* translators: 1: nama jenis, 2: batas, 3: jumlah yang dipegang, 4: sisa. */
			? sprintf( __( '%1$s paling banyak %2$d per orang. Kamu sudah mengajukan atau membawa %3$d, jadi paling banyak %4$d lagi.', 'pikat-pinjam-alat' ), $jenis->nama, $batas, $dipegang, $sisa )
			/* translators: 1: nama jenis, 2: batas, 3: jumlah yang dipegang. */
			: sprintf( __( '%1$s paling banyak %2$d per orang, dan kamu sudah mengajukan atau membawa %3$d.', 'pikat-pinjam-alat' ), $jenis->nama, $batas, $dipegang )
	);
}

/** @return array<int, int> ID jenis => jumlah yang sedang diminta atau dipegang orang ini. */
function dipegang( int $peminjam_id ): array {
	global $wpdb;
	$status = implode( ', ', array_fill( 0, count( MASIH_DIPEGANG ), '%s' ) );
	$baris  = $wpdb->get_results(
		$wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $status hanya berisi %s.
			"SELECT jenis_id, SUM( jumlah ) AS jumlah FROM (
				SELECT i.jenis_id, i.jumlah_diminta AS jumlah FROM %i i JOIN %i a ON a.id = i.pengajuan_id
					WHERE a.peminjam_id = %d AND a.status = 'menunggu'
				UNION ALL
				SELECT u.jenis_id, 1 FROM %i p JOIN %i u ON u.id = p.unit_id
					WHERE p.peminjam_id = %d AND p.status IN ( {$status} )
			) semua GROUP BY jenis_id",
			Database\tabel( 'pengajuan_isi' ),
			Database\tabel( 'pengajuan' ),
			$peminjam_id,
			Database\tabel( 'pinjaman' ),
			Database\tabel( 'unit' ),
			$peminjam_id,
			...MASIH_DIPEGANG
		)
	);
	return array_map( 'intval', array_column( $baris, 'jumlah', 'jenis_id' ) );
}

/** Selama belum diputuskan (J-6). */
function batalkan( int $id, int $peminjam_id ): void {
	Database\transaksi(
		static function () use ( $id, $peminjam_id ): void {
			$pengajuan = Database\kunci_baris( 'pengajuan', $id, pesan_tidak_ditemukan() );
			// Jawabannya sama dengan ID yang tidak ada, supaya keberadaan pengajuan orang lain tidak bocor (J-3).
			if ( (int) $pengajuan->peminjam_id !== $peminjam_id ) {
				throw new Gagal( pesan_tidak_ditemukan() );
			}
			putuskan( $pengajuan, 'dibatalkan' );
			Database\catat( 'batalkan', 'pengajuan', $id );
		}
	);
}

/** Dipanggil di dalam transaksi, setelah barisnya dikunci. */
function putuskan( object $pengajuan, string $ke, array $data = array() ): void {
	if ( 'menunggu' !== $pengajuan->status ) {
		throw new Gagal( __( 'Pengajuan ini sudah diputuskan atau dibatalkan. Lihat keadaan terbarunya di bawah.', 'pikat-pinjam-alat' ) );
	}
	Database\perbarui(
		'pengajuan',
		array(
			'status'       => $ke,
			'diputus_pada' => Waktu\sekarang(),
			'diputus_oleh' => get_current_user_id(),
		) + $data,
		array( 'id' => $pengajuan->id )
	);
}

/** Milik satu orang, yang terbaru di atas, beserta isinya. */
function milik( int $peminjam_id ): array {
	global $wpdb;
	return dengan_isi(
		$wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE peminjam_id = %d ORDER BY id DESC', Database\tabel( 'pengajuan' ), $peminjam_id ) )
	);
}

/** Isinya diambil dengan satu kueri untuk semua pengajuan. */
function dengan_isi( array $daftar ): array {
	global $wpdb;
	if ( ! $daftar ) {
		return array();
	}
	$id    = array_map( 'intval', array_column( $daftar, 'id' ) );
	$tanda = implode( ', ', array_fill( 0, count( $id ), '%d' ) );
	$isi   = array();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $tanda hanya berisi %d.
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE pengajuan_id IN ( {$tanda} ) ORDER BY id", Database\tabel( 'pengajuan_isi' ), ...$id ) ) as $baris ) {
		$isi[ (int) $baris->pengajuan_id ][] = $baris;
	}
	foreach ( $daftar as $pengajuan ) {
		$pengajuan->isi = $isi[ (int) $pengajuan->id ] ?? array();
	}
	return $daftar;
}

function jumlah_menunggu( int $peminjam_id ): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE peminjam_id = %d AND status = 'menunggu'", Database\tabel( 'pengajuan' ), $peminjam_id ) );
}

/** Misalnya "2 Router, 1 Laptop". */
function ringkas_isi( array $isi, string $kolom = 'jumlah_diminta' ): string {
	return implode( ', ', array_map( static fn( $b ) => $b->$kolom . ' ' . $b->nama_jenis, $isi ) );
}

function pesan_tidak_ditemukan(): string {
	return __( 'Pengajuan tidak ditemukan.', 'pikat-pinjam-alat' );
}
