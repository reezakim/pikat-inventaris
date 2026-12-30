<?php
/**
 * Tempat penyimpanan alat.
 */

namespace Pikat\Tempat;

use Pikat\Database;
use Pikat\Gagal;
use Pikat\Teks;

defined( 'ABSPATH' ) || exit;

function daftar( bool $hanya_aktif = false ): array {
	global $wpdb;
	return $wpdb->get_results(
		$wpdb->prepare( 'SELECT * FROM %i WHERE aktif >= %d ORDER BY aktif DESC, nama', Database\tabel( 'tempat' ), $hanya_aktif ? 1 : 0 )
	);
}

function ambil( int $id ): ?object {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Database\tabel( 'tempat' ), $id ) );
}

/**
 * @param int $id 0 untuk tempat baru.
 * @return int ID tempat.
 */
function simpan( int $id, string $nama, bool $aktif = true ): int {
	$nama = Teks\wajib( $nama, __( 'Nama tempat', 'pikat-pinjam-alat' ), 191 );
	return Database\transaksi(
		static function () use ( $id, $nama, $aktif ): int {
			if ( 0 === $id ) {
				return tulis_baru( $nama, $aktif );
			}
			kunci( $id );
			Database\perbarui( 'tempat', data( $nama, $aktif ), array( 'id' => $id ), pesan_ganda( $nama ) );
			Database\catat( 'ubah', 'tempat', $id );
			return $id;
		}
	);
}

/** Tanpa transaksi sendiri, supaya bisa tersimpan bersama barang yang diimpor. */
function tulis_baru( string $nama, bool $aktif = true ): int {
	$id = Database\sisip( 'tempat', data( $nama, $aktif ), pesan_ganda( $nama ) );
	Database\catat( 'tambah', 'tempat', $id );
	return $id;
}

function data( string $nama, bool $aktif ): array {
	return array(
		'nama'  => $nama,
		'aktif' => (int) $aktif,
	);
}

function kunci( int $id ): object {
	return Database\kunci_baris( 'tempat', $id, __( 'Tempat tidak ditemukan.', 'pikat-pinjam-alat' ) );
}

function pesan_ganda( string $nama ): string {
	/* translators: %s: nama tempat. */
	return sprintf( __( 'Tempat "%s" sudah ada. Pakai nama lain.', 'pikat-pinjam-alat' ), $nama );
}

/** Memastikan tempat masih dipakai, karena pilihan di form bisa sudah basi. */
function pastikan_aktif( int $id, string $pesan ): void {
	$tempat = ambil( $id );
	if ( ! $tempat || ! (int) $tempat->aktif ) {
		throw new Gagal( $pesan );
	}
}
