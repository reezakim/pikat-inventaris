<?php
/**
 * P58 bagian 3: petugas membuatkan kata sandi baru untuk akun peminjam (P-10).
 * Semua nama, nomor, dan akun di sini karangan.
 */

namespace Pikat\Tes;

use Pikat\Akun;
use Pikat\Peminjam;

defined( 'ABSPATH' ) || exit;

/** @return array{0: int, 1: int} ID peminjam dan ID akunnya, dengan kata sandi yang diketahui. */
function peminjam_berakun( string $username = 'contoh.dewi', array $ganti = array() ): array {
	$orang = peminjam_baru( $ganti + array( 'nama' => 'Contoh Dewi', 'identitas' => 'NIM-' . $username ) );
	$akun  = Akun\buat( $orang, $username )['user_id'];
	wp_set_password( 'sandi-lama-1', $akun );
	return array( $orang, $akun );
}

tes( 'P-10 kata sandi baru tampil sekali, yang lama tidak bisa masuk, dan semua sesinya keluar', function () {
	dengan_akun( function ( array &$surat ) {
		list( $orang, $akun ) = peminjam_berakun( ganti: array( 'email' => 'dewi@contoh.test' ) );
		$kuki  = wp_generate_auth_cookie( $akun, time() + 3600, 'logged_in', \WP_Session_Tokens::get_instance( $akun )->create( time() + 3600 ) );
		sama( $akun, wp_validate_auth_cookie( $kuki, 'logged_in' ), 'awalnya masih masuk' );
		$surat = array();
		$html  = petugas_buka( array( 'tampil' => 'lihat', 'id' => $orang ) );
		sama( true, str_contains( $html, 'tampil=sandi-baru&#038;id=' . $orang . '"' ) );
		$html = petugas_buka( array( 'tampil' => 'sandi-baru', 'id' => $orang ) );
		sama( array( true, true ), array( str_contains( $html, 'Contoh Dewi' ), str_contains( $html, 'Lupa kata sandi' ) ) );
		periksa_markup( 'sandi baru', $html );
		sama( 'contoh.dewi', wp_authenticate( 'contoh.dewi', 'sandi-lama-1' )->user_login, 'membuka halamannya belum mengganti apa pun' );

		$hasil = petugas_kirim( 'pikat_sandi_baru', array( 'id' => $orang ) );
		sama( 'success', $hasil['jenis'], $hasil['teks'] );
		sama( 1, preg_match( '/contoh\.dewi: ([A-Za-z0-9]{12}) /', $hasil['teks'], $cocok ), $hasil['teks'] );
		$sandi = $cocok[1];
		sama( true, is_wp_error( wp_authenticate( 'contoh.dewi', 'sandi-lama-1' ) ) );
		sama( 'contoh.dewi', wp_authenticate( 'contoh.dewi', $sandi )->user_login );
		sama( false, wp_validate_auth_cookie( $kuki, 'logged_in' ), 'login lamanya keluar' );
		sama( array( 'dewi@contoh.test' ), array_column( $surat, 'to' ) );
		sama( true, str_contains( isi_surat( $surat ), 'Kata sandimu baru saja diganti petugas' ) );
		sama( false, str_contains( isi_surat( $surat ) . semua_log(), $sandi ), 'kata sandinya tidak ada di email dan log' );
		sama( array( 'user_id' => $akun ), data_log( 'sandi_baru' ) );
	} );
} );

tes( 'P-10 tanpa email, tidak ada yang dikirim dan Lupa kata sandi tidak disebut', function () {
	dengan_akun( function ( array &$surat ) {
		list( $orang ) = peminjam_berakun();
		$surat         = array();
		sama( false, str_contains( petugas_buka( array( 'tampil' => 'sandi-baru', 'id' => $orang ) ), 'Lupa kata sandi' ) );
		$hasil = Akun\sandi_baru( $orang );
		sama( array( 'username', 'sandi' ), array_keys( $hasil ) );
		sama( 0, count( $surat ) );
	} );
} );

tes( 'P-10 akun yang punya izin lain tidak pernah diganti kata sandinya', function () {
	dengan_akun( function () {
		$pesan = 'Akun ini punya izin lain. Minta admin situs yang mengganti kata sandinya.';
		$bos   = wp_insert_user( array( 'user_login' => 'contohbos', 'user_pass' => 'sandi-lama-1', 'role' => 'administrator' ) );
		$orang = peminjam_baru( array( 'nama' => 'Contoh Bos' ) );
		Akun\hubungkan( $orang, 'contohbos' );
		$semua = array( 'administrator' => array( $orang, $bos ) );
		foreach ( array(
			'petugas'   => static fn( \WP_User $u ) => $u->add_role( 'pikat_petugas' ),
			'pj'        => static fn( \WP_User $u ) => $u->add_role( 'pikat_penanggung_jawab' ),
			'kemampuan' => static fn( \WP_User $u ) => $u->add_cap( 'edit_posts' ),
		) as $nama => $naikkan ) {
			$semua[ $nama ] = peminjam_berakun( 'contoh.' . $nama, array( 'nama' => 'Contoh ' . $nama ) );
			$naikkan( get_userdata( $semua[ $nama ][1] ) );
		}
		foreach ( $semua as $nama => list( $orang, $akun ) ) {
			ditolak( fn() => Akun\sandi_baru( $orang ), $pesan );
			$hasil = petugas_kirim( 'pikat_sandi_baru', array( 'id' => $orang ) );
			sama( array( 'error', $pesan ), array( $hasil['jenis'], $hasil['teks'] ), $nama );
			sama( true, wp_check_password( 'sandi-lama-1', get_userdata( $akun )->user_pass, $akun ), $nama );
			$html = petugas_buka( array( 'tampil' => 'lihat', 'id' => $orang ) );
			sama( array( false, true ), array( str_contains( $html, 'tampil=sandi-baru' ), str_contains( $html, $pesan ) ), $nama );
			sama( false, str_contains( petugas_buka( array( 'tampil' => 'sandi-baru', 'id' => $orang ) ), 'pikat_sandi_baru' ), $nama );
		}
	} );
} );

tes( 'P-10 hanya untuk peminjam aktif yang punya akun', function () {
	dengan_akun( function () {
		ditolak( fn() => Akun\sandi_baru( 999 ), 'tidak ditemukan' );
		$tanpa = peminjam_baru( array( 'nama' => 'Contoh Tanpa' ) );
		ditolak( fn() => Akun\sandi_baru( $tanpa ), 'belum punya akun' );
		list( $orang, $akun ) = peminjam_berakun();
		Peminjam\arsipkan( $orang );
		ditolak( fn() => Akun\sandi_baru( $orang ), 'diarsipkan' );
		sama( true, wp_check_password( 'sandi-lama-1', get_userdata( $akun )->user_pass, $akun ) );
		foreach ( array( $tanpa, $orang, 999 ) as $id ) {
			sama( false, str_contains( petugas_buka( array( 'tampil' => 'sandi-baru', 'id' => $id ) ), 'pikat_sandi_baru' ) );
		}
	} );
} );

tes( 'P-10 kata sandi yang gagal dicatat tidak jadi diganti', function () {
	dengan_akun( function () {
		list( $orang, $akun ) = peminjam_berakun();
		ditolak( fn() => dengan_log_rusak( fn() => Akun\sandi_baru( $orang ) ), 'gangguan' );
		sama( 'contoh.dewi', wp_authenticate( 'contoh.dewi', 'sandi-lama-1' )->user_login ?? '' );
	} );
} );

tes( 'P-10 Penanggung jawab dan peminjam tidak bisa membuka atau memakainya', function () {
	dengan_akun( function () {
		list( $orang ) = peminjam_berakun();
		foreach ( array( 'pikat_penanggung_jawab', 'pikat_peminjam', 'subscriber', '' ) as $role ) {
			sama( 403, kode_untuk( $role, 'pikat_sandi_baru' ), $role );
			sama( false, str_contains( sebagai( $role, fn() => buka_situs( array( 'bagian' => 'peminjam', 'tampil' => 'sandi-baru', 'id' => $orang ) ) ), 'Contoh Dewi' ), $role );
		}
		sama( 0, jumlah_log( 'sandi_baru' ) );
	} );
} );
