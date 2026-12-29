<?php
/**
 * Enam orang berebut pada saat yang sama: menyerahkan unit yang sama (A-10), menyetujui
 * unit yang sama (J-8), melewati batas per orang dengan pengajuan bersamaan (J-5), dan
 * meminta tambah waktu untuk pinjaman yang sama (W-1), menerima pendaftaran yang sama (P-8),
 * dan mendaftar dengan nama pengguna yang sama (P-3). Terakhir, enam pemeriksa tenggat
 * berjalan bersamaan dan setiap pinjaman hanya boleh dikirimi satu email (N-3).
 *
 * Jalankan dari folder plugin-pikat:
 * docker compose run --rm cli wp eval-file wp-content/plugins/pikat-pinjam-alat/tests/balapan.php
 *
 * Dipisah dari jalankan.php karena satu proses PHP tidak bisa berebut dengan
 * dirinya sendiri. Setiap petugas adalah proses wp tersendiri. Tabelnya
 * berawalan tes_balapan_pikat_, termasuk tabel akunnya, jadi data asli tidak tersentuh.
 */

namespace Pikat\Tes\Balapan;

use Pikat\Database;
use Pikat\Email;
use Pikat\Jenis;
use Pikat\Gagal;
use Pikat\Pemeriksa;
use Pikat\Peminjam;
use Pikat\Pendaftaran;
use Pikat\Pengajuan;
use Pikat\Pengaturan;
use Pikat\Pinjaman;
use Pikat\TambahWaktu;
use Pikat\Tempat;
use Pikat\Unit;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;
defined( 'WP_CLI' ) || exit;

const PREFIX  = 'tes_balapan_';
const PETUGAS = 6;
const RONDE   = 5;

/**
 * Setiap lomba diulang RONDE kali. Hasilnya harus: satu berhasil, sisanya ditolak
 * dengan potongan pesan ini.
 */
const LOMBA = array(
	'serahkan' => 'baru saja dipinjam orang lain',
	'setujui'  => 'sudah disiapkan untuk pengajuan lain',
	'ajukan'   => 'paling banyak 1 per orang',
	'minta'    => 'masih menunggu',
	'terima'   => 'sudah diurus',
	'daftar'   => 'sudah dipakai akun lain',
);

/** Pinjaman yang sudah lewat tenggat, diperebutkan enam pemeriksa sekaligus. */
const TERLAMBAT = 20;

function tenggat(): string {
	return ( new \DateTimeImmutable( '+1 day', wp_timezone() ) )->format( 'Y-m-d\TH:i' );
}

/** Enam petugas menyerahkan unit yang sama (A-10). */
function serahkan( int $ronde ): void {
	Pinjaman\serahkan(
		array(
			'unit_id'           => $ronde,
			'peminjam_id'       => 0,
			'peminjam'          => array( 'nama' => 'Peminjam Contoh' ),
			'nama_dikonfirmasi' => 'Peminjam Contoh',
			'keperluan'         => '',
			'tenggat'           => tenggat(),
			'kelengkapan'       => array_map( 'intval', array_column( Unit\kelengkapan( $ronde ), 'jumlah', 'id' ) ),
		)
	);
}

/** Enam petugas menyetujui enam pengajuan berbeda dengan unit yang sama (J-8). */
function setujui( int $ronde, int $ke ): void {
	Pengajuan\setujui( ( $ronde - 1 ) * PETUGAS + $ke, array( RONDE + $ronde ), tenggat() );
}

/** Satu peminjam mengirim enam pengajuan, padahal batasnya satu unit (J-5). */
function ajukan( int $ronde ): void {
	Pengajuan\ajukan(
		PETUGAS + $ronde,
		array(
			'jumlah'    => array( 3 => 1 ),
			'keperluan' => 'Balapan',
			'tenggat'   => tenggat(),
		)
	);
}

/** Enam permintaan tambah waktu untuk pinjaman yang sama (W-1). */
function minta( int $ronde ): void {
	TambahWaktu\minta( TERLAMBAT + $ronde, PETUGAS + RONDE + 1, ( new \DateTimeImmutable( '+3 days', wp_timezone() ) )->format( 'Y-m-d\TH:i' ), 'Balapan' );
}

/** Enam petugas menerima pendaftaran yang sama. */
function terima( int $ronde ): void {
	Pendaftaran\terima( $ronde );
}

/** Enam orang berbeda mendaftar dengan nama pengguna yang sama. Kolomnya di WordPress tidak unik. */
function daftar( int $ronde, int $ke ): void {
	mendaftar( 'balapan.' . $ronde, "BARU-$ronde-$ke" );
}

function mendaftar( string $username, string $identitas ): void {
	Pendaftaran\daftar(
		array(
			'nama'       => 'Contoh ' . $identitas,
			'identitas'  => $identitas,
			'kelompok'   => 'Balapan',
			'whatsapp'   => '081200000001',
			'username'   => $username,
			'sandi'      => 'rahasia-123',
			'sandi_lagi' => 'rahasia-123',
		)
	);
}

/** Setiap proses memakai salinan tabel akun, jadi tidak ada akun yang tertinggal di situs asli. */
function alihkan_akun(): void {
	global $wpdb;
	// WordPress menyimpan jumlah akun di tabel opsi, yang tidak ikut dialihkan.
	add_filter( 'pre_update_option_user_count', static fn( $baru, $lama ) => $lama, 10, 2 );
	foreach ( array( 'users', 'usermeta' ) as $nama ) {
		$wpdb->$nama = PREFIX . 'pikat_akun_' . $nama;
	}
}

/** Harus sebelum alihkan_akun(), karena bentuknya disalin dari tabel asli. */
function salin_tabel_akun(): void {
	global $wpdb;
	foreach ( array( 'users', 'usermeta' ) as $nama ) {
		$wpdb->query( $wpdb->prepare( 'CREATE TABLE %i LIKE %i', PREFIX . 'pikat_akun_' . $nama, $wpdb->$nama ) );
	}
	// Jauh dari nomor akun asli, supaya tidak tertukar dengan administrator yang menjalankan tes.
	$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i AUTO_INCREMENT = 5000', PREFIX . 'pikat_akun_users' ) );
}

function jumlah_akun(): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $wpdb->users ) );
}

function tunggu( float $sampai ): void {
	while ( microtime( true ) < $sampai ) {
		usleep( 200 );
	}
}

/** Semua petugas mulai di saat yang sama untuk setiap ronde. */
function jadi_petugas( float $mulai, int $ke ): void {
	$giliran = 0;
	foreach ( array_keys( LOMBA ) as $lomba ) {
		for ( $ronde = 1; $ronde <= RONDE; $ronde++ ) {
			++$giliran;
			tunggu( $mulai + $giliran * 0.4 );
			try {
				( __NAMESPACE__ . '\\' . $lomba )( $ronde, $ke );
				echo "$lomba|BERHASIL\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			} catch ( Gagal $e ) {
				echo "$lomba|" . $e->getMessage() . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}
	}
	tunggu( $mulai + ( $giliran + 1 ) * 0.4 );
	add_filter( 'pre_wp_mail', static function ( $batal, array $isi ): bool {
		echo 'surat|' . $isi['subject'] . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		return true;
	}, 20, 2 );
	Pemeriksa\jalankan();
}

function hapus_tabel(): void {
	global $wpdb;
	// Titipannya ada di tabel opsi asli.
	delete_transient( Email\nama_jeda() );
	foreach ( $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( PREFIX . 'pikat_' ) . '%' ) ) as $tabel ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE %i', $tabel ) );
	}
}

/** @return string[] Satu baris jawaban untuk setiap percobaan. */
function balapkan(): array {
	// Cukup lama supaya semua proses sempat memuat WordPress sebelum aba-aba.
	$mulai  = microtime( true ) + 8;
	$proses = array();
	for ( $ke = 1; $ke <= PETUGAS; $ke++ ) {
		$pipa     = array();
		$jalan    = proc_open( array( 'wp', 'eval-file', __FILE__, 'petugas', (string) $mulai, (string) $ke ), array( 1 => array( 'pipe', 'w' ) ), $pipa );
		$proses[] = array( $jalan, $pipa[1] );
	}
	$jawaban = array();
	foreach ( $proses as list( $jalan, $keluaran ) ) {
		$jawaban = array_merge( $jawaban, array_filter( explode( "\n", (string) stream_get_contents( $keluaran ) ) ) );
		proc_close( $jalan );
	}
	return $jawaban;
}

function jumlah( string $tabel ): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Database\tabel( $tabel ) ) );
}

/** Tabelnya baru dibuat, jadi ID-nya selalu mulai dari 1 dan berurutan. */
function siapkan(): void {
	$tempat = Tempat\simpan( 0, 'Jurusan' );
	foreach ( array( 'Router' => 5, 'Laptop' => 5, 'Kabel' => 1 ) as $nama => $batas ) {
		$jenis = Jenis\simpan(
			0,
			array(
				'nama'           => $nama,
				'kategori_id'    => 0,
				'merek'          => '',
				'spesifikasi'    => '',
				'izin'           => 'semua',
				'maks_per_orang' => (string) $batas,
				'kelengkapan'    => array(),
			)
		);
		Unit\tambah_banyak(
			array(
				'nomor'          => $nama . '-01',
				'jenis_id'       => $jenis,
				'tempat_asal_id' => $tempat,
				'catatan'        => '',
				'kelengkapan'    => array( array( 'nama' => 'Adaptor', 'jumlah' => 1 ) ),
			),
			RONDE
		);
	}
	for ( $i = 1; $i <= PETUGAS + RONDE + 1; $i++ ) {
		Peminjam\tambah( array( 'nama' => 'Contoh ' . $i ) + ( $i > PETUGAS + RONDE ? array( 'email' => 'contoh@contoh.test' ) : array() ) );
	}
	siapkan_pinjaman( PETUGAS + RONDE + 1 );
	for ( $i = 1; $i <= RONDE; $i++ ) {
		mendaftar( 'pendaftar.' . $i, 'LAMA-' . $i );
	}
	for ( $i = 0; $i < RONDE * PETUGAS; $i++ ) {
		Pengajuan\ajukan(
			$i % PETUGAS + 1,
			array(
				'jumlah'    => array( 2 => 1 ),
				'keperluan' => 'Balapan',
				'tenggat'   => tenggat(),
			)
		);
	}
}

/** Semuanya memakai unit terakhir, karena yang diperebutkan pinjamannya. */
function siapkan_pinjaman( int $orang ): void {
	for ( $i = 1; $i <= TERLAMBAT + RONDE; $i++ ) {
		Database\sisip(
			'pinjaman',
			array(
				'unit_id'       => RONDE * 3,
				'peminjam_id'   => $orang,
				'peminjam_nama' => 'Contoh',
				'status'        => 'dipinjam',
				'tenggat'       => Waktu\geser( Waktu\sekarang(), $i > TERLAMBAT ? 48 : -1 ),
			)
		);
	}
}

function pimpin(): void {
	hapus_tabel();
	register_shutdown_function( __NAMESPACE__ . '\\hapus_tabel' );
	Database\buat_tabel();
	salin_tabel_akun();
	alihkan_akun();
	siapkan();
	$semula  = array_map( __NAMESPACE__ . '\\jumlah', array( 'peminjam', 'pengajuan', 'pinjaman' ) );
	$jawaban = balapkan();

	$beres = true;
	foreach ( LOMBA as $lomba => $pesan ) {
		$milik    = array_filter( $jawaban, static fn( $j ) => str_starts_with( $j, $lomba . '|' ) );
		$berhasil = count( array_keys( $milik, $lomba . '|BERHASIL', true ) );
		$kalah    = count( array_filter( $milik, static fn( $j ) => str_contains( $j, $pesan ) ) );
		\WP_CLI::log( sprintf( '%s: %d orang, %d ronde, %d berhasil, %d ditolak dengan pesan yang jelas', $lomba, PETUGAS, RONDE, $berhasil, $kalah ) );
		if ( array( RONDE, RONDE * ( PETUGAS - 1 ) ) !== array( $berhasil, $kalah ) ) {
			$beres = false;
			\WP_CLI::log( implode( "\n", array_unique( $milik ) ) );
		}
	}
	$surat = count( array_filter( $jawaban, static fn( $j ) => str_starts_with( $j, 'surat|' ) ) );
	\WP_CLI::log( sprintf( 'periksa: %d pemeriksa, %d pinjaman terlambat, %d email', PETUGAS, TERLAMBAT, $surat ) );
	if ( TERLAMBAT !== $surat ) {
		\WP_CLI::error( 'Setiap pinjaman harusnya dikirimi tepat satu email.' );
	}
	// Yang kalah tidak boleh meninggalkan apa pun.
	$nyata   = array_map( __NAMESPACE__ . '\\jumlah', array( 'pinjaman', 'kelengkapan_pinjaman', 'peminjam', 'pengajuan', 'pengajuan_isi', 'tambah_waktu', 'pendaftaran' ) );
	$nyata[] = jumlah_akun();
	$harapan = array( $semula[2] + RONDE * 2, RONDE, $semula[0] + RONDE * 2, $semula[1] + RONDE, $semula[1] + RONDE, RONDE, RONDE, RONDE * 2 );
	if ( ! $beres || $harapan !== $nyata ) {
		\WP_CLI::error( 'Jumlah barisnya harusnya ' . implode( ', ', $harapan ) . '. Ternyata ' . implode( ', ', $nyata ) . '.' );
	}
	\WP_CLI::success( 'Setiap unit hanya keluar atau disiapkan sekali, batas per orang tidak terlewati, setiap yang terlambat dikirimi satu email, dan setiap pendaftaran hanya menghasilkan satu peminjam dan satu akun.' );
}

$GLOBALS['wpdb']->prefix = PREFIX;
$GLOBALS['wpdb']->suppress_errors( true );
// Tidak ada email yang benar-benar dikirim, dan pengaturan situs asli tidak memengaruhi hasilnya.
add_filter( 'pre_wp_mail', '__return_true' );
foreach ( Pengaturan\BAWAAN as $opsi => $bawaan ) {
	add_filter( 'pre_option_' . $opsi, static fn() => $bawaan );
}
wp_set_current_user( (int) get_users( array( 'role' => 'administrator', 'fields' => 'ID', 'number' => 1 ) )[0] );

if ( 'petugas' === ( $args[0] ?? '' ) ) {
	alihkan_akun();
	jadi_petugas( (float) $args[1], (int) $args[2] );
} else {
	pimpin();
}
