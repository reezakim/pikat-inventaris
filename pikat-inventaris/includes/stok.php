<?php
/**
 * Stok barang habis pakai: saldo per jenis dan tempat, beserta mutasinya (S-1, S-2).
 */

namespace Pikat\Stok;

use Pikat\Database;
use Pikat\Gagal;
use Pikat\Jenis;
use Pikat\Teks;
use Pikat\Tempat;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

const JUMLAH_MAKSIMAL = 1000000;
const BARIS_RIWAYAT   = 50;

const PILIH = 'SELECT s.*, j.id AS jenis_id, j.nama, j.satuan, j.foto_id, j.diarsipkan_pada, t.nama AS tempat, t.aktif AS tempat_aktif FROM %i j ';

/**
 * Yang diperiksa teksnya, bukan hasil (int). Kalau tidak, "1.5" dan "10m" diam-diam
 * menjadi 1 dan 10.
 */
function jumlah_sah( string $teks, string $label = '', int $paling_kecil = 1 ): int {
	$teks = trim( $teks );
	return pastikan_jumlah( preg_match( '/^[0-9]{1,7}$/', $teks ) ? (int) $teks : -1, $label, $paling_kecil );
}

function pastikan_jumlah( int $jumlah, string $label = '', int $paling_kecil = 1 ): int {
	if ( $jumlah < $paling_kecil || $jumlah > JUMLAH_MAKSIMAL ) {
		Gagal::lempar(
			sprintf(
				/* translators: 1: nama isian, 2: angka terkecil, 3: angka terbesar. */
				__( '%1$s diisi bilangan bulat %2$d sampai %3$s.', 'pikat-inventaris' ),
				'' === $label ? __( 'Jumlah', 'pikat-inventaris' ) : $label,
				$paling_kecil,
				Teks\jumlah( JUMLAH_MAKSIMAL )
			)
		);
	}
	return $jumlah;
}

function ambil( int $id ): ?object {
	global $wpdb;
	return $wpdb->get_row(
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- PILIH teks tetap dari berkas ini, isiannya lewat placeholder.
		$wpdb->prepare( PILIH . 'JOIN %i s ON s.jenis_id = j.id JOIN %i t ON t.id = s.tempat_id WHERE s.id = %d', Database\tabel( 'jenis' ), Database\tabel( 'stok' ), Database\tabel( 'tempat' ), $id )
	);
}

/**
 * Satu baris per jenis dan tempat. Jenis yang belum punya stok tetap muncul dengan id
 * kosong, supaya petugas tahu apa yang belum diisi.
 *
 * @param int $jenis_id 0 untuk semua jenis.
 */
function daftar( bool $menipis = false, string $cari = '', int $jenis_id = 0 ): array {
	global $wpdb;
	return $wpdb->get_results(
		// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- satu placeholder lagi ada di PILIH.
		$wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- PILIH teks tetap dari berkas ini, isiannya lewat placeholder.
			PILIH . "LEFT JOIN %i s ON s.jenis_id = j.id LEFT JOIN %i t ON t.id = s.tempat_id
			WHERE j.cara_catat = 'jumlah' AND j.diarsipkan_pada IS NULL
				AND ( 0 = %d OR s.jumlah < s.batas_menipis ) AND ( 0 = %d OR j.id = %d )
				AND ( j.nama LIKE %s OR t.nama LIKE %s )
			ORDER BY j.nama, t.nama",
			Database\tabel( 'jenis' ),
			Database\tabel( 'stok' ),
			Database\tabel( 'tempat' ),
			(int) $menipis,
			$jenis_id,
			$jenis_id,
			'%' . $wpdb->esc_like( $cari ) . '%',
			'%' . $wpdb->esc_like( $cari ) . '%'
		)
	);
}

/** Angka di menu Stok. Batas 0 berarti tidak diawasi, dan saldo memang tidak pernah di bawah 0 (S-6). */
function jumlah_menipis(): int {
	global $wpdb;
	return (int) $wpdb->get_var(
		$wpdb->prepare(
			'SELECT COUNT(*) FROM %i s JOIN %i j ON j.id = s.jenis_id WHERE s.jumlah < s.batas_menipis AND j.diarsipkan_pada IS NULL',
			Database\tabel( 'stok' ),
			Database\tabel( 'jenis' )
		)
	);
}

/** @return string habis, menipis, atau kosong kalau tidak ada yang perlu diperhatikan. */
function tanda( object $stok ): string {
	if ( ! (int) $stok->jumlah ) {
		return 'habis';
	}
	return (int) $stok->jumlah < (int) $stok->batas_menipis ? 'menipis' : '';
}

function nama_tanda( string $tanda ): string {
	return array(
		'habis'   => __( 'Habis', 'pikat-inventaris' ),
		'menipis' => __( 'Menipis', 'pikat-inventaris' ),
	)[ $tanda ];
}

/** Terbaru dulu. */
function riwayat( int $stok_id, int $halaman = 1 ): array {
	global $wpdb;
	return $wpdb->get_results(
		$wpdb->prepare(
			'SELECT m.*, o.nama AS peminjam_nama FROM %i m LEFT JOIN %i o ON o.id = m.peminjam_id WHERE m.stok_id = %d ORDER BY m.id DESC LIMIT %d OFFSET %d',
			Database\tabel( 'mutasi_stok' ),
			Database\tabel( 'peminjam' ),
			$stok_id,
			BARIS_RIWAYAT,
			( max( 1, $halaman ) - 1 ) * BARIS_RIWAYAT
		)
	);
}

function halaman_riwayat( int $stok_id ): int {
	global $wpdb;
	$baris = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE stok_id = %d', Database\tabel( 'mutasi_stok' ), $stok_id ) );
	return max( 1, (int) ceil( $baris / BARIS_RIWAYAT ) );
}

/**
 * Saldo dan janji semua jenis habis pakai, masing-masing sekali ambil (S-8).
 *
 * @param int[] $jenis Kosong untuk semua jenis.
 * @param bool  $kunci Hanya di dalam transaksi, setelah baris jenisnya terkunci. Bacaan biasa
 *                     memakai potret data sejak bacaan pertama transaksi itu, jadi janji
 *                     yang baru disimpan petugas lain tidak akan terlihat.
 * @return array<int, array{saldo: int, dijanjikan: int, tersedia: int, menipis: bool, satuan: string}>
 */
function hitungan( array $jenis = array(), bool $kunci = false ): array {
	global $wpdb;
	$akhir  = $kunci ? ' FOR UPDATE' : '';
	// Tanpa ini database bisa membaca seluruh tabel dan mengunci isi pengajuan yang tidak ada hubungannya.
	$indeks = $kunci ? ' FORCE INDEX ( jenis_id )' : '';
	$hanya  = '';
	if ( $jenis ) {
		$hanya  = ' AND jenis_id IN ( ' . implode( ', ', array_map( 'intval', $jenis ) ) . ' )';
	}
	// Semua janji lebih dulu, baru semua saldo. Urutan kuncinya sama dengan saat menyerahkan.
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $hanya berisi angka dari intval(), sisanya kata kunci tetap.
	$janji = $wpdb->get_results( $wpdb->prepare( "SELECT jenis_id, jumlah_disetujui AS jumlah FROM %i$indeks WHERE satuan IS NOT NULL AND ditutup_pada IS NULL AND jumlah_disetujui > 0$hanya ORDER BY id$akhir", Database\tabel( 'pengajuan_isi' ) ) );
	$saldo = $wpdb->get_results( $wpdb->prepare( "SELECT jenis_id, jumlah, batas_menipis FROM %i WHERE 1 = 1$hanya ORDER BY id$akhir", Database\tabel( 'stok' ) ) );
	// phpcs:enable
	$hasil = array();
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT id, satuan FROM %i WHERE cara_catat = 'jumlah'", Database\tabel( 'jenis' ) ) ) as $satu ) {
		$hasil[ (int) $satu->id ] = array( 'saldo' => 0, 'dijanjikan' => 0, 'tersedia' => 0, 'menipis' => false, 'satuan' => $satu->satuan );
	}
	foreach ( $saldo as $satu ) {
		if ( isset( $hasil[ (int) $satu->jenis_id ] ) ) {
			$hasil[ (int) $satu->jenis_id ]['saldo']   += (int) $satu->jumlah;
			$hasil[ (int) $satu->jenis_id ]['menipis'] = $hasil[ (int) $satu->jenis_id ]['menipis'] || (int) $satu->jumlah < (int) $satu->batas_menipis;
		}
	}
	foreach ( $janji as $satu ) {
		if ( isset( $hasil[ (int) $satu->jenis_id ] ) ) {
			$hasil[ (int) $satu->jenis_id ]['dijanjikan'] += (int) $satu->jumlah;
		}
	}
	foreach ( $hasil as $id => $satu ) {
		$hasil[ $id ]['tersedia'] = max( 0, $satu['saldo'] - $satu['dijanjikan'] );
	}
	return $hasil;
}

function tersedia( int $jenis_id ): int {
	return hitungan( array( $jenis_id ) )[ $jenis_id ]['tersedia'] ?? 0;
}

/** Yang sudah disetujui tapi belum diambil. */
function dijanjikan( int $jenis_id ): int {
	return hitungan( array( $jenis_id ) )[ $jenis_id ]['dijanjikan'] ?? 0;
}

/**
 * Tempat yang masih ada stoknya, yang paling banyak lebih dulu.
 *
 * @param int[] $jenis
 * @return array<int, object[]> ID jenis => id, tempat, dan jumlah.
 */
function berisi( array $jenis ): array {
	global $wpdb;
	if ( ! $jenis ) {
		return array();
	}
	$tanda = implode( ', ', array_fill( 0, count( $jenis ), '%d' ) );
	$hasil = array();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $tanda hanya berisi %d, sebanyak $jenis.
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT s.id, s.jenis_id, s.jumlah, t.nama AS tempat FROM %i s JOIN %i t ON t.id = s.tempat_id WHERE s.jumlah > 0 AND s.jenis_id IN ( {$tanda} ) ORDER BY s.jumlah DESC, s.id", Database\tabel( 'stok' ), Database\tabel( 'tempat' ), ...$jenis ) ) as $satu ) {
		$hasil[ (int) $satu->jenis_id ][] = $satu;
	}
	return $hasil;
}

/** Yang pernah diterima satu orang, dari pengajuan maupun langsung (S-10). Terbaru dulu. */
function diterima( int $peminjam_id ): array {
	global $wpdb;
	return $wpdb->get_results(
		$wpdb->prepare(
			"SELECT m.*, j.nama, j.satuan, t.nama AS tempat
			FROM %i m JOIN %i s ON s.id = m.stok_id JOIN %i j ON j.id = s.jenis_id JOIN %i t ON t.id = s.tempat_id
			WHERE m.peminjam_id = %d AND m.arah = 'keluar' ORDER BY m.id DESC",
			Database\tabel( 'mutasi_stok' ),
			Database\tabel( 'stok' ),
			Database\tabel( 'jenis' ),
			Database\tabel( 'tempat' ),
			$peminjam_id
		)
	);
}

/** @return int ID stok. */
function masuk( int $jenis_id, int $tempat_id, int $jumlah, string $alasan = '' ): int {
	pastikan_jumlah( $jumlah );
	$alasan = Teks\opsional( $alasan, __( 'Keterangan', 'pikat-inventaris' ), 255 );
	return Database\transaksi( static fn(): int => tulis_masuk( $jenis_id, $tempat_id, $jumlah, $alasan ) );
}

/** Tanpa transaksi sendiri, supaya stok awal bisa tersimpan bersama jenis barunya. */
function tulis_masuk( int $jenis_id, int $tempat_id, int $jumlah, ?string $alasan ): int {
	$jenis = Jenis\kunci_aktif( $jenis_id );
	if ( 'jumlah' !== $jenis->cara_catat ) {
		/* translators: %s: nama jenis. */
		Gagal::lempar( sprintf( __( '%s dicatat per unit, jadi tidak punya stok. Tambah unitnya di menu Barang.', 'pikat-inventaris' ), $jenis->nama ) );
	}
	Tempat\pastikan_aktif( $tempat_id, __( 'Pilih tempat yang masih dipakai.', 'pikat-inventaris' ) );
	$stok_id = baris_stok( $jenis_id, $tempat_id );
	ubah_saldo( $stok_id, 'masuk', $jumlah, $alasan );
	return $stok_id;
}

/**
 * Untuk stok yang diimpor. Barisnya disisipkan biasa, bukan lewat baris_stok(), supaya yang
 * keburu dibuat petugas lain ditolak dan tidak diam-diam bertambah (L-13).
 */
function tulis_awal( int $jenis_id, int $tempat_id, int $jumlah, int $batas ): int {
	Database\sisip(
		'stok',
		array(
			'jenis_id'      => $jenis_id,
			'tempat_id'     => $tempat_id,
			'batas_menipis' => $batas,
		),
		__( 'Stoknya di tempat itu baru saja dibuat petugas lain.', 'pikat-inventaris' )
	);
	return tulis_masuk( $jenis_id, $tempat_id, $jumlah, alasan_awal() );
}

function alasan_awal(): string {
	return __( 'Stok awal', 'pikat-inventaris' );
}

/** ID baris untuk jenis dan tempat ini. Satu perintah, jadi dua petugas tidak bisa membuat dua baris. */
function baris_stok( int $jenis_id, int $tempat_id ): int {
	global $wpdb;
	Database\tulis( static fn() => $wpdb->query( $wpdb->prepare( 'INSERT INTO %i ( jenis_id, tempat_id ) VALUES ( %d, %d ) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID( id )', Database\tabel( 'stok' ), $jenis_id, $tempat_id ) ) );
	return (int) $wpdb->insert_id;
}

/**
 * Tanpa pengajuan (S-10). Yang sudah dijanjikan boleh terlewati, karena petugas yang
 * memutuskan. Halamannya memberi tahu lebih dulu.
 *
 * @param int|null $peminjam_id Kosong untuk kebutuhan lab.
 * @return int ID mutasi.
 */
function keluar( int $stok_id, int $jumlah, string $keperluan, ?int $peminjam_id = null ): int {
	pastikan_jumlah( $jumlah );
	$keperluan = Teks\wajib( $keperluan, __( 'Keperluan', 'pikat-inventaris' ), 255 );
	return Database\transaksi(
		static function () use ( $stok_id, $jumlah, $keperluan, $peminjam_id ): int {
			if ( null !== $peminjam_id ) {
				$orang = Database\kunci_baris( 'peminjam', $peminjam_id, __( 'Peminjam tidak ditemukan. Pilih dari daftar.', 'pikat-inventaris' ) );
				if ( null !== $orang->diarsipkan_pada ) {
					/* translators: %s: nama peminjam. */
					Gagal::lempar( sprintf( __( '%s ada di arsip. Kembalikan dulu datanya.', 'pikat-inventaris' ), $orang->nama ) );
				}
			}
			return ubah_saldo( $stok_id, 'keluar', -$jumlah, $keperluan, array( 'peminjam_id' => $peminjam_id ) );
		}
	);
}

/**
 * @param int $hasil_hitung Jumlah yang benar-benar ada di rak, bukan selisihnya (S-11).
 * @param int $saldo_dilihat Saldo yang tampil di form. Kalau sudah berubah, hitungan fisiknya
 *                           belum tentu masih benar.
 * @return int ID mutasi.
 */
function koreksi( int $stok_id, int $hasil_hitung, int $saldo_dilihat, string $alasan ): int {
	pastikan_jumlah( $hasil_hitung, __( 'Hasil hitung', 'pikat-inventaris' ), 0 );
	$alasan = Teks\wajib( $alasan, __( 'Alasan', 'pikat-inventaris' ), 255 );
	return Database\transaksi(
		static function () use ( $stok_id, $hasil_hitung, $saldo_dilihat, $alasan ): int {
			// Jenisnya dikunci lebih dulu, supaya saldonya tidak terisi lagi tepat saat jenisnya diarsipkan.
			Jenis\kunci_aktif( (int) ( ambil( $stok_id )->jenis_id ?? 0 ) );
			$stok = kunci( $stok_id );
			if ( (int) $stok->jumlah !== $saldo_dilihat ) {
				Gagal::lempar(
					/* translators: 1: saldo di form, 2: saldo sekarang. */
					sprintf( __( 'Saldonya berubah dari %1$s menjadi %2$s sejak form ini dibuka. Hitung lagi.', 'pikat-inventaris' ), Teks\jumlah( $saldo_dilihat ), Teks\jumlah( (int) $stok->jumlah ) ),
					Gagal::MUAT_ULANG
				);
			}
			if ( $hasil_hitung === $saldo_dilihat ) {
				Gagal::lempar( __( 'Sudah cocok, tidak ada yang perlu dikoreksi.', 'pikat-inventaris' ) );
			}
			return ubah_saldo( $stok_id, 'koreksi', $hasil_hitung - $saldo_dilihat, $alasan );
		}
	);
}

/** @param int $batas 0 berarti tidak diawasi. */
function atur_batas( int $stok_id, int $batas ): void {
	pastikan_jumlah( $batas, __( 'Batas menipis', 'pikat-inventaris' ), 0 );
	Database\transaksi(
		static function () use ( $stok_id, $batas ): void {
			$lama = (int) kunci( $stok_id )->batas_menipis;
			if ( $lama === $batas ) {
				return;
			}
			Database\perbarui( 'stok', array( 'batas_menipis' => $batas ), array( 'id' => $stok_id ) );
			Database\catat( 'ubah_batas_stok', 'stok', $stok_id, array( 'dari' => $lama, 'ke' => $batas ) );
		}
	);
}

function kunci( int $id ): object {
	return Database\kunci_baris( 'stok', $id, pesan_tidak_ada() );
}

function pesan_tidak_ada(): string {
	return __( 'Stok tidak ditemukan.', 'pikat-inventaris' );
}

/**
 * Satu-satunya tempat saldo berubah, selalu bersama mutasinya (S-2). Harus dipanggil di
 * dalam transaksi, dan sengaja tidak membukanya sendiri.
 *
 * @param int   $perubahan Minus untuk keluar.
 * @param array $kaitan    peminjam_id dan pengajuan_isi_id.
 * @return int ID mutasi.
 */
function ubah_saldo( int $stok_id, string $arah, int $perubahan, ?string $alasan, array $kaitan = array() ): int {
	global $wpdb;
	// Syaratnya diperiksa database bersamaan dengan pengurangannya, jadi dua petugas tidak bisa sama-sama lolos (S-3).
	$berubah = Database\tulis(
		static fn() => $perubahan < 0
			? $wpdb->query( $wpdb->prepare( 'UPDATE %i SET jumlah = jumlah - %d WHERE id = %d AND jumlah >= %d', Database\tabel( 'stok' ), -$perubahan, $stok_id, -$perubahan ) )
			: $wpdb->query( $wpdb->prepare( 'UPDATE %i SET jumlah = jumlah + %d WHERE id = %d AND jumlah <= %d', Database\tabel( 'stok' ), $perubahan, $stok_id, JUMLAH_MAKSIMAL - $perubahan ) )
	);
	$sisa    = (int) kunci( $stok_id )->jumlah;
	if ( ! $berubah ) {
		$stok = ambil( $stok_id );
		Gagal::lempar(
			$perubahan < 0
				/* translators: 1: nama tempat, 2: jumlah beserta satuannya. */
				? sprintf( __( 'Sisa di %1$s tinggal %2$s.', 'pikat-inventaris' ), $stok->tempat, Teks\jumlah( $sisa, $stok->satuan ) )
				/* translators: 1: jumlah beserta satuannya, 2: saldo sekarang. */
				: sprintf( __( 'Saldo satu tempat paling banyak %1$s, dan sekarang sudah %2$s.', 'pikat-inventaris' ), Teks\jumlah( JUMLAH_MAKSIMAL ), Teks\jumlah( $sisa, $stok->satuan ) )
		);
	}
	$id = Database\sisip(
		'mutasi_stok',
		$kaitan + array(
			'stok_id'     => $stok_id,
			'arah'        => $arah,
			'perubahan'   => $perubahan,
			'sisa'        => $sisa,
			'alasan'      => $alasan,
			'dibuat_pada' => Waktu\sekarang(),
			'dibuat_oleh' => get_current_user_id(),
		)
	);
	Database\catat( 'stok_' . $arah, 'stok', $stok_id, array( 'mutasi_id' => $id, 'perubahan' => $perubahan, 'sisa' => $sisa ) );
	return $id;
}
