<?php
/**
 * Unit dan kelengkapannya.
 */

namespace Pikat\Unit;

use Pikat\Database;
use Pikat\Gagal;
use Pikat\Jenis;
use Pikat\Teks;
use Pikat\Tempat;

defined( 'ABSPATH' ) || exit;

const JUMLAH_MAKSIMAL = 9999;

/** Sekali simpan (K-5). */
const UNIT_SEKALIGUS = 50;

/**
 * Unit beserta pinjaman berjalannya. Paling banyak satu, karena kunci_unit_id unik,
 * jadi satu unit tidak mungkin muncul dua kali.
 */
const PILIH = 'SELECT u.*, asal.nama AS tempat_asal, sekarang.nama AS tempat_sekarang,
		p.id AS pinjaman_id, p.status AS status_pinjaman, p.peminjam_nama, p.tenggat, p.diterima_pada,
		orang.kelompok AS peminjam_kelompok, isi.pengajuan_id
	FROM %i u
	LEFT JOIN %i asal ON asal.id = u.tempat_asal_id
	LEFT JOIN %i sekarang ON sekarang.id = u.tempat_sekarang_id
	LEFT JOIN %i p ON p.kunci_unit_id = u.id
	LEFT JOIN %i orang ON orang.id = p.peminjam_id
	LEFT JOIN %i isi ON isi.id = p.pengajuan_isi_id ';

function tabel_pilih(): array {
	return array_map( 'Pikat\\Database\\tabel', array( 'unit', 'tempat', 'tempat', 'pinjaman', 'peminjam', 'pengajuan_isi' ) );
}

function ambil( int $id ): ?object {
	global $wpdb;
	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- PILIH teks tetap dari berkas ini, isiannya lewat placeholder.
	return $wpdb->get_row( $wpdb->prepare( PILIH . 'WHERE u.id = %d', ...tabel_pilih(), ...array( $id ) ) );
}

function daftar( bool $arsip = false ): array {
	global $wpdb;
	return $wpdb->get_results(
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- PILIH teks tetap dari berkas ini, isiannya lewat placeholder.
		$wpdb->prepare( PILIH . 'WHERE ( u.diarsipkan_pada IS NOT NULL ) = %d ORDER BY u.nomor', ...tabel_pilih(), ...array( (int) $arsip ) )
	);
}

/** Yang diarsipkan ikut, di urutan paling bawah. */
function milik_jenis( int $jenis_id ): array {
	global $wpdb;
	return $wpdb->get_results(
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- PILIH teks tetap dari berkas ini, isiannya lewat placeholder.
		$wpdb->prepare( PILIH . 'WHERE u.jenis_id = %d ORDER BY u.diarsipkan_pada IS NOT NULL, u.nomor', ...tabel_pilih(), ...array( $jenis_id ) )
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
 * @param array $isian nomor, jenis_id, tempat_asal_id, catatan, kelengkapan.
 * @return int ID unit.
 */
function tambah( array $isian ): int {
	return tambah_banyak( $isian, 1 )[0];
}

/**
 * Beberapa unit dengan nomor berurutan, tersimpan semua atau tidak sama sekali (K-5).
 *
 * @param array $isian Sama seperti tambah(). Nomornya dipakai unit pertama.
 * @return int[] ID unit.
 */
function tambah_banyak( array $isian, int $jumlah ): array {
	$siap = siapkan_banyak( $isian, $jumlah );
	return Database\transaksi( static fn(): array => tulis_banyak( $siap ) );
}

/** Semua yang bisa diperiksa tanpa mengunci apa pun. */
function siapkan_banyak( array $isian, int $jumlah ): array {
	$data = periksa_isian( $isian );
	return array(
		'data'   => $data,
		'barang' => periksa_kelengkapan( $isian['kelengkapan'] ),
		'nomor'  => nomor_berurutan( $data['nomor'], $jumlah ),
	);
}

/**
 * Tanpa transaksi sendiri, supaya bisa tersimpan bersama jenis barunya.
 *
 * @param array $siap Hasil siapkan_banyak().
 * @return int[] ID unit.
 */
function tulis_banyak( array $siap ): array {
	$data  = $siap['data'];
	$jenis = Jenis\kunci_untuk_unit( $data['jenis_id'] );
	pastikan_tempat_asal( $data['tempat_asal_id'] );
	pastikan_nomor_bebas( $siap['nomor'] );
	$data['nama']               = $jenis->nama;
	$data['tempat_sekarang_id'] = $data['tempat_asal_id'];
	$data['dibuat_pada']        = current_time( 'mysql', true );

	$hasil = array();
	foreach ( $siap['nomor'] as $satu ) {
		// Tetap bisa keduluan petugas lain setelah dicek. Kunci uniknya yang memutuskan.
		$id = Database\sisip( 'unit', array( 'nomor' => $satu ) + $data, pesan_nomor_ganda( $satu ) );
		simpan_kelengkapan( $id, $siap['barang'] );
		Database\catat( 'tambah', 'unit', $id );
		$hasil[] = $id;
	}
	return $hasil;
}

/**
 * Angka di ujungnya yang bertambah, dan nol di depannya dipertahankan: RTR-09, RTR-10.
 *
 * @return string[]
 */
function nomor_berurutan( string $awal, int $jumlah ): array {
	if ( $jumlah < 1 || $jumlah > UNIT_SEKALIGUS ) {
		/* translators: %d: jumlah unit terbanyak. */
		Gagal::lempar( sprintf( __( 'Jumlah unit diisi 1 sampai %d sekali simpan.', 'pikat-inventaris' ), UNIT_SEKALIGUS ) );
	}
	if ( 1 === $jumlah ) {
		return array( $awal );
	}
	// Dibatasi 15 angka, karena di atas itu PHP mulai membulatkan.
	if ( ! preg_match( '/^(.*?)([0-9]{1,15})$/u', $awal, $bagian ) || preg_match( '/[0-9]$/', $bagian[1] ) ) {
		Gagal::lempar( __( 'Untuk beberapa unit sekaligus, nomor pertamanya harus diakhiri angka, misalnya RTR-01.', 'pikat-inventaris' ) );
	}
	$hasil = array();
	for ( $i = 0; $i < $jumlah; $i++ ) {
		$angka   = str_pad( (string) ( (int) $bagian[2] + $i ), strlen( $bagian[2] ), '0', STR_PAD_LEFT );
		$hasil[] = Teks\wajib( $bagian[1] . $angka, __( 'Nomor unit', 'pikat-inventaris' ), 100 );
	}
	return $hasil;
}

/** Semua yang bentrok disebut sekaligus, supaya petugas tidak mencoba satu per satu. */
function pastikan_nomor_bebas( array $nomor ): void {
	global $wpdb;
	$tanda = implode( ', ', array_fill( 0, count( $nomor ), '%s' ) );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- $tanda hanya deretan %s.
	$ada = $wpdb->get_col( $wpdb->prepare( "SELECT nomor FROM %i WHERE nomor IN ( $tanda ) ORDER BY id", Database\tabel( 'unit' ), ...$nomor ) );
	if ( ! $ada ) {
		return;
	}
	Gagal::lempar(
		1 === count( $nomor )
			? pesan_nomor_ganda( $nomor[0] )
			/* translators: %s: daftar nomor unit. */
			: sprintf( __( 'Nomor %s sudah dipakai, jadi belum ada unit yang disimpan. Mulai dari nomor lain.', 'pikat-inventaris' ), implode( ', ', $ada ) )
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
			// Jenis selalu lebih dulu dari unit, supaya dua petugas tidak saling menunggu tanpa akhir.
			$data['nama'] = Jenis\kunci_untuk_unit( $data['jenis_id'] )->nama;
			$unit         = kunci( $id );
			if ( null !== $unit->diarsipkan_pada ) {
				Gagal::lempar( __( 'Unit yang diarsipkan tidak bisa diubah.', 'pikat-inventaris' ) );
			}
			if ( null !== $sidik && sidik_kelengkapan( $id ) !== $sidik ) {
				Gagal::lempar(
					__( 'Kelengkapan unit ini baru saja berubah. Isian dimuat ulang, periksa lagi sebelum menyimpan.', 'pikat-inventaris' ),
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
		static function ( object $unit ) use ( $id ): void {
			if ( 'rusak' === $unit->kondisi ) {
				/* translators: %s: nomor unit. */
				Gagal::lempar( sprintf( __( '%s punya laporan kerusakan yang masih terbuka. Tutup laporannya dengan Tidak diperbaiki, dan unitnya ikut diarsipkan.', 'pikat-inventaris' ), $unit->nomor ) );
			}
			tulis_arsip( $id );
		}
	);
}

/** Tanpa transaksi dan pemeriksaan sendiri, supaya bisa tersimpan bersama kasus yang ditutup (M-9). */
function tulis_arsip( int $id ): void {
	Database\perbarui( 'unit', array( 'diarsipkan_pada' => current_time( 'mysql', true ) ), array( 'id' => $id ) );
	Database\catat( 'arsipkan', 'unit', $id );
}

/** Unit sudah tiba di tempat asalnya (A-24). */
function sudah_pulang( int $id ): void {
	urus_tanpa_pinjaman(
		$id,
		static function ( object $unit ) use ( $id ): void {
			if ( (int) $unit->tempat_sekarang_id === (int) $unit->tempat_asal_id ) {
				/* translators: %s: nomor unit. */
				Gagal::lempar( sprintf( __( '%s sudah di tempat asalnya.', 'pikat-inventaris' ), $unit->nomor ) );
			}
			Database\perbarui( 'unit', array( 'tempat_sekarang_id' => $unit->tempat_asal_id ), array( 'id' => $id ) );
			Database\catat( 'sudah_pulang', 'unit', $id, array( 'dari_tempat_id' => (int) $unit->tempat_sekarang_id ) );
		}
	);
}

/** Selama ada pinjaman berjalan, keadaan unit hanya boleh berubah lewat terima dan periksa. */
function urus_tanpa_pinjaman( int $id, callable $kerja ): mixed {
	return Database\transaksi(
		static function () use ( $id, $kerja ): mixed {
			kunci( $id );
			$unit = ambil( $id );
			if ( null !== $unit->diarsipkan_pada ) {
				/* translators: %s: nomor unit. */
				Gagal::lempar( sprintf( __( '%s sudah diarsipkan.', 'pikat-inventaris' ), $unit->nomor ) );
			}
			if ( null !== $unit->pinjaman_id ) {
				/* translators: %s: nomor unit. */
				Gagal::lempar( sprintf( __( '%s masih punya pinjaman berjalan. Selesaikan dulu pinjamannya.', 'pikat-inventaris' ), $unit->nomor ) );
			}
			return $kerja( $unit );
		}
	);
}

/** Semua aksi yang menyentuh satu unit mengunci barisnya lebih dulu, jadi antre. */
function kunci( int $id ): object {
	return Database\kunci_baris( 'unit', $id, __( 'Unit tidak ditemukan.', 'pikat-inventaris' ) );
}

function periksa_isian( array $isian ): array {
	return array(
		'nomor'          => Teks\wajib( $isian['nomor'], __( 'Nomor unit', 'pikat-inventaris' ), 100 ),
		'jenis_id'       => (int) $isian['jenis_id'],
		'tempat_asal_id' => (int) $isian['tempat_asal_id'],
		'catatan'        => Teks\opsional( $isian['catatan'], __( 'Catatan', 'pikat-inventaris' ), 5000 ),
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
		$nama   = Teks\wajib( $barang['nama'], __( 'Nama kelengkapan', 'pikat-inventaris' ), 191 );
		$jumlah = (int) $barang['jumlah'];
		if ( $jumlah < 1 || $jumlah > JUMLAH_MAKSIMAL ) {
			/* translators: 1: nama kelengkapan, 2: jumlah terbanyak. */
			Gagal::lempar( sprintf( __( 'Jumlah %1$s minimal 1 dan paling banyak %2$d.', 'pikat-inventaris' ), $nama, JUMLAH_MAKSIMAL ) );
		}
		if ( isset( $sudah[ strtolower( $nama ) ] ) ) {
			Gagal::lempar( pesan_kelengkapan_ganda( $nama ) );
		}
		$sudah[ strtolower( $nama ) ] = true;
		$hasil[ $nama ]               = $jumlah;
	}
	return $hasil;
}

function simpan_kelengkapan( int $unit_id, array $barang ): void {
	samakan_kelengkapan( 'kelengkapan_unit', array( 'unit_id' => $unit_id ), kelengkapan( $unit_id ), $barang );
}

/**
 * Baris lama diperbarui, bukan dihapus lalu dibuat ulang, supaya form Serahkan
 * yang sedang terbuka tetap menunjuk ke barang yang sama.
 *
 * @param string   $tabel  kelengkapan_unit, atau kelengkapan_jenis untuk kelengkapan baku.
 * @param array    $induk  Kolom dan ID pemiliknya.
 * @param object[] $semula Isinya sekarang.
 */
function samakan_kelengkapan( string $tabel, array $induk, array $semula, array $barang ): void {
	$baru = array();
	foreach ( $barang as $nama => $jumlah ) {
		// Kunci array berupa angka diubah PHP menjadi int, padahal namanya teks.
		$baru[ strtolower( (string) $nama ) ] = array(
			'nama'   => (string) $nama,
			'jumlah' => $jumlah,
		);
	}

	foreach ( $semula as $lama ) {
		$kunci = strtolower( $lama->nama );
		if ( isset( $baru[ $kunci ] ) ) {
			Database\perbarui( $tabel, $baru[ $kunci ], array( 'id' => $lama->id ) );
			unset( $baru[ $kunci ] );
		} else {
			Database\hapus( $tabel, array( 'id' => $lama->id ) );
		}
	}
	foreach ( $baru as $data ) {
		Database\sisip( $tabel, $induk + $data, pesan_kelengkapan_ganda( $data['nama'] ) );
	}
}

function pastikan_tempat_asal( int $id ): void {
	Tempat\pastikan_aktif( $id, __( 'Pilih tempat asal yang masih aktif.', 'pikat-inventaris' ) );
}

function pesan_nomor_ganda( string $nomor ): string {
	/* translators: %s: nomor unit. */
	return sprintf( __( 'Nomor "%s" sudah dipakai unit lain. Setiap unit butuh nomor sendiri.', 'pikat-inventaris' ), $nomor );
}

function pesan_kelengkapan_ganda( string $nama ): string {
	/* translators: %s: nama kelengkapan. */
	return sprintf( __( 'Kelengkapan "%s" tertulis dua kali. Gabungkan jumlahnya di satu baris.', 'pikat-inventaris' ), $nama );
}
