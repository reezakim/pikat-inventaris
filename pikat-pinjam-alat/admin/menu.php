<?php
/**
 * Menu PIKAT di dashboard.
 */

namespace Pikat\Admin;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', __NAMESPACE__ . '\\daftarkan_menu' );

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
}

function halaman_utama(): void {
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'PIKAT', 'pikat-pinjam-alat' ); ?></h1>
		<p><?php esc_html_e( 'Catat siapa membawa alat apa dan pastikan kelengkapannya kembali utuh.', 'pikat-pinjam-alat' ); ?></p>
	</div>
	<?php
}
