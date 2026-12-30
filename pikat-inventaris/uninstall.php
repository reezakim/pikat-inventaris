<?php
/**
 * Dijalankan WordPress saat plugin dihapus, tanpa memuat kode plugin lainnya.
 *
 * Tanpa pilihan hapus data, tidak ada apa pun di database yang diubah (U-5).
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Hanya yang dipakai penghapusan. Berkas-berkas ini berisi fungsi saja, tanpa memasang hook.
require_once __DIR__ . '/includes/database.php';
require_once __DIR__ . '/includes/foto.php';
require_once __DIR__ . '/includes/pemeriksa.php';
require_once __DIR__ . '/includes/hapus-data.php';

Pikat\HapusData\jalankan();
