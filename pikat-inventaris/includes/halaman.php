<?php
/**
 * Halaman situs milik PIKAT: satu halaman WordPress sungguhan yang isinya dibuat plugin.
 */

namespace Pikat\Halaman;

defined( 'ABSPATH' ) || exit;

const OPSI = 'pikat_halaman_id';

/** @return int 0 kalau halamannya belum ada, dihapus, atau tidak diterbitkan. */
function id(): int {
	$id = (int) get_option( OPSI );
	return $id && 'page' === get_post_type( $id ) && 'publish' === get_post_status( $id ) ? $id : 0;
}

/**
 * Dipasang di init, bukan plugins_loaded, karena membuat halaman butuh $wp_rewrite
 * yang sebelum itu belum ada.
 */
function siapkan(): void {
	// Opsinya sudah tercatat berarti halamannya pernah dibuat. Kalau sekarang hilang, admin yang menghapusnya.
	if ( false === get_option( OPSI ) && ! wp_installing() ) {
		buat( true );
	}
}

/**
 * @param bool $sekali Batal kalau opsinya sudah tercatat, walaupun halamannya sudah dihapus.
 * @return int ID halaman. 0 kalau sedang dibuat permintaan lain, atau gagal.
 */
function buat( bool $sekali = false ): int {
	global $wpdb;
	$kunci = 'pikat_halaman_' . md5( DB_NAME . $wpdb->prefix );
	if ( '1' !== $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $kunci ) ) ) {
		return 0;
	}
	try {
		// Dibaca ulang dari database, karena bisa saja baru selesai dibuat permintaan lain.
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( OPSI, 'options' );
		if ( id() || ( $sekali && false !== get_option( OPSI ) ) ) {
			return id();
		}
		$id = (int) wp_insert_post(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'post_title'     => 'PIKAT',
				'post_name'      => 'pikat',
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
			)
		);
		if ( $id ) {
			update_option( OPSI, $id );
		}
		return $id;
	} finally {
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $kunci ) );
	}
}

/** Alamat satu bagian. Kosong berarti bagian utama orang yang membukanya. Tanpa halamannya, satu-satunya tempat yang berguna adalah menu di dashboard. */
function alamat( string $bagian, array $tambahan = array() ): string {
	$id = id();
	return $id
		? add_query_arg( ( '' === $bagian ? array() : array( 'bagian' => $bagian ) ) + $tambahan, get_permalink( $id ) )
		: admin_url( 'admin.php?page=pikat' );
}

function sedang_dibuka(): bool {
	$id = id();
	return $id && is_page() && get_queried_object_id() === $id;
}

/** Pengunjung halaman lain tidak butuh kode ini, jadi hanya dimuat di sini dan di dashboard. */
function muat_kode_halaman(): void {
	foreach ( array( 'bantuan', 'aksi', 'halaman-pinjaman', 'halaman-pengajuan', 'halaman-tambah-waktu', 'halaman-penerimaan', 'halaman-tindak-lanjut', 'halaman-peminjam', 'halaman-pendaftaran', 'halaman-jenis', 'halaman-kategori', 'halaman-unit', 'halaman-tempat', 'halaman-stok', 'halaman-kasus', 'halaman-laporan', 'halaman-impor', 'halaman-ekspor', 'halaman-ringkasan', 'halaman-cetak', 'halaman-log', 'menu' ) as $berkas ) {
		require_once dirname( PIKAT_FILE ) . "/admin/$berkas.php";
	}
	// Form peminjam juga dikirim lewat admin-post.php.
	require_once dirname( PIKAT_FILE ) . '/publik/aksi.php';
	require_once dirname( PIKAT_FILE ) . '/publik/aksi-pantau.php';
}

/** Dijalankan sebelum ada keluaran, supaya header-nya masih bisa dikirim. */
function buka(): void {
	if ( ! sedang_dibuka() ) {
		return;
	}
	muat_kode_halaman();
	require_once dirname( PIKAT_FILE ) . '/publik/situs.php';
	if ( 'kerusakan' === \Pikat\Admin\teks_alamat( 'bagian' ) && '' !== \Pikat\Admin\teks_alamat( 'foto' ) ) {
		\Pikat\Publik\kirim_foto();
	}
	\Pikat\Publik\kirim_kepala();
	\Pikat\Publik\terima_kiriman_daftar();
	$templat = \Pikat\Publik\lembar_diminta() ? 'templat-lembar' : 'templat';
	add_filter( 'template_include', static fn() => dirname( PIKAT_FILE ) . "/publik/$templat.php", PHP_INT_MAX );
}
