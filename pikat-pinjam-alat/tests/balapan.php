<?php
/**
 * Enam orang berebut pada saat yang sama: menyerahkan unit yang sama (A-10), menyetujui
 * unit yang sama (J-8), dan melewati batas per orang dengan pengajuan bersamaan (J-5).
 *
 * Jalankan dari folder plugin-pikat:
 * docker compose run --rm cli wp eval-file wp-content/plugins/pikat-pinjam-alat/tests/balapan.php
 *
 * Dipisah dari jalankan.php karena satu proses PHP tidak bisa berebut dengan
 * dirinya sendiri. Setiap petugas adalah proses wp tersendiri. Tabelnya
 * berawalan tes_balapan_pikat_, jadi data asli tidak tersentuh.
 */

namespace Pikat\Tes\Balapan;

use Pikat\Database;
use Pikat\Jenis;
use Pikat\Gagal;
use Pikat\Peminjam;
use Pikat\Pengajuan;
use Pikat\Pinjaman;
use Pikat\Tempat;
use Pikat\Unit;

defined( 'ABSPATH' ) || exit;
defined( 'WP_CLI' ) || exit;

const PREFIX  = 'tes_balapan_';
const PETUGAS = 6;
const RONDE   = 5;

/**
 * Setiap lomba diulang RONDE kali. Hasilnya harus: satu berhasil, sisanya ditolak
 * dengan potongan pesan ini.
 */
const LOMBA = array(
	'serahkan' => 'baru saja dipinjam orang lain',
	'setujui'  => 'sudah disiapkan untuk pengajuan lain',
	'ajukan'   => 'paling banyak 1 per orang',
);

function tenggat(): string {
	return ( new \DateTimeImmutable( '+1 day', wp_timezone() ) )->format( 'Y-m-d\TH:i' );
}

/** Enam petugas menyerahkan unit yang sama (A-10). */
function serahkan( int $ronde ): void {
	Pinjaman\serahkan(
		array(
			'unit_id'           => $ronde,
			'peminjam_id'       => 0,
			'peminjam'          => array( 'nama' => 'Peminjam Contoh' ),
			'nama_dikonfirmasi' => 'Peminjam Contoh',
			'keperluan'         => '',
			'tenggat'           => tenggat(),
			'kelengkapan'       => array_map( 'intval', array_column( Unit\kelengkapan( $ronde ), 'jumlah', 'id' ) ),
		)
	);
}

/** Enam petugas menyetujui enam pengajuan berbeda dengan unit yang sama (J-8). */
function setujui( int $ronde, int $ke ): void {
	Pengajuan\setujui( ( $ronde - 1 ) * PETUGAS + $ke, array( RONDE + $ronde ), tenggat() );
}

/** Satu peminjam mengirim enam pengajuan, padahal batasnya satu unit (J-5). */
function ajukan( int $ronde ): void {
	Pengajuan\ajukan(
		PETUGAS + $ronde,
		array(
			'jumlah'    => array( 3 => 1 ),
			'keperluan' => 'Balapan',
			'tenggat'   => tenggat(),
		)
	);
}

/** Semua petugas mulai di saat yang sama untuk setiap ronde. */
function jadi_petugas( float $mulai, int $ke ): void {
	$giliran = 0;
	foreach ( array_keys( LOMBA ) as $lomba ) {
		for ( $ronde = 1; $ronde <= RONDE; $ronde++ ) {
			++$giliran;
			while ( microtime( true ) < $mulai + $giliran * 0.4 ) {
				usleep( 200 );
			}
			try {
				( __NAMESPACE__ . '\\' . $lomba )( $ronde, $ke );
				echo "$lomba|BERHASIL\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			} catch ( Gagal $e ) {
				echo "$lomba|" . $e->getMessage() . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}
	}
}

function hapus_tabel(): void {
	global $wpdb;
	foreach ( $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( PREFIX . 'pikat_' ) . '%' ) ) as $tabel ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE %i', $tabel ) );
	}
}

/** @return string[] Satu baris jawaban untuk setiap percobaan. */
function balapkan(): array {
	// Cukup lama supaya semua proses sempat memuat WordPress sebelum aba-aba.
	$mulai  = microtime( true ) + 8;
	$proses = array();
	for ( $ke = 1; $ke <= PETUGAS; $ke++ ) {
		$pipa     = array();
		$jalan    = proc_open( array( 'wp', 'eval-file', __FILE__, 'petugas', (string) $mulai, (string) $ke ), array( 1 => array( 'pipe', 'w' ) ), $pipa );
		$proses[] = array( $jalan, $pipa[1] );
	}
	$jawaban = array();
	foreach ( $proses as list( $jalan, $keluaran ) ) {
		$jawaban = array_merge( $jawaban, array_filter( explode( "\n", (string) stream_get_contents( $keluaran ) ) ) );
		proc_close( $jalan );
	}
	return $jawaban;
}

function jumlah( string $tabel ): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Database\tabel( $tabel ) ) );
}

/** Tabelnya baru dibuat, jadi ID-nya selalu mulai dari 1 dan berurutan. */
function siapkan(): void {
	$tempat = Tempat\simpan( 0, 'Jurusan' );
	foreach ( array( 'Router' => 5, 'Laptop' => 5, 'Kabel' => 1 ) as $nama => $batas ) {
		$jenis = Jenis\simpan(
			0,
			array(
				'nama'           => $nama,
				'kategori_id'    => 0,
				'merek'          => '',
				'spesifikasi'    => '',
				'izin'           => 'semua',
				'maks_per_orang' => (string) $batas,
				'kelengkapan'    => array(),
			)
		);
		Unit\tambah_banyak(
			array(
				'nomor'          => $nama . '-01',
				'jenis_id'       => $jenis,
				'tempat_asal_id' => $tempat,
				'catatan'        => '',
				'kelengkapan'    => array( array( 'nama' => 'Adaptor', 'jumlah' => 1 ) ),
			),
			RONDE
		);
	}
	for ( $i = 1; $i <= PETUGAS + RONDE; $i++ ) {
		Peminjam\tambah( array( 'nama' => 'Contoh ' . $i ) );
	}
	for ( $i = 0; $i < RONDE * PETUGAS; $i++ ) {
		Pengajuan\ajukan(
			$i % PETUGAS + 1,
			array(
				'jumlah'    => array( 2 => 1 ),
				'keperluan' => 'Balapan',
				'tenggat'   => tenggat(),
			)
		);
	}
}

function pimpin(): void {
	hapus_tabel();
	register_shutdown_function( __NAMESPACE__ . '\\hapus_tabel' );
	Database\buat_tabel();
	siapkan();
	$semula  = array_map( __NAMESPACE__ . '\\jumlah', array( 'peminjam', 'pengajuan' ) );
	$jawaban = balapkan();

	$beres = true;
	foreach ( LOMBA as $lomba => $pesan ) {
		$milik    = array_filter( $jawaban, static fn( $j ) => str_starts_with( $j, $lomba . '|' ) );
		$berhasil = count( array_keys( $milik, $lomba . '|BERHASIL', true ) );
		$kalah    = count( array_filter( $milik, static fn( $j ) => str_contains( $j, $pesan ) ) );
		\WP_CLI::log( sprintf( '%s: %d orang, %d ronde, %d berhasil, %d ditolak dengan pesan yang jelas', $lomba, PETUGAS, RONDE, $berhasil, $kalah ) );
		if ( array( RONDE, RONDE * ( PETUGAS - 1 ) ) !== array( $berhasil, $kalah ) ) {
			$beres = false;
			\WP_CLI::log( implode( "\n", array_unique( $milik ) ) );
		}
	}
	// Yang kalah tidak boleh meninggalkan apa pun.
	$nyata   = array_map( __NAMESPACE__ . '\\jumlah', array( 'pinjaman', 'kelengkapan_pinjaman', 'peminjam', 'pengajuan', 'pengajuan_isi' ) );
	$harapan = array( RONDE * 2, RONDE, $semula[0] + RONDE, $semula[1] + RONDE, $semula[1] + RONDE );
	if ( ! $beres || $harapan !== $nyata ) {
		\WP_CLI::error( 'Jumlah barisnya harusnya ' . implode( ', ', $harapan ) . '. Ternyata ' . implode( ', ', $nyata ) . '.' );
	}
	\WP_CLI::success( 'Setiap unit hanya keluar atau disiapkan sekali, dan batas per orang tidak terlewati.' );
}

$GLOBALS['wpdb']->prefix = PREFIX;
$GLOBALS['wpdb']->suppress_errors( true );
wp_set_current_user( (int) get_users( array( 'role' => 'administrator', 'fields' => 'ID', 'number' => 1 ) )[0] );

if ( 'petugas' === ( $args[0] ?? '' ) ) {
	jadi_petugas( (float) $args[1], (int) $args[2] );
} else {
	pimpin();
}
