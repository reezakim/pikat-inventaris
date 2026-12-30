<?php
/**
 * Membaca dan menulis CSV. Berkas ini tidak tahu apa pun tentang barang atau peminjam.
 */

namespace Pikat\Csv;

use Pikat\Gagal;
use Pikat\Teks;

defined( 'ABSPATH' ) || exit;

const BYTE_MAKSIMAL  = MB_IN_BYTES;
const BARIS_MAKSIMAL = 2000;

const BOM = "\xEF\xBB\xBF";

/** Yang dianggap rumus oleh Excel kalau berada di depan (L-4). */
const AWAL_RUMUS = '[=+\-@\t\r\n]';

/** Baris buatan di ujung berkas. Kalau tidak terbaca utuh, berarti ada tanda petik yang belum ditutup. */
const PENANDA = '#ujung-berkas-pikat#';

/**
 * Nomor barisnya sama dengan nomor baris di Excel, jadi baris kosong ikut dihitung dan
 * isian yang berisi pindah baris tetap dihitung satu.
 *
 * @param string[] $wajib Kolom yang harus ada.
 * @param string[] $lain  Kolom yang boleh tidak ada.
 * @return array{baris: array<int, array{no: int, isi: array<string, string>, lebih: bool}>, diabaikan: string[]}
 *         lebih berarti isiannya lebih banyak dari judulnya, biasanya karena ada pemisah di dalam isian.
 */
function baca( string $teks, array $wajib, array $lain ): array {
	$semua = pecah( rapikan( $teks ) );
	$judul = array_shift( $semua );
	list( $kolom, $diabaikan ) = kenali_kolom( $judul, $wajib, $lain );

	$baris = array();
	foreach ( $semua as $sel ) {
		$isi = array();
		foreach ( $kolom as $ke => $nama ) {
			$isi[ $nama ] = buang_petik( $sel['isi'][ $ke ] ?? '' );
		}
		$baris[] = array(
			'no'    => $sel['no'],
			'isi'   => $isi,
			'lebih' => ! kosong( array_slice( $sel['isi'], count( $judul['isi'] ) ) ),
		);
	}
	if ( ! $baris ) {
		throw new Gagal( __( 'Berkasnya hanya berisi judul kolom, belum ada isinya.', 'pikat-pinjam-alat' ) );
	}
	if ( count( $baris ) > BARIS_MAKSIMAL ) {
		/* translators: 1: jumlah baris terbanyak, 2: jumlah baris di berkasnya. */
		throw new Gagal( sprintf( __( 'Sekali impor paling banyak %1$s baris, dan berkas ini punya %2$s. Pecah menjadi beberapa berkas.', 'pikat-pinjam-alat' ), Teks\jumlah( BARIS_MAKSIMAL ), Teks\jumlah( count( $baris ) ) ) );
	}
	return compact( 'baris', 'diabaikan' );
}

/** Menolak yang bukan teks UTF-8, lalu menyamakan bentuknya. */
function rapikan( string $teks ): string {
	$simpan_ulang = __( 'Buka di Excel, pilih Simpan Sebagai, lalu pilih CSV UTF-8. Di Google Sheets, pilih Download, lalu Comma Separated Values.', 'pikat-pinjam-alat' );
	if ( str_starts_with( $teks, 'PK' ) || str_starts_with( $teks, "\xD0\xCF\x11\xE0" ) ) {
		throw new Gagal( __( 'Ini berkas Excel, bukan CSV.', 'pikat-pinjam-alat' ) . ' ' . $simpan_ulang );
	}
	if ( strlen( $teks ) > BYTE_MAKSIMAL ) {
		throw new Gagal( pesan_besar() );
	}
	$teks = str_starts_with( $teks, BOM ) ? substr( $teks, strlen( BOM ) ) : $teks;
	// U+FFFD adalah bekas huruf yang sudah rusak sebelum berkasnya sampai di sini.
	if ( ! mb_check_encoding( $teks, 'UTF-8' ) || str_contains( $teks, "\u{FFFD}" ) || str_contains( $teks, "\0" ) ) {
		throw new Gagal( __( 'Ada huruf yang rusak, karena berkasnya bukan UTF-8.', 'pikat-pinjam-alat' ) . ' ' . $simpan_ulang );
	}
	if ( kosong( array( $teks ) ) ) {
		throw new Gagal( __( 'Berkasnya kosong.', 'pikat-pinjam-alat' ) );
	}
	// Excel di Windows memakai CRLF, dan Excel lama di Mac hanya CR, yang tidak dikenal fgetcsv().
	return str_replace( array( "\r\n", "\r" ), "\n", $teks );
}

/** @return array<int, array{no: int, isi: string[]}> Baris yang berisi saja. Yang pertama adalah judulnya. */
function pecah( string $teks ): array {
	$berkas = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- di ingatan, bukan berkas.
	fwrite( $berkas, $teks . "\n" . PENANDA ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	rewind( $berkas );
	$pemisah = null;
	$hasil   = array();
	$no      = 0;
	$utuh    = false;
	while ( true ) {
		$awal = ftell( $berkas );
		// Escape kosong. Bawaannya garis miring terbalik, dan itu menelan baris sesudah isian yang diakhiri "\".
		$isi = fgetcsv( $berkas, null, $pemisah ?? ',', '"', '' );
		if ( false === $isi ) {
			break;
		}
		++$no;
		if ( array( PENANDA ) === $isi ) {
			$utuh = true;
			break;
		}
		$isi = array_map( 'strval', $isi );
		if ( null === $pemisah && ! kosong( $isi ) ) {
			// Excel berbahasa Indonesia memakai titik koma. Yang memecah judulnya lebih banyak yang dipakai.
			fseek( $berkas, $awal );
			$titik_koma = array_map( 'strval', fgetcsv( $berkas, null, ';', '"', '' ) );
			$pemisah    = count( $titik_koma ) > count( $isi ) ? ';' : ',';
			if ( ',' === $pemisah ) {
				fseek( $berkas, $awal );
				fgetcsv( $berkas, null, ',', '"', '' );
			} else {
				$isi = $titik_koma;
			}
		}
		// Baris yang hanya berisi pemisah juga kosong. Excel sering menyisakannya di ujung.
		$hanya_pemisah = kosong( array_map( static fn( $s ) => trim( $s, ',;' ), $isi ) );
		if ( ! $hanya_pemisah ) {
			$hasil[] = compact( 'no', 'isi' );
		}
	}
	fclose( $berkas ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( ! $utuh ) {
		/* translators: %d: nomor baris. */
		throw new Gagal( sprintf( __( 'Ada tanda petik dua yang tidak ditutup di baris %d, jadi baris sesudahnya ikut terbaca sebagai satu isian. Betulkan dulu tanda petiknya.', 'pikat-pinjam-alat' ), $no ) );
	}
	if ( ! $hasil ) {
		throw new Gagal( __( 'Berkasnya kosong.', 'pikat-pinjam-alat' ) );
	}
	return $hasil;
}

/** @return array{array<int, string>, string[]} Urutan kolom => namanya, dan judul yang tidak dikenal. */
function kenali_kolom( array $judul, array $wajib, array $lain ): array {
	$dikenal = array();
	foreach ( array( ...$wajib, ...$lain ) as $nama ) {
		$dikenal[ kunci_judul( $nama ) ] = $nama;
	}
	$kolom     = array();
	$diabaikan = array();
	foreach ( $judul['isi'] as $ke => $tulisan ) {
		$nama = $dikenal[ kunci_judul( $tulisan ) ] ?? null;
		if ( null === $nama ) {
			$diabaikan[] = Teks\bersihkan( $tulisan );
		} elseif ( in_array( $nama, $kolom, true ) ) {
			/* translators: %s: judul kolom. */
			throw new Gagal( sprintf( __( 'Kolom "%s" ada dua kali. Hapus salah satunya.', 'pikat-pinjam-alat' ), $nama ) );
		} else {
			$kolom[ $ke ] = $nama;
		}
	}
	$kurang = array_diff( $wajib, $kolom );
	if ( $kurang ) {
		$daftar = '"' . implode( '", "', $kurang ) . '"';
		throw new Gagal(
			$kolom
				/* translators: %s: daftar judul kolom. */
				? sprintf( __( 'Kolom %s belum ada. Tambahkan judulnya di baris pertama.', 'pikat-pinjam-alat' ), $daftar )
				/* translators: %s: daftar judul kolom. */
				: sprintf( __( 'Baris pertama harus berisi judul kolom, paling sedikit %s. Unduh contohnya untuk melihat bentuknya.', 'pikat-pinjam-alat' ), $daftar )
		);
	}
	return array( $kolom, array_values( array_filter( $diabaikan, static fn( $t ) => '' !== $t ) ) );
}

function kunci_judul( string $judul ): string {
	return (string) preg_replace( '/[\s_]+/u', '', mb_strtolower( $judul ) );
}

function kosong( array $sel ): bool {
	return '' === Teks\bersihkan( implode( '', $sel ) );
}

/**
 * Yang aslinya sudah diawali petik satu lalu tanda rumus juga diberi petik lagi. Tanpa itu
 * buang_petik() akan membuang petik yang memang miliknya.
 */
function beri_petik( string $sel ): string {
	return preg_match( "/^'*" . AWAL_RUMUS . '/', $sel ) ? "'" . $sel : $sel;
}

function buang_petik( string $sel ): string {
	return (string) preg_replace( "/^'(?='*" . AWAL_RUMUS . ')/', '', $sel );
}

/**
 * @param string[]             $judul
 * @param array<int, string[]> $baris
 * @param string               $pemisah Titik koma, atau koma untuk Excel berbahasa Inggris.
 */
function tulis( array $judul, array $baris, string $pemisah ): string {
	$berkas = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- di ingatan, bukan berkas.
	// Tanpa BOM, Excel mengira berkasnya bukan UTF-8 dan merusak huruf seperti é.
	fwrite( $berkas, BOM ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	foreach ( array( $judul, ...$baris ) as $satu ) {
		fputcsv( $berkas, array_map( static fn( $sel ) => beri_petik( (string) $sel ), $satu ), $pemisah, '"', '', "\r\n" );
	}
	rewind( $berkas );
	$teks = stream_get_contents( $berkas );
	fclose( $berkas ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	return $teks;
}

function pesan_besar(): string {
	/* translators: 1: ukuran berkas, 2: jumlah baris. */
	return sprintf( __( 'Berkasnya terlalu besar. Paling besar %1$s dan %2$s baris. Pecah menjadi beberapa berkas.', 'pikat-pinjam-alat' ), '1 MB', Teks\jumlah( BARIS_MAKSIMAL ) );
}
