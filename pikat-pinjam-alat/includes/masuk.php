<?php
/**
 * Login yang gagal dari form di halaman PIKAT dikembalikan ke halaman itu.
 *
 * Yang memeriksa sandinya tetap wp-login.php, supaya pengaman login dari WordPress
 * dan plugin lain tetap berlaku.
 */

namespace Pikat\Masuk;

use Pikat\Halaman;

defined( 'ABSPATH' ) || exit;

/** Sebab lain, misalnya akun dikunci plugin keamanan, dijelaskan wp-login.php sendiri. */
const SALAH_ISI = array( 'incorrect_password', 'invalid_username', 'invalid_email', 'invalidcombo', 'authentication_failed', 'empty_username', 'empty_password' );

function kembalikan( \WP_Error $error, string $tujuan ): \WP_Error {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- form login WordPress memang tanpa nonce.
	$dari_pikat = isset( $_POST['pikat_masuk'] );
	$kembali    = $dari_pikat && in_array( $error->get_error_code(), SALAH_ISI, true ) ? alamat_kembali( $tujuan ) : '';
	if ( '' !== $kembali ) {
		wp_safe_redirect( $kembali );
		exit;
	}
	return $error;
}

/** Sebabnya sengaja tidak dirinci, supaya orang lain tidak bisa menebak nama pengguna yang ada. */
function alamat_kembali( string $tujuan ): string {
	$id = Halaman\id();
	if ( ! $id || strtok( $tujuan, '?' ) !== strtok( get_permalink( $id ), '?' ) ) {
		return '';
	}
	return add_query_arg( 'masuk', 'gagal', $tujuan );
}
