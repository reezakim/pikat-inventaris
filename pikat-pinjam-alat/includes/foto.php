<?php
/**
 * Foto jenis barang di Media Library (K-7).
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
	throw new Gagal( __( 'Hosting ini belum bisa mengolah gambar. Simpan jenisnya tanpa foto dulu.', 'pikat-pinjam-alat' ) );
}

/** @return array Hasil WP_Image_Editor::save(): path, file, mime-type. */
function tulis_bersih( string $sumber, string $tujuan, string $mime, string $kelas ): array {
	pilih_editor( $mime ); // Memuat kelasnya.
	$gambar = new $kelas( $sumber );
	$dibuka = $gambar->load();
	if ( is_wp_error( $dibuka ) ) {
		throw bukan_foto();
	}
	// Dikecilkan dulu baru diputar, supaya tidak ada dua gambar besar di memori.
	$ukuran = $gambar->get_size();
	if ( max( $ukuran ) > SISI_TERPANJANG && is_wp_error( $gambar->resize( SISI_TERPANJANG, SISI_TERPANJANG ) ) ) {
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
