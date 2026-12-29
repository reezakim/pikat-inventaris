<?php
/**
 * Paket D: email ke petugas dan peminjam, dan angka di Meja. Datanya karangan, dan
 * semua email berhenti di Surat::tangkap().
 */

namespace Pikat\Tes;

use Pikat\Admin;
use Pikat\Akun;
use Pikat\Database;
use Pikat\Email;
use Pikat\Pengajuan;
use Pikat\Pinjaman;
use Pikat\Publik;
use Pikat\TambahWaktu;

defined( 'ABSPATH' ) || exit;

function petugas_contoh( string $nama, string $email ): int {
	return wp_insert_user( array( 'user_login' => $nama, 'user_pass' => 'x', 'user_email' => $email, 'role' => 'pikat_petugas' ) );
}

function peminjam_beremail( string $nama = 'Contoh Andi', string $email = 'andi@contoh.test' ): int {
	return peminjam_baru( array( 'nama' => $nama, 'identitas' => 'NIM-' . $nama, 'email' => $email ) );
}

/** Seluruh isi tabel log sebagai teks, untuk mencari yang tidak boleh ada di sana. */
function semua_log(): string {
	return (string) wp_json_encode( isi_tabel( 'log' ) );
}

/** @param array $surat Hasil Surat::ambil(). */
function isi_surat( array $surat ): string {
	return implode( "\n", array_map( static fn( $s ) => $s['subject'] . "\n" . $s['message'], $surat ) );
}

tes( 'N-1 petugas dikirimi saat ada pengajuan, tanpa nama peminjam dan keperluannya', function () {
	dengan_akun( function () {
		petugas_contoh( 'petugas1', 'satu@contoh.test' );
		petugas_contoh( 'petugas2', 'dua@contoh.test' );
		wp_insert_user( array( 'user_login' => 'pj', 'user_pass' => 'x', 'user_email' => 'pj@contoh.test', 'role' => 'pikat_penanggung_jawab' ) );
		$router = jenis_diajukan( 'Router', 3 );
		$laptop = jenis_diajukan( 'Laptop', 1 );
		$id     = ajukan( peminjam_beremail(), array( $router => 2, $laptop => 1 ) );
		$surat  = Surat::ambil();
		sama( 1, count( $surat ) );
		sort( $surat[0]['ke'] );
		sama( array( 'dua@contoh.test', 'satu@contoh.test' ), $surat[0]['ke'] );
		$isi = isi_surat( $surat );
		foreach ( array( '2 Router', '1 Laptop', Admin\alamat( 'meja', array( 'tampil' => 'pengajuan', 'id' => $id ) ) ) as $ada ) {
			sama( true, str_contains( $isi, $ada ), $ada );
		}
		foreach ( array( 'Andi', 'NIM', 'andi@', 'Praktikum' ) as $rahasia ) {
			sama( false, str_contains( $isi, $rahasia ), $rahasia );
		}
		sama( true, str_contains( implode( ' ', (array) $surat[0]['headers'] ), 'text/plain' ) );
	} );
} );

tes( 'N-1 tanpa petugas, emailnya ke admin situs', function () {
	dengan_akun( function () {
		ajukan( peminjam_beremail(), array( jenis_diajukan() => 1 ) );
		sama( array( get_option( 'admin_email' ) ), Surat::ambil()[0]['ke'] );
	} );
} );

tes( 'Petugas paling sering dikirimi satu kali per 10 menit tentang orang yang sama', function () {
	$jenis = jenis_diajukan( 'Router', 5 );
	$andi  = peminjam_beremail();
	$budi  = peminjam_beremail( 'Contoh Budi', 'budi@contoh.test' );
	for ( $i = 0; $i < 3; $i++ ) {
		Pengajuan\batalkan( ajukan( $andi, array( $jenis => 1 ) ), $andi );
	}
	sama( 1, count( Surat::ambil() ), 'ajukan lalu batalkan berulang' );
	$pinjaman = pinjaman_milik( $andi );
	minta( $pinjaman );
	sama( 0, count( Surat::ambil() ), 'tambah waktu dari orang yang sama' );
	ajukan( $budi, array( $jenis => 1 ) );
	sama( 1, count( Surat::ambil() ), 'orang lain tetap dikabari' );
	sama( 2, \Pikat\Meja\jumlah_menunggu(), 'angkanya tetap benar' );
	set_transient( Email\nama_jeda(), array( $andi => time() - 601, $budi => time() ), 600 );
	ajukan( $andi, array( $jenis => 1 ) );
	ajukan( $budi, array( $jenis => 1 ) );
	sama( 1, count( Surat::ambil() ), 'sesudah 10 menit' );
} );

tes( 'N-1 petugas dikirimi saat ada permintaan tambah waktu', function () {
	$id    = minta( pinjaman_milik( peminjam_beremail() ) );
	$surat = Surat::ambil();
	$isi   = isi_surat( $surat );
	sama( 1, count( $surat ) );
	sama( array( true, true ), array( str_contains( $isi, 'tambah waktu' ), str_contains( $isi, Admin\alamat( 'meja', array( 'tampil' => 'tambah-waktu', 'id' => $id ) ) ) ) );
	sama( array( false, false ), array( str_contains( $isi, 'Andi' ), str_contains( $isi, 'Praktikum' ) ) );
} );

tes( 'N-1 peminjam dikirimi saat pengajuannya disetujui atau ditolak', function () {
	$jenis = jenis_diajukan( 'Router', 3 );
	$andi  = peminjam_beremail();
	$id    = ajukan( $andi, array( $jenis => 2 ) );
	Surat::ambil();
	setujui( $id, array( unit_jenis( $jenis )[0] ) );
	$surat = Surat::ambil();
	$isi   = isi_surat( $surat );
	sama( array( array( 'andi@contoh.test' ) ), array_column( $surat, 'ke' ) );
	sama( array( true, true, true ), array( str_contains( $isi, 'disetujui' ), str_contains( $isi, '1 dari 2 Router' ), str_contains( $isi, 'Jurusan' ) ), $isi );
	sama( false, str_contains( $isi, 'Andi' ), 'nama tidak perlu ada di email' );

	$id = ajukan( $andi, array( $jenis => 1 ) );
	Surat::ambil();
	Pengajuan\tolak( $id, 'Dipakai "kelas" lain & penuh' );
	$surat = Surat::ambil();
	sama( array( array( 'andi@contoh.test' ) ), array_column( $surat, 'ke' ) );
	sama( true, str_contains( isi_surat( $surat ), 'Dipakai "kelas" lain & penuh' ), 'teks biasa, bukan HTML' );
} );

tes( 'N-1 peminjam dikirimi saat tambah waktunya disetujui atau ditolak', function () {
	$pinjaman = pinjaman_milik( peminjam_beremail() );
	$id       = minta( $pinjaman );
	Surat::ambil();
	TambahWaktu\tolak( $id, 'Dipakai kelas lain' );
	$surat = Surat::ambil();
	sama( array( array( 'andi@contoh.test' ) ), array_column( $surat, 'ke' ) );
	sama( true, str_contains( isi_surat( $surat ), 'Dipakai kelas lain' ) );
	$id = minta( $pinjaman );
	Surat::ambil();
	TambahWaktu\setujui( $id, jam_form( '+2 days' ) );
	$surat = Surat::ambil();
	sama( array( array( 'andi@contoh.test' ) ), array_column( $surat, 'ke' ) );
	sama( true, str_contains( isi_surat( $surat ), \Pikat\Waktu\tampil_lengkap( Pinjaman\ambil( $pinjaman )->tenggat ) ) );
} );

tes( 'N-5 tanpa email di datanya dipakai email akunnya, dan tanpa keduanya dilewati', function () {
	dengan_akun( function () {
		$jenis = jenis_diajukan( 'Router', 3 );
		$tanpa = peminjam_baru( array( 'nama' => 'Contoh Tanpa' ) );
		$id    = ajukan( $tanpa, array( $jenis => 1 ) );
		Surat::ambil();
		Pengajuan\tolak( $id, 'Contoh' );
		sama( array( 0, 0 ), array( count( Surat::ambil() ), jumlah_log( 'email_gagal' ) ) );

		$akun = wp_insert_user( array( 'user_login' => 'contohakun', 'user_pass' => 'x', 'user_email' => 'akun@contoh.test', 'role' => 'pikat_peminjam' ) );
		Database\perbarui( 'peminjam', array( 'user_id' => $akun ), array( 'id' => $tanpa ) );
		$id = ajukan( $tanpa, array( $jenis => 1 ) );
		Surat::ambil();
		Pengajuan\tolak( $id, 'Contoh' );
		sama( array( array( 'akun@contoh.test' ) ), array_column( Surat::ambil(), 'ke' ) );
	} );
} );

tes( 'N-2 email dikirim setelah data tersimpan, dan yang batal tidak dikirimi', function () {
	$jenis = jenis_diajukan( 'Router', 3 );
	$andi  = peminjam_beremail();
	$id    = ajukan( $andi, array( $jenis => 1 ) );
	setujui( $id, array( unit_jenis( $jenis )[0] ) );
	$pinjaman = pinjaman_milik( $andi, 'Switch 01' );
	TambahWaktu\setujui( minta( $pinjaman ), jam_form( '+2 days' ) );
	$surat = Surat::ambil();
	sama( array( 3, array( false ) ), array( count( $surat ), array_values( array_unique( array_column( $surat, 'dalam_transaksi' ) ) ) ) );
	ditolak( fn() => ajukan( $andi, array( $jenis => 20 ) ), 'paling banyak' );
	ditolak( fn() => Pengajuan\tolak( $id, 'Contoh' ), 'sudah diputuskan' );
	sama( 0, count( Surat::ambil() ) );
} );

tes( 'N-2 email yang gagal atau melempar exception tidak membatalkan apa pun, dan log tidak memuat alamatnya', function () {
	$gagal = array(
		'ditolak server' => function () {
			Surat::$sampai = false;
		},
		'exception'      => function () {
			Surat::$sampai = true;
			Surat::$lempar = new \RuntimeException( 'Mailbox andi@contoh.test tidak ada' );
		},
		'error PHP'      => function () {
			Surat::$lempar = new \TypeError( 'andi@contoh.test' );
		},
	);
	$jenis = jenis_diajukan( 'Router', 5 );
	$andi  = peminjam_beremail();
	$ke    = 0;
	foreach ( $gagal as $nama => $rusak ) {
		$rusak();
		delete_transient( Email\nama_jeda() );
		$id = ajukan( $andi, array( $jenis => 1 ) );
		sama( 'menunggu', Pengajuan\ambil( $id )->status, $nama );
		sama( 'disiapkan', Pinjaman\ambil( setujui( $id, array( unit_jenis( $jenis )[ $ke++ ] ) )[0] )->status, $nama );
		sama( $ke * 2, jumlah_log( 'email_gagal' ), $nama );
	}
	$log = array_filter( isi_tabel( 'log' ), static fn( $b ) => 'email_gagal' === ( (array) $b )['aksi'] );
	$satu = (array) end( $log );
	sama( array( 'pengajuan', (string) $id, null ), array( $satu['objek'], $satu['objek_id'], $satu['data'] ) );
	sama( false, str_contains( semua_log(), '@' ) );
	sama( false, str_contains( semua_log(), 'Mailbox' ) );
} );

tes( 'Email bisa dimatikan', function () {
	atur_opsi( array( 'pikat_kirim_email' => 0 ) );
	$id = ajukan( peminjam_beremail(), array( jenis_diajukan() => 1 ) );
	Pengajuan\tolak( $id, 'Contoh' );
	sama( array( 0, 0 ), array( count( Surat::ambil() ), jumlah_log( 'email_gagal' ) ) );
} );

tes( 'Email percobaan ke email admin sendiri, dan tidak pernah bilang berhasil terkirim', function () {
	atur_opsi( array( 'pikat_kirim_email' => 0 ) );
	$hasil = kirim_form( 'pikat_email_percobaan', array() );
	sama( array( 'success', 'Email diserahkan ke server. Cek kotak masukmu.' ), array( $hasil['jenis'], $hasil['teks'] ) );
	sama( array( array( wp_get_current_user()->user_email ) ), array_column( Surat::ambil(), 'ke' ) );
	Surat::$sampai = false;
	sama( 'error', kirim_form( 'pikat_email_percobaan', array() )['jenis'] );
	Surat::$lempar = new \RuntimeException( 'rahasia@contoh.test' );
	$hasil         = kirim_form( 'pikat_email_percobaan', array() );
	sama( array( 'error', false ), array( $hasil['jenis'], str_contains( $hasil['teks'], 'rahasia' ) ) );
	$_REQUEST['_wpnonce'] = 'salah';
	sama( 403, sebagai( 'pikat_petugas', fn() => kode_penolakan( Admin\daftar_aksi()['pikat_email_percobaan'] ) ) );
	unset( $_REQUEST['_wpnonce'] );
} );

tes( 'Pengaturan email disimpan, dan halamannya menjelaskan N-4', function () {
	$semula = Opsi::$isi;
	foreach ( array( '169', '-1', 'abc', '' ) as $salah ) {
		$hasil = kirim_form( 'pikat_simpan_pengaturan', isian_pengaturan( array( 'ingatkan_jam' => $salah ) ) );
		sama( array( 'error', $semula ), array( $hasil['jenis'], Opsi::$isi ), "jarak '$salah'" );
	}
	sama( 'success', kirim_form( 'pikat_simpan_pengaturan', isian_pengaturan( array( 'kirim_email' => null, 'ingatkan_jam' => '0' ) ) )['jenis'] );
	sama( array( 0, 0 ), array( Opsi::$isi['pikat_kirim_email'], Opsi::$isi['pikat_ingatkan_jam'] ) );
	$html = isi_halaman( fn() => Admin\tampilkan_menu_dashboard() );
	foreach ( array( 'name="kirim_email"', 'name="ingatkan_jam"', 'pikat_email_percobaan', 'bisa telat', 'Status Terlambat' ) as $ada ) {
		sama( true, str_contains( $html, $ada ), $ada );
	}
} );

tes( 'Buat akun tetap berhasil walaupun plugin SMTP melempar exception', function () {
	dengan_akun( function () {
		Surat::$lempar = new \RuntimeException( 'andi@contoh.test' );
		$akun          = Akun\buat( peminjam_beremail(), 'contohandi' );
		sama( true, null !== $akun['sandi'], 'kata sandi awalnya ditampilkan ke petugas' );
		sama( 1, jumlah_log( 'email_gagal' ) );
	} );
} );

tes( 'Heartbeat hanya memberi angka Meja ke petugas', function () {
	ajukan( peminjam_beremail(), array( jenis_diajukan() => 1 ) );
	$detak = fn( array $data = array( 'pikat_meja' => 1 ) ) => apply_filters( 'heartbeat_received', array(), $data, 'front' );
	sama( array( 'pikat_meja' => 1 ), sebagai( 'pikat_petugas', $detak ) );
	sama( array(), sebagai( 'pikat_petugas', fn() => $detak( array() ) ), 'tanpa diminta' );
	foreach ( array( 'pikat_peminjam', 'pikat_penanggung_jawab', 'subscriber', '' ) as $role ) {
		sama( array(), sebagai( $role, $detak ), $role );
	}
} );

tes( 'Skrip angkanya hanya dimuat untuk petugas', function () {
	Publik\daftarkan_aset();
	sama( array( 'heartbeat' ), wp_scripts()->registered['pikat-angka']->deps );
	sama( true, in_array( 'pikat-angka', sebagai( 'pikat_petugas', fn() => Publik\skrip_sekarang() ), true ) );
	foreach ( array( 'pikat_peminjam', 'pikat_penanggung_jawab', '' ) as $role ) {
		sama( array(), sebagai( $role, fn() => Publik\skrip_sekarang() ), $role );
	}
} );
