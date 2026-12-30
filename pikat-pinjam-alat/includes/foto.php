<?php
/**
 * Foto jenis barang di Media Library (K-7), dan foto kerusakan di database (M-5).
 *
 * Berkas asli dari HP tidak pernah dipindah ke folder uploads. Gambarnya dibaca,
 * dikecilkan, lalu ditulis sebagai berkas baru. Lokasi GPS dan kode yang
 * disisipkan di metadata jadi tidak ikut.
 */

namespace Pikat\Foto;

use Pikat\Gagal;

defined( 'ABSPATH' ) || exit;

const SISI_TERPANJANG = 1280;

/** Membuka gambar butuh 4 byte per piksel. Di atas ini, memori PHP bisa habis. */
const PIKSEL_MAKSIMAL = 40000000;

const AKHIRAN = array(
	'image/jpeg' => 'jpg',
	'image/png'  => 'png',
	'image/webp' => 'webp',
);

/** Foto kerusakan di database paling besar 500 KB (M-5). */
const BYTE_MAKSIMAL = 512000;

/** Sisi terpanjang dan mutu yang dicoba sampai muat. Yang keempat cukup untuk foto penuh bintik. */
const PERCOBAAN = array( array( SISI_TERPANJANG, 82 ), array( SISI_TERPANJANG, 65 ), array( 1024, 65 ), array( 1024, 55 ), array( 800, 45 ) );

const AWALAN_SEMENTARA = 'pikat-kasus-';

/** Menandai foto yang diunggah lewat PIKAT. Selain itu tidak boleh dihapus PIKAT. */
const PENANDA = '_pikat_foto';

/**
 * @param string $sumber Letak berkas yang baru diunggah.
 * @param string $editor Kelas pengolah gambar. Kosong berarti dipilihkan.
 * @return int ID di Media Library.
 */
function simpan( string $sumber, string $judul, string $editor = '' ): int {
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$mime   = periksa_isi( $sumber );
	$folder = wp_upload_dir();
	if ( $folder['error'] ) {
		throw gagal_ditulis();
	}
	// Nama acak, karena nama berkas dari HP bisa memuat tanggal atau nama orang.
	$nama  = wp_unique_filename( $folder['path'], 'pikat-' . strtolower( wp_generate_password( 12, false ) ) . '.' . AKHIRAN[ $mime ] );
	$hasil = tulis_bersih( $sumber, $folder['path'] . '/' . $nama, $mime, $editor ? $editor : pilih_editor( $mime ) );

	$id = wp_insert_attachment(
		wp_slash(
			array(
				'post_title'     => $judul,
				'post_mime_type' => $hasil['mime-type'],
				'guid'           => $folder['url'] . '/' . $hasil['file'],
			)
		),
		$hasil['path'],
		0,
		true
	);
	if ( is_wp_error( $id ) ) {
		wp_delete_file( $hasil['path'] );
		throw gagal_ditulis();
	}
	add_post_meta( $id, PENANDA, '1' );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $hasil['path'] ) );
	return $id;
}

/**
 * Untuk foto yang tidak boleh punya alamat umum. Hasilnya tidak pernah masuk folder uploads.
 *
 * @param string $sumber Letak berkas yang baru diunggah.
 * @param string $editor Kelas pengolah gambar. Kosong berarti dipilihkan.
 * @return string Isi JPEG tanpa metadata, paling besar BYTE_MAKSIMAL.
 */
function isi_jpeg( string $sumber, string $editor = '' ): string {
	$mime   = periksa_isi( $sumber );
	$editor = $editor ? $editor : pilih_editor( $mime );
	$tujuan = get_temp_dir() . AWALAN_SEMENTARA . strtolower( wp_generate_password( 20, false ) ) . '.jpg';
	$mutu   = 0;
	// Lewat filter, karena WordPress mengembalikan mutunya ke bawaan saat PNG disimpan jadi JPEG.
	$atur_mutu = static function () use ( &$mutu ): int {
		return $mutu;
	};
	add_filter( 'wp_editor_set_quality', $atur_mutu, PHP_INT_MAX );
	add_filter( 'jpeg_quality', $atur_mutu, PHP_INT_MAX );
	// Sebagian situs mengubah semua gambar ke WebP.
	add_filter( 'image_editor_output_format', '__return_empty_array', PHP_INT_MAX );
	$tertulis = array( $tujuan );
	try {
		foreach ( PERCOBAAN as list( $sisi, $mutu ) ) {
			$hasil      = tulis_bersih( $sumber, $tujuan, 'image/jpeg', $editor, $sisi );
			$tertulis[] = $hasil['path'];
			clearstatcache( true, $hasil['path'] );
			if ( filesize( $hasil['path'] ) <= BYTE_MAKSIMAL ) {
				return (string) file_get_contents( $hasil['path'] );
			}
		}
	} finally {
		remove_filter( 'wp_editor_set_quality', $atur_mutu, PHP_INT_MAX );
		remove_filter( 'jpeg_quality', $atur_mutu, PHP_INT_MAX );
		remove_filter( 'image_editor_output_format', '__return_empty_array', PHP_INT_MAX );
		// Nama jadinya bisa berbeda dari yang diminta, jadi keduanya dihapus.
		array_map( 'wp_delete_file', array_unique( $tertulis ) );
	}
	throw new Gagal( __( 'Fotonya tetap terlalu besar setelah dikecilkan. Potret ulang dengan ukuran lebih kecil.', 'pikat-pinjam-alat' ) );
}

/** Aman dipanggil dengan ID kosong, atau dengan foto yang sudah dihapus admin. */
function hapus( ?int $id ): void {
	if ( $id && '1' === get_post_meta( $id, PENANDA, true ) ) {
		wp_delete_attachment( $id, true );
	}
}

/** Dilihat dari isinya. Akhiran nama dan jenis yang dikirim browser bisa dipalsukan. */
function periksa_isi( string $sumber ): string {
	// Di bawah 12 byte tidak mungkin gambar, dan PHP mencatat peringatan saat mencoba membacanya.
	$ukuran = filesize( $sumber ) < 12 ? false : wp_getimagesize( $sumber );
	if ( ! $ukuran || ! isset( AKHIRAN[ $ukuran['mime'] ] ) || $ukuran[0] < 1 || $ukuran[1] < 1 ) {
		throw bukan_foto();
	}
	if ( $ukuran[0] * $ukuran[1] > PIKSEL_MAKSIMAL ) {
		/* translators: %d: jumlah megapiksel. */
		throw new Gagal( sprintf( __( 'Foto ini lebih dari %d megapiksel. Kecilkan dulu, atau potret ulang dengan ukuran lebih kecil.', 'pikat-pinjam-alat' ), PIKSEL_MAKSIMAL / 1000000 ) );
	}
	return $ukuran['mime'];
}

/** GD didahulukan karena sama sekali tidak menyalin metadata. */
function pilih_editor( string $mime ): string {
	require_once ABSPATH . WPINC . '/class-wp-image-editor.php';
	require_once ABSPATH . WPINC . '/class-wp-image-editor-gd.php';
	require_once ABSPATH . WPINC . '/class-wp-image-editor-imagick.php';
	foreach ( array( 'WP_Image_Editor_GD', 'WP_Image_Editor_Imagick' ) as $kelas ) {
		if ( $kelas::test() && $kelas::supports_mime_type( $mime ) ) {
			return $kelas;
		}
	}
	throw new Gagal( __( 'Hosting ini belum bisa mengolah gambar. Simpan tanpa foto dulu.', 'pikat-pinjam-alat' ) );
}

/** @return array Hasil WP_Image_Editor::save(): path, file, mime-type. */
function tulis_bersih( string $sumber, string $tujuan, string $mime, string $kelas, int $sisi = SISI_TERPANJANG ): array {
	pilih_editor( $mime ); // Memuat kelasnya.
	$gambar = new $kelas( $sumber );
	$dibuka = $gambar->load();
	if ( is_wp_error( $dibuka ) ) {
		throw bukan_foto();
	}
	// Dikecilkan dulu baru diputar, supaya tidak ada dua gambar besar di memori.
	$ukuran = $gambar->get_size();
	if ( max( $ukuran ) > $sisi && is_wp_error( $gambar->resize( $sisi, $sisi ) ) ) {
		throw gagal_ditulis();
	}
	// Arah foto tersimpan di metadata yang akan hilang, jadi gambarnya diputar sungguhan.
	$gambar->maybe_exif_rotate();
	$hasil = $gambar->save( $tujuan, $mime );
	if ( is_wp_error( $hasil ) ) {
		wp_delete_file( $tujuan );
		throw gagal_ditulis();
	}
	if ( 'WP_Image_Editor_Imagick' === $kelas ) {
		buang_metadata( $hasil['path'] );
	}
	return $hasil;
}

/** WordPress sengaja mempertahankan EXIF saat memakai Imagick, termasuk lokasi GPS. */
function buang_metadata( string $berkas ): void {
	try {
		$gambar = new \Imagick( $berkas );
		$gambar->stripImage();
		$gambar->writeImage( $berkas );
	} catch ( \ImagickException $e ) {
		wp_delete_file( $berkas );
		throw gagal_ditulis();
	}
}

function bukan_foto(): Gagal {
	return new Gagal( __( 'Fotonya tidak bisa dibaca. Pakai JPEG, PNG, atau WebP.', 'pikat-pinjam-alat' ) );
}

function gagal_ditulis(): Gagal {
	return new Gagal( __( 'Fotonya belum bisa disimpan di server. Coba lagi, atau simpan tanpa foto dulu.', 'pikat-pinjam-alat' ) );
}
