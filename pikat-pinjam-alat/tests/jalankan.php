<?php
/**
 * Menjalankan semua tes:
 * wp eval-file wp-content/plugins/pikat-pinjam-alat/tests/jalankan.php
 *
 * Tambahkan potongan nama berkas untuk menjalankan sebagian, misalnya "e1 p2". Berkas lain
 * tetap dimuat tanpa dijalankan, karena alat bantunya dipakai bersama.
 *
 * Tes memakai tabel berawalan tes_pikat_, jadi data asli tidak tersentuh.
 */

namespace Pikat\Tes;

defined( 'ABSPATH' ) || exit;
defined( 'WP_CLI' ) || exit;

// Di WP-CLI, kode halaman petugas tidak dimuat otomatis.
require_once ABSPATH . 'wp-admin/includes/template.php';
foreach ( glob( dirname( __DIR__ ) . '/admin/*.php' ) as $berkas ) {
	require_once $berkas;
}
require_once dirname( __DIR__ ) . '/publik/aksi.php';
require_once dirname( __DIR__ ) . '/publik/situs.php';
require_once __DIR__ . '/alat-tes.php';

$prefix_asli = $GLOBALS['wpdb']->prefix;
if ( 'tes_' === $prefix_asli ) {
	\WP_CLI::error( 'Situs ini sendiri memakai prefix tes_. Tes dibatalkan supaya datanya aman.' );
}

// Prefix harus kembali walaupun ada tes yang membuat PHP berhenti mendadak.
register_shutdown_function( __NAMESPACE__ . '\\saat_berhenti', $prefix_asli );

siapkan();
foreach ( glob( __DIR__ . '/tes-*.php' ) as $berkas ) {
	Hasil::$lewati = isset( $args ) && $args && ! array_filter( $args, static fn( $potongan ) => str_contains( basename( $berkas ), $potongan ) );
	require $berkas;
}
bereskan( $prefix_asli );
laporkan();
