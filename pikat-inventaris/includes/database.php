<?php
/**
 * Struktur tabel, transaksi, dan log.
 */

namespace Pikat\Database;

use Pikat\Gagal;
use Pikat\Kasus;
use Pikat\Pemasangan;

defined( 'ABSPATH' ) || exit;

/** Naikkan setiap kali struktur tabel berubah. */
const VERSI = '12';

/** Nomor error MySQL dan MariaDB untuk pelanggaran kunci unik. */
const KODE_GANDA = 1062;

function tabel( string $nama ): string {
	global $wpdb;
	return $wpdb->prefix . 'pikat_' . $nama;
}

/**
 * Hook aktivasi tidak berjalan saat plugin diperbarui, jadi versinya dicek
 * setiap plugin dimuat.
 */
function perbarui_struktur(): void {
	global $wpdb;
	if ( ! perlu_diperbarui() ) {
		return;
	}
	// Tepat setelah plugin diperbarui, dua orang bisa membuka situs bersamaan. Cukup satu yang mengerjakan.
	if ( '1' !== $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', nama_kunci_pembaruan() ) ) ) {
		return;
	}
	try {
		// Dibaca ulang dari database, karena bisa saja baru selesai dikerjakan orang lain.
		wp_cache_delete( 'alloptions', 'options' );
		if ( ! perlu_diperbarui() ) {
			return;
		}
		buat_tabel();
		longgarkan_penyerahan();
		// Kalau ada tabel atau kolom yang gagal dibuat, versinya jangan dicatat supaya dicoba lagi.
		if ( struktur_lengkap() && penyerahan_boleh_kosong() ) {
			isi_jenis_unit();
			if ( (int) get_option( 'pikat_versi_db' ) < 8 ) {
				anggap_sudah_ditegur();
			}
			if ( (int) get_option( 'pikat_versi_db' ) < 11 ) {
				Kasus\buatkan_untuk_unit_rusak();
			}
			Pemasangan\pasang_role();
			update_option( 'pikat_versi_db', VERSI );
		}
	} catch ( Gagal $e ) {
		// Situsnya tetap harus bisa dibuka. Versinya belum dicatat, jadi dicoba lagi saat halaman berikutnya dimuat.
		error_log( 'PIKAT belum selesai memperbarui database.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	} finally {
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', nama_kunci_pembaruan() ) );
	}
}

/**
 * Dibandingkan sebagai angka. Kalau versi plugin yang lebih lama dipasang lagi, strukturnya
 * sudah lebih baru dan tidak boleh disentuh. Kalau catatan versinya ikut turun, langkah
 * migrasi yang sudah pernah jalan akan terulang (U-6).
 */
function perlu_diperbarui(): bool {
	return (int) get_option( 'pikat_versi_db' ) < (int) VERSI;
}

/** GET_LOCK() berlaku untuk seluruh server database, jadi namanya harus khas untuk situs ini. */
function nama_kunci_pembaruan(): string {
	global $wpdb;
	return 'pikat_' . md5( DB_NAME . $wpdb->prefix );
}

/**
 * @return array Perubahan yang dilakukan dbDelta(). Kosong berarti sudah sesuai.
 */
function buat_tabel(): array {
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	return dbDelta( array_values( struktur() ) );
}

/**
 * Mengelompokkan unit yang belum punya jenis menurut namanya (K-3).
 *
 * Kesamaan nama sengaja dinilai database, bukan PHP. Kunci unik di tabel jenis
 * menganggap "Café" sama dengan "Cafe", dan PHP tidak.
 */
function isi_jenis_unit(): void {
	global $wpdb;
	transaksi(
		static function () use ( $wpdb ): void {
			// IGNORE melewati nama yang menurut kunci uniknya sudah ada.
			$jenis = tulis(
				static fn() => $wpdb->query(
					$wpdb->prepare(
						'INSERT IGNORE INTO %i ( nama, dibuat_pada ) SELECT TRIM( nama ), %s FROM %i WHERE jenis_id IS NULL ORDER BY id',
						tabel( 'jenis' ),
						current_time( 'mysql', true ),
						tabel( 'unit' )
					)
				)
			);
			$unit  = tulis(
				static fn() => $wpdb->query(
					$wpdb->prepare(
						'UPDATE %i u JOIN %i j ON j.nama = TRIM( u.nama ) SET u.jenis_id = j.id, u.nama = j.nama WHERE u.jenis_id IS NULL',
						tabel( 'unit' ),
						tabel( 'jenis' )
					)
				)
			);
			$sisa  = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i u LEFT JOIN %i j ON j.id = u.jenis_id WHERE j.id IS NULL', tabel( 'unit' ), tabel( 'jenis' ) ) );
			if ( '0' !== $sisa ) {
				throw gagal_simpan();
			}
			if ( $unit ) {
				catat( 'kelompokkan_unit', 'jenis', 0, compact( 'jenis', 'unit' ) );
			}
		}
	);
}

/**
 * Unit yang baru disiapkan memang belum diserahkan (J-9). dbDelta() hanya membandingkan
 * tipe dan nilai bawaan kolom, jadi NOT NULL menjadi NULL harus diubah sendiri.
 */
function longgarkan_penyerahan(): void {
	global $wpdb;
	if ( ! penyerahan_boleh_kosong() ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- tabel milik PIKAT sendiri, dan dbDelta() tidak bisa melonggarkan NOT NULL.
		tulis( static fn() => $wpdb->query( $wpdb->prepare( 'ALTER TABLE %i MODIFY diserahkan_pada datetime NULL, MODIFY diserahkan_oleh bigint(20) unsigned NULL', tabel( 'pinjaman' ) ) ) );
	}
}

/** struktur_lengkap() hanya melihat nama kolom, jadi hasil ALTER TABLE dibaca lagi dari database. */
function penyerahan_boleh_kosong(): bool {
	global $wpdb;
	$boleh = array_column( $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i', tabel( 'pinjaman' ) ) ), 'Null', 'Field' );
	return 'YES' === ( $boleh['diserahkan_pada'] ?? '' ) && 'YES' === ( $boleh['diserahkan_oleh'] ?? '' );
}

/**
 * Pinjaman yang sudah terlambat sebelum ada email tidak dikirimi lagi. Tanpa ini, pemeriksa
 * yang pertama akan mengirimi semuanya sekaligus. Petugas menagihnya lewat tindak lanjut.
 */
function anggap_sudah_ditegur(): void {
	global $wpdb;
	tulis( static fn() => $wpdb->query( $wpdb->prepare( "UPDATE %i SET ditegur_untuk = tenggat WHERE status = 'dipinjam' AND tenggat < %s AND ditegur_untuk IS NULL", tabel( 'pinjaman' ), current_time( 'mysql', true ) ) ) );
}

/** Kolomnya ikut dicek, karena pembaruan plugin sering hanya menambah kolom di tabel lama. */
function struktur_lengkap(): bool {
	global $wpdb;
	foreach ( struktur() as $nama => $sql ) {
		if ( null === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( tabel( $nama ) ) ) ) ) {
			return false;
		}
		// Nama kolom huruf kecil di awal baris. PRIMARY, UNIQUE, dan KEY ditulis huruf besar.
		preg_match_all( '/^  ([a-z_]+) /m', $sql, $kolom );
		if ( array_diff( $kolom[1], $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', tabel( $nama ) ) ) ) ) {
			return false;
		}
	}
	return true;
}

/**
 * dbDelta() membaca SQL sebagai teks. Dua spasi setelah PRIMARY KEY dan satu
 * kolom per baris bukan soal gaya, tanpa itu perubahannya salah terbaca.
 *
 * @return array<string, string> Nama tabel => SQL.
 */
function struktur(): array {
	global $wpdb;
	$p = $wpdb->prefix . 'pikat_';
	$c = $wpdb->get_charset_collate();

	return array(
		'tempat'               => "CREATE TABLE {$p}tempat (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  nama varchar(191) NOT NULL,
  aktif tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY  (id),
  UNIQUE KEY nama (nama)
) ENGINE=InnoDB {$c};",
		'unit'                 => "CREATE TABLE {$p}unit (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  nomor varchar(100) NOT NULL,
  nama varchar(191) NOT NULL,
  jenis_id bigint(20) unsigned NULL,
  tempat_asal_id bigint(20) unsigned NOT NULL,
  tempat_sekarang_id bigint(20) unsigned NOT NULL,
  kondisi varchar(20) NOT NULL DEFAULT 'baik',
  catatan text NULL,
  dibuat_pada datetime NOT NULL,
  diarsipkan_pada datetime NULL,
  PRIMARY KEY  (id),
  KEY jenis_id (jenis_id),
  UNIQUE KEY nomor (nomor)
) ENGINE=InnoDB {$c};",
		'kelengkapan_unit'     => "CREATE TABLE {$p}kelengkapan_unit (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  unit_id bigint(20) unsigned NOT NULL,
  nama varchar(191) NOT NULL,
  jumlah int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY  (id),
  UNIQUE KEY unit_nama (unit_id,nama)
) ENGINE=InnoDB {$c};",
		'pinjaman'             => "CREATE TABLE {$p}pinjaman (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  unit_id bigint(20) unsigned NOT NULL,
  kunci_unit_id bigint(20) unsigned NULL,
  peminjam_id bigint(20) unsigned NULL,
  peminjam_nama varchar(191) NOT NULL,
  peminjam_identitas varchar(100) NULL,
  pengajuan_isi_id bigint(20) unsigned NULL,
  keperluan varchar(255) NULL,
  status varchar(20) NOT NULL DEFAULT 'dipinjam',
  disiapkan_pada datetime NULL,
  disiapkan_oleh bigint(20) unsigned NULL,
  diserahkan_pada datetime NULL,
  diserahkan_oleh bigint(20) unsigned NULL,
  tenggat datetime NOT NULL,
  hilang_pada datetime NULL,
  hilang_oleh bigint(20) unsigned NULL,
  hilang_alasan text NULL,
  diterima_pada datetime NULL,
  diterima_oleh bigint(20) unsigned NULL,
  diterima_di bigint(20) unsigned NULL,
  diperiksa_pada datetime NULL,
  diperiksa_oleh bigint(20) unsigned NULL,
  hasil_periksa varchar(20) NULL,
  catatan text NULL,
  diingatkan_untuk datetime NULL,
  ditegur_untuk datetime NULL,
  dilepas_pada datetime NULL,
  dilepas_oleh bigint(20) unsigned NULL,
  alasan_dilepas varchar(255) NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY kunci_unit_id (kunci_unit_id),
  KEY unit_id (unit_id),
  KEY peminjam_id (peminjam_id),
  KEY pengajuan_isi_id (pengajuan_isi_id),
  KEY status_tenggat (status,tenggat)
) ENGINE=InnoDB {$c};",
		'kelengkapan_pinjaman' => "CREATE TABLE {$p}kelengkapan_pinjaman (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  pinjaman_id bigint(20) unsigned NOT NULL,
  nama varchar(191) NOT NULL,
  jumlah_diserahkan int(10) unsigned NOT NULL,
  jumlah_kembali int(10) unsigned NOT NULL DEFAULT 0,
  status varchar(20) NOT NULL DEFAULT 'menunggu',
  catatan text NULL,
  diselesaikan_pada datetime NULL,
  diselesaikan_oleh bigint(20) unsigned NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY pinjaman_nama (pinjaman_id,nama)
) ENGINE=InnoDB {$c};",
		'peminjam'             => "CREATE TABLE {$p}peminjam (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NULL,
  nama varchar(191) NOT NULL,
  identitas varchar(100) NULL,
  kelompok varchar(100) NULL,
  golongan varchar(20) NOT NULL DEFAULT 'anggota',
  whatsapp varchar(20) NULL,
  email varchar(191) NULL,
  catatan text NULL,
  dibuat_pada datetime NOT NULL,
  diarsipkan_pada datetime NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY user_id (user_id),
  UNIQUE KEY identitas (identitas),
  KEY nama (nama)
) ENGINE=InnoDB {$c};",
		'tindak_lanjut'        => "CREATE TABLE {$p}tindak_lanjut (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  pinjaman_id bigint(20) unsigned NOT NULL,
  cara varchar(20) NOT NULL,
  hasil text NOT NULL,
  janji_kembali datetime NULL,
  dibuat_pada datetime NOT NULL,
  dibuat_oleh bigint(20) unsigned NOT NULL,
  PRIMARY KEY  (id),
  KEY pinjaman_id (pinjaman_id)
) ENGINE=InnoDB {$c};",
		'kategori'             => "CREATE TABLE {$p}kategori (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  nama varchar(191) NOT NULL,
  ikon varchar(50) NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY nama (nama)
) ENGINE=InnoDB {$c};",
		'jenis'                => "CREATE TABLE {$p}jenis (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  nama varchar(191) NOT NULL,
  kategori_id bigint(20) unsigned NULL,
  merek varchar(191) NULL,
  spesifikasi text NULL,
  foto_id bigint(20) unsigned NULL,
  cara_catat varchar(20) NOT NULL DEFAULT 'unit',
  satuan varchar(30) NULL,
  izin varchar(20) NOT NULL DEFAULT 'tidak',
  maks_per_orang int(10) unsigned NULL,
  dibuat_pada datetime NOT NULL,
  diarsipkan_pada datetime NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY nama (nama),
  KEY kategori_id (kategori_id)
) ENGINE=InnoDB {$c};",
		'kelengkapan_jenis'    => "CREATE TABLE {$p}kelengkapan_jenis (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  jenis_id bigint(20) unsigned NOT NULL,
  nama varchar(191) NOT NULL,
  jumlah int(10) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY  (id),
  UNIQUE KEY jenis_nama (jenis_id,nama)
) ENGINE=InnoDB {$c};",
		'pengajuan'            => "CREATE TABLE {$p}pengajuan (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  peminjam_id bigint(20) unsigned NOT NULL,
  keperluan varchar(255) NOT NULL,
  tenggat_diminta datetime NULL,
  status varchar(20) NOT NULL DEFAULT 'menunggu',
  alasan text NULL,
  dibuat_pada datetime NOT NULL,
  diputus_pada datetime NULL,
  diputus_oleh bigint(20) unsigned NULL,
  PRIMARY KEY  (id),
  KEY peminjam_status (peminjam_id,status),
  KEY status_dibuat (status,dibuat_pada)
) ENGINE=InnoDB {$c};",
		'pengajuan_isi'        => "CREATE TABLE {$p}pengajuan_isi (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  pengajuan_id bigint(20) unsigned NOT NULL,
  jenis_id bigint(20) unsigned NOT NULL,
  nama_jenis varchar(191) NOT NULL,
  jumlah_diminta int(10) unsigned NOT NULL,
  jumlah_disetujui int(10) unsigned NULL,
  jumlah_diserahkan int(10) unsigned NOT NULL DEFAULT 0,
  satuan varchar(30) NULL,
  ditutup_pada datetime NULL,
  alasan_ditutup varchar(255) NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY pengajuan_jenis (pengajuan_id,jenis_id),
  KEY jenis_id (jenis_id)
) ENGINE=InnoDB {$c};",
		'tambah_waktu'         => "CREATE TABLE {$p}tambah_waktu (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  pinjaman_id bigint(20) unsigned NOT NULL,
  kunci_pinjaman_id bigint(20) unsigned NULL,
  tenggat_lama datetime NOT NULL,
  tenggat_diminta datetime NOT NULL,
  tenggat_diberikan datetime NULL,
  alasan varchar(255) NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'menunggu',
  jawaban varchar(255) NULL,
  dibuat_pada datetime NOT NULL,
  diputus_pada datetime NULL,
  diputus_oleh bigint(20) unsigned NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY kunci_pinjaman_id (kunci_pinjaman_id),
  KEY pinjaman_id (pinjaman_id)
) ENGINE=InnoDB {$c};",
		'sanksi'               => "CREATE TABLE {$p}sanksi (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  peminjam_id bigint(20) unsigned NOT NULL,
  pinjaman_id bigint(20) unsigned NOT NULL,
  mulai datetime NOT NULL,
  sampai datetime NOT NULL,
  dicabut_pada datetime NULL,
  dicabut_oleh bigint(20) unsigned NULL,
  alasan_cabut varchar(255) NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY pinjaman_id (pinjaman_id),
  KEY peminjam_sampai (peminjam_id,sampai)
) ENGINE=InnoDB {$c};",
		'pendaftaran'          => "CREATE TABLE {$p}pendaftaran (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  nama varchar(191) NOT NULL,
  identitas varchar(100) NOT NULL,
  kelompok varchar(100) NOT NULL,
  whatsapp varchar(20) NOT NULL,
  email varchar(191) NULL,
  status varchar(20) NOT NULL DEFAULT 'menunggu',
  alasan varchar(255) NULL,
  dibuat_pada datetime NOT NULL,
  diputus_pada datetime NULL,
  diputus_oleh bigint(20) unsigned NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY user_id (user_id),
  KEY identitas (identitas),
  KEY status_dibuat (status,dibuat_pada)
) ENGINE=InnoDB {$c};",
		'stok'                 => "CREATE TABLE {$p}stok (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  jenis_id bigint(20) unsigned NOT NULL,
  tempat_id bigint(20) unsigned NOT NULL,
  jumlah int(10) unsigned NOT NULL DEFAULT 0,
  batas_menipis int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY jenis_tempat (jenis_id,tempat_id)
) ENGINE=InnoDB {$c};",
		'mutasi_stok'          => "CREATE TABLE {$p}mutasi_stok (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  stok_id bigint(20) unsigned NOT NULL,
  arah varchar(20) NOT NULL,
  perubahan int(11) NOT NULL,
  sisa int(10) unsigned NOT NULL,
  alasan varchar(255) NULL,
  pengajuan_isi_id bigint(20) unsigned NULL,
  peminjam_id bigint(20) unsigned NULL,
  dibuat_pada datetime NOT NULL,
  dibuat_oleh bigint(20) unsigned NOT NULL,
  PRIMARY KEY  (id),
  KEY stok_id (stok_id),
  KEY pengajuan_isi_id (pengajuan_isi_id)
) ENGINE=InnoDB {$c};",
		'kasus'                => "CREATE TABLE {$p}kasus (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  unit_id bigint(20) unsigned NOT NULL,
  kunci_unit_id bigint(20) unsigned NULL,
  pinjaman_id bigint(20) unsigned NULL,
  kerusakan text NOT NULL,
  penyebab varchar(20) NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'terbuka',
  hasil text NULL,
  dibuka_pada datetime NOT NULL,
  dibuka_oleh bigint(20) unsigned NOT NULL,
  ditutup_pada datetime NULL,
  ditutup_oleh bigint(20) unsigned NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY kunci_unit_id (kunci_unit_id),
  KEY unit_id (unit_id),
  KEY pinjaman_id (pinjaman_id)
) ENGINE=InnoDB {$c};",
		'kasus_catatan'        => "CREATE TABLE {$p}kasus_catatan (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  kasus_id bigint(20) unsigned NOT NULL,
  isi text NOT NULL,
  untuk_peminjam tinyint(1) NOT NULL DEFAULT 0,
  dibuat_pada datetime NOT NULL,
  dibuat_oleh bigint(20) unsigned NOT NULL,
  PRIMARY KEY  (id),
  KEY kasus_id (kasus_id)
) ENGINE=InnoDB {$c};",
		'kasus_foto'           => "CREATE TABLE {$p}kasus_foto (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  kasus_id bigint(20) unsigned NOT NULL,
  tipe varchar(30) NOT NULL,
  isi mediumblob NOT NULL,
  dibuat_pada datetime NOT NULL,
  dibuat_oleh bigint(20) unsigned NOT NULL,
  PRIMARY KEY  (id),
  KEY kasus_id (kasus_id)
) ENGINE=InnoDB {$c};",
		'impor'                => "CREATE TABLE {$p}impor (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  jenis varchar(20) NOT NULL,
  isi longtext NOT NULL,
  dibuat_pada datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY user_id (user_id)
) ENGINE=InnoDB {$c};",
		'log'                  => "CREATE TABLE {$p}log (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  aksi varchar(50) NOT NULL,
  objek varchar(50) NOT NULL,
  objek_id bigint(20) unsigned NOT NULL,
  data longtext NULL,
  dibuat_pada datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY objek (objek,objek_id),
  KEY dibuat_pada (dibuat_pada),
  KEY user_id (user_id)
) ENGINE=InnoDB {$c};",
	);
}

/**
 * Semua langkah di dalam $kerja tersimpan bersama atau tidak sama sekali.
 *
 * Kalau koneksi putus, $wpdb biasanya menyambung ulang lalu mengulang kueri
 * terakhir. Koneksi barunya tidak berada di dalam transaksi ini, jadi sisa
 * langkahnya langsung tersimpan sendiri dan COMMIT tetap terlihat sukses.
 * Karena itu sambung ulang dimatikan selama transaksi. Akibatnya WordPress
 * berhenti dengan halaman error database, dan itu lebih baik daripada data
 * yang tersimpan setengah.
 */
function transaksi( callable $kerja ): mixed {
	global $wpdb;
	static $berjalan = false;
	// START TRANSACTION kedua langsung menyimpan yang pertama, jadi ini selalu salah kode, bukan salah isian.
	if ( $berjalan ) {
		throw new \LogicException( 'Transaksi tidak bisa dibuka di dalam transaksi lain.' );
	}
	if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
		throw gagal_simpan();
	}
	// Sesudah START TRANSACTION, karena sebelum itu menyambung ulang masih aman.
	$sambung_ulang           = $wpdb->reconnect_retries;
	$wpdb->reconnect_retries = 0;
	$berjalan                = true;
	try {
		$hasil = $kerja();
		if ( false === $wpdb->query( 'COMMIT' ) ) {
			throw gagal_simpan();
		}
		return $hasil;
	} catch ( \Throwable $e ) {
		$wpdb->query( 'ROLLBACK' );
		throw $e;
	} finally {
		$berjalan                = false;
		$wpdb->reconnect_retries = $sambung_ulang;
	}
}

/**
 * Untuk yang tidak punya baris atau kunci unik yang bisa diandalkan. Diambil di luar
 * transaksi, supaya orang berikutnya baru mulai setelah hasil yang ini tersimpan.
 */
function dengan_kunci( string $nama, callable $kerja ): mixed {
	global $wpdb;
	// Nama kuncinya berlaku di seluruh server database dan paling panjang 64 karakter.
	$kunci = 'pikat_' . md5( DB_NAME . $wpdb->prefix . $nama );
	if ( '1' !== $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $kunci ) ) ) {
		throw gagal_simpan();
	}
	try {
		return $kerja();
	} finally {
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $kunci ) );
	}
}

/**
 * @param string $pesan_ganda Pesan untuk petugas kalau melanggar kunci unik.
 * @return int ID baris baru.
 */
function sisip( string $tabel, array $data, string $pesan_ganda = '' ): int {
	global $wpdb;
	tulis( static fn() => $wpdb->insert( tabel( $tabel ), $data ), $pesan_ganda );
	return (int) $wpdb->insert_id;
}

/**
 * @return int Jumlah baris yang berubah.
 */
function perbarui( string $tabel, array $data, array $syarat, string $pesan_ganda = '' ): int {
	global $wpdb;
	return tulis( static fn() => $wpdb->update( tabel( $tabel ), $data, $syarat ), $pesan_ganda );
}

function hapus( string $tabel, array $syarat ): int {
	global $wpdb;
	return tulis( static fn() => $wpdb->delete( tabel( $tabel ), $syarat ) );
}

/**
 * $wpdb tidak melempar exception, hasilnya cuma false. Semua penulisan lewat
 * sini supaya tidak ada langkah gagal yang terlewat dan tetap di-COMMIT.
 */
function tulis( callable $kueri, string $pesan_ganda = '' ): int {
	global $wpdb;

	// Error yang tercetak ke layar akan merusak redirect setelah form diproses.
	$sudah_diam = $wpdb->suppress_errors( true );
	$hasil      = $kueri();
	$kode       = false === $hasil ? kode_error() : 0;
	$wpdb->suppress_errors( $sudah_diam );

	if ( false !== $hasil ) {
		return (int) $hasil;
	}
	if ( KODE_GANDA === $kode && '' !== $pesan_ganda ) {
		Gagal::lempar( $pesan_ganda );
	}
	if ( ! $sudah_diam ) {
		// Hanya pesan error, bukan isi kuerinya, karena kueri bisa memuat nama peminjam.
		error_log( 'PIKAT gagal menyimpan, kode ' . $kode ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
	throw gagal_simpan();
}

function kode_error(): int {
	global $wpdb;
	// phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_errno -- $wpdb hanya memberi pesan errornya, bukan nomornya. Tidak ada kueri yang dijalankan di sini.
	return $wpdb->dbh instanceof \mysqli ? mysqli_errno( $wpdb->dbh ) : 0;
}

/**
 * Mengambil satu baris dan menguncinya sampai transaksi selesai. Petugas lain
 * yang mengurus baris yang sama otomatis menunggu.
 */
function kunci_baris( string $tabel, int $id, string $pesan_kosong ): object {
	global $wpdb;
	$sudah_diam = $wpdb->suppress_errors( true );
	$baris      = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', tabel( $tabel ), $id ) );
	$wpdb->suppress_errors( $sudah_diam );
	if ( ! $baris ) {
		throw '' === $wpdb->last_error ? new Gagal( $pesan_kosong ) : gagal_simpan();
	}
	return $baris;
}

/**
 * Jejak siapa, kapan, dan apa (U-1). Jangan menaruh nama peminjam di $data,
 * cukup ID pinjamannya, supaya data pribadi tidak tersebar di dua tempat.
 */
function catat( string $aksi, string $objek, int $objek_id, array $data = array() ): void {
	sisip(
		'log',
		array(
			'user_id'     => get_current_user_id(),
			'aksi'        => $aksi,
			'objek'       => $objek,
			'objek_id'    => $objek_id,
			'data'        => $data ? wp_json_encode( $data ) : null,
			'dibuat_pada' => current_time( 'mysql', true ),
		)
	);
}

function gagal_simpan(): Gagal {
	return new Gagal( __( 'Data belum tersimpan karena ada gangguan di database. Coba lagi sebentar.', 'pikat-inventaris' ) );
}
