<?php
/**
 * Pendaftaran peminjam lewat tautan berkode.
 *
 * Pendaftaran bukan peminjam. Sampai diterima petugas, datanya hanya ada di tabel ini,
 * jadi tidak pernah muncul di Serahkan dan tidak bisa menduduki identitas orang lain (P-5).
 */

namespace Pikat\Pendaftaran;

use Pikat\Akun;
use Pikat\Database;
use Pikat\Email;
use Pikat\Gagal;
use Pikat\Peminjam;
use Pikat\Pengaturan;
use Pikat\Teks;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

const OPSI_NYALA = 'pikat_pendaftaran';
const OPSI_KODE  = 'pikat_kode_daftar';

/** Tanpa 0, O, 1, I, dan l, supaya kodenya masih bisa disalin dari papan tulis. */
const HURUF_KODE = 'abcdefghjkmnpqrstuvwxyz23456789';

const MAKS_MENUNGGU  = 200;
const MAKS_SEKALIGUS = 50;
const MAKS_ALASAN    = 255;
const MIN_SANDI      = 8;
const MAKS_SANDI     = 200;

/** Data diri yang diisi pendaftar. Role dan golongan sengaja tidak ada (P-4). */
const DATA_DIRI = array( 'nama', 'identitas', 'kelompok', 'whatsapp', 'email' );

function menyala(): bool {
	return (bool) Pengaturan\nilai( OPSI_NYALA );
}

/** @return string Kosong kalau pendaftaran belum pernah dinyalakan. */
function kode(): string {
	return (string) get_option( OPSI_KODE, '' );
}

/** Selama pendaftaran mati, tidak ada kode yang sah (P-1). */
function kode_sah( string $kode ): bool {
	return menyala() && '' !== kode() && hash_equals( kode(), $kode );
}

/** Tautan lama langsung mati, karena yang disimpan hanya satu kode (P-2). */
function ganti_kode(): string {
	if ( ! menyala() ) {
		throw new Gagal( __( 'Pendaftaran sedang mati. Admin situs bisa menyalakannya di dashboard, menu PIKAT.', 'pikat-pinjam-alat' ) );
	}
	$kode = '';
	for ( $i = 0; $i < 10; $i++ ) {
		$kode .= HURUF_KODE[ random_int( 0, strlen( HURUF_KODE ) - 1 ) ];
	}
	update_option( OPSI_KODE, $kode );
	Database\catat( 'ganti_kode_daftar', 'pengaturan', 0 );
	return $kode;
}

function ambil( int $id ): ?object {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Database\tabel( 'pendaftaran' ), $id ) );
}

function milik( int $user_id ): ?object {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d', Database\tabel( 'pendaftaran' ), $user_id ) );
}

/** Milik orang yang sedang login. Null juga berarti sudah diterima. */
function milik_sekarang(): ?object {
	return is_user_logged_in() && ! Akun\peminjam_sekarang() ? milik( get_current_user_id() ) : null;
}

/**
 * Yang menunggu, beserta tanda yang dipakai masalah(). Tandanya dihitung sekali jalan di
 * database, supaya 200 baris tidak menjalankan ratusan kueri.
 *
 * @param int $id 0 untuk semuanya.
 */
function menunggu( int $id = 0 ): array {
	global $wpdb;
	return $wpdb->get_results(
		$wpdb->prepare(
			"SELECT d.*, o.id AS pemilik_id, o.nama AS pemilik_nama, o.kelompok AS pemilik_kelompok,
				o.user_id AS pemilik_akun, o.diarsipkan_pada AS pemilik_arsip,
				EXISTS ( SELECT 1 FROM %i c WHERE c.nama = d.nama AND c.identitas IS NULL AND c.user_id IS NULL AND c.diarsipkan_pada IS NULL ) AS ada_senama,
				( SELECT COUNT(*) FROM %i k WHERE k.identitas = d.identitas AND k.status = 'menunggu' AND k.id <> d.id ) AS kembar
			FROM %i d LEFT JOIN %i o ON o.identitas = d.identitas
			WHERE d.status = 'menunggu' AND ( 0 = %d OR d.id = %d )
			ORDER BY d.dibuat_pada, d.id",
			Database\tabel( 'peminjam' ),
			Database\tabel( 'pendaftaran' ),
			Database\tabel( 'pendaftaran' ),
			Database\tabel( 'peminjam' ),
			$id,
			$id
		)
	);
}

/** Orangnya belum mengirim perbaikan. Tanpa daftar ini, akunnya menggantung tanpa ada yang tahu. */
function ditolak(): array {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE status = 'ditolak' ORDER BY diputus_pada DESC, id DESC", Database\tabel( 'pendaftaran' ) ) );
}

/** Null kalau sudah diurus. */
function rincian( int $id ): ?object {
	return $id ? menunggu( $id )[0] ?? null : null;
}

/** Pemilik identitasnya ada, tapi tidak bisa dihubungkan: sudah punya akun atau di arsip. */
function terhalang( object $baris ): bool {
	return null !== $baris->pemilik_id && ( null !== $baris->pemilik_akun || null !== $baris->pemilik_arsip );
}

/** Kenapa petugas harus memeriksanya dulu (P-6). Kosong berarti bisa langsung diterima. */
function masalah( object $baris ): string {
	if ( null !== $baris->pemilik_id ) {
		$pemilik = Peminjam\sebutan( $baris->pemilik_nama, $baris->pemilik_kelompok );
		if ( null !== $baris->pemilik_arsip ) {
			/* translators: %s: nama peminjam. */
			return sprintf( __( 'Identitasnya milik %s di Arsip.', 'pikat-pinjam-alat' ), $pemilik );
		}
		return null !== $baris->pemilik_akun
			/* translators: %s: nama peminjam. */
			? sprintf( __( 'Identitasnya milik %s, yang sudah punya akun.', 'pikat-pinjam-alat' ), $pemilik )
			/* translators: %s: nama peminjam. */
			: sprintf( __( 'Identitasnya sama dengan %s yang sudah tercatat.', 'pikat-pinjam-alat' ), $pemilik );
	}
	if ( (int) $baris->kembar ) {
		return __( 'Ada pendaftaran lain dengan identitas yang sama.', 'pikat-pinjam-alat' );
	}
	return (int) $baris->ada_senama ? __( 'Namanya sama dengan peminjam yang sudah tercatat tanpa identitas.', 'pikat-pinjam-alat' ) : '';
}

/** Pendaftaran lain yang memakai identitas yang sama. */
function kembaran( object $baris ): array {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE identitas = %s AND status = 'menunggu' AND id <> %d ORDER BY id", Database\tabel( 'pendaftaran' ), $baris->identitas, $baris->id ) );
}

/**
 * Peminjam tercatat yang mungkin orang yang sama (P-7). Nama yang sama dengan identitas
 * berbeda berarti orang lain, jadi tidak ikut.
 */
function calon( object $pendaftaran, int $id = 0, bool $kunci = false ): array {
	global $wpdb;
	return $wpdb->get_results(
		$wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- hanya kata kunci tetap.
			'SELECT * FROM %i
			WHERE user_id IS NULL AND diarsipkan_pada IS NULL
				AND ( identitas = %s OR ( nama = %s AND identitas IS NULL ) )
				AND ( 0 = %d OR id = %d )
			ORDER BY id' . ( $kunci ? ' FOR UPDATE' : '' ),
			Database\tabel( 'peminjam' ),
			$pendaftaran->identitas,
			$pendaftaran->nama,
			$id,
			$id
		)
	);
}

function jumlah_menunggu(): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'menunggu'", Database\tabel( 'pendaftaran' ) ) );
}

/** Yang mendaftar tepat bersamaan bisa melewati batasnya sedikit. Batas ini hanya untuk menahan banjir (P-9). */
function penuh(): bool {
	return jumlah_menunggu() >= MAKS_MENUNGGU;
}

function pesan_penuh(): string {
	return __( 'Pendaftaran ditutup sementara karena masih banyak yang menunggu. Hubungi petugas.', 'pikat-pinjam-alat' );
}

/**
 * Kodenya sudah dicek pemanggil, sebelum isian apa pun dibaca (P-3).
 *
 * Identitas dan email yang sudah dipakai orang lain sengaja tidak ditolak dan tidak
 * disebut ke pendaftar, karena pesannya memberi tahu siapa yang terdaftar (P-6).
 *
 * @param array $isian DATA_DIRI, username, sandi, dan sandi_lagi. Kedua sandinya masih
 *                     ber-slash, lihat sandi_sah().
 * @return int ID akun.
 */
function daftar( array $isian ): int {
	if ( penuh() ) {
		throw new Gagal( pesan_penuh() );
	}
	$data     = periksa_data( $isian );
	$username = Akun\username_sah( $isian['username'] ?? '' );
	$sandi    = sandi_sah( $isian['sandi'] ?? '', $isian['sandi_lagi'] ?? '', array( $username, $data['identitas'] ) );
	$id       = 0;
	$user_id  = Akun\transaksi_akun(
		$username,
		static function ( int &$user_id ) use ( $data, $username, $sandi, &$id ): int {
			$user_id = Akun\sisip_akun( $username, $sandi, $data['nama'], '' );
			$id      = Database\sisip(
				'pendaftaran',
				$data + array(
					'user_id'     => $user_id,
					'status'      => 'menunggu',
					'dibuat_pada' => Waktu\sekarang(),
				)
			);
			Database\catat( 'daftar', 'pendaftaran', $id, array( 'user_id' => $user_id ) );
			return $user_id;
		}
	);
	Email\pendaftaran_baru( $id );
	return $user_id;
}

/** Hanya yang ditolak. Yang masih menunggu tidak boleh berubah selagi diperiksa petugas (P-8). */
function perbaiki( int $user_id, array $isian ): void {
	$milik = milik( $user_id );
	if ( ! $milik ) {
		throw new Gagal( __( 'Pendaftaranmu tidak ditemukan. Hubungi petugas.', 'pikat-pinjam-alat' ) );
	}
	$data = periksa_data( $isian );
	Database\transaksi(
		static function () use ( $milik, $data ): void {
			$baris = Database\kunci_baris( 'pendaftaran', (int) $milik->id, __( 'Pendaftaranmu tidak ditemukan. Hubungi petugas.', 'pikat-pinjam-alat' ) );
			if ( 'ditolak' !== $baris->status ) {
				throw new Gagal( __( 'Pendaftaranmu sedang menunggu petugas, jadi datanya belum bisa diubah.', 'pikat-pinjam-alat' ) );
			}
			Database\perbarui(
				'pendaftaran',
				$data + array(
					'status'       => 'menunggu',
					'alasan'       => null,
					'diputus_pada' => null,
					'diputus_oleh' => null,
				),
				array( 'id' => $baris->id )
			);
			Database\catat( 'perbaiki_daftar', 'pendaftaran', (int) $baris->id );
		}
	);
	wp_update_user(
		array(
			'ID'           => $user_id,
			'display_name' => wp_slash( $data['nama'] ),
		)
	);
	Email\pendaftaran_baru( (int) $milik->id );
}

function pesan_sudah_diurus(): string {
	return __( 'Pendaftaran ini sudah diurus. Lihat keadaan terbarunya di bawah.', 'pikat-pinjam-alat' );
}

function pesan_baru_diperbaiki(): string {
	return __( 'Pendaftaran ini baru saja diperbaiki. Lihat datanya dulu.', 'pikat-pinjam-alat' );
}

/**
 * Dipanggil di dalam transaksi, dan selalu sebelum mengunci peminjam.
 *
 * @param string $dilihat Status yang tampil di layar petugas saat menekan tombolnya.
 */
function kunci_pendaftaran( int $id, string $dilihat ): object {
	$baris = Database\kunci_baris( 'pendaftaran', $id, pesan_sudah_diurus() );
	if ( $dilihat !== $baris->status ) {
		throw new Gagal( 'ditolak' === $dilihat ? pesan_baru_diperbaiki() : pesan_sudah_diurus() );
	}
	return $baris;
}

function kunci_menunggu( int $id ): object {
	return kunci_pendaftaran( $id, 'menunggu' );
}

/**
 * Admin bisa saja sudah menjadikan akunnya petugas selagi pendaftarannya menunggu. Tanpa
 * pengecekan ini, Hapus bisa menghapus akun petugas.
 *
 * @return \WP_User|null Null kalau akunnya sudah tidak ada.
 */
function akun_pendaftar( object $baris ): ?\WP_User {
	$user = get_userdata( (int) $baris->user_id );
	if ( $user && ! Akun\murni_peminjam( $user ) ) {
		/* translators: %s: nama pengguna. */
		throw new Gagal( sprintf( __( 'Akun %s punya izin lain di situs ini, jadi tidak bisa diurus dari sini. Minta admin situs.', 'pikat-pinjam-alat' ), $user->user_login ) );
	}
	return $user ? $user : null;
}

/**
 * @param int $peminjam_id 0 untuk orang baru, atau ID dari calon().
 * @return bool true kalau emailnya juga terpasang ke akunnya.
 */
function terima( int $id, int $peminjam_id = 0 ): bool {
	return sesudah_diterima( simpan_terima( $id, $peminjam_id ) );
}

/** Tombol Terima di daftar, tanpa membuka halaman Periksa. */
function terima_bersih( int $id ): bool {
	$baris = rincian( $id );
	if ( ! $baris ) {
		throw new Gagal( pesan_sudah_diurus() );
	}
	if ( '' !== masalah( $baris ) ) {
		throw new Gagal( masalah( $baris ) . ' ' . __( 'Periksa dulu sebelum diterima.', 'pikat-pinjam-alat' ) );
	}
	return terima( $id );
}

/**
 * Setiap orang transaksinya sendiri, jadi satu yang gagal tidak membatalkan yang lain.
 *
 * @param int[] $semua ID pendaftaran.
 * @return array{diterima: int, periksa: int, diurus: int, tanpa_email: int}
 */
function terima_banyak( array $semua ): array {
	$hasil    = array( 'diterima' => 0, 'periksa' => 0, 'diurus' => 0, 'tanpa_email' => 0 );
	$diterima = array();
	foreach ( periksa_pilihan( $semua ) as $id ) {
		$baris = rincian( $id );
		if ( ! $baris ) {
			++$hasil['diurus'];
			continue;
		}
		if ( '' !== masalah( $baris ) ) {
			++$hasil['periksa'];
			continue;
		}
		try {
			$diterima[] = simpan_terima( $id, 0 );
			++$hasil['diterima'];
		} catch ( Gagal $e ) {
			++$hasil['periksa'];
		}
	}
	// Emailnya paling akhir. Server email yang lambat tidak boleh memutus penyimpanan di tengah jalan.
	foreach ( $diterima as $baris ) {
		$terpasang             = sesudah_diterima( $baris );
		$hasil['tanpa_email'] += (int) ( ! $terpasang && null !== $baris->email );
	}
	return $hasil;
}

/** @return int[] */
function periksa_pilihan( array $semua ): array {
	if ( ! $semua ) {
		throw new Gagal( __( 'Centang dulu pendaftaran yang mau diurus.', 'pikat-pinjam-alat' ) );
	}
	if ( count( $semua ) > MAKS_SEKALIGUS ) {
		/* translators: %d: jumlah paling banyak. */
		throw new Gagal( sprintf( __( 'Paling banyak %d pendaftaran sekaligus.', 'pikat-pinjam-alat' ), MAKS_SEKALIGUS ) );
	}
	return $semua;
}

/** @return object Baris pendaftarannya, yang sesudah ini sudah tidak ada di tabel. */
function simpan_terima( int $id, int $peminjam_id ): object {
	return Database\transaksi(
		static function () use ( $id, $peminjam_id ): object {
			$baris = kunci_menunggu( $id );
			if ( ! akun_pendaftar( $baris ) ) {
				throw new Gagal( __( 'Akunnya sudah tidak ada. Hapus saja pendaftaran ini.', 'pikat-pinjam-alat' ) );
			}
			$orang = $peminjam_id ? hubungkan( $baris, $peminjam_id ) : jadikan_peminjam( $baris );
			// Dihapus, supaya data pribadinya tidak tersimpan di dua tempat.
			Database\hapus( 'pendaftaran', array( 'id' => $id ) );
			Database\catat( 'terima_daftar', 'pendaftaran', $id, array( 'user_id' => (int) $baris->user_id, 'peminjam_id' => $orang ) );
			return $baris;
		}
	);
}

/** @return int ID peminjam. */
function jadikan_peminjam( object $baris ): int {
	$pemilik = Peminjam\pemilik_identitas( $baris->identitas );
	if ( $pemilik && null === $pemilik->diarsipkan_pada && null !== $pemilik->user_id ) {
		/* translators: %s: nama peminjam. */
		throw new Gagal( sprintf( __( 'Identitasnya milik %s, yang sudah punya akun. Mungkin orangnya lupa kata sandi. Buka datanya, bukan menerima akun kedua.', 'pikat-pinjam-alat' ), Peminjam\sebutan( $pemilik->nama, $pemilik->kelompok ) ) );
	}
	$data = array_intersect_key( (array) $baris, array_flip( DATA_DIRI ) );
	return (int) Peminjam\simpan_baru( $data + array( 'golongan' => Peminjam\GOLONGAN[0], 'user_id' => (int) $baris->user_id ) )->id;
}

/** Yang sudah dicatat petugas tidak ditimpa. Hanya isian yang kosong yang dilengkapi (P-7). */
function hubungkan( object $baris, int $peminjam_id ): int {
	// Dicek lagi setelah terkunci, karena ID-nya datang dari form dan datanya bisa baru saja berubah.
	$orang = calon( $baris, $peminjam_id, true )[0] ?? null;
	if ( ! $orang ) {
		throw new Gagal( __( 'Data yang dipilih bukan pilihan untuk pendaftaran ini, mungkin baru saja berubah. Periksa lagi.', 'pikat-pinjam-alat' ) );
	}
	$isi = array( 'user_id' => (int) $baris->user_id );
	foreach ( DATA_DIRI as $kunci ) {
		if ( '' === (string) $orang->$kunci && null !== $baris->$kunci ) {
			$isi[ $kunci ] = $baris->$kunci;
		}
	}
	Database\perbarui( 'peminjam', $isi, array( 'id' => $orang->id ), Peminjam\pesan_identitas_ganda( $baris->identitas ) );
	return (int) $orang->id;
}

function sesudah_diterima( object $baris ): bool {
	$terpasang = null !== $baris->email && Akun\pasang_email( (int) $baris->user_id, $baris->email );
	Email\pendaftaran_diterima( $baris );
	return $terpasang;
}

function tolak( int $id, string $alasan ): void {
	$alasan = Teks\wajib( $alasan, __( 'Alasan', 'pikat-pinjam-alat' ), MAKS_ALASAN );
	$baris  = Database\transaksi(
		static function () use ( $id, $alasan ): object {
			$baris = kunci_menunggu( $id );
			$putus = array(
				'status'       => 'ditolak',
				'alasan'       => $alasan,
				'diputus_pada' => Waktu\sekarang(),
				'diputus_oleh' => get_current_user_id(),
			);
			Database\perbarui( 'pendaftaran', $putus, array( 'id' => $id ) );
			Database\catat( 'tolak_daftar', 'pendaftaran', $id, array( 'user_id' => (int) $baris->user_id ) );
			return (object) ( $putus + (array) $baris );
		}
	);
	Email\pendaftaran_ditolak( $baris );
}

/**
 * Untuk pendaftaran palsu. Akunnya ikut dihapus, jadi nama penggunanya bisa dipakai lagi.
 *
 * @param string $dilihat Lihat kunci_pendaftaran(). Tanpa ini, orang yang baru saja
 *                        memperbaiki datanya bisa terhapus tanpa sempat dilihat.
 */
function hapus( int $id, string $dilihat = 'menunggu' ): void {
	// Di luar dashboard, WordPress tidak memuat wp_delete_user().
	require_once ABSPATH . 'wp-admin/includes/user.php';
	Database\transaksi(
		static function () use ( $id, $dilihat ): void {
			$baris = kunci_pendaftaran( $id, $dilihat );
			$user  = akun_pendaftar( $baris );
			Database\hapus( 'pendaftaran', array( 'id' => $id ) );
			Database\catat( 'hapus_daftar', 'pendaftaran', $id, array( 'user_id' => (int) $baris->user_id ) );
			// Paling akhir, karena plugin lain bisa ikut bereaksi dan itu tidak bisa dibatalkan.
			if ( $user && ! wp_delete_user( $user->ID ) ) {
				throw new Gagal( __( 'Akunnya belum bisa dihapus. Coba lagi, atau minta admin situs.', 'pikat-pinjam-alat' ) );
			}
		}
	);
}

/**
 * @param int[] $semua ID pendaftaran.
 * @return array{dihapus: int, gagal: string[]} gagal berisi pesan untuk setiap yang tidak terhapus.
 */
function hapus_banyak( array $semua, string $dilihat = 'menunggu' ): array {
	$hasil = array( 'dihapus' => 0, 'gagal' => array() );
	foreach ( periksa_pilihan( $semua ) as $id ) {
		try {
			hapus( $id, $dilihat );
			++$hasil['dihapus'];
		} catch ( Gagal $e ) {
			$hasil['gagal'][] = $e->getMessage();
		}
	}
	return $hasil;
}

/** Dipanggil saat akunnya dihubungkan atau dihapus admin, supaya barisnya tidak menggantung. */
function buang_milik( int $user_id ): void {
	Database\hapus( 'pendaftaran', array( 'user_id' => $user_id ) );
}

/** Berbeda dari data yang dicatat petugas, di sini hanya emailnya yang boleh kosong. */
function periksa_data( array $isian ): array {
	$isian = array_intersect_key( $isian, array_flip( DATA_DIRI ) );
	Teks\wajib( $isian['nama'] ?? '', __( 'Nama', 'pikat-pinjam-alat' ), 191 );
	$data  = array_intersect_key( Peminjam\periksa_isian( $isian ), array_flip( DATA_DIRI ) );
	$wajib = array(
		'identitas' => __( 'Identitas', 'pikat-pinjam-alat' ),
		'kelompok'  => __( 'Kelompok', 'pikat-pinjam-alat' ),
		'whatsapp'  => __( 'Nomor WhatsApp', 'pikat-pinjam-alat' ),
	);
	foreach ( $wajib as $kunci => $label ) {
		// Diperiksa sesudah dibersihkan, karena nomor "-" juga menjadi kosong.
		Teks\wajib( (string) $data[ $kunci ], $label, 191 );
	}
	return $data;
}

/**
 * Sandinya dikembalikan masih ber-slash dan tidak lewat Teks\bersihkan(). Form login
 * WordPress membandingkan $_POST['pwd'] yang juga masih ber-slash, jadi sandi seperti
 * O'Reilly yang disimpan tanpa slash tidak akan pernah bisa dipakai masuk.
 *
 * @param string[] $terlarang Yang mudah ditebak orang lain: nama pengguna dan identitasnya.
 */
function sandi_sah( string $sandi, string $lagi, array $terlarang ): string {
	$sandi = trim( $sandi );
	$asli  = wp_unslash( $sandi );
	if ( '' === $sandi ) {
		throw new Gagal( __( 'Kata sandi wajib diisi.', 'pikat-pinjam-alat' ) );
	}
	if ( mb_strlen( $asli ) < MIN_SANDI ) {
		/* translators: %d: jumlah karakter. */
		throw new Gagal( sprintf( __( 'Kata sandi minimal %d karakter.', 'pikat-pinjam-alat' ), MIN_SANDI ) );
	}
	Teks\batasi( $asli, __( 'Kata sandi', 'pikat-pinjam-alat' ), MAKS_SANDI );
	if ( trim( $lagi ) !== $sandi ) {
		throw new Gagal( __( 'Kedua kata sandinya tidak sama.', 'pikat-pinjam-alat' ) );
	}
	if ( in_array( mb_strtolower( $asli ), array_map( 'mb_strtolower', $terlarang ), true ) ) {
		throw new Gagal( __( 'Kata sandi tidak boleh sama dengan nama pengguna atau identitasmu.', 'pikat-pinjam-alat' ) );
	}
	return $sandi;
}
