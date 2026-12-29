<?php
/**
 * Tahap 3: serahkan, ubah tenggat, batalkan, arsipkan, dan status unit.
 */

namespace Pikat\Tes;

use Pikat\Admin;
use Pikat\Database;
use Pikat\Pinjaman;
use Pikat\Status;
use Pikat\Tempat;
use Pikat\Unit;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

/** Waktu dalam bentuk yang dikirim isian datetime-local, menurut zona waktu situs. */
function jam_form( string $geser ): string {
	return ( new \DateTimeImmutable( 'now', wp_timezone() ) )->modify( $geser )->format( 'Y-m-d\TH:i' );
}

function jam_utc( string $geser ): string {
	return ( new \DateTimeImmutable( 'now', new \DateTimeZone( 'UTC' ) ) )->modify( $geser )->format( 'Y-m-d H:i:s' );
}

function unit_baru( string $nomor = 'Router 03' ): int {
	if ( ! Tempat\ambil( 1 ) ) {
		Tempat\simpan( 0, 'Jurusan' );
		Tempat\simpan( 0, 'Fakultas' );
	}
	return Unit\tambah( isian_unit( array( 'nomor' => $nomor ) ) );
}

function isian_peminjam( array $ganti = array() ): array {
	return array_merge(
		array(
			'nama'      => 'Peminjam Contoh',
			'identitas' => '',
			'kelompok'  => '',
			'whatsapp'  => '',
			'email'     => '',
			'catatan'   => '',
		),
		$ganti
	);
}

/** @param array $ganti Boleh memakai peminjam_nama dan peminjam_identitas untuk peminjam baru. */
function isian_serahkan( int $unit_id, array $ganti = array() ): array {
	$orang = isian_peminjam( array(
		'nama'      => $ganti['peminjam_nama'] ?? ( isset( $ganti['peminjam_id'] ) ? '' : 'Peminjam Contoh' ),
		'identitas' => $ganti['peminjam_identitas'] ?? '',
	) );
	unset( $ganti['peminjam_nama'], $ganti['peminjam_identitas'] );
	return array_merge(
		array(
			'unit_id'           => $unit_id,
			'peminjam_id'       => 0,
			'peminjam'          => $orang,
			// Banyak tes memakai nama yang sama untuk orang yang berbeda.
			'nama_dikonfirmasi' => $orang['nama'],
			'keperluan'         => '',
			'tenggat'           => jam_form( '+3 hours' ),
			'kelengkapan'       => array_map( 'intval', array_column( Unit\kelengkapan( $unit_id ), 'jumlah', 'id' ) ),
		),
		$ganti
	);
}

function pinjam( int $unit_id, array $ganti = array() ): int {
	return Pinjaman\serahkan( isian_serahkan( $unit_id, $ganti ) );
}

function status( int $unit_id ): string {
	return Status\hitung( Unit\ambil( $unit_id ) );
}

/** Tes mengatur waktu langsung di tabel, supaya tidak perlu menunggu sungguhan. */
function atur_pinjaman( int $id, array $data ): void {
	Database\perbarui( 'pinjaman', $data, array( 'id' => $id ) );
}

function kelengkapan_pinjaman( int $id ): array {
	return array_map( 'intval', array_column( Pinjaman\kelengkapan( $id ), 'jumlah_diserahkan', 'nama' ) );
}

function jumlah_log( string $aksi ): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE aksi = %s', Database\tabel( 'log' ), $aksi ) );
}

tes( 'A-4 status diperiksa menurut urutannya', function () {
	$sekarang = '2027-01-05 08:00:00';
	// Unit ini memenuhi semua keadaan sekaligus, lalu dilepas satu per satu dari yang teratas.
	$unit = (object) array(
		'diarsipkan_pada'    => '2027-01-01 00:00:00',
		'status_pinjaman'    => 'dipinjam',
		'tenggat'            => '2027-01-05 07:59:59',
		'kondisi'            => 'rusak',
		'tempat_asal_id'     => '1',
		'tempat_sekarang_id' => '2',
	);
	sama( 'diarsipkan', Status\hitung( $unit, $sekarang ) );
	$unit->diarsipkan_pada = null;
	$unit->status_pinjaman = 'hilang';
	sama( 'hilang', Status\hitung( $unit, $sekarang ) );
	$unit->status_pinjaman = 'dipinjam';
	sama( 'terlambat', Status\hitung( $unit, $sekarang ) );
	$unit->tenggat = '2027-01-05 08:00:00';
	sama( 'dipinjam', Status\hitung( $unit, $sekarang ), 'tepat di tenggat belum terlambat' );
	$unit->status_pinjaman = 'diterima';
	sama( 'perlu_dicek', Status\hitung( $unit, $sekarang ) );
	$unit->status_pinjaman = null;
	sama( 'rusak', Status\hitung( $unit, $sekarang ) );
	$unit->kondisi = 'baik';
	sama( 'salah_tempat', Status\hitung( $unit, $sekarang ) );
	$unit->tempat_sekarang_id = '1';
	sama( 'tersedia', Status\hitung( $unit, $sekarang ) );
} );

tes( 'Serahkan menyimpan pinjaman, kelengkapan, dan log', function () {
	$unit = unit_baru();
	sama( 'tersedia', status( $unit ) );
	$id = pinjam( $unit, array( 'peminjam_identitas' => 'NIM contoh', 'keperluan' => 'Praktikum' ) );

	$pinjaman = Pinjaman\ambil( $id );
	sama( 'dipinjam', $pinjaman->status );
	sama( (string) $unit, $pinjaman->kunci_unit_id );
	sama( (string) get_current_user_id(), $pinjaman->diserahkan_oleh );
	sama( 'Praktikum', $pinjaman->keperluan );
	sama( array( 'Adaptor' => 1, 'Kabel LAN' => 3 ), kelengkapan_pinjaman( $id ) );
	sama( 'dipinjam', status( $unit ) );
	sama( 1, jumlah_log( 'serahkan' ) );
} );

tes( 'A-7 tenggat disimpan dalam UTC sesuai zona waktu situs', function () {
	// Nilai harapan ditulis tetap, supaya tidak ikut salah kalau pengubahnya salah.
	$zona = static fn() => 'Asia/Jakarta';
	add_filter( 'pre_option_timezone_string', $zona );
	try {
		sama( '2027-01-05 08:00:00', Waktu\dari_form( '2027-01-05T15:00', 'Tenggat' ) );
		sama( '2027-01-05T15:00', Waktu\untuk_form( '2027-01-05 08:00:00' ) );
		sama( '5 Januari 2027 15.00', Waktu\tampil( '2027-01-05 08:00:00', '2026-12-01 00:00:00' ) );
		// Jam 20.00 UTC tanggal 4 sudah tanggal 5 di Jakarta.
		sama( 'Hari ini 15.00', Waktu\tampil( '2027-01-05 08:00:00', '2027-01-04 20:00:00' ) );
		sama( 'Besok 15.00', Waktu\tampil( '2027-01-05 08:00:00', '2027-01-04 16:00:00' ) );
		sama( 'Kemarin 15.00', Waktu\tampil( '2027-01-05 08:00:00', '2027-01-05 18:00:00' ) );
	} finally {
		remove_filter( 'pre_option_timezone_string', $zona );
	}
} );

tes( 'A-7 nama dan tenggat wajib, tenggat harus nanti', function () {
	$unit = unit_baru();
	ditolak( fn() => pinjam( $unit, array( 'peminjam_nama' => ' ' ) ), 'Nama peminjam wajib diisi' );
	ditolak( fn() => pinjam( $unit, array( 'tenggat' => '' ) ), 'Tenggat wajib diisi' );
	ditolak( fn() => pinjam( $unit, array( 'tenggat' => '2027-02-31T10:00' ) ), 'tidak dikenali' );
	ditolak( fn() => pinjam( $unit, array( 'tenggat' => jam_form( '-1 minute' ) ) ), 'setelah waktu sekarang' );
	ditolak( fn() => pinjam( $unit, array( 'unit_id' => 0 ) ), 'Unit tidak ditemukan' );
	sama( 0, jumlah_baris( 'pinjaman' ) );
} );

tes( 'A-8 hanya kelengkapan yang dibawa yang ditagih', function () {
	$unit = unit_baru();
	list( $adaptor, $kabel ) = array_column( Unit\kelengkapan( $unit ), 'id' );
	$id = pinjam( $unit, array( 'kelengkapan' => array( $adaptor => 0, $kabel => 2 ) ) );
	sama( array( 'Kabel LAN' => 2 ), kelengkapan_pinjaman( $id ) );
} );

tes( 'A-8 jumlah melebihi milik unit atau daftar basi ditolak', function () {
	$unit = unit_baru();
	list( $adaptor, $kabel ) = array_column( Unit\kelengkapan( $unit ), 'id' );
	ditolak( fn() => pinjam( $unit, array( 'kelengkapan' => array( $adaptor => 2, $kabel => 3 ) ) ), 'paling banyak 1' );
	ditolak( fn() => pinjam( $unit, array( 'kelengkapan' => array( $adaptor => 1 ) ) ), 'baru saja berubah' );
	sama( 0, jumlah_baris( 'pinjaman' ) );
} );

tes( 'A-9 mengubah kelengkapan unit tidak mengubah pinjaman lama', function () {
	$unit = unit_baru();
	$id   = pinjam( $unit );
	Unit\ubah( $unit, isian_unit( array( 'kelengkapan' => array( array( 'nama' => 'Antena', 'jumlah' => 5 ) ) ) ) );
	sama( array( 'Antena' => 5 ), kelengkapan_unit( $unit ) );
	sama( array( 'Adaptor' => 1, 'Kabel LAN' => 3 ), kelengkapan_pinjaman( $id ) );
} );

tes( 'A-10 unit yang sedang dipinjam tidak bisa diserahkan lagi', function () {
	$unit = unit_baru();
	pinjam( $unit );
	ditolak( fn() => pinjam( $unit ), 'baru saja dipinjam orang lain' );
	sama( 1, jumlah_baris( 'pinjaman' ) );
} );

tes( 'A-10 database menolak walaupun kode langsung menyimpan ke tabel', function () {
	global $wpdb;
	$unit = unit_baru();
	pinjam( $unit );
	$baris = array(
		'unit_id'         => $unit,
		'kunci_unit_id'   => $unit,
		'peminjam_nama'   => 'Peminjam Lain',
		'diserahkan_pada' => jam_utc( 'now' ),
		'diserahkan_oleh' => 1,
		'tenggat'         => jam_utc( '+1 day' ),
	);
	sama( false, $wpdb->insert( Database\tabel( 'pinjaman' ), $baris ) );
	sama( Database\KODE_GANDA, Database\kode_error() );
	// Riwayat dengan kunci NULL tetap boleh sebanyak apa pun.
	sama( 1, $wpdb->insert( Database\tabel( 'pinjaman' ), array( 'kunci_unit_id' => null, 'status' => 'selesai' ) + $baris ) );
	sama( 1, $wpdb->insert( Database\tabel( 'pinjaman' ), array( 'kunci_unit_id' => null, 'status' => 'selesai' ) + $baris ) );
} );

tes( 'A-5 unit rusak, salah tempat, atau diarsipkan tidak bisa diserahkan', function () {
	$unit = unit_baru();
	Database\perbarui( 'unit', array( 'kondisi' => 'rusak' ), array( 'id' => $unit ) );
	ditolak( fn() => pinjam( $unit ), 'rusak' );
	Database\perbarui( 'unit', array( 'kondisi' => 'baik', 'tempat_sekarang_id' => 2 ), array( 'id' => $unit ) );
	ditolak( fn() => pinjam( $unit ), 'Fakultas' );
	Unit\arsipkan( $unit );
	ditolak( fn() => pinjam( $unit ), 'diarsipkan' );
	sama( 0, jumlah_baris( 'pinjaman' ) );
} );

tes( 'Kalau langkah terakhir gagal, tidak ada yang tersimpan setengah', function () {
	global $wpdb;
	$unit = unit_baru();
	$log  = Database\tabel( 'log' );
	$wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $log, $log . '_x' ) );
	try {
		ditolak( fn() => pinjam( $unit ), 'belum tersimpan' );
	} finally {
		$wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $log . '_x', $log ) );
	}
	sama( 0, jumlah_baris( 'pinjaman' ) );
	sama( 0, jumlah_baris( 'kelengkapan_pinjaman' ) );
	sama( 'tersedia', status( $unit ) );
	pinjam( $unit );
	sama( 'dipinjam', status( $unit ), 'sesudah gangguan selesai, unit bisa diserahkan' );
} );

tes( 'Pinjaman lewat tenggat tampil Terlambat', function () {
	$id = pinjam( $unit = unit_baru() );
	atur_pinjaman( $id, array( 'tenggat' => jam_utc( '-1 minute' ) ) );
	sama( 'terlambat', status( $unit ) );
	ob_start();
	Admin\tampilkan_daftar_pinjaman();
	sama( 1, preg_match( '/pikat-status-terlambat[^>]*>Terlambat</', ob_get_clean() ) );
} );

tes( 'A-11 tenggat boleh diubah selama masih dipinjam', function () {
	$id = pinjam( $unit = unit_baru() );
	atur_pinjaman( $id, array( 'tenggat' => jam_utc( '-1 day' ) ) );
	Pinjaman\ubah_tenggat( $id, jam_form( '+2 days' ) );
	sama( 'dipinjam', status( $unit ) );
	ditolak( fn() => Pinjaman\ubah_tenggat( $id, jam_form( '-1 hour' ) ), 'setelah waktu sekarang' );
	sama( 1, jumlah_log( 'ubah_tenggat' ) );

	atur_pinjaman( $id, array( 'status' => 'diterima' ) );
	ditolak( fn() => Pinjaman\ubah_tenggat( $id, jam_form( '+3 days' ) ), 'sudah diproses' );
} );

tes( 'A-12 batal butuh alasan, barisnya tetap ada, unit tersedia lagi', function () {
	$id = pinjam( $unit = unit_baru() );
	ditolak( fn() => Pinjaman\batalkan( $id, '' ), 'Alasan wajib diisi' );
	sama( 'dipinjam', status( $unit ) );

	Pinjaman\batalkan( $id, 'Salah pilih unit' );
	$pinjaman = Pinjaman\ambil( $id );
	sama( 'dibatalkan', $pinjaman->status );
	sama( null, $pinjaman->kunci_unit_id );
	sama( 'Salah pilih unit', $pinjaman->catatan );
	sama( 'tersedia', status( $unit ) );
	ditolak( fn() => Pinjaman\batalkan( $id, 'Tertekan dua kali' ), 'sudah diproses' );
	sama( 1, jumlah_log( 'batalkan' ) );
	pinjam( $unit );
} );

tes( 'A-12 pinjaman yang sudah diterima tidak bisa dibatalkan', function () {
	$id = pinjam( $unit = unit_baru() );
	atur_pinjaman( $id, array( 'status' => 'diterima' ) );
	ditolak( fn() => Pinjaman\batalkan( $id, 'Coba-coba' ), 'sudah diproses' );
	sama( 'perlu_dicek', status( $unit ) );
} );

tes( 'A-3 unit dengan pinjaman berjalan tidak bisa diarsipkan', function () {
	$id = pinjam( $unit = unit_baru() );
	ditolak( fn() => Unit\arsipkan( $unit ), 'masih punya pinjaman' );
	atur_pinjaman( $id, array( 'status' => 'diterima' ) );
	ditolak( fn() => Unit\arsipkan( $unit ), 'masih punya pinjaman' );
	sama( null, Unit\ambil( $unit )->diarsipkan_pada );
} );

tes( 'A-3 arsip menyimpan riwayat dan mengeluarkan unit dari daftar', function () {
	$id = pinjam( $unit = unit_baru() );
	Pinjaman\batalkan( $id, 'Salah catat' );
	Unit\arsipkan( $unit );
	sama( array(), Unit\daftar() );
	sama( 1, count( Unit\daftar( true ) ) );
	sama( 1, count( Pinjaman\riwayat( $unit ) ) );
	sama( 1, jumlah_log( 'arsipkan' ) );
	ditolak( fn() => Unit\arsipkan( $unit ), 'sudah diarsipkan' );
	ditolak( fn() => Unit\ubah( $unit, isian_unit() ), 'diarsipkan' );
} );

tes( 'Daftar pinjaman mendahulukan yang butuh tindakan', function () {
	foreach ( array( 'Lama', 'Dekat', 'Telat', 'Cek', 'Nyasar', 'Diam' ) as $nomor ) {
		$unit[ $nomor ] = unit_baru( $nomor );
	}
	pinjam( $unit['Lama'], array( 'tenggat' => jam_form( '+5 days' ) ) );
	pinjam( $unit['Dekat'], array( 'peminjam_nama' => 'Contoh Satu' ) );
	atur_pinjaman( pinjam( $unit['Telat'] ), array( 'tenggat' => jam_utc( '-1 day' ) ) );
	atur_pinjaman( pinjam( $unit['Cek'] ), array( 'status' => 'diterima', 'diterima_pada' => jam_utc( 'now' ) ) );
	Database\perbarui( 'unit', array( 'tempat_sekarang_id' => 2 ), array( 'id' => $unit['Nyasar'] ) );

	$nomor = static fn( $daftar ) => array_column( $daftar, 'nomor' );
	$semua = Pinjaman\yang_diurus();
	sama( array( 'Telat', 'Cek', 'Nyasar', 'Dekat', 'Lama' ), $nomor( $semua ) );
	sama( array( 'dipinjam' => 3, 'terlambat' => 1, 'disiapkan' => 0, 'perlu_dicek' => 1, 'salah_tempat' => 1, 'hilang' => 0 ), Pinjaman\hitungan( $semua ) );
	// Terlambat tetap dihitung dipinjam, karena alatnya memang masih di luar.
	sama( array( 'Telat', 'Dekat', 'Lama' ), $nomor( Pinjaman\saring( $semua, 'dipinjam' ) ) );
	sama( array( 'Dekat' ), $nomor( Pinjaman\saring( $semua, '', 'contoh satu' ) ) );
	sama( array( 'Cek' ), $nomor( Pinjaman\saring( $semua, '', 'CEK' ) ) );
} );

tes( 'Nama peminjam berisi script tampil sebagai teks biasa', function () {
	$jahat = '<script>alert(1)</script>';
	$id    = pinjam( unit_baru(), array( 'peminjam_nama' => $jahat, 'peminjam_identitas' => $jahat, 'keperluan' => $jahat ) );
	foreach ( array( fn() => Admin\tampilkan_daftar_pinjaman(), fn() => Admin\tampilkan_detail_pinjaman( $id ) ) as $halaman ) {
		ob_start();
		$halaman();
		$html = ob_get_clean();
		sama( false, str_contains( $html, '<script>alert' ) );
		sama( true, str_contains( $html, '&lt;script&gt;alert' ) );
	}
} );

tes( 'Form Serahkan hanya menawarkan unit Tersedia', function () {
	pinjam( unit_baru( 'Sudah keluar' ) );
	unit_baru( 'Masih ada' );
	ob_start();
	Admin\tampilkan_form_serahkan();
	$html = ob_get_clean();
	sama( true, str_contains( $html, 'Masih ada' ) );
	sama( false, str_contains( $html, 'Sudah keluar' ) );
} );

tes( 'Log tidak memuat nama peminjam', function () {
	global $wpdb;
	$id = pinjam( unit_baru(), array( 'peminjam_nama' => 'Nama Rahasia' ) );
	Pinjaman\batalkan( $id, 'Salah catat' );
	sama( '0', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE data LIKE %s', Database\tabel( 'log' ), '%Rahasia%' ) ) );
} );
