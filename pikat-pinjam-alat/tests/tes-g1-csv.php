<?php
/**
 * Paket G: membaca dan menulis CSV, dan dasar impor di database. Datanya karangan.
 */

namespace Pikat\Tes;

use Pikat\Csv;
use Pikat\Database;
use Pikat\Kasus;

defined( 'ABSPATH' ) || exit;

const BOM = "\xEF\xBB\xBF";

function baca_csv( string $teks ): array {
	return Csv\baca( $teks, array( 'nomor', 'nama' ), array( 'catatan', 'batas_menipis' ) );
}

/** @return array<int, array> Nomor baris => isinya. */
function isi_csv( string $teks ): array {
	return array_column( baca_csv( $teks )['baris'], 'isi', 'no' );
}

tes( 'CSV dari Excel Indonesia dan Google Sheets terbaca sama', function () {
	$excel  = BOM . "Nomor;Nama ;Catatan\r\nRTR-01;Café;\"dua\r\nbaris\"\r\nRTR-02;\"a;b\";\r\n";
	$sheets = "nomor,nama,catatan\nRTR-01,Café,\"dua\nbaris\"\nRTR-02,a;b,";
	$harus  = array(
		2 => array( 'nomor' => 'RTR-01', 'nama' => 'Café', 'catatan' => "dua\nbaris" ),
		3 => array( 'nomor' => 'RTR-02', 'nama' => 'a;b', 'catatan' => '' ),
	);
	sama( $harus, isi_csv( $excel ), 'Excel' );
	sama( $harus, isi_csv( $sheets ), 'Sheets' );
	sama( $harus, isi_csv( str_replace( "\r\n", "\r", $excel ) ), 'Excel di Mac lama' );
} );

tes( 'CSV: garis miring terbalik dan tanda petik tidak menelan baris sesudahnya', function () {
	sama(
		array(
			2 => array( 'nomor' => 'A', 'nama' => 'Router \\' ),
			3 => array( 'nomor' => 'B', 'nama' => 'Layar 24"' ),
			4 => array( 'nomor' => 'C', 'nama' => 'x"y' ),
		),
		isi_csv( "nomor,nama\nA,\"Router \\\"\nB,Layar 24\"\nC,\"x\"\"y\"\n" )
	);
	ditolak( fn() => isi_csv( "nomor,nama\nA,satu\nB,\"dua\nC,tiga\nD,empat\n" ), 'baris 3' );
} );

tes( 'CSV: nomor barisnya sama dengan di Excel, walaupun ada baris kosong dan isian dua baris', function () {
	$isi = isi_csv( "\nnomor;nama\nA;\"satu\ndua\"\n;;\n\nB;tiga\n ; \nC;empat" );
	sama( array( 3, 6, 8 ), array_keys( $isi ) );
	sama( 'B', $isi[6]['nomor'] );
} );

tes( 'CSV: judul tidak membedakan huruf besar dan spasi, urutannya bebas, dan yang tidak dikenal disebut', function () {
	$hasil = baca_csv( "Warna,BATAS MENIPIS, Nama,nomor,,Batas Tidak Ada\nmerah,5,Kabel,K-1,x,y\n" );
	sama( array( 'Warna', 'Batas Tidak Ada' ), $hasil['diabaikan'] );
	sama( array( 'batas_menipis' => '5', 'nama' => 'Kabel', 'nomor' => 'K-1' ), $hasil['baris'][0]['isi'] );
	sama( array( false, true ), array_column( baca_csv( "nomor,nama\nA,b\nA,b,c\n" )['baris'], 'lebih' ), 'isian lebih banyak dari judulnya' );
	sama( array( false ), array_column( baca_csv( "nomor,nama\nA,b,,\n" )['baris'], 'lebih' ) );
} );

tes( 'CSV: berkas yang salah ditolak beserta cara membetulkannya', function () {
	$baris = static fn( int $n ) => "nomor,nama\n" . implode( "\n", array_map( static fn( $i ) => "N-$i,Contoh", range( 1, $n ) ) );
	foreach ( array(
		array( "PK\x03\x04\x14\x00\x06", 'CSV UTF-8' ),
		array( "\xD0\xCF\x11\xE0\xA1\xB1", 'CSV UTF-8' ),
		array( "nomor,nama\nA,Caf\xE9", 'CSV UTF-8' ),
		array( "nomor,nama\nA,Caf\u{FFFD}", 'CSV UTF-8' ),
		array( "\xFF\xFEn\x00o\x00", 'CSV UTF-8' ),
		array( '', 'kosong' ),
		array( BOM . " \r\n\r\n", 'kosong' ),
		array( "nomor,nama\n\n,\n", 'belum ada isinya' ),
		array( "nomor,catatan\nA,b", '"nama"' ),
		array( "RTR-01,Router\nRTR-02,Router", 'judul kolom' ),
		array( "nomor,nama,NAMA\nA,b,c", 'dua kali' ),
		array( "nomor,nama\nA," . str_repeat( 'x', Csv\BYTE_MAKSIMAL ), '1 MB' ),
		array( $baris( 2001 ), '2.000 baris' ),
	) as list( $teks, $pesan ) ) {
		ditolak( fn() => baca_csv( $teks ), $pesan );
	}
	sama( 2000, count( baca_csv( $baris( 2000 ) . "\n\n;\n" )['baris'] ), 'tepat 2.000, baris kosong tidak dihitung' );
} );

tes( 'L-4 isian yang bisa menjadi rumus diberi petik satu, dan impor membuangnya lagi', function () {
	$nilai = array( '=1+1', '+62', '-5', '@SUM(A1)', "\ttab", "'=A1", "''-x", "'biasa", 'a=b', '0', '', 'Router \\', 'x"y;z,w', "dua\nbaris", "\"", '\\"', "it's" );
	$teks  = Csv\tulis( array( 'nomor' ), array_map( static fn( $n ) => array( $n ), $nilai ), ';' );
	sama( true, str_starts_with( $teks, BOM . "nomor\r\n'=1+1\r\n'+62\r\n'-5\r\n'@SUM(A1)\r\n" ) );
	foreach ( array( ';', ',' ) as $pemisah ) {
		$baris = array_map( static fn( $n, $i ) => array( $n, "ke $i" ), $nilai, array_keys( $nilai ) );
		$hasil = isi_csv( Csv\tulis( array( 'nomor', 'nama' ), $baris, $pemisah ) );
		sama( $baris, array_map( 'array_values', array_values( $hasil ) ), "pemisah $pemisah" );
	}
} );

tes( 'Pembaruan dari versi 10 dan 11: tabel impor dan indeks log terpasang tanpa memuat bahasa', function () {
	global $wpdb;
	$unit = unit_baru();
	Database\perbarui( 'unit', array( 'kondisi' => 'rusak' ), array( 'id' => $unit ) );
	$log    = isi_tabel( 'log' );
	$teks   = array();
	$sadap  = static function ( $terjemahan, $asli, $domain ) use ( &$teks ) {
		if ( 'pikat-pinjam-alat' === $domain ) {
			$teks[] = $asli;
		}
		return $terjemahan;
	};
	$indeks = static fn() => array_values( array_unique( array_column( $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i', Database\tabel( 'log' ) ) ), 'Key_name' ) ) );
	foreach ( array( '10', '11' ) as $versi ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', Database\tabel( 'impor' ) ) );
		$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP KEY dibuat_pada, DROP KEY user_id', Database\tabel( 'log' ) ) );
		sama( array( 'PRIMARY', 'objek' ), $indeks() );
		add_filter( 'gettext', $sadap, 10, 3 );
		try {
			sama( '12', perbarui_dari( $versi ), "dari $versi" );
		} finally {
			remove_filter( 'gettext', $sadap, 10 );
		}
		sama( array( 'PRIMARY', 'dibuat_pada', 'objek', 'user_id' ), array_values( array_intersect( array( 'PRIMARY', 'dibuat_pada', 'objek', 'user_id' ), $indeks() ) ) );
		sama( 0, jumlah_baris( 'impor' ) );
	}
	sama( array(), $teks, 'migrasi berjalan sebelum bahasa dimuat' );
	sama( $log, array_slice( isi_tabel( 'log' ), 0, count( $log ) ), 'log lama utuh' );
	sama( 'Dicatat sebelum ada laporan kerusakan. Lihat catatan pinjamannya.', Kasus\ambil( 1 )->kerusakan );
} );

tes( 'Pratinjau impor yang lebih dari 24 jam dihapus pemeriksa tenggat', function () {
	foreach ( array( 1 => '-25 hours', 2 => '-23 hours' ) as $orang => $umur ) {
		Database\sisip( 'impor', array( 'user_id' => $orang, 'jenis' => 'peminjam', 'isi' => '[]', 'dibuat_pada' => jam_utc( $umur ) ) );
	}
	ditolak( fn() => Database\sisip( 'impor', array( 'user_id' => 2, 'jenis' => 'peminjam', 'isi' => '[]', 'dibuat_pada' => jam_utc( 'now' ) ), 'satu per orang' ), 'satu per orang' );
	periksa_tenggat();
	sama( array( '2' ), array_column( isi_tabel( 'impor' ), 'user_id' ) );
} );

tes( 'Sisa P60: bingkai foto kerusakan baru tampil setelah fotonya dipilih, foto barang tetap', function () {
	$id      = Kasus\buka( unit_baru(), RUSAK, foto_hp() );
	$bingkai = static fn( array $alamat ) => dokumen( petugas_buka( $alamat ) )->query( '//*[@id="pikat-pratinjau"]' )[0];
	foreach ( array( alamat_kasus_tes( $id ), alamat_kasus_tes( unit_baru( 'RTR-02' ), 'lapor' ) ) as $alamat ) {
		$satu = $bingkai( $alamat );
		sama( array( true, '' ), array( $satu->hasAttribute( 'hidden' ), trim( $satu->textContent ) ), wp_json_encode( $alamat ) );
	}
	sama( false, $bingkai( array( 'bagian' => 'barang', 'tampil' => 'tambah-jenis' ) )->hasAttribute( 'hidden' ) );
} );
