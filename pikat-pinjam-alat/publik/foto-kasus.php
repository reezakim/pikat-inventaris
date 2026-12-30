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
	Admin\kirim_berkas( $kode, $isi, 200 === $kode ? array( 'Content-Type' => 'image/jpeg' ) : array() );
}
