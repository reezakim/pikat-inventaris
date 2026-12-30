<?php
/**
 * Paket G: ekspor unit, stok, pinjaman, dan peminjam. Datanya karangan.
 */

namespace Pikat\Tes;

use Pikat\Ekspor;
use Pikat\Impor;
use Pikat\Jenis;
use Pikat\Kasus;
use Pikat\Kategori;
use Pikat\Peminjam;
use Pikat\Pinjaman;
use Pikat\Publik;
use Pikat\Stok;
use Pikat\Tempat;
use Pikat\Unit;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

const SULIT = "=1+1 \"kutip\"; titik koma, koma\n-baris dua \\";

/** @return array<int, array<string, string>> Isi berkas ekspor, dibaca seperti Excel. */
function baca_ekspor( string $jenis, bool $lengkap = true, string $pemisah = ';', string $mulai = '', string $sampai = '' ): array {
	$teks = Ekspor\buat( $jenis, $pemisah, $lengkap, $mulai, $sampai )['isi'];
	sama( true, str_starts_with( $teks, BOM ), 'diawali BOM' );
	$berkas = fopen( 'php://memory', 'r+' );
	fwrite( $berkas, substr( $teks, 3 ) );
	rewind( $berkas );
	$judul = fgetcsv( $berkas, null, $pemisah, '"', '' );
	$hasil = array();
	while ( $baris = fgetcsv( $berkas, null, $pemisah, '"', '' ) ) {
		$hasil[] = array_combine( $judul, $baris );
	}
	return $hasil;
}

function barang_sulit(): void {
	tempat_tes();
	$kategori = Kategori\simpan( 0, '@Kategori', 'networking' );
	$isi      = array( 'nama' => '=Router "A"; B', 'kategori_id' => $kategori, 'merek' => '-Merek \\', 'spesifikasi' => SULIT, 'izin' => 'khusus', 'kelengkapan' => array( array( 'nama' => '+ Mouse + pad', 'jumlah' => 2 ) ) );
	$jenis    = jenis_baru( $isi );
	$kosong   = jenis_baru( array( 'nama' => 'Obeng' ) );
	$unit     = static fn( string $nomor, int $jenis_id, array $barang, string $catatan = '', int $tempat = 1 ) => Unit\tambah( array( 'nomor' => $nomor, 'jenis_id' => $jenis_id, 'tempat_asal_id' => $tempat, 'catatan' => $catatan, 'kelengkapan' => $barang ) );
	$unit( '=A-01', $jenis, $isi['kelengkapan'], SULIT );
	$unit( '+A-02', $jenis, array(), "'=petik asli" );
	Kasus\buka( $unit( "'@A-03", $jenis, array( array( 'nama' => 'tanpa', 'jumlah' => 1 ), array( 'nama' => '2 pin', 'jumlah' => 3 ) ), '', 2 ), array( 'kerusakan' => SULIT, 'penyebab' => 'aus' ) );
	$unit( '0012', $kosong, array() );
	Unit\arsipkan( $unit( 'ARSIP', $kosong, array() ) );
}

/** Isi yang harus sama sesudah diekspor lalu diimpor. ID dan waktunya memang baru. */
function potret_barang(): array {
	$hasil = array();
	$jenis = array_column( Jenis\daftar(), null, 'id' );
	$kasus = array_column( isi_tabel( 'kasus' ), 'kerusakan', 'unit_id' );
	foreach ( Unit\daftar() as $u ) {
		$j                  = $jenis[ $u->jenis_id ];
		$hasil[ $u->nomor ] = array( $u->nama, $u->tempat_asal, $u->catatan, $u->kondisi, kelengkapan_unit( (int) $u->id ), $kasus[ $u->id ] ?? null, $j->nama, $j->kategori, $j->merek, $j->spesifikasi, $j->izin );
	}
	return $hasil;
}

function potret_orang(): array {
	return array_map( static fn( $o ) => array( $o->nama, $o->identitas, $o->kelompok, $o->golongan, $o->whatsapp, $o->email, $o->catatan ), Peminjam\daftar() );
}

tes( 'Ekspor unit dan peminjam, dengan kedua pemisah, kembali sama setelah diimpor ke tabel kosong', function () {
	foreach ( array( ';', ',' ) as $pemisah ) {
		kosongkan_tabel();
		barang_sulit();
		foreach ( array( array( 'nama' => SULIT, 'identitas' => '=C-1' ), array( 'nama' => 'Contoh "Budi"', 'identitas' => '0012', 'kelompok' => '-TI; 1A', 'golongan' => 'khusus', 'whatsapp' => '081234567890', 'email' => 'budi@contoh.test', 'catatan' => SULIT ), array( 'nama' => 'Contoh Cici', 'identitas' => 'C-3', 'whatsapp' => '+60123456789' ), array( 'nama' => 'Contoh Dedi', 'identitas' => 'C-4', 'whatsapp' => '+819012345678' ) ) as $isian ) {
			$isian['nama'] = \Pikat\Teks\bersihkan( $isian['nama'] );
			peminjam_baru( $isian );
		}
		Peminjam\arsipkan( peminjam_baru( array( 'nama' => 'Contoh Arsip', 'identitas' => 'C-9' ) ) );
		$semula = array( potret_barang(), potret_orang() );
		sama( array( 4, 4 ), array_map( 'count', $semula ) );
		$berkas = array( 'barang' => Ekspor\buat( 'unit', $pemisah, true )['isi'], 'peminjam' => Ekspor\buat( 'peminjam', $pemisah, true )['isi'] );
		kosongkan_tabel();
		foreach ( $berkas as $jenis => $csv ) {
			$id = Impor\unggah( $jenis, $csv );
			sama( 'barang' === $jenis ? array( 'tempat_sekarang', 'status' ) : array(), Impor\milik( $id )->diabaikan );
			Impor\simpan( $id, Impor\sidik( Impor\periksa( $jenis, Impor\milik( $id )->baris ) ) );
		}
		sama( $semula, array( potret_barang(), potret_orang() ), "pemisah $pemisah" );
	}
} );

tes( 'Ekspor unit: tempat sekarang dan status, tanpa nama peminjamnya', function () {
	$unit = unit_baru( 'RTR-01' );
	unit_baru( 'RTR-02' );
	pinjam( $unit, array( 'peminjam' => isian_peminjam( array( 'nama' => 'Contoh Andi' ) ) ) );
	$baris = baca_ekspor( 'unit' );
	sama( array( array( 'RTR-01', 'Jurusan', '1 Adaptor + 3 Kabel LAN', 'Dipinjam' ), array( 'RTR-02', 'Jurusan', '1 Adaptor + 3 Kabel LAN', 'Tersedia' ) ), array_map( fn( $b ) => array( $b['nomor'], $b['tempat_sekarang'], $b['kelengkapan'], $b['status'] ), $baris ) );
	memuat( Ekspor\buat( 'unit', ';', true )['isi'], array(), array( 'Contoh Andi' ) );
} );

tes( 'Ekspor stok: satu baris per tempat, dan bisa dikenali impor stok', function () {
	kabel( 305 );
	jenis_habis( 'Belum ada stok' );
	$baris = baca_ekspor( 'stok' );
	sama( array( array( 'jenis' => 'Kabel UTP', 'satuan' => 'meter', 'tempat' => 'Jurusan', 'jumlah' => '305', 'kategori' => '', 'merek' => '', 'izin' => 'semua', 'batas_menipis' => '0' ) ), $baris );
} );

tes( 'Ekspor pinjaman menurut tanggal penyerahan di jam situs', function () {
	$lokal = static fn( string $jam ) => Waktu\dari_form( $jam, 'Waktu' );
	foreach ( array( 'A' => '2026-12-09T23:30', 'B' => '2026-12-10T00:30', 'C' => '2026-12-10T23:30', 'D' => '2026-12-11T00:30' ) as $nomor => $jam ) {
		$id = pinjam( unit_baru( $nomor ), array( 'peminjam' => isian_peminjam( array( 'nama' => "Contoh $nomor", 'identitas' => "I-$nomor" ) ), 'nama_dikonfirmasi' => "Contoh $nomor" ) );
		atur_pinjaman( $id, array( 'diserahkan_pada' => $lokal( $jam ), 'tenggat' => $lokal( '2026-12-20T15:00' ) ) );
	}
	$baris = baca_ekspor( 'pinjaman', true, ';', '2026-12-10', '2026-12-10' );
	sama( array( array( 'B', '2026-12-10 00:30' ), array( 'C', '2026-12-10 23:30' ) ), array_map( fn( $b ) => array( $b['nomor'], $b['diserahkan'] ), $baris ) );
	sama( array( 'Contoh B', 'I-B', '2026-12-20 15:00', '' ), array( $baris[0]['peminjam'], $baris[0]['identitas'], $baris[0]['tenggat'], $baris[0]['kembali'] ) );
	ditolak( fn() => Ekspor\buat( 'pinjaman', ';', true, '2026-12-11', '2026-12-10' ), 'terbalik' );
	ditolak( fn() => Ekspor\buat( 'pinjaman', ';', true, '2026-02-31', '2026-12-10' ), 'tidak dikenali' );
} );

tes( 'Rentang tanggal mengikuti zona waktu situs, dan sampai berarti sampai akhir hari itu', function () {
	$r = Waktu\rentang( '2026-12-01', '2026-12-30' );
	sama( array( Waktu\dari_form( '2026-12-01T00:00', '' ), Waktu\dari_form( '2026-12-31T00:00', '' ), 30 ), array( $r->dari, $r->sebelum, $r->hari ) );
	$r = Waktu\rentang( '', '' );
	sama( array( current_time( 'Y-m-d' ), 30 ), array( $r->sampai, $r->hari ), 'bawaannya 30 hari terakhir' );
} );

tes( 'WhatsApp ditulis dengan tanda hubung supaya Excel tidak merusaknya', function () {
	foreach ( array( '6281234567890' => '0812-3456-7890', '62811234567' => '0811-2345-67', '60123456789' => '+60123456789' ) as $nomor => $tulisan ) {
		sama( $tulisan, Ekspor\tulis_whatsapp( (string) $nomor ) );
		sama( (string) $nomor, Peminjam\nomor_whatsapp( $tulisan ) );
	}
	sama( '', Ekspor\tulis_whatsapp( null ) );
} );

tes( 'L-14 Penanggung jawab hanya mendapat unit dan stok, tanpa catatan', function () {
	Unit\tambah( isian_unit( array( 'nomor' => ( unit_baru( 'RTR-01' ) ? 'RTR-02' : '' ), 'catatan' => 'Catatan rahasia' ) ) );
	$isi = Ekspor\buat( 'unit', ';', false )['isi'];
	memuat( $isi, array( 'RTR-02' ), array( 'catatan', 'Catatan rahasia' ) );
	memuat( Ekspor\buat( 'unit', ';', true )['isi'], array( 'Catatan rahasia' ) );

	$kirim = function ( string $role, string $jenis ): int {
		$_POST = array( 'isi' => $jenis, 'pemisah' => 'titik_koma' );
		try {
			return kode_untuk( $role, 'pikat_ekspor' );
		} finally {
			$_POST = array();
		}
	};
	foreach ( Ekspor\HANYA_PETUGAS as $jenis ) {
		sama( 403, $kirim( 'pikat_penanggung_jawab', $jenis ), $jenis );
	}
	foreach ( Ekspor\JENIS as $jenis ) {
		foreach ( array( '', 'subscriber', 'pikat_peminjam' ) as $role ) {
			sama( 403, $kirim( $role, $jenis ), "$jenis sebagai $role" );
		}
	}
	sama( array( 'pinjaman', 'peminjam' ), Ekspor\HANYA_PETUGAS );
	sama( 0, jumlah_log( 'ekspor_peminjam' ) + jumlah_log( 'ekspor_pinjaman' ), 'yang ditolak tidak dicatat sebagai ekspor' );
} );

tes( 'Ekspor data orang dicatat di log, tanpa data orangnya', function () {
	pinjam( unit_baru(), array( 'peminjam' => isian_peminjam( array( 'nama' => 'Contoh Andi', 'identitas' => 'C-001', 'whatsapp' => '081234567890' ) ) ) );
	Ekspor\buat( 'unit', ';', true );
	$sebelum = jumlah_baris( 'log' );
	Ekspor\buat( 'peminjam', ';', true );
	Ekspor\buat( 'pinjaman', ';', true );
	sama( $sebelum + 2, jumlah_baris( 'log' ) );
	sama( array( 'jumlah' => 1 ), data_log( 'ekspor_peminjam' ) );
	sama( 1, data_log( 'ekspor_pinjaman' )['jumlah'] );
	sama( 0, preg_match( '/Contoh Andi|C-001|8123456/', semua_log() ) );
} );

tes( 'Halaman ekspor: Penanggung jawab tidak ditawari data orang, dan isian yang salah kembali dengan pesan', function () {
	$alamat = array( 'bagian' => 'laporan', 'tampil' => 'ekspor' );
	$milik  = petugas_buka( $alamat );
	$pj     = pj_buka( $alamat );
	periksa_markup( 'ekspor', $milik );
	periksa_markup( 'ekspor PJ', $pj );
	memuat( $milik, array( 'value="peminjam"', 'value="pinjaman"', 'name="mulai"', 'pikat_ekspor' ) );
	memuat( $pj, array( 'value="unit"', 'value="stok"', 'pikat_ekspor' ), array( 'value="peminjam"', 'value="pinjaman"', 'name="mulai"', 'tampil=impor' ) );
	$hasil = petugas_kirim( 'pikat_ekspor', array( 'isi' => 'pinjaman', 'pemisah' => 'koma', 'mulai' => '2026-12-11', 'sampai' => '2026-12-10' ) );
	sama( 'error', $hasil['jenis'] );
	memuat( $hasil['tujuan'], array( 'tampil=ekspor' ) );
	sama( 'error', petugas_kirim( 'pikat_ekspor', array( 'isi' => 'semua', 'pemisah' => 'koma' ) )['jenis'] );
	sama( 'error', petugas_kirim( 'pikat_ekspor', array( 'isi' => 'unit', 'pemisah' => 'tab' ) )['jenis'] );
} );

tes( 'Ekspor mengambil semuanya sekaligus, bukan satu kueri per baris', function () {
	global $wpdb;
	unit_baru( 'A' );
	$hitung = static function () use ( $wpdb ): int {
		$awal = $wpdb->num_queries;
		Ekspor\buat( 'unit', ';', true );
		return $wpdb->num_queries - $awal;
	};
	$satu = $hitung();
	array_map( __NAMESPACE__ . '\\unit_baru', array( 'B', 'C', 'D', 'E' ) );
	sama( $satu, $hitung() );
} );
