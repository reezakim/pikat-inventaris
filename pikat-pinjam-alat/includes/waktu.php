<?php
/**
 * Waktu untuk alat: disimpan dalam UTC, ditampilkan menurut zona waktu situs.
 */

namespace Pikat\Waktu;

use Pikat\Gagal;

defined( 'ABSPATH' ) || exit;

const FORMAT_DB   = 'Y-m-d H:i:s';
const FORMAT_FORM = 'Y-m-d\TH:i';

/** Sekarang dalam UTC. Bentuknya bisa langsung dibandingkan sebagai teks. */
function sekarang(): string {
	return current_time( 'mysql', true );
}

/** Mengubah isian datetime-local menjadi UTC. */
function dari_form( string $isian, string $label ): string {
	if ( '' === $isian ) {
		/* translators: %s: nama isian. */
		throw new Gagal( sprintf( __( '%s wajib diisi.', 'pikat-pinjam-alat' ), $label ) );
	}
	$waktu = \DateTimeImmutable::createFromFormat( '!' . FORMAT_FORM, $isian, wp_timezone() );
	// PHP menggeser 31 Februari menjadi 3 Maret tanpa protes, jadi hasilnya dicocokkan lagi.
	if ( ! $waktu || $waktu->format( FORMAT_FORM ) !== $isian ) {
		/* translators: %s: nama isian. */
		throw new Gagal( sprintf( __( '%s tidak dikenali. Pilih tanggal dan jamnya lagi.', 'pikat-pinjam-alat' ), $label ) );
	}
	return $waktu->setTimezone( new \DateTimeZone( 'UTC' ) )->format( FORMAT_DB );
}

function untuk_form( string $utc ): string {
	return lokal( $utc )->format( FORMAT_FORM );
}

/** Misalnya "Hari ini 15.00" atau "5 Januari 2027 15.00". */
function tampil( string $utc, ?string $sekarang = null ): string {
	$waktu    = lokal( $utc );
	$hari_ini = lokal( $sekarang ?? sekarang() );
	$dekat    = array(
		$hari_ini->modify( '-1 day' )->format( 'Y-m-d' ) => __( 'Kemarin', 'pikat-pinjam-alat' ),
		$hari_ini->format( 'Y-m-d' )                     => __( 'Hari ini', 'pikat-pinjam-alat' ),
		$hari_ini->modify( '+1 day' )->format( 'Y-m-d' ) => __( 'Besok', 'pikat-pinjam-alat' ),
	);
	$tanggal = $dekat[ $waktu->format( 'Y-m-d' ) ]
		?? $waktu->format( 'j' ) . ' ' . nama_bulan( (int) $waktu->format( 'n' ) ) . ' ' . $waktu->format( 'Y' );

	return $tanggal . ' ' . $waktu->format( 'H.i' );
}

/** Untuk di tengah kalimat: "sampai hari ini 15.00". */
function tampil_kalimat( string $utc ): string {
	return lcfirst( tampil( $utc ) );
}

function lokal( string $utc ): \DateTimeImmutable {
	return ( new \DateTimeImmutable( $utc, new \DateTimeZone( 'UTC' ) ) )->setTimezone( wp_timezone() );
}

/** Tidak memakai wp_date(), karena nama bulannya ikut bahasa situs, bukan bahasa plugin. */
function nama_bulan( int $bulan ): string {
	return array(
		1  => __( 'Januari', 'pikat-pinjam-alat' ),
		2  => __( 'Februari', 'pikat-pinjam-alat' ),
		3  => __( 'Maret', 'pikat-pinjam-alat' ),
		4  => __( 'April', 'pikat-pinjam-alat' ),
		5  => __( 'Mei', 'pikat-pinjam-alat' ),
		6  => __( 'Juni', 'pikat-pinjam-alat' ),
		7  => __( 'Juli', 'pikat-pinjam-alat' ),
		8  => __( 'Agustus', 'pikat-pinjam-alat' ),
		9  => __( 'September', 'pikat-pinjam-alat' ),
		10 => __( 'Oktober', 'pikat-pinjam-alat' ),
		11 => __( 'November', 'pikat-pinjam-alat' ),
		12 => __( 'Desember', 'pikat-pinjam-alat' ),
	)[ $bulan ];
}
