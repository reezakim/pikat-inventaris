<?php
/**
 * Halaman Laporan: kerangka dan pembagian bagiannya (L-14).
 */

namespace Pikat\Admin;


defined( 'ABSPATH' ) || exit;

/** Yang hanya untuk petugas. Dicek Publik\keadaan(), jadi Penanggung jawab ditolak walaupun mengetik alamatnya sendiri. */
const LAPORAN_PETUGAS = array( 'impor', 'pratinjau', 'log' );

function halaman_laporan(): void {
	$tampil = kata_alamat( 'tampil' );
	switch ( $tampil ) {
		case 'ekspor':
			tampilkan_form_ekspor();
			break;
		case 'impor':
			tampilkan_form_impor();
			break;
		case 'pratinjau':
			tampilkan_pratinjau( angka_alamat( 'id' ) );
			break;
		case 'log':
			tampilkan_log();
			break;
		case 'cetak':
			tampilkan_form_cetak();
			break;
		case 'lembar':
			// Lembarnya sendiri sudah ditangani sebelum sampai di sini, jadi pilihannya yang tidak lengkap.
			tampilkan_form_cetak( __( 'Pilih tempat dan bentuk daftarnya dulu.', 'pikat-pinjam-alat' ) );
			break;
		default:
			tampilkan_ringkasan();
	}
}

/** Judul, pesan, dan menu kecilnya. Pemanggilnya yang menutup div-nya. */
function buka_laporan( string $aktif ): void {
	$bagian = array(
		''       => __( 'Ringkasan', 'pikat-pinjam-alat' ),
		'impor'  => __( 'Impor', 'pikat-pinjam-alat' ),
		'ekspor' => __( 'Ekspor', 'pikat-pinjam-alat' ),
		'cetak'  => __( 'Cetak', 'pikat-pinjam-alat' ),
		'log'    => __( 'Log', 'pikat-pinjam-alat' ),
	);
	if ( ! current_user_can( 'pikat_kelola' ) ) {
		$bagian = array_diff_key( $bagian, array_flip( LAPORAN_PETUGAS ) );
	}
	echo '<div class="pikat-halaman"><div class="pikat-judul"><h1>' . esc_html__( 'Laporan', 'pikat-pinjam-alat' ) . '</h1></div>';
	tampilkan_pesan();
	echo '<div class="pikat-alat"><nav class="pikat-saring" aria-label="' . esc_attr__( 'Bagian laporan', 'pikat-pinjam-alat' ) . '">';
	foreach ( $bagian as $kode => $teks ) {
		printf(
			'<a href="%s"%s>%s</a>',
			esc_url( alamat( 'laporan', '' === $kode ? array() : array( 'tampil' => $kode ) ) ),
			$kode === $aktif ? ' aria-current="true"' : '',
			esc_html( $teks )
		);
	}
	echo '</nav></div>';
}
