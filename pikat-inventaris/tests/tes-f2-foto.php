<?php
/**
 * Paket F: foto kerusakan yang hanya ada di database (M-5). Fotonya dibuat sendiri.
 */

namespace Pikat\Tes;

use Pikat\Admin;
use Pikat\Database;
use Pikat\Foto;
use Pikat\Kasus;
use Pikat\Penerimaan;
use Pikat\Pinjaman;
use Pikat\Publik;

defined( 'ABSPATH' ) || exit;

/** Gambar bintik acak, yaitu yang paling sulit dikecilkan. @param string $fungsi Misalnya imagejpeg. */
function foto_bintik( string $fungsi, int $lebar = 1600, int $tinggi = 1200 ): string {
	$baris = $lebar * 3 + ( 4 - $lebar * 3 % 4 ) % 4;
	$bmp   = 'BM' . pack( 'VvvV', 54 + $baris * $tinggi, 0, 0, 54 ) . pack( 'VVVvvVVVVVV', 40, $lebar, $tinggi, 1, 24, 0, $baris * $tinggi, 2835, 2835, 0, 0 );
	ob_start();
	$fungsi( imagecreatefromstring( $bmp . random_bytes( $baris * $tinggi ) ) );
	return berkas_tes( ob_get_clean() );
}

/** @return string[] Yang ditulis PIKAT di folder sementara. */
function berkas_sementara(): array {
	return glob( get_temp_dir() . Foto\AWALAN_SEMENTARA . '*' );
}

tes( 'M-5 foto kerusakan kehilangan lokasi dan kode, lalu keluar sama persis dengan yang tersimpan', function () {
	$asal = foto_hp();
	sama( true, isset( exif_read_data( $asal )['GPSLatitude'] ), 'bahan tesnya berisi GPS' );
	$diuji = 0;
	foreach ( array( 'WP_Image_Editor_GD', 'WP_Image_Editor_Imagick' ) as $ke => $editor ) {
		Foto\pilih_editor( 'image/jpeg' );
		if ( ! $editor::test() || ! $editor::supports_mime_type( 'image/jpeg' ) ) {
			continue; // Imagick di image wordpress:cli dipasang tanpa JPEG. Di image situsnya ada.
		}
		++$diuji;
		$isi    = Foto\isi_jpeg( $asal, $editor );
		$berkas = berkas_tes( $isi );
		sama( false, array_key_exists( 'GPSLatitude', (array) @exif_read_data( $berkas ) ), $editor );
		sama( false, str_contains( $isi, '<?php' ), $editor );
		sama( array( 640, 1280, 'image/jpeg' ), array( getimagesize( $berkas )[0], getimagesize( $berkas )[1], getimagesize( $berkas )['mime'] ), $editor );
	}
	sama( true, $diuji > 0 );
	$id   = Kasus\buka( unit_baru(), RUSAK, $asal );
	$foto = Kasus\foto( $id );
	sama( 1, count( $foto ) );
	$baris = isi_tabel( 'kasus_foto' )[0];
	sama( array( 'image/jpeg', Foto\isi_jpeg( $asal ) ), array( $baris['tipe'], $baris['isi'] ) );
	sama( array( 200, $baris['isi'] ), sebagai( 'pikat_petugas', fn() => Publik\jawab_foto( $foto[0] ) ) );
} );

tes( 'Semua kemungkinan byte tersimpan utuh', function () {
	$id    = Kasus\buka( unit_baru(), RUSAK );
	$bytes = implode( '', array_map( 'chr', range( 0, 255 ) ) ) . "%s %d 100% \\' \xC3\x28" . random_bytes( 400000 );
	$foto  = Database\transaksi( fn() => Kasus\tulis_foto( $id, $bytes ) );
	sama( md5( $bytes ), md5( Kasus\isi_foto( $foto ) ) );
} );

tes( 'Foto bintik acak jadi paling besar 500 KB, dari JPEG maupun PNG', function () {
	foreach ( array( 'imagejpeg', 'imagepng' ) as $fungsi ) {
		$isi = Foto\isi_jpeg( foto_bintik( $fungsi ) );
		sama( true, strlen( $isi ) <= 500 * 1024, $fungsi . ' ' . strlen( $isi ) );
		$ukuran = getimagesizefromstring( $isi );
		sama( array( true, 'image/jpeg' ), array( $ukuran[0] >= 1024, $ukuran['mime'] ), $fungsi );
	}
} );

tes( 'Hasilnya tetap JPEG walaupun situs mengubah semua gambar ke WebP', function () {
	$webp = fn() => array( 'image/jpeg' => 'image/webp' );
	add_filter( 'image_editor_output_format', $webp );
	try {
		sama( 'image/jpeg', getimagesizefromstring( Foto\isi_jpeg( foto_hp() ) )['mime'] );
	} finally {
		remove_filter( 'image_editor_output_format', $webp );
	}
} );

tes( 'Yang bukan foto ditolak, dan tidak ada berkas atau media yang tertinggal', function () {
	dengan_media( function () {
		global $wpdb;
		$jumlah   = fn() => array( berkas_sementara(), berkas_unggahan(), (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $wpdb->posts ) ) );
		$semula   = $jumlah();
		$unit     = unit_baru();
		$pinjaman = tinggal_diperiksa( unit_baru( 'Dua' ) );
		$kode     = berkas_tes( '<?php echo "kode"; ?>' . str_repeat( ' ', 50 ) );
		ditolak( fn() => Kasus\buka( $unit, RUSAK, $kode ), 'tidak bisa dibaca' );
		ditolak( fn() => Penerimaan\periksa( $pinjaman, 'rusak', RUSAK, $kode ), 'tidak bisa dibaca' );
		// Kepalanya JPEG, isinya terpotong.
		ditolak( fn() => Kasus\buka( $unit, RUSAK, berkas_tes( substr( file_get_contents( gambar_tes( 'imagejpeg' ) ), 0, 200 ) ) ), 'tidak bisa dibaca' );
		sama( array( 0, 'diterima', 'tersedia' ), array( jumlah_baris( 'kasus' ), Pinjaman\ambil( $pinjaman )->status, status( $unit ) ) );
		sama( 0, Penerimaan\periksa( $pinjaman, 'layak', array(), $kode ), 'Layak mengabaikan fotonya' );
		$id = Kasus\buka( $unit, RUSAK, foto_hp() );
		Kasus\tambah_foto( $id, foto_bintik( 'imagejpeg' ) );
		sama( $semula, $jumlah() );
	} );
} );

tes( 'M-5 paling banyak tiga foto, dan M-12 petugas bisa menghapusnya selama terbuka', function () {
	$id = Kasus\buka( unit_baru(), RUSAK, foto_hp() );
	Kasus\tambah_foto( $id, gambar_tes( 'imagepng' ) );
	Kasus\tambah_foto( $id, gambar_tes( 'imagewebp' ) );
	ditolak( fn() => Kasus\tambah_foto( $id, foto_hp() ), 'paling banyak 3 foto' );
	$foto = Kasus\foto( $id );
	sama( array( 3, '3' ), array( count( $foto ), Kasus\ambil( $id )->jumlah_foto ) );
	Kasus\hapus_foto( $foto[1] );
	sama( array( $foto[0], $foto[2] ), Kasus\foto( $id ) );
	sama( array( array( 'foto_id' => $foto[1] ), 3 ), array( data_log( 'hapus_foto_kasus' ), jumlah_log( 'tambah_foto_kasus' ) ) );
	ditolak( fn() => Kasus\hapus_foto( $foto[1] ), 'tidak ditemukan' );
	Kasus\tutup( $id, 'diperbaiki', 'Beres' );
	ditolak( fn() => Kasus\tambah_foto( $id, foto_hp() ), 'sudah ditutup' );
	ditolak( fn() => Kasus\hapus_foto( $foto[0] ), 'sudah ditutup' );
	sama( 2, count( Kasus\foto( $id ) ) );
	ditolak( fn() => Kasus\tambah_foto( 999, foto_hp() ), 'tidak ditemukan' );
} );

tes( 'Kalau log-nya gagal ditulis, fotonya tidak tersimpan dan tidak terhapus', function () {
	$id       = Kasus\buka( unit_baru(), RUSAK, foto_hp() );
	$pinjaman = tinggal_diperiksa( unit_baru( 'Dua' ) );
	$bebas    = unit_baru( 'Tiga' );
	$keadaan  = keadaan_kasus();
	dengan_log_rusak( function () use ( $id, $pinjaman, $bebas ) {
		ditolak( fn() => Kasus\tambah_foto( $id, foto_hp() ), 'belum tersimpan' );
		ditolak( fn() => Kasus\hapus_foto( Kasus\foto( $id )[0] ), 'belum tersimpan' );
		ditolak( fn() => Kasus\buka( $bebas, RUSAK, foto_hp() ), 'belum tersimpan' );
		ditolak( fn() => Penerimaan\periksa( $pinjaman, 'rusak', RUSAK, foto_hp() ), 'belum tersimpan' );
	} );
	sama( $keadaan, keadaan_kasus() );
} );

tes( 'M-5 foto dijawab 403 untuk siapa pun selain pikat_pantau, dan 404 kalau tidak ada', function () {
	$orang = peminjam_baru();
	$id    = tinggal_diperiksa( unit_baru(), array( 'peminjam_id' => $orang ) );
	$foto  = Kasus\foto( Penerimaan\periksa( $id, 'rusak', RUSAK, foto_hp() ) )[0];
	foreach ( array( '', 'subscriber', 'pikat_peminjam' ) as $role ) {
		sama( array( 403, '' ), sebagai( $role, fn() => Publik\jawab_foto( $foto ) ), $role );
		sama( array( 403, '' ), sebagai( $role, fn() => Publik\jawab_foto( 999 ) ), $role . ' tidak bisa menebak nomor yang ada' );
	}
	sama( array( 403, '' ), sebagai_peminjam( $orang, fn() => Publik\jawab_foto( $foto ) ), 'yang merusakkannya' );
	foreach ( array( 'pikat_petugas', 'pikat_penanggung_jawab', 'administrator' ) as $role ) {
		sama( 200, sebagai( $role, fn() => Publik\jawab_foto( $foto ) )[0], $role );
		sama( array( 404, '' ), sebagai( $role, fn() => Publik\jawab_foto( 999 ) ), $role );
	}
} );

tes( 'Isi foto tidak ikut terbaca di daftar dan rincian', function () {
	$id = Kasus\buka( unit_baru(), RUSAK, foto_hp() );
	$kueri = array();
	$catat = function ( string $satu ) use ( &$kueri ): string {
		$kueri[] = $satu;
		return $satu;
	};
	add_filter( 'query', $catat );
	Kasus\ambil( $id );
	Kasus\daftar( 'terbuka' );
	Kasus\foto( $id );
	remove_filter( 'query', $catat );
	foreach ( $kueri as $satu ) {
		sama( 0, preg_match( '/f\.isi|f\.\*|SELECT \* FROM `[a-z0-9_]*kasus_foto/', $satu ), $satu );
	}
} );

tes( 'Kiriman yang melebihi post_max_size dijelaskan untuk semua form berfoto', function () {
	foreach ( array( 'pikat_simpan_jenis', 'pikat_periksa' ) as $aksi ) {
		$_SERVER['CONTENT_LENGTH'] = '99999999';
		try {
			$hasil = petugas_kirim( $aksi, array() );
		} finally {
			unset( $_SERVER['CONTENT_LENGTH'] );
		}
		sama( array( 'error', true ), array( $hasil['jenis'], str_contains( $hasil['teks'], 'terlalu besar' ) ), $aksi );
	}
} );
