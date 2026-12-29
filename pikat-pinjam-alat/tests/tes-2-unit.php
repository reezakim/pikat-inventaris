<?php
/**
 * Tahap 2: tempat, unit, dan kelengkapan.
 */

namespace Pikat\Tes;

use Pikat\Admin;
use Pikat\Database;
use Pikat\Jenis;
use Pikat\Tempat;
use Pikat\Unit;

defined( 'ABSPATH' ) || exit;

function isian_jenis( array $ganti = array() ): array {
	return array_merge(
		array(
			'nama'           => 'Router latihan',
			'kategori_id'    => 0,
			'merek'          => '',
			'spesifikasi'    => '',
			'izin'           => 'tidak',
			'maks_per_orang' => '',
			'kelengkapan'    => array(),
		),
		$ganti
	);
}

/** ID jenis dengan nama ini. Dibuatkan kalau belum ada. */
function jenis_bernama( string $nama ): int {
	foreach ( Jenis\daftar() as $jenis ) {
		if ( $nama === $jenis->nama ) {
			return (int) $jenis->id;
		}
	}
	return Jenis\simpan( 0, isian_jenis( array( 'nama' => $nama ) ) );
}

/** @param array $ganti Boleh memakai nama, yaitu nama jenisnya. */
function isian_unit( array $ganti = array() ): array {
	$jenis_id = $ganti['jenis_id'] ?? jenis_bernama( $ganti['nama'] ?? 'Router latihan' );
	unset( $ganti['nama'] );
	return array_merge(
		array(
			'nomor'          => 'Router 03',
			'jenis_id'       => $jenis_id,
			'tempat_asal_id' => 1,
			'catatan'        => '',
			'kelengkapan'    => array(
				array( 'nama' => 'Adaptor', 'jumlah' => 1 ),
				array( 'nama' => 'Kabel LAN', 'jumlah' => 3 ),
			),
		),
		$ganti
	);
}

/** Bentuk ringkas supaya gampang dibandingkan: nama => jumlah. */
function kelengkapan_unit( int $unit_id ): array {
	return array_map( 'intval', array_column( Unit\kelengkapan( $unit_id ), 'jumlah', 'nama' ) );
}

tes( 'Tabel bisa dibuat dua kali tanpa perubahan', function () {
	sama( array(), Database\buat_tabel() );
} );

tes( 'Nama tempat ganda ditolak', function () {
	Tempat\simpan( 0, 'Jurusan' );
	ditolak( fn() => Tempat\simpan( 0, 'jurusan' ), 'sudah ada' );
	sama( 1, jumlah_baris( 'tempat' ) );
} );

tes( 'Tempat bisa diubah nama dan dinonaktifkan', function () {
	$id = Tempat\simpan( 0, 'Jurusan' );
	Tempat\simpan( $id, 'Gedung A', false );
	sama( 'Gedung A', Tempat\ambil( $id )->nama );
	sama( array(), Tempat\daftar( true ) );
} );

tes( 'Nama tempat kosong ditolak', function () {
	ditolak( fn() => Tempat\simpan( 0, '  ' ), 'wajib diisi' );
} );

tes( 'A-1 unit baru berada di tempat asalnya', function () {
	$tempat = Tempat\simpan( 0, 'Jurusan' );
	$unit   = Unit\ambil( Unit\tambah( isian_unit( array( 'tempat_asal_id' => $tempat ) ) ) );
	sama( 'Router 03', $unit->nomor );
	sama( $tempat, (int) $unit->tempat_sekarang_id );
	sama( 'baik', $unit->kondisi );
} );

tes( 'A-1 nomor unit ganda ditolak dengan pesan jelas', function () {
	Tempat\simpan( 0, 'Jurusan' );
	Unit\tambah( isian_unit() );
	ditolak( fn() => Unit\tambah( isian_unit() ), 'Nomor "Router 03" sudah dipakai' );
	sama( 1, jumlah_baris( 'unit' ) );
	sama( 2, jumlah_baris( 'kelengkapan_unit' ) );
} );

tes( 'A-1 mengubah nomor ke nomor unit lain ditolak', function () {
	Tempat\simpan( 0, 'Jurusan' );
	Unit\tambah( isian_unit() );
	$dua = Unit\tambah( isian_unit( array( 'nomor' => 'Router 04' ) ) );
	ditolak( fn() => Unit\ubah( $dua, isian_unit() ), 'sudah dipakai' );
	sama( 'Router 04', Unit\ambil( $dua )->nomor );
} );

tes( 'A-1 nomor dan tempat asal wajib', function () {
	Tempat\simpan( 0, 'Jurusan' );
	ditolak( fn() => Unit\tambah( isian_unit( array( 'nomor' => ' ' ) ) ), 'Nomor unit wajib diisi' );
	ditolak( fn() => Unit\tambah( isian_unit( array( 'tempat_asal_id' => 99 ) ) ), 'tempat asal' );
} );

tes( 'Isian yang terlalu panjang ditolak, bukan dipotong', function () {
	Tempat\simpan( 0, 'Jurusan' );
	ditolak( fn() => Unit\tambah( isian_unit( array( 'nomor' => str_repeat( 'a', 101 ) ) ) ), 'paling panjang 100' );
} );

tes( 'A-2 unit boleh tanpa kelengkapan', function () {
	Tempat\simpan( 0, 'Jurusan' );
	sama( array(), kelengkapan_unit( Unit\tambah( isian_unit( array( 'kelengkapan' => array() ) ) ) ) );
} );

tes( 'A-2 kelengkapan bisa ditambah, diubah, dan dikurangi', function () {
	Tempat\simpan( 0, 'Jurusan' );
	$id = Unit\tambah( isian_unit() );
	Unit\ubah( $id, isian_unit( array( 'kelengkapan' => array(
		array( 'nama' => 'Kabel LAN', 'jumlah' => 2 ),
		array( 'nama' => 'Kabel power', 'jumlah' => 1 ),
	) ) ) );
	sama( array( 'Kabel LAN' => 2, 'Kabel power' => 1 ), kelengkapan_unit( $id ) );
} );

tes( 'A-2 kelengkapan ganda dan jumlah nol ditolak', function () {
	Tempat\simpan( 0, 'Jurusan' );
	ditolak( fn() => Unit\tambah( isian_unit( array( 'kelengkapan' => array(
		array( 'nama' => 'Adaptor', 'jumlah' => 1 ),
		array( 'nama' => 'adaptor', 'jumlah' => 1 ),
	) ) ) ), 'tertulis dua kali' );
	ditolak( fn() => Unit\tambah( isian_unit( array( 'kelengkapan' => array( array( 'nama' => 'Adaptor', 'jumlah' => 0 ) ) ) ) ), 'minimal 1' );
	sama( 0, jumlah_baris( 'unit' ), 'unit yang gagal tidak boleh tersimpan' );
} );

tes( 'Kelengkapan yang diubah orang lain tidak tertimpa', function () {
	Tempat\simpan( 0, 'Jurusan' );
	$id   = Unit\tambah( isian_unit() );
	$lama = Unit\sidik_kelengkapan( $id );
	Unit\ubah( $id, isian_unit( array( 'kelengkapan' => array( array( 'nama' => 'Adaptor', 'jumlah' => 1 ) ) ) ) );
	ditolak( fn() => Unit\ubah( $id, isian_unit(), $lama ), 'baru saja berubah' );
	sama( array( 'Adaptor' => 1 ), kelengkapan_unit( $id ) );
} );

tes( 'Form tanpa hak akses ditolak', function () {
	$semula = get_current_user_id();
	wp_set_current_user( 0 );
	try {
		foreach ( Admin\daftar_aksi() as $aksi => $penangan ) {
			// Nonce-nya benar, jadi yang menolak pasti pemeriksaan hak akses.
			$_REQUEST['_wpnonce'] = wp_create_nonce( $aksi );
			sama( 403, kode_penolakan( $penangan ), $aksi );
		}
	} finally {
		unset( $_REQUEST['_wpnonce'] );
		wp_set_current_user( $semula );
	}
} );

tes( 'Form tanpa nonce atau dengan nonce salah ditolak', function () {
	foreach ( Admin\daftar_aksi() as $aksi => $penangan ) {
		unset( $_REQUEST['_wpnonce'] );
		sama( 403, kode_penolakan( $penangan ), $aksi . ' tanpa nonce' );
		$_REQUEST['_wpnonce'] = 'salah';
		sama( 403, kode_penolakan( $penangan ), $aksi . ' nonce salah' );
	}
	unset( $_REQUEST['_wpnonce'] );
} );

tes( 'Nama unit berisi script tampil sebagai teks biasa', function () {
	Tempat\simpan( 0, '<script>alert(1)</script>' );
	// Teksnya memang dibiarkan utuh di database. Yang membuatnya aman adalah escape saat ditampilkan.
	$id = Unit\tambah( isian_unit( array(
		'nama'        => '<script>alert(1)</script>',
		'kelengkapan' => array( array( 'nama' => '"><script>alert(1)</script>', 'jumlah' => 1 ) ),
	) ) );
	foreach ( array( fn() => Admin\tampilkan_daftar_jenis(), fn() => Admin\tampilkan_form_unit( $id ), fn() => Admin\tampilkan_halaman_tempat() ) as $halaman ) {
		ob_start();
		$halaman();
		$html = ob_get_clean();
		sama( false, str_contains( $html, '<script>alert(1)' ), 'script mentah di HTML' );
		sama( true, str_contains( $html, '&lt;script&gt;alert(1)' ), 'teks script di HTML' );
	}
} );
