<?php
/**
 * P58 bagian 1: mendaftar sendiri lewat tautan berkode, dan apa yang bisa dilakukan
 * sebelum diterima petugas. Semua nama, nomor, dan akun di sini karangan.
 */

namespace Pikat\Tes;

use Pikat\Admin;
use Pikat\Akun;
use Pikat\Database;
use Pikat\Peminjam;
use Pikat\Pendaftaran;
use Pikat\Pengajuan;
use Pikat\Pengaturan;
use Pikat\Publik;

defined( 'ABSPATH' ) || exit;

const TAUTAN_MATI = 'Tautan pendaftaran ini tidak berlaku. Minta tautan terbaru ke petugas.';

function nyalakan_pendaftaran( string $kode = 'abcde23456' ): string {
	atur_opsi( array( 'pikat_pendaftaran' => 1, Pendaftaran\OPSI_KODE => $kode ) );
	return $kode;
}

/** Isian form Daftar seperti yang diketik orangnya, belum ber-slash. */
function isian_daftar( array $ganti = array() ): array {
	return array_merge(
		array(
			'nama'       => 'Contoh Dewi',
			'identitas'  => 'NIM-D1',
			'kelompok'   => 'TI-1A',
			'whatsapp'   => '0812 0000 0001',
			'email'      => '',
			'username'   => 'contoh.dewi',
			'sandi'      => 'rahasia-123',
			'sandi_lagi' => $ganti['sandi'] ?? 'rahasia-123',
		),
		$ganti
	);
}

/** Langsung lewat aturannya, tanpa form. @return int ID akun. */
function daftarkan( array $ganti = array() ): int {
	return sebagai( '', fn() => Pendaftaran\daftar( isian_daftar( $ganti ) ) );
}

/**
 * Mengirim form Daftar sebagai pengunjung yang belum masuk.
 *
 * @return array{tujuan: string, masuk: int, html: string, titipan: int} masuk adalah ID akun yang dibuatkan login.
 */
function kirim_daftar( array $isian, string $kode, ?string $nonce = null, array $luar = array() ): array {
	$hasil   = array( 'tujuan' => '', 'masuk' => 0, 'html' => '', 'titipan' => 0 );
	$semula  = array( $_GET, $_POST, $_SERVER['REQUEST_METHOD'] ?? null );
	$masuk   = static function ( $kuki, $habis, $sampai, $user_id ) use ( &$hasil ): void {
		$hasil['masuk'] = (int) $user_id;
	};
	$alihkan = static function ( string $tujuan ): never {
		throw new Dialihkan( $tujuan );
	};
	$titipan = static function ( $nilai ) use ( &$hasil ) {
		++$hasil['titipan'];
		return $nilai;
	};
	add_filter( 'send_auth_cookies', '__return_false' );
	add_action( 'set_logged_in_cookie', $masuk, 10, 4 );
	add_filter( 'wp_redirect', $alihkan, 0 );
	add_filter( 'pre_set_transient_pikat_pesan_0', $titipan );
	try {
		sebagai( '', function () use ( $isian, $kode, $nonce, $luar, &$hasil ): void {
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$_GET                      = array( 'bagian' => 'daftar', 'kode' => $kode );
			$_POST                     = wp_slash( array( 'daftar' => $isian, '_wpnonce' => $nonce ?? wp_create_nonce( 'pikat_daftar' ) ) + $luar );
			try {
				Publik\terima_kiriman_daftar();
			} catch ( Dialihkan $e ) {
				$hasil['tujuan'] = $e->getMessage();
				return;
			}
			$hasil['html'] = isi_halaman( fn() => Publik\tampilkan_situs() );
		} );
	} finally {
		Publik\kiriman_gagal( array() );
		list( $_GET, $_POST, $metode ) = $semula;
		if ( null === $metode ) {
			unset( $_SERVER['REQUEST_METHOD'] );
		} else {
			$_SERVER['REQUEST_METHOD'] = $metode;
		}
		remove_filter( 'send_auth_cookies', '__return_false' );
		remove_action( 'set_logged_in_cookie', $masuk, 10 );
		remove_filter( 'wp_redirect', $alihkan, 0 );
		remove_filter( 'pre_set_transient_pikat_pesan_0', $titipan );
	}
	return $hasil;
}

function halaman_daftar( mixed $kode ): string {
	return sebagai( '', fn() => buka_situs( array( 'bagian' => 'daftar', 'kode' => $kode ) ) );
}

function jumlah_akun(): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $wpdb->users ) );
}

tes( 'P-1 pembaruan dari versi 8: pendaftaran mati, form tertutup, data lama utuh', function () {
	global $wpdb;
	$orang = peminjam_baru( array( 'nama' => 'Contoh Andi', 'identitas' => 'NIM-A' ) );
	pinjam( unit_baru(), array( 'peminjam_id' => $orang ) );
	$semua = fn() => array_map( __NAMESPACE__ . '\\isi_tabel', array( 'peminjam', 'pinjaman', 'unit', 'jenis', 'log' ) );
	$lama  = $semua();
	$wpdb->query( $wpdb->prepare( 'DROP TABLE %i', Database\tabel( 'pendaftaran' ) ) );
	sama( Database\VERSI, perbarui_dari( '8' ) );
	sama( true, Database\struktur_lengkap() );
	sama( array(), Database\buat_tabel(), 'dijalankan lagi tidak mengubah apa pun' );
	sama( $lama, $semua() );
	sama( 0, Pengaturan\BAWAAN['pikat_pendaftaran'] );
	sama( false, Pendaftaran\kode_sah( '' ) );
	$html = halaman_daftar( '' );
	sama( array( true, false ), array( str_contains( $html, TAUTAN_MATI ), str_contains( $html, '<form' ) ) );
	sama( false, str_contains( sebagai( '', fn() => buka_situs() ), 'Belum punya akun?' ) );
} );

tes( 'P-1 P-2 admin menyalakan pendaftaran, kodenya dibuat sekali, dan kode lama mati setelah diganti', function () {
	$atur = fn( ?string $nyala ) => kirim_form( 'pikat_simpan_pengaturan', isian_pengaturan( array( 'pendaftaran' => $nyala ) ) )['jenis'];
	sama( 'success', $atur( null ) );
	sama( '', Pendaftaran\kode(), 'belum dibuat selama mati' );
	ditolak( fn() => Pendaftaran\ganti_kode(), 'sedang mati' );
	sama( 'success', $atur( '1' ) );
	$kode = Pendaftaran\kode();
	sama( 1, preg_match( '/^[a-zA-Z2-9]{10}$/', $kode ), $kode );
	sama( 0, preg_match( '/[0O1Il]/', $kode ) );
	sama( true, Pendaftaran\kode_sah( $kode ) );
	sama( array( false, false, false ), array_map( 'Pikat\\Pendaftaran\\kode_sah', array( '', $kode . 'x', strtoupper( $kode ) . '-' ) ) );
	sama( true, str_contains( sebagai( '', fn() => buka_situs() ), 'Belum punya akun? Minta tautan pendaftaran ke petugas.' ) );
	$atur( null );
	sama( array( $kode, false ), array( Pendaftaran\kode(), Pendaftaran\kode_sah( $kode ) ), 'mati, kodenya disimpan' );
	$atur( '1' );
	sama( $kode, Pendaftaran\kode(), 'dinyalakan lagi, tautannya masih sama' );

	$baru = Pendaftaran\ganti_kode();
	sama( array( true, false ), array( Pendaftaran\kode_sah( $baru ), Pendaftaran\kode_sah( $kode ) ) );
	sama( true, str_contains( halaman_daftar( $kode ), TAUTAN_MATI ), 'tautan lama' );
	sama( true, str_contains( halaman_daftar( $baru ), 'daftar[nama]' ), 'tautan baru' );
	sama( 2, count( array_keys( array_column( isi_tabel( 'log' ), 'aksi' ), 'ganti_kode_daftar', true ) ) );
	sama( false, str_contains( semua_log(), $baru ) || str_contains( semua_log(), $kode ), 'kode tidak masuk log' );
} );

tes( 'P-3 kode salah dijawab sama persis, apa pun isiannya', function () {
	dengan_akun( function () {
		$kode = nyalakan_pendaftaran();
		peminjam_baru( array( 'nama' => 'Contoh Andi', 'identitas' => 'NIM-A' ) );
		wp_insert_user( array( 'user_login' => 'sudah.ada', 'user_pass' => 'x', 'role' => 'subscriber' ) );
		$akun = jumlah_akun();
		$html = array(
			halaman_daftar( 'salah' ),
			halaman_daftar( '' ),
			halaman_daftar( array( $kode ) ),
			kirim_daftar( isian_daftar( array( 'username' => 'sudah.ada' ) ), 'salah' )['html'],
			kirim_daftar( isian_daftar( array( 'username' => 'belum.ada' ) ), 'salah' )['html'],
			kirim_daftar( isian_daftar( array( 'identitas' => 'NIM-A' ) ), '' )['html'],
			kirim_daftar( array(), 'salah', 'basi' )['html'],
		);
		atur_opsi( array( 'pikat_pendaftaran' => 0 ) );
		$html[] = halaman_daftar( $kode );
		$html[] = kirim_daftar( isian_daftar(), $kode )['html'];
		sama( array( $html[0] ), array_values( array_unique( $html ) ) );
		sama( array( true, false ), array( str_contains( $html[0], TAUTAN_MATI ), str_contains( $html[0], '<form' ) ) );
		sama( array( $akun, 0 ), array( jumlah_akun(), jumlah_baris( 'pendaftaran' ) ) );
	} );
} );

tes( 'Pendaftar langsung masuk dan mendarat di Barang, tanpa menjadi peminjam', function () {
	dengan_akun( function () {
		$kode  = nyalakan_pendaftaran();
		$hasil = kirim_daftar( isian_daftar( array( 'email' => 'dewi@contoh.test' ) ), $kode );
		$akun  = get_user_by( 'login', 'contoh.dewi' );
		sama( array( Admin\alamat( 'katalog' ), $akun->ID ), array( $hasil['tujuan'], $hasil['masuk'] ) );
		$baris = Pendaftaran\milik( $akun->ID );
		sama(
			array( 'Contoh Dewi', 'NIM-D1', 'TI-1A', '6281200000001', 'dewi@contoh.test', 'menunggu', null, null ),
			array( $baris->nama, $baris->identitas, $baris->kelompok, $baris->whatsapp, $baris->email, $baris->status, $baris->alasan, $baris->diputus_pada )
		);
		sama( array( '', 'Contoh Dewi' ), array( $akun->user_email, $akun->display_name ), 'emailnya belum terbukti, jadi belum dipasang' );
		sama( 0, jumlah_baris( 'peminjam' ) );
		sama( 1, Pendaftaran\jumlah_menunggu() );
		sama( array( 'user_id' => $akun->ID ), data_log( 'daftar' ) );
		sama( 0, preg_match( '/Dewi|NIM-D1|812000|contoh\.test|rahasia/i', semua_log() ), 'log hanya berisi ID' );
	} );
} );

tes( 'P-4 role dan golongan yang diselipkan ke form tidak berpengaruh', function () {
	dengan_akun( function () {
		$kode = nyalakan_pendaftaran();
		$jahat = array( 'role' => 'administrator', 'golongan' => 'khusus', 'status' => 'diterima', 'user_id' => 1 );
		kirim_daftar( isian_daftar( $jahat ), $kode, null, $jahat );
		$akun = get_user_by( 'login', 'contoh.dewi' );
		sama( array( 'pikat_peminjam' ), $akun->roles );
		sama( false, user_can( $akun, 'pikat_kelola' ) || user_can( $akun, 'pikat_pantau' ) || user_can( $akun, 'edit_posts' ) );
		sama( 'menunggu', Pendaftaran\milik( $akun->ID )->status );
		sama( false, isset( Pendaftaran\milik( $akun->ID )->golongan ) );
	} );
} );

tes( 'Isian yang salah ditolak tanpa menyisakan akun, isiannya kembali tanpa kata sandi', function () {
	dengan_akun( function () {
		$kode = nyalakan_pendaftaran();
		wp_insert_user( array( 'user_login' => 'sudah.ada', 'user_pass' => 'x', 'role' => 'subscriber' ) );
		$akun  = jumlah_akun();
		$salah = array(
			array( array( 'nama' => ' ' ), 'Nama wajib diisi' ),
			array( array( 'identitas' => '' ), 'wajib diisi' ),
			array( array( 'kelompok' => '' ), 'wajib diisi' ),
			array( array( 'whatsapp' => '' ), 'wajib diisi' ),
			array( array( 'whatsapp' => '-' ), 'wajib diisi' ),
			array( array( 'whatsapp' => 'abc' ), 'tidak dikenali' ),
			array( array( 'email' => 'bukan email' ), 'Email tidak dikenali' ),
			array( array( 'username' => '' ), 'wajib diisi' ),
			array( array( 'username' => 'a<b' ), 'huruf kecil' ),
			array( array( 'username' => 'Sudah.Ada' ), 'sudah dipakai' ),
			array( array( 'sandi' => '' ), 'Kata sandi wajib diisi' ),
			array( array( 'sandi' => 'pendek1' ), 'minimal 8 karakter' ),
			// Slash dari WordPress tidak boleh ikut dihitung.
			array( array( 'sandi' => "a'b'c'd" ), 'minimal 8 karakter' ),
			array( array( 'sandi' => str_repeat( 'x', 201 ) ), 'paling panjang' ),
			array( array( 'sandi_lagi' => 'lain-sekali' ), 'tidak sama' ),
			array( array( 'sandi' => 'CONTOH.dewi' ), 'nama pengguna' ),
			array( array( 'sandi' => 'nim-d1-panjang', 'identitas' => 'NIM-D1-PANJANG' ), 'identitas' ),
			array( array( 'sandi' => array( 'rahasia-123' ) ), 'Kata sandi wajib diisi' ),
		);
		foreach ( $salah as list( $ganti, $pesan ) ) {
			$hasil = kirim_daftar( isian_daftar( $ganti ), $kode );
			$soal  = (string) wp_json_encode( $ganti );
			sama( array( '', 0 ), array( $hasil['tujuan'], $hasil['masuk'] ), $soal );
			sama( true, str_contains( $hasil['html'], $pesan ), $soal . ' memuat ' . $pesan );
			sama( true, str_contains( $hasil['html'], 'role="alert"' ), $soal );
			if ( ! isset( $ganti['kelompok'] ) ) {
				sama( true, str_contains( $hasil['html'], 'value="TI-1A"' ), $soal . ' isian lain kembali' );
			}
			$sandi = isian_daftar( $ganti )['sandi'];
			sama( 0, preg_match( '/type="password"[^>]*value=/', $hasil['html'] ), $soal );
			sama( false, is_string( $sandi ) && '' !== $sandi && ! isset( $ganti['identitas'] ) && 'CONTOH.dewi' !== $sandi && str_contains( html_entity_decode( $hasil['html'], ENT_QUOTES ), $sandi ), $soal . ' kata sandi tampil lagi' );
			sama( 0, $hasil['titipan'], 'tidak pernah dititipkan di database, karena semua pengunjung ber-ID 0' );
		}
		sama( array( $akun, 0 ), array( jumlah_akun(), jumlah_baris( 'pendaftaran' ) ) );
		sama( false, str_contains( halaman_daftar( $kode ), 'TI-1A' ), 'pengunjung berikutnya melihat form kosong' );
	} );
} );

tes( 'Nonce yang basi menampilkan formnya lagi beserta isiannya', function () {
	dengan_akun( function () {
		$kode  = nyalakan_pendaftaran();
		$akun  = jumlah_akun();
		$hasil = kirim_daftar( isian_daftar(), $kode, 'basi' );
		sama( '', $hasil['tujuan'] );
		sama( true, str_contains( $hasil['html'], 'terlalu lama' ) && str_contains( $hasil['html'], 'value="Contoh Dewi"' ) );
		sama( false, str_contains( $hasil['html'], 'rahasia-123' ) );
		sama( $akun, jumlah_akun() );
	} );
} );

tes( 'P-6 identitas dan email milik orang lain dijawab seperti pendaftaran biasa', function () {
	dengan_akun( function () {
		$kode = nyalakan_pendaftaran();
		$andi = peminjam_baru( array( 'nama' => 'Contoh Andi', 'identitas' => 'NIM-A', 'email' => 'andi@contoh.test' ) );
		Akun\buat( $andi, 'contoh.andi' );
		$arsip = peminjam_baru( array( 'nama' => 'Contoh Arsip', 'identitas' => 'NIM-Z' ) );
		Peminjam\arsipkan( $arsip );
		$lama  = isi_tabel( 'peminjam' );
		$biasa = kirim_daftar( isian_daftar(), $kode );
		foreach ( array(
			array( 'identitas' => 'NIM-A', 'nama' => 'Contoh Andi' ),
			array( 'identitas' => 'NIM-Z' ),
			array( 'identitas' => 'NIM-D1' ),
			array( 'identitas' => 'NIM-LAIN', 'email' => 'andi@contoh.test' ),
		) as $ke => $ganti ) {
			$hasil = kirim_daftar( isian_daftar( $ganti + array( 'username' => 'orang' . $ke ) ), $kode );
			sama( array( $biasa['tujuan'], $biasa['html'] ), array( $hasil['tujuan'], $hasil['html'] ), (string) wp_json_encode( $ganti ) );
			$html = sebagai_akun( $hasil['masuk'], fn() => buka_situs( array( 'bagian' => 'pinjaman-saya' ) ) );
			sama( 0, preg_match( '/sudah dipakai|Contoh Arsip|orang lain/i', $html ) );
		}
		sama( $lama, isi_tabel( 'peminjam' ) );
	} );
} );

tes( 'Sebelum diterima: katalog tampil, tapi tidak ada satu pun jalan untuk mengajukan', function () {
	dengan_akun( function () {
		nyalakan_pendaftaran();
		$semua  = jenis_diajukan();
		$khusus = jenis_diajukan( 'Laptop', 1, array( 'izin' => 'khusus' ) );
		$akun   = daftarkan();
		$buka   = fn( array $alamat ) => sebagai_akun( $akun, fn() => buka_situs( $alamat ) );
		$html   = $buka( array( 'bagian' => 'katalog' ) );
		sama( array( true, false ), array( str_contains( $html, 'Router' ), str_contains( $html, 'Laptop' ) ), 'seperti golongan Anggota' );
		sama( true, str_contains( $html, 'Pendaftaranmu menunggu petugas. Kamu sudah bisa melihat barang, tapi belum bisa mengajukan.' ) );
		sama( 0, preg_match( '/pilih%5B|pilih\[|Pinjam Router/', $html ), 'tanpa tombol Pinjam' );
		$html = $buka( array( 'bagian' => 'katalog', 'tampil' => 'ajukan', 'pilih' => array( $semua => 1 ) ) );
		sama( false, str_contains( $html, 'pikat_ajukan' ), 'form pengajuan tidak terbuka' );
		sama( true, str_contains( $buka( array( 'bagian' => 'pinjaman-saya' ) ), 'menunggu' ) );

		$unit = unit_baru( 'RTR-99' );
		$id   = pinjam( $unit );
		sebagai_akun( $akun, function () use ( $semua, $id ) {
			sama( null, Akun\peminjam_sekarang() );
			$hasil = kirim_form( 'pikat_ajukan', isian_ajukan( array( $semua => 1 ) ) );
			sama( array( 'error', true ), array( $hasil['jenis'], str_contains( $hasil['teks'], 'Pendaftaranmu menunggu petugas' ) ), $hasil['teks'] );
			sama( 'error', kirim_form( 'pikat_minta_waktu', array( 'id' => $id, 'tenggat' => jam_form( '+5 days' ), 'alasan' => 'x' ) )['jenis'] );
			sama( 'error', kirim_form( 'pikat_batalkan_pengajuan', array( 'id' => 1 ) )['jenis'] );
		} );
		sama( array( 0, 0 ), array( jumlah_baris( 'pengajuan' ), jumlah_baris( 'tambah_waktu' ) ) );
	} );
} );

tes( 'P-5 yang belum diterima tidak muncul di Serahkan, daftar Peminjam, atau peringatan nama kembar', function () {
	dengan_akun( function () {
		nyalakan_pendaftaran();
		daftarkan( array( 'nama' => 'Contoh Belum Diterima', 'identitas' => 'NIM-BELUM' ) );
		unit_baru();
		foreach ( array( array( 'bagian' => 'peminjam' ), array( 'bagian' => 'peminjam', 'cari' => 'Belum' ), array( 'bagian' => 'meja', 'tampil' => 'serahkan' ), array( 'bagian' => 'meja' ) ) as $alamat ) {
			sama( 0, preg_match( '/Belum Diterima|NIM-BELUM/', buka_situs( $alamat ) ), (string) wp_json_encode( $alamat ) );
		}
		// Petugas bisa mencatat pemilik aslinya, tanpa terhalang pendaftaran siapa pun.
		$id = peminjam_baru( array( 'nama' => 'Contoh Belum Diterima', 'identitas' => 'NIM-BELUM' ) );
		sama( 'NIM-BELUM', Peminjam\ambil( $id )->identitas );
	} );
} );

tes( 'Kata sandi bertanda petik dan garis miring bisa dipakai masuk seperti di wp-login.php', function () {
	dengan_akun( function () {
		$kode = nyalakan_pendaftaran();
		foreach ( array( "O'Reilly\\12", ' spasi di ujung ', 'kutip"ganda"', 'päßwörd-é' ) as $ke => $sandi ) {
			$nama = 'contoh.sandi' . $ke;
			sama( true, 0 < kirim_daftar( isian_daftar( array( 'username' => $nama, 'sandi' => $sandi ) ), $kode )['masuk'], $sandi );
			// wp_signon() memakai $_POST['pwd'] apa adanya, yaitu yang masih ber-slash.
			sama( $nama, wp_authenticate( $nama, wp_slash( $sandi ) )->user_login ?? '', $sandi );
			sama( true, is_wp_error( wp_authenticate( $nama, wp_slash( $sandi . 'x' ) ) ) );
		}
	} );
} );

tes( 'P-9 lebih dari 200 yang menunggu menutup form', function () {
	dengan_akun( function () {
		$kode = nyalakan_pendaftaran();
		for ( $i = 1; $i <= 199; $i++ ) {
			Database\sisip( 'pendaftaran', array( 'user_id' => 9000 + $i, 'nama' => 'Contoh', 'identitas' => 'X' . $i, 'kelompok' => 'TI', 'whatsapp' => '6281200000001', 'status' => 'menunggu', 'dibuat_pada' => jam_utc( '-1 hour' ) ) );
		}
		$akun = kirim_daftar( isian_daftar(), $kode )['masuk'];
		sama( true, $akun > 0, 'yang ke-200 masih diterima' );
		$html = halaman_daftar( $kode );
		sama( array( true, false ), array( str_contains( $html, 'ditutup sementara' ), str_contains( $html, '<form' ) ) );
		$hasil = kirim_daftar( isian_daftar( array( 'username' => 'contoh.lain' ) ), $kode );
		sama( array( 0, true ), array( $hasil['masuk'], str_contains( $hasil['html'], 'ditutup sementara' ) ) );
		sama( false, get_user_by( 'login', 'contoh.lain' ) );
		Database\perbarui( 'pendaftaran', array( 'status' => 'ditolak' ), array( 'user_id' => 9001 ) );
		sama( true, str_contains( halaman_daftar( $kode ), 'daftar[nama]' ), 'terbuka lagi' );
	} );
} );

tes( 'P-8 yang ditolak membaca alasannya, memperbaiki, lalu menunggu lagi', function () {
	dengan_akun( function () {
		nyalakan_pendaftaran();
		$akun = daftarkan();
		$lain = daftarkan( array( 'username' => 'contoh.lain', 'nama' => 'Contoh Lain' ) );
		$baru = array_diff_key( isian_daftar( array( 'nama' => 'Contoh Dewi Sari', 'identitas' => 'NIM-D2' ) ), array_flip( array( 'username', 'sandi', 'sandi_lagi' ) ) );
		$saya = fn( array $alamat = array() ) => sebagai_akun( $akun, fn() => buka_situs( array( 'bagian' => 'pinjaman-saya' ) + $alamat ) );
		sama( false, str_contains( $saya( array( 'tampil' => 'perbaiki' ) ), '<form' ), 'yang menunggu tidak bisa diubah' );
		$hasil = sebagai_akun( $akun, fn() => kirim_form( 'pikat_perbaiki_daftar', array( 'daftar' => $baru ) ) );
		sama( array( 'error', true ), array( $hasil['jenis'], str_contains( $hasil['teks'], 'menunggu petugas' ) ), $hasil['teks'] );

		foreach ( array( $akun, $lain ) as $satu ) {
			Database\perbarui( 'pendaftaran', array( 'status' => 'ditolak', 'alasan' => 'Identitas <salah>', 'diputus_pada' => jam_utc( 'now' ), 'diputus_oleh' => 1 ), array( 'user_id' => $satu ) );
		}
		$html = $saya();
		sama( array( true, true ), array( str_contains( $html, 'Identitas &lt;salah&gt;' ), str_contains( $html, 'Perbaiki data' ) ) );
		sama( true, str_contains( sebagai_akun( $akun, fn() => buka_situs( array( 'bagian' => 'katalog' ) ) ), 'Pendaftaranmu ditolak' ) );
		$html = $saya( array( 'tampil' => 'perbaiki' ) );
		sama( array( true, false, false ), array( str_contains( $html, 'value="NIM-D1"' ), str_contains( $html, 'daftar[username]' ), str_contains( $html, 'type="password"' ) ) );
		$hasil = sebagai_akun( $akun, fn() => kirim_form( 'pikat_perbaiki_daftar', array( 'daftar' => array( 'kelompok' => '' ) + $baru ) ) );
		sama( array( 'error', 'NIM-D2' ), array( $hasil['jenis'], $hasil['isian']['daftar']['identitas'] ) );
		$hasil = sebagai_akun( $akun, fn() => kirim_form( 'pikat_perbaiki_daftar', array( 'daftar' => $baru + array( 'user_id' => $lain, 'golongan' => 'khusus' ), 'id' => Pendaftaran\milik( $lain )->id ) ) );
		sama( 'success', $hasil['jenis'], $hasil['teks'] );
		$baris = Pendaftaran\milik( $akun );
		sama( array( 'menunggu', 'NIM-D2', null, null, null ), array( $baris->status, $baris->identitas, $baris->alasan, $baris->diputus_pada, $baris->diputus_oleh ) );
		sama( 'Contoh Dewi Sari', get_userdata( $akun )->display_name );
		sama( array( 'ditolak', 'Contoh Lain' ), array( Pendaftaran\milik( $lain )->status, Pendaftaran\milik( $lain )->nama ), 'milik orang lain tidak tersentuh' );
		ditolak( fn() => Pendaftaran\perbaiki( 1, $baru ), 'tidak ditemukan' );
	} );
} );

tes( 'Yang sudah masuk tidak melihat form Daftar, dan kirimannya tidak dibaca', function () {
	dengan_akun( function () {
		$kode = nyalakan_pendaftaran();
		$akun = daftarkan();
		foreach ( array( $kode, 'salah' ) as $satu ) {
			$html = sebagai_akun( $akun, fn() => buka_situs( array( 'bagian' => 'daftar', 'kode' => $satu ) ) );
			sama( false, str_contains( $html, 'daftar[' ) );
			sama( true, str_contains( $html, 'Contoh Dewi' ) && str_contains( $html, 'action=logout' ) && str_contains( $html, 'bagian=katalog' ) );
		}
	} );
} );

tes( 'Form Daftar tidak memakai nama isian milik WordPress, dan tidak memuat data siapa pun', function () {
	$kode = nyalakan_pendaftaran();
	peminjam_baru( array( 'nama' => 'Contoh Rahasia', 'identitas' => 'NIM-R' ) );
	$html = halaman_daftar( $kode );
	preg_match_all( '/ name="([^"]+)"/', $html, $nama );
	sama( array(), array_values( array_filter( $nama[1], static fn( $n ) => '_wpnonce' !== $n && ! preg_match( '/^daftar\[[a-z_]+\]$/', $n ) ) ) );
	sama( false, str_contains( $html, 'wp-admin' ) || str_contains( $html, 'pikat-menu' ) || str_contains( $html, 'Rahasia' ) );
	sama( true, str_contains( $html, 'Datamu hanya dilihat petugas, untuk mengenali dan menghubungimu soal pinjaman.' ) );
	sama( true, str_contains( $html, 'Dipakai untuk masuk. Jangan pakai NIM atau nomor identitasmu.' ) );
	periksa_markup( 'daftar', $html );
	periksa_markup( 'tautan mati', halaman_daftar( 'salah' ) );
	foreach ( array( 'meja', 'peminjam', 'katalog' ) as $bagian ) {
		sama( 'masuk', sebagai( '', fn() => Publik\keadaan( $bagian ) ), $bagian . ' tetap meminta login' );
	}
} );

tes( '40 pendaftaran beruntun mengirim satu email ke petugas, dan tidak ada yang ke pendaftar', function () {
	dengan_akun( function () {
		nyalakan_pendaftaran();
		petugas_contoh( 'contohpetugas', 'petugas@contoh.test' );
		for ( $i = 1; $i <= 40; $i++ ) {
			daftarkan( array( 'username' => 'kelas.' . $i, 'identitas' => 'K-' . $i, 'email' => "kelas$i@contoh.test" ) );
		}
		$surat = Surat::ambil();
		sama( array( array( 'petugas@contoh.test' ) ), array_column( $surat, 'ke' ) );
		$isi = isi_surat( $surat );
		sama( true, str_contains( $isi, 'Ada pendaftaran baru yang menunggu' ) && str_contains( $isi, 'saring=menunggu' ), $isi );
		sama( 0, preg_match( '/Dewi|K-1|kelas|TI-1A/', $isi ) );
		sama( false, $surat[0]['dalam_transaksi'] );
		ajukan( peminjam_baru(), array( jenis_diajukan() => 1 ) );
		sama( 1, count( Surat::ambil() ), 'pengajuan punya gilirannya sendiri' );
	} );
} );

tes( 'Pendaftaran yang gagal di tengah jalan tidak menyisakan akun', function () {
	dengan_akun( function () {
		nyalakan_pendaftaran();
		$akun  = jumlah_akun();
		$rusak = static fn( string $kueri ) => str_contains( $kueri, 'INSERT INTO `' . Database\tabel( 'log' ) . '`' ) ? 'BUKAN SQL' : $kueri;
		add_filter( 'query', $rusak );
		try {
			ditolak( fn() => daftarkan(), 'gangguan' );
		} finally {
			remove_filter( 'query', $rusak );
		}
		sama( array( $akun, 0, false ), array( jumlah_akun(), jumlah_baris( 'pendaftaran' ), get_user_by( 'login', 'contoh.dewi' ) ) );
		sama( 0, count( Surat::ambil() ) );
		sama( true, daftarkan() > 0, 'nama penggunanya masih bisa dipakai' );
	} );
} );

tes( 'Baris pendaftaran tidak menggantung setelah akunnya dihubungkan atau dihapus admin', function () {
	dengan_akun( function () {
		nyalakan_pendaftaran();
		$dewi  = daftarkan();
		$lain  = daftarkan( array( 'username' => 'contoh.lain' ) );
		$orang = peminjam_baru( array( 'nama' => 'Contoh Tercatat' ) );
		$penuh = peminjam_baru( array( 'nama' => 'Contoh Penuh' ) );
		Akun\buat( $penuh, 'contoh.penuh' );
		ditolak( fn() => Akun\hubungkan( $penuh, 'contoh.dewi' ), 'sudah punya akun' );
		sama( true, null !== Pendaftaran\milik( $dewi ), 'yang batal tidak kehilangan pendaftarannya' );
		Akun\hubungkan( $orang, 'contoh.dewi' );
		sama( null, Pendaftaran\milik( $dewi ) );
		require_once ABSPATH . 'wp-admin/includes/user.php';
		dengan_media( fn() => wp_delete_user( $lain ) );
		sama( 0, jumlah_baris( 'pendaftaran' ) );
	} );
} );
