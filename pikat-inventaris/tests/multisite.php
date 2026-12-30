<?php
/**
 * Hapus data di multisite: tiap situs mengikuti pilihannya sendiri (U-5).
 *
 * Hanya untuk multisite percobaan, karena uninstall.php sungguhan dijalankan di sini:
 * wp eval-file wp-content/plugins/pikat-inventaris/tests/multisite.php
 *
 * Dua situs dibuat, lalu dihapus lagi. Kalau ada situs lain yang pilihan hapus datanya
 * menyala, tes ini menolak jalan supaya datanya tidak ikut terhapus.
 */

namespace Pikat\Tes\Multisite;

use Pikat\Database;
use Pikat\HapusData;
use Pikat\Pemasangan;

defined( 'ABSPATH' ) || exit;
defined( 'WP_CLI' ) || exit;

if ( ! is_multisite() ) {
	\WP_CLI::error( 'Ini bukan multisite.' );
}

function di_situs( int $situs, callable $kerja ): mixed {
	switch_to_blog( $situs );
	try {
		return $kerja();
	} finally {
		restore_current_blog();
	}
}

/** Yang tersisa milik PIKAT di satu situs. */
function sisa( int $situs, int $akun ): array {
	return di_situs( $situs, static function () use ( $akun ): array {
		global $wpdb;
		return array(
			'tabel' => count( array_filter( array_keys( Database\struktur() ), static fn( $nama ) => null !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( Database\tabel( $nama ) ) ) ) ) ),
			'opsi'  => count( $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, 'pikat_%' ) ) ) > 0,
			'role'  => count( array_filter( HapusData\SEMUA_ROLE, 'get_role' ) ),
			'akun'  => ( new \WP_User( $akun ) )->roles,
		);
	} );
}

foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $situs ) {
	if ( di_situs( (int) $situs, static fn() => HapusData\menyala() ) ) {
		\WP_CLI::error( "Pilihan hapus data di situs $situs menyala. Tes dibatalkan." );
	}
}

require_once ABSPATH . 'wp-admin/includes/admin.php';
$tanda = strtolower( wp_generate_password( 6, false ) );
$akun  = (int) wp_insert_user( array( 'user_login' => "tes$tanda", 'user_pass' => wp_generate_password() ) );
$situs = array();
try {
	foreach ( array( 'mati', 'nyala' ) as $pilihan ) {
		$situs[ $pilihan ] = (int) wpmu_create_blog( get_network()->domain, "/$pilihan$tanda/", 'Tes', $akun );
		di_situs( $situs[ $pilihan ], static function () use ( $pilihan, $akun ): void {
			Pemasangan\aktifkan();
			( new \WP_User( $akun ) )->set_role( 'pikat_petugas' );
			HapusData\atur( 'nyala' === $pilihan );
		} );
	}
	$semula = sisa( $situs['mati'], $akun );
	$utama  = sisa( get_main_site_id(), $akun );

	// Tanpa kode pluginnya, seperti saat WordPress menghapus plugin.
	$berkas = var_export( dirname( PIKAT_FILE ) . '/uninstall.php', true );
	$jalan  = \WP_CLI::runcommand( "eval 'define( \"WP_UNINSTALL_PLUGIN\", \"pikat\" ); require " . str_replace( "'", '"', $berkas ) . "; echo function_exists( \"Pikat\\Unit\\ambil\" ) ? \"dimuat\" : \"beres\";' --skip-plugins", array( 'return' => 'all', 'launch' => true, 'exit_error' => false ) );
	wp_cache_flush();

	$harapan = array(
		'uninstall.php berjalan sendirian'      => array( array( 0, 'beres', '' ), array( $jalan->return_code, $jalan->stdout, $jalan->stderr ) ),
		'situs yang pilihannya mati tetap utuh' => array( array( count( Database\struktur() ), true, 3, array( 'pikat_petugas' ) ), array_values( sisa( $situs['mati'], $akun ) ) ),
		'sama seperti sebelumnya'               => array( $semula, sisa( $situs['mati'], $akun ) ),
		'situs yang menyala bersih'             => array( array( 0, false, 0, array() ), array_values( sisa( $situs['nyala'], $akun ) ) ),
		'situs utama tidak tersentuh'           => array( $utama, sisa( get_main_site_id(), $akun ) ),
		'akunnya masih ada'                     => array( true, (bool) get_userdata( $akun ) ),
	);
} finally {
	foreach ( $situs as $satu ) {
		// WordPress hanya menghapus tabel bawaannya.
		di_situs( $satu, static function (): void {
			global $wpdb;
			foreach ( array_keys( Database\struktur() ) as $nama ) {
				$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', Database\tabel( $nama ) ) );
			}
		} );
		wpmu_delete_blog( $satu, true );
	}
	wpmu_delete_user( $akun );
}

$gagal = 0;
foreach ( $harapan as $soal => list( $harus, $nyata ) ) {
	$lulus  = $harus === $nyata;
	$gagal += (int) ! $lulus;
	\WP_CLI::log( ( $lulus ? 'LULUS  ' : 'GAGAL  ' ) . $soal . ( $lulus ? '' : ' ' . wp_json_encode( array( $harus, $nyata ) ) ) );
}
\WP_CLI::halt( $gagal ? 1 : 0 );
