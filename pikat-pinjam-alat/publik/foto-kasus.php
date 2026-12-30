<?php
/**
 * Menjawab permintaan satu foto kerusakan. Fotonya ada di database, jadi hanya bisa
 * keluar lewat sini, dan hak aksesnya dicek setiap kali (M-5).
 */

namespace Pikat\Publik;

use Pikat\Admin;
use Pikat\Kasus;

defined( 'ABSPATH' ) || exit;

/** @return array{int, string} Kode HTTP dan isinya. Yang tidak berizin juga tidak diberi tahu apakah fotonya ada. */
function jawab_foto( int $id ): array {
	if ( ! current_user_can( 'pikat_pantau' ) ) {
		return array( 403, '' );
	}
	$isi = Kasus\isi_foto( $id );
	return null === $isi ? array( 404, '' ) : array( 200, $isi );
}

function kirim_foto(): never {
	list( $kode, $isi ) = jawab_foto( Admin\angka( Admin\teks_alamat( 'foto' ) ) );
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	// Spasi atau peringatan dari plugin lain akan merusak gambarnya.
	while ( ob_get_level() && ob_end_clean() ) {
		continue;
	}
	// Kalau PHP memampatkannya lagi, Content-Length jadi salah dan gambarnya terpotong.
	ini_set( 'zlib.output_compression', '0' ); // phpcs:ignore WordPress.PHP.IniSet.Risky
	status_header( $kode );
	header( 'Cache-Control: private, no-store' );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'X-Robots-Tag: noindex, nofollow' );
	if ( 200 === $kode ) {
		header( 'Content-Type: image/jpeg' );
	}
	header( 'Content-Length: ' . strlen( $isi ) );
	echo $isi; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- isi JPEG, bukan HTML.
	exit;
}
