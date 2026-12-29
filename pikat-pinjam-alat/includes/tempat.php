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
	$data = array(
		'nama'  => $nama,
		'aktif' => (int) $aktif,
	);
	/* translators: %s: nama tempat. */
	$ganda = sprintf( __( 'Tempat "%s" sudah ada. Pakai nama lain.', 'pikat-pinjam-alat' ), $nama );

	return Database\transaksi(
		static function () use ( $id, $data, $ganda ): int {
			if ( 0 === $id ) {
				$id = Database\sisip( 'tempat', $data, $ganda );
				Database\catat( 'tambah', 'tempat', $id );
				return $id;
			}
			Database\kunci_baris( 'tempat', $id, __( 'Tempat tidak ditemukan.', 'pikat-pinjam-alat' ) );
			Database\perbarui( 'tempat', $data, array( 'id' => $id ), $ganda );
			Database\catat( 'ubah', 'tempat', $id );
			return $id;
		}
	);
}

/** Memastikan tempat masih dipakai, karena pilihan di form bisa sudah basi. */
function pastikan_aktif( int $id, string $pesan ): void {
	$tempat = ambil( $id );
	if ( ! $tempat || ! (int) $tempat->aktif ) {
		throw new Gagal( $pesan );
	}
}
