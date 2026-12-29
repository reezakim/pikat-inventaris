<?php
/**
 * Enam petugas berebut unit yang sama pada saat yang sama (A-10).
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
use Pikat\Pinjaman;
use Pikat\Tempat;
use Pikat\Unit;

defined( 'ABSPATH' ) || exit;
defined( 'WP_CLI' ) || exit;

const PREFIX  = 'tes_balapan_';
const PETUGAS = 6;
const RONDE   = 5;

/** Semua petugas mulai di detik yang sama untuk setiap unit. */
function jadi_petugas( float $mulai ): void {
	for ( $unit_id = 1; $unit_id <= RONDE; $unit_id++ ) {
		$isian = array(
			'unit_id'           => $unit_id,
			'peminjam_id'       => 0,
			'peminjam'          => array( 'nama' => 'Peminjam Contoh' ),
			'nama_dikonfirmasi' => 'Peminjam Contoh',
			'keperluan'         => '',
			'tenggat'           => ( new \DateTimeImmutable( '+1 day', wp_timezone() ) )->format( 'Y-m-d\TH:i' ),
			'kelengkapan'       => array_map( 'intval', array_column( Unit\kelengkapan( $unit_id ), 'jumlah', 'id' ) ),
		);
		while ( microtime( true ) < $mulai + $unit_id * 0.4 ) {
			usleep( 200 );
		}
		try {
			Pinjaman\serahkan( $isian );
			echo "BERHASIL\n";
		} catch ( Gagal $e ) {
			echo $e->getMessage() . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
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
	for ( $i = 0; $i < PETUGAS; $i++ ) {
		$pipa     = array();
		$jalan    = proc_open( array( 'wp', 'eval-file', __FILE__, 'petugas', (string) $mulai ), array( 1 => array( 'pipe', 'w' ) ), $pipa );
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

function pimpin(): void {
	hapus_tabel();
	register_shutdown_function( __NAMESPACE__ . '\\hapus_tabel' );
	Database\buat_tabel();
	$tempat = Tempat\simpan( 0, 'Jurusan' );
	$jenis  = Jenis\simpan(
		0,
		array(
			'nama'           => 'Router latihan',
			'kategori_id'    => 0,
			'merek'          => '',
			'spesifikasi'    => '',
			'izin'           => 'tidak',
			'maks_per_orang' => '',
			'kelengkapan'    => array(),
		)
	);
	for ( $i = 1; $i <= RONDE; $i++ ) {
		Unit\tambah(
			array(
				'nomor'          => 'Router ' . $i,
				'jenis_id'       => $jenis,
				'tempat_asal_id' => $tempat,
				'catatan'        => '',
				'kelengkapan'    => array( array( 'nama' => 'Adaptor', 'jumlah' => 1 ) ),
			)
		);
	}

	$jawaban  = balapkan();
	$berhasil = count( array_keys( $jawaban, 'BERHASIL', true ) );
	$kalah    = count( array_filter( $jawaban, static fn( $j ) => str_contains( $j, 'baru saja dipinjam orang lain' ) ) );
	\WP_CLI::log( sprintf( '%d petugas, %d unit: %d berhasil, %d ditolak dengan pesan yang jelas', PETUGAS, RONDE, $berhasil, $kalah ) );

	$nyata   = array( $berhasil, $kalah, jumlah( 'pinjaman' ), jumlah( 'kelengkapan_pinjaman' ), jumlah( 'peminjam' ) );
	$harapan = array( RONDE, RONDE * ( PETUGAS - 1 ), RONDE, RONDE, RONDE );
	if ( $harapan !== $nyata ) {
		\WP_CLI::log( implode( "\n", array_unique( $jawaban ) ) );
		\WP_CLI::error( 'Harusnya ' . implode( ', ', $harapan ) . '. Ternyata ' . implode( ', ', $nyata ) . '.' );
	}
	\WP_CLI::success( 'Setiap unit hanya keluar sekali.' );
}

$GLOBALS['wpdb']->prefix = PREFIX;
$GLOBALS['wpdb']->suppress_errors( true );
wp_set_current_user( (int) get_users( array( 'role' => 'administrator', 'fields' => 'ID', 'number' => 1 ) )[0] );

if ( 'petugas' === ( $args[0] ?? '' ) ) {
	jadi_petugas( (float) $args[1] );
} else {
	pimpin();
}
