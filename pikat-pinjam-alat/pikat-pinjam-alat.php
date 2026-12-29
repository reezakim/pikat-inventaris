<?php
/**
 * Plugin Name:       PIKAT Pinjam Alat
 * Description:       Mencatat siapa membawa alat apa, kembali di mana, dan kelengkapannya masih utuh atau tidak.
 * Version:           0.1.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       pikat-pinjam-alat
 */

namespace Pikat;

defined( 'ABSPATH' ) || exit;

define( 'PIKAT_VERSI', '0.1.0' );
define( 'PIKAT_FILE', __FILE__ );

require_once __DIR__ . '/includes/pemasangan.php';

register_activation_hook( __FILE__, __NAMESPACE__ . '\\Pemasangan\\aktifkan' );

// Pengunjung biasa tidak butuh kode dashboard, jadi tidak perlu ikut dimuat.
if ( is_admin() ) {
	require_once __DIR__ . '/admin/menu.php';
}
