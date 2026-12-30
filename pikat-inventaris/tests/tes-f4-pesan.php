<?php
/**
 * Paket F: yang sampai ke peminjam dan Penanggung jawab, di halaman maupun email. Datanya karangan.
 */

namespace Pikat\Tes;

use Pikat\Kasus;
use Pikat\Penerimaan;

defined( 'ABSPATH' ) || exit;

const RAHASIA = array( 'kerusakan' => 'KERUSAKAN-RAHASIA', 'penyebab' => 'pemakaian' );

/** Yang tidak pernah boleh sampai ke peminjam (M-4). */
const POLA_RAHASIA = '/RAHASIA|pemakaian|penyebab|aus sendiri|belum jelas|kerusakan|laporan|foto=|rusak/i';

function akun_pj( string $nama, string $email ): int {
	return wp_insert_user( array( 'user_login' => $nama, 'user_pass' => 'x', 'user_email' => $email, 'role' => 'pikat_penanggung_jawab' ) );
}

tes( 'M-4 Pinjaman saya memuat pesannya saja, dan pesan Andi tidak pernah sampai ke Budi', function () {
	$andi  = peminjam_baru( array( 'nama' => 'Contoh Andi', 'identitas' => 'A-1' ) );
	$budi  = peminjam_baru( array( 'nama' => 'Contoh Budi', 'identitas' => 'B-1' ) );
	$saya  = fn( int $orang ) => buka_peminjam( $orang, array( 'bagian' => 'pinjaman-saya' ) );
	$satu  = tinggal_diperiksa( unit_baru( 'RTR-01' ), array( 'peminjam_id' => $andi ) );
	$dua   = tinggal_diperiksa( unit_baru( 'RTR-02' ), array( 'peminjam_id' => $budi ) );
	Penerimaan\periksa( $dua, 'layak' );
	$layak = $saya( $budi );
	$kasus = Penerimaan\periksa( $satu, 'rusak', RAHASIA, foto_hp() );
	Kasus\tambah_catatan( $kasus, 'CATATAN-RAHASIA' );
	// Tanpa pesan, halamannya sama seperti pinjaman yang layak.
	sama( str_replace( array( 'RTR-02', 'Contoh Budi' ), array( 'RTR-01', 'Contoh Andi' ), $layak ), $saya( $andi ) );
	Kasus\kirim_pesan( $kasus, "Datang ke lab ya <b>\nBawa adaptornya" );
	$html = $saya( $andi );
	periksa_markup( 'pinjaman saya', $html );
	memuat( $html, array( 'Pesan petugas, hari ini', 'Datang ke lab ya &lt;b&gt;', 'Bawa adaptornya' ), array( wp_get_current_user()->display_name ) );
	Kasus\tutup( $kasus, 'tidak_diperbaiki', 'HASIL-RAHASIA' );
	foreach ( array( $html, $saya( $andi ) ) as $ini ) {
		sama( 0, preg_match( POLA_RAHASIA, $ini, $cocok ), $cocok[0] ?? '' );
	}
	memuat( $saya( $andi ), array( 'Datang ke lab ya' ) );
	memuat( $saya( $budi ), array( 'RTR-02' ), array( 'Datang ke lab', 'Pesan petugas' ) );
} );

tes( 'M-13 pesan dikirim lewat email setelah tersimpan, hanya ke orangnya, dan yang gagal tidak membatalkan', function () {
	$andi = peminjam_beremail();
	$budi = peminjam_beremail( 'Contoh Budi', 'budi@contoh.test' );
	$id   = Penerimaan\periksa( tinggal_diperiksa( unit_baru( 'RTR-01' ), array( 'peminjam_id' => $andi ) ), 'rusak', RAHASIA );
	Penerimaan\periksa( tinggal_diperiksa( unit_baru( 'RTR-02' ), array( 'peminjam_id' => $budi ) ), 'rusak', RAHASIA );
	Kasus\tambah_catatan( $id, 'CATATAN-RAHASIA' );
	sama( array(), Surat::ambil(), 'belum ada yang perlu dikabari' );
	Kasus\kirim_pesan( $id, 'Datang ke lab ya' );
	$surat = Surat::ambil();
	sama( array( 1, array( 'andi@contoh.test' ), false ), array( count( $surat ), $surat[0]['ke'], $surat[0]['dalam_transaksi'] ) );
	memuat( isi_surat( $surat ), array( 'Datang ke lab ya', 'RTR-01' ) );
	sama( 0, preg_match( POLA_RAHASIA, isi_surat( $surat ), $cocok ), $cocok[0] ?? '' );
	Kasus\tutup( $id, 'diperbaiki', 'HASIL-RAHASIA' );
	sama( array(), Surat::ambil(), 'menutup tidak mengabari peminjam' );

	$dua           = 2;
	Surat::$sampai = false;
	Kasus\kirim_pesan( $dua, 'Tetap tersimpan' );
	Surat::$lempar = new \RuntimeException( 'SMTP mati' );
	Kasus\kirim_pesan( $dua, 'Ini juga' );
	sama( array( 2, 2 ), array( count( Kasus\pesan_untuk( $budi )[2] ), jumlah_log( 'email_gagal' ) ) );
	sama( 0, preg_match( '/lab|tersimpan|contoh\.test/', semua_log() ) );
} );

tes( 'Pesan ke orang tanpa email atau saat email dimatikan tetap tersimpan tanpa mengirim apa pun', function () {
	list( $satu ) = kasus_pinjaman( array( 'peminjam_id' => peminjam_baru() ), 'Satu' );
	list( $dua )  = kasus_pinjaman( array( 'peminjam_id' => peminjam_beremail() ), 'Dua' );
	atur_opsi( array( 'pikat_kirim_email' => 0 ) );
	Kasus\kirim_pesan( $dua, 'Halo' );
	atur_opsi( array( 'pikat_kirim_email' => 1 ) );
	$hasil = petugas_kirim( 'pikat_pesan_kasus', array( 'id' => $satu, 'pesan' => 'Halo' ) );
	sama( array( 'warning', true ), array( $hasil['jenis'], str_contains( $hasil['teks'], 'belum bisa' ) ) );
	sama( 'success', petugas_kirim( 'pikat_pesan_kasus', array( 'id' => $dua, 'pesan' => 'Halo lagi' ) )['jenis'] );
	sama( array( 1, 3 ), array( count( Surat::ambil() ), jumlah_baris( 'kasus_catatan' ) ) );
} );

tes( 'M-14 kasus baru dikabarkan ke Penanggung jawab tanpa nama peminjam dan kerusakannya', function () {
	dengan_akun( function () {
		petugas_contoh( 'petugas1', 'petugas@contoh.test' );
		$orang = peminjam_beremail();
		Kasus\buka( unit_baru( 'RTR-00' ), RAHASIA );
		sama( array(), Surat::ambil(), 'belum ada akunnya' );
		akun_pj( 'pj1', 'satu@contoh.test' );
		akun_pj( 'pj2', 'dua@contoh.test' );
		$lapor = Kasus\buka( unit_baru( 'RTR-01' ), RAHASIA );
		$dari  = Penerimaan\periksa( tinggal_diperiksa( unit_baru( 'RTR-02' ), array( 'peminjam_id' => $orang ) ), 'rusak', RAHASIA );
		Penerimaan\periksa( tinggal_diperiksa( unit_baru( 'RTR-03' ), array( 'peminjam_id' => $orang ) ), 'layak' );
		$surat = Surat::ambil();
		sama( 2, count( $surat ) );
		foreach ( array( $lapor => 'RTR-01', $dari => 'RTR-02' ) as $id => $nomor ) {
			$satu = array_shift( $surat );
			sort( $satu['ke'] );
			sama( array( array( 'dua@contoh.test', 'satu@contoh.test' ), false ), array( $satu['ke'], $satu['dalam_transaksi'] ) );
			memuat( isi_surat( array( $satu ) ), array( $nomor, \Pikat\Admin\alamat_kasus( $id ) ), array( 'RAHASIA', 'Andi', 'andi@', 'emakaian' ) );
		}
		atur_opsi( array( 'pikat_kirim_email' => 0 ) );
		Kasus\buka( unit_baru( 'RTR-04' ), RAHASIA );
		sama( array(), Surat::ambil(), 'email dimatikan' );
	} );
} );
