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
use Pikat\Stok;
use Pikat\Teks;
use Pikat\Unit;

defined( 'ABSPATH' ) || exit;

/** Siapa yang boleh mengajukan (J-1). Yang pertama adalah bawaannya. */
const IZIN = array( 'tidak', 'khusus', 'semua' );

/** Alat yang kembali, atau barang habis pakai yang dihitung stoknya. */
const CARA_CATAT = array( 'unit', 'jumlah' );

const MAKS_PER_ORANG = 9999;

const PILIH = 'SELECT j.*, k.nama AS kategori, k.ikon FROM %i j LEFT JOIN %i k ON k.id = j.kategori_id ';

function ambil( int $id ): ?object {
	global $wpdb;
	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- PILIH teks tetap dari berkas ini, isiannya lewat placeholder.
	return $wpdb->get_row( $wpdb->prepare( PILIH . 'WHERE j.id = %d', Database\tabel( 'jenis' ), Database\tabel( 'kategori' ), $id ) );
}

/** Sekali ambil, untuk daftar yang butuh merek dan kategorinya. @return array<int, object> Menurut ID, termasuk yang diarsipkan. */
function semua(): array {
	global $wpdb;
	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- PILIH teks tetap dari berkas ini.
	return array_column( $wpdb->get_results( $wpdb->prepare( PILIH, Database\tabel( 'jenis' ), Database\tabel( 'kategori' ) ) ), null, 'id' );
}

/** Nomor unit ikut dicari, karena itu yang tertulis di label alatnya. */
function daftar( bool $arsip = false, string $cari = '' ): array {
	global $wpdb;
	$pola = '%' . $wpdb->esc_like( $cari ) . '%';
	return $wpdb->get_results(
		// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- dua placeholder lagi ada di PILIH.
		$wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- PILIH teks tetap dari berkas ini, isiannya lewat placeholder.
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

function habis_pakai( object $jenis ): bool {
	return 'jumlah' === $jenis->cara_catat;
}

/** Yang boleh punya unit. */
function daftar_alat(): array {
	return array_filter( daftar(), static fn( $j ) => ! habis_pakai( $j ) );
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

/**
 * Batas milik jenisnya sendiri mengalahkan batas umum (J-5). Batas umum hanya untuk alat,
 * karena 5 unit wajar dan 5 meter tidak (S-7).
 *
 * @return int|null Kosong berarti tidak dibatasi.
 */
function batas_orang( object $jenis ): ?int {
	if ( $jenis->maks_per_orang ) {
		return (int) $jenis->maks_per_orang;
	}
	return habis_pakai( $jenis ) ? null : Pengaturan\batas_per_jenis();
}

/**
 * Status tidak disimpan (A-4), jadi dihitung dari semua unit sekali ambil.
 *
 * Barang habis pakai tidak punya unit, jadi isinya dari Stok\hitungan(). Yang membaca hasil
 * ini harus melihat satuannya dulu.
 *
 * @return array<int, array> Alat: tersedia, unit, dan kembali, yaitu tenggat terdekat yang belum
 *         lewat (J-4). Habis pakai: lihat Stok\hitungan().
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
	return $hasil + Stok\hitungan();
}

/**
 * @param int         $id         0 untuk jenis baru.
 * @param array       $isian      nama, kategori_id, merek, spesifikasi, izin, maks_per_orang, kelengkapan,
 *                                cara_catat, dan satuan. Untuk jenis baru boleh ditambah unit: nomor,
 *                                tempat_asal_id, jumlah. Atau stok: tempat_id, jumlah, batas.
 * @param string|null $foto       Letak foto yang baru diunggah.
 * @param bool        $hapus_foto Kosongkan fotonya. Diabaikan kalau ada foto baru.
 * @return int ID jenis.
 */
function simpan( int $id, array $isian, ?string $foto = null, bool $hapus_foto = false ): int {
	$data   = periksa_isian( $isian ) + cara_catat( $id, $isian );
	// Yang habis pakai tidak kembali, jadi tidak ada kelengkapan yang perlu dicek.
	$barang = 'jumlah' === $data['cara_catat'] ? array() : Unit\periksa_kelengkapan( $isian['kelengkapan'] );
	$stok   = 0 === $id ? $isian['stok'] ?? null : null;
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
			static function () use ( $id, $data, $barang, $unit, $stok ): array {
				$hasil = tulis( $id, $data, $barang );
				if ( $unit ) {
					$unit['data']['jenis_id'] = $hasil[0];
					Unit\tulis_banyak( $unit );
				}
				if ( $stok ) {
					$stok_id = Stok\tulis_masuk( $hasil[0], $stok['tempat_id'], Stok\pastikan_jumlah( $stok['jumlah'] ), Stok\alasan_awal() );
					Database\perbarui( 'stok', array( 'batas_menipis' => Stok\pastikan_jumlah( $stok['batas'], '', 0 ) ), array( 'id' => $stok_id ) );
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
	$ganda = sprintf( __( 'Jenis "%s" sudah ada, mungkin di Arsip. Pakai nama lain.', 'pikat-inventaris' ), $data['nama'] );
	$lama  = null;
	if ( 0 === $id ) {
		$id = Database\sisip( 'jenis', $data + array( 'dibuat_pada' => current_time( 'mysql', true ) ), $ganda );
		Database\catat( 'tambah', 'jenis', $id );
	} else {
		$lama = kunci( $id );
		if ( null !== $lama->diarsipkan_pada ) {
			Gagal::lempar( __( 'Jenis yang diarsipkan tidak bisa diubah.', 'pikat-inventaris' ) );
		}
		if ( $lama->cara_catat !== $data['cara_catat'] && sudah_dipakai( $id ) ) {
			/* translators: %s: nama jenis. */
			Gagal::lempar( sprintf( __( 'Cara mencatat %s tidak bisa diganti, karena sudah ada unit, stok, atau pengajuannya.', 'pikat-inventaris' ), $lama->nama ) );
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

/** Setelah ada catatannya, mengganti cara catat akan membuat catatan lama salah terbaca (S-13). */
function sudah_dipakai( int $id ): bool {
	global $wpdb;
	foreach ( array( 'unit', 'stok', 'pengajuan_isi' ) as $tabel ) {
		if ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE jenis_id = %d LIMIT 1', Database\tabel( $tabel ), $id ) ) ) {
			return true;
		}
	}
	return false;
}

/** Tidak pernah dihapus, karena unit dan riwayatnya menunjuk ke sini (K-6). */
function arsipkan( int $id ): void {
	Database\transaksi(
		static function () use ( $id ): void {
			global $wpdb;
			$jenis = kunci( $id );
			if ( null !== $jenis->diarsipkan_pada ) {
				/* translators: %s: nama jenis. */
				Gagal::lempar( sprintf( __( '%s sudah diarsipkan.', 'pikat-inventaris' ), $jenis->nama ) );
			}
			$aktif = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE jenis_id = %d AND diarsipkan_pada IS NULL', Database\tabel( 'unit' ), $id ) );
			if ( $aktif ) {
				/* translators: 1: nama jenis, 2: jumlah unit. */
				Gagal::lempar( sprintf( __( '%1$s masih punya %2$d unit aktif. Arsipkan dulu unitnya.', 'pikat-inventaris' ), $jenis->nama, $aktif ) );
			}
			if ( habis_pakai( $jenis ) ) {
				pastikan_stok_selesai( $jenis );
			}
			Database\perbarui( 'jenis', array( 'diarsipkan_pada' => current_time( 'mysql', true ) ), array( 'id' => $id ) );
			Database\catat( 'arsipkan', 'jenis', $id );
		}
	);
}

/** Dipanggil setelah jenisnya terkunci (S-14). */
function pastikan_stok_selesai( object $jenis ): void {
	$stok = Stok\hitungan( array( (int) $jenis->id ), true )[ (int) $jenis->id ];
	if ( $stok['saldo'] ) {
		/* translators: 1: nama jenis, 2: jumlah beserta satuannya. */
		Gagal::lempar( sprintf( __( '%1$s masih punya stok %2$s. Keluarkan atau koreksi dulu sampai 0.', 'pikat-inventaris' ), $jenis->nama, Teks\jumlah( $stok['saldo'], $jenis->satuan ) ) );
	}
	if ( $stok['dijanjikan'] ) {
		/* translators: 1: jumlah beserta satuannya, 2: nama jenis. */
		Gagal::lempar( sprintf( __( '%1$s %2$s sudah disetujui tapi belum diambil. Selesaikan dulu pengajuannya.', 'pikat-inventaris' ), Teks\jumlah( $stok['dijanjikan'], $jenis->satuan ), $jenis->nama ) );
	}
}

function kunci( int $id ): object {
	return Database\kunci_baris( 'jenis', $id, __( 'Jenis tidak ditemukan.', 'pikat-inventaris' ) );
}

/** Untuk unit yang akan disimpan. Pilihan di form bisa sudah basi. */
function kunci_aktif( int $id ): object {
	$pesan = __( 'Pilih jenis barang yang masih aktif.', 'pikat-inventaris' );
	$jenis = Database\kunci_baris( 'jenis', $id, $pesan );
	if ( null !== $jenis->diarsipkan_pada ) {
		Gagal::lempar( $pesan );
	}
	return $jenis;
}

/** Dicek di sini, bukan hanya di pilihannya, karena ID jenisnya datang dari form. */
function kunci_untuk_unit( int $id ): object {
	$jenis = kunci_aktif( $id );
	if ( habis_pakai( $jenis ) ) {
		/* translators: %s: nama jenis. */
		Gagal::lempar( sprintf( __( '%s barang habis pakai, jadi tidak punya unit. Tambah stoknya di menu Stok.', 'pikat-inventaris' ), $jenis->nama ) );
	}
	return $jenis;
}

/**
 * Isian yang tidak menyebut cara catatnya tidak mengubahnya.
 *
 * @return array{cara_catat: string, satuan: ?string}
 */
function cara_catat( int $id, array $isian ): array {
	$lama = $id && ! isset( $isian['cara_catat'], $isian['satuan'] ) ? ambil( $id ) : null;
	$cara = $isian['cara_catat'] ?? $lama->cara_catat ?? CARA_CATAT[0];
	if ( ! in_array( $cara, CARA_CATAT, true ) ) {
		Gagal::lempar( __( 'Pilih cara mencatat barangnya.', 'pikat-inventaris' ) );
	}
	return array(
		'cara_catat' => $cara,
		'satuan'     => 'jumlah' === $cara ? Teks\wajib( $isian['satuan'] ?? (string) ( $lama->satuan ?? '' ), __( 'Satuan', 'pikat-inventaris' ), 30 ) : null,
	);
}

function periksa_isian( array $isian ): array {
	if ( ! in_array( $isian['izin'], IZIN, true ) ) {
		Gagal::lempar( __( 'Pilih izin pengajuan dari daftar.', 'pikat-inventaris' ) );
	}
	return array(
		'nama'           => Teks\wajib( $isian['nama'], __( 'Nama jenis', 'pikat-inventaris' ), 191 ),
		'kategori_id'    => (int) $isian['kategori_id'] ? (int) $isian['kategori_id'] : null,
		'merek'          => Teks\opsional( $isian['merek'], __( 'Merek', 'pikat-inventaris' ), 191 ),
		'spesifikasi'    => Teks\opsional( $isian['spesifikasi'], __( 'Spesifikasi', 'pikat-inventaris' ), 5000 ),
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
		Gagal::lempar( sprintf( __( 'Paling banyak per orang diisi angka 1 sampai %d, atau dikosongkan.', 'pikat-inventaris' ), MAKS_PER_ORANG ) );
	}
	return (int) $nilai;
}

function nama_izin( string $kode ): string {
	return array(
		'tidak'  => __( 'Tidak bisa diajukan', 'pikat-inventaris' ),
		'khusus' => __( 'Hanya golongan Khusus', 'pikat-inventaris' ),
		'semua'  => __( 'Semua peminjam', 'pikat-inventaris' ),
	)[ $kode ];
}
