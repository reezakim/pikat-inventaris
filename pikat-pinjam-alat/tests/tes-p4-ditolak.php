<?php
/**
 * P59 bagian 1: pendaftaran yang ditolak terlihat petugas dan bisa dihapus, dan Centang semua.
 * Semua nama, nomor, dan akun di sini karangan.
 */

namespace Pikat\Tes;

use Pikat\Pendaftaran;
use Pikat\Publik;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

/** @return array{0: int, 1: int} ID akun dan ID pendaftaran yang sudah ditolak. */
function pendaftar_ditolak( array $ganti = array(), string $alasan = 'NIM salah ketik' ): array {
	$siapa = pendaftar( $ganti );
	Pendaftaran\tolak( $siapa[1], $alasan );
	Surat::ambil();
	return $siapa;
}

function perbaiki_daftar( int $akun, array $ganti = array() ): void {
	Pendaftaran\perbaiki( $akun, array_intersect_key( isian_daftar( $ganti ), array_flip( Pendaftaran\DATA_DIRI ) ) );
}

tes( 'Pendaftaran yang ditolak terlihat petugas, dan tidak dihitung di menu', function () {
	dengan_akun( function () {
		nyalakan_pendaftaran();
		$html = petugas_buka( array( 'saring' => 'menunggu' ) );
		sama( false, str_contains( $html, 'belum diperbaiki' ), 'bagian kosong tidak tampil' );
		list( , $id ) = pendaftar_ditolak( array( 'nama' => 'Contoh Ditolak', 'identitas' => 'NIM-T1', 'kelompok' => 'TI-9Z' ), 'NIM <salah> ketik' );
		$html = petugas_buka( array( 'saring' => 'menunggu' ) );
		periksa_markup( 'ditolak', $html );
		foreach ( array( 'Ditolak, belum diperbaiki (1)', 'Contoh Ditolak', 'TI-9Z', 'NIM-T1', 'NIM &lt;salah&gt; ketik', Waktu\tampil_kalimat( Pendaftaran\ambil( $id )->diputus_pada ), 'Tidak ada pendaftaran yang menunggu' ) as $ada ) {
			sama( true, str_contains( $html, $ada ), $ada );
		}
		sama( array( true, false ), array( str_contains( $html, 'Menunggu diterima (0)' ), str_contains( $html, 'pikat-angka' ) ), 'angkanya hanya yang menunggu' );
		sama( 1, dokumen( $html )->query( '//a[contains(@href,"hapus-daftar") and contains(@href,"status=ditolak")]' )->length );
		sama( 0, dokumen( $html )->query( '//input[@name="pilih[]"]' )->length, 'tidak ikut dicentang bersama yang menunggu' );
	} );
} );

tes( 'P-8 yang ditolak bisa dihapus beserta akunnya lewat halaman konfirmasi', function () {
	dengan_akun( fn() => dengan_media( function () {
		nyalakan_pendaftaran();
		$semula            = jumlah_akun();
		list( $akun, $id ) = pendaftar_ditolak();
		$alamat            = array( 'tampil' => 'hapus-daftar', 'pilih' => array( $id ), 'status' => 'ditolak' );
		$html              = petugas_buka( $alamat );
		periksa_markup( 'hapus yang ditolak', $html );
		sama( array( true, 'ditolak' ), array( str_contains( $html, 'Contoh Dewi' ) && str_contains( $html, 'Ya, hapus' ), dokumen( $html )->query( '//input[@name="status"]' )[0]?->getAttribute( 'value' ) ) );
		$hasil = petugas_kirim( 'pikat_hapus_daftar', array( 'pilih' => array( $id ), 'status' => 'ditolak' ) );
		sama( 'success', $hasil['jenis'], $hasil['teks'] );
		sama( array( $semula, 0 ), array( jumlah_akun(), jumlah_baris( 'pendaftaran' ) ) );
		sama( array( 'user_id' => $akun ), data_log( 'hapus_daftar' ) );
	} ) );
} );

tes( 'P-8 yang baru diperbaiki tidak ikut terhapus', function () {
	dengan_akun( fn() => dengan_media( function () {
		nyalakan_pendaftaran();
		list( $akun, $id ) = pendaftar_ditolak();
		perbaiki_daftar( $akun, array( 'identitas' => 'NIM-BENAR' ) );
		$pesan = 'Pendaftaran ini baru saja diperbaiki. Lihat datanya dulu.';
		ditolak( fn() => Pendaftaran\hapus( $id, 'ditolak' ), $pesan );
		$hasil = petugas_kirim( 'pikat_hapus_daftar', array( 'pilih' => array( $id ), 'status' => 'ditolak' ) );
		sama( true, 'success' !== $hasil['jenis'] && str_contains( $hasil['teks'], $pesan ), $hasil['teks'] );
		$html = petugas_buka( array( 'tampil' => 'hapus-daftar', 'pilih' => array( $id ), 'status' => 'ditolak' ) );
		sama( array( true, false ), array( str_contains( $html, $pesan ), str_contains( $html, 'Ya, hapus' ) ), 'halaman konfirmasinya juga' );
		sama( array( 'menunggu', true ), array( Pendaftaran\ambil( $id )->status, false !== get_userdata( $akun ) ) );
		// Sebaliknya: yang dilihat menunggu, tapi sudah ditolak petugas lain.
		Pendaftaran\tolak( $id, 'x' );
		ditolak( fn() => Pendaftaran\hapus( $id ), 'sudah diurus' );
		ditolak( fn() => Pendaftaran\hapus( $id, 'entah' ), 'sudah diurus' );
		ditolak( fn() => Pendaftaran\hapus( 999, 'ditolak' ), 'sudah diurus' );
		sama( 1, jumlah_baris( 'pendaftaran' ) );
	} ) );
} );

tes( 'P-8 akun ditolak yang sudah dinaikkan admin tetap tidak terhapus', function () {
	dengan_akun( fn() => dengan_media( function () {
		nyalakan_pendaftaran();
		list( $akun, $id ) = pendaftar_ditolak();
		get_userdata( $akun )->set_role( 'pikat_petugas' );
		ditolak( fn() => Pendaftaran\hapus( $id, 'ditolak' ), 'izin lain' );
		sama( array( true, true ), array( false !== get_userdata( $akun ), null !== Pendaftaran\ambil( $id ) ) );
	} ) );
} );

tes( 'Centang semua tersembunyi tanpa JavaScript, dan yang perlu diperiksa ditandai untuknya', function () {
	dengan_akun( function () {
		nyalakan_pendaftaran();
		$bersih = pendaftar( array( 'username' => 'bersih', 'identitas' => 'B-1' ) )[1];
		foreach ( array( 1, 2 ) as $ke ) {
			pendaftar( array( 'username' => 'kembar.' . $ke, 'identitas' => 'KEMBAR' ) );
		}
		$cari = dokumen( petugas_buka( array( 'saring' => 'menunggu' ) ) );
		$kotak = $cari->query( '//*[@id="pikat-centang-semua"]' );
		sama( array( 1, true, '50' ), array( $kotak->length, $kotak[0]->hasAttribute( 'hidden' ), $kotak[0]->getAttribute( 'data-paling' ) ) );
		sama( 0, $cari->query( './/input[@name]', $kotak[0] )->length, 'kotaknya sendiri tidak ikut terkirim' );
		sama( array( (string) $bersih ), array_map( static fn( $e ) => $e->getAttribute( 'value' ), iterator_to_array( $cari->query( '//input[@name="pilih[]" and not(@data-periksa)]' ) ) ) );
		$_GET = array( 'bagian' => 'peminjam', 'saring' => 'menunggu' );
		try {
			sama( true, in_array( 'pikat-daftar', sebagai( 'pikat_petugas', fn() => Publik\skrip_sekarang() ), true ) );
			sama( false, in_array( 'pikat-daftar', sebagai( 'pikat_peminjam', fn() => Publik\skrip_sekarang() ), true ) );
		} finally {
			$_GET = array();
		}
	} );
} );
