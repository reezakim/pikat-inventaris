<?php
/**
 * P55 bagian 2: susunan Meja, siluet, waktu dekat, dan Tambah barang.
 */

namespace Pikat\Tes;

use Pikat\Admin;
use Pikat\Jenis;
use Pikat\Peminjam;
use Pikat\Penerimaan;
use Pikat\Publik;
use Pikat\Tempat;
use Pikat\Unit;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

/** Semua halaman petugas dengan data yang mengisi setiap bagiannya. */
function semua_halaman_petugas(): array {
	$unit  = unit_baru();
	$id    = pinjam( $unit );
	$orang = (int) Peminjam\daftar()[0]->id;
	$cek   = pinjam( unit_baru( 'CEK-01' ) );
	terima_semua( $cek, 'belum_kembali' );
	$barang = (int) \Pikat\Pinjaman\kelengkapan( $cek )[0]->id;
	$kosong = unit_baru( 'Router 09' );
	$jenis  = (int) Unit\ambil( $unit )->jenis_id;
	\Pikat\Kategori\simpan( 0, 'Jaringan', 'networking' );
	$alamat = array(
		array( 'bagian' => 'meja' ),
		array( 'bagian' => 'meja', 'cari' => 'entah' ),
		array( 'bagian' => 'meja', 'tampil' => 'serahkan' ),
		array( 'bagian' => 'meja', 'tampil' => 'detail', 'id' => $id ),
		array( 'bagian' => 'meja', 'tampil' => 'detail', 'id' => $cek ),
		array( 'bagian' => 'meja', 'tampil' => 'terima', 'id' => $id ),
		array( 'bagian' => 'meja', 'tampil' => 'periksa', 'id' => $cek ),
		array( 'bagian' => 'meja', 'tampil' => 'tutup', 'id' => $barang ),
		array( 'bagian' => 'meja', 'tampil' => 'tindak-lanjut', 'id' => $id ),
		array( 'bagian' => 'meja', 'tampil' => 'hilang', 'id' => $id ),
		array( 'bagian' => 'barang' ),
		array( 'bagian' => 'barang', 'tampil' => 'jenis', 'id' => $jenis ),
		array( 'bagian' => 'barang', 'tampil' => 'tambah' ),
		array( 'bagian' => 'barang', 'tampil' => 'tambah', 'jenis_id' => $jenis ),
		array( 'bagian' => 'barang', 'tampil' => 'tambah-jenis' ),
		array( 'bagian' => 'barang', 'tampil' => 'ubah-jenis', 'id' => $jenis ),
		array( 'bagian' => 'barang', 'tampil' => 'arsipkan-jenis', 'id' => $jenis ),
		array( 'bagian' => 'barang', 'tampil' => 'lihat', 'id' => $unit ),
		array( 'bagian' => 'barang', 'tampil' => 'ubah', 'id' => $unit ),
		array( 'bagian' => 'barang', 'tampil' => 'arsipkan', 'id' => $kosong ),
		array( 'bagian' => 'barang', 'tampil' => 'kategori' ),
		array( 'bagian' => 'peminjam' ),
		array( 'bagian' => 'peminjam', 'tampil' => 'tambah' ),
		array( 'bagian' => 'peminjam', 'tampil' => 'lihat', 'id' => $orang ),
		array( 'bagian' => 'peminjam', 'tampil' => 'ubah', 'id' => $orang ),
		array( 'bagian' => 'peminjam', 'tampil' => 'arsipkan', 'id' => $orang ),
		array( 'bagian' => 'tempat' ),
		array( 'bagian' => 'tempat', 'id' => 1 ),
		array( 'bagian' => 'tempat', 'id' => 999 ),
	);
	$hasil = array();
	foreach ( $alamat as $satu ) {
		$hasil[ wp_json_encode( $satu ) ] = buka_situs( $satu );
	}
	$hasil['masuk']   = sebagai( '', fn() => buka_situs() );
	$hasil['ditolak'] = sebagai( 'subscriber', fn() => buka_situs() );
	return $hasil;
}

function terima_semua( int $id, string $hasil ): void {
	$isian = array();
	foreach ( \Pikat\Pinjaman\kelengkapan( $id ) as $barang ) {
		$isian[ (int) $barang->id ] = array( 'hasil' => $hasil, 'jumlah' => 'lengkap' === $hasil ? (int) $barang->jumlah_diserahkan : 0 );
	}
	Penerimaan\terima( $id, (int) Tempat\daftar()[0]->id, $isian, '' );
}

function dokumen( string $html ): \DOMXPath {
	$dokumen = new \DOMDocument();
	@$dokumen->loadHTML( '<?xml encoding="utf-8">' . $html ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- DOM belum mengenal elemen HTML5.
	return new \DOMXPath( $dokumen );
}

/** Berlaku untuk halaman siapa pun. */
function periksa_markup( string $nama, string $html ): void {
	$cari = dokumen( $html );
	foreach ( $cari->query( '//*[@class]' ) as $elemen ) {
		foreach ( preg_split( '/\s+/', trim( $elemen->getAttribute( 'class' ) ) ) as $kelas ) {
			sama( true, str_starts_with( $kelas, 'pikat-' ), "kelas $kelas di $nama" );
		}
	}
	foreach ( $cari->query( '//select | //textarea | //input[not(@type="hidden")]' ) as $isian ) {
		$id    = $isian->getAttribute( 'id' );
		$label = $isian->hasAttribute( 'aria-label' )
			|| $cari->query( 'ancestor::label', $isian )->length
			|| ( $id && $cari->query( '//label[@for="' . $id . '"]' )->length );
		sama( true, $label, 'label untuk ' . $isian->getAttribute( 'name' ) . ' di ' . $nama );
	}
	$id = array_map( static fn( $e ) => $e->getAttribute( 'id' ), iterator_to_array( $cari->query( '//*[@id]' ) ) );
	sama( array(), array_values( array_diff_key( $id, array_unique( $id ) ) ), "id ganda di $nama" );
	sama( 1, $cari->query( '//h1' )->length, "satu h1 di $nama" );
}

tes( 'Semua kelas CSS milik PIKAT, dan setiap isian punya label', function () {
	foreach ( semua_halaman_petugas() as $nama => $html ) {
		periksa_markup( $nama, $html );
	}
} );

tes( 'Meja: tiap baris punya satu tombol, dan hanya yang terlambat berwarna penuh', function () {
	pinjam( unit_baru( 'WAJAR-01' ), array( 'peminjam_nama' => 'Contoh Wajar' ) );
	atur_pinjaman( pinjam( unit_baru( 'TELAT-01' ), array( 'peminjam_nama' => 'Contoh Telat' ) ), array( 'tenggat' => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS - 60 ) ) );
	$cek = pinjam( unit_baru( 'CEK-01' ), array( 'peminjam_nama' => 'Contoh Cek' ) );
	terima_semua( $cek, 'belum_kembali' );

	$cari  = dokumen( buka_situs() );
	$baris = array();
	foreach ( $cari->query( '//*[contains(concat(" ",@class," ")," pikat-baris ")]' ) as $satu ) {
		$tombol = $cari->query( './/*[contains(concat(" ",@class," ")," pikat-tombol ")]', $satu );
		sama( 1, $tombol->length, 'satu tombol di ' . $satu->textContent );
		sama( 1, $cari->query( './/*[contains(@class,"pikat-gambar")]', $satu )->length, 'gambar' );
		preg_match( '/[A-Z]+-01/', $satu->textContent, $nomor );
		$baris[ $nomor[0] ] = array(
			str_contains( $tombol[0]->getAttribute( 'class' ), 'pikat-utama' ),
			trim( $tombol[0]->textContent ),
			1 === $cari->query( 'ancestor::aside', $satu )->length,
			$cari->query( './/a[contains(@href,"tampil=detail")]', $satu )->length,
		);
	}
	sama(
		array(
			'TELAT-01' => array( true, 'Terima', false, 1 ),
			'WAJAR-01' => array( false, 'Terima', false, 1 ),
			'CEK-01'   => array( false, 'Periksa', true, 1 ),
		),
		$baris
	);
	$html = buka_situs();
	sama( true, str_contains( $html, 'Adaptor belum kembali' ), 'sebabnya disebut' );
	sama( false, str_contains( buka_situs( array( 'saring' => 'terlambat' ) ), 'WAJAR-01' ), 'saringan' );
	sama( true, str_contains( buka_situs( array( 'saring' => 'dipinjam' ) ), 'TELAT-01' ), 'yang terlambat juga dipinjam' );
	sama( array( true, false ), array( str_contains( buka_situs( array( 'cari' => 'telat' ) ), 'TELAT-01' ), str_contains( buka_situs( array( 'cari' => 'telat' ) ), 'WAJAR-01' ) ), 'pencarian' );
} );

tes( 'Meja tidak menjalankan kueri per baris', function () {
	global $wpdb;
	$hitung = static function () use ( $wpdb ): int {
		wp_cache_flush();
		$awal = $wpdb->num_queries;
		buka_situs();
		return $wpdb->num_queries - $awal;
	};
	$buat = static function ( string $nomor ): void {
		pinjam( unit_baru( $nomor ), array( 'peminjam_nama' => 'Contoh ' . $nomor ) );
		terima_semua( pinjam( unit_baru( 'CEK-' . $nomor ), array( 'peminjam_nama' => 'Contoh cek ' . $nomor ) ), 'belum_kembali' );
	};
	$buat( 'A-1' );
	$hitung();
	$satu = $hitung();
	$buat( 'A-2' );
	$buat( 'A-3' );
	sama( $satu, $hitung() );
} );

tes( 'Siluet dipilih dari kata di nama, yang lebih khusus dulu', function () {
	$contoh = array(
		'Router Mikrotik RB951'  => 'router',
		'LAN tester'             => 'tester',
		'Kabel LAN 5 m'          => 'kabel',
		'USB LAN'                => 'usb-lan',
		'Tang crimping'          => 'crimping',
		'Tang potong'            => 'tang',
		'IP Camera Hikvision'    => 'ip-camera',
		'IP phone'               => 'ip-phone',
		'Access Point TP-Link'   => 'ap',
		'Multitester Winner'     => 'multitester',
		'PC Rakitan'             => 'pc',
		'Rak server'             => 'rak-server',
		'Meja'                   => 'meja',
		'LAPTOP Acer'            => 'laptop',
		'Konektor RJ45'          => 'konektor',
		'Kapal selam'            => '',
		'Proyektor Epson'        => '',
		'Sapu'                   => '',
	);
	foreach ( $contoh as $nama => $harapan ) {
		sama( $harapan, Publik\siluet( $nama ), $nama );
	}
	$folder = dirname( PIKAT_FILE ) . '/assets/siluet/';
	foreach ( Publik\SILUET as $kode ) {
		sama( true, is_file( $folder . $kode . '.svg' ), $kode );
	}
	sama( array(), array_diff( array_map( static fn( $b ) => basename( $b, '.svg' ), glob( $folder . '*.svg' ) ), Publik\SILUET ), 'siluet yang tidak pernah dipakai' );
	$tanpa = isi_halaman( fn() => Publik\gambar_jenis( (object) array( 'nama' => 'Sapu <b>', 'foto_id' => null ) ) );
	sama( array( true, false ), array( str_contains( $tanpa, 'Sapu &lt;b&gt;' ), str_contains( $tanpa, '<img' ) ), 'tanpa siluet, namanya yang tampil' );
} );

tes( 'Waktu dalam seminggu ditulis dengan nama hari', function () {
	$zona = static fn() => 'Asia/Jakarta';
	add_filter( 'pre_option_timezone_string', $zona );
	try {
		$kini = '2026-12-29 03:00:00'; // Selasa 10.00.
		sama( 'Kamis 15.00', Waktu\tampil( '2026-12-31 08:00:00', $kini ) );
		sama( 'Senin 15.00', Waktu\tampil( '2027-01-04 08:00:00', $kini ) );
		sama( '5 Januari 2027 15.00', Waktu\tampil( '2027-01-05 08:00:00', $kini ), 'hari yang sama minggu depan tidak boleh tertukar dengan hari ini' );
		sama( '27 Desember 2026 15.00', Waktu\tampil( '2026-12-27 08:00:00', $kini ), 'yang sudah lewat' );
		sama( array( 'hari ini 15.00', 'Kamis 15.00' ), array( Waktu\tampil_kalimat( '2026-12-29 08:00:00', $kini ), Waktu\tampil_kalimat( '2026-12-31 08:00:00', $kini ) ) );
	} finally {
		remove_filter( 'pre_option_timezone_string', $zona );
	}
} );

tes( 'Detail pinjaman selalu menulis tanggal lengkap', function () {
	$id       = pinjam( unit_baru() );
	$pinjaman = \Pikat\Pinjaman\ambil( $id );
	$html     = buka_situs( array( 'tampil' => 'detail', 'id' => $id ) );
	sama( true, str_contains( $html, Waktu\tampil_lengkap( $pinjaman->tenggat ) ), 'tenggat' );
	sama( true, str_contains( $html, Waktu\tampil_lengkap( $pinjaman->diserahkan_pada ) ), 'diserahkan' );
} );

function isian_barang( array $ganti = array() ): array {
	return $ganti + array(
		'nama'           => 'Router Mikrotik RB951',
		'kategori_id'    => 0,
		'merek'          => '',
		'spesifikasi'    => '',
		'izin'           => 'tidak',
		'maks_per_orang' => '',
		'kelengkapan'    => array( array( 'nama' => 'Adaptor', 'jumlah' => 1 ) ),
		'jumlah_unit'    => 5,
		'nomor'          => 'RTR-01',
		'tempat_asal_id' => Tempat\daftar() ? (int) Tempat\daftar()[0]->id : 0,
	);
}

tes( 'Tambah barang menyimpan jenis dan unitnya sekaligus', function () {
	Tempat\simpan( 0, 'Jurusan' );
	$hasil = kirim_form( 'pikat_simpan_jenis', isian_barang() );
	sama( 'success', $hasil['jenis'], $hasil['teks'] );
	sama( array( 1, 5, 5 ), array( jumlah_baris( 'jenis' ), jumlah_baris( 'unit' ), jumlah_baris( 'kelengkapan_unit' ) ) );
	sama( array( 'RTR-01', 'RTR-05' ), array( Unit\daftar()[0]->nomor, Unit\daftar()[4]->nomor ) );
	sama( Admin\alamat_jenis( (int) Jenis\daftar()[0]->id ), $hasil['tujuan'] );
	sama( true, str_contains( $hasil['teks'], '5 unit' ), $hasil['teks'] );

	$hasil = kirim_form( 'pikat_simpan_jenis', isian_barang( array( 'nama' => 'Switch', 'jumlah_unit' => 0, 'nomor' => '' ) ) );
	sama( 'success', $hasil['jenis'], $hasil['teks'] );
	sama( array( 2, 5 ), array( jumlah_baris( 'jenis' ), jumlah_baris( 'unit' ) ), 'jumlah 0 hanya menyimpan jenisnya' );
} );

tes( 'Tambah barang yang gagal tidak menyisakan jenis, unit, atau foto', function () {
	unit_baru( 'RTR-03' );
	$awal = array( jumlah_baris( 'jenis' ), jumlah_baris( 'unit' ), jumlah_baris( 'log' ) );
	$salah = array(
		'RTR-03'         => array(),
		'wajib diisi'    => array( 'nomor' => '' ),
		'diakhiri angka' => array( 'nomor' => 'RTR' ),
		'tempat asal'    => array( 'tempat_asal_id' => 999 ),
		'Jumlah unit'    => array( 'jumlah_unit' => 51 ),
	);
	foreach ( $salah as $pesan => $ganti ) {
		$hasil = kirim_form( 'pikat_simpan_jenis', isian_barang( $ganti ) );
		sama( array( 'error', true ), array( $hasil['jenis'], str_contains( $hasil['teks'], $pesan ) ), $pesan . ' -> ' . $hasil['teks'] );
		sama( $awal, array( jumlah_baris( 'jenis' ), jumlah_baris( 'unit' ), jumlah_baris( 'log' ) ), $pesan );
		sama( $ganti['nomor'] ?? 'RTR-01', $hasil['isian']['nomor'], 'isian kembali' );
	}
	dengan_media( function () {
		global $wpdb;
		ditolak( fn() => Jenis\simpan( 0, isian_jenis( array( 'nama' => 'Baru' ) ) + array( 'unit' => array( 'nomor' => 'RTR-03', 'tempat_asal_id' => 1, 'jumlah' => 1 ) ), gambar_tes( 'imagepng' ) ), 'RTR-03' );
		sama( '0', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $wpdb->posts ) ), 'fotonya ikut dibuang' );
	} );
} );

tes( 'Mengubah jenis tidak pernah menambah unit', function () {
	$unit  = unit_baru();
	$jenis = (int) Unit\ambil( $unit )->jenis_id;
	$hasil = kirim_form( 'pikat_simpan_jenis', isian_barang( array( 'id' => $jenis ) ) );
	sama( 'success', $hasil['jenis'], $hasil['teks'] );
	sama( 1, jumlah_baris( 'unit' ) );
} );

tes( 'Form Tambah barang punya kamera dan galeri, dan menunjuk ke Tempat kalau belum ada', function () {
	$html = buka_situs( array( 'bagian' => 'barang', 'tampil' => 'tambah-jenis' ) );
	sama( true, str_contains( $html, 'bagian=tempat' ), 'langkah berikutnya' );
	sama( false, str_contains( $html, 'name="nomor"' ) );
	Tempat\simpan( 0, 'Jurusan' );
	$cari = dokumen( buka_situs( array( 'bagian' => 'barang', 'tampil' => 'tambah-jenis' ) ) );
	sama( 'environment', $cari->query( '//input[@name="foto_kamera"]' )[0]->getAttribute( 'capture' ) );
	sama( false, $cari->query( '//input[@name="foto"]' )[0]->hasAttribute( 'capture' ) );
	sama( 1, $cari->query( '//input[@name="nomor"]' )->length );
} );

tes( 'Foto dari kamera dan galeri sama-sama terbaca, tapi tidak dua sekaligus', function () {
	$satu = array( 'name' => 'a.jpg', 'type' => 'image/jpeg', 'tmp_name' => '', 'error' => UPLOAD_ERR_INI_SIZE, 'size' => 0 );
	$tak  = array( 'name' => '', 'type' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0 );
	try {
		$_FILES = array( 'foto_kamera' => $tak, 'foto' => $tak );
		sama( null, Admin\kiriman_foto_jenis() );
		foreach ( array( 'foto_kamera', 'foto' ) as $dari ) {
			$_FILES = array( $dari => $satu ) + array( 'foto_kamera' => $tak, 'foto' => $tak );
			ditolak( fn() => Admin\kiriman_foto_jenis(), 'terlalu besar' );
		}
		$_FILES = array( 'foto_kamera' => $satu, 'foto' => $satu );
		ditolak( fn() => Admin\kiriman_foto_jenis(), 'salah satu' );
	} finally {
		$_FILES = array();
	}
} );

tes( 'Setiap daftar kosong memberi satu langkah berikutnya', function () {
	foreach ( array( 'meja' => 'tampil=serahkan', 'barang' => 'tampil=tambah-jenis', 'peminjam' => 'tampil=tambah' ) as $bagian => $tujuan ) {
		$cari = dokumen( buka_situs( array( 'bagian' => $bagian ) ) );
		$isi  = $cari->query( '//*[contains(@class,"pikat-kosong")]//a' );
		sama( array( 1, true ), array( $isi->length, str_contains( (string) $isi[0]?->getAttribute( 'href' ), $tujuan ) ), $bagian );
	}
	sama( 1, dokumen( buka_situs( array( 'bagian' => 'tempat' ) ) )->query( '//input[@name="nama"]' )->length );
	sama( 1, dokumen( buka_situs( array( 'bagian' => 'peminjam', 'cari' => 'entah' ) ) )->query( '//*[contains(@class,"pikat-kosong")]//a' )->length );
} );

tes( 'Gaya dan templat tidak memuat apa pun dari situs luar', function () {
	$folder = dirname( PIKAT_FILE );
	$gaya   = file_get_contents( $folder . '/assets/gaya.css' );
	sama( 0, preg_match( '/https?:|\/\/[a-z]|@import|gradient|animation/i', $gaya ) );
	preg_match_all( '/url\(["\']?([^"\')]+)/', $gaya, $berkas );
	sama( true, count( $berkas[1] ) > 0 );
	foreach ( $berkas[1] as $satu ) {
		sama( true, is_file( $folder . '/assets/' . $satu ), $satu );
	}
	sama( true, is_file( $folder . '/assets/font/OFL.txt' ), 'lisensi huruf' );
	preg_match_all( '/\.(-?[a-zA-Z_][\w-]*)/', preg_replace( '/url\([^)]*\)|\/\*.*?\*\//s', '', $gaya ), $kelas );
	sama( array(), array_values( array_filter( array_unique( $kelas[1] ), static fn( $k ) => ! str_starts_with( $k, 'pikat-' ) ) ), 'kelas tanpa awalan' );
} );
