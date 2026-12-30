<?php
/**
 * Angka untuk Ringkasan dan isi Cetak. Hanya membaca, dan tidak pernah mengembalikan nama
 * peminjam (L-15).
 */

namespace Pikat\Laporan;

use Pikat\Database;
use Pikat\Gagal;
use Pikat\Jenis;
use Pikat\Kasus;
use Pikat\Status;
use Pikat\Stok;
use Pikat\Tempat;
use Pikat\Unit;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

const JENIS_TERATAS = 10;

/** Lebih dari ini dikelompokkan per minggu, lalu per bulan, supaya grafiknya tetap terbaca. */
const HARI_PER_HARI   = 31;
const HARI_PER_MINGGU = 182;

const BENTUK_CETAK = array( 'unit', 'jenis' );

/** @return array{unit: int, status: array<string, int>, menipis: int, kasus: int} */
function sekarang(): array {
	$status = array_fill_keys( array( 'tersedia', 'dipinjam', 'terlambat', 'disiapkan', 'perlu_dicek', 'salah_tempat', 'rusak', 'hilang' ), 0 );
	$unit   = Unit\daftar();
	foreach ( $unit as $satu ) {
		$kode            = Status\hitung( $satu );
		$status[ $kode ] = ( $status[ $kode ] ?? 0 ) + 1;
	}
	return array(
		'unit'    => count( $unit ),
		'status'  => $status,
		'menipis' => Stok\jumlah_menipis(),
		'kasus'   => Kasus\jumlah_terbuka(),
	);
}

/** Untuk Ringkasan. Ekspor boleh lebih panjang, karena tidak ada grafiknya. */
function rentang( string $mulai, string $sampai ): object {
	$rentang = Waktu\rentang( $mulai, $sampai );
	if ( Waktu\tanggal( $rentang->sampai ) >= Waktu\tanggal( $rentang->mulai )->modify( '+2 years' ) ) {
		throw new Gagal( __( 'Rentangnya paling panjang dua tahun. Pilih tanggal yang lebih dekat.', 'pikat-pinjam-alat' ) );
	}
	return $rentang;
}

/**
 * Pinjaman dihitung menurut waktu penyerahannya. Yang dibatalkan dan masih disiapkan tidak
 * dihitung. Yang hilang dihitung Hilang saja, bukan juga Terlambat.
 *
 * @param object $rentang Hasil rentang().
 */
function dalam_rentang( object $rentang ): array {
	global $wpdb;
	$pinjaman = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT p.status, p.tenggat, p.diserahkan_pada, p.diterima_pada, u.jenis_id, u.nama FROM %i p JOIN %i u ON u.id = p.unit_id
			WHERE p.diserahkan_pada >= %s AND p.diserahkan_pada < %s AND p.status NOT IN ( 'dibatalkan', 'disiapkan' )",
			Database\tabel( 'pinjaman' ),
			Database\tabel( 'unit' ),
			$rentang->dari,
			$rentang->sebelum
		)
	);
	$hasil = array( 'pinjaman' => count( $pinjaman ), 'kembali' => 0, 'terlambat' => 0, 'hilang' => 0 );
	$jenis = array();
	foreach ( $pinjaman as $satu ) {
		$hilang              = 'hilang' === $satu->status;
		$hasil['hilang']    += (int) $hilang;
		$hasil['kembali']   += (int) ( null !== $satu->diterima_pada );
		$hasil['terlambat'] += (int) ( ! $hilang && Status\terlambat( $satu->tenggat, $satu->diterima_pada ) );

		$jenis[ $satu->jenis_id ] ??= array( 'nama' => $satu->nama, 'jumlah' => 0 );
		++$jenis[ $satu->jenis_id ]['jumlah'];
	}
	usort( $jenis, static fn( $a, $b ) => array( $b['jumlah'], $a['nama'] ) <=> array( $a['jumlah'], $b['nama'] ) );

	$hitung = static fn( string $kolom ): int => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE %i >= %s AND %i < %s', Database\tabel( 'kasus' ), $kolom, $rentang->dari, $kolom, $rentang->sebelum ) );
	return $hasil + array(
		'kasus_dibuka'  => $hitung( 'dibuka_pada' ),
		'kasus_ditutup' => $hitung( 'ditutup_pada' ),
		'stok_keluar'   => stok_keluar( $rentang ),
		'per_jenis'     => array_slice( $jenis, 0, JENIS_TERATAS ),
	) + per_waktu( $rentang, array_column( $pinjaman, 'diserahkan_pada' ) );
}

/** Per jenis, karena satuannya berbeda dan tidak bisa dijumlahkan. */
function stok_keluar( object $rentang ): array {
	global $wpdb;
	$baris = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT j.nama, j.satuan, -SUM( m.perubahan ) AS jumlah FROM %i m JOIN %i s ON s.id = m.stok_id JOIN %i j ON j.id = s.jenis_id
			WHERE m.arah = 'keluar' AND m.dibuat_pada >= %s AND m.dibuat_pada < %s GROUP BY j.id, j.nama, j.satuan ORDER BY j.nama",
			Database\tabel( 'mutasi_stok' ),
			Database\tabel( 'stok' ),
			Database\tabel( 'jenis' ),
			$rentang->dari,
			$rentang->sebelum
		),
		ARRAY_A
	);
	return array_map( static fn( $b ) => array_merge( $b, array( 'jumlah' => (int) $b['jumlah'] ) ), $baris );
}

/**
 * Yang tanpa pinjaman tetap ada dengan angka 0, supaya jaraknya tidak menipu.
 *
 * @param string[] $waktu Dalam UTC. Dikelompokkan di PHP, karena database tidak tahu zona waktu situs.
 * @return array{satuan: string, per_waktu: array<int, array{nama: string, jumlah: int}>}
 */
function per_waktu( object $rentang, array $waktu ): array {
	$satuan = $rentang->hari <= HARI_PER_HARI ? 'hari' : ( $rentang->hari <= HARI_PER_MINGGU ? 'minggu' : 'bulan' );
	$kunci  = static fn( \DateTimeImmutable $hari ): string => match ( $satuan ) {
		'hari'   => $hari->format( 'Y-m-d' ),
		'minggu' => $hari->format( 'o-W' ),
		'bulan'  => $hari->format( 'Y-m' ),
	};
	$akhir  = Waktu\tanggal( $rentang->sampai );
	$isi    = array();
	for ( $hari = Waktu\tanggal( $rentang->mulai ); $hari <= $akhir; $hari = $hari->modify( '+1 day' ) ) {
		$isi[ $kunci( $hari ) ]['awal'] ??= $hari;
		$isi[ $kunci( $hari ) ]['akhir']  = $hari;
	}
	$jumlah = array_count_values( array_map( static fn( $utc ) => $kunci( Waktu\lokal( $utc ) ), $waktu ) );
	$hasil  = array();
	foreach ( $isi as $kode => $satu ) {
		$hasil[] = array( 'nama' => nama_kelompok( $satuan, $satu['awal'], $satu['akhir'] ), 'jumlah' => $jumlah[ $kode ] ?? 0 );
	}
	return array( 'satuan' => $satuan, 'per_waktu' => $hasil );
}

/** Misalnya "Kamis 10 Des", "7 Des - 13 Des", atau "Desember 2026". */
function nama_kelompok( string $satuan, \DateTimeImmutable $awal, \DateTimeImmutable $akhir ): string {
	$pendek = static fn( \DateTimeImmutable $hari ): string => $hari->format( 'j' ) . ' ' . mb_substr( Waktu\nama_bulan( (int) $hari->format( 'n' ) ), 0, 3 );
	return match ( $satuan ) {
		'hari'   => Waktu\nama_hari( (int) $awal->format( 'N' ) ) . ' ' . $pendek( $awal ),
		'minggu' => $pendek( $awal ) === $pendek( $akhir ) ? $pendek( $awal ) : $pendek( $awal ) . ' - ' . $pendek( $akhir ),
		'bulan'  => Waktu\nama_bulan( (int) $awal->format( 'n' ) ) . ' ' . $awal->format( 'Y' ),
	};
}

/** Yang dipakai, ditambah yang sudah tidak dipakai tapi masih ada barangnya. Tanpa itu ada unit yang tidak pernah tercetak. */
function tempat_cetak(): array {
	$berisi = array_flip( array_column( Unit\daftar(), 'tempat_asal_id' ) ) + array_flip( array_column( stok_berisi(), 'tempat_id' ) );
	$hasil  = array_filter( Tempat\daftar(), static fn( $t ) => (int) $t->aktif || isset( $berisi[ $t->id ] ) );
	usort( $hasil, static fn( $a, $b ) => strcasecmp( $a->nama, $b->nama ) );
	return $hasil;
}

function stok_berisi(): array {
	return array_values( array_filter( Stok\daftar(), static fn( $s ) => (int) $s->jumlah > 0 ) );
}

/** @return array{unit: array[], jenis: array[], stok: object[]} */
function isi_cetak( int $tempat_id ): array {
	$jenis       = Jenis\semua();
	$kelengkapan = Unit\semua_kelengkapan();
	$unit        = array();
	$per_jenis   = array();
	foreach ( Unit\daftar() as $satu ) {
		if ( (int) $satu->tempat_asal_id !== $tempat_id ) {
			continue;
		}
		$milik  = $jenis[ $satu->jenis_id ];
		$unit[] = array(
			'nomor'       => $satu->nomor,
			'nama'        => $satu->nama,
			'merek'       => (string) $milik->merek,
			'spesifikasi' => (string) $milik->spesifikasi,
			'kelengkapan' => empty( $kelengkapan[ (int) $satu->id ] ) ? '' : implode( ', ', array_map( static fn( $b ) => $b->jumlah . ' ' . $b->nama, $kelengkapan[ (int) $satu->id ] ) ),
			'keadaan'     => keadaan( $satu ),
		);
		$per_jenis[ $satu->jenis_id ] ??= array( 'nama' => $milik->nama, 'merek' => (string) $milik->merek, 'spesifikasi' => (string) $milik->spesifikasi, 'jumlah' => 0, 'baik' => 0, 'rusak' => 0, 'hilang' => 0 );
		++$per_jenis[ $satu->jenis_id ]['jumlah'];
		++$per_jenis[ $satu->jenis_id ][ 'hilang' === $satu->status_pinjaman ? 'hilang' : ( 'rusak' === $satu->kondisi ? 'rusak' : 'baik' ) ];
	}
	usort( $per_jenis, static fn( $a, $b ) => strcasecmp( $a['nama'], $b['nama'] ) );
	return array(
		'unit'  => $unit,
		'jenis' => $per_jenis,
		'stok'  => array_values( array_filter( stok_berisi(), static fn( $s ) => (int) $s->tempat_id === $tempat_id ) ),
	);
}

/** Tidak pernah menyebut siapa yang membawanya. */
function keadaan( object $unit ): string {
	$kode = Status\hitung( $unit );
	$nama = in_array( $kode, array( 'tersedia', 'salah_tempat' ), true ) ? __( 'Baik', 'pikat-pinjam-alat' ) : Status\nama( $kode );
	if ( (int) $unit->tempat_sekarang_id === (int) $unit->tempat_asal_id || in_array( $kode, array( 'dipinjam', 'terlambat', 'hilang' ), true ) ) {
		return $nama;
	}
	/* translators: 1: keadaan unit, 2: nama tempat. */
	return sprintf( __( '%1$s, sedang di %2$s', 'pikat-pinjam-alat' ), $nama, $unit->tempat_sekarang );
}
