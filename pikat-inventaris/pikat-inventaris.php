<?php
/**
 * Plugin Name:       PIKAT Inventaris
 * Description:       Mencatat siapa membawa alat apa, kembali di mana, dan kelengkapannya masih utuh atau tidak.
 * Version:           0.17.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Reza Hakim
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       pikat-inventaris
 */

namespace Pikat;

defined( 'ABSPATH' ) || exit;

define( 'PIKAT_VERSI', '0.17.0' );
define( 'PIKAT_FILE', __FILE__ );

require_once __DIR__ . '/includes/gagal.php';
require_once __DIR__ . '/includes/teks.php';
require_once __DIR__ . '/includes/waktu.php';
require_once __DIR__ . '/includes/database.php';
require_once __DIR__ . '/includes/csv.php';
require_once __DIR__ . '/includes/tempat.php';
require_once __DIR__ . '/includes/status.php';
require_once __DIR__ . '/includes/kategori.php';
require_once __DIR__ . '/includes/foto.php';
require_once __DIR__ . '/includes/jenis.php';
require_once __DIR__ . '/includes/unit.php';
require_once __DIR__ . '/includes/kasus.php';
require_once __DIR__ . '/includes/stok.php';
require_once __DIR__ . '/includes/peminjam.php';
require_once __DIR__ . '/includes/pinjaman.php';
require_once __DIR__ . '/includes/penerimaan.php';
require_once __DIR__ . '/includes/tindak-lanjut.php';
require_once __DIR__ . '/includes/tambah-waktu.php';
require_once __DIR__ . '/includes/penahanan.php';
require_once __DIR__ . '/includes/pengaturan.php';
require_once __DIR__ . '/includes/pengajuan.php';
require_once __DIR__ . '/includes/meja.php';
require_once __DIR__ . '/includes/email.php';
require_once __DIR__ . '/includes/pemeriksa.php';
require_once __DIR__ . '/includes/halaman.php';
require_once __DIR__ . '/includes/masuk.php';
require_once __DIR__ . '/includes/akun.php';
require_once __DIR__ . '/includes/pendaftaran.php';
require_once __DIR__ . '/includes/impor.php';
require_once __DIR__ . '/includes/ekspor.php';
require_once __DIR__ . '/includes/laporan.php';
require_once __DIR__ . '/includes/kop.php';
require_once __DIR__ . '/includes/log.php';
require_once __DIR__ . '/includes/hapus-data.php';
require_once __DIR__ . '/includes/privasi.php';
require_once __DIR__ . '/includes/pemasangan.php';

register_activation_hook( __FILE__, __NAMESPACE__ . '\\Pemasangan\\aktifkan' );
register_deactivation_hook( __FILE__, __NAMESPACE__ . '\\Pemeriksa\\lepas_jadwal' );
add_action( 'plugins_loaded', __NAMESPACE__ . '\\Database\\perbarui_struktur' );

add_action( 'init', __NAMESPACE__ . '\\Halaman\\siapkan', 20 );
// Setelah redirect_canonical(), supaya yang disiapkan hanya halaman yang jadi ditampilkan.
add_action( 'template_redirect', __NAMESPACE__ . '\\Halaman\\buka', 20 );
add_filter( 'wp_login_errors', __NAMESPACE__ . '\\Masuk\\kembalikan', 10, 2 );
add_action( 'admin_init', __NAMESPACE__ . '\\Akun\\alihkan_dari_dashboard' );
// Halaman yang tertutup baginya ditolak WordPress sebelum admin_init.
add_action( 'admin_page_access_denied', __NAMESPACE__ . '\\Akun\\alihkan_dari_dashboard' );
add_filter( 'show_admin_bar', __NAMESPACE__ . '\\Akun\\bilah_admin' );
add_action( 'deleted_user', __NAMESPACE__ . '\\Akun\\lepas' );
add_filter( 'pre_handle_404', __NAMESPACE__ . '\\Akun\\sembunyikan_arsip', 10, 2 );

add_action( 'admin_init', __NAMESPACE__ . '\\Privasi\\sarankan' );

add_action( 'init', __NAMESPACE__ . '\\Pemeriksa\\jadwalkan' );
// Di luar is_admin(), karena WP-Cron tidak berjalan di dashboard.
add_action( Pemeriksa\HOOK, __NAMESPACE__ . '\\Pemeriksa\\jalankan' );
add_filter( 'heartbeat_received', __NAMESPACE__ . '\\Meja\\jawab_detak', 10, 2 );

if ( is_admin() ) {
	Halaman\muat_kode_halaman();
}
