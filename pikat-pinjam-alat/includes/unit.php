<?php
/**
 * Unit dan kelengkapannya.
 */

namespace Pikat\Unit;

use Pikat\Database;
use Pikat\Gagal;
use Pikat\Teks;
use Pikat\Tempat;

defined( 'ABSPATH' ) || exit;

const JUMLAH_MAKSIMAL = 9999;

/**
 * Unit beserta pinjaman berjalannya. Paling banyak satu, karena kunci_unit_id unik,
 * jadi satu unit tidak mungkin muncul dua kali.
 */
const PILIH = 'SELECT u.*, asal.nama AS tempat_asal, sekarang.nama AS tempat_sekarang,
		p.id AS pinjaman_id, p.status AS status_pinjaman, p.peminjam_nama, p.tenggat, p.diterima_pada,
		orang.kelompok AS peminjam_kelompok
	FROM %i u
	LEFT JOIN %i asal ON asal.id = u.tempat_asal_id
	LEFT JOIN %i sekarang ON sekarang.id = u.tempat_sekarang_id
	LEFT JOIN %i p ON p.kunci_unit_id = u.id
	LEFT JOIN %i orang ON orang.id = p.peminjam_id ';

function tabel_pilih(): array {
	return array_map( 'Pikat\\Database\\tabel', array( 'unit', 'tempat', 'tempat', 'pinjaman', 'peminjam' ) );
}

function ambil( int $id ): ?object {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( PILIH . 'WHERE u.id = %d', ...tabel_pilih(), ...array( $id ) ) );
}

function daftar( bool $arsip = false ): array {
	global $wpdb;
	return $wpdb->get_results(
		$wpdb->prepare( PILIH . 'WHERE ( u.diarsipkan_pada IS NOT NULL ) = %d ORDER BY u.nomor', ...tabel_pilih(), ...array( (int) $arsip ) )
	);
}

function kelengkapan( int $unit_id ): array {
	global $wpdb;
	return $wpdb->get_results(
		$wpdb->prepare( 'SELECT * FROM %i WHERE unit_id = %d ORDER BY id', Database\tabel( 'kelengkapan_unit' ), $unit_id )
	);
}

/**
 * Sekali ambil untuk semua unit, supaya daftar panjang tidak menjalankan satu
 * kueri per baris.
 *
 * @return array<int, object[]> ID unit => kelengkapannya.
 */
function semua_kelengkapan(): array {
	global $wpdb;
	$hasil = array();
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id', Database\tabel( 'kelengkapan_unit' ) ) ) as $barang ) {
		$hasil[ (int) $barang->unit_id ][] = $barang;
	}
	return $hasil;
}

/** Penanda isi kelengkapan, untuk mengetahui apakah berubah sejak form dibuka. */
function sidik_kelengkapan( int $unit_id ): string {
	return md5( (string) wp_json_encode( array_map( static fn( $b ) => array( $b->nama, (int) $b->jumlah ), kelengkapan( $unit_id ) ) ) );
}

/**
 * @param array $isian nomor, nama, tempat_asal_id, catatan, kelengkapan.
 * @return int ID unit.
 */
function tambah( array $isian ): int {
	$data   = periksa_isian( $isian );
	$barang = periksa_kelengkapan( $isian['kelengkapan'] );

	return Database\transaksi(
		static function () use ( $data, $barang ): int {
			pastikan_tempat_asal( $data['tempat_asal_id'] );
			$data += array(
				'tempat_sekarang_id' => $data['tempat_asal_id'],
				'dibuat_pada'        => current_time( 'mysql', true ),
			);

			$id = Database\sisip( 'unit', $data, pesan_nomor_ganda( $data['nomor'] ) );
			simpan_kelengkapan( $id, $barang );
			Database\catat( 'tambah', 'unit', $id );
			return $id;
		}
	);
}

/**
 * @param string|null $sidik Hasil sidik_kelengkapan() saat form dibuka. Tanpa ini,
 *                           form lama bisa mengembalikan barang yang baru saja dikurangi.
 */
function ubah( int $id, array $isian, ?string $sidik = null ): void {
	$data   = periksa_isian( $isian );
	$barang = periksa_kelengkapan( $isian['kelengkapan'] );

	Database\transaksi(
		static function () use ( $id, $data, $barang, $sidik ): void {
			$unit = kunci( $id );
			if ( null !== $unit->diarsipkan_pada ) {
				throw new Gagal( __( 'Unit yang diarsipkan tidak bisa diubah.', 'pikat-pinjam-alat' ) );
			}
			if ( null !== $sidik && sidik_kelengkapan( $id ) !== $sidik ) {
				throw new Gagal(
					__( 'Kelengkapan unit ini baru saja berubah. Isian dimuat ulang, periksa lagi sebelum menyimpan.', 'pikat-pinjam-alat' ),
					Gagal::MUAT_ULANG
				);
			}
			if ( (int) $unit->tempat_asal_id !== $data['tempat_asal_id'] ) {
				pastikan_tempat_asal( $data['tempat_asal_id'] );
			}

			Database\perbarui( 'unit', $data, array( 'id' => $id ), pesan_nomor_ganda( $data['nomor'] ) );
			simpan_kelengkapan( $id, $barang );
			Database\catat( 'ubah', 'unit', $id );
		}
	);
}

/** Unit tidak pernah dihapus, supaya riwayat pinjamannya tetap bisa dibaca (A-3). */
function arsipkan( int $id ): void {
	urus_tanpa_pinjaman(
		$id,
		static function () use ( $id ): void {
			Database\perbarui( 'unit', array( 'diarsipkan_pada' => current_time( 'mysql', true ) ), array( 'id' => $id ) );
			Database\catat( 'arsipkan', 'unit', $id );
		}
	);
}

/** Unit sudah tiba di tempat asalnya (A-24). */
function sudah_pulang( int $id ): void {
	urus_tanpa_pinjaman(
		$id,
		static function ( object $unit ) use ( $id ): void {
			if ( (int) $unit->tempat_sekarang_id === (int) $unit->tempat_asal_id ) {
				/* translators: %s: nomor unit. */
				throw new Gagal( sprintf( __( '%s sudah di tempat asalnya.', 'pikat-pinjam-alat' ), $unit->nomor ) );
			}
			Database\perbarui( 'unit', array( 'tempat_sekarang_id' => $unit->tempat_asal_id ), array( 'id' => $id ) );
			Database\catat( 'sudah_pulang', 'unit', $id, array( 'dari_tempat_id' => (int) $unit->tempat_sekarang_id ) );
		}
	);
}

/** Mengakhiri kondisi rusak hasil pemeriksaan (A-22). */
function tandai_diperbaiki( int $id ): void {
	urus_tanpa_pinjaman(
		$id,
		static function ( object $unit ) use ( $id ): void {
			if ( 'rusak' !== $unit->kondisi ) {
				/* translators: %s: nomor unit. */
				throw new Gagal( sprintf( __( '%s tidak sedang rusak.', 'pikat-pinjam-alat' ), $unit->nomor ) );
			}
			Database\perbarui( 'unit', array( 'kondisi' => 'baik' ), array( 'id' => $id ) );
			Database\catat( 'diperbaiki', 'unit', $id );
		}
	);
}

/** Selama ada pinjaman berjalan, keadaan unit hanya boleh berubah lewat terima dan periksa. */
function urus_tanpa_pinjaman( int $id, callable $kerja ): void {
	Database\transaksi(
		static function () use ( $id, $kerja ): void {
			kunci( $id );
			$unit = ambil( $id );
			if ( null !== $unit->diarsipkan_pada ) {
				/* translators: %s: nomor unit. */
				throw new Gagal( sprintf( __( '%s sudah diarsipkan.', 'pikat-pinjam-alat' ), $unit->nomor ) );
			}
			if ( null !== $unit->pinjaman_id ) {
				/* translators: %s: nomor unit. */
				throw new Gagal( sprintf( __( '%s masih punya pinjaman berjalan. Selesaikan dulu pinjamannya.', 'pikat-pinjam-alat' ), $unit->nomor ) );
			}
			$kerja( $unit );
		}
	);
}

/** Semua aksi yang menyentuh satu unit mengunci barisnya lebih dulu, jadi antre. */
function kunci( int $id ): object {
	return Database\kunci_baris( 'unit', $id, __( 'Unit tidak ditemukan.', 'pikat-pinjam-alat' ) );
}

function periksa_isian( array $isian ): array {
	return array(
		'nomor'          => Teks\wajib( $isian['nomor'], __( 'Nomor unit', 'pikat-pinjam-alat' ), 100 ),
		'nama'           => Teks\wajib( $isian['nama'], __( 'Nama unit', 'pikat-pinjam-alat' ), 191 ),
		'tempat_asal_id' => (int) $isian['tempat_asal_id'],
		'catatan'        => Teks\opsional( $isian['catatan'], __( 'Catatan', 'pikat-pinjam-alat' ), 5000 ),
	);
}

/**
 * Baris tanpa nama dilewati, karena form selalu menyediakan beberapa baris kosong.
 *
 * @return array<string, int> Nama => jumlah.
 */
function periksa_kelengkapan( array $baris ): array {
	$hasil = array();
	$sudah = array();
	foreach ( $baris as $barang ) {
		if ( '' === trim( $barang['nama'] ) ) {
			continue;
		}
		$nama   = Teks\wajib( $barang['nama'], __( 'Nama kelengkapan', 'pikat-pinjam-alat' ), 191 );
		$jumlah = (int) $barang['jumlah'];
		if ( $jumlah < 1 || $jumlah > JUMLAH_MAKSIMAL ) {
			/* translators: 1: nama kelengkapan, 2: jumlah terbanyak. */
			throw new Gagal( sprintf( __( 'Jumlah %1$s minimal 1 dan paling banyak %2$d.', 'pikat-pinjam-alat' ), $nama, JUMLAH_MAKSIMAL ) );
		}
		if ( isset( $sudah[ strtolower( $nama ) ] ) ) {
			throw new Gagal( pesan_kelengkapan_ganda( $nama ) );
		}
		$sudah[ strtolower( $nama ) ] = true;
		$hasil[ $nama ]               = $jumlah;
	}
	return $hasil;
}

/**
 * Baris lama diperbarui, bukan dihapus lalu dibuat ulang, supaya form Serahkan
 * yang sedang terbuka tetap menunjuk ke barang yang sama.
 */
function simpan_kelengkapan( int $unit_id, array $barang ): void {
	$baru = array();
	foreach ( $barang as $nama => $jumlah ) {
		// Kunci array berupa angka diubah PHP menjadi int, padahal namanya teks.
		$baru[ strtolower( (string) $nama ) ] = array(
			'nama'   => (string) $nama,
			'jumlah' => $jumlah,
		);
	}

	foreach ( kelengkapan( $unit_id ) as $lama ) {
		$kunci = strtolower( $lama->nama );
		if ( isset( $baru[ $kunci ] ) ) {
			Database\perbarui( 'kelengkapan_unit', $baru[ $kunci ], array( 'id' => $lama->id ) );
			unset( $baru[ $kunci ] );
		} else {
			Database\hapus( 'kelengkapan_unit', array( 'id' => $lama->id ) );
		}
	}
	foreach ( $baru as $data ) {
		Database\sisip( 'kelengkapan_unit', array( 'unit_id' => $unit_id ) + $data, pesan_kelengkapan_ganda( $data['nama'] ) );
	}
}

function pastikan_tempat_asal( int $id ): void {
	Tempat\pastikan_aktif( $id, __( 'Pilih tempat asal yang masih aktif.', 'pikat-pinjam-alat' ) );
}

function pesan_nomor_ganda( string $nomor ): string {
	/* translators: %s: nomor unit. */
	return sprintf( __( 'Nomor "%s" sudah dipakai unit lain. Setiap unit butuh nomor sendiri.', 'pikat-pinjam-alat' ), $nomor );
}

function pesan_kelengkapan_ganda( string $nama ): string {
	/* translators: %s: nama kelengkapan. */
	return sprintf( __( 'Kelengkapan "%s" tertulis dua kali. Gabungkan jumlahnya di satu baris.', 'pikat-pinjam-alat' ), $nama );
}
