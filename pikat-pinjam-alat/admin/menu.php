<?php
/**
 * Menu PIKAT di dashboard. Kerja hariannya ada di halaman situs, jadi di sini hanya pintunya.
 */

namespace Pikat\Admin;

use Pikat\Halaman;

defined( 'ABSPATH' ) || exit;

/** Slug menu dashboard sebelum pindah ke halaman situs => bagiannya sekarang. */
const ALAMAT_LAMA = array(
	'pikat'          => 'meja',
	'pikat-peminjam' => 'peminjam',
	'pikat-unit'     => 'barang',
	'pikat-tempat'   => 'tempat',
);

// Lebih dulu dari pendaftaran menu. WordPress menolak slug yang tidak terdaftar tepat
// setelah hook ini selesai, dan itu terjadi sebelum admin_init.
add_action( 'admin_menu', __NAMESPACE__ . '\\alihkan_alamat_lama', 1 );
add_action( 'admin_menu', __NAMESPACE__ . '\\daftarkan_menu' );

/** Tautan yang sudah disimpan petugas tetap sampai ke tempat yang sama. */
function alihkan_alamat_lama(): void {
	$halaman = kata_alamat( 'page' );
	if ( 'admin.php' !== $GLOBALS['pagenow'] || ! isset( ALAMAT_LAMA[ $halaman ] ) ) {
		return;
	}
	$isian = array();
	foreach ( array( 'tampil', 'id', 'saring', 'cari', 'jenis_id', 'dari' ) as $kunci ) {
		$nilai = teks_alamat( $kunci );
		if ( '' !== $nilai ) {
			$isian[ $kunci ] = rawurlencode( $nilai );
		}
	}
	// Alamat menunya sendiri tidak dialihkan, karena di situ tombol Buka PIKAT berada.
	if ( 'pikat' === $halaman && ( ! $isian || ! Halaman\id() ) ) {
		return;
	}
	wp_safe_redirect( alamat( ALAMAT_LAMA[ $halaman ], $isian ) );
	exit;
}

function daftarkan_menu(): void {
	add_menu_page(
		__( 'PIKAT', 'pikat-pinjam-alat' ),
		__( 'PIKAT', 'pikat-pinjam-alat' ),
		'pikat_kelola',
		'pikat',
		__NAMESPACE__ . '\\tampilkan_menu_dashboard',
		'dashicons-clipboard',
		26
	);
}

/** Satu-satunya halaman PIKAT yang masih memakai gaya dashboard. */
function tampilkan_menu_dashboard(): void {
	$titipan = ambil_titipan();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'PIKAT', 'pikat-pinjam-alat' ); ?></h1>
		<?php
		if ( $titipan ) {
			wp_admin_notice( esc_html( $titipan['teks'] ), array( 'type' => $titipan['jenis'] ) );
		}
		if ( Halaman\id() ) {
			echo '<p>' . esc_html__( 'Serah terima, barang, peminjam, dan tempat diurus di halaman PIKAT di situsmu.', 'pikat-pinjam-alat' ) . '</p>';
			printf( '<p><a class="button button-primary" href="%s">%s</a></p>', esc_url( alamat( 'meja' ) ), esc_html__( 'Buka PIKAT', 'pikat-pinjam-alat' ) );
		} elseif ( current_user_can( 'manage_options' ) ) {
			echo '<p>' . esc_html__( 'Halaman PIKAT tidak ada, mungkin terhapus. Datanya tetap aman. Buat halamannya lagi supaya petugas bisa bekerja.', 'pikat-pinjam-alat' ) . '</p>';
			buka_form( 'pikat_buat_halaman' );
			printf( '<p><button type="submit" class="button button-primary">%s</button></p>', esc_html__( 'Buat halaman PIKAT', 'pikat-pinjam-alat' ) );
			tutup_form();
		} else {
			echo '<p>' . esc_html__( 'Halaman PIKAT tidak ada, mungkin terhapus. Minta admin situs membuatnya lagi dari menu ini.', 'pikat-pinjam-alat' ) . '</p>';
		}
		?>
	</div>
	<?php
}
