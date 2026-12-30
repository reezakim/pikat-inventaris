<?php
/**
 * Enam orang berebut pada saat yang sama: menyerahkan unit yang sama (A-10), menyetujui
 * unit yang sama (J-8), melewati batas per orang dengan pengajuan bersamaan (J-5), dan
 * meminta tambah waktu untuk pinjaman yang sama (W-1), menerima pendaftaran yang sama (P-8),
 * dan mendaftar dengan nama pengguna yang sama (P-3). Untuk stok: mengeluarkan sisa terakhir
 * (S-3), menjanjikan sisa yang sama (S-8), menyerahkan pengajuan yang sama (S-9), dan menambah
 * stok ke tempat yang belum punya baris (S-1). Untuk kerusakan: melaporkan unit yang sama (M-1),
 * mengisi tempat foto terakhir (M-5), dan menutup kasus yang sama dengan hasil berbeda (M-3).
 * Untuk impor: menyimpan pratinjau yang sama, dan mengimpor berkas yang sama dari enam pratinjau (L-10).
 * Terakhir, enam pemeriksa tenggat berjalan bersamaan dan setiap pinjaman hanya boleh dikirimi
 * satu email (N-3).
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
use Pikat\Impor;
use Pikat\Kasus;
use Pikat\Pemeriksa;
use Pikat\Peminjam;
use Pikat\Pendaftaran;
use Pikat\Pengajuan;
use Pikat\Pengaturan;
use Pikat\Pinjaman;
use Pikat\Stok;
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
	'keluar'   => 'tinggal 0 meter',
	'janji'    => 'yang tersedia 0 meter',
	'ambil'    => 'sudah diserahkan atau dilepas',
	'tambah'   => '',
	'lapor'    => 'sudah punya laporan kerusakan yang masih terbuka',
	'foto'     => 'paling banyak 3 foto',
	'tutup'    => 'sudah ditutup',
	'simpan'   => 'Pratinjaunya tidak ditemukan',
	'impor'    => 'Datanya berubah sejak pratinjau',
);

/** Lomba yang semua pesertanya harus berhasil. */
const SEMUA_BERHASIL = array( 'tambah' );

/** Jenis habis pakai dibuat setelah Router, Laptop, dan Kabel, satu untuk tiap lomba dan ronde. */
const JENIS_STOK = array( 'keluar' => 4, 'janji' => 4 + RONDE, 'ambil' => 4 + RONDE * 2, 'tambah' => 4 + RONDE * 3 );

/** Unit untuk lomba kerusakan dibuat setelah milik Router, Laptop, dan Kabel. */
const UNIT_KASUS = array( 'lapor' => RONDE * 3, 'foto' => RONDE * 4, 'tutup' => RONDE * 5 );

/** Isi rak di awal lomba. */
const ISI_RAK = 20;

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

function jenis_stok( string $lomba, int $ronde ): int {
	return JENIS_STOK[ $lomba ] + $ronde - 1;
}

function stok_lomba( string $lomba, int $ronde ): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE jenis_id = %d', Database\tabel( 'stok' ), jenis_stok( $lomba, $ronde ) ) );
}

/** Enam petugas mengeluarkan stok yang hanya cukup untuk satu orang (S-3). */
function keluar( int $ronde ): void {
	Stok\keluar( stok_lomba( 'keluar', $ronde ), ISI_RAK, 'Balapan' );
}

/** Pengajuan untuk lomba stok dibuat setelah pengajuan Laptop, yang jumlahnya RONDE * PETUGAS. */
function pengajuan_janji( int $ronde, int $ke ): int {
	return RONDE * PETUGAS + ( $ronde - 1 ) * PETUGAS + $ke;
}

function pengajuan_ambil( int $ronde ): int {
	return RONDE * PETUGAS * 2 + $ronde;
}

/** Enam petugas menyetujui enam pengajuan berbeda, masing-masing meminta seluruh sisanya (S-8). */
function janji( int $ronde, int $ke ): void {
	$id = pengajuan_janji( $ronde, $ke );
	Pengajuan\setujui( $id, array(), '', array( (int) Pengajuan\ambil( $id )->isi[0]->id => ISI_RAK ) );
}

/** Enam petugas menyerahkan pengajuan yang sama. Raknya cukup untuk dua kali, jadi yang menahan bukan saldonya (S-9). */
function ambil( int $ronde ): void {
	$id = pengajuan_ambil( $ronde );
	Pengajuan\serahkan( $id, array(), '', array( (int) Pengajuan\ambil( $id )->isi[0]->id => array( stok_lomba( 'ambil', $ronde ) => ISI_RAK / 2 ) ) );
}

/** Enam petugas menambah stok ke jenis dan tempat yang belum punya baris (S-1). */
function tambah( int $ronde, int $ke ): void {
	Stok\masuk( jenis_stok( 'tambah', $ronde ), 1, $ke );
}

const ISI_LAPORAN = array( 'kerusakan' => 'Layar pecah', 'penyebab' => 'belum_jelas' );

/** Enam petugas melaporkan unit yang sama (M-1). */
function lapor( int $ronde ): void {
	Kasus\buka( UNIT_KASUS['lapor'] + $ronde, ISI_LAPORAN );
}

/** Kasus yang disiapkan: RONDE pertama untuk lomba foto, sisanya untuk lomba tutup. */
function foto( int $ronde ): void {
	tambah_foto_contoh( $ronde );
}

function cara_tutup( int $ke ): string {
	return $ke % 2 ? 'diperbaiki' : 'tidak_diperbaiki';
}

/** Tiga petugas menutup dengan diperbaiki, tiga lainnya tidak diperbaiki (M-3). */
function tutup( int $ronde, int $ke ): void {
	Kasus\tutup( RONDE + $ronde, cara_tutup( $ke ), 'Petugas ' . $ke );
}

/** Isi satu berkas impor. Semuanya baru di setiap ronde: kategori, tempat, jenis, unit, dan kasusnya. */
const UNIT_IMPOR = 20;

function berkas_impor( string $lomba, int $ronde ): string {
	$baris = array( 'nomor,jenis,tempat,kategori,kelengkapan,kerusakan' );
	for ( $i = 1; $i <= UNIT_IMPOR; $i++ ) {
		$baris[] = "$lomba-$ronde-$i,Jenis $lomba $ronde,Tempat $lomba $ronde,Kategori $lomba $ronde,1 Adaptor," . ( 1 === $i ? 'Retak' : '' );
	}
	return implode( "\n", $baris );
}

/** Pratinjaunya disiapkan pemimpin sebelum lomba, satu akun untuk tiap ronde atau tiap petugas. */
function pemilik_impor( string $lomba, int $ronde, int $ke ): int {
	return 'simpan' === $lomba ? 9000 + $ronde : 9100 + $ronde * 10 + $ke;
}

/**
 * Memakai nomor akun yang tidak ada di situs ini. wp_set_current_user() mengubah akun seperti itu jadi 0,
 * padahal tiap pratinjau harus punya pemilik sendiri, dan lomba ini tidak boleh menambah akun sungguhan.
 */
function jadi_akun( int $user_id ): void {
	$orang                   = new \WP_User();
	$orang->ID               = $user_id;
	$GLOBALS['current_user'] = $orang;
}

function simpan_impor( string $lomba, int $ronde, int $ke ): void {
	global $wpdb;
	$semula = get_current_user_id();
	$milik  = pemilik_impor( $lomba, $ronde, $ke );
	jadi_akun( $milik );
	// Yang dilihat sama dengan yang disiapkan, jadi sidiknya dihitung sebelum ada yang menyimpan.
	list( $id, $sidik ) = explode( '|', (string) $wpdb->get_var( $wpdb->prepare( 'SELECT isi FROM %i WHERE pemilik = %d', PREFIX . 'pikat_sidik', $milik ) ) );
	try {
		Impor\simpan( (int) $id, $sidik );
	} finally {
		wp_set_current_user( $semula );
	}
}

/** Satu petugas menekan Simpan enam kali untuk pratinjau yang sama (L-10). */
function simpan( int $ronde, int $ke ): void {
	simpan_impor( 'simpan', $ronde, $ke );
}

/** Enam petugas mengimpor berkas yang sama, masing-masing dengan pratinjaunya sendiri (L-10). */
function impor( int $ronde, int $ke ): void {
	simpan_impor( 'impor', $ronde, $ke );
}

function siapkan_impor(): void {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'CREATE TABLE %i ( pemilik bigint PRIMARY KEY, isi varchar(191) )', PREFIX . 'pikat_sidik' ) );
	$semula = get_current_user_id();
	for ( $ronde = 1; $ronde <= RONDE; $ronde++ ) {
		foreach ( array( 'simpan' => 1, 'impor' => PETUGAS ) as $lomba => $banyak ) {
			for ( $ke = 1; $ke <= $banyak; $ke++ ) {
				$milik = pemilik_impor( $lomba, $ronde, $ke );
				jadi_akun( $milik );
				$id = Impor\unggah( 'barang', berkas_impor( $lomba, $ronde ) );
				$wpdb->insert( PREFIX . 'pikat_sidik', array( 'pemilik' => $milik, 'isi' => $id . '|' . Impor\sidik( Impor\periksa( 'barang', Impor\milik( $id )->baris ) ) ) );
			}
		}
	}
	wp_set_current_user( $semula );
}

/** @return string[] Yang tidak sesuai setelah lomba impor. */
function periksa_impor(): array {
	global $wpdb;
	$salah = array();
	foreach ( array( 'simpan' => 0, 'impor' => PETUGAS - 1 ) as $lomba => $sisa ) {
		for ( $ronde = 1; $ronde <= RONDE; $ronde++ ) {
			$pola  = "$lomba-$ronde-%";
			$nyata = array_map(
				'intval',
				$wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*), COUNT( DISTINCT nomor ), COUNT( DISTINCT jenis_id ), COUNT( DISTINCT tempat_asal_id ), SUM( kondisi = %s ), ( SELECT COUNT(*) FROM %i k JOIN %i v ON v.id = k.unit_id WHERE v.nomor LIKE %s ), ( SELECT COUNT(*) FROM %i WHERE user_id BETWEEN %d AND %d ) FROM %i WHERE nomor LIKE %s', 'rusak', Database\tabel( 'kasus' ), Database\tabel( 'unit' ), $pola, Database\tabel( 'impor' ), pemilik_impor( $lomba, $ronde, 1 ), pemilik_impor( $lomba, $ronde, 'simpan' === $lomba ? 1 : PETUGAS ), Database\tabel( 'unit' ), $pola ), ARRAY_N )
			);
			$harus = array( UNIT_IMPOR, UNIT_IMPOR, 1, 1, 1, 1, $sisa );
			if ( $harus !== $nyata ) {
				$salah[] = "$lomba ronde $ronde: harusnya " . wp_json_encode( $harus ) . ', ternyata ' . wp_json_encode( $nyata );
			}
		}
	}
	return $salah;
}

function tambah_foto_contoh( int $kasus_id ): void {
	$berkas = wp_tempnam( 'balapan' );
	imagejpeg( imagecreatetruecolor( 40, 30 ), $berkas );
	try {
		Kasus\tambah_foto( $kasus_id, $berkas );
	} finally {
		wp_delete_file( $berkas );
	}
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
	siapkan_stok();
	siapkan_kasus();
	siapkan_impor();
}

function siapkan_kasus(): void {
	Unit\tambah_banyak( array( 'nomor' => 'Rusak-01', 'jenis_id' => 1, 'tempat_asal_id' => 1, 'catatan' => '', 'kelengkapan' => array() ), RONDE * 3 );
	foreach ( array( 'foto', 'tutup' ) as $lomba ) {
		for ( $i = 1; $i <= RONDE; $i++ ) {
			$id = Kasus\buka( UNIT_KASUS[ $lomba ] + $i, ISI_LAPORAN );
			if ( 'foto' === $lomba ) {
				tambah_foto_contoh( $id );
				tambah_foto_contoh( $id );
			}
		}
	}
}

/** Dibuat paling akhir, supaya ID yang dipakai lomba lain tidak bergeser. */
function siapkan_stok(): void {
	foreach ( JENIS_STOK as $lomba => $awal ) {
		for ( $i = 1; $i <= RONDE; $i++ ) {
			Jenis\simpan(
				0,
				array(
					'nama'           => "Kabel $lomba $i",
					'kategori_id'    => 0,
					'merek'          => '',
					'spesifikasi'    => '',
					'izin'           => 'semua',
					'maks_per_orang' => '',
					'kelengkapan'    => array(),
					'cara_catat'     => 'jumlah',
					'satuan'         => 'meter',
				) + ( 'tambah' === $lomba ? array() : array( 'stok' => array( 'tempat_id' => 1, 'jumlah' => ISI_RAK, 'batas' => 0 ) ) )
			);
		}
	}
	$minta = static fn( int $orang, string $lomba, int $ronde, int $jumlah ): int => Pengajuan\ajukan( $orang, array( 'jumlah' => array( jenis_stok( $lomba, $ronde ) => $jumlah ), 'keperluan' => 'Balapan', 'tenggat' => '' ) );
	for ( $i = 1; $i <= RONDE; $i++ ) {
		for ( $ke = 1; $ke <= PETUGAS; $ke++ ) {
			$minta( $ke, 'janji', $i, ISI_RAK );
		}
	}
	for ( $i = 1; $i <= RONDE; $i++ ) {
		$id = $minta( 1, 'ambil', $i, ISI_RAK / 2 );
		Pengajuan\setujui( $id, array(), '', array( (int) Pengajuan\ambil( $id )->isi[0]->id => ISI_RAK / 2 ) );
	}
}

/** @return string[] Yang tidak sesuai di tabel stok setelah semua lomba. */
function periksa_stok(): array {
	global $wpdb;
	$salah   = array();
	$harapan = array(
		// Saldo, jumlah mutasi, lalu yang masih dijanjikan.
		'keluar' => array( 0, 2, 0 ),
		'janji'  => array( ISI_RAK, 1, ISI_RAK ),
		'ambil'  => array( ISI_RAK / 2, 2, 0 ),
		'tambah' => array( array_sum( range( 1, PETUGAS ) ), PETUGAS, 0 ),
	);
	foreach ( $harapan as $lomba => $harus ) {
		for ( $ronde = 1; $ronde <= RONDE; $ronde++ ) {
			$jenis = jenis_stok( $lomba, $ronde );
			$baris = $wpdb->get_results( $wpdb->prepare( 'SELECT s.jumlah, COUNT( m.id ) AS mutasi, SUM( m.perubahan ) AS total FROM %i s LEFT JOIN %i m ON m.stok_id = s.id WHERE s.jenis_id = %d GROUP BY s.id', Database\tabel( 'stok' ), Database\tabel( 'mutasi_stok' ), $jenis ) );
			$nyata = 1 === count( $baris ) ? array( (int) $baris[0]->jumlah, (int) $baris[0]->mutasi, Stok\dijanjikan( $jenis ) ) : array();
			if ( $harus !== $nyata || $baris[0]->jumlah !== $baris[0]->total ) {
				$salah[] = "$lomba ronde $ronde: harusnya " . wp_json_encode( $harus ) . ', ternyata ' . wp_json_encode( $baris ) . ' dijanjikan ' . Stok\dijanjikan( $jenis );
			}
		}
	}
	return $salah;
}

/** @return string[] Yang tidak sesuai di kasus dan unitnya setelah semua lomba. */
function periksa_kasus(): array {
	global $wpdb;
	$salah = array();
	for ( $ronde = 1; $ronde <= RONDE; $ronde++ ) {
		foreach ( UNIT_KASUS as $lomba => $awal ) {
			$baris = $wpdb->get_results( $wpdb->prepare( 'SELECT k.status, k.hasil, u.kondisi, u.diarsipkan_pada IS NOT NULL AS arsip, ( SELECT COUNT(*) FROM %i f WHERE f.kasus_id = k.id ) AS foto FROM %i k JOIN %i u ON u.id = k.unit_id WHERE k.unit_id = %d', Database\tabel( 'kasus_foto' ), Database\tabel( 'kasus' ), Database\tabel( 'unit' ), $awal + $ronde ), ARRAY_N );
			$harus = array( 'terbuka', null, 'rusak', '0', 'foto' === $lomba ? '3' : '0' );
			if ( 'tutup' === $lomba ) {
				// Nomor petugasnya ada di hasil, jadi pemenangnya bisa dicocokkan dengan status dan unitnya.
				$cara  = cara_tutup( (int) substr( $baris[0][1] ?? '', -1 ) );
				$harus = array( $cara, $baris[0][1] ?? '', 'diperbaiki' === $cara ? 'baik' : 'rusak', 'diperbaiki' === $cara ? '0' : '1', '0' );
			}
			if ( array( $harus ) !== $baris ) {
				$salah[] = "$lomba ronde $ronde: harusnya " . wp_json_encode( array( $harus ) ) . ', ternyata ' . wp_json_encode( $baris );
			}
		}
	}
	return $salah;
}

/** Semuanya memakai unit Kabel terakhir, karena yang diperebutkan pinjamannya. */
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
		\WP_CLI::log( sprintf( '%s: %d orang, %d ronde, %d berhasil, %d ditolak dengan pesan yang jelas', $lomba, PETUGAS, RONDE, $berhasil, in_array( $lomba, SEMUA_BERHASIL, true ) ? 0 : $kalah ) );
		$harus = in_array( $lomba, SEMUA_BERHASIL, true ) ? $berhasil === RONDE * PETUGAS : array( RONDE, RONDE * ( PETUGAS - 1 ) ) === array( $berhasil, $kalah );
		if ( ! $harus ) {
			$beres = false;
			\WP_CLI::log( implode( "\n", array_unique( $milik ) ) );
		}
	}
	$surat = count( array_filter( $jawaban, static fn( $j ) => str_starts_with( $j, 'surat|' ) ) );
	\WP_CLI::log( sprintf( 'periksa: %d pemeriksa, %d pinjaman terlambat, %d email', PETUGAS, TERLAMBAT, $surat ) );
	if ( TERLAMBAT !== $surat ) {
		\WP_CLI::error( 'Setiap pinjaman harusnya dikirimi tepat satu email.' );
	}
	$salah = array_merge( periksa_stok(), periksa_kasus(), periksa_impor() );
	if ( $salah ) {
		\WP_CLI::log( implode( "\n", $salah ) );
		$beres = false;
	}
	// Yang kalah tidak boleh meninggalkan apa pun.
	$nyata   = array_map( __NAMESPACE__ . '\\jumlah', array( 'pinjaman', 'kelengkapan_pinjaman', 'peminjam', 'pengajuan', 'pengajuan_isi', 'tambah_waktu', 'pendaftaran' ) );
	$nyata[] = jumlah_akun();
	$harapan = array( $semula[2] + RONDE * 2, RONDE, $semula[0] + RONDE * 2, $semula[1] + RONDE, $semula[1] + RONDE, RONDE, RONDE, RONDE * 2 );
	if ( ! $beres || $harapan !== $nyata ) {
		\WP_CLI::error( 'Jumlah barisnya harusnya ' . implode( ', ', $harapan ) . '. Ternyata ' . implode( ', ', $nyata ) . '.' );
	}
	\WP_CLI::success( 'Setiap unit hanya keluar atau disiapkan sekali, batas per orang tidak terlewati, setiap yang terlambat dikirimi satu email, setiap pendaftaran hanya menghasilkan satu peminjam dan satu akun, stok tidak pernah keluar atau dijanjikan dua kali, setiap laporan kerusakan hanya dibuka dan ditutup sekali, dan setiap berkas impor hanya tersimpan sekali.' );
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
