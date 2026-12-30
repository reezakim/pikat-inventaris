<?php
/**
 * Temuan audit Tahap 0 sampai 4. Setiap tes di sini pernah gagal.
 */

namespace Pikat\Tes;

use Pikat\Admin;
use Pikat\Penerimaan;
use Pikat\Pinjaman;
use Pikat\Unit;

defined( 'ABSPATH' ) || exit;

/** Unit yang nama adaptornya diganti selagi dipinjam, lalu adaptornya tidak kembali. */
function pinjaman_ganti_nama( int &$unit ): int {
	$unit = unit_baru();
	$id   = pinjam( $unit );
	Unit\ubah( $unit, isian_unit( array( 'kelengkapan' => array(
		array( 'nama' => 'Adaptor 12V', 'jumlah' => 1 ),
		array( 'nama' => 'Kabel LAN', 'jumlah' => 3 ),
	) ) ) );
	terima( $id, array( 'Adaptor' => 'belum_kembali' ) + LENGKAP );
	return $id;
}

tes( 'A-20 menutup barang yang namanya sudah diganti memberi peringatan jujur', function () {
	$unit  = 0;
	$id    = pinjaman_ganti_nama( $unit );
	$hasil = kirim_form( 'pikat_tutup', array(
		'id'          => barang( $id, 'Adaptor' ),
		'pinjaman_id' => $id,
		'alasan'      => 'Hilang di kelas',
		'ganti'       => 'belum',
	) );
	sama( 'ditutup', status_barang( $id )['Adaptor'], 'penutupan tetap tersimpan' );
	sama( array( 'Kabel LAN' => 3, 'Adaptor 12V' => 1 ), kelengkapan_unit( $unit ) );
	sama( 'warning', $hasil['jenis'] );
	foreach ( array( 'Adaptor', 'tidak berubah', 'Ubah unit', 'Layak' ) as $potongan ) {
		sama( true, str_contains( $hasil['teks'], $potongan ), 'pesan memuat ' . $potongan );
	}
	sama( 'perlu_dicek', status( $unit ), 'unit masih tertahan' );
} );

tes( 'A-20 log mencatat apakah daftar unit benar-benar dikurangi', function () {
	$unit = 0;
	$id   = pinjaman_ganti_nama( $unit );
	Penerimaan\tutup( barang( $id, 'Adaptor' ), 'Hilang', 'belum' );
	sama( false, data_log( 'tutup_kelengkapan' )['dikurangi'] ?? null );

	$id = pinjam( unit_baru( 'Router 04' ) );
	terima( $id, array( 'Adaptor' => 'belum_kembali' ) + LENGKAP );
	$hasil = kirim_form( 'pikat_tutup', array( 'id' => barang( $id, 'Adaptor' ), 'pinjaman_id' => $id, 'alasan' => 'Hilang', 'ganti' => 'belum' ) );
	sama( true, data_log( 'tutup_kelengkapan' )['dikurangi'] ?? null );
	sama( 'success', $hasil['jenis'] );
} );

tes( 'Koneksi database yang putus di tengah transaksi tidak menyimpan setengah', function () {
	global $wpdb;
	$semula = $wpdb->reconnect_retries;
	foreach ( array( 'INSERT INTO `' . $wpdb->prefix . 'pikat_kelengkapan_pinjaman`', 'COMMIT' ) as $ke => $saat ) {
		$unit = unit_baru( 'Unit ' . $ke );
		$kode = putus_sebelum( $saat, fn() => pinjam( $unit ) );
		sama( 0, jumlah_baris( 'pinjaman' ), 'pinjaman, putus sebelum ' . $saat );
		sama( 0, jumlah_baris( 'kelengkapan_pinjaman' ), 'kelengkapan yatim, putus sebelum ' . $saat );
		sama( 500, $kode, 'WordPress berhenti dengan halaman error' );
		sama( $semula, $wpdb->reconnect_retries, 'sambung ulang aktif lagi di luar transaksi' );
	}
	pinjam( $unit );
	sama( 'dipinjam', status( $unit ), 'sesudah tersambung lagi, unit bisa diserahkan' );
} );

tes( 'A-14 Lengkap dengan jumlah yang tidak sama ditolak', function () {
	$id = pinjam( unit_baru() );
	foreach ( array( 1, 0, 4 ) as $jumlah ) {
		ditolak( fn() => terima( $id, array( 'Kabel LAN' => array( 'lengkap', $jumlah ) ) + LENGKAP ), 'Betulkan jumlahnya, atau ganti hasilnya' );
	}
	sama( 'dipinjam', Pinjaman\ambil( $id )->status );
	terima( $id, array( 'Kabel LAN' => array( 'lengkap', 3 ) ) + LENGKAP );
	sama( 'lengkap', status_barang( $id )['Kabel LAN'] );
} );

tes( 'Catatan kelengkapan berisi script tampil sebagai teks biasa', function () {
	$jahat = '<script>alert(1)</script>';
	$id    = pinjam( unit_baru() );
	terima( $id, array( 'Adaptor' => 'rusak' ) + LENGKAP, 1, $jahat );
	$periksa = isi_halaman( fn() => Admin\tampilkan_periksa( $id ) );
	Penerimaan\tutup( barang( $id, 'Adaptor' ), $jahat, 'ada' );
	$detail = isi_halaman( fn() => Admin\tampilkan_detail_pinjaman( $id ) );
	foreach ( array( $periksa, $detail ) as $html ) {
		sama( false, str_contains( $html, '<script>alert' ), 'script mentah di HTML' );
	}
	// Catatan saat diterima, catatan kerusakan barang, dan alasan penutupan.
	sama( 3, substr_count( $detail, '&lt;script&gt;alert' ), 'catatan di detail' );
} );
