<?php
/**
 * Paket B: jenis, kategori, unit berurutan, dan foto.
 */

namespace Pikat\Tes;

use Pikat\Admin;
use Pikat\Database;
use Pikat\Foto;
use Pikat\Halaman;
use Pikat\Jenis;
use Pikat\Kategori;
use Pikat\Pinjaman;
use Pikat\Status;
use Pikat\Tempat;
use Pikat\Unit;

defined( 'ABSPATH' ) || exit;

function jenis_baru( array $ganti = array(), ?string $foto = null ): int {
	return Jenis\simpan( 0, isian_jenis( $ganti ), $foto );
}

/** Menjalankan pembaruan struktur seolah situs masih memakai versi lama. @return string|null Versi yang dicatat. */
function perbarui_dari( string $versi ): ?string {
	$dicatat = null;
	$lama    = static fn() => $versi;
	$sadap   = static function ( $baru, $semula ) use ( &$dicatat ) {
		$dicatat = $baru;
		return $semula;
	};
	add_filter( 'pre_option_pikat_versi_db', $lama );
	add_filter( 'pre_update_option_pikat_versi_db', $sadap, 10, 2 );
	try {
		Database\perbarui_struktur();
	} finally {
		remove_filter( 'pre_option_pikat_versi_db', $lama );
		remove_filter( 'pre_update_option_pikat_versi_db', $sadap );
	}
	return $dicatat;
}

function isi_tabel( string $tabel ): array {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id', Database\tabel( $tabel ) ), ARRAY_A );
}

/** Mengembalikan tabel unit ke struktur versi 4. @param string[] $nama ID unit => nama saat itu. */
function unit_versi_4( array $nama ): void {
	global $wpdb;
	$isi = isi_tabel( 'unit' );
	tabel_lama( 'unit', 'jenis_id|KEY jenis_id' );
	$wpdb->query( $wpdb->prepare( 'DROP TABLE %i, %i, %i', Database\tabel( 'jenis' ), Database\tabel( 'kelengkapan_jenis' ), Database\tabel( 'kategori' ) ) );
	foreach ( $isi as $baris ) {
		unset( $baris['jenis_id'] );
		$baris['nama'] = $nama[ (int) $baris['id'] ] ?? $baris['nama'];
		sama( 1, $wpdb->insert( Database\tabel( 'unit' ), $baris ) );
	}
}

/** JPEG rebah berisi arah foto, lokasi GPS, dan komentar kode PHP. */
function foto_hp( int $lebar = 1600, int $tinggi = 800 ): string {
	$gambar = imagecreatetruecolor( $lebar, $tinggi );
	imagefill( $gambar, 0, 0, imagecolorallocate( $gambar, 40, 90, 160 ) );
	ob_start();
	imagejpeg( $gambar );
	$jpeg = ob_get_clean();

	$gps  = pack( 'v', 4 );
	$gps .= pack( 'vvV', 1, 2, 2 ) . "S\0\0\0" . pack( 'vvVV', 2, 5, 3, 92 );
	$gps .= pack( 'vvV', 3, 2, 2 ) . "E\0\0\0" . pack( 'vvVV', 4, 5, 3, 116 ) . pack( 'V', 0 );
	$gps .= pack( 'V6', 6, 1, 12, 1, 30, 1 ) . pack( 'V6', 106, 1, 49, 1, 15, 1 );
	// Kepala TIFF 8 byte dan daftar isi 30 byte, jadi bagian GPS mulai di byte 38.
	$tiff = "II*\0" . pack( 'V', 8 ) . pack( 'v', 2 ) . pack( 'vvVvv', 0x0112, 3, 1, 6, 0 ) . pack( 'vvVV', 0x8825, 4, 1, 38 ) . pack( 'V', 0 ) . $gps;
	$exif = "Exif\0\0" . $tiff;
	$kode = '<?php echo "kode"; ?>';
	return berkas_tes(
		"\xFF\xD8\xFF\xE1" . pack( 'n', strlen( $exif ) + 2 ) . $exif . "\xFF\xFE" . pack( 'n', strlen( $kode ) + 2 ) . $kode . substr( $jpeg, 2 )
	);
}

function gambar_tes( string $fungsi, int $lebar = 60, int $tinggi = 40 ): string {
	ob_start();
	$fungsi( imagecreatetruecolor( $lebar, $tinggi ) );
	return berkas_tes( ob_get_clean() );
}

/** @return string[] Semua berkas di folder unggahan tes. */
function berkas_unggahan(): array {
	return array_values( array_filter( glob( wp_upload_dir()['path'] . '/*' ) ) );
}

tes( 'K-3 unit versi 4 dikelompokkan jadi jenis tanpa kehilangan apa pun', function () {
	global $wpdb;
	$aktif  = unit_baru( 'Satu' );
	$arsip  = unit_baru( 'Dua' );
	$pinjam = pinjam( unit_baru( 'Tiga' ) );
	$raib   = pinjaman_hilang( unit_baru( 'Empat' ) );
	Unit\arsipkan( $arsip );
	foreach ( array( 'Lima', 'Enam', 'Tujuh' ) as $nomor ) {
		unit_baru( $nomor );
	}
	$pinjaman = isi_tabel( 'pinjaman' );
	$barang   = isi_tabel( 'kelengkapan_unit' );
	unit_versi_4( array( 1 => 'Router', 2 => 'router ', 3 => 'ROUTER', 4 => ' Router', 5 => 'Café', 6 => 'Cafe', 7 => 'Proyektor' ) );
	$lama = isi_tabel( 'unit' );
	sama( false, Database\struktur_lengkap() );

	sama( Database\VERSI, perbarui_dari( '4' ) );
	sama( array( 'Router', 'Café', 'Proyektor' ), array_column( isi_tabel( 'jenis' ), 'nama' ) );
	sama( array( '1', '1', '1', '1', '2', '2', '3' ), array_column( $baru = isi_tabel( 'unit' ), 'jenis_id' ) );
	sama( array( 'Router', 'Router', 'Router', 'Router', 'Café', 'Café', 'Proyektor' ), array_column( $baru, 'nama' ), 'K-1' );
	foreach ( $baru as $ke => $unit ) {
		unset( $unit['jenis_id'], $unit['nama'], $lama[ $ke ]['nama'] );
		sama( $lama[ $ke ], $unit );
	}
	sama( $pinjaman, isi_tabel( 'pinjaman' ) );
	sama( $barang, isi_tabel( 'kelengkapan_unit' ) );
	sama( 0, jumlah_baris( 'kelengkapan_jenis' ), 'kelengkapan baku tidak ditebak' );
	sama( 'tidak', isi_tabel( 'jenis' )[0]['izin'] );
	sama( array( 'tersedia', 'diarsipkan', 'dipinjam', 'hilang' ), array_map( fn( $id ) => status( $id ), array( $aktif, $arsip, (int) Pinjaman\ambil( $pinjam )->unit_id, (int) Pinjaman\ambil( $raib )->unit_id ) ) );

	$jenis = isi_tabel( 'jenis' );
	$log   = jumlah_baris( 'log' );
	sama( Database\VERSI, perbarui_dari( '4' ), 'dijalankan lagi' );
	sama( $jenis, isi_tabel( 'jenis' ) );
	sama( $baru, isi_tabel( 'unit' ) );
	sama( $log, jumlah_baris( 'log' ) );
} );

tes( 'Versi tidak dicatat selama masih ada unit tanpa jenis', function () {
	unit_baru( 'Satu' );
	unit_versi_4( array( 1 => 'Router' ) );
	// Meniru langkah pengisian yang tidak mengenai satu baris pun.
	$mandul = static fn( string $kueri ) => str_starts_with( $kueri, 'UPDATE' ) && str_contains( $kueri, 'JOIN' ) ? $kueri . ' AND 1 = 0' : $kueri;
	add_filter( 'query', $mandul );
	$catatan = ini_set( 'error_log', '/dev/null' ); // Catatan gagalnya memang diharapkan.
	try {
		sama( null, perbarui_dari( '4' ) );
	} finally {
		ini_set( 'error_log', (string) $catatan );
		remove_filter( 'query', $mandul );
	}
	sama( 0, jumlah_baris( 'jenis' ), 'batal semua' );
	sama( Database\VERSI, perbarui_dari( '4' ), 'dicoba lagi berhasil' );
	sama( isi_tabel( 'jenis' )[0]['id'], Unit\ambil( 1 )->jenis_id );
} );

tes( 'K-1 mengganti nama jenis ikut mengganti nama semua unitnya', function () {
	$satu  = unit_baru( 'Satu' );
	$dua   = unit_baru( 'Dua' );
	$jenis = (int) Unit\ambil( $satu )->jenis_id;
	Unit\arsipkan( $dua );
	pinjam( $satu );
	jenis_baru( array( 'nama' => 'Proyektor' ) );

	ditolak( fn() => Jenis\simpan( $jenis, isian_jenis( array( 'nama' => 'proyektor' ) ) ), 'sudah ada' );
	sama( 'Router latihan', Unit\ambil( $satu )->nama );

	Jenis\simpan( $jenis, isian_jenis( array( 'nama' => 'Router Baru' ) ) );
	sama( array( 'Router Baru', 'Router Baru' ), array( Unit\ambil( $satu )->nama, Unit\ambil( $dua )->nama ) );
	$cari = fn( $kata ) => count( Pinjaman\saring( Pinjaman\yang_diurus(), '', $kata ) );
	sama( array( 1, 0 ), array( $cari( 'router baru' ), $cari( 'router latihan' ) ) );
} );

tes( 'K-1 unit wajib punya jenis yang masih aktif', function () {
	Tempat\simpan( 0, 'Jurusan' );
	$jenis = jenis_baru();
	ditolak( fn() => Unit\tambah( isian_unit( array( 'jenis_id' => 0 ) ) ), 'Pilih jenis' );
	Jenis\arsipkan( $jenis );
	ditolak( fn() => Unit\tambah( isian_unit( array( 'jenis_id' => $jenis ) ) ), 'Pilih jenis' );
	sama( 0, jumlah_baris( 'unit' ) );
} );

tes( 'K-2 isian jenis diperiksa', function () {
	$satu = Jenis\ambil( jenis_baru( array( 'nama' => 'Router', 'merek' => ' ', 'maks_per_orang' => '3', 'izin' => 'semua' ) ) );
	sama( array( null, '3', 'semua', 'unit', null ), array( $satu->merek, $satu->maks_per_orang, $satu->izin, $satu->cara_catat, $satu->kategori_id ) );
	sama( null, Jenis\ambil( jenis_baru( array( 'nama' => 'Lain' ) ) )->maks_per_orang );
	ditolak( fn() => jenis_baru( array( 'nama' => ' ' ) ), 'Nama jenis wajib diisi' );
	ditolak( fn() => jenis_baru( array( 'nama' => 'A', 'izin' => 'bebas' ) ), 'izin' );
	foreach ( array( '0', '-1', 'tiga', '10000' ) as $salah ) {
		ditolak( fn() => jenis_baru( array( 'nama' => 'A', 'maks_per_orang' => $salah ) ), 'Paling banyak per orang' );
	}
	ditolak( fn() => jenis_baru( array( 'nama' => 'A', 'kategori_id' => 99 ) ), 'Kategori' );
	sama( 2, jumlah_baris( 'jenis' ) );
} );

tes( 'K-4 mengubah kelengkapan baku tidak mengubah unit yang sudah ada', function () {
	Tempat\simpan( 0, 'Jurusan' );
	$jenis = jenis_baru( array( 'kelengkapan' => array( array( 'nama' => 'Adaptor', 'jumlah' => 1 ) ) ) );
	$html  = isi_halaman( fn() => Admin\tampilkan_form_unit( 0, 0, $jenis ) );
	sama( true, str_contains( $html, 'value="Adaptor"' ), 'form terisi kelengkapan baku' );
	$unit = Unit\tambah( isian_unit( array( 'jenis_id' => $jenis, 'kelengkapan' => array( array( 'nama' => 'Adaptor', 'jumlah' => 1 ) ) ) ) );

	Jenis\simpan( $jenis, isian_jenis( array( 'kelengkapan' => array( array( 'nama' => 'Antena', 'jumlah' => 2 ) ) ) ) );
	sama( array( 'Antena' => 2 ), array_map( 'intval', array_column( Jenis\kelengkapan( $jenis ), 'jumlah', 'nama' ) ) );
	sama( array( 'Adaptor' => 1 ), kelengkapan_unit( $unit ) );
} );

tes( 'K-5 sepuluh unit berurutan, masing-masing dengan kelengkapannya', function () {
	Tempat\simpan( 0, 'Jurusan' );
	sama( 10, count( Unit\tambah_banyak( isian_unit( array( 'nomor' => 'RTR-01' ) ), 10 ) ) );
	sama( array( 'RTR-01', 'RTR-02', 'RTR-09', 'RTR-10' ), array_values( array_intersect_key( array_column( isi_tabel( 'unit' ), 'nomor' ), array_flip( array( 0, 1, 8, 9 ) ) ) ) );
	sama( 20, jumlah_baris( 'kelengkapan_unit' ) );
	sama( 10, jumlah_log( 'tambah' ) - 1 - 1, 'satu log per unit, selain tempat dan jenis' );
	sama( array( 'Lab 9', 'Lab 10' ), Unit\nomor_berurutan( 'Lab 9', 2 ) );
} );

tes( 'K-5 satu nomor sudah dipakai: semuanya batal dan nomornya disebut', function () {
	unit_baru( 'RTR-04' );
	$sebelum = array( jumlah_baris( 'unit' ), jumlah_baris( 'kelengkapan_unit' ), jumlah_baris( 'log' ) );
	ditolak( fn() => Unit\tambah_banyak( isian_unit( array( 'nomor' => 'RTR-01' ) ), 10 ), 'RTR-04' );
	sama( $sebelum, array( jumlah_baris( 'unit' ), jumlah_baris( 'kelengkapan_unit' ), jumlah_baris( 'log' ) ) );
} );

tes( 'K-5 jumlah dan bentuk nomornya dibatasi', function () {
	Tempat\simpan( 0, 'Jurusan' );
	ditolak( fn() => Unit\tambah_banyak( isian_unit( array( 'nomor' => 'RTR-01' ) ), 51 ), '50' );
	ditolak( fn() => Unit\tambah_banyak( isian_unit( array( 'nomor' => 'RTR-01' ) ), 0 ), '50' );
	ditolak( fn() => Unit\tambah_banyak( isian_unit( array( 'nomor' => 'Router' ) ), 2 ), 'diakhiri angka' );
	ditolak( fn() => Unit\tambah_banyak( isian_unit( array( 'nomor' => str_repeat( '9', 30 ) ) ), 2 ), 'angka' );
	sama( 0, jumlah_baris( 'unit' ) );
	sama( 1, count( Unit\tambah_banyak( isian_unit( array( 'nomor' => 'Router' ) ), 1 ) ), 'satu unit tidak perlu angka' );
} );

tes( 'K-6 jenis tidak bisa diarsipkan selama ada unit aktif', function () {
	$unit  = unit_baru();
	$jenis = (int) Unit\ambil( $unit )->jenis_id;
	ditolak( fn() => Jenis\arsipkan( $jenis ), 'unit aktif' );
	Unit\arsipkan( $unit );
	Jenis\arsipkan( $jenis );
	sama( array(), Jenis\daftar() );
	sama( array( (string) $jenis ), array_column( Jenis\daftar( true ), 'id' ) );
	ditolak( fn() => Jenis\simpan( $jenis, isian_jenis() ), 'diarsipkan' );
	ditolak( fn() => Jenis\arsipkan( $jenis ), 'sudah diarsipkan' );
} );

tes( 'Kategori: nama unik, ikon dikenal, hanya dihapus kalau tidak dipakai', function () {
	$id = Kategori\simpan( 0, 'Jaringan', 'networking' );
	ditolak( fn() => Kategori\simpan( 0, 'jaringan', 'networking' ), 'sudah ada' );
	ditolak( fn() => Kategori\simpan( 0, 'Lain', 'ikon-asal' ), 'ikon' );
	$jenis = jenis_baru( array( 'kategori_id' => $id ) );
	ditolak( fn() => Kategori\hapus( $id ), 'masih dipakai' );
	Jenis\simpan( $jenis, isian_jenis( array( 'kategori_id' => 0 ) ) );
	Kategori\hapus( $id );
	sama( 0, jumlah_baris( 'kategori' ) );
	ditolak( fn() => Kategori\hapus( $id ), 'tidak ditemukan' );
} );

tes( 'Daftar Barang menghitung unit tersedia tanpa kueri per baris', function () {
	global $wpdb;
	Tempat\simpan( 0, 'Jurusan' );
	$kategori = Kategori\simpan( 0, 'Jaringan', 'networking' );
	$jenis    = jenis_baru( array( 'nama' => 'Router', 'kategori_id' => $kategori ) );
	$unit     = Unit\tambah_banyak( isian_unit( array( 'nomor' => 'RTR-01', 'jenis_id' => $jenis ) ), 6 );
	pinjam( $unit[0] );
	pinjaman_hilang( $unit[1] );
	Unit\arsipkan( $unit[2] );
	$halaman = fn() => isi_halaman( fn() => Admin\halaman_unit() );
	$html    = $halaman();
	sama( true, str_contains( $html, '3 tersedia dari 5 unit' ), $html );
	sama( true, str_contains( $html, 'siluet/router.svg' ), 'siluet untuk yang belum punya foto' );

	$hitung = static function () use ( $wpdb, $halaman ): int {
		$awal = $wpdb->num_queries;
		$halaman();
		return $wpdb->num_queries - $awal;
	};
	dengan_media( function () use ( $hitung, $jenis ) {
		// Halaman PIKAT ikut ditiru, supaya alamatnya terbaca dari cache seperti di situs asli.
		wp_insert_post( array( 'import_id' => (int) get_option( Halaman\OPSI ), 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'PIKAT' ) );
		Jenis\simpan( $jenis, isian_jenis( array( 'nama' => 'Router' ) ), gambar_tes( 'imagepng' ) );
		wp_cache_flush();
		$hitung();
		wp_cache_flush();
		$satu = $hitung();
		foreach ( range( 1, 4 ) as $i ) {
			jenis_baru( array( 'nama' => 'Jenis ' . $i ), gambar_tes( 'imagepng' ) );
		}
		wp_cache_flush();
		sama( $satu, $hitung() );
	} );
} );

tes( 'Jenis dicari dari nama, merek, kategori, atau nomor unitnya', function () {
	unit_baru( 'RTR-77' );
	jenis_baru( array( 'nama' => 'Proyektor', 'merek' => 'Contoh 100%', 'kategori_id' => Kategori\simpan( 0, 'Ruang kelas', 'camera' ) ) );
	$cari = fn( string $kata ) => array_column( Jenis\daftar( false, $kata ), 'nama' );
	sama( array( 'Router latihan' ), $cari( 'rtr-77' ) );
	sama( array( 'Proyektor' ), $cari( '100%' ) );
	sama( array( 'Proyektor' ), $cari( 'kelas' ) );
	sama( array( 'Proyektor', 'Router latihan' ), $cari( '' ) );
	sama( array(), $cari( '_%_%' . 'x' ) );
} );

tes( 'Halaman jenis menampilkan semua unit, dan alamat unit lama tetap jalan', function () {
	$jahat = '<script>alert(1)</script>';
	$aktif = unit_baru( 'Satu' );
	$arsip = unit_baru( 'Dua' );
	Unit\arsipkan( $arsip );
	$jenis = (int) Unit\ambil( $aktif )->jenis_id;
	Jenis\simpan( $jenis, isian_jenis( array( 'nama' => $jahat, 'merek' => $jahat, 'spesifikasi' => $jahat, 'kategori_id' => Kategori\simpan( 0, $jahat, 'camera' ), 'kelengkapan' => array( array( 'nama' => $jahat, 'jumlah' => 1 ) ) ) ) );
	foreach ( array( array(), array( 'tampil' => 'jenis', 'id' => $jenis ), array( 'tampil' => 'ubah-jenis', 'id' => $jenis ), array( 'tampil' => 'arsipkan-jenis', 'id' => $jenis ), array( 'tampil' => 'kategori' ), array( 'tampil' => 'tambah' ), array( 'tampil' => 'tambah', 'jenis_id' => $jenis ), array( 'tampil' => 'tambah', 'dari' => $aktif ), array( 'tampil' => 'lihat', 'id' => $aktif ), array( 'tampil' => 'ubah', 'id' => $aktif ) ) as $alamat ) {
		$_GET = $alamat;
		try {
			$html = isi_halaman( fn() => Admin\halaman_unit() );
		} finally {
			$_GET = array();
		}
		sama( false, str_contains( $html, '<script>alert' ), wp_json_encode( $alamat ) );
		sama( true, str_contains( $html, '&lt;script&gt;alert(1)' ), wp_json_encode( $alamat ) );
		sama( false, str_contains( $html, 'cara_catat' ), 'stok baru ada di Paket E' );
	}
	$html = isi_halaman( fn() => Admin\tampilkan_jenis( $jenis ) );
	sama( array( true, true ), array( str_contains( $html, '>Satu<' ), str_contains( $html, '>Dua<' ) ) );
} );

tes( 'Form jenis dan unit menyimpan lewat penangannya', function () {
	Tempat\simpan( 0, 'Jurusan' );
	$isi = array( 'nama' => 'Router', 'izin' => 'khusus', 'maks_per_orang' => '', 'kelengkapan' => array( array( 'nama' => 'Adaptor', 'jumlah' => '1' ) ) );
	sama( 'success', kirim_form( 'pikat_simpan_jenis', $isi )['jenis'] );
	$gagal = kirim_form( 'pikat_simpan_jenis', $isi );
	sama( array( 'error', 'Router' ), array( $gagal['jenis'], $gagal['isian']['nama'] ) );
	sama( 'success', kirim_form( 'pikat_simpan_kategori', array( 'nama' => 'Jaringan', 'ikon' => 'networking' ) )['jenis'] );
	sama( 'success', kirim_form( 'pikat_hapus_kategori', array( 'id' => 1 ) )['jenis'] );

	$unit  = array( 'jenis_id' => 1, 'nomor' => 'RTR-01', 'jumlah_unit' => '3', 'tempat_asal_id' => 1, 'kelengkapan' => $isi['kelengkapan'] );
	$hasil = kirim_form( 'pikat_simpan_unit', $unit );
	sama( true, str_contains( $hasil['teks'], 'RTR-01 sampai RTR-03' ), $hasil['teks'] );
	$gagal = kirim_form( 'pikat_simpan_unit', $unit );
	sama( array( 'error', 1, 3 ), array( $gagal['jenis'], $gagal['isian']['jenis_id'], $gagal['isian']['jumlah_unit'] ) );
	sama( 3, jumlah_baris( 'unit' ) );
	sama( 'error', kirim_form( 'pikat_arsipkan_jenis', array( 'id' => 1 ) )['jenis'] );
} );

tes( 'Kiriman yang melebihi batas PHP dijelaskan, bukan halaman kosong', function () {
	$_SERVER['CONTENT_LENGTH'] = '99999999';
	try {
		$hasil = kirim_form( 'pikat_simpan_jenis', array() );
	} finally {
		unset( $_SERVER['CONTENT_LENGTH'] );
	}
	sama( 'error', $hasil['jenis'] );
	sama( true, str_contains( $hasil['teks'], size_format( wp_max_upload_size() ) ), $hasil['teks'] );
	sama( 0, jumlah_baris( 'jenis' ) );
} );

tes( 'K-7 foto kehilangan lokasi, arahnya dibetulkan, dan ukurannya dikecilkan', function () {
	dengan_media( function () {
		$asal = foto_hp();
		$exif = exif_read_data( $asal );
		sama( array( true, 6 ), array( isset( $exif['GPSLatitude'], $exif['GPSLongitude'] ), $exif['Orientation'] ), 'bahan tesnya benar berisi GPS' );
		sama( 'WP_Image_Editor_GD', Foto\pilih_editor( 'image/jpeg' ) );
		foreach ( array( 'WP_Image_Editor_GD', 'WP_Image_Editor_Imagick' ) as $editor ) {
			if ( ! $editor::supports_mime_type( 'image/jpeg' ) ) {
				continue; // Imagick di image wordpress:cli dipasang tanpa JPEG. Di image situsnya ada.
			}
			$id   = Foto\simpan( $asal, 'Router', $editor );
			$path = get_attached_file( $id );
			sama( array( 640, 1280 ), array_slice( getimagesize( $path ), 0, 2 ), $editor );
			sama( true, count( berkas_unggahan() ) >= 3, 'ukuran kecil ikut dibuat' );
			foreach ( berkas_unggahan() as $berkas ) {
				$isi = file_get_contents( $berkas );
				sama( false, array_key_exists( 'GPSLatitude', (array) @exif_read_data( $berkas ) ), $berkas );
				foreach ( array( "Exif\0", '<?php', 'http://ns.adobe.com' ) as $sisa ) {
					sama( false, str_contains( $isi, $sisa ), $editor . ' ' . $sisa );
				}
			}
			Foto\hapus( $id );
			sama( array(), berkas_unggahan(), 'tidak ada berkas tertinggal' );
		}
	} );
} );

tes( 'Hanya JPEG, PNG, dan WebP yang diterima, dilihat dari isinya', function () {
	dengan_media( function () {
		foreach ( array( 'imagejpeg' => 'image/jpeg', 'imagepng' => 'image/png', 'imagewebp' => 'image/webp' ) as $fungsi => $mime ) {
			$id = Foto\simpan( gambar_tes( $fungsi ), 'Router' );
			sama( $mime, get_post_mime_type( $id ) );
			sama( array( 60, 40 ), array_slice( getimagesize( get_attached_file( $id ) ), 0, 2 ), 'gambar kecil tidak dibesarkan' );
			Foto\hapus( $id );
		}
		$salah = array(
			'php'       => '<?php echo 1;',
			'php jpeg'  => "\xFF\xD8\xFF\xE0<?php echo 1;",
			'svg'       => '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
			'gif'       => file_get_contents( gambar_tes( 'imagegif' ) ),
			'kosong'    => '',
			'terpotong' => substr( file_get_contents( gambar_tes( 'imagepng', 300, 300 ) ), 0, 60 ),
		);
		foreach ( $salah as $nama => $isi ) {
			ditolak( fn() => Foto\simpan( berkas_tes( $isi ), $nama ), 'JPEG, PNG, atau WebP' );
		}
		sama( array(), berkas_unggahan() );
	} );
} );

tes( 'Mengganti dan menghapus foto membersihkan berkas lama, kecuali yang bukan dari PIKAT', function () {
	dengan_media( function () {
		$id   = jenis_baru( array(), gambar_tes( 'imagejpeg' ) );
		$satu = (int) Jenis\ambil( $id )->foto_id;
		sama( true, $satu > 0 );
		Jenis\simpan( $id, isian_jenis() );
		sama( $satu, (int) Jenis\ambil( $id )->foto_id, 'tanpa berkas baru, fotonya tetap' );

		Jenis\simpan( $id, isian_jenis(), gambar_tes( 'imagewebp' ) );
		$dua = (int) Jenis\ambil( $id )->foto_id;
		sama( array( true, null ), array( $dua !== $satu, get_post( $satu ) ) );
		sama( array( get_attached_file( $dua ) ), berkas_unggahan() );

		Jenis\simpan( $id, isian_jenis(), null, true );
		sama( array( null, null, array() ), array( Jenis\ambil( $id )->foto_id, get_post( $dua ), berkas_unggahan() ) );

		// Foto milik situs, misalnya dipasang lewat kode lain.
		$milik_situs = Foto\simpan( gambar_tes( 'imagejpeg' ), 'Milik situs' );
		delete_post_meta( $milik_situs, Foto\PENANDA );
		Database\perbarui( 'jenis', array( 'foto_id' => $milik_situs ), array( 'id' => $id ) );
		Jenis\simpan( $id, isian_jenis(), null, true );
		sama( array( null, true ), array( Jenis\ambil( $id )->foto_id, null !== get_post( $milik_situs ) ) );
	} );
} );

tes( 'Foto baru dibersihkan kalau jenisnya gagal disimpan', function () {
	dengan_media( function () {
		$id   = jenis_baru( array( 'nama' => 'Router' ), gambar_tes( 'imagejpeg' ) );
		$foto = berkas_unggahan();
		ditolak( fn() => jenis_baru( array( 'nama' => 'router' ), gambar_tes( 'imagepng' ) ), 'sudah ada' );
		ditolak( fn() => Jenis\simpan( $id, isian_jenis( array( 'nama' => 'Router', 'kategori_id' => 99 ) ), gambar_tes( 'imagepng' ) ), 'Kategori' );
		sama( $foto, berkas_unggahan() );
		sama( 1, count( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'fields' => 'ids', 'numberposts' => -1 ) ) ) );
	} );
} );

tes( 'Petugas tetap tidak punya akses ke Media Library', function () {
	sama( false, get_role( 'pikat_petugas' )->has_cap( 'upload_files' ) );
} );
