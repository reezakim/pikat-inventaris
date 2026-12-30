<?php
/**
 * Alat kecil untuk menulis tes, supaya tidak butuh Composer.
 */

namespace Pikat\Tes;

use Pikat\Database;
use Pikat\Email;
use Pikat\Gagal;
use Pikat\Halaman;
use Pikat\Pendaftaran;
use Pikat\Pengaturan;

defined( 'ABSPATH' ) || exit;

final class Hasil {
	public static int $lulus       = 0;
	public static array $gagal     = array();
	public static string $terakhir = 'belum ada';
	public static bool $selesai    = false;
	public static bool $lewati     = false;
	/** Dibedakan per bagian, supaya dua bagian bisa berjalan bersamaan tanpa berebut tabel. */
	public static string $awalan   = 'tes_';
}

/** Dilempar pengganti wp_die(), supaya penolakan bisa diperiksa. */
final class Ditolak extends \RuntimeException {}

/** Dilempar pengganti pengalihan halaman, karena sesudahnya penangan form memanggil exit. */
final class Dialihkan extends \RuntimeException {}

/**
 * Pengaturan PIKAT selama tes hanya ada di sini. Tabel opsinya milik situs asli, jadi
 * tidak boleh ikut berubah, dan isinya tidak boleh memengaruhi hasil tes.
 */
final class Opsi {
	public static array $isi = array();

	public static function alihkan(): void {
		foreach ( opsi_bawaan() as $nama => $bawaan ) {
			add_filter( 'pre_option_' . $nama, static fn() => self::$isi[ $nama ] );
			add_filter( 'pre_update_option_' . $nama, static function ( $baru, $lama ) use ( $nama ) {
				self::$isi[ $nama ] = $baru;
				return $lama;
			}, 10, 2 );
		}
	}
}

/** Tidak ada email yang benar-benar dikirim selama tes. Semuanya berhenti di sini. */
final class Surat {
	/** @var array[] Isi wp_mail(), ditambah dalam_transaksi. */
	public static array $semua         = array();
	public static bool $sampai         = true;
	public static ?\Throwable $lempar = null;

	public static function tangkap( $batal, array $isi ): bool {
		global $wpdb;
		$isi['ke']              = array_values( (array) $isi['to'] );
		$isi['dalam_transaksi'] = '1' === $wpdb->get_var( 'SELECT @@in_transaction' );
		self::$semua[]          = $isi;
		if ( self::$lempar ) {
			throw self::$lempar;
		}
		return self::$sampai;
	}

	/** Mengosongkan kotaknya, lalu mengembalikan isinya. */
	public static function ambil(): array {
		$isi         = self::$semua;
		self::$semua = array();
		return $isi;
	}
}

/** Kode pendaftaran ikut, walaupun bukan angka dan tidak diisi lewat form Pengaturan. */
function opsi_bawaan(): array {
	return Pengaturan\BAWAAN + array( Pendaftaran\OPSI_KODE => '', 'pikat_kop' => array() );
}

/** @param array $isi Nama opsi => nilainya, hanya selama tes yang sedang berjalan. */
function atur_opsi( array $isi ): void {
	Opsi::$isi = array_merge( Opsi::$isi, $isi );
}

/**
 * Di situs yang baru dipasang, dua bagian berebut membuat halaman PIKAT. Yang kalah menunggu
 * sampai halamannya jadi, bukan mengerjakan tes tanpa halaman.
 */
function tunggu_halaman(): void {
	for ( $ke = 0; $ke < 100 && false === get_option( Halaman\OPSI ); $ke++ ) {
		Halaman\buat( true );
		usleep( 100000 );
	}
}

function siapkan(): void {
	global $wpdb;
	Opsi::alihkan();
	add_filter( 'pre_wp_mail', array( Surat::class, 'tangkap' ), 1, 2 );
	$wpdb->prefix = Hasil::$awalan;
	$wpdb->suppress_errors( true );
	hapus_tabel_tes();
	Database\buat_tabel();
	wp_set_current_user( (int) get_users( array( 'role' => 'administrator', 'fields' => 'ID', 'number' => 1 ) )[0] );
}

function bereskan( string $prefix_asli ): void {
	global $wpdb;
	if ( Hasil::$awalan !== $wpdb->prefix ) {
		return;
	}
	hapus_tabel_tes();
	// Titipannya ada di tabel opsi asli.
	delete_transient( Email\nama_jeda() );
	$wpdb->prefix = $prefix_asli;
	$wpdb->suppress_errors( false );
}

function hapus_tabel_tes(): void {
	global $wpdb;
	$wpdb->query( 'ROLLBACK' );
	$pola = $wpdb->esc_like( Hasil::$awalan . 'pikat_' ) . '%';
	foreach ( $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $pola ) ) as $tabel ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE %i', $tabel ) );
	}
}

/**
 * Nomor berikutnya masih 1 berarti tabelnya belum disentuh sejak dikosongkan, termasuk oleh
 * INSERT yang dibatalkan. Tabel seperti itu dilewati, karena TRUNCATE yang paling lama di sini.
 */
function kosongkan_tabel(): void {
	global $wpdb;
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( Hasil::$awalan . 'pikat_' ) . '%' ) ) as $tabel ) {
		if ( '1' !== (string) $tabel->Auto_increment ) {
			$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', $tabel->Name ) );
		}
	}
}

/** Setiap tes mulai dari tabel kosong, supaya urutannya tidak berpengaruh. */
function tes( string $nama, callable $isi ): void {
	global $wpdb;
	if ( Hasil::$lewati ) {
		return;
	}
	kosongkan_tabel();
	Hasil::$terakhir = $nama;
	Opsi::$isi       = opsi_bawaan();
	Surat::$semua    = array();
	Surat::$sampai   = true;
	Surat::$lempar   = null;
	delete_transient( Email\nama_jeda() );
	try {
		$isi();
		++Hasil::$lulus;
		\WP_CLI::log( 'LULUS  ' . $nama );
	} catch ( \Throwable $e ) {
		Hasil::$gagal[] = $nama;
		\WP_CLI::log( 'GAGAL  ' . $nama );
		\WP_CLI::log( '       ' . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ')' );
	}
}

function sama( mixed $harapan, mixed $nyata, string $soal = '' ): void {
	if ( $harapan !== $nyata ) {
		throw new \LogicException( trim( $soal . ' harusnya ' . var_export( $harapan, true ) . ', ternyata ' . var_export( $nyata, true ) ) );
	}
}

/** Memastikan aksi ditolak dengan pesan untuk petugas, bukan error PHP. */
function ditolak( callable $aksi, string $potongan_pesan ): void {
	try {
		$aksi();
	} catch ( Gagal $e ) {
		if ( ! str_contains( $e->getMessage(), $potongan_pesan ) ) {
			throw new \LogicException( 'Pesannya "' . $e->getMessage() . '", tidak memuat "' . $potongan_pesan . '".' );
		}
		return;
	}
	throw new \LogicException( 'Harusnya ditolak, ternyata lolos.' );
}

/** Menjalankan penangan form dan mengembalikan kode HTTP penolakannya. */
function kode_penolakan( callable $penangan ): int {
	$ganti = static fn() => static function ( $pesan, $judul = '', $args = array() ): void {
		$args = wp_parse_args( $args, array( 'response' => 500 ) );
		throw new Ditolak( 'ditolak', (int) $args['response'] );
	};
	add_filter( 'wp_die_handler', $ganti, 999 );
	try {
		$penangan();
	} catch ( Ditolak $e ) {
		return $e->getCode();
	} finally {
		remove_filter( 'wp_die_handler', $ganti, 999 );
	}
	return 0;
}

/** Tiga daftar yang masing-masing dijaga hak akses berbeda. */
function semua_aksi(): array {
	return \Pikat\Admin\daftar_aksi() + \Pikat\Publik\daftar_aksi() + \Pikat\Publik\daftar_aksi_pantau();
}

/**
 * Kode penolakan satu aksi untuk satu role. Nonce-nya dibuat atas nama role itu sendiri,
 * jadi yang menolak pasti pengecekan hak akses, bukan nonce milik akun lain.
 */
function kode_untuk( string $role, string $aksi ): int {
	return sebagai( $role, static function () use ( $aksi ): int {
		$_REQUEST['_wpnonce'] = wp_create_nonce( $aksi );
		try {
			return kode_penolakan( semua_aksi()[ $aksi ] );
		} finally {
			unset( $_REQUEST['_wpnonce'] );
		}
	} );
}

/**
 * Foto disimpan di Media Library, jadi tabel dan folder unggahannya ikut dialihkan
 * supaya media dan komentar situs asli tidak tersentuh.
 */
function dengan_media( callable $kerja ): void {
	global $wpdb;
	$asli   = array();
	$folder = get_temp_dir() . uniqid( 'pikat-tes-' );
	$alih   = static fn( array $dir ) => array_merge( $dir, array( 'path' => $folder, 'basedir' => $folder, 'subdir' => '', 'url' => 'http://contoh.test/unggahan', 'baseurl' => 'http://contoh.test/unggahan', 'error' => false ) );
	try {
		wp_mkdir_p( $folder );
		foreach ( array( 'posts', 'postmeta', 'comments', 'commentmeta', 'term_relationships' ) as $nama ) {
			$tiruan = Hasil::$awalan . 'pikat_media_' . $nama;
			$wpdb->query( $wpdb->prepare( 'CREATE TABLE IF NOT EXISTS %i LIKE %i', $tiruan, $wpdb->$nama ) );
			$asli[ $nama ] = $wpdb->$nama;
			$wpdb->$nama   = $tiruan;
		}
		add_filter( 'upload_dir', $alih );
		wp_cache_flush();
		$kerja();
	} finally {
		remove_filter( 'upload_dir', $alih );
		foreach ( $asli as $nama => $tabel ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->$nama ) );
			$wpdb->$nama = $tabel;
		}
		wp_cache_flush();
		array_map( 'unlink', glob( $folder . '/*' ) );
		rmdir( $folder );
	}
}

/**
 * Tabel akun ikut dialihkan, supaya tidak ada akun situs asli yang tersentuh.
 *
 * @param callable $kerja        Menerima daftar email yang dikirim, lewat acuan.
 * @param bool     $email_sampai false untuk meniru server yang tidak bisa mengirim email.
 */
function dengan_akun( callable $kerja, bool $email_sampai = true ): void {
	global $wpdb;
	$asli         = array( 'users' => $wpdb->users, 'usermeta' => $wpdb->usermeta );
	$surat        = array();
	$jumlah_tetap = static fn( $baru, $lama ) => $lama;
	$pos          = static function ( $batal, array $isi ) use ( &$surat, $email_sampai ): bool {
		$surat[] = $isi;
		if ( ! $email_sampai ) {
			do_action( 'wp_mail_failed', new \WP_Error( 'wp_mail_failed', 'tiruan' ) );
		}
		return $email_sampai;
	};
	try {
		foreach ( $asli as $nama => $tabel ) {
			$tiruan = Hasil::$awalan . 'pikat_akun_' . $nama;
			$wpdb->query( $wpdb->prepare( 'CREATE TABLE IF NOT EXISTS %i LIKE %i', $tiruan, $tabel ) );
			// Akun yang menjalankan tes ikut disalin, supaya hak aksesnya tetap terbaca.
			$wpdb->query( $wpdb->prepare( 'INSERT INTO %i SELECT * FROM %i WHERE %i = %d', $tiruan, $tabel, 'users' === $nama ? 'ID' : 'user_id', get_current_user_id() ) );
			$wpdb->$nama = $tiruan;
		}
		// Jauh dari nomor akun asli, supaya tidak tertukar dengan petugas yang sedang dipakai tes.
		$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i AUTO_INCREMENT = 5000', $wpdb->users ) );
		add_filter( 'pre_wp_mail', $pos, 10, 2 );
		// WordPress menyimpan jumlah akun di tabel opsi, yang tidak ikut dialihkan.
		add_filter( 'pre_update_option_user_count', $jumlah_tetap, 10, 2 );
		wp_cache_flush();
		$kerja( $surat );
	} finally {
		remove_filter( 'pre_update_option_user_count', $jumlah_tetap, 10 );
		remove_filter( 'pre_wp_mail', $pos, 10 );
		foreach ( $asli as $nama => $tabel ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->$nama ) );
			$wpdb->$nama = $tabel;
		}
		wp_cache_flush();
	}
}

/** Berkas sementara tanpa akhiran nama, seperti unggahan yang baru diterima PHP. */
function berkas_tes( string $isi ): string {
	static $semua = array();
	if ( ! $semua ) {
		register_shutdown_function( static function () use ( &$semua ): void {
			array_map( 'unlink', $semua );
		} );
	}
	$berkas  = tempnam( get_temp_dir(), 'pikat' );
	$semua[] = $berkas;
	file_put_contents( $berkas, $isi );
	return $berkas;
}

/**
 * Mengirim form seperti browser, lengkap dengan nonce-nya.
 *
 * @return array Pesan yang dititipkan untuk petugas: jenis, teks, aksi, isian, dan tujuan.
 */
function kirim_form( string $aksi, array $kiriman ): array {
	$titipan = array();
	$kunci   = 'pikat_pesan_' . get_current_user_id();
	// Ditangkap sebelum disimpan, supaya tidak tertukar kalau situsnya sedang dipakai.
	$tangkap = static function ( $nilai ) use ( &$titipan ) {
		$titipan = $nilai;
		return $nilai;
	};
	$alihkan = static function ( string $tujuan ): never {
		throw new Dialihkan( $tujuan );
	};
	add_filter( 'pre_set_transient_' . $kunci, $tangkap );
	add_filter( 'wp_redirect', $alihkan, 0 ); // Lebih dulu dari WP-CLI, yang mencetak peringatan.
	$_POST                = wp_slash( $kiriman );
	$_REQUEST['_wpnonce'] = wp_create_nonce( $aksi );
	try {
		semua_aksi()[ $aksi ]();
	} catch ( Dialihkan $e ) {
		$titipan['tujuan'] = $e->getMessage();
	} finally {
		$_POST = array();
		unset( $_REQUEST['_wpnonce'] );
		remove_filter( 'pre_set_transient_' . $kunci, $tangkap );
		remove_filter( 'wp_redirect', $alihkan, 0 );
		// Titipannya masuk ke tabel opsi asli, jadi harus dibersihkan.
		delete_transient( $kunci );
	}
	return $titipan;
}

function isi_halaman( callable $halaman ): string {
	ob_start();
	try {
		$halaman();
	} finally {
		$html = ob_get_clean();
	}
	return $html;
}

/** Memutus koneksi $wpdb tepat sebelum kueri pertama yang memuat $potongan. */
function putus_sebelum( string $potongan, callable $kerja ): int {
	global $wpdb;
	$lapor = error_reporting();
	$putus = static function ( string $kueri ) use ( $potongan, &$putus ): string {
		if ( str_contains( $kueri, $potongan ) ) {
			remove_filter( 'query', $putus );
			$lain = new \mysqli( DB_HOST, DB_USER, DB_PASSWORD );
			$lain->query( 'KILL ' . (int) $GLOBALS['wpdb']->dbh->thread_id );
			$lain->close();
		}
		return $kueri;
	};
	add_filter( 'query', $putus );
	try {
		return kode_penolakan( $kerja );
	} finally {
		remove_filter( 'query', $putus );
		// WordPress mematikan peringatan sebelum wp_die(). Tes berikutnya butuh koneksi yang hidup.
		error_reporting( $lapor );
		$wpdb->check_connection( false );
		// Galat yang tersimpan membuat tes lain mati belakangan dengan pesan koneksi putus.
		$wpdb->error = null;
	}
}

/** Isi kolom data dari log terakhir untuk satu aksi. */
function data_log( string $aksi ): array {
	global $wpdb;
	return (array) json_decode( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT data FROM %i WHERE aksi = %s ORDER BY id DESC LIMIT 1', Database\tabel( 'log' ), $aksi ) ), true );
}

function jumlah_baris( string $tabel ): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Database\tabel( $tabel ) ) );
}

/**
 * Penangan form memanggil exit. Kalau pemeriksaannya hilang, PHP berhenti di
 * tengah tes dengan kode 0, dan tes yang mati terlihat seperti sukses.
 */
function saat_berhenti( string $prefix_asli ): void {
	bereskan( $prefix_asli );
	if ( ! Hasil::$selesai ) {
		echo 'Tes berhenti sebelum selesai. Tes terakhir: ' . Hasil::$terakhir . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit( 1 );
	}
}

function laporkan(): void {
	Hasil::$selesai = true;
	$gagal          = count( Hasil::$gagal );
	\WP_CLI::log( sprintf( '%d lulus, %d gagal', Hasil::$lulus, $gagal ) );
	if ( $gagal ) {
		\WP_CLI::halt( 1 );
	}
}

/** Isian form Pengaturan yang sah. Kotak yang tidak dicentang tidak dikirim browser. */
function isian_pengaturan( array $ganti = array() ): array {
	return array_filter(
		array_merge( array( 'batas_per_jenis' => '5', 'tahan_tanggungan' => '1', 'sanksi_jam' => '0', 'kirim_email' => '1', 'ingatkan_jam' => '24' ), $ganti ),
		static fn( $n ) => null !== $n
	);
}

/** Kiriman form petugas, dengan hak akses Petugas PIKAT saja. */
function petugas_kirim( string $aksi, array $kiriman ): array {
	return sebagai( 'pikat_petugas', fn() => kirim_form( $aksi, $kiriman ) );
}

function petugas_buka( array $alamat ): string {
	return sebagai( 'pikat_petugas', fn() => buka_situs( $alamat + array( 'bagian' => 'peminjam' ) ) );
}

/** Menggagalkan pencatatan log, yaitu langkah terakhir di setiap transaksi. */
function dengan_log_rusak( callable $kerja ): void {
	$rusak = static fn( string $kueri ) => str_contains( $kueri, 'INSERT INTO `' . Database\tabel( 'log' ) . '`' ) ? 'BUKAN SQL' : $kueri;
	add_filter( 'query', $rusak );
	try {
		$kerja();
	} finally {
		remove_filter( 'query', $rusak );
	}
}
