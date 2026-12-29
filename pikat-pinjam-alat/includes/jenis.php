<?php
/**
 * Jenis barang: model yang sama, dengan satu atau banyak unit (K-1, K-2).
 */

namespace Pikat\Jenis;

use Pikat\Database;
use Pikat\Foto;
use Pikat\Gagal;
use Pikat\Kategori;
use Pikat\Pengaturan;
use Pikat\Status;
use Pikat\Teks;
use Pikat\Unit;

defined( 'ABSPATH' ) || exit;

/** Siapa yang boleh mengajukan (J-1). Yang pertama adalah bawaannya. */
const IZIN = array( 'tidak', 'khusus', 'semua' );

const MAKS_PER_ORANG = 9999;

const PILIH = 'SELECT j.*, k.nama AS kategori, k.ikon FROM %i j LEFT JOIN %i k ON k.id = j.kategori_id ';

function ambil( int $id ): ?object {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( PILIH . 'WHERE j.id = %d', Database\tabel( 'jenis' ), Database\tabel( 'kategori' ), $id ) );
}

/** Nomor unit ikut dicari, karena itu yang tertulis di label alatnya. */
function daftar( bool $arsip = false, string $cari = '' ): array {
	global $wpdb;
	$pola = '%' . $wpdb->esc_like( $cari ) . '%';
	return $wpdb->get_results(
		$wpdb->prepare(
			PILIH . 'WHERE ( j.diarsipkan_pada IS NOT NULL ) = %d
				AND ( j.nama LIKE %s OR j.merek LIKE %s OR k.nama LIKE %s
					OR EXISTS ( SELECT 1 FROM %i u WHERE u.jenis_id = j.id AND u.nomor LIKE %s ) )
			ORDER BY j.nama',
			Database\tabel( 'jenis' ),
			Database\tabel( 'kategori' ),
			(int) $arsip,
			$pola,
			$pola,
			$pola,
			Database\tabel( 'unit' ),
			$pola
		)
	);
}

function kelengkapan( int $jenis_id ): array {
	global $wpdb;
	return $wpdb->get_results(
		$wpdb->prepare( 'SELECT * FROM %i WHERE jenis_id = %d ORDER BY id', Database\tabel( 'kelengkapan_jenis' ), $jenis_id )
	);
}

/** Yang tidak dikenal dianggap ditutup. */
function boleh_diajukan( object $jenis, string $golongan ): bool {
	return null === $jenis->diarsipkan_pada
		&& ( 'semua' === $jenis->izin || ( 'khusus' === $jenis->izin && 'khusus' === $golongan ) );
}

/** Barang yang boleh diajukan golongan ini. Nomor unit tidak ikut dicari, karena peminjam memilih jenisnya (J-2). */
function katalog( string $golongan, string $cari = '', int $kategori_id = 0 ): array {
	return array_values(
		array_filter(
			daftar(),
			static fn( $j ) => boleh_diajukan( $j, $golongan )
				&& ( ! $kategori_id || (int) $j->kategori_id === $kategori_id )
				&& ( '' === $cari || false !== mb_stripos( $j->nama . "\n" . $j->merek . "\n" . $j->kategori, $cari ) )
		)
	);
}

/** Batas milik jenisnya sendiri mengalahkan batas umum (J-5). */
function batas_orang( object $jenis ): int {
	return $jenis->maks_per_orang ? (int) $jenis->maks_per_orang : Pengaturan\batas_per_jenis();
}

/**
 * Status tidak disimpan (A-4), jadi dihitung dari semua unit sekali ambil.
 *
 * @return array<int, array{tersedia: int, unit: int, kembali: ?string}> ID jenis => jumlahnya, dan
 *         tenggat terdekat yang belum lewat (J-4).
 */
function hitungan(): array {
	$hasil = array();
	foreach ( Unit\daftar() as $unit ) {
		$id            = (int) $unit->jenis_id;
		$hasil[ $id ] ??= array(
			'tersedia' => 0,
			'unit'     => 0,
			'kembali'  => null,
		);
		++$hasil[ $id ]['unit'];
		$status = Status\hitung( $unit );
		if ( 'tersedia' === $status ) {
			++$hasil[ $id ]['tersedia'];
		} elseif ( 'dipinjam' === $status && ( null === $hasil[ $id ]['kembali'] || $unit->tenggat < $hasil[ $id ]['kembali'] ) ) {
			$hasil[ $id ]['kembali'] = $unit->tenggat;
		}
	}
	return $hasil;
}

/**
 * @param int         $id         0 untuk jenis baru.
 * @param array       $isian      nama, kategori_id, merek, spesifikasi, izin, maks_per_orang, kelengkapan.
 *                                Untuk jenis baru boleh ditambah unit: nomor, tempat_asal_id, jumlah.
 * @param string|null $foto       Letak foto yang baru diunggah.
 * @param bool        $hapus_foto Kosongkan fotonya. Diabaikan kalau ada foto baru.
 * @return int ID jenis.
 */
function simpan( int $id, array $isian, ?string $foto = null, bool $hapus_foto = false ): int {
	$data   = periksa_isian( $isian );
	$barang = Unit\periksa_kelengkapan( $isian['kelengkapan'] );
	$unit   = 0 === $id && isset( $isian['unit'] )
		? Unit\siapkan_banyak( $isian['unit'] + array( 'jenis_id' => 0, 'catatan' => '', 'kelengkapan' => $isian['kelengkapan'] ), $isian['unit']['jumlah'] )
		: null;
	// Mengolah gambar bisa beberapa detik, jadi dikerjakan sebelum ada baris yang dikunci.
	$foto_baru = null === $foto ? null : Foto\simpan( $foto, $data['nama'] );
	if ( $foto_baru || $hapus_foto ) {
		$data['foto_id'] = $foto_baru;
	}

	try {
		list( $id, $foto_lama ) = Database\transaksi(
			static function () use ( $id, $data, $barang, $unit ): array {
				$hasil = tulis( $id, $data, $barang );
				if ( $unit ) {
					$unit['data']['jenis_id'] = $hasil[0];
					Unit\tulis_banyak( $unit );
				}
				return $hasil;
			}
		);
	} catch ( \Throwable $e ) {
		// ROLLBACK hanya berlaku untuk database. Berkasnya harus dihapus sendiri.
		Foto\hapus( $foto_baru );
		throw $e;
	}
	// Baru dihapus setelah tersimpan, supaya kegagalan tidak menghilangkan foto yang masih dipakai.
	if ( array_key_exists( 'foto_id', $data ) ) {
		Foto\hapus( $foto_lama );
	}
	return $id;
}

/** @return array{int, ?int} ID jenis dan foto sebelumnya. */
function tulis( int $id, array $data, array $barang ): array {
	if ( null !== $data['kategori_id'] ) {
		Kategori\kunci( $data['kategori_id'] );
	}
	/* translators: %s: nama jenis. */
	$ganda = sprintf( __( 'Jenis "%s" sudah ada, mungkin di Arsip. Pakai nama lain.', 'pikat-pinjam-alat' ), $data['nama'] );
	$lama  = null;
	if ( 0 === $id ) {
		$id = Database\sisip( 'jenis', $data + array( 'dibuat_pada' => current_time( 'mysql', true ) ), $ganda );
		Database\catat( 'tambah', 'jenis', $id );
	} else {
		$lama = kunci( $id );
		if ( null !== $lama->diarsipkan_pada ) {
			throw new Gagal( __( 'Jenis yang diarsipkan tidak bisa diubah.', 'pikat-pinjam-alat' ) );
		}
		Database\perbarui( 'jenis', $data, array( 'id' => $id ), $ganda );
		if ( $lama->nama !== $data['nama'] ) {
			// Nama unit adalah salinan nama jenisnya (K-1). Unit yang diarsipkan ikut, supaya riwayatnya tetap cocok.
			Database\perbarui( 'unit', array( 'nama' => $data['nama'] ), array( 'jenis_id' => $id ) );
		}
		Database\catat( 'ubah', 'jenis', $id );
	}
	Unit\samakan_kelengkapan( 'kelengkapan_jenis', array( 'jenis_id' => $id ), kelengkapan( $id ), $barang );
	return array( $id, $lama && $lama->foto_id ? (int) $lama->foto_id : null );
}

/** Tidak pernah dihapus, karena unit dan riwayatnya menunjuk ke sini (K-6). */
function arsipkan( int $id ): void {
	Database\transaksi(
		static function () use ( $id ): void {
			global $wpdb;
			$jenis = kunci( $id );
			if ( null !== $jenis->diarsipkan_pada ) {
				/* translators: %s: nama jenis. */
				throw new Gagal( sprintf( __( '%s sudah diarsipkan.', 'pikat-pinjam-alat' ), $jenis->nama ) );
			}
			$aktif = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE jenis_id = %d AND diarsipkan_pada IS NULL', Database\tabel( 'unit' ), $id ) );
			if ( $aktif ) {
				/* translators: 1: nama jenis, 2: jumlah unit. */
				throw new Gagal( sprintf( __( '%1$s masih punya %2$d unit aktif. Arsipkan dulu unitnya.', 'pikat-pinjam-alat' ), $jenis->nama, $aktif ) );
			}
			Database\perbarui( 'jenis', array( 'diarsipkan_pada' => current_time( 'mysql', true ) ), array( 'id' => $id ) );
			Database\catat( 'arsipkan', 'jenis', $id );
		}
	);
}

function kunci( int $id ): object {
	return Database\kunci_baris( 'jenis', $id, __( 'Jenis tidak ditemukan.', 'pikat-pinjam-alat' ) );
}

/** Untuk unit yang akan disimpan. Pilihan di form bisa sudah basi. */
function kunci_aktif( int $id ): object {
	$pesan = __( 'Pilih jenis barang yang masih aktif.', 'pikat-pinjam-alat' );
	$jenis = Database\kunci_baris( 'jenis', $id, $pesan );
	if ( null !== $jenis->diarsipkan_pada ) {
		throw new Gagal( $pesan );
	}
	return $jenis;
}

function periksa_isian( array $isian ): array {
	if ( ! in_array( $isian['izin'], IZIN, true ) ) {
		throw new Gagal( __( 'Pilih izin pengajuan dari daftar.', 'pikat-pinjam-alat' ) );
	}
	return array(
		'nama'           => Teks\wajib( $isian['nama'], __( 'Nama jenis', 'pikat-pinjam-alat' ), 191 ),
		'kategori_id'    => (int) $isian['kategori_id'] ? (int) $isian['kategori_id'] : null,
		'merek'          => Teks\opsional( $isian['merek'], __( 'Merek', 'pikat-pinjam-alat' ), 191 ),
		'spesifikasi'    => Teks\opsional( $isian['spesifikasi'], __( 'Spesifikasi', 'pikat-pinjam-alat' ), 5000 ),
		'izin'           => $isian['izin'],
		'maks_per_orang' => batas_per_orang( $isian['maks_per_orang'] ),
	);
}

function batas_per_orang( string $nilai ): ?int {
	if ( '' === $nilai ) {
		return null;
	}
	if ( ! preg_match( '/^[0-9]{1,4}$/', $nilai ) || 0 === (int) $nilai ) {
		/* translators: %d: angka terbesar. */
		throw new Gagal( sprintf( __( 'Paling banyak per orang diisi angka 1 sampai %d, atau dikosongkan.', 'pikat-pinjam-alat' ), MAKS_PER_ORANG ) );
	}
	return (int) $nilai;
}

function nama_izin( string $kode ): string {
	return array(
		'tidak'  => __( 'Tidak bisa diajukan', 'pikat-pinjam-alat' ),
		'khusus' => __( 'Hanya golongan Khusus', 'pikat-pinjam-alat' ),
		'semua'  => __( 'Semua peminjam', 'pikat-pinjam-alat' ),
	)[ $kode ];
}
