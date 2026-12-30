<?php
/**
 * Paket D: nama peminjam tidak bocor lewat arsip penulis WordPress. Akunnya tiruan.
 */

namespace Pikat\Tes;

use Pikat\Akun;

defined( 'ABSPATH' ) || exit;

/** @return array{bool, bool, int} Jawaban filternya, apakah menjadi 404, dan kode HTTP yang dikirim. */
function buka_arsip( array $alamat, bool $sudah = false ): array {
	$kode  = 0;
	$sadap = static function ( string $kepala, int $nomor ) use ( &$kode ): string {
		$kode = $nomor;
		return $kepala;
	};
	$kueri = new \WP_Query( $alamat );
	add_filter( 'status_header', $sadap, 10, 2 );
	try {
		return array( Akun\sembunyikan_arsip( $sudah, $kueri ), $kueri->is_404(), $kode );
	} finally {
		remove_filter( 'status_header', $sadap, 10 );
	}
}

tes( 'Arsip penulis milik akun PIKAT dijawab 404, sama dengan nama yang tidak ada', function () {
	dengan_akun( function () {
		$ditutup = array( true, true, 404 );
		foreach ( array( 'pikat_peminjam', 'pikat_petugas', 'pikat_penanggung_jawab' ) as $role ) {
			$id = wp_insert_user( array( 'user_login' => "contoh.$role", 'user_pass' => 'x', 'user_email' => "$role@contoh.test", 'display_name' => 'Contoh Nama', 'role' => $role ) );
			foreach ( array( array( 'author' => $id ), array( 'author_name' => get_userdata( $id )->user_nicename ), array( 'author' => $id, 'feed' => 'rss2' ), array( 'author' => $id, 's' => 'a' ) ) as $alamat ) {
				sama( $ditutup, buka_arsip( $alamat ), $role . ' ' . wp_json_encode( $alamat ) );
			}
		}
		foreach ( array( array( 'author_name' => 'tidak-ada' ), array( 'author' => 9999 ), array( 'author_name' => 'tidak-ada', 'feed' => 'rss2' ), array( 'author' => 9999, 's' => 'a' ) ) as $alamat ) {
			sama( $ditutup, buka_arsip( $alamat ), wp_json_encode( $alamat ) );
		}
	} );
} );

tes( 'Arsip penulis yang memang menulis, dan halaman selain arsip penulis, tidak berubah', function () {
	dengan_akun( function () {
		$editor = wp_insert_user( array( 'user_login' => 'contoh.editor', 'user_pass' => 'x', 'user_email' => 'editor@contoh.test', 'role' => 'editor' ) );
		$rangkap = wp_insert_user( array( 'user_login' => 'contoh.rangkap', 'user_pass' => 'x', 'user_email' => 'rangkap@contoh.test', 'role' => 'author' ) );
		get_userdata( $rangkap )->add_role( 'pikat_peminjam' );
		// Bukan akun PIKAT, jadi bukan urusan plugin ini.
		$pelanggan = wp_insert_user( array( 'user_login' => 'contoh.pelanggan', 'user_pass' => 'x', 'user_email' => 'pelanggan@contoh.test', 'role' => 'subscriber' ) );
		foreach ( array( get_current_user_id(), $editor, $rangkap, $pelanggan ) as $id ) {
			sama( array( false, false, 0 ), buka_arsip( array( 'author' => $id ) ), "akun $id" );
			sama( array( true, false, 0 ), buka_arsip( array( 'author' => $id ), true ), 'keputusan plugin lain diteruskan' );
		}
		sama( array( false, false, 0 ), buka_arsip( array( 's' => 'contoh' ) ) );
		sama( array( false, false, 0 ), buka_arsip( array() ) );
	} );
	sama( 10, has_filter( 'pre_handle_404', 'Pikat\\Akun\\sembunyikan_arsip' ) );
} );
