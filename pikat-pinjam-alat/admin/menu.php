<?php
/**
 * Menu PIKAT di dashboard.
 */

namespace Pikat\Admin;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', __NAMESPACE__ . '\\daftarkan_menu' );
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\muat_gaya' );

/**
 * WordPress memeriksa 'pikat_kelola' untuk menu dan juga untuk alamatnya,
 * jadi mengetik alamat langsung tetap ditolak (H-2).
 */
function daftarkan_menu(): void {
	add_menu_page(
		__( 'PIKAT', 'pikat-pinjam-alat' ),
		__( 'PIKAT', 'pikat-pinjam-alat' ),
		'pikat_kelola',
		'pikat',
		__NAMESPACE__ . '\\halaman_utama',
		'dashicons-clipboard',
		26
	);
	add_submenu_page( 'pikat', __( 'Unit', 'pikat-pinjam-alat' ), __( 'Unit', 'pikat-pinjam-alat' ), 'pikat_kelola', 'pikat-unit', __NAMESPACE__ . '\\halaman_unit' );
	add_submenu_page( 'pikat', __( 'Tempat', 'pikat-pinjam-alat' ), __( 'Tempat', 'pikat-pinjam-alat' ), 'pikat_kelola', 'pikat-tempat', __NAMESPACE__ . '\\tampilkan_halaman_tempat' );
}

/** Hanya di halaman PIKAT, supaya tidak ikut mengubah tampilan plugin lain. */
function muat_gaya( string $halaman ): void {
	if ( str_contains( $halaman, 'page_pikat' ) ) {
		wp_enqueue_style( 'pikat-admin', plugins_url( 'assets/admin.css', PIKAT_FILE ), array(), PIKAT_VERSI );
	}
}

function halaman_utama(): void {
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'PIKAT', 'pikat-pinjam-alat' ); ?></h1>
		<p><?php esc_html_e( 'Catat siapa membawa alat apa dan pastikan kelengkapannya kembali utuh.', 'pikat-pinjam-alat' ); ?></p>
	</div>
	<?php
}
