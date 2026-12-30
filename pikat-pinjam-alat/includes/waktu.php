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

/** Sekian jam setelah satu waktu UTC. Minus berarti sebelumnya. */
function geser( string $utc, int $jam ): string {
	return gmdate( FORMAT_DB, strtotime( $utc . ' UTC' ) + $jam * HOUR_IN_SECONDS );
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

/**
 * Rentang tanggal menurut jam situs. "Sampai" berarti sampai akhir hari itu.
 *
 * @param string $mulai  Y-m-d. Kosong berarti 30 hari terakhir.
 * @return object mulai dan sampai untuk ditampilkan, dari dan sebelum dalam UTC untuk kueri,
 *                dan hari, yaitu jumlah harinya.
 */
function rentang( string $mulai, string $sampai ): object {
	$akhir = '' === $sampai ? lokal( sekarang() )->setTime( 0, 0 ) : tanggal( $sampai );
	$awal  = '' === $mulai ? $akhir->modify( '-29 days' ) : tanggal( $mulai );
	if ( $awal > $akhir ) {
		throw new Gagal( __( 'Rentang tanggalnya terbalik. Tanggal mulai harus sebelum tanggal sampai.', 'pikat-pinjam-alat' ) );
	}
	$utc = static fn( \DateTimeImmutable $hari ) => $hari->setTimezone( new \DateTimeZone( 'UTC' ) )->format( FORMAT_DB );
	return (object) array(
		'mulai'   => $awal->format( 'Y-m-d' ),
		'sampai'  => $akhir->format( 'Y-m-d' ),
		'dari'    => $utc( $awal ),
		'sebelum' => $utc( $akhir->modify( '+1 day' ) ),
		'hari'    => (int) $awal->diff( $akhir )->days + 1,
	);
}

/** Pukul 00.00 di tanggal itu, menurut jam situs. */
function tanggal( string $isian ): \DateTimeImmutable {
	$hari = \DateTimeImmutable::createFromFormat( '!Y-m-d', $isian, wp_timezone() );
	if ( ! $hari || $hari->format( 'Y-m-d' ) !== $isian ) {
		/* translators: %s: tanggal yang ditulis. */
		throw new Gagal( sprintf( __( 'Tanggal "%s" tidak dikenali. Pilih lagi dari kalendernya.', 'pikat-pinjam-alat' ), $isian ) );
	}
	return $hari;
}

function untuk_form( string $utc ): string {
	return lokal( $utc )->format( FORMAT_FORM );
}

/** Misalnya "Hari ini 15.00", "Kamis 15.00", atau "5 Januari 2027 15.00". */
function tampil( string $utc, ?string $sekarang = null ): string {
	$waktu    = lokal( $utc );
	$hari_ini = lokal( $sekarang ?? sekarang() );
	$dekat    = array(
		$hari_ini->modify( '-1 day' )->format( 'Y-m-d' ) => __( 'Kemarin', 'pikat-pinjam-alat' ),
		$hari_ini->format( 'Y-m-d' )                     => __( 'Hari ini', 'pikat-pinjam-alat' ),
		$hari_ini->modify( '+1 day' )->format( 'Y-m-d' ) => __( 'Besok', 'pikat-pinjam-alat' ),
	);
	// Berhenti di 6 hari, karena hari ke-7 namanya sama dengan hari ini.
	for ( $i = 2; $i <= 6; $i++ ) {
		$hari = $hari_ini->modify( "+$i day" );
		$dekat[ $hari->format( 'Y-m-d' ) ] = nama_hari( (int) $hari->format( 'N' ) );
	}
	$tanggal = $dekat[ $waktu->format( 'Y-m-d' ) ]
		?? $waktu->format( 'j' ) . ' ' . nama_bulan( (int) $waktu->format( 'n' ) ) . ' ' . $waktu->format( 'Y' );

	return $tanggal . ' ' . $waktu->format( 'H.i' );
}

/** Untuk di tengah kalimat: "sampai hari ini 15.00". Nama hari tetap berhuruf besar. */
function tampil_kalimat( string $utc, ?string $sekarang = null ): string {
	$teks = tampil( $utc, $sekarang );
	return in_array( strtok( $teks, ' ' ), array_map( __NAMESPACE__ . '\\nama_hari', range( 1, 7 ) ), true ) ? $teks : lcfirst( $teks );
}

/** Lengkap dengan harinya, misalnya "Senin, 4 Januari 2027 15.00", karena dibaca orang di hari lain. */
function tampil_lengkap( string $utc ): string {
	$waktu = lokal( $utc );
	return sprintf( '%s, %s %s %s', nama_hari( (int) $waktu->format( 'N' ) ), $waktu->format( 'j' ), nama_bulan( (int) $waktu->format( 'n' ) ), $waktu->format( 'Y H.i' ) );
}

/** Lama kasar dengan satu satuan terbesar, misalnya "3 jam". */
function lama( int $detik ): string {
	if ( $detik >= DAY_IN_SECONDS ) {
		/* translators: %d: jumlah hari. */
		return sprintf( __( '%d hari', 'pikat-pinjam-alat' ), intdiv( $detik, DAY_IN_SECONDS ) );
	}
	if ( $detik >= HOUR_IN_SECONDS ) {
		/* translators: %d: jumlah jam. */
		return sprintf( __( '%d jam', 'pikat-pinjam-alat' ), intdiv( $detik, HOUR_IN_SECONDS ) );
	}
	/* translators: %d: jumlah menit. */
	return sprintf( __( '%d menit', 'pikat-pinjam-alat' ), max( 1, intdiv( $detik, MINUTE_IN_SECONDS ) ) );
}

/** Lama sejak satu waktu yang sudah lewat. */
function lama_sejak( string $utc ): string {
	return lama( lokal( sekarang() )->getTimestamp() - lokal( $utc )->getTimestamp() );
}

function lokal( string $utc ): \DateTimeImmutable {
	return ( new \DateTimeImmutable( $utc, new \DateTimeZone( 'UTC' ) ) )->setTimezone( wp_timezone() );
}

function nama_hari( int $hari ): string {
	return array(
		1 => __( 'Senin', 'pikat-pinjam-alat' ),
		2 => __( 'Selasa', 'pikat-pinjam-alat' ),
		3 => __( 'Rabu', 'pikat-pinjam-alat' ),
		4 => __( 'Kamis', 'pikat-pinjam-alat' ),
		5 => __( 'Jumat', 'pikat-pinjam-alat' ),
		6 => __( 'Sabtu', 'pikat-pinjam-alat' ),
		7 => __( 'Minggu', 'pikat-pinjam-alat' ),
	)[ $hari ];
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
