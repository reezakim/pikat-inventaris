<?php
/**
 * Paket G: impor barang, stok, dan peminjam. Datanya karangan.
 */

namespace Pikat\Tes;

use Pikat\Admin;
use Pikat\Csv;
use Pikat\Database;
use Pikat\Impor;
use Pikat\Jenis;
use Pikat\Kasus;
use Pikat\Peminjam;
use Pikat\Stok;
use Pikat\Tempat;
use Pikat\Unit;

defined( 'ABSPATH' ) || exit;

/** Semua tabel yang bisa berubah karena impor, kecuali titipannya sendiri. */
const TABEL_IMPOR = array( 'tempat', 'kategori', 'jenis', 'kelengkapan_jenis', 'unit', 'kelengkapan_unit', 'stok', 'mutasi_stok', 'peminjam', 'kasus', 'log' );

const CSV_BARANG = "nomor;jenis;tempat;kategori;merek;spesifikasi;izin;kelengkapan;catatan;kerusakan
RTR-01;Router Contoh;Lab Jaringan;Jaringan;Merek A;4 port;Semua peminjam;1 Adaptor + 2 Kabel power;Rak atas;
RTR-02;router contoh;lab jaringan;;;;;;;Port 3 mati
RTR-03;Router Contoh;Gudang;;;;;tanpa;;
OBG-01;Obeng Contoh;Gudang;Perkakas;;;;;;Gagangnya retak
";

const CSV_STOK = "jenis,satuan,tempat,jumlah,kategori,merek,izin,batas_menipis
Kabel Contoh,meter,Gudang,305,Jaringan,,semua,50
Kabel Contoh,meter,Lab Jaringan,20,,,,
Konektor Contoh,buah,Gudang,100,,,,
";

const CSV_PEMINJAM = "nama,identitas,kelompok,golongan,whatsapp,email,catatan
Contoh Andi,C-001,TI-1A,,81234567890,andi@contoh.test,
Contoh Budi,C-002,TI-1B,khusus,0812-3456-7891,,Asisten lab
";

const SEMUA_CSV = array( 'barang' => CSV_BARANG, 'stok' => CSV_STOK, 'peminjam' => CSV_PEMINJAM );

function keadaan_impor(): array {
	return array_combine( TABEL_IMPOR, array_map( __NAMESPACE__ . '\\isi_tabel', TABEL_IMPOR ) );
}

/** Mengunggah, lalu mengembalikan ID dan hasil pemeriksaannya. @return array{int, array} */
function pratinjau( string $jenis, string $csv ): array {
	$id = Impor\unggah( $jenis, $csv );
	return array( $id, Impor\periksa( $jenis, Impor\milik( $id )->baris ) );
}

function impor( string $jenis, string $csv ): array {
	list( $id, $hasil ) = pratinjau( $jenis, $csv );
	return Impor\simpan( $id, Impor\sidik( $hasil ) );
}

/** @return array<int, string> Nomor baris => hasilnya. */
function hasil_baris( array $hasil ): array {
	return array_column( $hasil['baris'], 'hasil', 'no' );
}

function sebab_baris( array $hasil, int $no ): string {
	return implode( ' ', array_column( $hasil['baris'], 'sebab', 'no' )[ $no ] );
}

/** @param string[] $baris Isi baris sesudah judulnya. */
function csv_barang( array $baris, string $judul = 'nomor,jenis,tempat,kategori,merek,spesifikasi,izin,kelengkapan,catatan,kerusakan' ): string {
	return $judul . "\n" . implode( "\n", $baris ) . "\n";
}

tes( 'Impor barang: jenis, kategori, tempat, kelengkapan, dan kasusnya tersimpan bersama', function () {
	list( $id, $hasil ) = pratinjau( 'barang', CSV_BARANG );
	sama( array( 'baru' => 4, 'lewat' => 0, 'salah' => 0 ), $hasil['jumlah'], wp_json_encode( $hasil['baris'] ) );
	sama( array( 'kategori' => array( 'Jaringan', 'Perkakas' ), 'tempat' => array( 'Lab Jaringan', 'Gudang' ), 'jenis' => array( 'Router Contoh', 'Obeng Contoh' ) ), Impor\nama_baru( $hasil ) );
	foreach ( TABEL_IMPOR as $tabel ) {
		sama( 0, jumlah_baris( $tabel ), "periksa() tidak mengubah $tabel" );
	}
	Impor\simpan( $id, Impor\sidik( $hasil ) );

	$jenis = array_column( Jenis\daftar(), null, 'nama' );
	$rtr   = $jenis['Router Contoh'];
	sama( array( 'Jaringan', 'Merek A', '4 port', 'semua', 'unit' ), array( $rtr->kategori, $rtr->merek, $rtr->spesifikasi, $rtr->izin, $rtr->cara_catat ) );
	sama( array( 'Perkakas', null, 'tidak' ), array( $jenis['Obeng Contoh']->kategori, $jenis['Obeng Contoh']->merek, $jenis['Obeng Contoh']->izin ) );
	$baku = array( 'Adaptor' => 1, 'Kabel power' => 2 );
	sama( $baku, array_map( 'intval', array_column( Jenis\kelengkapan( (int) $rtr->id ), 'jumlah', 'nama' ) ) );
	$unit = array_column( Unit\daftar(), null, 'nomor' );
	sama( array( $baku, $baku, array(), array() ), array_map( fn( $n ) => kelengkapan_unit( (int) $unit[ $n ]->id ), array( 'RTR-01', 'RTR-02', 'RTR-03', 'OBG-01' ) ) );
	sama( array( 'Lab Jaringan', 'Gudang', 'Rak atas', 'Router Contoh' ), array( $unit['RTR-02']->tempat_sekarang, $unit['RTR-03']->tempat_asal, $unit['RTR-01']->catatan, $unit['RTR-02']->nama ) );
	sama( 2, count( Tempat\daftar() ) );
	// L-12 dan M-7.
	periksa_m7();
	sama( array( 'OBG-01', 'RTR-02' ), array_values( array_filter( array_keys( $unit ), fn( $n ) => 'rusak' === $unit[ $n ]->kondisi ) ) );
	sama( array( array( 'Port 3 mati', 'belum_jelas', null ), array( 'Gagangnya retak', 'belum_jelas', null ) ), array_map( fn( $k ) => array( $k['kerusakan'], $k['penyebab'], $k['pinjaman_id'] ), isi_tabel( 'kasus' ) ) );
	sama( array(), Surat::ambil(), 'tidak ada email' );
	sama( 0, jumlah_baris( 'impor' ) );
} );

tes( 'Impor stok dan peminjam', function () {
	impor( 'stok', CSV_STOK );
	$stok = array_map( fn( $s ) => array( $s->nama, $s->tempat, $s->jumlah, $s->satuan, $s->batas_menipis ), Stok\daftar() );
	sama( array( array( 'Kabel Contoh', 'Gudang', '305', 'meter', '50' ), array( 'Kabel Contoh', 'Lab Jaringan', '20', 'meter', '0' ), array( 'Konektor Contoh', 'Gudang', '100', 'buah', '0' ) ), $stok );
	pastikan_cocok();
	sama( array( 'Stok awal' ), array_values( array_unique( array_column( isi_tabel( 'mutasi_stok' ), 'alasan' ) ) ) );

	atur_opsi( array( 'pikat_kirim_email' => 1 ) );
	impor( 'peminjam', CSV_PEMINJAM );
	$orang = array_map( fn( $o ) => array( $o->nama, $o->identitas, $o->kelompok, $o->golongan, $o->whatsapp, $o->email, $o->catatan, $o->user_id ), Peminjam\daftar() );
	sama( array( array( 'Contoh Andi', 'C-001', 'TI-1A', 'anggota', '6281234567890', 'andi@contoh.test', null, null ), array( 'Contoh Budi', 'C-002', 'TI-1B', 'khusus', '6281234567891', null, 'Asisten lab', null ) ), $orang );
	sama( array(), Surat::ambil(), 'L-11 tidak ada email' );
} );

tes( 'L-2 lima ratus baris dengan satu yang salah: tidak ada satu pun yang tersimpan', function () {
	$baris       = array_map( fn( $i ) => "N-$i,Jenis " . ( $i % 7 ) . ',Lab ' . ( $i % 3 ) . ',Kategori ' . ( $i % 7 ) . ',,,,1 Adaptor,,' . ( $i % 50 ? '' : 'Rusak' ), range( 1, 500 ) );
	$salah       = $baris;
	$salah[ 249 ] = 'N-1,Jenis 5,Lab 1,,,,,,,';
	list( $id, $hasil ) = pratinjau( 'barang', csv_barang( $salah ) );
	sama( array( 'baru' => 499, 'lewat' => 0, 'salah' => 1 ), $hasil['jumlah'] );
	memuat( sebab_baris( $hasil, 251 ), array( 'baris 2' ) );
	$semula = keadaan_impor();
	ditolak( fn() => Impor\simpan( $id, Impor\sidik( $hasil ) ), '1 baris yang salah' );
	sama( $semula, keadaan_impor() );

	list( $id, $hasil ) = pratinjau( 'barang', csv_barang( $baris ) );
	$semula             = keadaan_impor();
	// Database berhenti di tengah: di unit ke-300, lalu di kasus, lalu tepat di langkah terakhir.
	foreach ( array( array( 'unit', 300 ), array( 'kasus', 5 ), array( 'impor', 1 ) ) as list( $tabel, $ke ) ) {
		$hitung = 0;
		$rusak  = static function ( string $kueri ) use ( $tabel, $ke, &$hitung ): string {
			$awal = 'impor' === $tabel ? 'DELETE FROM `' : 'INSERT INTO `';
			return str_starts_with( $kueri, $awal . Database\tabel( $tabel ) . '`' ) && ++$hitung === $ke ? 'BUKAN SQL' : $kueri;
		};
		add_filter( 'query', $rusak );
		try {
			ditolak( fn() => Impor\simpan( $id, Impor\sidik( $hasil ) ), 'belum tersimpan' );
		} finally {
			remove_filter( 'query', $rusak );
		}
		sama( $ke, $hitung, "$tabel pernah sampai" );
		sama( $semula, keadaan_impor(), $tabel );
		sama( 1, jumlah_baris( 'impor' ), 'pratinjaunya masih ada, jadi bisa dicoba lagi' );
	}
	Impor\simpan( $id, Impor\sidik( $hasil ) );
	sama( array( 500, 7, 3, 7, 10 ), array_map( __NAMESPACE__ . '\\jumlah_baris', array( 'unit', 'jenis', 'tempat', 'kategori', 'kasus' ) ) );
} );

tes( 'L-3 berkas yang sama diimpor dua kali: yang kedua melewati semuanya', function () {
	foreach ( SEMUA_CSV as $jenis => $csv ) {
		impor( $jenis, $csv );
		$semula = keadaan_impor();
		list( $id, $hasil ) = pratinjau( $jenis, $csv );
		sama( array( 0, 0 ), array( $hasil['jumlah']['baru'], $hasil['jumlah']['salah'] ), $jenis );
		sama( array( 'lewat' ), array_values( array_unique( hasil_baris( $hasil ) ) ), $jenis );
		sama( array( 'kategori' => array(), 'tempat' => array(), 'jenis' => array() ), Impor\nama_baru( $hasil ) );
		ditolak( fn() => Impor\simpan( $id, Impor\sidik( $hasil ) ), 'Tidak ada yang baru' );
		sama( $semula, keadaan_impor(), $jenis );
	}
	pastikan_cocok();
} );

tes( 'Yang sudah ada tidak ditimpa, dan yang di arsip dilewati dengan keterangan', function () {
	impor( 'barang', CSV_BARANG );
	Unit\arsipkan( (int) array_column( Unit\daftar(), 'id', 'nomor' )['RTR-03'] );
	$lama = isi_tabel( 'jenis' );
	list( $id, $hasil ) = pratinjau( 'barang', csv_barang( array( 'rtr-03,Baru,Baru,,,,,,,', 'RTR-04,ROUTER CONTOH,Gudang,Kategori Lain,Merek Z,Lain,tidak,,,' ) ) );
	sama( array( 2 => 'lewat', 3 => 'baru' ), hasil_baris( $hasil ) );
	memuat( sebab_baris( $hasil, 2 ), array( 'arsip' ) );
	sama( array( 'kategori' => array(), 'tempat' => array(), 'jenis' => array() ), Impor\nama_baru( $hasil ), 'nama di baris yang dilewati dan jenis lama tidak dibuatkan' );
	Impor\simpan( $id, Impor\sidik( $hasil ) );
	sama( $lama, isi_tabel( 'jenis' ), 'jenis lama tidak berubah' );
	sama( array( 'Adaptor' => 1, 'Kabel power' => 2 ), kelengkapan_unit( (int) array_column( Unit\daftar(), 'id', 'nomor' )['RTR-04'] ), 'memakai kelengkapan baku' );

	impor( 'peminjam', CSV_PEMINJAM );
	Peminjam\arsipkan( 1 );
	list( , $hasil ) = pratinjau( 'peminjam', "nama,identitas\nOrang Lain,c-001\ncontoh budi,C-009\nContoh Cici,C-010\nContoh Cici,C-011\n" );
	sama( array( 2 => 'lewat', 3 => 'baru', 4 => 'baru', 5 => 'baru' ), hasil_baris( $hasil ) );
	memuat( sebab_baris( $hasil, 2 ), array( 'arsip' ) );
	sama( array( 0, 1, 0, 1 ), array_map( 'count', array_column( $hasil['baris'], 'peringatan' ) ), 'O-3 nama kembar hanya diperingatkan' );
} );

tes( 'Semua kesalahan ditampilkan sekaligus, dengan nomor barisnya', function () {
	tempat_tes();
	Tempat\simpan( 0, 'Lama', false );
	jenis_habis( 'Kabel Lama' );
	Jenis\arsipkan( jenis_baru( array( 'nama' => 'Arsip Lama' ) ) );
	list( , $hasil ) = pratinjau( 'barang', csv_barang( array(
		',,,,,,,,,',
		'A-1,,Lama,,,,mungkin,0 Adaptor,,',
		'6,Router,Jurusan,,,,,,,',
		'"6,28123E+12",Router,Jurusan,,,,,,,',
		'A-2,Kabel Lama,Jurusan,,,,,,,',
		'A-3,Arsip Lama,Jurusan,,,,,,,',
		'a-2,Router,Jurusan,,,,,Adaptor + 1 adaptor,,',
		'A-4,Baru,Jurusan,Satu,Merek A,,semua,,,',
		'A-5,Baru,Jurusan,Dua,Merek B,x,khusus,,,',
		'A-6,Baru,Jurusan,satu,merek a,X,,,,',
		'A-7,Router,Jurusan,,,,,2,,,lebih',
		',Router,Jurusan,,,,,,,',
	) ) );
	$harus = array(
		3  => array( 'Jenis', 'Tempat "Lama"', 'Izin "mungkin"', 'Adaptor' ),
		5  => array( 'Excel', 'Teks' ),
		6  => array( 'habis pakai', 'Stok' ),
		7  => array( 'diarsipkan' ),
		8  => array( 'baris 6', 'dua kali' ),
		10 => array( 'Kategori', 'Merek', 'Izin', 'baris 9' ),
		12 => array( 'lebih banyak', '"2"' ),
		13 => array( 'Nomor unit wajib' ),
	);
	foreach ( $harus as $no => $potongan ) {
		sama( 'salah', hasil_baris( $hasil )[ $no ], "baris $no" );
		memuat( sebab_baris( $hasil, $no ), $potongan );
	}
	sama( array( 4 => 'baru', 9 => 'baru', 11 => 'baru' ), array_filter( hasil_baris( $hasil ), fn( $h ) => 'salah' !== $h ) );

	list( , $hasil ) = pratinjau( 'stok', "jenis,satuan,tempat,jumlah,batas_menipis\nKabel Lama,roll,Jurusan,5,\nBaru,,Jurusan,1.5,-1\nBaru,meter,Jurusan,5,\nBARU,meter,jurusan,6,\nBaru,buah,Fakultas,6,\nRouter,meter,,0,\n" );
	foreach ( array( 2 => array( 'meter' ), 3 => array( 'Satuan', 'Jumlah', 'Batas menipis' ), 5 => array( 'baris 3', 'dua kali' ), 6 => array( 'Satuan' ), 7 => array( 'Tempat', 'Jumlah' ) ) as $no => $potongan ) {
		memuat( sebab_baris( $hasil, $no ), $potongan );
	}
	jenis_baru( array( 'nama' => 'Router' ) );
	list( , $hasil ) = pratinjau( 'stok', "jenis,satuan,tempat,jumlah\nRouter,buah,Jurusan,5\n" );
	memuat( sebab_baris( $hasil, 2 ), array( 'per unit', 'Barang' ) );

	list( , $hasil ) = pratinjau( 'peminjam', "nama,identitas,golongan,whatsapp,email\n,X-1,dosen,123,bukan email\nAndi,,,\"6,28123E+12\",\nBudi,2.20123E+12,,,\nCici,X-1,,,\n" );
	foreach ( array( 2 => array( 'Nama', 'Golongan "dosen"', 'WhatsApp', 'Email' ), 3 => array( 'Identitas wajib', 'Excel' ), 4 => array( 'Excel' ), 5 => array( 'baris 2', 'dua kali' ) ) as $no => $potongan ) {
		memuat( sebab_baris( $hasil, $no ), $potongan );
	}
} );

tes( 'Kelengkapan: tanpa angka berarti satu, kosong berarti baku, dan tulisannya bisa bolak-balik', function () {
	$bolak = array(
		array( 'Adaptor' => 1, 'Kabel power' => 2 ),
		array(),
		array( 'Mouse + pad' => 1, 'Kabel A+B' => 3 ),
		array( '+ depan' => 1, 'belakang +' => 2, 'a ++ b' => 1 ),
		array( '2 pin' => 1, 'tanpa' => 1, '7' => 4 ),
	);
	foreach ( $bolak as $isi ) {
		$teks = Impor\tulis_kelengkapan( $isi );
		sama( $isi, Impor\baca_kelengkapan( $teks ), $teks );
	}
	sama( '1 Adaptor + 2 Kabel power', Impor\tulis_kelengkapan( $bolak[0] ) );
	sama( array( 'Adaptor' => 1, 'Kabel' => 2 ), Impor\baca_kelengkapan( 'Adaptor  +  2 Kabel' ) );
	sama( null, Impor\baca_kelengkapan( '' ) );
	ditolak( fn() => Impor\baca_kelengkapan( '2 + Adaptor' ), '"2"' );
	ditolak( fn() => Impor\baca_kelengkapan( '1 Adaptor + ' ), 'kosong' );
	ditolak( fn() => Impor\baca_kelengkapan( '10000 Baut' ), 'Baut' );
} );

tes( 'Nomor yang kembar menurut database ditolak dengan nomor barisnya, dan semuanya batal', function () {
	// Huruf lebar: menurut PHP berbeda dari huruf biasa, menurut kunci unik database sama.
	foreach ( array(
		array( 'barang', "nomor,jenis,tempat\nA1,Router,Lab\n\u{FF21}1,Router,Lab\n", 'Baris 3' ),
		array( 'barang', "nomor,jenis,tempat\nA1,Router,Lab\nA2,\u{FF32}outer,Lab\n", 'Baris 3' ),
		array( 'barang', "nomor,jenis,tempat\nA1,Router,Lab\nA2,Router,\u{FF2C}ab\n", 'Baris 3' ),
		array( 'stok', "jenis,satuan,tempat,jumlah\nKabel,m,Lab,1\n\u{FF2B}abel,m,Lab,1\n", 'Baris 3' ),
		array( 'peminjam', "nama,identitas\nAndi,A1\nBudi,\u{FF21}1\n", 'Baris 3' ),
	) as list( $jenis, $csv, $pesan ) ) {
		ditolak( fn() => impor( $jenis, $csv ), $pesan );
		foreach ( TABEL_IMPOR as $tabel ) {
			sama( 0, jumlah_baris( $tabel ), $tabel );
		}
	}
	list( , $hasil ) = pratinjau( 'barang', "nomor,jenis,tempat\nCafé,Router,Lab\ncafe,Router,Lab\n" );
	memuat( sebab_baris( $hasil, 3 ), array( 'dua kali' ) );
} );

tes( 'L-10 data yang berubah di antara pratinjau dan Simpan tidak tersimpan diam-diam', function () {
	tempat_tes();
	$jenis = jenis_baru( array( 'nama' => 'Router Contoh', 'kelengkapan' => array( array( 'nama' => 'Adaptor', 'jumlah' => 1 ) ) ) );
	$csv   = csv_barang( array( 'RTR-01,Router Contoh,Jurusan,,,,,,,', 'RTR-02,Router Contoh,Jurusan,,,,,,,' ) );
	$ubah  = array(
		'nomornya dipakai'   => fn() => Unit\tambah( isian_unit( array( 'nomor' => 'RTR-02', 'jenis_id' => $jenis ) ) ),
		'kelengkapan baku'   => fn() => Jenis\simpan( $jenis, isian_jenis( array( 'nama' => 'Router Contoh', 'kelengkapan' => array( array( 'nama' => 'Adaptor', 'jumlah' => 2 ) ) ) ) ),
		'tempat dimatikan'   => fn() => Tempat\simpan( 1, 'Jurusan', false ),
	);
	foreach ( $ubah as $soal => $kerja ) {
		list( $id, $hasil ) = pratinjau( 'barang', $csv );
		$kerja();
		$semula = keadaan_impor();
		ditolak( fn() => Impor\simpan( $id, Impor\sidik( $hasil ) ), 'berubah' );
		sama( $semula, keadaan_impor(), $soal );
	}
	Tempat\simpan( 1, 'Jurusan', true );
	list( $id, $hasil ) = pratinjau( 'barang', $csv );
	Impor\simpan( $id, Impor\sidik( $hasil ) );
	ditolak( fn() => Impor\simpan( $id, Impor\sidik( $hasil ) ), 'tidak ditemukan' );
	sama( 2, jumlah_baris( 'unit' ), 'satu pratinjau hanya bisa disimpan sekali' );
} );

tes( 'L-13 stok yang keburu dibuat petugas lain tidak bertambah', function () {
	$jenis = jenis_habis( 'Kabel Contoh' );
	list( $id, $hasil ) = pratinjau( 'stok', "jenis,satuan,tempat,jumlah\nKabel Contoh,meter,Jurusan,50\n" );
	// Tersimpan tepat setelah diperiksa ulang, jadi yang menolak harus kunci uniknya.
	$selip = static function ( string $kueri ) use ( &$selip, $jenis ): string {
		if ( str_starts_with( $kueri, 'INSERT INTO `' . Database\tabel( 'stok' ) . '`' ) ) {
			remove_filter( 'query', $selip );
			$lain = new \mysqli( DB_HOST, DB_USER, DB_PASSWORD, DB_NAME );
			$lain->query( 'INSERT INTO ' . Database\tabel( 'stok' ) . " ( jenis_id, tempat_id, jumlah ) VALUES ( $jenis, 1, 7 )" );
			$lain->close();
		}
		return $kueri;
	};
	add_filter( 'query', $selip );
	try {
		ditolak( fn() => Impor\simpan( $id, Impor\sidik( $hasil ) ), 'Baris 2' );
	} finally {
		remove_filter( 'query', $selip );
	}
	sama( array( '7' ), array_column( isi_tabel( 'stok' ), 'jumlah' ) );
	sama( 0, jumlah_baris( 'mutasi_stok' ) );
} );

tes( 'Pratinjau hanya milik pengunggahnya, dan unggahan baru menggantikan yang lama', function () {
	list( $id, $hasil ) = pratinjau( 'peminjam', CSV_PEMINJAM );
	sebagai( 'pikat_petugas', function () use ( $id, $hasil ) {
		sama( null, Impor\milik( $id ) );
		ditolak( fn() => Impor\simpan( $id, Impor\sidik( $hasil ) ), 'tidak ditemukan' );
		$html = buka_situs( array( 'bagian' => 'laporan', 'tampil' => 'pratinjau', 'id' => $id ) );
		memuat( $html, array( 'tidak ditemukan' ), array( 'Contoh Andi', 'C-001' ) );
		sama( 'error', kirim_form( 'pikat_simpan_impor', array( 'id' => $id, 'sidik' => Impor\sidik( $hasil ) ) )['jenis'] );
		kirim_form( 'pikat_batal_impor', array( 'id' => $id ) );
	} );
	sama( array( 1, 0 ), array( jumlah_baris( 'impor' ), jumlah_baris( 'peminjam' ) ) );
	$baru = Impor\unggah( 'stok', CSV_STOK );
	sama( array( 1, null, 'stok' ), array( jumlah_baris( 'impor' ), Impor\milik( $id ), Impor\milik( $baru )->jenis ) );
	kirim_form( 'pikat_batal_impor', array( 'id' => $baru ) );
	sama( 0, jumlah_baris( 'impor' ) );
} );

tes( 'U-1 log impor berisi jenis berkas dan jumlahnya, tanpa data orangnya', function () {
	impor( 'peminjam', CSV_PEMINJAM );
	sama( array( 'jenis' => 'peminjam', 'baru' => 2, 'lewat' => 0 ), data_log( 'impor' ) );
	sama( array( 1, 2 ), array( jumlah_log( 'impor' ), jumlah_log( 'tambah' ) ) );
	sama( 0, preg_match( '/Contoh|C-00|8123|@/', semua_log() ) );
} );

tes( 'Halaman pratinjau: yang salah lebih dulu, 50 per halaman, dan tanpa tombol Simpan', function () {
	$baris = array_map( fn( $i ) => "N-$i,Router <b>,Lab Jaringn,,,,,,,", range( 1, 60 ) );
	$baris[] = 'N-61,,Lab Jaringn,,,,,,,';
	$id   = sebagai( 'pikat_petugas', fn() => Impor\unggah( 'barang', csv_barang( $baris, 'nomor,jenis,tempat,kategori,merek,spesifikasi,izin,kelengkapan,catatan,warna' ) ) );
	$buka = fn( int $hal = 1 ) => petugas_buka( array( 'bagian' => 'laporan', 'tampil' => 'pratinjau', 'id' => $id, 'hal' => $hal ) );
	$html = $buka();
	periksa_markup( 'pratinjau', $html );
	memuat( $html, array( '60 baru', '1 salah', 'Lab Jaringn', 'Router &lt;b&gt;', 'warna', 'Halaman 1 dari 2', 'pikat_batal_impor' ), array( 'pikat_simpan_impor', '<b>' ) );
	$nomor = static fn( string $h ) => array_map( fn( $e ) => $e->textContent, iterator_to_array( dokumen( $h )->query( '//li[contains(@class,"pikat-baris")]//strong' ) ) );
	sama( array( 'Baris 62: N-61', 'Baris 2: N-1' ), array_slice( $nomor( $html ), 0, 2 ) );
	sama( array( 50, 11 ), array( count( $nomor( $html ) ), count( $nomor( $buka( 2 ) ) ) ) );
	$hasil = petugas_kirim( 'pikat_simpan_impor', array( 'id' => $id, 'sidik' => Impor\sidik( Impor\periksa( 'barang', Csv\baca( csv_barang( $baris ), array( 'nomor' ), array() )['baris'] ) ) ) );
	sama( array( 'error', 0 ), array( $hasil['jenis'], jumlah_baris( 'unit' ) ) );
	memuat( $hasil['tujuan'], array( 'tampil=pratinjau', "id=$id" ) );
} );

tes( 'Halaman impor: contohnya bisa langsung diimpor, dan Simpan mengikuti yang dilihat', function () {
	$html = petugas_buka( array( 'bagian' => 'laporan', 'tampil' => 'impor' ) );
	periksa_markup( 'impor', $html );
	memuat( $html, array( 'multipart/form-data', 'action=pikat_unggah_impor', 'type="file"' ) );
	foreach ( Impor\JENIS as $jenis ) {
		memuat( $html, array( "contoh-impor-$jenis.csv" ) );
		$teks = file_get_contents( dirname( PIKAT_FILE ) . "/assets/contoh-impor-$jenis.csv" );
		sama( array( true, true ), array( str_starts_with( $teks, BOM ), str_contains( $teks, "\r\n" ) ), 'bentuk Excel Indonesia' );
		sebagai( 'pikat_petugas', function () use ( $jenis, $teks ) {
			$id   = Impor\unggah( $jenis, $teks );
			$html = buka_situs( array( 'bagian' => 'laporan', 'tampil' => 'pratinjau', 'id' => $id ) );
			periksa_markup( "pratinjau $jenis", $html );
			sama( array(), Impor\milik( $id )->diabaikan );
			$sidik = dokumen( $html )->query( '//input[@name="sidik"]/@value' )[0]->nodeValue;
			$hasil = kirim_form( 'pikat_simpan_impor', compact( 'id', 'sidik' ) );
			sama( 'success', $hasil['jenis'], "$jenis: " . $hasil['teks'] );
		} );
	}
	sama( true, jumlah_baris( 'unit' ) > 2 && jumlah_baris( 'stok' ) > 1 && jumlah_baris( 'peminjam' ) > 1 );
} );

tes( 'Impor ditolak untuk selain petugas, dan kiriman yang terlalu besar menyebut berkasnya, bukan foto', function () {
	foreach ( array( 'pikat_unggah_impor', 'pikat_simpan_impor', 'pikat_batal_impor' ) as $aksi ) {
		sama( true, isset( Admin\daftar_aksi()[ $aksi ] ) );
		foreach ( array( '', 'subscriber', 'pikat_peminjam', 'pikat_penanggung_jawab' ) as $role ) {
			sama( 403, kode_untuk( $role, $aksi ), "$aksi sebagai $role" );
		}
	}
	foreach ( array( '', 'subscriber', 'pikat_peminjam', 'pikat_penanggung_jawab' ) as $role ) {
		foreach ( array( 'impor', 'pratinjau' ) as $tampil ) {
			memuat( sebagai( $role, fn() => buka_situs( array( 'bagian' => 'laporan', 'tampil' => $tampil, 'id' => 1 ) ) ), array(), array( 'admin-post', 'contoh-impor' ) );
		}
	}
	$_SERVER['CONTENT_LENGTH'] = '99999999';
	try {
		$hasil = petugas_kirim( 'pikat_unggah_impor', array() );
	} finally {
		unset( $_SERVER['CONTENT_LENGTH'] );
	}
	memuat( $hasil['teks'], array( '1 MB' ), array( 'oto' ) );
	$tanpa = petugas_kirim( 'pikat_unggah_impor', array( 'jenis' => 'barang' ) );
	memuat( $tanpa['teks'], array( 'Pilih' ) );
	sama( 'error', $tanpa['jenis'] );
} );
