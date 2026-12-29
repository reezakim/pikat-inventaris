<?php
/**
 * Paket C: role, akun peminjam, arsip yang dikembalikan, dan pengaturan.
 * Semua nama, email, dan akun di sini karangan.
 */

namespace Pikat\Tes;

use Pikat\Admin;
use Pikat\Akun;
use Pikat\Database;
use Pikat\Pemasangan;
use Pikat\Pengaturan;
use Pikat\Peminjam;
use Pikat\Publik;

defined( 'ABSPATH' ) || exit;

const ROLE_PIKAT = array(
	'pikat_petugas'          => array( 'pikat_kelola', 'pikat_pantau', 'read' ),
	'pikat_penanggung_jawab' => array( 'pikat_pantau', 'read' ),
	'pikat_peminjam'         => array( 'pikat_ajukan', 'read' ),
);

function kemampuan( string $role ): array {
	$punya = array_keys( array_filter( get_role( $role )->capabilities ?? array() ) );
	sort( $punya );
	return $punya;
}

/** Meniru situs yang belum punya role baru, tanpa menyentuh role yang tersimpan. */
function dengan_role_lama( callable $kerja ): void {
	$roles          = wp_roles();
	$semula         = array( $roles->roles, $roles->role_objects, $roles->role_names );
	$roles->use_db  = false;
	try {
		$roles->remove_role( 'pikat_penanggung_jawab' );
		$roles->remove_role( 'pikat_peminjam' );
		$roles->remove_cap( 'pikat_petugas', 'pikat_pantau' );
		$roles->remove_cap( 'administrator', 'pikat_pantau' );
		$kerja();
	} finally {
		list( $roles->roles, $roles->role_objects, $roles->role_names ) = $semula;
		$roles->use_db = true;
	}
}

/** Menjalankan $kerja sebagai akun sungguhan dari dengan_akun(). */
function sebagai_akun( int $user_id, callable $kerja ): mixed {
	$semula = get_current_user_id();
	wp_set_current_user( $user_id );
	try {
		return $kerja();
	} finally {
		wp_set_current_user( $semula );
	}
}

tes( 'Pembaruan dari versi 5 memasang tabel dan role baru tanpa mengubah data', function () {
	global $wpdb;
	$orang = peminjam_baru();
	pinjam( unit_baru(), array( 'peminjam_id' => $orang ) );
	$lama = array( isi_tabel( 'peminjam' ), isi_tabel( 'pinjaman' ), isi_tabel( 'unit' ) );
	$wpdb->query( $wpdb->prepare( 'DROP TABLE %i, %i', Database\tabel( 'pengajuan' ), Database\tabel( 'pengajuan_isi' ) ) );
	sama( false, Database\struktur_lengkap() );
	dengan_role_lama( function () {
		sama( null, get_role( 'pikat_peminjam' ) );
		sama( Database\VERSI, perbarui_dari( '5' ) );
		foreach ( ROLE_PIKAT as $role => $harapan ) {
			sama( $harapan, kemampuan( $role ), $role );
		}
		sama( true, get_role( 'administrator' )->has_cap( 'pikat_pantau' ) && get_role( 'administrator' )->has_cap( 'pikat_kelola' ) );
		sama( false, get_role( 'administrator' )->has_cap( 'pikat_ajukan' ), 'administrator bukan peminjam' );
	} );
	sama( true, Database\struktur_lengkap() );
	sama( $lama, array( isi_tabel( 'peminjam' ), isi_tabel( 'pinjaman' ), isi_tabel( 'unit' ) ) );
	sama( array(), Database\buat_tabel(), 'dijalankan lagi tidak mengubah apa pun' );
} );

tes( 'O-7 akun yang dibuat petugas selalu ber-role Peminjam, walaupun form-nya menyebut administrator', function () {
	dengan_akun( function ( array &$surat ) {
		$orang = peminjam_baru( array( 'nama' => 'Contoh Andi', 'email' => 'andi@contoh.test' ) );
		$hasil = sebagai( 'pikat_petugas', fn() => kirim_form( 'pikat_buat_akun', array(
			'id'       => $orang,
			'username' => 'contoh.andi',
			'role'     => 'administrator',
			'user_id'  => 1,
			'peminjam' => array( 'role' => 'administrator' ),
		) ) );
		sama( 'success', $hasil['jenis'], $hasil['teks'] );
		$akun = get_user_by( 'login', 'contoh.andi' );
		sama( array( 'pikat_peminjam' ), $akun->roles );
		sama( false, user_can( $akun, 'pikat_kelola' ) || user_can( $akun, 'pikat_pantau' ) || user_can( $akun, 'edit_posts' ) );
		sama( (string) $akun->ID, Peminjam\ambil( $orang )->user_id );
		sama( array( 'andi@contoh.test' ), array_column( $surat, 'to' ), 'tautan kata sandi dikirim ke orangnya saja' );
		sama( false, str_contains( $hasil['teks'], 'Kata sandi awal' ) );
	} );
} );

tes( 'Tanpa email, kata sandi awal tampil sekali dan tidak masuk log', function () {
	foreach ( array( array( '', true ), array( 'bela@contoh.test', false ) ) as list( $email, $sampai ) ) {
		dengan_akun( function ( array &$surat ) use ( $email, $sampai ) {
			$orang = peminjam_baru( array( 'nama' => 'Contoh Bela', 'email' => $email ) );
			$hasil = sebagai( 'pikat_petugas', fn() => kirim_form( 'pikat_buat_akun', array( 'id' => $orang, 'username' => 'contohbela' . strlen( $email ) ) ) );
			sama( 1, preg_match( '/Kata sandi awal: (\S+)/', $hasil['teks'], $sandi ), $hasil['teks'] );
			$akun = get_user_by( 'login', 'contohbela' . strlen( $email ) );
			sama( true, wp_check_password( $sandi[1], $akun->user_pass, $akun->ID ), 'kata sandinya bisa dipakai' );
			sama( $sampai ? 0 : 1, count( $surat ) );
			sama( false, str_contains( wp_json_encode( isi_tabel( 'log' ) ), $sandi[1] ) );
		}, $sampai );
		$GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( 'TRUNCATE TABLE %i', Database\tabel( 'peminjam' ) ) );
	}
} );

tes( 'O-7 email atau nama pengguna milik akun lain ditolak, bukan dihubungkan', function () {
	dengan_akun( function () {
		$bos   = wp_insert_user( array( 'user_login' => 'contohbos', 'user_pass' => 'x', 'user_email' => 'bos@contoh.test', 'role' => 'administrator' ) );
		$sandi = get_userdata( $bos )->user_pass;
		$orang = peminjam_baru( array( 'nama' => 'Contoh Andi', 'email' => 'bos@contoh.test' ) );
		ditolak( fn() => Akun\buat( $orang, 'contoh.andi' ), 'Email' );
		Peminjam\ubah( $orang, isian_peminjam( array( 'nama' => 'Contoh Andi' ) ) );
		ditolak( fn() => Akun\buat( $orang, 'contohbos' ), 'sudah dipakai' );
		ditolak( fn() => Akun\buat( $orang, '' ), 'wajib diisi' );
		ditolak( fn() => Akun\buat( $orang, 'andi<b>' ), 'huruf kecil' );
		sama( null, Peminjam\ambil( $orang )->user_id );
		sama( false, get_user_by( 'login', 'contoh.andi' ), 'tidak ada akun yang tersisa' );
		sama( array( array( 'administrator' ), $sandi ), array( get_userdata( $bos )->roles, get_userdata( $bos )->user_pass ), 'akun administrator utuh' );

		Akun\buat( $orang, 'contoh.andi' );
		ditolak( fn() => Akun\buat( $orang, 'contoh.andi2' ), 'sudah punya akun' );
		sama( false, get_user_by( 'login', 'contoh.andi2' ) );
	} );
} );

tes( 'O-7 menghubungkan akun yang sudah ada hanya untuk yang boleh mengubah akun', function () {
	dengan_akun( function () {
		$akun  = wp_insert_user( array( 'user_login' => 'contohlama', 'user_pass' => 'x', 'user_email' => 'lama@contoh.test', 'role' => 'subscriber' ) );
		$orang = peminjam_baru( array( 'nama' => 'Contoh Lama' ) );
		$_REQUEST['_wpnonce'] = 'salah';
		sama( 403, sebagai( 'pikat_petugas', fn() => kode_penolakan( Admin\daftar_aksi()['pikat_hubungkan_akun'] ) ) );
		unset( $_REQUEST['_wpnonce'] );
		sama( false, str_contains( sebagai( 'pikat_petugas', fn() => halaman_peminjam_satu( $orang ) ), 'pikat_hubungkan_akun' ) );
		sama( true, str_contains( halaman_peminjam_satu( $orang ), 'pikat_hubungkan_akun' ) );

		ditolak( fn() => Akun\hubungkan( $orang, 'entah' ), 'tidak ditemukan' );
		sama( 'success', kirim_form( 'pikat_hubungkan_akun', array( 'id' => $orang, 'akun' => 'lama@contoh.test' ) )['jenis'] );
		sama( (string) $akun, Peminjam\ambil( $orang )->user_id );
		sama( true, user_can( $akun, 'pikat_ajukan' ) );
		sama( true, in_array( 'subscriber', get_userdata( $akun )->roles, true ), 'role lamanya tetap' );
		$lain = peminjam_baru( array( 'nama' => 'Contoh Kedua' ) );
		ditolak( fn() => Akun\hubungkan( $lain, 'contohlama' ), 'sudah dipakai' );
	} );
} );

function halaman_peminjam_satu( int $id ): string {
	return isi_halaman( fn() => Admin\tampilkan_peminjam( $id ) );
}

tes( 'O-8 akun yang dihapus hanya melepas hubungannya', function () {
	dengan_akun( function () {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$orang = peminjam_baru( array( 'nama' => 'Contoh Andi' ) );
		$akun  = Akun\buat( $orang, 'contoh.andi' )['user_id'];
		pinjam( unit_baru(), array( 'peminjam_id' => $orang ) );
		$lama = Peminjam\ambil( $orang );
		// Alat tesnya mengganti prefix, jadi tabel media aslinya ikut dialihkan.
		dengan_media( fn() => wp_delete_user( $akun ) );
		$baru = Peminjam\ambil( $orang );
		sama( null, $baru->user_id );
		unset( $lama->user_id, $baru->user_id );
		sama( (array) $lama, (array) $baru );
		sama( 1, count( Peminjam\riwayat( $orang ) ) );
	} );
} );

tes( 'H-5 peminjam dialihkan dari dashboard, tapi admin-post dan admin-ajax tidak', function () {
	foreach ( array(
		array( 'pikat_peminjam', 'index.php', false, true ),
		array( 'pikat_peminjam', 'profile.php', false, true ),
		array( 'pikat_peminjam', 'admin-post.php', false, false ),
		array( 'pikat_peminjam', 'admin-ajax.php', true, false ),
		array( 'pikat_petugas', 'index.php', false, false ),
		array( 'pikat_penanggung_jawab', 'index.php', false, false ),
		array( 'administrator', 'index.php', false, false ),
		array( 'subscriber', 'index.php', false, false ),
	) as list( $role, $berkas, $ajax, $harapan ) ) {
		$semula             = $GLOBALS['pagenow'] ?? '';
		$GLOBALS['pagenow'] = $berkas;
		try {
			sama( $harapan, sebagai( $role, fn() => Akun\harus_dialihkan( $ajax ) ), "$role di $berkas" );
		} finally {
			$GLOBALS['pagenow'] = $semula;
		}
	}
	// Halaman yang memang tertutup baginya ditolak WordPress sebelum admin_init sempat jalan.
	foreach ( array( 'admin_init', 'admin_page_access_denied' ) as $hook ) {
		sama( true, false !== has_action( $hook, 'Pikat\\Akun\\alihkan_dari_dashboard' ), $hook );
	}
	sama( false, sebagai( 'pikat_peminjam', fn() => Akun\bilah_admin( true ) ) );
	sama( true, sebagai( 'pikat_petugas', fn() => Akun\bilah_admin( true ) ) );
} );

tes( 'O-10 peminjam di arsip bisa dikembalikan, dan identitasnya mengarah ke dia', function () {
	$id = peminjam_baru( array( 'nama' => 'Contoh Arsip', 'identitas' => 'NIM-7', 'kelompok' => 'TI-1A' ) );
	Peminjam\arsipkan( $id );
	ditolak( fn() => peminjam_baru( array( 'nama' => 'Contoh Baru', 'identitas' => 'NIM-7' ) ), 'Contoh Arsip (TI-1A) di Arsip' );
	$_GET = array( 'tampil' => 'tambah' );
	$hasil = kirim_form( 'pikat_simpan_peminjam', array( 'peminjam' => isian_peminjam( array( 'nama' => 'Contoh Baru', 'identitas' => 'NIM-7' ) ) ) );
	$_GET = array();
	sama( 'error', $hasil['jenis'] );
	$tautan = isi_halaman( fn() => Admin\tautan_pemilik_identitas( 'NIM-7', 0 ) );
	sama( true, str_contains( html_entity_decode( $tautan ), 'tampil=lihat&id=' . $id ), $tautan );
	sama( '', isi_halaman( fn() => Admin\tautan_pemilik_identitas( 'NIM-7', $id ) ), 'bukan untuk orangnya sendiri' );

	sama( true, str_contains( halaman_peminjam_satu( $id ), 'Kembalikan dari arsip' ) );
	sama( 'success', kirim_form( 'pikat_pulihkan_peminjam', array( 'id' => $id ) )['jenis'] );
	sama( null, Peminjam\ambil( $id )->diarsipkan_pada );
	pinjam( unit_baru(), array( 'peminjam_id' => $id ) );
	ditolak( fn() => Peminjam\pulihkan( $id ), 'tidak sedang diarsipkan' );
	ditolak( fn() => peminjam_baru( array( 'nama' => 'Contoh Baru', 'identitas' => 'NIM-7' ) ), 'dipakai Contoh Arsip' );
} );

tes( 'Golongan peminjam disimpan, dan tidak kembali ke Anggota diam-diam', function () {
	$id = peminjam_baru();
	sama( 'anggota', Peminjam\ambil( $id )->golongan );
	kirim_form( 'pikat_simpan_peminjam', array( 'id' => $id, 'peminjam' => isian_peminjam() + array( 'golongan' => 'khusus' ) ) );
	sama( 'khusus', Peminjam\ambil( $id )->golongan );
	Peminjam\ubah( $id, isian_peminjam( array( 'kelompok' => 'TI' ) ) );
	sama( 'khusus', Peminjam\ambil( $id )->golongan, 'isian tanpa golongan' );
	ditolak( fn() => Peminjam\ubah( $id, isian_peminjam( array( 'golongan' => 'raja' ) ) ), 'golongan' );
	sama( true, str_contains( halaman_peminjam_satu( $id ), 'Khusus' ) );
} );

tes( 'Pengaturan batas per jenis hanya untuk admin, bawaannya 5', function () {
	$nilai = false;
	$baca  = static function ( $semula, $opsi, $bawaan ) use ( &$nilai ) {
		return false === $nilai ? $bawaan : $nilai;
	};
	$tulis = static function ( $baru, $lama ) use ( &$nilai ) {
		$nilai = $baru;
		return $lama;
	};
	add_filter( 'pre_option_' . Pengaturan\OPSI_BATAS, $baca, 10, 3 );
	add_filter( 'pre_update_option_' . Pengaturan\OPSI_BATAS, $tulis, 10, 2 );
	try {
		sama( 5, Pengaturan\batas_per_jenis() );
		sama( 'success', kirim_form( 'pikat_simpan_pengaturan', array( 'batas_per_jenis' => '3' ) )['jenis'] );
		sama( 3, Pengaturan\batas_per_jenis() );
		foreach ( array( '0', '-2', 'banyak', '', '100000' ) as $salah ) {
			sama( 'error', kirim_form( 'pikat_simpan_pengaturan', array( 'batas_per_jenis' => $salah ) )['jenis'], $salah );
		}
		sama( 3, Pengaturan\batas_per_jenis() );
		$_REQUEST['_wpnonce'] = 'salah';
		sama( 403, sebagai( 'pikat_petugas', fn() => kode_penolakan( Admin\daftar_aksi()['pikat_simpan_pengaturan'] ) ) );
		unset( $_REQUEST['_wpnonce'] );
		sama( true, str_contains( isi_halaman( fn() => Admin\tampilkan_menu_dashboard() ), 'batas_per_jenis' ) );
		sama( false, str_contains( sebagai( 'pikat_petugas', fn() => isi_halaman( fn() => Admin\tampilkan_menu_dashboard() ) ), 'batas_per_jenis' ) );
	} finally {
		remove_filter( 'pre_option_' . Pengaturan\OPSI_BATAS, $baca, 10 );
		remove_filter( 'pre_update_option_' . Pengaturan\OPSI_BATAS, $tulis, 10 );
	}
} );

tes( 'Setiap role mendarat di bagiannya, dan bagian orang lain ditolak', function () {
	$menu = array(
		'pikat_petugas'          => SEMUA_BAGIAN,
		'pikat_penanggung_jawab' => array( 'pantau', 'pantau-barang' ),
		'pikat_peminjam'         => array( 'katalog', 'pinjaman-saya' ),
	);
	foreach ( $menu as $role => $milik ) {
		sama( $milik, sebagai( $role, fn() => array_keys( Publik\menu_orang() ) ), $role );
		sama( $milik[0], sebagai( $role, fn() => Publik\bagian_sekarang() ), "$role mendarat" );
		foreach ( array_keys( Publik\daftar_bagian() ) as $bagian ) {
			$boleh = in_array( $bagian, $milik, true ) || ( 'pikat_petugas' === $role && str_starts_with( $bagian, 'pantau' ) );
			sama( $boleh ? 'boleh' : 'ditolak', sebagai( $role, fn() => Publik\keadaan( $bagian ) ), "$role di $bagian" );
		}
	}
	// Alamat masuknya tidak menyebut bagian, supaya tiap orang mendarat di tempatnya sendiri.
	$form = sebagai( '', fn() => buka_situs() );
	sama( 0, preg_match( '/name="redirect_to" value="[^"]*bagian=/', $form ) );
	$html = sebagai( 'pikat_peminjam', fn() => buka_situs( array( 'bagian' => 'peminjam' ) ) );
	sama( true, str_contains( $html, 'tidak punya izin' ) && str_contains( $html, 'bagian=katalog' ), 'diberi jalan ke bagiannya' );
} );

tes( 'H-6 HTML Penanggung jawab tidak memuat data yang dilarang, dan tanpa tombol', function () {
	$orang = peminjam_baru( array( 'nama' => 'Contoh Andi', 'identitas' => 'NIM-RAHASIA', 'whatsapp' => '081234567890', 'email' => 'andi@contoh.test', 'catatan' => 'Catatan orang' ) );
	$unit  = unit_baru( 'RTR-01' );
	$id    = pinjam( $unit, array( 'peminjam_id' => $orang, 'keperluan' => 'Keperluan pribadi' ) );
	\Pikat\TindakLanjut\tambah( $id, 'telepon', 'Hasil rahasia', '' );
	pinjaman_telat( array( 'peminjam_id' => $orang ), 'RTR-02' );
	foreach ( array(
		array( 'bagian' => 'pantau' ),
		array( 'bagian' => 'pantau', 'cari' => 'andi' ),
		array( 'bagian' => 'pantau', 'saring' => 'terlambat' ),
		array( 'bagian' => 'pantau', 'tampil' => 'detail', 'id' => $id ),
		array( 'bagian' => 'pantau-barang' ),
		array( 'bagian' => 'pantau-barang', 'id' => 1 ),
	) as $alamat ) {
		$html = sebagai( 'pikat_penanggung_jawab', fn() => buka_situs( $alamat ) );
		$soal = wp_json_encode( $alamat );
		sama( 0, preg_match( '/81234567890|andi@contoh|NIM-RAHASIA|Hasil rahasia|Catatan orang|Keperluan pribadi|Dihubungi|method="post"|admin-post/', $html ), $soal );
		sama( 0, preg_match( '/bagian=(meja|barang|peminjam|tempat)\b/', $html ), 'tautan ke halaman petugas di ' . $soal );
	}
	$html = sebagai( 'pikat_penanggung_jawab', fn() => buka_situs() );
	foreach ( array( 'Contoh Andi', 'RTR-01', 'RTR-02', 'Terlambat', 'Kembali' ) as $teks ) {
		sama( true, str_contains( $html, $teks ), $teks );
	}
	sama( true, str_contains( sebagai( 'pikat_penanggung_jawab', fn() => buka_situs( array( 'bagian' => 'pantau-barang', 'id' => 1 ) ) ), 'RTR-01' ) );
} );
