<?php
/**
 * Menjalankan semua tes:
 * wp eval-file wp-content/plugins/pikat-inventaris/tests/jalankan.php
 *
 * Tambahkan potongan nama berkas untuk menjalankan sebagian, misalnya "e1 p2". Berkas lain
 * tetap dimuat tanpa dijalankan, karena alat bantunya dipakai bersama.
 *
 * "1/2" dan "2/2" menjalankan separuh berkasnya. Tabel dan kuncinya terpisah, jadi keduanya
 * boleh berjalan bersamaan.
 *
 * Tes memakai tabel berawalan tes_pikat_ (atau tes1_pikat_ untuk bagian pertama), jadi
 * data asli tidak tersentuh.
 */

namespace Pikat\Tes;

defined( 'ABSPATH' ) || exit;
defined( 'WP_CLI' ) || exit;

// Folder sementara sendiri, supaya tes yang menghitung berkas di sana tidak ikut menghitung
// milik bagian lain yang sedang berjalan.
if ( ! defined( 'WP_TEMP_DIR' ) ) {
	define( 'WP_TEMP_DIR', sys_get_temp_dir() . '/' . uniqid( 'pikat-jalan-' ) );
	mkdir( WP_TEMP_DIR );
	// Didaftarkan dari dalam, supaya berjalan setelah berkas_tes() menghapus berkasnya.
	register_shutdown_function( static fn() => register_shutdown_function( static fn() => rmdir( WP_TEMP_DIR ) ) );
}

// Di WP-CLI, kode halaman petugas tidak dimuat otomatis.
require_once ABSPATH . 'wp-admin/includes/template.php';
foreach ( glob( dirname( __DIR__ ) . '/admin/*.php' ) as $berkas ) {
	require_once $berkas;
}
require_once dirname( __DIR__ ) . '/publik/aksi.php';
require_once dirname( __DIR__ ) . '/publik/aksi-pantau.php';
require_once dirname( __DIR__ ) . '/publik/situs.php';
require_once __DIR__ . '/alat-tes.php';

$potongan = $args ?? array();
$bagian   = array( 1, 1 );
if ( $potongan && preg_match( '#^([1-9])/([1-9])$#', $potongan[0], $cocok ) && $cocok[1] <= $cocok[2] ) {
	$bagian        = array( (int) $cocok[1], (int) $cocok[2] );
	Hasil::$awalan = 'tes' . $bagian[0] . '_';
	array_shift( $potongan );
}

$prefix_asli = $GLOBALS['wpdb']->prefix;
if ( preg_match( '/^tes\d?_/', $prefix_asli ) ) {
	\WP_CLI::error( 'Situs ini sendiri memakai prefix tes_. Tes dibatalkan supaya datanya aman.' );
}

// Prefix harus kembali walaupun ada tes yang membuat PHP berhenti mendadak.
register_shutdown_function( __NAMESPACE__ . '\\saat_berhenti', $prefix_asli );

tunggu_halaman();
siapkan();
foreach ( glob( __DIR__ . '/tes-*.php' ) as $urutan => $berkas ) {
	Hasil::$lewati = $urutan % $bagian[1] !== $bagian[0] - 1
		|| ( $potongan && ! array_filter( $potongan, static fn( $satu ) => str_contains( basename( $berkas ), $satu ) ) );
	require $berkas;
}
bereskan( $prefix_asli );
laporkan();
