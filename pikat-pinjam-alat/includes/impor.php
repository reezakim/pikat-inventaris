<?php
/**
 * Impor barang, stok, dan peminjam dari CSV (L-1 sampai L-3, L-8 sampai L-13).
 *
 * periksa() hanya membaca, dan dipanggil dua kali: saat pratinjaunya dilihat dan saat disimpan.
 * Yang tersimpan adalah hasil pemeriksaan kedua, setelah dipastikan sama dengan yang dilihat.
 */

namespace Pikat\Impor;

use Pikat\Csv;
use Pikat\Database;
use Pikat\Gagal;
use Pikat\Jenis;
use Pikat\Kasus;
use Pikat\Kategori;
use Pikat\Peminjam;
use Pikat\Stok;
use Pikat\Teks;
use Pikat\Tempat;
use Pikat\Unit;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

const JENIS = array( 'barang', 'stok', 'peminjam' );

const KOLOM = array(
	'barang'   => array(
		'wajib' => array( 'nomor', 'jenis', 'tempat' ),
		'lain'  => array( 'kategori', 'merek', 'spesifikasi', 'izin', 'kelengkapan', 'catatan', 'kerusakan' ),
	),
	'stok'     => array(
		'wajib' => array( 'jenis', 'satuan', 'tempat', 'jumlah' ),
		'lain'  => array( 'kategori', 'merek', 'izin', 'batas_menipis' ),
	),
	'peminjam' => array(
		'wajib' => array( 'nama', 'identitas' ),
		'lain'  => array( 'kelompok', 'golongan', 'whatsapp', 'email', 'catatan' ),
	),
);

/** Yang boleh berisi beberapa baris. */
const PARAGRAF = array( 'spesifikasi', 'catatan', 'kerusakan' );

const PER_HALAMAN = 50;

/** Untuk unit yang memang tidak punya kelengkapan. Kolom yang kosong berarti memakai yang baku. */
const TANPA_KELENGKAPAN = 'tanpa';

/** @return int ID pratinjau. Yang lama milik orang yang sama digantikan. */
function unggah( string $jenis, string $csv ): int {
	global $wpdb;
	if ( ! in_array( $jenis, JENIS, true ) ) {
		throw new Gagal( __( 'Pilih dulu isi berkasnya: barang, stok, atau peminjam.', 'pikat-pinjam-alat' ) );
	}
	$isi  = Csv\baca( $csv, KOLOM[ $jenis ]['wajib'], KOLOM[ $jenis ]['lain'] );
	$data = array(
		'user_id'     => get_current_user_id(),
		'jenis'       => $jenis,
		'isi'         => wp_json_encode( $isi ),
		'dibuat_pada' => Waktu\sekarang(),
	);
	Database\tulis( static fn() => $wpdb->replace( Database\tabel( 'impor' ), $data ) );
	return (int) $wpdb->insert_id;
}

/**
 * Milik orang lain dijawab sama dengan yang tidak ada, karena isinya bisa memuat nomor WhatsApp.
 *
 * @return object|null id, jenis, baris, dan diabaikan.
 */
function milik( int $id ): ?object {
	global $wpdb;
	$impor = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND user_id = %d', Database\tabel( 'impor' ), $id, get_current_user_id() ) );
	return $impor ? (object) ( array( 'id' => (int) $impor->id, 'jenis' => $impor->jenis ) + json_decode( $impor->isi, true ) ) : null;
}

function batal( int $id ): void {
	Database\hapus( 'impor', array( 'id' => $id, 'user_id' => get_current_user_id() ) );
}

/** Penanda seluruh hasil pemeriksaan. Berbeda berarti yang akan disimpan bukan lagi yang dilihat (L-10). */
function sidik( array $hasil ): string {
	return hash( 'sha256', (string) wp_json_encode( $hasil ) );
}

/** @return array{kategori: string[], tempat: string[], jenis: string[]} Yang akan dibuatkan (L-9). */
function nama_baru( array $hasil ): array {
	return array_map( static fn( $baru ) => array_values( array_column( $baru, 'nama' ) ), $hasil['baru'] );
}

/**
 * Tidak mengubah apa pun.
 *
 * @param array $baris Dari Csv\baca().
 * @return array{baris: array<int, array>, jumlah: array<string, int>, baru: array<string, array>}
 *         Setiap baris punya no, hasil (baru, lewat, atau salah), sebab, peringatan, dan data.
 */
function periksa( string $jenis, array $baris ): array {
	$baris = array_map( __NAMESPACE__ . '\\rapikan_baris', $baris );
	$hasil = match ( $jenis ) {
		'barang'   => periksa_barang( $baris ),
		'stok'     => periksa_stok( $baris ),
		'peminjam' => periksa_peminjam( $baris ),
	};
	$jumlah = array_count_values( array_column( $hasil['baris'], 'hasil' ) );
	return $hasil + array(
		'jumlah' => array(
			'baru'  => $jumlah['baru'] ?? 0,
			'lewat' => $jumlah['lewat'] ?? 0,
			'salah' => $jumlah['salah'] ?? 0,
		),
	);
}

/** @return object no, sebab, dan semua kolom. Yang tidak ada di berkasnya menjadi kosong. */
function rapikan_baris( array $baris ): object {
	$isi = array_fill_keys( array( 'nomor', 'jenis', 'tempat', 'kategori', 'merek', 'spesifikasi', 'izin', 'kelengkapan', 'catatan', 'kerusakan', 'satuan', 'jumlah', 'batas_menipis', 'nama', 'identitas', 'kelompok', 'golongan', 'whatsapp', 'email' ), '' );
	foreach ( $baris['isi'] as $kolom => $teks ) {
		$isi[ $kolom ] = in_array( $kolom, PARAGRAF, true ) ? Teks\bersihkan_paragraf( $teks ) : Teks\bersihkan( $teks );
	}
	$sebab = $baris['lebih']
		? array( __( 'Isiannya lebih banyak dari judul kolomnya, biasanya karena ada koma atau titik koma di dalam isian. Apit isian itu dengan tanda petik dua.', 'pikat-pinjam-alat' ) )
		: array();
	return (object) ( array( 'no' => $baris['no'], 'sebab' => $sebab ) + $isi );
}

/** Untuk membandingkan nama. Kunci unik database yang tetap memutuskan, ini hanya supaya pesannya lebih awal. */
function samakan( string $teks ): string {
	return mb_strtolower( remove_accents( $teks ) );
}

/** Menampung penolakannya, supaya semua kesalahan satu baris tampil sekaligus. */
function coba( object $baris, callable $kerja ): mixed {
	try {
		return $kerja();
	} catch ( Gagal $e ) {
		$baris->sebab[] = $e->getMessage();
		return null;
	}
}

/** Excel mengubah angka panjang menjadi 6,28123E+12, dan angka aslinya sudah hilang. */
function tolak_angka_excel( object $baris, string $kolom, string $label ): void {
	if ( preg_match( '/^[0-9]([.,][0-9]+)?E\+[0-9]+$/i', $baris->$kolom ) ) {
		/* translators: 1: nama kolom, 2: isinya. */
		$baris->sebab[] = sprintf( __( '%1$s "%2$s" sudah diubah Excel. Jadikan kolomnya Teks lewat Format Sel, lalu ketik ulang angkanya.', 'pikat-pinjam-alat' ), $label, $baris->$kolom );
	}
}

/**
 * @param array<string, int> $sudah Kunci yang sudah ditemui => nomor barisnya.
 * @return bool Benar kalau baris ini mengulang baris lain di berkas yang sama.
 */
function dobel( object $baris, array &$sudah, string $kunci, string $sebutan ): bool {
	if ( isset( $sudah[ $kunci ] ) ) {
		/* translators: 1: misalnya Nomor unit "RTR-01", 2: nomor baris. */
		$baris->sebab[] = sprintf( __( '%1$s ditulis dua kali di berkas ini, yang pertama di baris %2$d.', 'pikat-pinjam-alat' ), $sebutan, $sudah[ $kunci ] );
		return true;
	}
	$sudah[ $kunci ] = $baris->no;
	return false;
}

function hasil_lewat( object $baris, string $sebab ): array {
	return array( 'no' => $baris->no, 'hasil' => 'lewat', 'sebab' => array( $sebab ), 'peringatan' => array(), 'data' => null );
}

function hasil_periksa( object $baris, ?array $data, array $peringatan = array() ): array {
	return array(
		'no'         => $baris->no,
		'hasil'      => $baris->sebab ? 'salah' : 'baru',
		'sebab'      => $baris->sebab,
		'peringatan' => $peringatan,
		'data'       => $baris->sebab ? null : $data,
	);
}

/** Semua yang sudah ada, sekali ambil. @return array<string, object[]> */
function yang_ada(): array {
	$hasil = array();
	foreach ( array( 'kategori', 'tempat', 'jenis' ) as $tabel ) {
		$hasil[ $tabel ] = array_column( array_map( static fn( $b ) => array( samakan( $b->nama ), $b ), semua( $tabel ) ), 1, 0 );
	}
	return $hasil;
}

function semua( string $tabel ): array {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id', Database\tabel( $tabel ) ) );
}

function periksa_barang( array $semua ): array {
	$ada    = yang_ada();
	$unit   = array();
	$sudah  = array();
	$lewat  = array();
	$diurus = array();
	foreach ( semua( 'unit' ) as $satu ) {
		$unit[ samakan( $satu->nomor ) ] = $satu;
	}
	foreach ( $semua as $ke => $baris ) {
		$kunci = samakan( $baris->nomor );
		/* translators: %s: nomor unit. */
		$dobel = '' !== $kunci && dobel( $baris, $sudah, $kunci, sprintf( __( 'Nomor unit "%s"', 'pikat-pinjam-alat' ), $baris->nomor ) );
		if ( ! $dobel && ! $baris->sebab && isset( $unit[ $kunci ] ) ) {
			$lewat[ $ke ] = hasil_lewat(
				$baris,
				null === $unit[ $kunci ]->diarsipkan_pada
					? __( 'Nomornya sudah ada, jadi datanya tidak diubah.', 'pikat-pinjam-alat' )
					: __( 'Nomornya milik unit di arsip, jadi tidak dibuat lagi.', 'pikat-pinjam-alat' )
			);
		} else {
			$diurus[] = $baris;
		}
	}

	$baku  = kelengkapan_baku();
	$baru  = jenis_baru( $diurus, $ada, 'unit' );
	$hasil = array();
	foreach ( $semua as $ke => $baris ) {
		if ( isset( $lewat[ $ke ] ) ) {
			$hasil[] = $lewat[ $ke ];
			continue;
		}
		$nomor = coba( $baris, static fn() => Teks\wajib( $baris->nomor, __( 'Nomor unit', 'pikat-pinjam-alat' ), 100 ) );
		tolak_angka_excel( $baris, 'nomor', __( 'Nomor unit', 'pikat-pinjam-alat' ) );
		$jenis_id  = periksa_jenis( $baris, $ada, $baru['jenis'], 'unit' );
		$tempat_id = periksa_tempat( $baris, $ada, $baru['tempat'] );
		$barang    = coba( $baris, static fn() => array( baca_kelengkapan( $baris->kelengkapan ) ) )[0] ?? null;
		$catatan   = coba( $baris, static fn() => Teks\opsional( $baris->catatan, __( 'Catatan', 'pikat-pinjam-alat' ), 5000 ) );
		$kerusakan = coba( $baris, static fn() => Teks\opsional( $baris->kerusakan, __( 'Kerusakan', 'pikat-pinjam-alat' ), Kasus\HURUF_MAKSIMAL ) );
		$jenis     = samakan( $baris->jenis );
		if ( null === $jenis_id && isset( $baru['jenis'][ $jenis ] ) ) {
			// Kelengkapan unit pertama jadi yang baku, apa adanya.
			$baru['jenis'][ $jenis ]['kelengkapan'] ??= $barang ?? array();
		}
		$hasil[] = hasil_periksa(
			$baris,
			array(
				'nomor'       => $nomor,
				'jenis'       => $jenis_id ?? $jenis,
				'tempat'      => $tempat_id ?? samakan( $baris->tempat ),
				'kelengkapan' => $barang ?? ( null === $jenis_id ? $baru['jenis'][ $jenis ]['kelengkapan'] ?? array() : $baku[ $jenis_id ] ?? array() ),
				'catatan'     => $catatan,
				'kerusakan'   => $kerusakan,
			)
		);
	}
	return array( 'baris' => $hasil, 'baru' => $baru );
}

function periksa_stok( array $semua ): array {
	$ada    = yang_ada();
	$punya  = array();
	$sudah  = array();
	$lewat  = array();
	$diurus = array();
	foreach ( semua( 'stok' ) as $satu ) {
		$punya[ $satu->jenis_id . '-' . $satu->tempat_id ] = true;
	}
	foreach ( $semua as $ke => $baris ) {
		$jenis  = samakan( $baris->jenis );
		$tempat = samakan( $baris->tempat );
		$pasang = ( $ada['jenis'][ $jenis ]->id ?? '' ) . '-' . ( $ada['tempat'][ $tempat ]->id ?? '' );
		/* translators: 1: nama barang, 2: nama tempat. */
		$dobel  = '' !== $jenis && '' !== $tempat && dobel( $baris, $sudah, "$jenis\n$tempat", sprintf( __( '"%1$s" di "%2$s"', 'pikat-pinjam-alat' ), $baris->jenis, $baris->tempat ) );
		if ( ! $dobel && ! $baris->sebab && isset( $punya[ $pasang ] ) ) {
			$lewat[ $ke ] = hasil_lewat( $baris, __( 'Stoknya di tempat itu sudah ada, jadi tidak ditambah. Untuk menambahnya, pakai menu Stok.', 'pikat-pinjam-alat' ) );
		} else {
			$diurus[] = $baris;
		}
	}

	$baru  = jenis_baru( $diurus, $ada, 'jumlah' );
	$hasil = array();
	foreach ( $semua as $ke => $baris ) {
		if ( isset( $lewat[ $ke ] ) ) {
			$hasil[] = $lewat[ $ke ];
			continue;
		}
		$jenis_id  = periksa_jenis( $baris, $ada, $baru['jenis'], 'jumlah' );
		$tempat_id = periksa_tempat( $baris, $ada, $baru['tempat'] );
		$jumlah    = coba( $baris, static fn() => Stok\jumlah_sah( $baris->jumlah ) );
		$batas     = '' === $baris->batas_menipis ? 0 : coba( $baris, static fn() => Stok\jumlah_sah( $baris->batas_menipis, __( 'Batas menipis', 'pikat-pinjam-alat' ), 0 ) );
		$hasil[]   = hasil_periksa(
			$baris,
			array(
				'jenis'  => $jenis_id ?? samakan( $baris->jenis ),
				'tempat' => $tempat_id ?? samakan( $baris->tempat ),
				'jumlah' => $jumlah,
				'batas'  => $batas,
			)
		);
	}
	return array( 'baris' => $hasil, 'baru' => $baru );
}

function periksa_peminjam( array $semua ): array {
	$milik = array();
	$nama  = array();
	$sudah = array();
	$hasil = array();
	foreach ( semua( 'peminjam' ) as $orang ) {
		if ( null !== $orang->identitas ) {
			$milik[ samakan( $orang->identitas ) ] = $orang;
		}
		if ( null === $orang->diarsipkan_pada ) {
			$nama[ samakan( $orang->nama ) ] = Peminjam\sebutan( $orang->nama, $orang->kelompok );
		}
	}
	foreach ( $semua as $baris ) {
		$kunci = samakan( $baris->identitas );
		/* translators: %s: identitas. */
		$dobel = '' !== $kunci && dobel( $baris, $sudah, $kunci, sprintf( __( 'Identitas "%s"', 'pikat-pinjam-alat' ), $baris->identitas ) );
		if ( ! $dobel && ! $baris->sebab && isset( $milik[ $kunci ] ) ) {
			$hasil[] = hasil_lewat(
				$baris,
				null === $milik[ $kunci ]->diarsipkan_pada
					? __( 'Identitasnya sudah ada, jadi datanya tidak diubah.', 'pikat-pinjam-alat' )
					: __( 'Identitasnya milik orang di arsip. Kembalikan datanya dari arsip di menu Peminjam.', 'pikat-pinjam-alat' )
			);
			continue;
		}
		$isian = array( 'golongan' => periksa_golongan( $baris ) );
		// Excel membuang nol di depan 0812, jadi yang tersisa diawali 8. Dengan tanda tambah, itu kode negara lain.
		$isian['whatsapp'] = str_starts_with( $baris->whatsapp, '8' ) ? '62' . $baris->whatsapp : $baris->whatsapp;
		coba( $baris, static fn() => Teks\wajib( $baris->identitas, __( 'Identitas', 'pikat-pinjam-alat' ), 100 ) );
		tolak_angka_excel( $baris, 'identitas', __( 'Identitas', 'pikat-pinjam-alat' ) );
		$sebelum = count( $baris->sebab );
		tolak_angka_excel( $baris, 'whatsapp', __( 'WhatsApp', 'pikat-pinjam-alat' ) );
		if ( count( $baris->sebab ) > $sebelum ) {
			$isian['whatsapp'] = '';
		}
		foreach ( array( 'nama', 'kelompok', 'email', 'catatan' ) as $kolom ) {
			$isian[ $kolom ] = $baris->$kolom;
		}
		// Satu per satu, karena periksa_isian() berhenti di kesalahan pertama.
		foreach ( $isian as $kolom => $teks ) {
			coba( $baris, static fn() => Peminjam\periksa_isian( array( $kolom => $teks ) + array( 'nama' => '-' ) ) );
		}
		$orang      = samakan( $baris->nama );
		$peringatan = array();
		if ( isset( $nama[ $orang ] ) && '' !== $orang ) {
			/* translators: %s: nama peminjam. */
			$peringatan[] = sprintf( __( 'Namanya sama dengan %s. Pastikan memang orang lain.', 'pikat-pinjam-alat' ), $nama[ $orang ] );
		}
		$nama[ $orang ] ??= Peminjam\sebutan( $baris->nama, $baris->kelompok );
		$hasil[]          = hasil_periksa( $baris, $baris->sebab ? null : Peminjam\periksa_isian( $isian + array( 'identitas' => $baris->identitas ) ), $peringatan );
	}
	return array( 'baris' => $hasil, 'baru' => array( 'kategori' => array(), 'tempat' => array(), 'jenis' => array() ) );
}

/** Kode atau tulisannya. Kosong berarti bawaannya. */
function periksa_golongan( object $baris ): string {
	return pilih_kode( $baris, 'golongan', __( 'Golongan', 'pikat-pinjam-alat' ), Peminjam\GOLONGAN, 'Pikat\\Peminjam\\nama_golongan' ) ?? Peminjam\GOLONGAN[0];
}

/** @return string|null Kosong kalau tidak diisi, atau salah dan sebabnya sudah dicatat. */
function pilih_kode( object $baris, string $kolom, string $label, array $pilihan, callable $nama ): ?string {
	$teks = samakan( $baris->$kolom );
	if ( '' === $teks ) {
		return null;
	}
	foreach ( $pilihan as $kode ) {
		if ( $kode === $teks || samakan( $nama( $kode ) ) === $teks ) {
			return $kode;
		}
	}
	/* translators: 1: nama kolom, 2: isinya, 3: pilihan yang benar. */
	$baris->sebab[] = sprintf( __( '%1$s "%2$s" tidak dikenal. Isi salah satu: %3$s.', 'pikat-pinjam-alat' ), $label, $baris->$kolom, implode( ', ', $pilihan ) );
	return null;
}

/** @return array<int, array<string, int>> ID jenis => nama => jumlah. */
function kelengkapan_baku(): array {
	$hasil = array();
	foreach ( semua( 'kelengkapan_jenis' ) as $barang ) {
		$hasil[ (int) $barang->jenis_id ][ $barang->nama ] = (int) $barang->jumlah;
	}
	return $hasil;
}

/**
 * Kategori, tempat, dan jenis yang belum ada (L-9). Isi jenis barunya diambil dari baris
 * pertama yang mengisinya. Baris yang dilewati tidak ikut, karena tidak akan disimpan.
 *
 * @param object[] $diurus Baris yang tidak dilewati.
 */
function jenis_baru( array $diurus, array $ada, string $cara_catat ): array {
	$baru = array( 'kategori' => array(), 'tempat' => array(), 'jenis' => array() );
	foreach ( $diurus as $baris ) {
		$tempat = samakan( $baris->tempat );
		if ( '' !== $tempat && ! isset( $ada['tempat'][ $tempat ] ) ) {
			$baru['tempat'][ $tempat ] ??= array( 'nama' => $baris->tempat, 'no' => $baris->no );
		}
		$jenis            = samakan( $baris->jenis );
		$baris->izin_kode = pilih_kode( $baris, 'izin', __( 'Izin', 'pikat-pinjam-alat' ), Jenis\IZIN, 'Pikat\\Jenis\\nama_izin' );
		if ( '' === $jenis || isset( $ada['jenis'][ $jenis ] ) ) {
			continue;
		}
		$baru['jenis'][ $jenis ] ??= array( 'nama' => $baris->jenis, 'no' => $baris->no, 'cara_catat' => $cara_catat, 'isi' => array(), 'kelengkapan' => 'unit' === $cara_catat ? null : array() );
		foreach ( array( 'kategori', 'merek', 'spesifikasi', 'satuan', 'izin' ) as $kolom ) {
			$teks = 'izin' === $kolom ? (string) $baris->izin_kode : $baris->$kolom;
			if ( '' !== $teks ) {
				$baru['jenis'][ $jenis ]['isi'][ $kolom ] ??= array( 'teks' => $teks, 'no' => $baris->no );
			}
		}
	}
	foreach ( $baru['jenis'] as $jenis ) {
		$kategori = samakan( $jenis['isi']['kategori']['teks'] ?? '' );
		if ( '' !== $kategori && ! isset( $ada['kategori'][ $kategori ] ) ) {
			$baru['kategori'][ $kategori ] ??= array( 'nama' => $jenis['isi']['kategori']['teks'], 'no' => $jenis['isi']['kategori']['no'] );
		}
	}
	return $baru;
}

/** @return int|null ID jenis yang sudah ada. Kosong kalau baru, atau salah dan sebabnya sudah dicatat. */
function periksa_jenis( object $baris, array $ada, array $baru, string $cara_catat ): ?int {
	coba( $baris, static fn() => Teks\wajib( $baris->jenis, __( 'Jenis', 'pikat-pinjam-alat' ), 191 ) );
	if ( 'jumlah' === $cara_catat ) {
		coba( $baris, static fn() => Teks\wajib( $baris->satuan, __( 'Satuan', 'pikat-pinjam-alat' ), 30 ) );
	}
	$kunci = samakan( $baris->jenis );
	$lama  = $ada['jenis'][ $kunci ] ?? null;
	if ( ! $lama ) {
		if ( isset( $baru[ $kunci ] ) ) {
			bandingkan_jenis( $baris, $baru[ $kunci ]['isi'] );
		}
		return null;
	}
	if ( null !== $lama->diarsipkan_pada ) {
		/* translators: %s: nama jenis. */
		$baris->sebab[] = sprintf( __( 'Jenis "%s" sudah diarsipkan. Pakai nama lain.', 'pikat-pinjam-alat' ), $lama->nama );
	} elseif ( $lama->cara_catat !== $cara_catat ) {
		$baris->sebab[] = sprintf(
			'unit' === $cara_catat
				/* translators: %s: nama jenis. */
				? __( '"%s" barang habis pakai, jadi tidak punya unit. Masukkan lewat berkas Stok.', 'pikat-pinjam-alat' )
				/* translators: %s: nama jenis. */
				: __( '"%s" dicatat per unit, jadi tidak punya stok. Masukkan lewat berkas Barang.', 'pikat-pinjam-alat' ),
			$lama->nama
		);
	} elseif ( 'jumlah' === $cara_catat && '' !== $baris->satuan && samakan( $lama->satuan ) !== samakan( $baris->satuan ) ) {
		/* translators: 1: nama jenis, 2: satuan yang sudah ada, 3: satuan di berkas. */
		$baris->sebab[] = sprintf( __( 'Satuan "%1$s" adalah %2$s, bukan %3$s.', 'pikat-pinjam-alat' ), $lama->nama, $lama->satuan, $baris->satuan );
	}
	return (int) $lama->id;
}

/** Satu jenis hanya punya satu kategori, merek, dan seterusnya. Yang kosong mengikuti baris lain. */
function bandingkan_jenis( object $baris, array $isi ): void {
	$label = array(
		'kategori'    => array( __( 'Kategori', 'pikat-pinjam-alat' ), 191 ),
		'merek'       => array( __( 'Merek', 'pikat-pinjam-alat' ), 191 ),
		'spesifikasi' => array( __( 'Spesifikasi', 'pikat-pinjam-alat' ), 5000 ),
		'satuan'      => array( __( 'Satuan', 'pikat-pinjam-alat' ), 30 ),
		'izin'        => array( __( 'Izin', 'pikat-pinjam-alat' ), 191 ),
	);
	foreach ( $isi as $kolom => $acuan ) {
		$teks = 'izin' === $kolom ? (string) $baris->izin_kode : $baris->$kolom;
		if ( '' === $teks ) {
			continue;
		}
		if ( 'satuan' !== $kolom ) {
			coba( $baris, static fn() => Teks\batasi( $teks, ...$label[ $kolom ] ) );
		}
		if ( samakan( $teks ) !== samakan( $acuan['teks'] ) ) {
			/* translators: 1: nama kolom, 2: nama jenis, 3: nomor baris. */
			$baris->sebab[] = sprintf( __( '%1$s untuk jenis "%2$s" berbeda dengan di baris %3$d. Samakan, atau kosongkan salah satunya.', 'pikat-pinjam-alat' ), $label[ $kolom ][0], $baris->jenis, $acuan['no'] );
		}
	}
}

/** @return int|null ID tempat yang sudah ada. Kosong kalau baru, atau salah dan sebabnya sudah dicatat. */
function periksa_tempat( object $baris, array $ada, array $baru ): ?int {
	coba( $baris, static fn() => Teks\wajib( $baris->tempat, __( 'Tempat', 'pikat-pinjam-alat' ), 191 ) );
	$lama = $ada['tempat'][ samakan( $baris->tempat ) ] ?? null;
	if ( $lama && ! (int) $lama->aktif ) {
		/* translators: %s: nama tempat. */
		$baris->sebab[] = sprintf( __( 'Tempat "%s" sudah tidak dipakai. Aktifkan lagi di menu Tempat, atau pilih tempat lain.', 'pikat-pinjam-alat' ), $lama->nama );
	}
	return $lama ? (int) $lama->id : null;
}

/**
 * Misalnya "1 Adaptor + 2 Kabel power". Tanpa angka berarti satu.
 *
 * @return array<string, int>|null Kosong kalau tidak ditulis, jadi memakai kelengkapan baku.
 */
function baca_kelengkapan( string $teks ): ?array {
	$teks = Teks\bersihkan( $teks );
	if ( '' === $teks ) {
		return null;
	}
	if ( TANPA_KELENGKAPAN === mb_strtolower( $teks ) ) {
		return array();
	}
	$barang = array();
	// Hanya tanda tambah yang berdiri sendiri. "Kabel A+B" tetap satu nama.
	foreach ( preg_split( '/(?<!\S)\+(?!\S)/u', $teks ) as $satu ) {
		$satu = trim( $satu );
		if ( '' === $satu ) {
			throw new Gagal( __( 'Ada kelengkapan yang kosong di antara tanda tambah. Contoh yang benar: 1 Adaptor + 2 Kabel power.', 'pikat-pinjam-alat' ) );
		}
		if ( preg_match( '/^[0-9]+$/', $satu ) ) {
			/* translators: %s: angka yang ditulis. */
			throw new Gagal( sprintf( __( 'Kelengkapan "%s" hanya angka, belum ada nama barangnya. Contoh yang benar: 1 Adaptor + 2 Kabel power.', 'pikat-pinjam-alat' ), $satu ) );
		}
		$ada_angka = preg_match( '/^([0-9]+) (.+)$/u', $satu, $bagian );
		$barang[]  = array(
			'nama'   => (string) preg_replace( '/(?<!\S)\+(\++)(?!\S)/u', '$1', $ada_angka ? $bagian[2] : $satu ),
			'jumlah' => $ada_angka ? (int) $bagian[1] : 1,
		);
	}
	return Unit\periksa_kelengkapan( $barang );
}

/** Kebalikan baca_kelengkapan(). @param array<string, int> $barang */
function tulis_kelengkapan( array $barang ): string {
	$bagian = array();
	foreach ( $barang as $nama => $jumlah ) {
		// Tanda tambah yang berdiri sendiri di dalam nama ditambah satu, supaya tidak dikira pemisah.
		$bagian[] = $jumlah . ' ' . preg_replace( '/(?<!\S)\++(?!\S)/u', '$0+', (string) $nama );
	}
	return $bagian ? implode( ' + ', $bagian ) : TANPA_KELENGKAPAN;
}

/**
 * Semua atau tidak sama sekali (L-2).
 *
 * @param string $sidik Dari pratinjau yang dilihat petugasnya.
 * @return array{jenis: string, baru: int, lewat: int}
 */
function simpan( int $id, string $sidik ): array {
	// Antre dengan impor lain, supaya berkas yang sama dari dua petugas diperiksa setelah yang pertama selesai.
	return Database\dengan_kunci(
		'impor',
		static function () use ( $id, $sidik ): array {
			$impor = milik( $id );
			if ( ! $impor ) {
				throw new Gagal( pesan_tidak_ditemukan() );
			}
			$awal = periksa( $impor->jenis, $impor->baris );
			return Database\transaksi( static fn(): array => tulis( $impor, $awal, $sidik ) );
		}
	);
}

function tulis( object $impor, array $awal, string $sidik ): array {
	// Terkunci lebih dulu, supaya klik ganda tidak menyimpan dua kali (L-10).
	Database\kunci_baris( 'impor', $impor->id, pesan_tidak_ditemukan() );
	kunci_yang_dipakai( $awal );
	// Potret data transaksi ini baru diambil sekarang, jadi perubahan sebelum kuncinya didapat ikut terbaca.
	$hasil = periksa( $impor->jenis, $impor->baris );
	if ( ! hash_equals( sidik( $hasil ), $sidik ) ) {
		throw new Gagal( __( 'Datanya berubah sejak pratinjau ini dibuka, jadi belum ada yang disimpan. Periksa lagi hasil terbarunya di bawah.', 'pikat-pinjam-alat' ), Gagal::MUAT_ULANG );
	}
	if ( $hasil['jumlah']['salah'] ) {
		/* translators: %d: jumlah baris. */
		throw new Gagal( sprintf( __( 'Masih ada %d baris yang salah, jadi belum ada yang disimpan. Betulkan berkasnya, lalu unggah lagi.', 'pikat-pinjam-alat' ), $hasil['jumlah']['salah'] ) );
	}
	if ( ! $hasil['jumlah']['baru'] ) {
		throw new Gagal( __( 'Tidak ada yang baru di berkas ini, jadi tidak ada yang disimpan.', 'pikat-pinjam-alat' ) );
	}

	$id = tulis_yang_baru( $hasil['baru'] );
	foreach ( $hasil['baris'] as $baris ) {
		if ( 'baru' === $baris['hasil'] ) {
			sebut_baris( $baris['no'], static fn() => tulis_baris( $impor->jenis, $baris['data'], $id ) );
		}
	}
	$ringkas = array( 'jenis' => $impor->jenis, 'baru' => $hasil['jumlah']['baru'], 'lewat' => $hasil['jumlah']['lewat'] );
	Database\catat( 'impor', 'impor', $impor->id, $ringkas );
	Database\hapus( 'impor', array( 'id' => $impor->id ) );
	return $ringkas;
}

/** Kategori, tempat, lalu jenis, masing-masing dari ID terkecil. Urutannya sama dengan form lain. */
function kunci_yang_dipakai( array $hasil ): void {
	$id = array( 'tempat' => array(), 'jenis' => array() );
	foreach ( $hasil['baris'] as $baris ) {
		foreach ( array( 'tempat', 'jenis' ) as $tabel ) {
			if ( is_int( $baris['data'][ $tabel ] ?? null ) ) {
				$id[ $tabel ][ $baris['data'][ $tabel ] ] = true;
			}
		}
	}
	foreach ( $hasil['baru']['jenis'] as $jenis ) {
		$ada = $jenis['isi']['kategori']['teks'] ?? '';
		if ( '' !== $ada && ! isset( $hasil['baru']['kategori'][ samakan( $ada ) ] ) ) {
			$id['kategori'][ id_kategori( $ada ) ] = true;
		}
	}
	foreach ( array( 'kategori' => 'Pikat\\Kategori\\kunci', 'tempat' => 'Pikat\\Tempat\\kunci', 'jenis' => 'Pikat\\Jenis\\kunci' ) as $tabel => $kunci ) {
		$urut = array_keys( $id[ $tabel ] ?? array() );
		sort( $urut );
		array_map( $kunci, $urut );
	}
}

/** @return array<string, array<string, int>> Tabel => nama yang disamakan => ID barunya. */
function tulis_yang_baru( array $baru ): array {
	$id = array( 'kategori' => array(), 'tempat' => array(), 'jenis' => array() );
	foreach ( $baru['kategori'] as $kunci => $satu ) {
		$id['kategori'][ $kunci ] = sebut_baris( $satu['no'], static fn() => Kategori\tulis_baru( $satu['nama'] ) );
	}
	foreach ( $baru['tempat'] as $kunci => $satu ) {
		$id['tempat'][ $kunci ] = sebut_baris( $satu['no'], static fn() => Tempat\tulis_baru( $satu['nama'] ) );
	}
	foreach ( $baru['jenis'] as $kunci => $satu ) {
		$isi      = array_map( static fn( $i ) => $i['teks'], $satu['isi'] ) + array( 'kategori' => '', 'merek' => '', 'spesifikasi' => '', 'satuan' => '', 'izin' => Jenis\IZIN[0] );
		$kategori = '' === $isi['kategori'] ? 0 : $id['kategori'][ samakan( $isi['kategori'] ) ] ?? id_kategori( $isi['kategori'] );
		$data     = Jenis\periksa_isian( array( 'nama' => $satu['nama'], 'kategori_id' => $kategori, 'maks_per_orang' => '' ) + $isi );
		$data    += array( 'cara_catat' => $satu['cara_catat'], 'satuan' => 'jumlah' === $satu['cara_catat'] ? $isi['satuan'] : null );

		$id['jenis'][ $kunci ] = sebut_baris( $satu['no'], static fn() => Jenis\tulis( 0, $data, $satu['kelengkapan'] )[0] );
	}
	return $id;
}

function id_kategori( string $nama ): int {
	return (int) ( array_column( array_map( static fn( $k ) => array( samakan( $k->nama ), $k->id ), Kategori\daftar() ), 1, 0 )[ samakan( $nama ) ] ?? 0 );
}

function tulis_baris( string $jenis, array $data, array $id ): void {
	if ( 'peminjam' === $jenis ) {
		Peminjam\simpan_baru( $data );
		return;
	}
	$jenis_id  = is_int( $data['jenis'] ) ? $data['jenis'] : $id['jenis'][ $data['jenis'] ];
	$tempat_id = is_int( $data['tempat'] ) ? $data['tempat'] : $id['tempat'][ $data['tempat'] ];
	if ( 'stok' === $jenis ) {
		Stok\tulis_awal( $jenis_id, $tempat_id, $data['jumlah'], $data['batas'] );
		return;
	}
	$unit_id = Unit\tulis_banyak(
		array(
			'data'   => array( 'jenis_id' => $jenis_id, 'tempat_asal_id' => $tempat_id, 'catatan' => $data['catatan'] ),
			'barang' => $data['kelengkapan'],
			'nomor'  => array( $data['nomor'] ),
		)
	)[0];
	if ( null !== $data['kerusakan'] ) {
		Kasus\tulis_baru( $unit_id, $data['nomor'], Kasus\siapkan( array( 'kerusakan' => $data['kerusakan'], 'penyebab' => 'belum_jelas' ), null ) );
	}
}

/** Yang ditolak database tetap disebut nomor barisnya. Gangguan database bukan salah barisnya. */
function sebut_baris( int $no, callable $kerja ): mixed {
	try {
		return $kerja();
	} catch ( Gagal $e ) {
		if ( Database\gagal_simpan()->getMessage() === $e->getMessage() ) {
			throw $e;
		}
		/* translators: 1: nomor baris, 2: sebabnya. */
		throw new Gagal( sprintf( __( 'Baris %1$d: %2$s Belum ada yang disimpan.', 'pikat-pinjam-alat' ), $no, $e->getMessage() ) );
	}
}

function nama_jenis( string $jenis ): string {
	return array(
		'barang'   => __( 'barang', 'pikat-pinjam-alat' ),
		'stok'     => __( 'stok', 'pikat-pinjam-alat' ),
		'peminjam' => __( 'peminjam', 'pikat-pinjam-alat' ),
	)[ $jenis ];
}

function pesan_tidak_ditemukan(): string {
	return __( 'Pratinjaunya tidak ditemukan. Mungkin sudah disimpan, dibatalkan, digantikan unggahan baru, atau lewat 24 jam.', 'pikat-pinjam-alat' );
}
