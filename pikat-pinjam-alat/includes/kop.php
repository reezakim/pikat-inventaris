<?php
/**
 * Kop dan penanda tangan untuk cetakan (L-6). Terpisah dari Pengaturan, karena di sana semua
 * nilainya angka dan ikut ditulis ke log, sedangkan ini berisi nama dan NIP.
 */

namespace Pikat\Kop;

use Pikat\Database;
use Pikat\Teks;

defined( 'ABSPATH' ) || exit;

const OPSI = 'pikat_kop';

const PENANDA_KOSONG = array( 'jabatan' => '', 'nama' => '', 'nomor' => '' );

const KOSONG = array(
	'baris'   => array( '', '', '' ),
	'kota'    => '',
	'penanda' => array( PENANDA_KOSONG, PENANDA_KOSONG, PENANDA_KOSONG ),
);

/** Selalu berbentuk lengkap, walaupun opsinya belum ada atau diubah dari luar. */
function ambil(): array {
	return rapikan( get_option( OPSI, array() ) );
}

function rapikan( mixed $isi ): array {
	$isi     = is_array( $isi ) ? $isi : array();
	$teks    = static fn( mixed $nilai ): string => Teks\bersihkan( $nilai );
	$baris   = is_array( $isi['baris'] ?? null ) ? $isi['baris'] : array();
	$penanda = is_array( $isi['penanda'] ?? null ) ? $isi['penanda'] : array();
	$hasil   = KOSONG;
	$hasil['kota'] = $teks( $isi['kota'] ?? '' );
	foreach ( array_keys( KOSONG['baris'] ) as $ke ) {
		$hasil['baris'][ $ke ] = $teks( $baris[ $ke ] ?? '' );
	}
	foreach ( array_keys( KOSONG['penanda'] ) as $ke ) {
		foreach ( array_keys( PENANDA_KOSONG ) as $kolom ) {
			$hasil['penanda'][ $ke ][ $kolom ] = $teks( is_array( $penanda[ $ke ] ?? null ) ? $penanda[ $ke ][ $kolom ] ?? '' : '' );
		}
	}
	return $hasil;
}

function simpan( array $isian ): void {
	$baru = rapikan( $isian );
	array_walk_recursive( $baru, static fn( string $teks ) => Teks\batasi( $teks, __( 'Setiap isian kop dan penanda tangan', 'pikat-pinjam-alat' ), 191 ) );
	if ( $baru === ambil() ) {
		return;
	}
	update_option( OPSI, $baru, false );
	// Isinya nama orang, jadi yang dicatat hanya bahwa kopnya diubah (U-1).
	Database\catat( 'ubah_kop', 'pengaturan', 0 );
}

/** Yang kosong dilewati selama ada yang terisi. Kalau semuanya kosong, semuanya jadi garis. @return string[] */
function baris_cetak( array $kop ): array {
	return array_values( array_filter( $kop['baris'], static fn( $b ) => '' !== $b ) ) ?: $kop['baris'];
}

/** Tanpa satu pun penanda tangan, disediakan satu tempat untuk ditulis tangan. @return array[] */
function penanda_cetak( array $kop ): array {
	return array_values( array_filter( $kop['penanda'], static fn( $p ) => PENANDA_KOSONG !== $p ) ) ?: array( PENANDA_KOSONG );
}
