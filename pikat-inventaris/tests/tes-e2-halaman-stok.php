<?php
/**
 * Paket E: menu Stok, dan stok di halaman Barang. Semua data di sini karangan.
 */

namespace Pikat\Tes;

use Pikat\Admin;
use Pikat\Jenis;
use Pikat\Publik;
use Pikat\Stok;
use Pikat\Tempat;

defined( 'ABSPATH' ) || exit;

const AKSI_STOK = array( 'pikat_stok_masuk', 'pikat_stok_keluar', 'pikat_stok_koreksi', 'pikat_stok_batas' );

function buka_stok( array $alamat = array() ): string {
	return sebagai( 'pikat_petugas', fn() => buka_situs( array( 'bagian' => 'stok' ) + $alamat ) );
}

tes( 'Menu Stok: daftar per jenis dan tempat, tanda tertulis, saringan, pencarian, dan angka menipis', function () {
	sama( true, str_contains( buka_stok(), 'tampil=tambah-jenis' ), 'daftar kosong memberi satu langkah' );
	list( $kabel, $stok ) = kabel( 305 );
	Stok\masuk( $kabel, 2, 5 );
	Stok\atur_batas( stok_di( $kabel, 2 ), 10 );
	Stok\keluar( kabel( 3, 'Konektor RJ45', array( 'satuan' => 'buah' ) )[1], 3, 'x' );
	jenis_habis( 'Lem tembak' );
	janjikan( $kabel, 20 );
	$html = buka_stok();
	periksa_markup( 'stok', $html );
	foreach ( array( '305 meter', '5 meter', '0 buah', '20 meter dijanjikan', 'Menipis', 'Habis', 'Jurusan', 'Fakultas', 'Lem tembak', 'Menipis (1)' ) as $ada ) {
		sama( true, str_contains( $html, $ada ), $ada );
	}
	sama( 1, preg_match( '#>Stok\s*<span class="pikat-angka">1</span>#', $html ) );
	$html = buka_stok( array( 'saring' => 'menipis' ) );
	sama( array( true, false, false, false ), array( str_contains( $html, 'Fakultas' ), str_contains( $html, '305 meter' ), str_contains( $html, 'Konektor' ), str_contains( $html, 'Lem' ) ) );
	$html = buka_stok( array( 'cari' => 'konek' ) );
	sama( array( true, false ), array( str_contains( $html, 'Konektor RJ45' ), str_contains( $html, 'Kabel UTP' ) ) );
	sama( true, str_contains( buka_stok( array( 'cari' => 'entah' ) ), 'Tampilkan semua' ) );
	Tempat\simpan( 1, 'Jurusan', false );
	sama( true, str_contains( buka_stok(), '305 meter' ), 'tempat nonaktif tetap tampil' );
	unset( $stok );
} );

tes( 'Rincian stok: tombol, batas menipis, dan riwayat yang menyebut orang, sisa, petugas, dan alasan', function () {
	$stok  = kabel( 305 )[1];
	$orang = peminjam_baru( array( 'nama' => 'Contoh Andi' ) );
	Stok\keluar( $stok, 20, 'Praktikum <b>jaringan</b>', $orang );
	Stok\koreksi( $stok, 280, 285, 'Dihitung ulang' );
	Stok\keluar( $stok, 5, 'Perbaikan lab' );
	$html = buka_stok( array( 'tampil' => 'lihat', 'id' => $stok ) );
	periksa_markup( 'rincian stok', $html );
	foreach ( array( 'Keluar 20 meter untuk Contoh Andi, sisa 285 meter', 'Koreksi -5 meter, sisa 280 meter', 'Keluar 5 meter untuk kebutuhan lab, sisa 275 meter', 'Masuk 305 meter, sisa 305 meter', 'Praktikum &lt;b&gt;jaringan&lt;/b&gt;', 'Dihitung ulang', 'Tambah stok', 'Keluarkan', 'Koreksi', 'name="batas"', wp_get_current_user()->display_name ) as $ada ) {
		sama( true, str_contains( $html, $ada ), $ada );
	}
	sama( true, strpos( $html, 'sisa 275' ) < strpos( $html, 'sisa 305' ), 'terbaru dulu' );
	sama( true, str_contains( buka_stok( array( 'tampil' => 'lihat', 'id' => 999 ) ), 'tidak ditemukan' ) );
	sama( 'success', petugas_kirim( 'pikat_stok_batas', array( 'id' => $stok, 'batas' => '300' ) )['jenis'] );
	sama( true, str_contains( buka_stok( array( 'tampil' => 'lihat', 'id' => $stok ) ), 'Menipis' ) );
	foreach ( array( '1.5', '10m', '-3', '', '1000001' ) as $salah ) {
		sama( 'error', petugas_kirim( 'pikat_stok_batas', array( 'id' => $stok, 'batas' => $salah ) )['jenis'], $salah );
	}
	sama( '300', Stok\ambil( $stok )->batas_menipis );
} );

tes( 'Riwayat stok dibagi 50 baris per halaman', function () {
	list( $jenis, $stok ) = kabel( 1 );
	for ( $i = 2; $i <= 101; $i++ ) {
		Stok\masuk( $jenis, 1, 1 );
	}
	$hitung = fn( int $hal ) => substr_count( buka_stok( array( 'tampil' => 'lihat', 'id' => $stok, 'hal' => $hal ) ), 'Masuk 1 meter' );
	sama( array( 50, 50, 1, 1 ), array_map( $hitung, array( 0, 2, 3, 99 ) ), 'halaman yang lewat batas menampilkan yang terakhir' );
	$satu = buka_stok( array( 'tampil' => 'lihat', 'id' => $stok ) );
	sama( array( false, true ), array( str_contains( $satu, 'hal=0' ), str_contains( $satu, 'hal=2' ) ) );
	$tiga = buka_stok( array( 'tampil' => 'lihat', 'id' => $stok, 'hal' => 3 ) );
	sama( array( true, false ), array( str_contains( $tiga, 'hal=2' ), str_contains( $tiga, 'hal=4' ) ) );
} );

tes( 'Form Tambah stok, Keluarkan, dan Koreksi menyimpan, dan menolak jumlah yang bukan bilangan bulat', function () {
	list( $jenis, $stok ) = kabel( 305 );
	$orang = peminjam_baru( array( 'nama' => 'Contoh Andi' ) );
	janjikan( $jenis, 20 );
	foreach ( array( 'tambah', 'keluar', 'koreksi' ) as $tampil ) {
		periksa_markup( $tampil, buka_stok( array( 'tampil' => $tampil, 'id' => $stok ) ) );
	}
	periksa_markup( 'tambah tanpa stok', buka_stok( array( 'tampil' => 'tambah', 'jenis_id' => $jenis ) ) );
	sama( true, str_contains( buka_stok( array( 'tampil' => 'keluar', 'id' => $stok ) ), '20 meter sudah dijanjikan' ), 'disebut sebelum dikeluarkan' );
	$form = array(
		'pikat_stok_masuk'   => array( 'jenis_id' => $jenis, 'tempat_id' => 1, 'jumlah' => '10', 'alasan' => 'Beli' ),
		'pikat_stok_keluar'  => array( 'id' => $stok, 'jumlah' => '15', 'untuk' => 'orang', 'peminjam_id' => $orang, 'alasan' => 'Praktikum' ),
		'pikat_stok_koreksi' => array( 'id' => $stok, 'jumlah' => '290', 'saldo_dilihat' => '305', 'alasan' => 'Hitung' ),
	);
	foreach ( $form as $aksi => $isi ) {
		foreach ( JUMLAH_SALAH as $salah ) {
			// Rak yang kosong memang bisa dihitung 0.
			if ( 'pikat_stok_koreksi' === $aksi && '0' === $salah ) {
				continue;
			}
			$hasil = petugas_kirim( $aksi, array( 'jumlah' => $salah ) + $isi );
			sama( array( 'error', trim( $salah ) ), array( $hasil['jenis'], $hasil['isian']['jumlah'] ), "$aksi $salah" );
		}
	}
	sama( array( 305, 1 ), array( saldo( $stok ), jumlah_baris( 'mutasi_stok' ) ) );
	sama( 'success', petugas_kirim( 'pikat_stok_masuk', $form['pikat_stok_masuk'] )['jenis'] );
	$hasil = petugas_kirim( 'pikat_stok_koreksi', $form['pikat_stok_koreksi'] );
	sama( array( 'error', true, array() ), array( $hasil['jenis'], str_contains( $hasil['teks'], 'berubah' ), $hasil['isian'] ), 'formnya dimuat ulang' );
	sama( 'success', petugas_kirim( 'pikat_stok_keluar', $form['pikat_stok_keluar'] )['jenis'] );
	sama( 'success', petugas_kirim( 'pikat_stok_koreksi', array( 'saldo_dilihat' => '300' ) + $form['pikat_stok_koreksi'] )['jenis'] );
	sama( 'success', petugas_kirim( 'pikat_stok_keluar', array( 'untuk' => 'lab', 'peminjam_id' => $orang ) + $form['pikat_stok_keluar'] )['jenis'] );
	sama( array( null, (string) $orang, null, null ), array_slice( array_column( isi_tabel( 'mutasi_stok' ), 'peminjam_id' ), 1 ), 'untuk lab tidak ikut tercatat ke orang' );
	foreach ( array( array( 'untuk' => '' ), array( 'peminjam_id' => '' ), array( 'alasan' => ' ' ) ) as $kurang ) {
		sama( 'error', petugas_kirim( 'pikat_stok_keluar', $kurang + $form['pikat_stok_keluar'] )['jenis'], wp_json_encode( $kurang ) );
	}
	sama( 275, saldo( $stok ) );
	pastikan_cocok();
} );

tes( 'Barang menampilkan saldo dengan satuannya, dan tombolnya menuju stok', function () {
	list( $jenis ) = kabel( 285 );
	Stok\masuk( $jenis, 2, 10 );
	$kosong = jenis_habis( 'Lem' );
	$daftar = petugas_buka( array( 'bagian' => 'barang' ) );
	sama( array( true, false, true ), array( str_contains( $daftar, '295 meter' ), str_contains( $daftar, 'Belum ada unit aktif' ), str_contains( $daftar, 'Tambah stok' ) ) );
	$satu = petugas_buka( array( 'bagian' => 'barang', 'tampil' => 'jenis', 'id' => $jenis ) );
	periksa_markup( 'jenis habis pakai', $satu );
	foreach ( array( '285 meter', '10 meter', 'Jurusan', 'Fakultas', 'bagian=stok', 'Barang habis pakai' ) as $ada ) {
		sama( true, str_contains( $satu, $ada ), $ada );
	}
	sama( 0, preg_match( '/Tambah unit|Belum ada unit|Kelengkapan baku|Arsipkan</', $satu ) );
	sama( true, str_contains( petugas_buka( array( 'bagian' => 'barang', 'tampil' => 'jenis', 'id' => $kosong ) ), 'Arsipkan' ) );
	$form = petugas_buka( array( 'bagian' => 'barang', 'tampil' => 'ubah-jenis', 'id' => $jenis ) );
	periksa_markup( 'ubah habis pakai', $form );
	sama( array( true, 0 ), array( str_contains( $form, 'tidak ikut dihitung ulang' ), dokumen( $form )->query( '//input[@name="cara_catat" and @type="radio"]' )->length ), 'S-13' );
	$baru = petugas_buka( array( 'bagian' => 'barang', 'tampil' => 'tambah-jenis' ) );
	periksa_markup( 'tambah barang', $baru );
	foreach ( array( 'Alat yang dipinjam dan kembali', 'Barang habis pakai', 'name="satuan"', 'name="stok_awal"', 'name="tempat_stok_id"', 'name="batas_menipis"', 'name="nomor"' ) as $ada ) {
		sama( true, str_contains( $baru, $ada ), $ada );
	}
	sama( 1, dokumen( $baru )->query( '//input[@name="cara_catat" and @value="unit" and @checked]' )->length, 'alat adalah bawaannya' );
} );

tes( 'H-6 Penanggung jawab hanya melihat saldo dan tanda menipis, tanpa riwayat', function () {
	list( $jenis, $stok ) = kabel( 285 );
	Stok\keluar( $stok, 5, 'Alasan rahasia', peminjam_baru( array( 'nama' => 'Contoh Rahasia' ) ) );
	Stok\atur_batas( $stok, 999 );
	foreach ( array( array(), array( 'id' => $jenis ) ) as $alamat ) {
		$html = sebagai( 'pikat_penanggung_jawab', fn() => buka_situs( array( 'bagian' => 'pantau-barang' ) + $alamat ) );
		sama( array( true, true ), array( str_contains( $html, '280 meter' ), str_contains( $html, 'Menipis' ) ), wp_json_encode( $alamat ) );
		sama( 0, preg_match( '/rahasia|999|Belum ada unit|Keluar 5|admin-post/i', $html ), wp_json_encode( $alamat ) );
		periksa_markup( 'pantau habis pakai', $html );
	}
} );

tes( 'Penanggung jawab dan peminjam ditolak di menu Stok dan semua aksinya', function () {
	list( $jenis, $stok ) = kabel( 285 );
	sama( array(), array_diff( AKSI_STOK, array_keys( Admin\daftar_aksi() ) ) );
	sama( 'boleh', sebagai( 'pikat_petugas', fn() => Publik\keadaan( 'stok' ) ) );
	foreach ( array( 'pikat_penanggung_jawab', 'pikat_peminjam', 'subscriber', '' ) as $role ) {
		foreach ( array( array(), array( 'tampil' => 'lihat', 'id' => $stok ), array( 'tampil' => 'tambah', 'jenis_id' => $jenis ), array( 'tampil' => 'keluar', 'id' => $stok ), array( 'tampil' => 'koreksi', 'id' => $stok ) ) as $alamat ) {
			$html = sebagai( $role, fn() => buka_situs( array( 'bagian' => 'stok' ) + $alamat ) );
			sama( 0, preg_match( '/285|Kabel UTP|pikat_stok/', $html ), $role );
		}
		foreach ( AKSI_STOK as $aksi ) {
			sama( 403, kode_untuk( $role, $aksi ), $role . ' ' . $aksi );
		}
	}
	sama( 285, saldo( $stok ) );
} );

tes( 'Jumlah kueri halaman Stok dan Barang tidak bertambah mengikuti banyaknya barang', function () {
	global $wpdb;
	$hitung = static function ( string $bagian ) use ( $wpdb ): int {
		wp_cache_flush();
		$awal = $wpdb->num_queries;
		buka_situs( array( 'bagian' => $bagian ) );
		return $wpdb->num_queries - $awal;
	};
	kabel( 5, 'A' );
	array_map( $hitung, array( 'stok', 'barang' ) );
	$satu = array_map( $hitung, array( 'stok', 'barang' ) );
	kabel( 5, 'B' );
	kabel( 5, 'C' );
	sama( $satu, array_map( $hitung, array( 'stok', 'barang' ) ) );
	sama( 3, count( Jenis\daftar() ) );
} );
