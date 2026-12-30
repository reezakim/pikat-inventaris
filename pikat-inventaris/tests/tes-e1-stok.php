<?php
/**
 * Paket E: aturan stok barang habis pakai. Semua data di sini karangan.
 */

namespace Pikat\Tes;

use Pikat\Admin;
use Pikat\Database;
use Pikat\Jenis;
use Pikat\Pengajuan;
use Pikat\Peminjam;
use Pikat\Stok;
use Pikat\Teks;
use Pikat\Tempat;
use Pikat\Unit;

defined( 'ABSPATH' ) || exit;

/** Bukan bilangan bulat 1 sampai 1.000.000. */
const JUMLAH_SALAH = array( '1.5', '1,5', '10m', '-3', '+3', '0', '', ' ', '1000001', '99999999999999999999', '1e3', '0x10' );

/** Jenis habis pakai tanpa stok. */
function jenis_habis( string $nama = 'Kabel UTP', array $ganti = array() ): int {
	tempat_tes();
	return jenis_baru( array_merge( array( 'nama' => $nama, 'izin' => 'semua', 'cara_catat' => 'jumlah', 'satuan' => 'meter' ), $ganti ) );
}

/** Jenis habis pakai dengan stok awal di tempat 1. @return array{int, int} ID jenis dan ID stok. */
function kabel( int $jumlah = 305, string $nama = 'Kabel UTP', array $ganti = array() ): array {
	$jenis = jenis_habis( $nama, $ganti );
	Stok\masuk( $jenis, 1, $jumlah );
	return array( $jenis, stok_di( $jenis, 1 ) );
}

function stok_di( int $jenis, int $tempat ): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE jenis_id = %d AND tempat_id = %d', Database\tabel( 'stok' ), $jenis, $tempat ) );
}

function saldo( int $stok ): int {
	return (int) Stok\ambil( $stok )->jumlah;
}

/** Jumlah semua mutasi sama dengan saldonya, dan sisa di mutasi terakhir juga sama (S-2). */
function pastikan_cocok(): void {
	global $wpdb;
	$semua = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT s.id, s.jumlah, ( SELECT COALESCE( SUM( m.perubahan ), 0 ) FROM %i m WHERE m.stok_id = s.id ) AS total,
				( SELECT m.sisa FROM %i m WHERE m.stok_id = s.id ORDER BY m.id DESC LIMIT 1 ) AS sisa FROM %i s',
			Database\tabel( 'mutasi_stok' ),
			Database\tabel( 'mutasi_stok' ),
			Database\tabel( 'stok' )
		)
	);
	sama( true, count( $semua ) > 0, 'ada stok yang diperiksa' );
	foreach ( $semua as $satu ) {
		sama( array( $satu->jumlah, $satu->jumlah ), array( $satu->total, $satu->sisa ), 'stok ' . $satu->id );
	}
}

/** Menulis isi pengajuan yang sudah disetujui langsung ke tabel. */
function janjikan( int $jenis, int $jumlah, array $ganti = array() ): int {
	$pengajuan = Database\sisip( 'pengajuan', array( 'peminjam_id' => 1, 'keperluan' => 'x', 'status' => 'disetujui', 'dibuat_pada' => jam_utc( 'now' ) ) );
	return Database\sisip( 'pengajuan_isi', $ganti + array( 'pengajuan_id' => $pengajuan, 'jenis_id' => $jenis, 'nama_jenis' => 'Kabel UTP', 'satuan' => 'meter', 'jumlah_diminta' => $jumlah, 'jumlah_disetujui' => $jumlah ) );
}

tes( 'Pembaruan dari versi 9: jenis lama tetap per unit, dan pengajuan lama tidak berubah', function () {
	global $wpdb;
	$jenis = jenis_diajukan( 'Router', 3 );
	$unit  = unit_jenis( $jenis );
	$orang = peminjam_baru();
	$id    = array( 'menunggu' => ajukan( $orang, array( $jenis => 1 ) ) );
	foreach ( array( 'siap', 'berjalan' ) as $ke => $nama ) {
		$id[ $nama ] = ajukan( $orang, array( $jenis => 1 ) );
		setujui( $id[ $nama ], array( $unit[ $ke ] ) );
	}
	$pinjaman = (int) Pengajuan\pinjaman( $id['berjalan'] )[0]->id;
	Pengajuan\serahkan( $id['berjalan'], array( $pinjaman => dibawa_semua( $pinjaman ) ), jam_form( '+1 day' ) );
	$isi = isi_tabel( 'pengajuan_isi' );
	tabel_lama( 'pengajuan_isi', 'satuan|ditutup_pada|alasan_ditutup' );
	foreach ( $isi as $baris ) {
		unset( $baris['satuan'], $baris['ditutup_pada'], $baris['alasan_ditutup'] );
		sama( 1, $wpdb->insert( Database\tabel( 'pengajuan_isi' ), $baris ) );
	}
	$wpdb->query( $wpdb->prepare( 'DROP TABLE %i, %i', Database\tabel( 'stok' ), Database\tabel( 'mutasi_stok' ) ) );
	sama( false, Database\struktur_lengkap() );
	sama( Database\VERSI, perbarui_dari( '9' ) );
	sama( array( true, array() ), array( Database\struktur_lengkap(), Database\buat_tabel() ) );
	sama( $isi, array_map( static fn( $b ) => array_merge( array_flip( array_keys( $isi[0] ) ), $b ), isi_tabel( 'pengajuan_isi' ) ), 'isi lama utuh dan kolom barunya kosong' );
	sama( array( 'unit', null ), array( Jenis\ambil( $jenis )->cara_catat, Jenis\ambil( $jenis )->satuan ) );
	foreach ( $id as $status => $satu ) {
		sama( $status, Pengajuan\hitung_status( Pengajuan\ambil( $satu ) ) );
	}
} );

tes( 'S-1 stok awal, tambah, keluar, dan koreksi mengubah saldo beserta mutasinya', function () {
	list( $jenis, $stok ) = kabel( 305 );
	sama( 305, saldo( $stok ) );
	$orang = peminjam_baru( array( 'nama' => 'Contoh Andi' ) );
	Stok\keluar( $stok, 20, 'Praktikum jaringan', $orang );
	Stok\keluar( $stok, 5, 'Perbaikan ruang lab' );
	Stok\koreksi( $stok, 278, 280, 'Dihitung ulang' );
	Stok\masuk( $jenis, 1, 100, 'Beli lagi' );
	sama( 378, saldo( $stok ) );
	$mutasi = isi_tabel( 'mutasi_stok' );
	sama( array( 'masuk', 'keluar', 'keluar', 'koreksi', 'masuk' ), array_column( $mutasi, 'arah' ) );
	sama( array( '305', '-20', '-5', '-2', '100' ), array_column( $mutasi, 'perubahan' ) );
	sama( array( '305', '285', '280', '278', '378' ), array_column( $mutasi, 'sisa' ) );
	sama( array( null, (string) $orang, null, null, null ), array_column( $mutasi, 'peminjam_id' ) );
	sama( array( null, 'Praktikum jaringan', 'Perbaikan ruang lab', 'Dihitung ulang', 'Beli lagi' ), array_column( $mutasi, 'alasan' ) );
	sama( array( (string) get_current_user_id() ), array_values( array_unique( array_column( $mutasi, 'dibuat_oleh' ) ) ) );
	pastikan_cocok();
} );

tes( 'S-2 setelah rangkaian acak, jumlah mutasi selalu sama dengan saldo', function () {
	list( $satu ) = kabel( 50 );
	$dua          = jenis_habis( 'Konektor', array( 'satuan' => 'buah' ) );
	mt_srand( 59 );
	for ( $i = 0; $i < 80; $i++ ) {
		$jenis  = mt_rand( 0, 1 ) ? $satu : $dua;
		$tempat = mt_rand( 1, 2 );
		$stok   = stok_di( $jenis, $tempat );
		$n      = mt_rand( 1, 40 );
		try {
			match ( $stok ? mt_rand( 0, 2 ) : 0 ) {
				0 => Stok\masuk( $jenis, $tempat, $n ),
				1 => Stok\keluar( $stok, $n, 'Acak' ),
				2 => Stok\koreksi( $stok, $n, saldo( $stok ), 'Acak' ),
			};
		} catch ( \Pikat\Gagal $e ) {
			sama( 1, preg_match( '/tinggal|Sudah cocok/', $e->getMessage() ), $e->getMessage() );
		}
		pastikan_cocok();
	}
	sama( 4, jumlah_baris( 'stok' ) );
} );

tes( 'S-3 stok tidak bisa minus, dan pesannya menyebut tempat dan sisanya', function () {
	list( , $stok ) = kabel( 12 );
	ditolak( fn() => Stok\keluar( $stok, 13, 'Praktikum' ), 'Sisa di Jurusan tinggal 12 meter.' );
	sama( array( 12, 1 ), array( saldo( $stok ), jumlah_baris( 'mutasi_stok' ) ) );
	Stok\keluar( $stok, 12, 'Praktikum' );
	ditolak( fn() => Stok\keluar( $stok, 1, 'Praktikum' ), 'tinggal 0 meter' );
	ditolak( fn() => Stok\keluar( 999, 1, 'Praktikum' ), 'tidak ditemukan' );
	sama( 0, saldo( $stok ) );
	pastikan_cocok();
} );

tes( 'Jumlah stok hanya bilangan bulat 1 sampai 1.000.000, dan teksnya yang diperiksa', function () {
	foreach ( JUMLAH_SALAH as $salah ) {
		ditolak( fn() => Stok\jumlah_sah( $salah ), 'bilangan bulat 1 sampai 1.000.000' );
	}
	sama( array( 1, 1000000, 7 ), array_map( 'Pikat\Stok\jumlah_sah', array( '1', '1000000', '007' ) ) );
	sama( 0, Stok\jumlah_sah( '0', 'Hasil hitung', 0 ) );
	ditolak( fn() => Stok\jumlah_sah( '', 'Hasil hitung', 0 ), 'Hasil hitung' );
	list( $jenis, $stok ) = kabel( 999999 );
	foreach ( array( 0, -5, 1000001 ) as $n ) {
		ditolak( fn() => Stok\masuk( $jenis, 1, $n ), 'bilangan bulat' );
		ditolak( fn() => Stok\keluar( $stok, $n, 'x' ), 'bilangan bulat' );
	}
	ditolak( fn() => Stok\koreksi( $stok, -1, 999999, 'x' ), 'bilangan bulat' );
	ditolak( fn() => Stok\masuk( $jenis, 1, 2 ), 'paling banyak 1.000.000' );
	Stok\masuk( $jenis, 1, 1 );
	sama( 1000000, saldo( $stok ) );
	pastikan_cocok();
} );

tes( 'S-11 koreksi memakai hasil hitung, ditolak kalau saldonya berubah atau sudah cocok', function () {
	list( , $stok ) = kabel( 100 );
	Stok\keluar( $stok, 10, 'Praktikum' );
	ditolak( fn() => Stok\koreksi( $stok, 95, 100, 'Dihitung' ), 'berubah' );
	ditolak( fn() => Stok\koreksi( $stok, 90, 90, 'Dihitung' ), 'Sudah cocok, tidak ada yang perlu dikoreksi.' );
	ditolak( fn() => Stok\koreksi( $stok, 80, 90, ' ' ), 'Alasan' );
	sama( 90, saldo( $stok ) );
	Stok\koreksi( $stok, 95, 90, 'Ada gulungan lain' );
	Stok\koreksi( $stok, 0, 95, 'Raknya kosong' );
	sama( array( 0, array( '100', '-10', '5', '-95' ) ), array( saldo( $stok ), array_column( isi_tabel( 'mutasi_stok' ), 'perubahan' ) ) );
	pastikan_cocok();
} );

tes( 'S-10 mengeluarkan langsung wajib menyebut keperluan, dan orangnya harus masih aktif', function () {
	list( , $stok ) = kabel( 100 );
	$orang          = peminjam_baru();
	ditolak( fn() => Stok\keluar( $stok, 5, ' ' ), 'Keperluan' );
	ditolak( fn() => Stok\keluar( $stok, 5, 'x', 999 ), 'Peminjam' );
	Peminjam\arsipkan( $orang );
	ditolak( fn() => Stok\keluar( $stok, 5, 'x', $orang ), 'arsip' );
	sama( 100, saldo( $stok ) );
} );

tes( 'Tempat yang dinonaktifkan: stoknya bisa dikeluarkan dan dikoreksi, tapi tidak bisa ditambah', function () {
	list( $jenis, $stok ) = kabel( 100 );
	Tempat\simpan( 1, 'Jurusan', false );
	ditolak( fn() => Stok\masuk( $jenis, 1, 5 ), 'masih dipakai' );
	ditolak( fn() => Stok\masuk( $jenis, 999, 5 ), 'masih dipakai' );
	Stok\keluar( $stok, 10, 'x' );
	Stok\koreksi( $stok, 80, 90, 'x' );
	sama( array( 80, 1 ), array( saldo( $stok ), count( Stok\daftar() ) ) );
} );

tes( 'S-6 menipis kalau saldonya di bawah batas, dan batas 0 berarti tidak diawasi', function () {
	list( , $stok ) = kabel( 50 );
	sama( array( 0, '' ), array( Stok\jumlah_menipis(), Stok\tanda( Stok\ambil( $stok ) ) ) );
	Stok\atur_batas( $stok, 50 );
	sama( 0, Stok\jumlah_menipis(), 'tepat di batas belum menipis' );
	Stok\atur_batas( $stok, 51 );
	sama( array( 1, 'menipis' ), array( Stok\jumlah_menipis(), Stok\tanda( Stok\ambil( $stok ) ) ) );
	Stok\keluar( $stok, 50, 'x' );
	sama( array( 1, 'habis' ), array( Stok\jumlah_menipis(), Stok\tanda( Stok\ambil( $stok ) ) ) );
	Stok\atur_batas( $stok, 0 );
	sama( array( 0, 'habis' ), array( Stok\jumlah_menipis(), Stok\tanda( Stok\ambil( $stok ) ) ) );
	ditolak( fn() => Stok\atur_batas( $stok, 1000001 ), 'bilangan bulat' );
	ditolak( fn() => Stok\atur_batas( 999, 5 ), 'tidak ditemukan' );
	sama( 3, jumlah_log( 'ubah_batas_stok' ) );
	Stok\atur_batas( $stok, 0 );
	sama( 3, jumlah_log( 'ubah_batas_stok' ), 'yang tidak berubah tidak dicatat' );
} );

tes( 'S-8 yang tersedia adalah saldo semua tempat dikurangi yang dijanjikan, paling kecil 0', function () {
	list( $jenis, $stok ) = kabel( 100 );
	Stok\masuk( $jenis, 2, 30 );
	sama( array( 130, 0 ), array( Stok\tersedia( $jenis ), Stok\dijanjikan( $jenis ) ) );
	$isi = janjikan( $jenis, 20 );
	janjikan( $jenis, 7, array( 'ditutup_pada' => jam_utc( 'now' ) ) );
	janjikan( $jenis, 9, array( 'jumlah_disetujui' => null ) );
	sama( array( 110, 20 ), array( Stok\tersedia( $jenis ), Stok\dijanjikan( $jenis ) ) );
	Stok\keluar( $stok, 100, 'S-10 boleh melewati janji' );
	Stok\keluar( stok_di( $jenis, 2 ), 25, 'x' );
	sama( 0, Stok\tersedia( $jenis ) );
	Database\perbarui( 'pengajuan_isi', array( 'ditutup_pada' => jam_utc( 'now' ) ), array( 'id' => $isi ) );
	sama( 5, Stok\tersedia( $jenis ) );
} );

tes( 'Cara catat dan satuan jenis diperiksa', function () {
	$satu = Jenis\ambil( jenis_habis() );
	sama( array( 'jumlah', 'meter' ), array( $satu->cara_catat, $satu->satuan ) );
	$dua = Jenis\ambil( jenis_baru( array( 'nama' => 'Router', 'cara_catat' => 'unit', 'satuan' => 'meter' ) ) );
	sama( array( 'unit', null ), array( $dua->cara_catat, $dua->satuan ), 'satuan alat dikosongkan' );
	ditolak( fn() => jenis_habis( 'Lain', array( 'satuan' => ' ' ) ), 'Satuan' );
	ditolak( fn() => jenis_habis( 'Lain', array( 'satuan' => str_repeat( 'x', 31 ) ) ), 'Satuan' );
	ditolak( fn() => jenis_habis( 'Lain', array( 'cara_catat' => 'bebas' ) ), 'cara mencatat' );
	$tiga = jenis_habis( 'Lem', array( 'kelengkapan' => array( array( 'nama' => 'Tutup', 'jumlah' => 1 ) ) ) );
	sama( array(), Jenis\kelengkapan( $tiga ), 'habis pakai tidak punya kelengkapan' );
} );

tes( 'S-13 cara catat tidak bisa diganti setelah ada unit, mutasi, atau pengajuan, tapi satuannya bisa', function () {
	tempat_tes();
	$ganti = fn( int $id, string $cara, string $satuan = 'rol' ) => Jenis\simpan( $id, isian_jenis( array( 'nama' => Jenis\ambil( $id )->nama, 'cara_catat' => $cara, 'satuan' => $satuan ) ) );
	$bebas = jenis_baru( array( 'nama' => 'Bebas' ) );
	$ganti( $bebas, 'jumlah' );
	$ganti( $bebas, 'unit' );
	sama( 'unit', Jenis\ambil( $bebas )->cara_catat );

	$alat = jenis_diajukan( 'Router', 1 );
	Unit\arsipkan( unit_jenis( $alat )[0] );
	ditolak( fn() => $ganti( $alat, 'jumlah' ), 'tidak bisa diganti' );
	$diminta = jenis_diajukan( 'Laptop', 0 );
	ajukan( peminjam_baru(), array( $diminta => 1 ) );
	ditolak( fn() => $ganti( $diminta, 'jumlah' ), 'tidak bisa diganti' );
	list( $kabel, $stok ) = kabel( 5 );
	ditolak( fn() => $ganti( $kabel, 'unit' ), 'tidak bisa diganti' );
	$ganti( $kabel, 'jumlah', 'rol' );
	sama( array( 'rol', 5 ), array( Jenis\ambil( $kabel )->satuan, saldo( $stok ) ) );
	// Form lama yang tidak mengirim cara catatnya tidak mengubahnya.
	Jenis\simpan( $kabel, isian_jenis( array( 'nama' => 'Kabel UTP' ) ) );
	sama( array( 'jumlah', 'rol' ), array( Jenis\ambil( $kabel )->cara_catat, Jenis\ambil( $kabel )->satuan ) );
} );

tes( 'Unit untuk jenis habis pakai, dan stok untuk jenis alat, selalu ditolak', function () {
	$kabel  = kabel()[0];
	$router = jenis_diajukan( 'Router', 1 );
	$unit   = unit_jenis( $router )[0];
	ditolak( fn() => Unit\tambah( isian_unit( array( 'jenis_id' => $kabel, 'nomor' => 'KBL-01' ) ) ), 'habis pakai' );
	ditolak( fn() => Unit\ubah( $unit, isian_unit( array( 'jenis_id' => $kabel, 'nomor' => 'ROU-01' ) ) ), 'habis pakai' );
	ditolak( fn() => Jenis\simpan( 0, isian_jenis( array( 'nama' => 'Lem', 'cara_catat' => 'jumlah', 'satuan' => 'botol', 'unit' => array( 'nomor' => 'L-1', 'tempat_asal_id' => 1, 'jumlah' => 1 ) ) ) ), 'habis pakai' );
	ditolak( fn() => Stok\masuk( $router, 1, 5 ), 'dicatat per unit' );
	ditolak( fn() => Jenis\simpan( 0, isian_jenis( array( 'nama' => 'Switch', 'stok' => array( 'tempat_id' => 1, 'jumlah' => 5, 'batas' => 0 ) ) ) ), 'dicatat per unit' );
	sama( array( 1, 1, 2 ), array( jumlah_baris( 'unit' ), jumlah_baris( 'stok' ), jumlah_baris( 'jenis' ) ) );
	$kirim = kirim_form( 'pikat_simpan_unit', array( 'jenis_id' => $kabel, 'nomor' => 'KBL-01', 'jumlah_unit' => 1, 'tempat_asal_id' => 1 ) );
	sama( array( 'error', true ), array( $kirim['jenis'], str_contains( $kirim['teks'], 'habis pakai' ) ) );
	$kirim = kirim_form( 'pikat_simpan_unit', array( 'id' => $unit, 'sidik' => Unit\sidik_kelengkapan( $unit ), 'jenis_id' => $kabel, 'nomor' => 'ROU-01', 'tempat_asal_id' => 1 ) );
	sama( array( 'error', (string) $router ), array( $kirim['jenis'], Unit\ambil( $unit )->jenis_id ) );
	$kirim = kirim_form( 'pikat_stok_masuk', array( 'jenis_id' => $router, 'tempat_id' => 1, 'jumlah' => '5' ) );
	sama( array( 'error', 1 ), array( $kirim['jenis'], jumlah_baris( 'stok' ) ) );
	foreach ( array( array( 'tampil' => 'tambah' ), array( 'tampil' => 'tambah', 'jenis_id' => $kabel ), array( 'tampil' => 'ubah', 'id' => $unit ) ) as $alamat ) {
		$html = buka_situs( array( 'bagian' => 'barang' ) + $alamat );
		sama( false, dokumen( $html )->query( '//select[@name="jenis_id"]/option[@value="' . $kabel . '"]' )->length > 0 || str_contains( $html, 'name="nomor"' ) && ! isset( $alamat['id'] ), wp_json_encode( $alamat ) );
	}
} );

tes( 'Jenis habis pakai dan stok awalnya tersimpan bersama atau tidak sama sekali', function () {
	tempat_tes();
	$log   = jumlah_baris( 'log' );
	$isian = array( 'nama' => 'Kabel UTP', 'izin' => 'semua', 'maks_per_orang' => '', 'cara_catat' => 'jumlah', 'satuan' => 'meter', 'stok_awal' => '305', 'tempat_stok_id' => 1, 'batas_menipis' => '50', 'jumlah_unit' => '1', 'nomor' => 'SALAH', 'tempat_asal_id' => 1, 'kelengkapan' => array( array( 'nama' => 'Adaptor', 'jumlah' => '1' ) ) );
	$salah = array( 'stok_awal' => array_diff( JUMLAH_SALAH, array( '', ' ' ) ), 'batas_menipis' => array( '1.5', '10m', '-3', '1000001' ), 'tempat_stok_id' => array( '', '999' ), 'satuan' => array( '' ) );
	foreach ( $salah as $kunci => $semua ) {
		foreach ( $semua as $nilai ) {
			$hasil = kirim_form( 'pikat_simpan_jenis', array( $kunci => $nilai ) + $isian );
			sama( array( 'error', 0, 0, $log ), array( $hasil['jenis'], jumlah_baris( 'jenis' ), jumlah_baris( 'stok' ), jumlah_baris( 'log' ) ), "$kunci $nilai" );
			sama( trim( (string) $nilai ), (string) $hasil['isian'][ $kunci ], 'isian kembali' );
		}
	}
	$hasil = kirim_form( 'pikat_simpan_jenis', $isian );
	sama( 'success', $hasil['jenis'], $hasil['teks'] );
	sama( array( 0, 0 ), array( jumlah_baris( 'unit' ), jumlah_baris( 'kelengkapan_jenis' ) ), 'isian untuk alat diabaikan' );
	$satu = Stok\daftar()[0];
	sama( array( '305', '50', 'Jurusan', 'meter' ), array( $satu->jumlah, $satu->batas_menipis, $satu->tempat, $satu->satuan ) );
	sama( array( 'masuk', '305', 'Stok awal' ), array_values( array_intersect_key( isi_tabel( 'mutasi_stok' )[0], array_flip( array( 'arah', 'perubahan', 'alasan' ) ) ) ) );
	$hasil = kirim_form( 'pikat_simpan_jenis', array( 'nama' => 'Konektor', 'stok_awal' => '', 'tempat_stok_id' => '', 'batas_menipis' => '' ) + $isian );
	sama( array( 'success', 1 ), array( $hasil['jenis'], jumlah_baris( 'stok' ) ), 'stoknya boleh menyusul' );
	$hasil = kirim_form( 'pikat_simpan_jenis', array( 'nama' => 'Router', 'cara_catat' => 'unit', 'nomor' => 'RTR-01' ) + $isian );
	sama( array( 'success', 1, 1 ), array( $hasil['jenis'], jumlah_baris( 'unit' ), jumlah_baris( 'stok' ) ), 'isian stok diabaikan untuk alat' );
} );

tes( 'S-14 jenis tidak bisa diarsipkan selama masih ada saldo atau yang dijanjikan', function () {
	list( $jenis, $stok ) = kabel( 10 );
	$isi                  = janjikan( $jenis, 5 );
	ditolak( fn() => Jenis\arsipkan( $jenis ), '10 meter' );
	Stok\koreksi( $stok, 0, 10, 'Habis' );
	ditolak( fn() => Jenis\arsipkan( $jenis ), '5 meter' );
	Database\perbarui( 'pengajuan_isi', array( 'ditutup_pada' => jam_utc( 'now' ) ), array( 'id' => $isi ) );
	Stok\atur_batas( $stok, 5 );
	Jenis\arsipkan( $jenis );
	sama( array( 0, 0 ), array( Stok\jumlah_menipis(), count( Stok\daftar() ) ), 'yang diarsipkan tidak diawasi lagi' );
	ditolak( fn() => Stok\masuk( $jenis, 1, 5 ), 'aktif' );
	ditolak( fn() => Stok\koreksi( $stok, 5, 0, 'x' ), 'aktif' );
} );

tes( 'Log stok berisi ID dan jumlah, tanpa nama atau alasan', function () {
	list( $jenis, $stok ) = kabel( 100 );
	Stok\keluar( $stok, 20, 'Alasan rahasia', peminjam_baru( array( 'nama' => 'Contoh Rahasia' ) ) );
	Stok\koreksi( $stok, 70, 80, 'Alasan rahasia' );
	Stok\atur_batas( $stok, 5 );
	sama( array( 1, 1, 1, 1 ), array_map( __NAMESPACE__ . '\\jumlah_log', array( 'stok_masuk', 'stok_keluar', 'stok_koreksi', 'ubah_batas_stok' ) ) );
	sama( 0, preg_match( '/rahasia/i', semua_log() ) );
	sama( array( -20, 80 ), array( data_log( 'stok_keluar' )['perubahan'], data_log( 'stok_keluar' )['sisa'] ) );
} );

tes( 'Semua tulisan jumlah memakai satu bentuk', function () {
	sama( array( '2 Router', '20 meter Kabel UTP', '1.250 meter', '3' ), array( Teks\jumlah( 2, null, 'Router' ), Teks\jumlah( 20, 'meter', 'Kabel UTP' ), Teks\jumlah( 1250, 'meter' ), Teks\jumlah( 3 ) ) );
} );

tes( 'Kegagalan di tengah jalan tidak menyisakan saldo tanpa mutasi', function () {
	list( $jenis, $stok ) = kabel( 100 );
	foreach ( array( fn() => Stok\keluar( $stok, 5, 'x' ), fn() => Stok\masuk( $jenis, 2, 5 ), fn() => Stok\koreksi( $stok, 5, 100, 'x' ) ) as $kerja ) {
		ditolak( fn() => dengan_log_rusak( $kerja ), 'gangguan' );
	}
	sama( array( 100, 1, 1 ), array( saldo( $stok ), jumlah_baris( 'stok' ), jumlah_baris( 'mutasi_stok' ) ) );
	pastikan_cocok();
} );

tes( 'Hanya satu tempat di kode yang mengubah saldo', function () {
	$ada = array();
	foreach ( array( 'includes', 'admin', 'publik' ) as $folder ) {
		foreach ( glob( dirname( PIKAT_FILE ) . "/$folder/*.php" ) as $berkas ) {
			$isi = file_get_contents( $berkas );
			foreach ( array( '/SET jumlah = /' => 'saldo', "/sisip\(\s*'mutasi_stok'/" => 'mutasi' ) as $pola => $nama ) {
				for ( $i = 0; $i < preg_match_all( $pola, $isi ); $i++ ) {
					$ada[] = basename( $berkas ) . ' ' . $nama;
				}
			}
			sama( 0, preg_match( "/(perbarui|hapus)\( '(mutasi_)?stok', array\( 'jumlah'|hapus\( 'mutasi_stok'/", $isi ), $berkas );
		}
	}
	sama( array( 'stok.php saldo', 'stok.php saldo', 'stok.php mutasi' ), $ada );
} );
