<?php
/**
 * Kategori barang. Ikonnya dipakai untuk jenis yang belum punya foto.
 */

namespace Pikat\Kategori;

use Pikat\Database;
use Pikat\Gagal;
use Pikat\Teks;

defined( 'ABSPATH' ) || exit;

/** Nama Dashicons bawaan WordPress, tanpa awalan dashicons-. */
const IKON = array( 'networking', 'laptop', 'video-alt2', 'camera', 'microphone', 'lightbulb', 'performance', 'admin-tools', 'printer', 'archive' );

const IKON_UMUM = 'archive';

/** Beserta jumlah jenis yang memakainya, termasuk yang diarsipkan. */
function daftar(): array {
	global $wpdb;
	return $wpdb->get_results(
		$wpdb->prepare(
			'SELECT k.*, ( SELECT COUNT(*) FROM %i j WHERE j.kategori_id = k.id ) AS dipakai FROM %i k ORDER BY k.nama',
			Database\tabel( 'jenis' ),
			Database\tabel( 'kategori' )
		)
	);
}

function ambil( int $id ): ?object {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Database\tabel( 'kategori' ), $id ) );
}

/**
 * @param int $id 0 untuk kategori baru.
 * @return int ID kategori.
 */
function simpan( int $id, string $nama, string $ikon ): int {
	$nama = Teks\wajib( $nama, __( 'Nama kategori', 'pikat-pinjam-alat' ), 191 );
	if ( ! in_array( $ikon, IKON, true ) ) {
		throw new Gagal( __( 'Pilih ikon dari daftar.', 'pikat-pinjam-alat' ) );
	}
	return Database\transaksi(
		static function () use ( $id, $nama, $ikon ): int {
			if ( 0 === $id ) {
				return tulis_baru( $nama, $ikon );
			}
			kunci( $id );
			Database\perbarui( 'kategori', compact( 'nama', 'ikon' ), array( 'id' => $id ), pesan_ganda( $nama ) );
			Database\catat( 'ubah', 'kategori', $id );
			return $id;
		}
	);
}

/** Tanpa transaksi sendiri, supaya bisa tersimpan bersama barang yang diimpor. */
function tulis_baru( string $nama, string $ikon = IKON_UMUM ): int {
	$id = Database\sisip( 'kategori', compact( 'nama', 'ikon' ), pesan_ganda( $nama ) );
	Database\catat( 'tambah', 'kategori', $id );
	return $id;
}

function pesan_ganda( string $nama ): string {
	/* translators: %s: nama kategori. */
	return sprintf( __( 'Kategori "%s" sudah ada. Pakai nama lain.', 'pikat-pinjam-alat' ), $nama );
}

function hapus( int $id ): void {
	Database\transaksi(
		static function () use ( $id ): void {
			global $wpdb;
			// Menyimpan jenis juga mengunci kategorinya, jadi tidak ada jenis yang menyelip setelah dihitung.
			$kategori = kunci( $id );
			$dipakai  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE kategori_id = %d', Database\tabel( 'jenis' ), $id ) );
			if ( $dipakai ) {
				/* translators: 1: nama kategori, 2: jumlah jenis. */
				throw new Gagal( sprintf( __( 'Kategori %1$s masih dipakai %2$d jenis. Pindahkan dulu jenisnya.', 'pikat-pinjam-alat' ), $kategori->nama, $dipakai ) );
			}
			Database\hapus( 'kategori', array( 'id' => $id ) );
			Database\catat( 'hapus', 'kategori', $id );
		}
	);
}

function kunci( int $id ): object {
	return Database\kunci_baris( 'kategori', $id, __( 'Kategori tidak ditemukan. Mungkin baru saja dihapus.', 'pikat-pinjam-alat' ) );
}

function nama_ikon( string $ikon ): string {
	return array(
		'networking'  => __( 'Jaringan', 'pikat-pinjam-alat' ),
		'laptop'      => __( 'Komputer', 'pikat-pinjam-alat' ),
		'video-alt2'  => __( 'Proyektor dan video', 'pikat-pinjam-alat' ),
		'camera'      => __( 'Kamera', 'pikat-pinjam-alat' ),
		'microphone'  => __( 'Suara', 'pikat-pinjam-alat' ),
		'lightbulb'   => __( 'Listrik', 'pikat-pinjam-alat' ),
		'performance' => __( 'Alat ukur', 'pikat-pinjam-alat' ),
		'admin-tools' => __( 'Perkakas', 'pikat-pinjam-alat' ),
		'printer'     => __( 'Printer', 'pikat-pinjam-alat' ),
		'archive'     => __( 'Lainnya', 'pikat-pinjam-alat' ),
	)[ $ikon ];
}
