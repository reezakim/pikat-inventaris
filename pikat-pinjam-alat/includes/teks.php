<?php
/**
 * Membersihkan dan memeriksa isian teks.
 */

namespace Pikat\Teks;

use Pikat\Gagal;

defined( 'ABSPATH' ) || exit;

/**
 * sanitize_text_field() membuang apa pun yang mirip tag, jadi "Kabel <2m>"
 * diam-diam menjadi "Kabel". Di sini teksnya dipertahankan dan hanya karakter
 * rusak yang dibuang. Aman, karena setiap teks di-escape saat ditampilkan.
 */
function bersihkan( mixed $nilai ): string {
	return trim( (string) preg_replace( '/[\s\p{Cc}]+/u', ' ', utf8_sah( $nilai ) ) );
}

/** Sama seperti bersihkan(), tapi pindah barisnya dipertahankan. */
function bersihkan_paragraf( mixed $nilai ): string {
	$teks = str_replace( array( "\r\n", "\r" ), "\n", utf8_sah( $nilai ) );
	return trim( (string) preg_replace( '/[^\P{Cc}\n]+/u', ' ', $teks ) );
}

function utf8_sah( mixed $nilai ): string {
	return is_scalar( $nilai ) ? wp_check_invalid_utf8( (string) $nilai ) : '';
}

function wajib( string $nilai, string $label, int $maksimal ): string {
	$nilai = trim( $nilai );
	if ( '' === $nilai ) {
		/* translators: %s: nama isian. */
		throw new Gagal( sprintf( __( '%s wajib diisi.', 'pikat-pinjam-alat' ), $label ) );
	}
	return batasi( $nilai, $label, $maksimal );
}

/** Isian kosong disimpan sebagai NULL, supaya "tidak diisi" hanya punya satu bentuk. */
function opsional( string $nilai, string $label, int $maksimal ): ?string {
	$nilai = trim( $nilai );
	return '' === $nilai ? null : batasi( $nilai, $label, $maksimal );
}

/** Ditolak, bukan dipotong, supaya petugas tahu ada bagian yang tidak muat. */
function batasi( string $nilai, string $label, int $maksimal ): string {
	if ( mb_strlen( $nilai ) > $maksimal ) {
		/* translators: 1: nama isian, 2: jumlah karakter. */
		throw new Gagal( sprintf( __( '%1$s paling panjang %2$d karakter.', 'pikat-pinjam-alat' ), $label, $maksimal ) );
	}
	return $nilai;
}

/**
 * Semua jumlah barang ditulis lewat sini, di halaman maupun email: "2 Router" untuk alat,
 * "20 meter Kabel UTP" untuk barang habis pakai.
 *
 * @param string|null $satuan Kosong berarti dihitung per unit.
 */
function jumlah( int $jumlah, ?string $satuan = null, string $nama = '' ): string {
	return implode( ' ', array_filter( array( number_format( $jumlah, 0, ',', '.' ), $satuan, $nama ), static fn( $t ) => null !== $t && '' !== $t ) );
}
