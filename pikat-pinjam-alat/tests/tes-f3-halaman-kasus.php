<?php
/**
 * Paket F: halaman dan form kerusakan untuk petugas dan Penanggung jawab. Datanya karangan.
 */

namespace Pikat\Tes;

use Pikat\Admin;
use Pikat\Database;
use Pikat\Kasus;
use Pikat\Pinjaman;
use Pikat\Publik;
use Pikat\Unit;

defined( 'ABSPATH' ) || exit;

function pj_buka( array $alamat ): string {
	return sebagai( 'pikat_penanggung_jawab', fn() => buka_situs( $alamat ) );
}

function pj_kirim( string $aksi, array $kiriman ): array {
	return sebagai( 'pikat_penanggung_jawab', fn() => kirim_form( $aksi, $kiriman ) );
}

function alamat_kasus_tes( int $id, string $tampil = 'lihat' ): array {
	return array( 'bagian' => 'kerusakan', 'tampil' => $tampil, 'id' => $id );
}

tes( 'Menu Kerusakan tampil untuk petugas dan Penanggung jawab beserta angkanya, tidak untuk peminjam', function () {
	Kasus\buka( unit_baru(), RUSAK );
	foreach ( array( 'pikat_petugas' => 'meja', 'pikat_penanggung_jawab' => 'pantau' ) as $role => $pertama ) {
		$menu = sebagai( $role, fn() => array_keys( Publik\menu_orang() ) );
		sama( array( true, $pertama ), array( in_array( 'kerusakan', $menu, true ), $menu[0] ), $role );
		sama( 1, preg_match( '#bagian=kerusakan"[^>]*>Kerusakan\s*<span class="pikat-angka">1</span>#', sebagai( $role, fn() => buka_situs( array( 'bagian' => 'kerusakan' ) ) ) ), $role );
	}
	sama( false, isset( sebagai( 'pikat_peminjam', fn() => Publik\menu_orang() )['kerusakan'] ) );
	foreach ( array( 'pikat_peminjam', 'subscriber', '' ) as $role ) {
		foreach ( array( array( 'bagian' => 'kerusakan' ), alamat_kasus_tes( 1 ) ) as $alamat ) {
			sama( 0, preg_match( '/retak|Router 03|Karena pemakaian/', sebagai( $role, fn() => buka_situs( $alamat ) ) ), $role );
		}
	}
} );

tes( 'Aksi Penanggung jawab dijaga pikat_pantau, nonce, dan login, dan terpisah dari dua daftar lain', function () {
	$aksi = Publik\daftar_aksi_pantau();
	sama( array( 'pikat_catat_kasus', 'pikat_pesan_kasus', 'pikat_ekspor' ), array_keys( $aksi ) );
	sama( array(), array_intersect_key( $aksi, Admin\daftar_aksi() + Publik\daftar_aksi() ) );
	foreach ( $aksi as $nama => $penangan ) {
		foreach ( array( '', 'subscriber', 'pikat_peminjam' ) as $role ) {
			sama( 403, kode_untuk( $role, $nama ), "$nama sebagai $role" );
		}
		foreach ( array( 'pikat_petugas', 'pikat_penanggung_jawab' ) as $role ) {
			sebagai( $role, function () use ( $nama, $penangan ) {
				unset( $_REQUEST['_wpnonce'] );
				sama( 403, kode_penolakan( $penangan ), $nama . ' tanpa nonce' );
				$_REQUEST['_wpnonce'] = 'salah';
				sama( 403, kode_penolakan( $penangan ), $nama . ' nonce salah' );
				unset( $_REQUEST['_wpnonce'] );
			} );
		}
		sama( true, false !== has_action( 'admin_post_nopriv_' . $nama ) && false !== has_action( 'admin_post_' . $nama ), $nama );
	}
	foreach ( array( 'pikat_lapor_rusak', 'pikat_tutup_kasus', 'pikat_tambah_foto_kasus', 'pikat_hapus_foto_kasus' ) as $nama ) {
		sama( 403, kode_untuk( 'pikat_penanggung_jawab', $nama ), $nama );
	}
	sama( false, isset( Admin\daftar_aksi()['pikat_diperbaiki'] ) );
} );

tes( 'M-4 petugas dan Penanggung jawab bisa mencatat dan mengirim pesan dari halaman kasus', function () {
	list( $id ) = kasus_pinjaman( array( 'peminjam_id' => peminjam_baru( array( 'nama' => 'Contoh Andi' ) ) ) );
	foreach ( array( 'petugas_kirim', 'pj_kirim' ) as $ke => $kirim ) {
		$kirim = __NAMESPACE__ . '\\' . $kirim;
		foreach ( array( 'pikat_catat_kasus' => 'catatan', 'pikat_pesan_kasus' => 'pesan' ) as $aksi => $isian ) {
			$hasil = $kirim( $aksi, array( 'id' => $id, $isian => "Isi $isian $ke" ) );
			// Orangnya belum punya akun atau email, jadi pesannya tersimpan dengan peringatan.
			sama( array( 'pesan' === $isian ? 'warning' : 'success', true ), array( $hasil['jenis'], str_contains( $hasil['tujuan'], 'bagian=kerusakan' ) && str_contains( $hasil['tujuan'], "id=$id" ) ) );
			$hasil = $kirim( $aksi, array( 'id' => $id, $isian => '' ) );
			sama( 'error', $hasil['jenis'] );
		}
	}
	foreach ( array( petugas_buka( alamat_kasus_tes( $id ) ), pj_buka( alamat_kasus_tes( $id ) ) ) as $html ) {
		periksa_markup( 'rincian kasus', $html );
		memuat( $html, array( 'Isi catatan 0', 'Isi pesan 1', 'Catatan internal', 'Pesan ke Contoh Andi', 'Akan dibaca Contoh Andi', 'belum bisa', 'Layar retak', 'Karena pemakaian', 'Router 03' ) );
	}
	Database\perbarui( 'peminjam', array( 'email' => 'andi@contoh.test' ), array( 'id' => 1 ) );
	memuat( pj_buka( alamat_kasus_tes( $id ) ), array( 'Akan dibaca Contoh Andi' ), array( 'belum bisa', 'andi@contoh.test' ) );
	atur_opsi( array( 'pikat_kirim_email' => 0 ) );
	memuat( pj_buka( alamat_kasus_tes( $id ) ), array( 'belum bisa' ) );
	Database\perbarui( 'peminjam', array( 'user_id' => 7 ), array( 'id' => 1 ) );
	memuat( pj_buka( alamat_kasus_tes( $id ) ), array(), array( 'belum bisa' ) );
} );

tes( 'H-6 Penanggung jawab tidak melihat tombol petugas, tautan ke halaman petugas, atau data pribadi', function () {
	$orang = peminjam_baru( array( 'nama' => 'Contoh Andi', 'identitas' => 'NIM-RAHASIA', 'whatsapp' => '081234567890', 'email' => 'andi@contoh.test', 'catatan' => 'Catatan orang' ) );
	list( $id, $unit, $pinjaman ) = kasus_pinjaman( array( 'peminjam_id' => $orang, 'keperluan' => 'Keperluan pribadi' ), 'RTR-01' );
	\Pikat\TindakLanjut\tambah( $pinjaman, 'telepon', 'Hasil rahasia', '' );
	Kasus\tambah_foto( $id, foto_hp() );
	$alamat = array( array( 'bagian' => 'kerusakan' ), alamat_kasus_tes( $id ), array( 'bagian' => 'pantau-barang', 'id' => 1 ) );
	foreach ( $alamat as $satu ) {
		$html = pj_buka( $satu );
		sama( 0, preg_match( '/81234567890|andi@contoh|NIM-RAHASIA|Hasil rahasia|Catatan orang|Keperluan pribadi|Dihubungi/', $html ), wp_json_encode( $satu ) );
		sama( 0, preg_match( '/bagian=(meja|barang|peminjam|tempat|stok)\b/', $html ), wp_json_encode( $satu ) );
		sama( 0, preg_match( '/pikat_(tutup|tambah_foto|hapus_foto|lapor)|tampil=(diperbaiki|tidak-diperbaiki|hapus-foto|lapor)/', $html ), wp_json_encode( $satu ) );
	}
	memuat( pj_buka( $alamat[1] ), array( 'Foto kerusakan RTR-01, 1 dari 1', 'foto=1', 'Contoh Andi' ) );
	memuat( pj_buka( $alamat[2] ), array( "tampil=lihat&#038;id=$id" ) );
	foreach ( array( 'diperbaiki' => $id, 'tidak-diperbaiki' => $id, 'lapor' => $unit, 'hapus-foto' => 1 ) as $tampil => $nomor ) {
		$html = pj_buka( alamat_kasus_tes( $nomor, $tampil ) );
		memuat( $html, array( 'tidak punya izin' ), array( '<form', 'Layar retak' ) );
	}
} );

tes( 'Periksa: Rusak langsung ke halaman kasusnya, Layak kembali ke Meja', function () {
	$id    = tinggal_diperiksa( $unit = unit_baru( 'RTR-01' ) );
	$hasil = petugas_kirim( 'pikat_periksa', array( 'id' => $id, 'hasil' => 'rusak' ) + RUSAK );
	sama( 'success', $hasil['jenis'], $hasil['teks'] );
	sama( array( 'rusak', true ), array( status( $unit ), str_contains( $hasil['tujuan'], 'bagian=kerusakan&tampil=lihat&id=1' ) ) );
	$dua   = tinggal_diperiksa( unit_baru( 'RTR-02' ) );
	$hasil = petugas_kirim( 'pikat_periksa', array( 'id' => $dua, 'hasil' => 'layak', 'kerusakan' => 'sisa ketikan' ) );
	sama( array( 'success', true, 1 ), array( $hasil['jenis'], str_contains( $hasil['tujuan'], 'bagian=meja' ), jumlah_baris( 'kasus' ) ) );
	memuat( petugas_buka( array( 'bagian' => 'meja', 'tampil' => 'detail', 'id' => $id ) ), array( 'bagian=kerusakan&#038;tampil=lihat&#038;id=1' ) );
} );

tes( 'Periksa: isian yang ditolak kembali ke form, dan fotonya diminta lagi', function () {
	$id     = tinggal_diperiksa( unit_baru() );
	$alamat = array( 'bagian' => 'meja', 'tampil' => 'periksa', 'id' => $id );
	$html   = petugas_buka( $alamat );
	periksa_markup( 'periksa', $html );
	memuat( $html, array( 'Kalau rusak', 'name="kerusakan"', 'name="penyebab"', 'name="foto_kamera"', 'jangan sampai ada orangnya', 'multipart/form-data' ), array( 'Pilih fotonya lagi' ) );
	// Tanpa JavaScript, Layak tetap harus bisa disimpan tanpa mengisi kerusakan.
	sama( 0, dokumen( $html )->query( '//*[@id="pikat-kalau-rusak"]//*[@required]' )->length );
	$_FILES = array( 'foto' => array( 'name' => 'a.jpg', 'type' => 'image/jpeg', 'tmp_name' => '', 'error' => UPLOAD_ERR_PARTIAL, 'size' => 0 ) );
	try {
		$hasil = petugas_kirim( 'pikat_periksa', array( 'id' => $id, 'hasil' => 'rusak', 'kerusakan' => 'Ketikan panjang', 'penyebab' => 'aus' ) );
	} finally {
		$_FILES = array();
	}
	sama( array( 'error', 'diterima' ), array( $hasil['jenis'], Pinjaman\ambil( $id )->status ) );
	$html = isi_halaman( fn() => Admin\tampilkan_form_periksa( $id, $hasil['isian'] ) );
	memuat( $html, array( 'Ketikan panjang', 'Pilih fotonya lagi' ) );
	$pilihan = array_map( fn( $e ) => $e->getAttribute( 'value' ), iterator_to_array( dokumen( $html )->query( '//input[@type="radio"][@checked]' ) ) );
	sama( array( 'rusak', 'aus' ), $pilihan );
} );

tes( 'Halaman unit: Laporkan rusak kalau bisa, Buka laporan kerusakan kalau rusak, dan riwayatnya', function () {
	$unit = unit_baru( 'RTR-01' );
	$buka = fn( int $id ) => petugas_buka( array( 'bagian' => 'barang', 'tampil' => 'lihat', 'id' => $id ) );
	memuat( $buka( $unit ), array( 'Laporkan rusak' ), array( 'Buka laporan kerusakan', 'Riwayat kerusakan' ) );
	$form = petugas_buka( alamat_kasus_tes( $unit, 'lapor' ) );
	periksa_markup( 'lapor', $form );
	memuat( $form, array( 'RTR-01', 'pikat_lapor_rusak', 'name="kerusakan"' ) );
	$gagal = petugas_kirim( 'pikat_lapor_rusak', array( 'unit_id' => $unit, 'penyebab' => 'aus' ) );
	sama( array( 'error', true ), array( $gagal['jenis'], str_contains( $gagal['tujuan'], 'tampil=lapor' ) ) );
	$hasil = petugas_kirim( 'pikat_lapor_rusak', array( 'unit_id' => $unit ) + RUSAK );
	sama( array( 'success', true ), array( $hasil['jenis'], str_contains( $hasil['tujuan'], 'bagian=kerusakan&tampil=lihat&id=1' ) ) );
	$html = $buka( $unit );
	memuat( $html, array( 'Buka laporan kerusakan', 'Riwayat kerusakan', 'Layar retak' ), array( 'Laporkan rusak', 'tampil=arsipkan', 'Sudah diperbaiki' ) );
	memuat( petugas_buka( alamat_kasus_tes( $unit, 'lapor' ) ), array( 'masih terbuka' ), array( '<form method="post"' ) );
	$dipinjam = unit_baru( 'RTR-02' );
	pinjam( $dipinjam );
	memuat( $buka( $dipinjam ), array(), array( 'Laporkan rusak' ) );
	memuat( petugas_buka( alamat_kasus_tes( $dipinjam, 'lapor' ) ), array( 'pinjaman berjalan' ), array( '<form method="post"' ) );
} );

tes( 'Rincian kasus untuk petugas: menutup lewat halaman konfirmasi, dan hilang setelah ditutup', function () {
	$satu = Kasus\buka( unit_baru( 'RTR-01' ), RUSAK );
	$html = petugas_buka( alamat_kasus_tes( $satu ) );
	periksa_markup( 'kasus tanpa pinjaman', $html );
	memuat( $html, array( 'tampil=diperbaiki', 'tampil=tidak-diperbaiki', 'pikat_tambah_foto_kasus', 'pikat_catat_kasus', 'jangan sampai ada orangnya' ), array( 'pikat_pesan_kasus', 'Akan dibaca' ) );
	$tutup = petugas_buka( alamat_kasus_tes( $satu, 'tidak-diperbaiki' ) );
	periksa_markup( 'tidak diperbaiki', $tutup );
	memuat( $tutup, array( 'diarsipkan', 'nomornya tidak bisa dipakai', 'value="tidak_diperbaiki"', 'name="hasil"' ) );
	memuat( petugas_buka( alamat_kasus_tes( $satu, 'diperbaiki' ) ), array( 'value="diperbaiki"', 'name="hasil"' ) );
	$gagal = petugas_kirim( 'pikat_tutup_kasus', array( 'id' => $satu, 'status' => 'tidak_diperbaiki', 'hasil' => '' ) );
	sama( array( 'error', true ), array( $gagal['jenis'], str_contains( $gagal['tujuan'], 'tampil=tidak-diperbaiki' ) ) );
	sama( 'success', petugas_kirim( 'pikat_tutup_kasus', array( 'id' => $satu, 'status' => 'diperbaiki', 'hasil' => 'Layar diganti' ) )['jenis'] );
	sama( 'tersedia', status( 1 ) );
	$html = petugas_buka( alamat_kasus_tes( $satu ) );
	periksa_markup( 'kasus selesai', $html );
	memuat( $html, array( 'Sudah diperbaiki', 'Layar diganti' ), array( '<form method="post"', 'tampil=diperbaiki' ) );
	memuat( petugas_buka( alamat_kasus_tes( $satu, 'diperbaiki' ) ), array( 'sudah ditutup' ), array( '<form method="post"' ) );
	memuat( petugas_buka( alamat_kasus_tes( 999 ) ), array( 'tidak ditemukan' ) );
} );

tes( 'Foto di rincian: teks alt, tombol hapus lewat konfirmasi, dan isian hilang setelah tiga', function () {
	$id = Kasus\buka( unit_baru( 'RTR-01' ), RUSAK, foto_hp() );
	Kasus\tambah_foto( $id, gambar_tes( 'imagejpeg' ) );
	$html = petugas_buka( alamat_kasus_tes( $id ) );
	periksa_markup( 'dua foto', $html );
	memuat( $html, array( 'alt="Foto kerusakan RTR-01, 1 dari 2"', 'alt="Foto kerusakan RTR-01, 2 dari 2"', 'bagian=kerusakan&#038;foto=1', 'tampil=hapus-foto', 'pikat_tambah_foto_kasus' ) );
	Kasus\tambah_foto( $id, gambar_tes( 'imagejpeg' ) );
	memuat( petugas_buka( alamat_kasus_tes( $id ) ), array( '3 dari 3' ), array( 'pikat_tambah_foto_kasus' ) );
	$tanpa = petugas_kirim( 'pikat_tambah_foto_kasus', array( 'id' => $id ) );
	sama( array( 'error', true ), array( $tanpa['jenis'], str_contains( $tanpa['teks'], 'Pilih' ) ) );
	$konfirmasi = petugas_buka( alamat_kasus_tes( 2, 'hapus-foto' ) );
	periksa_markup( 'hapus foto', $konfirmasi );
	memuat( $konfirmasi, array( 'pikat_hapus_foto_kasus', 'foto=2' ) );
	$hasil = petugas_kirim( 'pikat_hapus_foto_kasus', array( 'id' => 2, 'kasus_id' => $id ) );
	sama( array( 'success', array( 1, 3 ), true ), array( $hasil['jenis'], Kasus\foto( $id ), str_contains( $hasil['tujuan'], "tampil=lihat&id=$id" ) ) );
} );

tes( 'Daftar kerusakan: saringan, pencarian, foto, lama, dan 50 baris per halaman', function () {
	global $wpdb;
	memuat( petugas_buka( array( 'bagian' => 'kerusakan' ) ), array( 'Tidak ada kerusakan yang terbuka' ) );
	$satu = Kasus\buka( unit_baru( 'RTR-01' ), array( 'kerusakan' => str_repeat( 'Panjang sekali ', 60 ) . 'UJUNG' ) + RUSAK, foto_hp() );
	Database\perbarui( 'kasus', array( 'dibuka_pada' => jam_utc( '-3 days' ) ), array( 'id' => $satu ) );
	$html = petugas_buka( array( 'bagian' => 'kerusakan' ) );
	periksa_markup( 'daftar kerusakan', $html );
	memuat( $html, array( 'RTR-01', 'Router latihan', 'Panjang sekali', '3 hari', '1 foto', 'Terbuka (1)', 'Selesai (0)' ), array( 'UJUNG' ) );
	memuat( petugas_buka( array( 'bagian' => 'kerusakan', 'cari' => 'entah' ) ), array( 'Tidak ada yang cocok' ), array( 'RTR-01' ) );
	for ( $i = 0; $i < 51; $i++ ) {
		$wpdb->insert( Database\tabel( 'kasus' ), array( 'unit_id' => 1, 'kerusakan' => 'Lama ' . $i, 'penyebab' => 'aus', 'status' => 'diperbaiki', 'hasil' => 'x', 'dibuka_pada' => jam_utc( '-9 days' ), 'dibuka_oleh' => 1, 'ditutup_pada' => jam_utc( "-$i hours" ), 'ditutup_oleh' => 1 ) );
	}
	$buka = fn( int $hal ) => pj_buka( array( 'bagian' => 'kerusakan', 'saring' => 'selesai', 'cari' => 'RTR', 'hal' => $hal ) );
	sama( array( 50, 1, 1 ), array_map( fn( $h ) => substr_count( $buka( $h ), 'Lama ' ), array( 1, 2, 99 ) ) );
	memuat( $buka( 1 ), array( 'Halaman 1 dari 2', 'hal=2', 'cari=RTR', 'saring=selesai', 'Sudah diperbaiki' ) );
} );
