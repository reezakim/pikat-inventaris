<?php
/**
 * P55: PIKAT di halaman situs. Yang dites di sini isi dan hak aksesnya. Templat,
 * pengalihan dashboard, dan tema dicek lewat browser.
 */

namespace Pikat\Tes;

use Pikat\Admin;
use Pikat\Halaman;
use Pikat\Peminjam;
use Pikat\Publik;

defined( 'ABSPATH' ) || exit;

const SEMUA_BAGIAN = array( 'meja', 'barang', 'peminjam', 'tempat' );

/** Menjalankan $kerja sebagai orang lain. 0 berarti belum login. */
function sebagai( string $role, callable $kerja ): mixed {
	$semula = get_current_user_id();
	wp_set_current_user( 0 );
	if ( '' !== $role ) {
		$orang     = wp_get_current_user();
		$orang->ID = 987654321; // Tidak ada di database, jadi tidak ada akun sungguhan yang dipakai.
		$orang->roles   = array( $role );
		$orang->allcaps = get_role( $role )->capabilities;
	}
	try {
		return $kerja();
	} finally {
		wp_set_current_user( $semula );
	}
}

/** Isi halaman situs untuk alamat ini, seperti yang dilihat browser. */
function buka_situs( array $alamat = array() ): string {
	$semula = $_GET;
	$_GET   = $alamat;
	try {
		return isi_halaman( fn() => Publik\tampilkan_situs() );
	} finally {
		$_GET = $semula;
	}
}

/** Mengganti bentuk tautan situs selama $kerja. */
function dengan_tautan( string $bentuk, callable $kerja ): void {
	global $wp_rewrite;
	$ganti  = static fn() => $bentuk;
	$semula = $wp_rewrite->permalink_structure;
	// Pola alamat halaman disimpan di ingatan, jadi harus dihitung ulang.
	$wp_rewrite->page_structure = null;
	add_filter( 'pre_option_permalink_structure', $ganti );
	$wp_rewrite->permalink_structure = $bentuk;
	try {
		$kerja();
	} finally {
		remove_filter( 'pre_option_permalink_structure', $ganti );
		$wp_rewrite->permalink_structure = $semula;
		$wp_rewrite->page_structure      = null;
	}
}

tes( 'H-7 setiap bagian ditolak tanpa login dan sebagai Subscriber', function () {
	pinjam( unit_baru( 'RAHASIA-01' ), array( 'peminjam_nama' => 'Contoh Rahasia' ) );
	Peminjam\tambah( isian_peminjam( array( 'nama' => 'Contoh Rahasia Dua' ) ) );
	sama( SEMUA_BAGIAN, array_keys( Publik\daftar_bagian() ) );
	foreach ( SEMUA_BAGIAN as $bagian ) {
		$alamat = array( 'bagian' => $bagian );
		sama( 'boleh', Publik\keadaan( $bagian ), $bagian . ' untuk administrator' );
		sama( true, str_contains( buka_situs( $alamat ), 'pikat-menu' ), $bagian . ' tampil untuk administrator' );

		$tamu = sebagai( '', fn() => buka_situs( $alamat ) );
		sama( 'masuk', sebagai( '', fn() => Publik\keadaan( $bagian ) ), $bagian );
		sama( true, str_contains( $tamu, 'name="pwd"' ), $bagian . ' menampilkan form masuk' );

		$lain = sebagai( 'subscriber', fn() => buka_situs( $alamat ) );
		sama( 'ditolak', sebagai( 'subscriber', fn() => Publik\keadaan( $bagian ) ), $bagian );
		sama( true, str_contains( $lain, 'tidak punya izin' ) && str_contains( $lain, 'action=logout' ), $bagian . ' menjelaskan dan punya tombol Keluar' );
		foreach ( array( $tamu, $lain ) as $html ) {
			sama( 0, preg_match( '/rahasia|jurusan|pikat-menu|admin-post/i', $html ), $bagian . ' membocorkan isi' );
		}
	}
	sama( 'boleh', sebagai( 'pikat_petugas', fn() => Publik\keadaan( 'meja' ) ), 'petugas' );
} );

tes( 'Bagian yang tidak dikenal kembali ke Meja', function () {
	foreach ( array( array(), array( 'bagian' => 'entah' ), array( 'bagian' => array( 'barang' ) ), array( 'bagian' => '../barang' ) ) as $alamat ) {
		sama( 1, preg_match( '/aria-current="page"[^>]*>\s*Meja/', buka_situs( $alamat ) ) );
	}
	sama( 1, preg_match( '/aria-current="page"[^>]*>\s*Barang/', buka_situs( array( 'bagian' => 'barang' ) ) ) );
} );

tes( 'Isian alamat yang bukan teks tidak membuat error', function () {
	foreach ( array( '', 'administrator' ) as $role ) {
		$html = sebagai( $role, fn() => buka_situs( array( 'bagian' => 'meja', 'cari' => array( 'x' ), 'saring' => array( 'x' ), 'id' => array( 'x' ), 'tampil' => array( 'x' ) ) ) );
		sama( true, str_contains( $html, '</main>' ) );
	}
} );

tes( 'Tautan dan form tidak menuju wp-admin, kecuali pengiriman form', function () {
	$unit  = unit_baru();
	$id    = pinjam( $unit );
	$orang = Peminjam\daftar()[0]->id;
	unit_baru( 'Router 04' );
	$halaman = array(
		array( 'bagian' => 'meja' ),
		array( 'bagian' => 'meja', 'tampil' => 'serahkan' ),
		array( 'bagian' => 'meja', 'tampil' => 'detail', 'id' => $id ),
		array( 'bagian' => 'meja', 'tampil' => 'terima', 'id' => $id ),
		array( 'bagian' => 'meja', 'tampil' => 'tindak-lanjut', 'id' => $id ),
		array( 'bagian' => 'meja', 'tampil' => 'hilang', 'id' => $id ),
		array( 'bagian' => 'meja', 'tampil' => 'detail', 'id' => 999 ),
		array( 'bagian' => 'barang' ),
		array( 'bagian' => 'barang', 'tampil' => 'jenis', 'id' => 1 ),
		array( 'bagian' => 'barang', 'tampil' => 'tambah' ),
		array( 'bagian' => 'barang', 'tampil' => 'tambah', 'jenis_id' => 1 ),
		array( 'bagian' => 'barang', 'tampil' => 'tambah-jenis' ),
		array( 'bagian' => 'barang', 'tampil' => 'ubah-jenis', 'id' => 1 ),
		array( 'bagian' => 'barang', 'tampil' => 'arsipkan-jenis', 'id' => 1 ),
		array( 'bagian' => 'barang', 'tampil' => 'lihat', 'id' => $unit ),
		array( 'bagian' => 'barang', 'tampil' => 'ubah', 'id' => $unit ),
		array( 'bagian' => 'barang', 'tampil' => 'arsipkan', 'id' => $unit ),
		array( 'bagian' => 'barang', 'tampil' => 'kategori' ),
		array( 'bagian' => 'peminjam' ),
		array( 'bagian' => 'peminjam', 'tampil' => 'tambah' ),
		array( 'bagian' => 'peminjam', 'tampil' => 'lihat', 'id' => $orang ),
		array( 'bagian' => 'peminjam', 'tampil' => 'ubah', 'id' => $orang ),
		array( 'bagian' => 'peminjam', 'tampil' => 'arsipkan', 'id' => $orang ),
		array( 'bagian' => 'tempat' ),
		array( 'bagian' => 'tempat', 'id' => 1 ),
	);
	foreach ( $halaman as $alamat ) {
		$html = str_replace( admin_url( 'admin-post.php' ), '', buka_situs( $alamat ) );
		sama( false, str_contains( $html, 'wp-admin' ), wp_json_encode( $alamat ) );
		sama( 0, preg_match( '/name="(page|s|name|p)"/', $html ), 'nama isian milik WordPress di ' . wp_json_encode( $alamat ) );
	}
	foreach ( SEMUA_BAGIAN as $bagian ) {
		sama( false, str_contains( Admin\alamat( $bagian ), 'wp-admin' ), $bagian );
	}
} );

tes( 'Form pencarian membawa alamat halamannya di tautan polos dan rapi', function () {
	unit_baru();
	pinjam( 1 );
	$id = Halaman\id();
	sama( true, $id > 0, 'halaman PIKAT ada' );
	foreach ( array( '', '/%postname%/' ) as $bentuk ) {
		dengan_tautan( $bentuk, function () use ( $bentuk, $id ) {
			foreach ( array( array( 'bagian' => 'meja', 'saring' => 'dipinjam' ), array( 'bagian' => 'barang' ), array( 'bagian' => 'peminjam', 'saring' => 'arsip' ), array( 'bagian' => 'barang', 'tampil' => 'tambah' ) ) as $alamat ) {
				$html = buka_situs( $alamat );
				sama( 1, preg_match( '/<form method="get" action="([^"?]*)"[^>]*>(.*?)<\/form>/s', $html, $form ), 'form GET tanpa ? di alamatnya' );
				foreach ( $alamat as $nama => $nilai ) {
					sama( true, str_contains( $form[2], sprintf( 'name="%s" value="%s"', $nama, $nilai ) ), $nama );
				}
				sama( '' === $bentuk, str_contains( $form[2], sprintf( 'name="page_id" value="%d"', $id ) ), 'page_id hanya di tautan polos' );
			}
		} );
	}
} );

tes( 'Halaman PIKAT dibuat sekali, dan tidak dibuat ulang diam-diam', function () {
	$nilai = get_option( Halaman\OPSI );
	dengan_media( function () {
		global $wpdb;
		$jumlah = static fn() => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE post_type = %s', $wpdb->posts, 'page' ) );
		$isi    = false;
		// Opsinya ditiru di ingatan, supaya halaman PIKAT situs asli tidak tertukar.
		$baca = static function () use ( &$isi ) {
			return $isi;
		};
		$tulis = static function ( $baru, $lama ) use ( &$isi ) {
			$isi = $baru;
			return $lama;
		};
		add_filter( 'pre_option_' . Halaman\OPSI, $baca );
		add_filter( 'pre_update_option_' . Halaman\OPSI, $tulis, 10, 2 );
		try {
			$isi = 0;
			Halaman\siapkan();
			sama( 0, $jumlah(), 'opsi yang sudah tercatat tidak membuat halaman baru' );
			$pertama = Halaman\buat();
			sama( 1, $jumlah() );
			sama( $pertama, Halaman\id() );
			sama( $pertama, Halaman\buat(), 'membuat lagi memakai yang sudah ada' );
			sama( 1, $jumlah() );
			wp_trash_post( $pertama );
			sama( 0, Halaman\id(), 'yang di Sampah tidak dipakai' );
			Halaman\siapkan();
			sama( 1, $jumlah(), 'tidak dibuat ulang diam-diam' );
			sama( true, str_contains( Admin\alamat( 'barang' ), 'admin.php?page=pikat' ), 'tanpa halaman, tautannya ke dashboard' );
			sama( true, Halaman\buat() !== $pertama, 'lewat tombol, halaman baru dibuat' );
		} finally {
			remove_filter( 'pre_option_' . Halaman\OPSI, $baca );
			remove_filter( 'pre_update_option_' . Halaman\OPSI, $tulis, 10 );
		}
	} );
	sama( $nilai, get_option( Halaman\OPSI ), 'opsi situs asli tidak berubah' );
} );

tes( 'Setelah form diproses, petugas kembali ke halaman situs', function () {
	$hasil = kirim_form( 'pikat_simpan_tempat', array( 'nama' => 'Gudang' ) );
	sama( Admin\alamat( 'tempat' ), $hasil['tujuan'] );
	sama( false, str_contains( $hasil['tujuan'], 'wp-admin' ) );
} );

tes( 'Hanya administrator yang bisa membuat halaman PIKAT', function () {
	$_REQUEST['_wpnonce'] = 'salah';
	sama( 403, sebagai( 'pikat_petugas', fn() => kode_penolakan( Admin\daftar_aksi()['pikat_buat_halaman'] ) ) );
	unset( $_REQUEST['_wpnonce'] );
} );
