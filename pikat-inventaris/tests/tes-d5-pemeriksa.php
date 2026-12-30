<?php
/**
 * Paket D: pengingat dan pemberitahuan terlambat dari pemeriksa terjadwal. Datanya karangan.
 */

namespace Pikat\Tes;

use Pikat\Database;
use Pikat\Pemeriksa;
use Pikat\Pengajuan;
use Pikat\Pinjaman;
use Pikat\TambahWaktu;

defined( 'ABSPATH' ) || exit;

/** @return string[] Judul email yang dikirim satu kali pemeriksaan. */
function periksa_tenggat(): array {
	Surat::ambil();
	Pemeriksa\jalankan();
	return array_column( Surat::ambil(), 'subject' );
}

function geser_tenggat( int $id, string $ke ): void {
	atur_pinjaman( $id, array( 'tenggat' => jam_utc( $ke ) ) );
}

/** Baris pinjaman langsung ke tabel, karena yang dibutuhkan hanya jumlahnya. */
function pinjaman_borongan( int $orang, int $unit, int $jumlah, string $tenggat ): void {
	for ( $i = 0; $i < $jumlah; $i++ ) {
		Database\sisip( 'pinjaman', array( 'unit_id' => $unit, 'peminjam_id' => $orang, 'peminjam_nama' => 'Contoh', 'status' => 'dipinjam', 'tenggat' => jam_utc( $tenggat ) ) );
	}
}

tes( 'N-3 pemeriksa yang berjalan dua kali hanya mengirim satu email terlambat, dan sekali lagi kalau diperpanjang lalu lewat lagi', function () {
	$id = pinjaman_telat_milik( peminjam_beremail() );
	Pemeriksa\jalankan();
	$surat = Surat::ambil();
	$isi   = isi_surat( $surat );
	sama( array( array( 'andi@contoh.test' ) ), array_column( $surat, 'ke' ) );
	sama( array( true, true, true, false ), array( str_contains( $isi, 'Router 03' ), str_contains( $isi, 'Jurusan' ), str_contains( $isi, 'lewat' ), str_contains( $isi, 'Andi' ) ), $isi );
	sama( false, $surat[0]['dalam_transaksi'] );
	sama( array(), periksa_tenggat(), 'kedua kalinya' );
	Pinjaman\ubah_tenggat( $id, jam_form( '+3 hours' ) );
	sama( array(), periksa_tenggat(), 'diperpanjang' );
	geser_tenggat( $id, '-1 hour' );
	sama( 1, count( periksa_tenggat() ), 'lewat lagi' );
	sama( array(), periksa_tenggat() );
} );

tes( 'N-1 pengingat dikirim sekali, 24 jam sebelum tenggat', function () {
	$id = pinjaman_milik( peminjam_beremail(), 'Router 03', array( 'tenggat' => jam_form( '+3 days' ) ) );
	sama( array(), periksa_tenggat(), 'masih jauh' );
	geser_tenggat( $id, '+23 hours' );
	Surat::ambil();
	Pemeriksa\jalankan();
	$surat = Surat::ambil();
	sama( array( array( 'andi@contoh.test' ) ), array_column( $surat, 'ke' ) );
	sama( true, str_contains( isi_surat( $surat ), \Pikat\Waktu\tampil_lengkap( Pinjaman\ambil( $id )->tenggat ) ) );
	sama( array(), periksa_tenggat(), 'kedua kalinya' );
	geser_tenggat( $id, '-1 minute' );
	sama( 1, count( periksa_tenggat() ), 'lalu pemberitahuan terlambat' );
} );

tes( 'Yang sudah lewat tenggat hanya dikirimi pemberitahuan terlambat, bukan pengingat juga', function () {
	$id = pinjaman_milik( peminjam_beremail(), 'Router 03', array( 'tenggat' => jam_form( '+3 days' ) ) );
	geser_tenggat( $id, '-2 hours' );
	$judul = periksa_tenggat();
	sama( 1, count( $judul ) );
	sama( true, str_contains( $judul[0], 'lewat' ), $judul[0] );
	sama( null, Pinjaman\ambil( $id )->diingatkan_untuk );
} );

tes( 'Jarak pengingat bisa diatur, dan 0 mematikannya', function () {
	$id = pinjaman_milik( peminjam_beremail(), 'Router 03', array( 'tenggat' => jam_form( '+3 days' ) ) );
	geser_tenggat( $id, '+5 hours' );
	atur_opsi( array( 'pikat_ingatkan_jam' => 0 ) );
	sama( array(), periksa_tenggat() );
	atur_opsi( array( 'pikat_ingatkan_jam' => 4 ) );
	sama( array(), periksa_tenggat() );
	atur_opsi( array( 'pikat_ingatkan_jam' => 6 ) );
	sama( 1, count( periksa_tenggat() ) );
} );

tes( 'Pinjaman yang sejak awal lebih pendek dari jarak pengingat tidak langsung diingatkan', function () {
	$andi = peminjam_beremail();
	$satu = pinjaman_milik( $andi );
	sama( array(), periksa_tenggat(), 'serahkan langsung' );
	Pinjaman\ubah_tenggat( $satu, jam_form( '+3 days' ) );
	sama( array(), periksa_tenggat() );
	Pinjaman\ubah_tenggat( $satu, jam_form( '+4 hours' ) );
	sama( array(), periksa_tenggat(), 'ubah tenggat' );
	TambahWaktu\setujui( minta( $satu, '+5 hours' ), jam_form( '+6 hours' ) );
	sama( array(), periksa_tenggat(), 'tambah waktu' );
	list( $pengajuan, $dua ) = satu_disiapkan( $andi );
	Pengajuan\serahkan( $pengajuan, array( $dua => dibawa_semua( $dua ) ), jam_form( '+3 hours' ) );
	sama( array(), periksa_tenggat(), 'serahkan dari pengajuan' );
	geser_tenggat( $dua, '+7 hours' );
	sama( 1, count( periksa_tenggat() ), 'pembanding: tenggat lain tetap diingatkan' );
} );

tes( 'Email terlambat ditunda selama tambah waktunya masih menunggu', function () {
	$satu = pinjaman_milik( peminjam_beremail() );
	$dua  = pinjaman_milik( peminjam_beremail( 'Contoh Budi', 'budi@contoh.test' ), 'Router 04' );
	$a    = minta( $satu );
	$b    = minta( $dua );
	geser_tenggat( $satu, '-1 hour' );
	geser_tenggat( $dua, '-1 hour' );
	sama( array(), periksa_tenggat(), 'menunggu' );
	TambahWaktu\setujui( $a, jam_form( '+1 day' ) );
	TambahWaktu\tolak( $b, 'Contoh' );
	Surat::ambil();
	Pemeriksa\jalankan();
	sama( array( array( 'budi@contoh.test' ) ), array_column( Surat::ambil(), 'ke' ) );
} );

tes( 'Hanya pinjaman yang masih dibawa yang dikirimi', function () {
	$andi  = peminjam_beremail();
	$hilang = pinjaman_telat_milik( $andi );
	Pinjaman\nyatakan_hilang( $hilang, 'Contoh' );
	$terima = pinjaman_telat_milik( $andi, 'Router 04' );
	terima_semua( $terima, 'lengkap' );
	list( , $siap ) = satu_disiapkan( peminjam_beremail( 'Contoh Budi', 'budi@contoh.test' ) );
	geser_tenggat( $siap, '-1 hour' );
	sama( array(), periksa_tenggat() );
} );

tes( 'Paling banyak 50 sekali jalan, dan yang tidak punya email tidak menghabiskan jatahnya', function () {
	$unit  = unit_baru();
	$tanpa = peminjam_baru( array( 'nama' => 'Contoh Tanpa' ) );
	$andi  = peminjam_beremail();
	pinjaman_borongan( $tanpa, $unit, 55, '-3 days' );
	pinjaman_borongan( $andi, $unit, 52, '-1 day' );
	sama( 50, count( periksa_tenggat() ) );
	sama( 2, count( periksa_tenggat() ) );
	sama( 0, count( periksa_tenggat() ) );
	sama( 0, jumlah_log( 'email_gagal' ) );
} );

tes( 'Selama email dimatikan tenggatnya tetap ditandai, supaya tidak kebanjiran saat dinyalakan lagi', function () {
	pinjaman_telat_milik( peminjam_beremail() );
	atur_opsi( array( 'pikat_kirim_email' => 0 ) );
	sama( array(), periksa_tenggat() );
	atur_opsi( array( 'pikat_kirim_email' => 1 ) );
	sama( array(), periksa_tenggat() );
} );

tes( 'Email yang gagal tidak diulang dan tidak menghentikan yang lain', function () {
	pinjaman_telat_milik( peminjam_beremail() );
	pinjaman_telat_milik( peminjam_beremail( 'Contoh Budi', 'budi@contoh.test' ), 'Router 04' );
	Surat::$lempar = new \RuntimeException( 'andi@contoh.test' );
	sama( array( 2, 2 ), array( count( periksa_tenggat() ), jumlah_log( 'email_gagal' ) ) );
	sama( false, str_contains( semua_log(), '@' ) );
	Surat::$lempar = null;
	sama( array(), periksa_tenggat() );
} );

tes( 'Klaim batal kalau tenggat atau statusnya baru saja berubah', function () {
	$id   = pinjaman_telat_milik( peminjam_beremail() );
	$lama = Pinjaman\ambil( $id )->tenggat;
	sama( false, Pemeriksa\klaim( 'ditegur_untuk', $id, jam_utc( '-3 hours' ) ), 'tenggatnya lain' );
	atur_pinjaman( $id, array( 'status' => 'hilang' ) );
	sama( false, Pemeriksa\klaim( 'ditegur_untuk', $id, $lama ), 'statusnya lain' );
	atur_pinjaman( $id, array( 'status' => 'dipinjam' ) );
	sama( array( true, false ), array( Pemeriksa\klaim( 'ditegur_untuk', $id, $lama ), Pemeriksa\klaim( 'ditegur_untuk', $id, $lama ) ) );
} );

tes( 'Pembaruan dari versi 7: pemeriksa pertama tidak mengirimi yang sudah lama terlambat', function () {
	pinjaman_telat_milik( peminjam_beremail() );
	$kerja = fn() => periksa_tenggat();
	$versi = static fn() => '7';
	add_filter( 'pre_option_pikat_versi_db', $versi );
	try {
		sama( array(), $kerja(), 'belum jalan sebelum strukturnya selesai diperbarui' );
	} finally {
		remove_filter( 'pre_option_pikat_versi_db', $versi );
	}
	sama( Database\VERSI, perbarui_dari( '7' ) );
	sama( array(), $kerja() );
	pinjaman_telat_milik( peminjam_beremail( 'Contoh Budi', 'budi@contoh.test' ), 'Router 04' );
	sama( 1, count( $kerja() ), 'pembanding: yang terlambat sesudahnya tetap dikirimi' );
} );

tes( 'Pemeriksanya terjadwal tiap jam, dan dilepas saat plugin dinonaktifkan', function () {
	$jadwal = wp_get_scheduled_event( Pemeriksa\HOOK );
	sama( 'hourly', $jadwal ? $jadwal->schedule : null );
	sama( true, false !== has_action( Pemeriksa\HOOK, 'Pikat\\Pemeriksa\\jalankan' ) );
	$tangkap = array();
	$pasang  = static function ( $batal, $acara ) use ( &$tangkap ) {
		$tangkap[] = 'pasang ' . $acara->hook;
		return true;
	};
	$lepas   = static function ( $batal, $hook ) use ( &$tangkap ) {
		$tangkap[] = 'lepas ' . $hook;
		return 1;
	};
	add_filter( 'pre_schedule_event', $pasang, 10, 2 );
	add_filter( 'pre_clear_scheduled_hook', $lepas, 10, 2 );
	try {
		Pemeriksa\jadwalkan();
		sama( array(), $tangkap, 'sudah terjadwal' );
		do_action( 'deactivate_' . plugin_basename( PIKAT_FILE ) );
		sama( array( 'lepas pikat_periksa_tenggat' ), $tangkap );
		add_filter( 'pre_get_scheduled_event', '__return_false' );
		Pemeriksa\jadwalkan();
		sama( 'pasang pikat_periksa_tenggat', end( $tangkap ) );
	} finally {
		remove_filter( 'pre_get_scheduled_event', '__return_false' );
		remove_filter( 'pre_schedule_event', $pasang, 10 );
		remove_filter( 'pre_clear_scheduled_hook', $lepas, 10 );
	}
} );
