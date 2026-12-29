<?php
/**
 * Paket C: memutuskan pengajuan, menyiapkan unit, lalu serah terima beberapa unit. Datanya karangan.
 */

namespace Pikat\Tes;

use Pikat\Admin;
use Pikat\Database;
use Pikat\Gagal;
use Pikat\Jenis;
use Pikat\Peminjam;
use Pikat\Penerimaan;
use Pikat\Pengajuan;
use Pikat\Pinjaman;
use Pikat\Status;
use Pikat\TindakLanjut;
use Pikat\Unit;

defined( 'ABSPATH' ) || exit;

/** @return int[] ID unit satu jenis, menurut nomornya. */
function unit_jenis( int $jenis ): array {
	return array_map( 'intval', array_column( Unit\milik_jenis( $jenis ), 'id' ) );
}

/** Menyetujui semua atau sebagian unit yang diajukan. Mengembalikan ID pinjamannya. */
function setujui( int $pengajuan, array $unit, string $tenggat = '' ): array {
	Pengajuan\setujui( $pengajuan, $unit, '' === $tenggat ? jam_form( '+2 days' ) : $tenggat );
	return array_map( 'intval', array_column( Pengajuan\pinjaman( $pengajuan ), 'id' ) );
}

/** Satu unit yang sudah disiapkan. @return array{int, int, int} ID pengajuan, pinjaman, dan unit. */
function satu_disiapkan( int $orang = 0, array $jenis = array() ): array {
	$jenis_id  = jenis_diajukan( 'Router', 2, $jenis );
	$unit      = unit_jenis( $jenis_id )[0];
	$pengajuan = ajukan( $orang ? $orang : peminjam_baru( array( 'nama' => 'Contoh Andi' ) ), array( $jenis_id => 1 ) );
	return array( $pengajuan, setujui( $pengajuan, array( $unit ) )[0], $unit );
}

/** Semua kelengkapan unitnya dibawa. */
function dibawa_semua( int $pinjaman ): array {
	return array_map( 'intval', array_column( Unit\kelengkapan( (int) Pinjaman\ambil( $pinjaman )->unit_id ), 'jumlah', 'id' ) );
}

function boleh_kosong( string $kolom ): string {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', Database\tabel( 'pinjaman' ), $kolom ) )->Null;
}

const BAKU = array( 'kelengkapan' => array( array( 'nama' => 'Adaptor', 'jumlah' => 1 ), array( 'nama' => 'Kabel LAN', 'jumlah' => 2 ) ) );

tes( 'Disiapkan diperiksa tepat sebelum Dipinjam, dan status yang tidak dikenal tidak pernah Tersedia', function () {
	$unit = (object) array(
		'diarsipkan_pada'    => null,
		'status_pinjaman'    => 'disiapkan',
		// Sudah lewat, tapi yang belum diambil tidak bisa terlambat.
		'tenggat'            => '2027-01-01 00:00:00',
		'kondisi'            => 'baik',
		'tempat_asal_id'     => '1',
		'tempat_sekarang_id' => '1',
		'nomor'              => 'RTR-01',
	);
	sama( 'disiapkan', Status\hitung( $unit, '2027-01-05 08:00:00' ) );
	sama( 'Disiapkan', Status\nama( 'disiapkan' ) );
	ditolak( fn() => Pinjaman\pastikan_tersedia( $unit ), 'sudah disiapkan' );
	foreach ( array( 'entah', '', 'DIPINJAM' ) as $aneh ) {
		$unit->status_pinjaman = $aneh;
		sama( 'tidak_dikenal', Status\hitung( $unit ), $aneh );
		sama( 'tidak_dikenal', Status\hitung_pinjaman( (object) array( 'status' => $aneh, 'tenggat' => $unit->tenggat ) ), $aneh );
		ditolak( fn() => Pinjaman\pastikan_tersedia( $unit ), 'RTR-01' );
	}
	sama( true, '' !== Status\nama( 'tidak_dikenal' ) );
	$unit->status_pinjaman = null;
	sama( 'tersedia', Status\hitung( $unit ) );
} );

/** Meniru struktur versi 6. */
function struktur_lama(): void {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP COLUMN pengajuan_isi_id, DROP COLUMN disiapkan_pada, DROP COLUMN disiapkan_oleh, MODIFY diserahkan_pada datetime NOT NULL, MODIFY diserahkan_oleh bigint(20) unsigned NOT NULL', Database\tabel( 'pinjaman' ) ) );
}

tes( 'Pembaruan dari versi 6 membuat waktu penyerahan boleh kosong tanpa mengubah data', function () {
	pinjam( unit_baru() );
	$lama = isi_tabel( 'pinjaman' );
	struktur_lama();
	sama( array( 'NO', 'NO' ), array_map( __NAMESPACE__ . '\\boleh_kosong', array( 'diserahkan_pada', 'diserahkan_oleh' ) ) );
	sama( Database\VERSI, perbarui_dari( '6' ) );
	sama( array( 'YES', 'YES' ), array_map( __NAMESPACE__ . '\\boleh_kosong', array( 'diserahkan_pada', 'diserahkan_oleh' ) ) );
	foreach ( isi_tabel( 'pinjaman' ) as $ke => $baris ) {
		$dulu = (array) $lama[ $ke ];
		$kini = (array) $baris;
		ksort( $dulu );
		ksort( $kini );
		sama( $dulu, $kini );
	}
	sama( array(), Database\buat_tabel(), 'dijalankan lagi tidak mengubah apa pun' );
	sama( Database\VERSI, perbarui_dari( '6' ), 'aman diulang' );
} );

tes( 'Kalau ALTER TABLE tidak berhasil, versinya tidak dicatat walaupun semua kolomnya ada', function () {
	struktur_lama();
	foreach ( array( 'SELECT 1', 'ALTER TABLE tidak_ada MODIFY x int' ) as $ganti ) {
		$sadap = static fn( string $kueri ) => str_contains( $kueri, 'MODIFY' ) ? $ganti : $kueri;
		$semula = ini_set( 'error_log', '/dev/null' );
		add_filter( 'query', $sadap );
		try {
			sama( null, perbarui_dari( '6' ), $ganti );
		} finally {
			remove_filter( 'query', $sadap );
			ini_set( 'error_log', (string) $semula );
		}
		sama( true, Database\struktur_lengkap(), 'nama kolomnya memang sudah lengkap' );
	}
	sama( Database\VERSI, perbarui_dari( '6' ) );
} );

tes( 'Memasang role tidak menerjemahkan apa pun, karena berjalan sebelum bahasa dimuat', function () {
	$dipakai = 0;
	$sadap   = static function ( $teks ) use ( &$dipakai ) {
		++$dipakai;
		return $teks;
	};
	add_filter( 'gettext_pikat-pinjam-alat', $sadap );
	dengan_role_lama( static fn() => \Pikat\Pemasangan\pasang_role() );
	remove_filter( 'gettext_pikat-pinjam-alat', $sadap );
	sama( 0, $dipakai );
} );

tes( 'J-7 menyetujui 2 dari 3 tercatat benar di sisi petugas dan peminjam', function () {
	$jenis = jenis_diajukan( 'Router', 3, BAKU );
	$unit  = unit_jenis( $jenis );
	$orang = peminjam_baru( array( 'nama' => 'Contoh Andi', 'identitas' => 'NIM-A' ) );
	$id    = ajukan( $orang, array( $jenis => 3 ), array( 'keperluan' => 'Praktikum jaringan' ) );
	$batas = jam_form( '+2 days' );
	$hasil = kirim_form( 'pikat_setujui', array( 'id' => $id, 'unit' => array( $unit[0], $unit[2] ), 'tenggat' => $batas ) );
	sama( 'success', $hasil['jenis'], $hasil['teks'] );
	$satu = Pengajuan\ambil( $id );
	sama( array( 'disetujui', (string) get_current_user_id() ), array( $satu->status, $satu->diputus_oleh ) );
	sama( array( '3', '2', '0' ), array( $satu->isi[0]->jumlah_diminta, $satu->isi[0]->jumlah_disetujui, $satu->isi[0]->jumlah_diserahkan ) );
	$pinjaman = Pengajuan\pinjaman( $id );
	sama( array( $unit[0], $unit[2] ), array_map( 'intval', array_column( $pinjaman, 'unit_id' ) ) );
	foreach ( $pinjaman as $baris ) {
		sama(
			array( 'disiapkan', $baris->unit_id, (string) $orang, 'Contoh Andi', 'NIM-A', 'Praktikum jaringan', $satu->isi[0]->id, (string) get_current_user_id(), null, null ),
			array( $baris->status, $baris->kunci_unit_id, $baris->peminjam_id, $baris->peminjam_nama, $baris->peminjam_identitas, $baris->keperluan, $baris->pengajuan_isi_id, $baris->disiapkan_oleh, $baris->diserahkan_pada, $baris->diserahkan_oleh )
		);
		sama( \Pikat\Waktu\dari_form( $batas, 'Tenggat' ), $baris->tenggat );
	}
	sama( 0, jumlah_baris( 'kelengkapan_pinjaman' ), 'kelengkapan baru disalin saat diserahkan (A-8)' );
	sama( array( 'disiapkan', 'tersedia', 'disiapkan' ), array_map( __NAMESPACE__ . '\\status', $unit ) );
	sama( 1, jumlah_log( 'setujui' ) );
	$petugas = buka_situs( array( 'bagian' => 'meja', 'tampil' => 'pengajuan', 'id' => $id ) );
	sama( true, str_contains( $petugas, 'diminta 3, disetujui 2' ), 'petugas' );
	$peminjam = sebagai_peminjam( $orang, fn() => buka_situs( array( 'bagian' => 'pinjaman-saya' ) ) );
	sama( true, str_contains( $peminjam, 'Disetujui 2 dari 3 Router.' ), 'peminjam' );
	sama( 2, substr_count( $peminjam, 'Sudah disetujui. Ambil di Jurusan.' ) );
} );

tes( 'J-7 tidak ada yang diberikan harus ditolak dengan alasan', function () {
	$jenis = jenis_diajukan();
	$orang = peminjam_baru();
	$id    = ajukan( $orang, array( $jenis => 1 ) );
	ditolak( fn() => setujui( $id, array() ), 'Tolak' );
	ditolak( fn() => Pengajuan\tolak( $id, ' ' ), 'Alasan' );
	sama( 'success', kirim_form( 'pikat_tolak', array( 'id' => $id, 'alasan' => 'unitnya dipakai praktikum.' ) )['jenis'] );
	sama( array( 'ditolak', 'unitnya dipakai praktikum.' ), array( Pengajuan\ambil( $id )->status, Pengajuan\ambil( $id )->alasan ) );
	sama( true, str_contains( sebagai_peminjam( $orang, fn() => buka_situs( array( 'bagian' => 'pinjaman-saya' ) ) ), 'Ditolak: unitnya dipakai praktikum.' ) );
	ditolak( fn() => setujui( $id, unit_jenis( $jenis ) ), 'sudah diputuskan' );
	ditolak( fn() => Pengajuan\tolak( $id, 'lagi' ), 'sudah diputuskan' );
	sama( array( 0, 1 ), array( jumlah_baris( 'pinjaman' ), jumlah_log( 'tolak' ) ) );
	sama( array(), data_log( 'tolak' ), 'alasannya tidak masuk log' );
	ditolak( fn() => Pengajuan\tolak( 999, 'x' ), 'tidak ditemukan' );
	ditolak( fn() => setujui( 999, array( 1 ) ), 'tidak ditemukan' );
} );

tes( 'J-8 semuanya dicek ulang saat disetujui, dan satu yang gagal membatalkan semuanya', function () {
	$router = jenis_diajukan( 'Router', 3 );
	$laptop = jenis_diajukan( 'Laptop', 1 );
	$lain   = jenis_diajukan( 'Obeng', 1 );
	$unit   = unit_jenis( $router );
	$orang  = peminjam_baru();
	$id     = ajukan( $orang, array( $router => 2, $laptop => 1 ) );
	pinjam( $unit[1] );
	ditolak( fn() => setujui( $id, array( $unit[0], $unit[1] ) ), 'baru saja dipinjam' );
	sama( array( 'menunggu', 'tersedia', 1 ), array( Pengajuan\ambil( $id )->status, status( $unit[0] ), jumlah_baris( 'pinjaman' ) ) );
	ditolak( fn() => setujui( $id, unit_jenis( $lain ) ), 'tidak termasuk' );
	ditolak( fn() => setujui( $id, array( 999 ) ), 'tidak ditemukan' );
	ditolak( fn() => setujui( $id, array( $unit[0] ), jam_form( '-1 hour' ) ), 'setelah waktu sekarang' );
	Database\perbarui( 'jenis', array( 'izin' => 'tidak' ), array( 'id' => $router ) );
	ditolak( fn() => setujui( $id, array( $unit[0] ) ), 'tidak lagi boleh' );
	// Jenis lain di pengajuan yang sama tetap bisa diberikan.
	setujui( $id, unit_jenis( $laptop ) );
	sama( array( 'Router' => '0', 'Laptop' => '1' ), array_column( Pengajuan\ambil( $id )->isi, 'jumlah_disetujui', 'nama_jenis' ) );
} );

tes( 'J-8 yang diberikan tidak bisa melebihi yang diminta, dan ID ganda dihitung sekali', function () {
	$jenis = jenis_diajukan( 'Router', 3 );
	$unit  = unit_jenis( $jenis );
	$id    = ajukan( peminjam_baru(), array( $jenis => 2 ) );
	ditolak( fn() => setujui( $id, $unit ), 'diminta 2' );
	sama( 2, count( setujui( $id, array( $unit[0], $unit[0], $unit[1] ) ) ) );
} );

tes( 'J-9 unit yang disiapkan untuk Andi tidak bisa keluar ke Budi, termasuk langsung ke tabel', function () {
	list( $andi, $pinjaman, $unit ) = satu_disiapkan();
	$budi  = peminjam_baru( array( 'nama' => 'Contoh Budi' ) );
	ditolak( fn() => pinjam( $unit, array( 'peminjam_id' => $budi ) ), 'sudah disiapkan' );
	$milik = ajukan( $budi, array( (int) Unit\ambil( $unit )->jenis_id => 1 ) );
	ditolak( fn() => setujui( $milik, array( $unit ) ), 'sudah disiapkan' );
	// Lewat pengajuan Budi pun pinjaman Andi tidak bisa diserahkan.
	ditolak( fn() => Pengajuan\serahkan( $milik, array( $pinjaman => array() ), jam_form( '+1 day' ) ), 'tidak termasuk' );
	$baris = array( 'unit_id' => $unit, 'kunci_unit_id' => $unit, 'peminjam_id' => $budi, 'peminjam_nama' => 'Contoh Budi', 'status' => 'dipinjam', 'tenggat' => jam_utc( '+1 day' ) );
	ditolak( fn() => Database\sisip( 'pinjaman', $baris, 'ditolak database' ), 'ditolak database' );
	sama( array( 'disiapkan', 1 ), array( status( $unit ), jumlah_baris( 'pinjaman' ) ) );
	$html = buka_situs( array( 'bagian' => 'meja', 'tampil' => 'serahkan' ) );
	sama( array( false, true ), array( str_contains( $html, 'ROU-01' ), str_contains( $html, 'ROU-02' ) ), 'tidak ditawarkan di form Serahkan' );
} );

tes( 'Pinjaman yang disiapkan tidak bisa terlambat, diterima, hilang, atau ditindaklanjuti', function () {
	list( , $id, $unit ) = satu_disiapkan();
	atur_pinjaman( $id, array( 'tenggat' => jam_utc( '-2 days' ) ) );
	sama( array( 'disiapkan', 'disiapkan' ), array( status( $unit ), Status\hitung_pinjaman( Pinjaman\ambil( $id ) ) ) );
	ditolak( fn() => Penerimaan\terima( $id, 1, array(), '' ), 'sudah diproses' );
	ditolak( fn() => Pinjaman\nyatakan_hilang( $id, 'x' ), 'sudah diproses' );
	ditolak( fn() => Pinjaman\ubah_tenggat( $id, jam_form( '+1 day' ) ), 'sudah diproses' );
	ditolak( fn() => Penerimaan\periksa( $id, 'layak' ), 'sudah diproses' );
	ditolak( fn() => TindakLanjut\tambah( $id, 'telepon', 'x', '' ), 'sudah diproses' );
	ditolak( fn() => Unit\arsipkan( $unit ), 'pinjaman berjalan' );
	$orang = (int) Pinjaman\ambil( $id )->peminjam_id;
	ditolak( fn() => Peminjam\arsipkan( $orang ), 'ROU-01' );
	sama( '1 unit disiapkan untuknya', Peminjam\ringkas_tanggungan( Peminjam\tanggungan( $orang ) ) );
	// Semua halaman yang menampilkannya harus tahan terhadap waktu penyerahan yang kosong.
	foreach ( array( array( 'bagian' => 'meja' ), array( 'bagian' => 'meja', 'tampil' => 'detail', 'id' => $id ), array( 'bagian' => 'barang', 'tampil' => 'lihat', 'id' => $unit ), array( 'bagian' => 'peminjam', 'tampil' => 'lihat', 'id' => $orang ), array( 'bagian' => 'peminjam' ), array( 'bagian' => 'pantau' ), array( 'bagian' => 'pantau-barang', 'id' => Unit\ambil( $unit )->jenis_id ) ) as $alamat ) {
		$html = buka_situs( $alamat );
		sama( array( true, false ), array( (bool) preg_match( '/disiapkan|Siap diambil/i', $html ), (bool) preg_match( '/Terlambat|1970|name="action" value="pikat_(terima|nyatakan_hilang|ubah_tenggat)"/', $html ) ), wp_json_encode( $alamat ) );
	}
	foreach ( array( 'terima', 'hilang', 'periksa', 'tindak-lanjut' ) as $tampil ) {
		sama( false, str_contains( buka_situs( array( 'bagian' => 'meja', 'tampil' => $tampil, 'id' => $id ) ), 'value="pikat_' . strtr( $tampil, array( 'hilang' => 'nyatakan_hilang', '-' => '_' ) ) . '"' ), $tampil );
	}
} );

tes( 'J-10 unit yang tidak diambil dilepas dengan alasan, lalu langsung tersedia', function () {
	list( $pengajuan, $id, $unit ) = satu_disiapkan();
	ditolak( fn() => Pinjaman\batalkan( $id, ' ' ), 'Alasan' );
	Pinjaman\batalkan( $id, 'tidak datang' );
	$satu = Pinjaman\ambil( $id );
	sama( array( 'dibatalkan', null, 'tidak datang', null ), array( $satu->status, $satu->kunci_unit_id, $satu->catatan, $satu->diserahkan_pada ) );
	sama( 'tersedia', status( $unit ) );
	sama( array( 1, 0 ), array( jumlah_log( 'lepas' ), jumlah_log( 'batalkan' ) ) );
	ditolak( fn() => Pinjaman\batalkan( $id, 'lagi' ), 'sudah diproses' );
	sama( 'tidak_diambil', Pengajuan\hitung_status( Pengajuan\ambil( $pengajuan ) ) );
	sama( false, str_contains( buka_situs( array( 'bagian' => 'peminjam', 'tampil' => 'lihat', 'id' => $satu->peminjam_id ) ), '1970' ), 'riwayat tanpa waktu penyerahan' );
} );

tes( 'J-10 semua unit satu pengajuan bisa dilepas sekaligus, yang sudah diserahkan tidak ikut', function () {
	$jenis = jenis_diajukan( 'Router', 3 );
	$unit  = unit_jenis( $jenis );
	$id    = ajukan( peminjam_baru(), array( $jenis => 3 ) );
	$semua = setujui( $id, $unit );
	Pengajuan\serahkan( $id, array( $semua[0] => array() ), jam_form( '+1 day' ) );
	sama( 'success', kirim_form( 'pikat_lepas', array( 'id' => $id, 'alasan' => 'tidak datang' ) )['jenis'] );
	sama( array( 'dipinjam', 'tersedia', 'tersedia' ), array_map( __NAMESPACE__ . '\\status', $unit ) );
	ditolak( fn() => Pengajuan\lepas( $id, 'lagi' ), 'Tidak ada unit' );
} );

tes( 'J-10 tenggat yang sudah lewat wajib diganti sebelum diserahkan', function () {
	list( $pengajuan, $id, $unit ) = satu_disiapkan();
	atur_pinjaman( $id, array( 'tenggat' => jam_utc( '-1 hour' ) ) );
	$html = buka_situs( array( 'bagian' => 'meja', 'tampil' => 'pengajuan', 'id' => $pengajuan ) );
	sama( '', dokumen( $html )->query( '//input[@name="tenggat"]' )[0]?->getAttribute( 'value' ) );
	sama( true, str_contains( $html, 'sudah lewat' ) );
	foreach ( array( '', jam_form( '-1 hour' ) ) as $salah ) {
		ditolak( fn() => Pengajuan\serahkan( $pengajuan, array( $id => dibawa_semua( $id ) ), $salah ), 'Tenggat' );
	}
	sama( 'disiapkan', status( $unit ) );
	Pengajuan\serahkan( $pengajuan, array( $id => dibawa_semua( $id ) ), jam_form( '+1 day' ) );
	sama( array( 'dipinjam', true ), array( status( $unit ), Pinjaman\ambil( $id )->tenggat > jam_utc( '+23 hours' ) ) );
} );

tes( 'J-11 beberapa unit diserahkan dari satu halaman, tiap unit tetap satu pinjaman', function () {
	$jenis = jenis_diajukan( 'Router', 3, BAKU );
	$unit  = unit_jenis( $jenis );
	$orang = peminjam_baru();
	$id    = ajukan( $orang, array( $jenis => 3 ) );
	$semua = setujui( $id, $unit );
	$html  = buka_situs( array( 'bagian' => 'meja', 'tampil' => 'pengajuan', 'id' => $id ) );
	sama( 3, dokumen( $html )->query( '//input[@name="pinjaman[]"]' )->length );
	$isian = array();
	foreach ( $semua as $satu ) {
		$isian[ $satu ] = dibawa_semua( $satu );
	}
	// Satu yang salah membatalkan semuanya, dan pesannya menyebut unitnya.
	$salah = $isian;
	$salah[ $semua[1] ][ array_key_last( $salah[ $semua[1] ] ) ] = 9;
	ditolak( fn() => Pengajuan\serahkan( $id, $salah, jam_form( '+1 day' ) ), 'ROU-02' );
	sama( array( 0, 'disiapkan' ), array( jumlah_baris( 'kelengkapan_pinjaman' ), status( $unit[0] ) ) );
	// Kabel LAN unit kedua tidak ikut dibawa.
	$isian[ $semua[1] ][ array_key_last( $isian[ $semua[1] ] ) ] = 0;
	unset( $isian[ $semua[2] ] );
	$kiriman = array();
	foreach ( $semua as $satu ) {
		$kiriman[ (int) Pinjaman\ambil( $satu )->unit_id ] = $isian[ $satu ] ?? dibawa_semua( $satu );
	}
	$hasil = kirim_form( 'pikat_serahkan_siap', array( 'id' => $id, 'pinjaman' => array( $semua[0], $semua[1] ), 'kelengkapan' => $kiriman, 'tenggat' => jam_form( '+1 day' ) ) );
	sama( 'success', $hasil['jenis'], $hasil['teks'] );
	sama( array( 'dipinjam', 'dipinjam', 'disiapkan' ), array_map( __NAMESPACE__ . '\\status', $unit ) );
	sama( array( 2, 1, 0 ), array_map( fn( $p ) => count( Pinjaman\kelengkapan( $p ) ), $semua ) );
	$satu = Pinjaman\ambil( $semua[0] );
	sama( array( (string) get_current_user_id(), true ), array( $satu->diserahkan_oleh, abs( strtotime( $satu->diserahkan_pada . ' UTC' ) - time() ) < 5 ) );
	sama( array( '3', '2' ), array( Pengajuan\ambil( $id )->isi[0]->jumlah_disetujui, Pengajuan\ambil( $id )->isi[0]->jumlah_diserahkan ) );
	sama( 2, jumlah_log( 'serahkan' ) );
	ditolak( fn() => Pengajuan\serahkan( $id, array( $semua[0] => dibawa_semua( $semua[0] ) ), jam_form( '+1 day' ) ), 'sudah diproses' );
	ditolak( fn() => Pengajuan\serahkan( $id, array(), jam_form( '+1 day' ) ), 'Pilih unit' );
	// Salah catat: yang dibatalkan tidak lagi dihitung diserahkan.
	Pinjaman\batalkan( $semua[1], 'salah unit' );
	sama( '1', Pengajuan\ambil( $id )->isi[0]->jumlah_diserahkan );
} );

tes( 'J-11 beberapa unit diterima dari satu halaman, semuanya atau tidak sama sekali', function () {
	$jenis = jenis_diajukan( 'Router', 3, BAKU );
	$unit  = unit_jenis( $jenis );
	$orang = peminjam_baru( array( 'nama' => 'Contoh Andi' ) );
	$semua = array_map( fn( $u ) => pinjam( $u, array( 'peminjam_id' => $orang ) ), $unit );
	$lain  = pinjam( unit_baru( 'LAIN-01' ), array( 'peminjam_nama' => 'Contoh Rahasia' ) );
	$html  = buka_situs( array( 'bagian' => 'meja', 'tampil' => 'terima', 'id' => $semua[0] ) );
	sama( array( true, false ), array( str_contains( $html, 'ROU-02' ), str_contains( $html, 'LAIN-01' ) ), 'yang ditawarkan hanya milik orang yang sama' );
	$bersama = array( 'bagian' => 'meja', 'tampil' => 'terima', 'id' => $semua[0], 'dengan' => array( (string) $semua[1], (string) $lain, 'x', array( 'y' ) ) );
	$html    = buka_situs( $bersama );
	periksa_markup( 'terima bersama', $html );
	$cari = dokumen( $html );
	sama( array( (string) $semua[0], (string) $semua[1] ), array_map( fn( $e ) => $e->getAttribute( 'value' ), iterator_to_array( $cari->query( '//form[@method="post"]//input[@name="pinjaman[]"]' ) ) ) );
	sama( 0, $cari->query( '//form[@method="post"]//input[@type="radio" and @checked]' )->length, 'tidak ada hasil yang terpilih duluan (A-14)' );
	sama( 12, $cari->query( '//form[@method="post"]//input[@type="radio" and @required]' )->length );
	$hasil = array();
	foreach ( array( $semua[0], $semua[1] ) as $satu ) {
		foreach ( Pinjaman\kelengkapan( $satu ) as $barang ) {
			$hasil[ (int) $barang->id ] = array( 'hasil' => 'lengkap' );
		}
	}
	$kurang = $hasil;
	unset( $kurang[ array_key_last( $kurang ) ] );
	$kirim = fn( array $h, array $ganti = array() ) => kirim_form( 'pikat_terima', array_merge( array( 'pinjaman' => array( $semua[0], $semua[1] ), 'tempat_id' => 1, 'hasil' => $h, 'catatan' => array( $semua[1] => 'Penyok' ) ), $ganti ) );
	$gagal = $kirim( $kurang );
	sama( array( 'error', true, true ), array( $gagal['jenis'], str_contains( $gagal['teks'], 'ROU-02' ), str_contains( urldecode( $gagal['tujuan'] ), 'dengan' ) ), $gagal['teks'] );
	sama( array( 'dipinjam', 'dipinjam' ), array( status( $unit[0] ), status( $unit[1] ) ) );
	$jadi = $kirim( $hasil );
	sama( 'success', $jadi['jenis'], $jadi['teks'] );
	sama( array( 'perlu_dicek', 'perlu_dicek', 'dipinjam' ), array_map( __NAMESPACE__ . '\\status', $unit ) );
	sama( array( null, 'Penyok' ), array( Pinjaman\ambil( $semua[0] )->catatan, Pinjaman\ambil( $semua[1] )->catatan ) );
	sama( 'error', $kirim( $hasil )['jenis'] );
	sama( 2, jumlah_log( 'terima' ) );
	sama( 'error', $kirim( $hasil, array( 'pinjaman' => array() ) )['jenis'] );
} );

tes( 'Alur penuh: ajukan, setujui, serahkan, terima, periksa, lalu unitnya tersedia lagi', function () {
	$jenis = jenis_diajukan( 'Router', 1, BAKU );
	$unit  = unit_jenis( $jenis )[0];
	$orang = peminjam_baru();
	$tahap = array();
	$catat = function ( int $id ) use ( &$tahap, $unit ) {
		$tahap[] = array( status( $unit ), Pengajuan\hitung_status( Pengajuan\ambil( $id ) ) );
	};
	sebagai_peminjam( $orang, fn() => kirim_form( 'pikat_ajukan', isian_ajukan( array( $jenis => '1' ) ) ) );
	$id = (int) Pengajuan\milik( $orang )[0]->id;
	$catat( $id );
	kirim_form( 'pikat_setujui', array( 'id' => $id, 'unit' => array( $unit ), 'tenggat' => jam_form( '+1 day' ) ) );
	$pinjaman = (int) Pengajuan\pinjaman( $id )[0]->id;
	$catat( $id );
	kirim_form( 'pikat_serahkan_siap', array( 'id' => $id, 'pinjaman' => array( $pinjaman ), 'kelengkapan' => array( $unit => dibawa_semua( $pinjaman ) ), 'tenggat' => jam_form( '+1 day' ) ) );
	$catat( $id );
	terima( $pinjaman, array( 'Adaptor' => 'belum_kembali', 'Kabel LAN' => 'lengkap' ) );
	$catat( $id );
	// Pembeda utama PIKAT tetap berlaku untuk unit dari pengajuan.
	ditolak( fn() => Penerimaan\periksa( $pinjaman, 'layak' ), 'Adaptor belum kembali' );
	ditolak( fn() => setujui( ajukan( peminjam_baru( array( 'nama' => 'Contoh Lain' ) ), array( $jenis => 1 ) ), array( $unit ) ), 'belum selesai diperiksa' );
	Penerimaan\terima_susulan( barang( $pinjaman, 'Adaptor' ) );
	Penerimaan\periksa( $pinjaman, 'layak' );
	$catat( $id );
	sama( array( array( 'tersedia', 'menunggu' ), array( 'disiapkan', 'siap' ), array( 'dipinjam', 'berjalan' ), array( 'perlu_dicek', 'berjalan' ), array( 'tersedia', 'selesai' ) ), $tahap );
} );

tes( 'Meja: menunggu persetujuan paling atas dan terlama dulu, lalu siap diambil, lalu sedang dibawa', function () {
	$jenis = jenis_diajukan( 'Router', 5 );
	$unit  = unit_jenis( $jenis );
	$dua   = ajukan( peminjam_baru( array( 'nama' => 'Contoh Kedua', 'kelompok' => 'TI-1A' ) ), array( $jenis => 2 ) );
	$satu  = ajukan( peminjam_baru( array( 'nama' => 'Contoh Pertama' ) ), array( $jenis => 1 ), array( 'keperluan' => 'Praktikum jaringan' ) );
	Database\perbarui( 'pengajuan', array( 'dibuat_pada' => jam_utc( '-1 day' ) ), array( 'id' => $satu ) );
	$html = buka_situs();
	sama( 1, preg_match( '/Menunggu persetujuan \(2\)/', $html ) );
	sama( false, str_contains( $html, 'Siap diambil' ) || str_contains( $html, 'Sedang dibawa' ) || str_contains( $html, 'Tidak ada alat' ), 'bagian kosong tidak tampil' );
	sama( true, strpos( $html, 'Contoh Pertama' ) < strpos( $html, 'Contoh Kedua' ), 'terlama dulu' );
	sama( 1, preg_match( '/>Meja\s*<span class="pikat-angka">2</', $html ), 'angka di menu' );
	foreach ( array( '2 Router', 'Untuk Praktikum jaringan', 'Tinjau', 'TI-1A' ) as $teks ) {
		sama( true, str_contains( $html, $teks ), $teks );
	}
	setujui( $dua, array( $unit[0], $unit[1] ) );
	pinjam( $unit[2], array( 'peminjam_nama' => 'Contoh Bawa' ) );
	$html  = buka_situs();
	$judul = array_map( fn( $e ) => $e->textContent, iterator_to_array( dokumen( $html )->query( '//section/h2' ) ) );
	sama( array( 'Menunggu persetujuan (1)', 'Siap diambil (1)', 'Sedang dibawa (1)' ), $judul );
	sama( 1, preg_match( '/>Meja\s*<span class="pikat-angka">1</', $html ) );
	sama( true, str_contains( $html, 'ROU-01, ROU-02' ), 'satu baris untuk satu pengajuan' );
	$html = buka_situs( array( 'cari' => 'pertama' ) );
	sama( array( true, false ), array( str_contains( $html, 'Contoh Pertama' ), str_contains( $html, 'Contoh Bawa' ) ) );
	$html = buka_situs( array( 'saring' => 'disiapkan' ) );
	sama( array( true, false, false ), array( str_contains( $html, 'Contoh Kedua' ), str_contains( $html, 'Contoh Pertama' ), str_contains( $html, 'Contoh Bawa' ) ) );
	$html = buka_situs( array( 'saring' => 'menunggu' ) );
	sama( array( false, true ), array( str_contains( $html, 'Contoh Kedua' ), str_contains( $html, 'Contoh Pertama' ) ) );
	sama( 0, preg_match( '/pikat-angka/', sebagai( 'pikat_penanggung_jawab', fn() => buka_situs( array( 'bagian' => 'pantau' ) ) ) ) );
} );

tes( 'Halaman memutuskan menyarankan unit yang tersedia, dan menyebut kalau kurang', function () {
	$jenis = jenis_diajukan( 'Router', 4 );
	$unit  = unit_jenis( $jenis );
	pinjam( $unit[0] );
	$orang  = peminjam_baru( array( 'nama' => 'Contoh Andi', 'kelompok' => 'TI-1A' ) );
	$id     = ajukan( $orang, array( $jenis => 2 ), array( 'keperluan' => 'praktikum jaringan' ) );
	$banyak = ajukan( peminjam_baru( array( 'nama' => 'Contoh Budi' ) ), array( $jenis => 5 ) );
	$buka   = fn( int $satu ) => buka_situs( array( 'bagian' => 'meja', 'tampil' => 'pengajuan', 'id' => $satu ) );
	$centang = function ( string $html ): array {
		$hasil = array();
		foreach ( dokumen( $html )->query( '//input[@name="unit[]"]' ) as $kotak ) {
			$hasil[ (int) $kotak->getAttribute( 'value' ) ] = $kotak->hasAttribute( 'checked' );
		}
		return $hasil;
	};
	$html = $buka( $id );
	periksa_markup( 'memutuskan', $html );
	sama( array( $unit[1] => true, $unit[2] => true, $unit[3] => false ), $centang( $html ) );
	foreach ( array( 'Contoh Andi (TI-1A)', 'praktikum jaringan', 'pikat_setujui', 'pikat_tolak' ) as $teks ) {
		sama( true, str_contains( $html, $teks ), $teks );
	}
	sama( true, str_contains( $buka( $banyak ), 'Diminta 5, tersedia 3.' ) );
	Database\perbarui( 'pengajuan', array( 'tenggat_diminta' => jam_utc( '-1 hour' ) ), array( 'id' => $id ) );
	$html = $buka( $id );
	sama( array( '', true ), array( dokumen( $html )->query( '//input[@name="tenggat"]' )[0]?->getAttribute( 'value' ), str_contains( $html, 'sudah lewat' ) ) );
	Jenis\simpan( $jenis, array( 'nama' => 'Router', 'kategori_id' => 0, 'merek' => '', 'spesifikasi' => '', 'izin' => 'khusus', 'maks_per_orang' => '', 'kelengkapan' => array() ) );
	sama( array(), $centang( $buka( $id ) ), 'yang izinnya sudah ditutup tidak ditawarkan' );
	Pengajuan\batalkan( $id, $orang );
	$html = $buka( $id );
	sama( array( true, false ), array( str_contains( $html, 'Dibatalkan peminjam' ), str_contains( $html, 'pikat_setujui' ) ) );
	sama( true, str_contains( $buka( 999 ), 'tidak ditemukan' ) );
	foreach ( array( 'pikat_peminjam', 'pikat_penanggung_jawab' ) as $role ) {
		sama( false, str_contains( sebagai( $role, fn() => $buka( $banyak ) ), 'Contoh Budi' ), $role );
	}
} );

tes( 'Halaman pengajuan yang siap diambil berlabel lengkap, dan isian yang gagal tidak hilang', function () {
	$jenis = jenis_diajukan( 'Router', 2, BAKU );
	$id    = ajukan( peminjam_baru(), array( $jenis => 2 ) );
	setujui( $id, unit_jenis( $jenis ) );
	periksa_markup( 'siap diambil', buka_situs( array( 'bagian' => 'meja', 'tampil' => 'pengajuan', 'id' => $id ) ) );
	$hasil = kirim_form( 'pikat_serahkan_siap', array( 'id' => $id, 'pinjaman' => array(), 'tenggat' => jam_form( '+1 day' ) ) );
	sama( array( 'error', true ), array( $hasil['jenis'], str_contains( $hasil['tujuan'], 'tampil=pengajuan' ) ) );
	$hasil = kirim_form( 'pikat_setujui', array( 'id' => $id, 'unit' => 'bukan daftar', 'tenggat' => 'x' ) );
	sama( array( 'error', 'x' ), array( $hasil['jenis'], $hasil['isian']['tenggat'] ) );
} );

tes( 'Peminjam tidak melihat catatan petugas atau unit orang lain dari pengajuan', function () {
	list( $id, $pinjaman ) = satu_disiapkan();
	$orang = (int) Pinjaman\ambil( $pinjaman )->peminjam_id;
	Pinjaman\batalkan( $pinjaman, 'Catatan rahasia petugas' );
	$html = sebagai_peminjam( $orang, fn() => buka_situs( array( 'bagian' => 'pinjaman-saya' ) ) );
	sama( array( false, true ), array( str_contains( $html, 'rahasia' ), str_contains( $html, 'Dibatalkan petugas.' ) ) );
} );
