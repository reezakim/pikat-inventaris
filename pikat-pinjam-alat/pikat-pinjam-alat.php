<?php
/**
 * Plugin Name:       PIKAT Pinjam Alat
 * Description:       Mencatat siapa membawa alat apa, kembali di mana, dan kelengkapannya masih utuh atau tidak.
 * Version:           0.7.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       pikat-pinjam-alat
 */

namespace Pikat;

defined( 'ABSPATH' ) || exit;

define( 'PIKAT_VERSI', '0.7.0' );
define( 'PIKAT_FILE', __FILE__ );

require_once __DIR__ . '/includes/gagal.php';
require_once __DIR__ . '/includes/teks.php';
require_once __DIR__ . '/includes/waktu.php';
require_once __DIR__ . '/includes/database.php';
require_once __DIR__ . '/includes/tempat.php';
require_once __DIR__ . '/includes/status.php';
require_once __DIR__ . '/includes/kategori.php';
require_once __DIR__ . '/includes/foto.php';
require_once __DIR__ . '/includes/jenis.php';
require_once __DIR__ . '/includes/unit.php';
require_once __DIR__ . '/includes/peminjam.php';
require_once __DIR__ . '/includes/pinjaman.php';
require_once __DIR__ . '/includes/penerimaan.php';
require_once __DIR__ . '/includes/tindak-lanjut.php';
require_once __DIR__ . '/includes/pemasangan.php';

register_activation_hook( __FILE__, __NAMESPACE__ . '\\Pemasangan\\aktifkan' );
add_action( 'plugins_loaded', __NAMESPACE__ . '\\Database\\perbarui_struktur' );

// Pengunjung biasa tidak butuh kode dashboard, jadi tidak perlu ikut dimuat.
if ( is_admin() ) {
	require_once __DIR__ . '/admin/bantuan.php';
	require_once __DIR__ . '/admin/aksi.php';
	require_once __DIR__ . '/admin/halaman-pinjaman.php';
	require_once __DIR__ . '/admin/halaman-penerimaan.php';
	require_once __DIR__ . '/admin/halaman-tindak-lanjut.php';
	require_once __DIR__ . '/admin/halaman-peminjam.php';
	require_once __DIR__ . '/admin/halaman-jenis.php';
	require_once __DIR__ . '/admin/halaman-kategori.php';
	require_once __DIR__ . '/admin/halaman-unit.php';
	require_once __DIR__ . '/admin/halaman-tempat.php';
	require_once __DIR__ . '/admin/menu.php';
}
