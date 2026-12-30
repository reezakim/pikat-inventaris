<?php
/**
 * Tahap 4: terima, kelengkapan yang kurang, periksa, dan sudah pulang.
 */

namespace Pikat\Tes;

use Pikat\Admin;
use Pikat\Database;
use Pikat\Kasus;
use Pikat\Penerimaan;
use Pikat\Pinjaman;
use Pikat\Status;
use Pikat\Unit;

defined( 'ABSPATH' ) || exit;

/** ID kelengkapan di pinjaman menurut namanya. */
function barang( int $pinjaman_id, string $nama ): int {
	return (int) array_column( Pinjaman\kelengkapan( $pinjaman_id ), 'id', 'nama' )[ $nama ];
}

function status_barang( int $pinjaman_id ): array {
	return array_column( Pinjaman\kelengkapan( $pinjaman_id ), 'status', 'nama' );
}

/**
 * @param array $hasil Nama => hasil, atau nama => array( hasil, jumlah kembali ).
 */
function terima( int $pinjaman_id, array $hasil, int $tempat_id = 1, string $catatan = '' ): void {
	$isian = array();
	foreach ( $hasil as $nama => $satu ) {
		$satu = (array) $satu;
		$isian[ barang( $pinjaman_id, $nama ) ] = array( 'hasil' => $satu[0], 'jumlah' => $satu[1] ?? null );
	}
	Penerimaan\terima( $pinjaman_id, $tempat_id, $isian, $catatan );
}

const LENGKAP = array( 'Adaptor' => 'lengkap', 'Kabel LAN' => 'lengkap' );

/** Isian wajib kalau hasil periksanya rusak (M-1). */
const RUSAK = array( 'kerusakan' => 'Layar retak', 'penyebab' => 'pemakaian' );

tes( 'Terima mencatat waktu, petugas, dan tempat (A-13), unit belum tersedia (A-16)', function () {
	$id = pinjam( $unit = unit_baru() );
	terima( $id, LENGKAP );
	$pinjaman = Pinjaman\ambil( $id );
	sama( 'diterima', $pinjaman->status );
	sama( '1', $pinjaman->diterima_di );
	sama( (string) get_current_user_id(), $pinjaman->diterima_oleh );
	sama( true, abs( strtotime( $pinjaman->diterima_pada . ' UTC' ) - time() ) < 5, 'waktu diterima' );
	sama( array( 'Adaptor' => 'lengkap', 'Kabel LAN' => 'lengkap' ), status_barang( $id ) );
	sama( 'perlu_dicek', status( $unit ) );
	ditolak( fn() => pinjam( $unit ), 'belum selesai diperiksa' );
	sama( 1, jumlah_log( 'terima' ) );
} );

tes( 'A-14 kelengkapan tanpa hasil menggagalkan penerimaan', function () {
	$id = pinjam( $unit = unit_baru() );
	ditolak( fn() => terima( $id, array( 'Adaptor' => 'lengkap' ) ), 'Kabel LAN' );
	ditolak( fn() => terima( $id, array( 'Adaptor' => '' ) + LENGKAP ), 'Adaptor' );
	ditolak( fn() => terima( $id, array( 'Adaptor' => 'ditutup' ) + LENGKAP ), 'Adaptor' );
	ditolak( fn() => Penerimaan\terima( $id, 1, array(), '' ), 'Adaptor' );
	sama( 'dipinjam', Pinjaman\ambil( $id )->status );
	sama( array( 'Adaptor' => 'menunggu', 'Kabel LAN' => 'menunggu' ), status_barang( $id ), 'tidak tersimpan setengah' );
	sama( 'dipinjam', status( $unit ) );
} );

tes( 'A-15 hasil rusak wajib punya catatan', function () {
	$id = pinjam( unit_baru() );
	ditolak( fn() => terima( $id, array( 'Adaptor' => 'rusak' ) + LENGKAP ), 'Catatan wajib' );
	terima( $id, array( 'Adaptor' => 'rusak' ) + LENGKAP, 1, 'Kabelnya terkelupas' );
	sama( 'rusak', status_barang( $id )['Adaptor'] );
	sama( 'Kabelnya terkelupas', Pinjaman\ambil( $id )->catatan );
} );

tes( 'Jumlah yang kembali wajib jelas kalau lebih dari satu', function () {
	$id = pinjam( unit_baru() );
	ditolak( fn() => terima( $id, array( 'Kabel LAN' => 'belum_kembali' ) + LENGKAP ), 'jumlah Kabel LAN' );
	ditolak( fn() => terima( $id, array( 'Kabel LAN' => array( 'belum_kembali', 3 ) ) + LENGKAP ), 'pilih Lengkap' );
	ditolak( fn() => terima( $id, array( 'Kabel LAN' => array( 'belum_kembali', 4 ) ) + LENGKAP ), 'pilih Lengkap' );
	terima( $id, array( 'Kabel LAN' => array( 'belum_kembali', 2 ) ) + LENGKAP );
	sama( array( 'Adaptor' => '1', 'Kabel LAN' => '2' ), array_column( Pinjaman\kelengkapan( $id ), 'jumlah_kembali', 'nama' ) );
} );

tes( 'Tempat penerimaan wajib dan harus masih dipakai', function () {
	$id = pinjam( unit_baru() );
	ditolak( fn() => terima( $id, LENGKAP, 0 ), 'tempat' );
	\Pikat\Tempat\simpan( 2, 'Fakultas', false );
	ditolak( fn() => terima( $id, LENGKAP, 2 ), 'tempat' );
	sama( 'dipinjam', Pinjaman\ambil( $id )->status );
} );

tes( 'Tombol Terima yang tertekan dua kali hanya berlaku sekali', function () {
	$id = pinjam( unit_baru() );
	terima( $id, LENGKAP );
	ditolak( fn() => terima( $id, LENGKAP, 2 ), 'sudah diproses' );
	sama( '1', Pinjaman\ambil( $id )->diterima_di );
	sama( 1, jumlah_log( 'terima' ) );
} );

tes( 'A-21 unit tidak bisa diperiksa dan diserahkan sebelum kelengkapannya beres', function () {
	$id = pinjam( $unit = unit_baru() );
	terima( $id, array( 'Adaptor' => 'belum_kembali' ) + LENGKAP );
	foreach ( array( 'layak', 'rusak' ) as $hasil ) {
		ditolak( fn() => Penerimaan\periksa( $id, $hasil, RUSAK ), 'Router 03 belum bisa diperiksa: Adaptor belum kembali' );
	}
	ditolak( fn() => pinjam( $unit ), 'belum bisa diserahkan' );
	sama( 'perlu_dicek', status( $unit ) );
	sama( (string) $unit, Pinjaman\ambil( $id )->kunci_unit_id, 'kunci database belum lepas' );

	Penerimaan\terima_susulan( barang( $id, 'Adaptor' ) );
	ditolak( fn() => pinjam( $unit ), 'belum bisa diserahkan' );
	Penerimaan\periksa( $id, 'layak' );
	sama( 'tersedia', status( $unit ) );
	pinjam( $unit );
} );

tes( 'A-21 kelengkapan rusak juga menahan pemeriksaan sampai ditutup', function () {
	$id = pinjam( $unit = unit_baru() );
	terima( $id, array( 'Adaptor' => 'rusak' ) + LENGKAP, 1, 'Mati total' );
	ditolak( fn() => Penerimaan\periksa( $id, 'layak' ), 'Adaptor rusak' );
	// A-19: barang rusak tidak bisa dianggap kembali lewat Terima susulan.
	ditolak( fn() => Penerimaan\terima_susulan( barang( $id, 'Adaptor' ) ), 'sudah diproses' );
	Penerimaan\tutup( barang( $id, 'Adaptor' ), 'Diganti yang baru', 'ada' );
	Penerimaan\periksa( $id, 'layak' );
	sama( 'tersedia', status( $unit ) );
} );

tes( 'A-18 terima susulan bisa bertahap', function () {
	$id = pinjam( unit_baru() );
	terima( $id, array( 'Kabel LAN' => array( 'belum_kembali', 0 ) ) + LENGKAP );
	$kabel = barang( $id, 'Kabel LAN' );
	Penerimaan\terima_susulan( $kabel, 1 );
	sama( 'belum_kembali', status_barang( $id )['Kabel LAN'] );
	ditolak( fn() => Penerimaan\terima_susulan( $kabel, 3 ), 'paling banyak 2' );
	ditolak( fn() => Penerimaan\terima_susulan( $kabel, 0 ), 'minimal 1' );
	Penerimaan\terima_susulan( $kabel, 2 );
	sama( 'lengkap', status_barang( $id )['Kabel LAN'] );
	ditolak( fn() => Penerimaan\terima_susulan( $kabel ), 'sudah diproses' );
	sama( 2, jumlah_log( 'terima_susulan' ) );
} );

tes( 'A-20 menutup tanpa pengganti mengurangi kelengkapan unit', function () {
	$id = pinjam( $unit = unit_baru() );
	terima( $id, array( 'Adaptor' => 'belum_kembali', 'Kabel LAN' => array( 'belum_kembali', 1 ) ) );
	Penerimaan\tutup( barang( $id, 'Kabel LAN' ), 'Hilang di kelas', 'belum' );
	sama( array( 'Adaptor' => 1, 'Kabel LAN' => 1 ), kelengkapan_unit( $unit ), 'hanya 2 yang tidak kembali yang dikurangi' );
	Penerimaan\tutup( barang( $id, 'Adaptor' ), 'Hilang', 'belum' );
	sama( array( 'Kabel LAN' => 1 ), kelengkapan_unit( $unit ), 'yang habis dikeluarkan dari daftar' );

	Penerimaan\periksa( $id, 'layak' );
	sama( array( 'Kabel LAN' => 1 ), kelengkapan_pinjaman( pinjam( $unit ) ), 'peminjam berikutnya tidak menanggung' );
} );

tes( 'A-20 menutup dengan pengganti tidak mengubah kelengkapan unit', function () {
	$id = pinjam( $unit = unit_baru() );
	terima( $id, array( 'Adaptor' => 'belum_kembali' ) + LENGKAP );
	Penerimaan\tutup( barang( $id, 'Adaptor' ), 'Sudah dibelikan', 'ada' );
	sama( array( 'Adaptor' => 1, 'Kabel LAN' => 3 ), kelengkapan_unit( $unit ) );
	sama( 'ditutup', status_barang( $id )['Adaptor'] );
} );

tes( 'Tutup butuh alasan, pilihan pengganti, dan hanya berlaku sekali', function () {
	$id = pinjam( $unit = unit_baru() );
	terima( $id, array( 'Adaptor' => 'belum_kembali' ) + LENGKAP );
	$adaptor = barang( $id, 'Adaptor' );
	ditolak( fn() => Penerimaan\tutup( $adaptor, '', 'belum' ), 'Alasan wajib' );
	ditolak( fn() => Penerimaan\tutup( $adaptor, 'Hilang', '' ), 'gantinya' );
	ditolak( fn() => Penerimaan\tutup( barang( $id, 'Kabel LAN' ), 'Iseng', 'belum' ), 'sudah diproses' );
	Penerimaan\tutup( $adaptor, 'Hilang', 'belum' );
	ditolak( fn() => Penerimaan\tutup( $adaptor, 'Hilang', 'belum' ), 'sudah diproses' );
	sama( array( 'Kabel LAN' => 3 ), kelengkapan_unit( $unit ) );
	sama( 1, jumlah_log( 'tutup_kelengkapan' ) );
} );

tes( 'A-17 kembali tepat waktu tapi diperiksa besoknya tidak terlambat', function () {
	$id = pinjam( $unit = unit_baru() );
	terima( $id, LENGKAP );
	// Kembali kemarin, satu jam sebelum tenggat. Pemeriksaannya baru sekarang.
	atur_pinjaman( $id, array( 'tenggat' => jam_utc( '-24 hours' ), 'diterima_pada' => jam_utc( '-25 hours' ) ) );
	sama( 'perlu_dicek', status( $unit ) );
	Penerimaan\periksa( $id, 'layak' );

	$pinjaman = Pinjaman\ambil( $id );
	sama( true, $pinjaman->diperiksa_pada > $pinjaman->tenggat, 'diperiksa setelah tenggat' );
	sama( false, Status\terlambat( $pinjaman->tenggat, $pinjaman->diterima_pada ) );
	ob_start();
	Admin\tampilkan_detail_pinjaman( $id );
	$html = ob_get_clean();
	sama( true, str_contains( $html, 'Tepat waktu' ) );
	sama( false, str_contains( $html, 'Terlambat' ) );
} );

tes( 'A-17 kembali lewat tenggat tetap tercatat terlambat', function () {
	$id = pinjam( unit_baru() );
	atur_pinjaman( $id, array( 'tenggat' => jam_utc( '-1 hour' ) ) );
	terima( $id, LENGKAP );
	Penerimaan\periksa( $id, 'layak' );
	ob_start();
	Admin\tampilkan_detail_pinjaman( $id );
	sama( true, str_contains( ob_get_clean(), 'Terlambat' ) );
} );

tes( 'A-22 layak menyelesaikan pinjaman dan melepas kuncinya', function () {
	$id = pinjam( unit_baru() );
	ditolak( fn() => Penerimaan\periksa( $id, 'layak' ), 'sudah diproses' );
	terima( $id, LENGKAP );
	ditolak( fn() => Penerimaan\periksa( $id, '' ), 'Layak atau Rusak' );
	Penerimaan\periksa( $id, 'layak' );
	$pinjaman = Pinjaman\ambil( $id );
	sama( array( 'selesai', null, 'layak' ), array( $pinjaman->status, $pinjaman->kunci_unit_id, $pinjaman->hasil_periksa ) );
	ditolak( fn() => Penerimaan\periksa( $id, 'layak' ), 'sudah diproses' );
	sama( 1, jumlah_log( 'periksa' ) );
} );

tes( 'A-22 rusak menyelesaikan pinjaman, unit rusak sampai diperbaiki', function () {
	$unit = unit_baru();
	$id   = pinjam( $unit );
	terima( $id, LENGKAP );
	$kasus = Penerimaan\periksa( $id, 'rusak', RUSAK );
	sama( 'selesai', Pinjaman\ambil( $id )->status );
	sama( 'rusak', status( $unit ) );
	ditolak( fn() => pinjam( $unit ), 'rusak' );
	Kasus\tutup( $kasus, 'diperbaiki', 'Sudah diganti' );
	sama( 'tersedia', status( $unit ) );
} );

tes( 'A-23 A-24 dipinjam di Jurusan, diterima di Fakultas, salah tempat sampai pulang', function () {
	$id = pinjam( $unit = unit_baru() );
	terima( $id, LENGKAP, 2 );
	sama( 'perlu_dicek', status( $unit ) );
	ditolak( fn() => Unit\sudah_pulang( $unit ), 'pinjaman berjalan' );
	Penerimaan\periksa( $id, 'layak' );
	sama( 'selesai', Pinjaman\ambil( $id )->status, 'peminjam sudah tidak punya tanggungan' );
	sama( 'salah_tempat', status( $unit ) );
	ditolak( fn() => pinjam( $unit ), 'Fakultas' );

	Unit\sudah_pulang( $unit );
	sama( 'tersedia', status( $unit ) );
	ditolak( fn() => Unit\sudah_pulang( $unit ), 'sudah di tempat asal' );
	sama( 1, jumlah_log( 'sudah_pulang' ) );
	pinjam( $unit );
} );

tes( 'Unit tanpa kelengkapan bisa langsung diperiksa setelah diterima', function () {
	unit_baru( 'Lain' );
	$unit = Unit\tambah( isian_unit( array( 'nomor' => 'Polos', 'kelengkapan' => array() ) ) );
	$id   = pinjam( $unit );
	Penerimaan\terima( $id, 1, array(), '' );
	Penerimaan\periksa( $id, 'layak' );
	sama( 'tersedia', status( $unit ) );
} );

tes( 'Gangguan saat menerima atau menutup tidak menyimpan setengah', function () {
	global $wpdb;
	$satu = pinjam( $unit_satu = unit_baru( 'Satu' ) );
	$dua  = pinjam( $unit_dua = unit_baru( 'Dua' ) );
	terima( $dua, array( 'Adaptor' => 'belum_kembali' ) + LENGKAP );
	$log = Database\tabel( 'log' );
	$wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $log, $log . '_x' ) );
	try {
		ditolak( fn() => terima( $satu, LENGKAP, 2 ), 'belum tersimpan' );
		ditolak( fn() => Penerimaan\tutup( barang( $dua, 'Adaptor' ), 'Hilang', 'belum' ), 'belum tersimpan' );
	} finally {
		$wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $log . '_x', $log ) );
	}
	sama( 'dipinjam', status( $unit_satu ) );
	sama( '1', Unit\ambil( $unit_satu )->tempat_sekarang_id );
	sama( 'menunggu', status_barang( $satu )['Adaptor'] );
	sama( 'belum_kembali', status_barang( $dua )['Adaptor'] );
	sama( 1, kelengkapan_unit( $unit_dua )['Adaptor'] );
} );

tes( 'Form Terima tidak punya pilihan yang terisi otomatis', function () {
	$id = pinjam( unit_baru() );
	ob_start();
	Admin\tampilkan_form_terima( $id );
	$html = ob_get_clean();
	sama( 6, substr_count( $html, 'type="radio"' ) );
	sama( false, str_contains( $html, "checked='checked'" ) );
} );

tes( 'Pilihan Layak atau Rusak baru muncul setelah kelengkapan beres', function () {
	$id = pinjam( unit_baru() );
	terima( $id, array( 'Adaptor' => 'belum_kembali' ) + LENGKAP );
	$halaman = static function () use ( $id ): string {
		ob_start();
		Admin\tampilkan_periksa( $id );
		return ob_get_clean();
	};
	sama( false, str_contains( $halaman(), 'value="layak"' ) );
	sama( true, str_contains( $halaman(), 'Terima susulan' ) );
	Penerimaan\terima_susulan( barang( $id, 'Adaptor' ) );
	sama( true, str_contains( $halaman(), 'value="layak"' ) );
} );
