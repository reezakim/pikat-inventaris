<?php
/**
 * Pilihan hapus data, dan penghapusannya saat plugin dihapus (U-2, U-5).
 *
 * Dipakai juga oleh uninstall.php, yang berjalan tanpa kode plugin lainnya. Karena itu nama
 * opsi dan role ditulis lengkap di sini, dan tes-h1-hapus.php membandingkannya dengan kode.
 */

namespace Pikat\HapusData;

use Pikat\Database;
use Pikat\Foto;
use Pikat\Pemeriksa;

defined( 'ABSPATH' ) || exit;

const OPSI = 'pikat_hapus_data';

/**
 * OPSI terakhir. Kalau penghapusannya terputus di tengah jalan, menekan Hapus sekali lagi
 * masih melanjutkannya.
 */
const SEMUA_OPSI = array(
	'pikat_batas_per_jenis',
	'pikat_tahan_tanggungan',
	'pikat_sanksi_jam',
	'pikat_kirim_email',
	'pikat_ingatkan_jam',
	'pikat_pendaftaran',
	'pikat_kode_daftar',
	'pikat_kop',
	'pikat_halaman_id',
	'pikat_versi_db',
	OPSI,
);

const SEMUA_ROLE = array( 'pikat_petugas', 'pikat_penanggung_jawab', 'pikat_peminjam' );

function menyala(): bool {
	return '1' === (string) get_option( OPSI, '0' );
}

/** Dicatat dulu baru disimpan, supaya pilihan ini tidak pernah menyala tanpa jejak. */
function atur( bool $nyala ): void {
	if ( menyala() === $nyala ) {
		return;
	}
	Database\catat( 'ubah_hapus_data', 'pengaturan', 0, array( OPSI => (int) $nyala ) );
	update_option( OPSI, $nyala ? '1' : '0', false );
}

/** @return array{unit: int, pinjaman: int} Untuk ditulis di sebelah pilihannya. */
function jumlah(): array {
	global $wpdb;
	$hitung = static fn( string $nama ): int => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Database\tabel( $nama ) ) );
	return array( 'unit' => $hitung( 'unit' ), 'pinjaman' => $hitung( 'pinjaman' ) );
}

/** Dipanggil uninstall.php. Di multisite, tiap situs mengikuti pilihannya sendiri. */
function jalankan(): void {
	if ( ! is_multisite() ) {
		hapus_kalau_menyala();
		return;
	}
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $situs ) {
		switch_to_blog( $situs );
		hapus_kalau_menyala();
		restore_current_blog();
	}
}

function hapus_kalau_menyala(): void {
	if ( ! menyala() ) {
		return;
	}
	wp_clear_scheduled_hook( Pemeriksa\HOOK );
	hapus_foto();
	buang_halaman();
	hapus_tabel();
	hapus_izin();
	hapus_opsi();
}

/** Hanya yang bertanda milik PIKAT. Tandanya diperiksa lagi oleh Foto\hapus(). */
function hapus_foto(): void {
	global $wpdb;
	foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT post_id FROM %i WHERE meta_key = %s', $wpdb->postmeta, Foto\PENANDA ) ) as $id ) {
		Foto\hapus( (int) $id );
	}
}

/** Ke Tempat Sampah, karena admin mungkin menambahkan tulisannya sendiri di sana. */
function buang_halaman(): void {
	$id = (int) get_option( 'pikat_halaman_id' );
	if ( $id && 'page' === get_post_type( $id ) ) {
		wp_trash_post( $id );
	}
}

function hapus_tabel(): void {
	global $wpdb;
	foreach ( array_keys( Database\struktur() ) as $nama ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- tabel milik PIKAT sendiri, dan admin memilih menghapusnya (U-5).
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', Database\tabel( $nama ) ) );
	}
}

/** Akunnya tetap ada (U-5). Yang dicabut hanya role dan kemampuan berawalan pikat_. */
function hapus_izin(): void {
	global $wpdb;
	foreach ( wp_roles()->role_objects as $role ) {
		array_map( array( $role, 'remove_cap' ), milik_pikat( $role->capabilities ) );
	}
	array_map( 'remove_role', SEMUA_ROLE );

	// Role dan kemampuan sebuah akun tersimpan bersama di satu baris usermeta.
	$akun = $wpdb->get_col(
		$wpdb->prepare(
			'SELECT user_id FROM %i WHERE meta_key = %s AND meta_value LIKE %s',
			$wpdb->usermeta,
			$wpdb->get_blog_prefix() . 'capabilities',
			'%' . $wpdb->esc_like( '"pikat_' ) . '%'
		)
	);
	foreach ( $akun as $id ) {
		$user = new \WP_User( (int) $id );
		array_map( array( $user, 'remove_cap' ), milik_pikat( $user->caps ) );
	}
}

/** @return string[] */
function milik_pikat( array $kemampuan ): array {
	return array_values( array_filter( array_map( 'strval', array_keys( $kemampuan ) ), static fn( string $nama ) => str_starts_with( $nama, 'pikat_' ) ) );
}

/** Nama transient memuat ID akun, jadi dicari menurut awalannya. */
function hapus_opsi(): void {
	global $wpdb;
	$transient = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s OR option_name LIKE %s', $wpdb->options, $wpdb->esc_like( '_transient_pikat_' ) . '%', $wpdb->esc_like( '_transient_timeout_pikat_' ) . '%' ) );
	array_map( 'delete_option', array_merge( $transient, SEMUA_OPSI ) );
}
