<?php
/**
 * Email ke petugas dan peminjam, lewat wp_mail().
 *
 * Selalu dipanggil setelah datanya tersimpan, jadi email yang gagal tidak pernah
 * membatalkan apa pun (N-2). Email lewat layanan luar, jadi isinya sesedikit mungkin.
 */

namespace Pikat\Email;

use Pikat\Database;
use Pikat\Gagal;
use Pikat\Halaman;
use Pikat\Kasus;
use Pikat\Peminjam;
use Pikat\Pengajuan;
use Pikat\Pengaturan;
use Pikat\Stok;
use Pikat\TambahWaktu;
use Pikat\Unit;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

/** Jeda email petugas tentang orang yang sama, supaya ajukan lalu batalkan berulang tidak membanjirinya. */
const JEDA_PETUGAS = 600; // Detik.

function menyala(): bool {
	return (bool) Pengaturan\nilai( 'pikat_kirim_email' );
}

/**
 * @param string|string[] $ke    Alamat tujuan.
 * @param string          $objek Yang dicatat di log kalau gagal, beserta ID-nya.
 * @return bool true berarti server menerimanya, belum tentu sampai ke orangnya.
 */
function kirim( string|array $ke, string $judul, string $isi, string $objek, int $id ): bool {
	$terkirim = false;
	try {
		$kaki     = sprintf(
			/* translators: %s: nama situs. */
			__( 'Email otomatis dari PIKAT di %s.', 'pikat-pinjam-alat' ),
			wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES )
		);
		$terkirim = wp_mail( $ke, '[PIKAT] ' . $judul, $isi . "\n\n-- \n" . $kaki . "\n", array( 'Content-Type: text/plain; charset=UTF-8' ) );
	} catch ( \Throwable $e ) {
		// Sebagian plugin SMTP melempar exception. Isinya tidak dicatat, karena bisa memuat alamat orangnya.
		$terkirim = false;
	}
	if ( ! $terkirim ) {
		catat_gagal( $objek, $id );
	}
	return $terkirim;
}

function catat_gagal( string $objek, int $id ): void {
	try {
		Database\catat( 'email_gagal', $objek, $id );
	} catch ( Gagal $e ) {
		// Data utamanya sudah tersimpan. Catatan yang gagal tidak boleh membuatnya terlihat batal.
		return;
	}
}

/** Email di data peminjam, atau email akunnya. Kosong berarti petugas menghubunginya sendiri (N-5). */
function alamat_peminjam( object $orang ): string {
	$email = (string) $orang->email;
	if ( '' === $email && null !== $orang->user_id ) {
		$akun  = get_userdata( (int) $orang->user_id );
		$email = $akun ? $akun->user_email : '';
	}
	return is_email( $email ) ? $email : '';
}

/** @param object $orang Butuh email dan user_id. */
function kirim_ke_peminjam( object $orang, string $judul, string $isi, string $objek, int $id ): void {
	$ke = alamat_peminjam( $orang );
	if ( '' === $ke || ! menyala() ) {
		return;
	}
	if ( null !== $orang->user_id ) {
		$isi .= "\n\n" . __( 'Lihat di Pinjaman saya:', 'pikat-pinjam-alat' ) . "\n" . Halaman\alamat( 'pinjaman-saya' );
	}
	kirim( $ke, $judul, __( 'Halo,', 'pikat-pinjam-alat' ) . "\n\n" . $isi, $objek, $id );
}

/** @return string[] Semua Petugas PIKAT, atau admin situs kalau belum ada. */
function alamat_petugas(): array {
	$semua = alamat_role( 'pikat_petugas' );
	return $semua ? $semua : array( (string) get_option( 'admin_email' ) );
}

/** @return string[] Kosong kalau belum ada akunnya. Sengaja tidak diganti ke admin situs (M-14). */
function alamat_penanggung_jawab(): array {
	return alamat_role( 'pikat_penanggung_jawab' );
}

/** @return string[] */
function alamat_role( string $role ): array {
	$semua = get_users( array( 'role' => $role, 'fields' => array( 'user_email' ) ) );
	return array_values( array_unique( array_filter( array_column( $semua, 'user_email' ), 'is_email' ) ) );
}

/** Prefix-nya ikut, karena tesnya memakai tabel lain di situs yang sama. */
function nama_jeda(): string {
	global $wpdb;
	return 'pikat_dikabari_' . $wpdb->prefix;
}

/** Satu kunci untuk semua pendaftar, karena satu kelas bisa mendaftar bersamaan. */
const GILIRAN_DAFTAR = 'pendaftaran';

/**
 * Sekaligus mencatat bahwa petugas dikabari sekarang. Dikunci, supaya pendaftar yang datang
 * bersamaan tidak sama-sama merasa mendapat giliran.
 *
 * @param int|string $kunci ID peminjam, atau GILIRAN_DAFTAR.
 */
function giliran_kabari( int|string $kunci ): bool {
	try {
		return Database\dengan_kunci( 'kabari', static fn(): bool => ambil_giliran( $kunci ) );
	} catch ( Gagal $e ) {
		// Datanya sudah tersimpan dan angkanya tetap terlihat di menu. Lewati saja emailnya.
		return false;
	}
}

function ambil_giliran( int|string $kunci ): bool {
	$sekarang = time();
	$semua    = array_filter( (array) get_transient( nama_jeda() ), static fn( $pada ) => $pada > $sekarang - JEDA_PETUGAS );
	if ( isset( $semua[ $kunci ] ) ) {
		return false;
	}
	set_transient( nama_jeda(), $semua + array( $kunci => $sekarang ), JEDA_PETUGAS );
	return true;
}

/** Tanpa nama peminjam dan keperluannya. Petugas melihatnya setelah masuk. */
function kirim_ke_petugas( int|string $giliran, string $judul, string $isi, string $tautan, string $objek, int $id ): void {
	if ( menyala() && giliran_kabari( $giliran ) ) {
		kirim( alamat_petugas(), $judul, $isi . "\n\n" . __( 'Tinjau di:', 'pikat-pinjam-alat' ) . "\n" . $tautan, $objek, $id );
	}
}

function pengajuan_baru( int $id ): void {
	$pengajuan = Pengajuan\ambil( $id );
	/* translators: %s: misalnya 2 Router, 1 Laptop. */
	$judul = sprintf( __( 'Pengajuan baru: %s', 'pikat-pinjam-alat' ), Pengajuan\ringkas_isi( $pengajuan->isi ) );
	kirim_ke_petugas( (int) $pengajuan->peminjam_id, $judul, $judul . '.', Halaman\alamat( 'meja', array( 'tampil' => 'pengajuan', 'id' => $id ) ), 'pengajuan', $id );
}

function pendaftaran_baru( int $id ): void {
	$judul = __( 'Ada pendaftaran baru yang menunggu', 'pikat-pinjam-alat' );
	kirim_ke_petugas( GILIRAN_DAFTAR, $judul, $judul . '.', Halaman\alamat( 'peminjam', array( 'saring' => 'menunggu' ) ), 'pendaftaran', $id );
}

/** @param object $baris Barisnya sudah terhapus dari tabel saat ini dipanggil. */
function pendaftaran_diterima( object $baris ): void {
	kirim_ke_peminjam( $baris, __( 'Pendaftaranmu diterima', 'pikat-pinjam-alat' ), __( 'Pendaftaranmu diterima petugas. Sekarang kamu bisa mengajukan pinjaman.', 'pikat-pinjam-alat' ), 'pendaftaran', (int) $baris->id );
}

function pendaftaran_ditolak( object $baris ): void {
	/* translators: %s: alasan dari petugas. */
	$isi = sprintf( __( "Pendaftaranmu ditolak.\nAlasannya: %s\n\nPerbaiki datamu, lalu kirim lagi.", 'pikat-pinjam-alat' ), $baris->alasan );
	kirim_ke_peminjam( $baris, __( 'Pendaftaranmu ditolak', 'pikat-pinjam-alat' ), $isi, 'pendaftaran', (int) $baris->id );
}

/** Tanpa kata sandinya. Gunanya supaya orangnya tahu kalau ini bukan permintaannya. */
function sandi_diganti( object $orang ): void {
	$isi = __( 'Kata sandimu baru saja diganti petugas. Kalau bukan kamu yang memintanya, segera hubungi petugas.', 'pikat-pinjam-alat' );
	kirim_ke_peminjam( $orang, __( 'Kata sandimu diganti', 'pikat-pinjam-alat' ), $isi, 'peminjam', (int) $orang->id );
}

function waktu_diminta( int $id ): void {
	$waktu = TambahWaktu\ambil( $id );
	/* translators: %s: nama jenis. */
	$judul = sprintf( __( 'Minta tambah waktu: 1 %s', 'pikat-pinjam-alat' ), $waktu->nama_unit );
	kirim_ke_petugas( (int) $waktu->peminjam_id, $judul, __( 'Ada yang minta tambah waktu untuk pinjamannya.', 'pikat-pinjam-alat' ) . "\n" . $judul . '.', Halaman\alamat( 'meja', array( 'tampil' => 'tambah-waktu', 'id' => $id ) ), 'tambah_waktu', $id );
}

/** Tanpa nama peminjam dan kerusakannya. Penanggung jawab membacanya setelah masuk (M-14). */
function kasus_baru( int $id ): void {
	$ke = menyala() ? alamat_penanggung_jawab() : array();
	if ( ! $ke ) {
		return;
	}
	$kasus = Kasus\ambil( $id );
	/* translators: %s: unit. */
	$judul = sprintf( __( 'Laporan kerusakan baru: %s', 'pikat-pinjam-alat' ), $kasus->nama_unit . ' ' . $kasus->nomor );
	kirim( $ke, $judul, $judul . ".\n\n" . __( 'Lihat di:', 'pikat-pinjam-alat' ) . "\n" . Halaman\alamat( 'kerusakan', array( 'tampil' => 'lihat', 'id' => $id ) ), 'kasus', $id );
}

/** Tidak menyebut kerusakan atau kasusnya, karena peminjam memang tidak diberi tahu (M-4). */
function pesan_kasus( int $id, string $pesan ): void {
	$kasus = Kasus\ambil( $id );
	/* translators: %s: unit. */
	$judul = sprintf( __( 'Pesan petugas tentang %s', 'pikat-pinjam-alat' ), $kasus->nama_unit . ' ' . $kasus->nomor );
	kirim_ke_peminjam( Peminjam\ambil( (int) $kasus->peminjam_id ), $judul, $judul . ":\n\n" . $pesan, 'kasus', $id );
}

/** Setelah disetujui atau ditolak. */
function pengajuan_diputuskan( int $id ): void {
	$pengajuan = Pengajuan\ambil( $id );
	$orang     = Peminjam\ambil( (int) $pengajuan->peminjam_id );
	if ( 'ditolak' === $pengajuan->status ) {
		/* translators: 1: misalnya 2 Router, 2: alasan dari petugas. */
		$isi = sprintf( __( "Pengajuanmu untuk %1\$s ditolak.\nAlasannya: %2\$s", 'pikat-pinjam-alat' ), Pengajuan\ringkas_isi( $pengajuan->isi ), $pengajuan->alasan );
		kirim_ke_peminjam( $orang, __( 'Pengajuanmu ditolak', 'pikat-pinjam-alat' ), $isi, 'pengajuan', $id );
		return;
	}
	$pinjaman = Pengajuan\pinjaman( $id );
	$tempat   = array_map( static fn( $p ) => Unit\ambil( (int) $p->unit_id )->tempat_asal, $pinjaman );
	foreach ( Stok\berisi( array_map( 'intval', array_column( array_filter( $pengajuan->isi, 'Pikat\\Pengajuan\\belum_diambil' ), 'jenis_id' ) ) ) as $milik ) {
		$tempat = array_merge( $tempat, array_column( $milik, 'tempat' ) );
	}
	$tempat = array_unique( $tempat );
	$isi      = __( 'Pengajuanmu disetujui:', 'pikat-pinjam-alat' );
	foreach ( $pengajuan->isi as $satu ) {
		$isi .= "\n- " . Pengajuan\kalimat_diberikan( $satu );
	}
	/* translators: %s: nama tempat. */
	$isi .= "\n\n" . sprintf( __( 'Ambil di %s.', 'pikat-pinjam-alat' ), implode( ', ', $tempat ) );
	if ( $pinjaman ) {
		/* translators: %s: tenggat. */
		$isi .= ' ' . sprintf( __( 'Kembalikan paling lambat %s.', 'pikat-pinjam-alat' ), Waktu\tampil_lengkap( $pinjaman[0]->tenggat ) );
	}
	kirim_ke_peminjam( $orang, __( 'Pengajuanmu disetujui', 'pikat-pinjam-alat' ), $isi, 'pengajuan', $id );
}

/** Setelah disetujui atau ditolak. */
function waktu_diputuskan( int $id ): void {
	$waktu = TambahWaktu\ambil( $id );
	$orang = Peminjam\ambil( (int) $waktu->peminjam_id );
	$unit  = $waktu->nama_unit . ' ' . $waktu->nomor;
	if ( 'disetujui' === $waktu->status ) {
		/* translators: 1: unit, 2: tenggat baru. */
		$isi = sprintf( __( 'Tambah waktumu untuk %1$s disetujui. Kembalikan paling lambat %2$s.', 'pikat-pinjam-alat' ), $unit, Waktu\tampil_lengkap( $waktu->tenggat_diberikan ) );
		kirim_ke_peminjam( $orang, __( 'Tambah waktumu disetujui', 'pikat-pinjam-alat' ), $isi, 'tambah_waktu', $id );
		return;
	}
	/* translators: 1: unit, 2: alasan dari petugas, 3: tenggat yang tetap berlaku. */
	$isi = sprintf( __( "Tambah waktumu untuk %1\$s ditolak.\nAlasannya: %2\$s\n\nTenggatnya tetap %3\$s.", 'pikat-pinjam-alat' ), $unit, $waktu->jawaban, Waktu\tampil_lengkap( $waktu->tenggat ) );
	kirim_ke_peminjam( $orang, __( 'Tambah waktumu ditolak', 'pikat-pinjam-alat' ), $isi, 'tambah_waktu', $id );
}

/** @param object $pinjaman Baris dari Pemeriksa\perlu_dikirimi(). */
function pengingat( object $pinjaman ): void {
	$unit = $pinjaman->nama_unit . ' ' . $pinjaman->nomor;
	/* translators: 1: unit, 2: tenggat, 3: nama tempat. */
	$isi = sprintf( __( '%1$s harus kembali paling lambat %2$s. Kembalikan ke %3$s, lengkap dengan kelengkapannya.', 'pikat-pinjam-alat' ), $unit, Waktu\tampil_lengkap( $pinjaman->tenggat ), $pinjaman->tempat_asal );
	/* translators: %s: unit. */
	kirim_ke_peminjam( $pinjaman, sprintf( __( '%s sebentar lagi harus kembali', 'pikat-pinjam-alat' ), $unit ), $isi, 'pinjaman', (int) $pinjaman->id );
}

/** @param object $pinjaman Baris dari Pemeriksa\perlu_dikirimi(). */
function terlambat( object $pinjaman ): void {
	$unit = $pinjaman->nama_unit . ' ' . $pinjaman->nomor;
	/* translators: 1: unit, 2: tenggat, 3: nama tempat. */
	$isi = sprintf( __( 'Tenggat %1$s sudah lewat, yaitu %2$s. Segera kembalikan ke %3$s. Kalau sudah kamu kembalikan, abaikan email ini.', 'pikat-pinjam-alat' ), $unit, Waktu\tampil_lengkap( $pinjaman->tenggat ), $pinjaman->tempat_asal );
	/* translators: %s: unit. */
	kirim_ke_peminjam( $pinjaman, sprintf( __( 'Tenggat %s sudah lewat', 'pikat-pinjam-alat' ), $unit ), $isi, 'pinjaman', (int) $pinjaman->id );
}

/** Tetap dikirim walaupun email dimatikan, karena gunanya mengecek server sebelum dinyalakan. */
function percobaan(): void {
	$admin = wp_get_current_user();
	if ( ! is_email( $admin->user_email ) ) {
		throw new Gagal( __( 'Akunmu belum punya email. Isi dulu di Profil.', 'pikat-pinjam-alat' ) );
	}
	if ( ! kirim( $admin->user_email, __( 'Email percobaan', 'pikat-pinjam-alat' ), __( 'Kalau email ini sampai, PIKAT bisa mengirim email dari situsmu.', 'pikat-pinjam-alat' ), 'akun', (int) $admin->ID ) ) {
		throw new Gagal( __( 'Server menolak emailnya. Periksa pengaturan email situsmu, atau pasang plugin SMTP.', 'pikat-pinjam-alat' ) );
	}
}
