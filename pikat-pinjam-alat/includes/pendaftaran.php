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

const MAKS_MENUNGGU = 200;
const MIN_SANDI     = 8;
const MAKS_SANDI    = 200;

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
		throw new Gagal( __( 'Kedua kata sandinya tidak sama. Ketik ulang.', 'pikat-pinjam-alat' ) );
	}
	if ( in_array( mb_strtolower( $asli ), array_map( 'mb_strtolower', $terlarang ), true ) ) {
		throw new Gagal( __( 'Kata sandi tidak boleh sama dengan nama pengguna atau identitasmu.', 'pikat-pinjam-alat' ) );
	}
	return $sandi;
}
