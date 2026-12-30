<?php
/**
 * Isi berkas ekspor (L-4, L-5, L-14). Kolom unit dan peminjam sama dengan kolom impornya,
 * jadi hasilnya bisa diimpor lagi.
 */

namespace Pikat\Ekspor;

use Pikat\Csv;
use Pikat\Database;
use Pikat\Gagal;
use Pikat\Impor;
use Pikat\Peminjam;
use Pikat\Status;
use Pikat\Unit;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

const JENIS = array( 'unit', 'stok', 'pinjaman', 'peminjam' );

/** Berisi data orang, jadi Penanggung jawab tidak mendapatkannya (H-6). */
const HANYA_PETUGAS = array( 'pinjaman', 'peminjam' );

/** Excel berbahasa Indonesia memakai titik koma, yang berbahasa Inggris memakai koma. */
const PEMISAH = array( 'titik_koma' => ';', 'koma' => ',' );

/**
 * @param bool   $lengkap false untuk Penanggung jawab: catatan unitnya tidak ikut.
 * @param string $mulai   Hanya untuk pinjaman, menurut tanggal penyerahannya.
 * @return array{nama: string, isi: string}
 */
function buat( string $jenis, string $pemisah, bool $lengkap, string $mulai = '', string $sampai = '' ): array {
	$baris = match ( $jenis ) {
		'unit'     => baris_unit( $lengkap ),
		'stok'     => baris_stok(),
		'pinjaman' => baris_pinjaman( Waktu\rentang( $mulai, $sampai ) ),
		'peminjam' => baris_peminjam(),
	};
	$judul = array_shift( $baris );
	$isi   = Csv\tulis( $judul, $baris, $pemisah );
	if ( in_array( $jenis, HANYA_PETUGAS, true ) ) {
		$rentang = 'pinjaman' === $jenis ? Waktu\rentang( $mulai, $sampai ) : null;
		Database\catat( 'ekspor_' . $jenis, $jenis, 0, array( 'jumlah' => count( $baris ) ) + ( $rentang ? array( 'mulai' => $rentang->mulai, 'sampai' => $rentang->sampai ) : array() ) );
	}
	return array(
		'nama' => 'pikat-' . $jenis . '-' . current_time( 'Y-m-d' ) . '.csv',
		'isi'  => $isi,
	);
}

/** @return array<string, object> Jenis beserta nama kategorinya, menurut ID. */
function semua_jenis(): array {
	global $wpdb;
	return array_column(
		$wpdb->get_results( $wpdb->prepare( 'SELECT j.*, k.nama AS kategori FROM %i j LEFT JOIN %i k ON k.id = j.kategori_id', Database\tabel( 'jenis' ), Database\tabel( 'kategori' ) ) ),
		null,
		'id'
	);
}

function baris_unit( bool $lengkap ): array {
	global $wpdb;
	$jenis  = semua_jenis();
	$barang = Unit\semua_kelengkapan();
	$rusak  = array_column( $wpdb->get_results( $wpdb->prepare( 'SELECT kunci_unit_id, kerusakan FROM %i WHERE kunci_unit_id IS NOT NULL', Database\tabel( 'kasus' ) ) ), 'kerusakan', 'kunci_unit_id' );
	$judul  = array( ...Impor\KOLOM['barang']['wajib'], ...Impor\KOLOM['barang']['lain'], 'tempat_sekarang', 'status' );
	$hasil  = array( $lengkap ? $judul : array_values( array_diff( $judul, array( 'catatan' ) ) ) );
	foreach ( Unit\daftar() as $unit ) {
		$milik = $jenis[ $unit->jenis_id ];
		$isi   = array(
			'nomor'           => $unit->nomor,
			'jenis'           => $milik->nama,
			'tempat'          => $unit->tempat_asal,
			'kategori'        => $milik->kategori,
			'merek'           => $milik->merek,
			'spesifikasi'     => $milik->spesifikasi,
			'izin'            => $milik->izin,
			'kelengkapan'     => Impor\tulis_kelengkapan( array_column( $barang[ (int) $unit->id ] ?? array(), 'jumlah', 'nama' ) ),
			'catatan'         => $unit->catatan,
			'kerusakan'       => $rusak[ $unit->id ] ?? '',
			'tempat_sekarang' => $unit->tempat_sekarang,
			'status'          => Status\nama( Status\hitung( $unit ) ),
		);
		$hasil[] = array_map( static fn( $kolom ) => $isi[ $kolom ], $hasil[0] );
	}
	return $hasil;
}

function baris_stok(): array {
	global $wpdb;
	$jenis = semua_jenis();
	$hasil = array( array( ...Impor\KOLOM['stok']['wajib'], ...Impor\KOLOM['stok']['lain'] ) );
	$semua = $wpdb->get_results( $wpdb->prepare( 'SELECT s.*, t.nama AS tempat FROM %i s JOIN %i j ON j.id = s.jenis_id JOIN %i t ON t.id = s.tempat_id WHERE j.diarsipkan_pada IS NULL ORDER BY j.nama, t.nama', Database\tabel( 'stok' ), Database\tabel( 'jenis' ), Database\tabel( 'tempat' ) ) );
	foreach ( $semua as $stok ) {
		$milik   = $jenis[ $stok->jenis_id ];
		$hasil[] = array( $milik->nama, $milik->satuan, $stok->tempat, $stok->jumlah, $milik->kategori, $milik->merek, $milik->izin, $stok->batas_menipis );
	}
	return $hasil;
}

/** Yang masih disiapkan belum punya waktu penyerahan, jadi tidak ikut. Yang dibatalkan ikut beserta statusnya. */
function baris_pinjaman( object $rentang ): array {
	global $wpdb;
	$hasil = array( array( 'nomor', 'barang', 'peminjam', 'identitas', 'kelompok', 'keperluan', 'diserahkan', 'tenggat', 'kembali', 'status', 'catatan' ) );
	$semua = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT p.*, u.nomor, u.nama AS barang, o.kelompok FROM %i p JOIN %i u ON u.id = p.unit_id LEFT JOIN %i o ON o.id = p.peminjam_id
			WHERE p.diserahkan_pada >= %s AND p.diserahkan_pada < %s ORDER BY p.diserahkan_pada, p.id',
			Database\tabel( 'pinjaman' ),
			Database\tabel( 'unit' ),
			Database\tabel( 'peminjam' ),
			$rentang->dari,
			$rentang->sebelum
		)
	);
	foreach ( $semua as $p ) {
		$hasil[] = array( $p->nomor, $p->barang, $p->peminjam_nama, $p->peminjam_identitas, $p->kelompok, $p->keperluan, tulis_waktu( $p->diserahkan_pada ), tulis_waktu( $p->tenggat ), tulis_waktu( $p->diterima_pada ), Status\nama( Status\hitung_pinjaman( $p ) ), $p->catatan );
	}
	return $hasil;
}

function baris_peminjam(): array {
	$hasil = array( array( ...Impor\KOLOM['peminjam']['wajib'], ...Impor\KOLOM['peminjam']['lain'] ) );
	foreach ( Peminjam\daftar() as $orang ) {
		$hasil[] = array( $orang->nama, $orang->identitas, $orang->kelompok, $orang->golongan, tulis_whatsapp( $orang->whatsapp ), $orang->email, $orang->catatan );
	}
	return $hasil;
}

/** Misalnya 2026-12-30 13:05 menurut jam situs. */
function tulis_waktu( ?string $utc ): string {
	return null === $utc ? '' : Waktu\lokal( $utc )->format( 'Y-m-d H:i' );
}

/** Dengan tanda hubung, Excel membacanya sebagai teks dan tidak membuang nol di depannya. */
function tulis_whatsapp( ?string $nomor ): string {
	if ( null === $nomor || '' === $nomor ) {
		return '';
	}
	if ( ! str_starts_with( $nomor, '62' ) ) {
		return '+' . $nomor;
	}
	return (string) preg_replace( '/^(.{4})(.{4})(.+)$/', '$1-$2-$3', '0' . substr( $nomor, 2 ) );
}

/** Untuk pilihan yang datang dari form. */
function pastikan_pilihan( string $jenis, string $pemisah ): void {
	if ( ! in_array( $jenis, JENIS, true ) ) {
		throw new Gagal( __( 'Pilih dulu data yang mau diunduh.', 'pikat-pinjam-alat' ) );
	}
	if ( ! isset( PEMISAH[ $pemisah ] ) ) {
		throw new Gagal( __( 'Pilih pemisah kolomnya dari daftar.', 'pikat-pinjam-alat' ) );
	}
}
