<?php
/**
 * Penerima semua form PIKAT.
 *
 * Setiap penangan memakai urutan yang sama: hak akses, nonce, bersihkan input,
 * lalu serahkan ke includes/ yang menjalankan aturannya.
 */

namespace Pikat\Admin;

use Pikat\Gagal;
use Pikat\Pinjaman;
use Pikat\Teks;
use Pikat\Tempat;
use Pikat\Unit;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

/**
 * Satu daftar untuk semua form, supaya tes bisa memastikan tidak ada yang
 * lupa memeriksa hak akses dan nonce.
 *
 * @return array<string, callable> Nama aksi => penangannya.
 */
function daftar_aksi(): array {
	return array(
		'pikat_simpan_tempat' => __NAMESPACE__ . '\\tangani_simpan_tempat',
		'pikat_simpan_unit'   => __NAMESPACE__ . '\\tangani_simpan_unit',
		'pikat_arsipkan'      => __NAMESPACE__ . '\\tangani_arsipkan',
		'pikat_serahkan'      => __NAMESPACE__ . '\\tangani_serahkan',
		'pikat_ubah_tenggat'  => __NAMESPACE__ . '\\tangani_ubah_tenggat',
		'pikat_batalkan'      => __NAMESPACE__ . '\\tangani_batalkan',
	);
}

foreach ( daftar_aksi() as $nama_aksi => $penangan ) {
	add_action( 'admin_post_' . $nama_aksi, $penangan );
}

/** Langkah 1 dan 2: hak akses, lalu nonce (H-2). */
function pastikan_boleh( string $aksi ): void {
	if ( ! current_user_can( 'pikat_kelola' ) ) {
		wp_die(
			esc_html__( 'Akunmu tidak punya izin mengelola PIKAT.', 'pikat-pinjam-alat' ),
			esc_html__( 'Tidak punya izin', 'pikat-pinjam-alat' ),
			array(
				'response'  => 403,
				'back_link' => true,
			)
		);
	}
	check_admin_referer( $aksi );
}

/**
 * Menjalankan aksi lalu mengalihkan halaman, supaya menekan refresh tidak
 * mengirim form dua kali.
 *
 * @param callable $kerja Mengembalikan pesan berhasil, atau melempar Gagal.
 */
function selesaikan( string $aksi, callable $kerja, string $kalau_berhasil, string $kalau_gagal, array $isian = array() ): never {
	try {
		titip_pesan( 'success', $kerja() );
		$tujuan = $kalau_berhasil;
	} catch ( Gagal $e ) {
		titip_pesan( 'error', $e->getMessage(), $aksi, Gagal::MUAT_ULANG === $e->getCode() ? array() : $isian );
		$tujuan = $kalau_gagal;
	}
	wp_safe_redirect( $tujuan );
	exit;
}

// Nonce sudah diperiksa pastikan_boleh() di awal setiap penangan.
// phpcs:disable WordPress.Security.NonceVerification.Missing

function kiriman_teks( string $kunci ): string {
	return Teks\bersihkan( wp_unslash( $_POST[ $kunci ] ?? '' ) );
}

function kiriman_paragraf( string $kunci ): string {
	return Teks\bersihkan_paragraf( wp_unslash( $_POST[ $kunci ] ?? '' ) );
}

function kiriman_angka( string $kunci ): int {
	return angka( $_POST[ $kunci ] ?? 0 );
}

/** Untuk isian bertingkat, misalnya kelengkapan[0][nama]. */
function kiriman_daftar( string $kunci ): array {
	$nilai = wp_unslash( $_POST[ $kunci ] ?? array() );
	return is_array( $nilai ) ? $nilai : array();
}

// phpcs:enable

/** absint() mengubah -3 menjadi 3, padahal jumlah minus harus dianggap salah. */
function angka( mixed $nilai ): int {
	return is_scalar( $nilai ) ? max( 0, (int) $nilai ) : 0;
}

function tangani_simpan_tempat(): void {
	pastikan_boleh( 'pikat_simpan_tempat' );

	$id    = kiriman_angka( 'id' );
	$isian = array(
		'nama'  => kiriman_teks( 'nama' ),
		// Form tambah tidak punya pilihan ini, karena tempat baru pasti dipakai.
		'aktif' => 0 === $id || 1 === kiriman_angka( 'aktif' ),
	);

	selesaikan(
		'pikat_simpan_tempat',
		static function () use ( $id, $isian ): string {
			Tempat\simpan( $id, $isian['nama'], $isian['aktif'] );
			/* translators: %s: nama tempat. */
			return sprintf( __( 'Tempat "%s" disimpan.', 'pikat-pinjam-alat' ), $isian['nama'] );
		},
		alamat( 'pikat-tempat' ),
		alamat( 'pikat-tempat', $id ? array( 'id' => $id ) : array() ),
		$isian
	);
}

function tangani_simpan_unit(): void {
	pastikan_boleh( 'pikat_simpan_unit' );

	$id    = kiriman_angka( 'id' );
	$sidik = kiriman_teks( 'sidik' );
	$isian = array(
		'nomor'          => kiriman_teks( 'nomor' ),
		'nama'           => kiriman_teks( 'nama' ),
		'tempat_asal_id' => kiriman_angka( 'tempat_asal_id' ),
		'catatan'        => kiriman_paragraf( 'catatan' ),
		'kelengkapan'    => array(),
	);
	foreach ( kiriman_daftar( 'kelengkapan' ) as $baris ) {
		if ( is_array( $baris ) ) {
			$isian['kelengkapan'][] = array(
				'nama'   => Teks\bersihkan( $baris['nama'] ?? '' ),
				'jumlah' => angka( $baris['jumlah'] ?? 0 ),
			);
		}
	}

	selesaikan(
		'pikat_simpan_unit',
		static function () use ( $id, $isian, $sidik ): string {
			if ( $id ) {
				Unit\ubah( $id, $isian, $sidik );
			} else {
				Unit\tambah( $isian );
			}
			/* translators: %s: nomor unit. */
			return sprintf( __( 'Unit %s disimpan.', 'pikat-pinjam-alat' ), $isian['nomor'] );
		},
		alamat( 'pikat-unit' ),
		alamat( 'pikat-unit', $id ? array( 'tampil' => 'ubah', 'id' => $id ) : array( 'tampil' => 'tambah' ) ),
		$isian
	);
}

function tangani_arsipkan(): void {
	pastikan_boleh( 'pikat_arsipkan' );
	$id = kiriman_angka( 'id' );

	selesaikan(
		'pikat_arsipkan',
		static function () use ( $id ): string {
			Unit\arsipkan( $id );
			/* translators: %s: nomor unit. */
			return sprintf( __( '%s diarsipkan. Riwayatnya tetap bisa dilihat di Arsip.', 'pikat-pinjam-alat' ), Unit\ambil( $id )->nomor );
		},
		alamat( 'pikat-unit' ),
		alamat( 'pikat-unit', array( 'tampil' => 'lihat', 'id' => $id ) )
	);
}

function tangani_serahkan(): void {
	pastikan_boleh( 'pikat_serahkan' );

	$unit_id = kiriman_angka( 'unit_id' );
	$isian   = array(
		'unit_id'            => $unit_id,
		'peminjam_nama'      => kiriman_teks( 'peminjam_nama' ),
		'peminjam_identitas' => kiriman_teks( 'peminjam_identitas' ),
		'keperluan'          => kiriman_teks( 'keperluan' ),
		'tenggat'            => kiriman_teks( 'tenggat' ),
		'kelengkapan'        => array(),
	);
	$dibawa  = kiriman_daftar( 'kelengkapan' )[ $unit_id ] ?? array();
	foreach ( is_array( $dibawa ) ? $dibawa : array() as $id => $jumlah ) {
		// Isian yang dikosongkan bukan berarti 0. Dilewati, supaya petugas diminta mengecek lagi.
		if ( is_numeric( $jumlah ) ) {
			$isian['kelengkapan'][ (int) $id ] = angka( $jumlah );
		}
	}

	selesaikan(
		'pikat_serahkan',
		static function () use ( $isian ): string {
			$pinjaman = Pinjaman\ambil( Pinjaman\serahkan( $isian ) );
			/* translators: 1: nomor unit, 2: nama peminjam, 3: tenggat. */
			return sprintf( __( '%1$s diserahkan ke %2$s sampai %3$s.', 'pikat-pinjam-alat' ), $pinjaman->nomor, $pinjaman->peminjam_nama, Waktu\tampil_kalimat( $pinjaman->tenggat ) );
		},
		alamat( 'pikat' ),
		alamat( 'pikat', array( 'tampil' => 'serahkan' ) ),
		$isian
	);
}

function tangani_ubah_tenggat(): void {
	pastikan_boleh( 'pikat_ubah_tenggat' );
	$id     = kiriman_angka( 'id' );
	$isian  = array( 'tenggat' => kiriman_teks( 'tenggat' ) );
	$detail = alamat( 'pikat', array( 'tampil' => 'detail', 'id' => $id ) );

	selesaikan(
		'pikat_ubah_tenggat',
		static function () use ( $id, $isian ): string {
			Pinjaman\ubah_tenggat( $id, $isian['tenggat'] );
			$pinjaman = Pinjaman\ambil( $id );
			/* translators: 1: nomor unit, 2: tenggat. */
			return sprintf( __( 'Tenggat %1$s diubah menjadi %2$s.', 'pikat-pinjam-alat' ), $pinjaman->nomor, Waktu\tampil_kalimat( $pinjaman->tenggat ) );
		},
		$detail,
		$detail,
		$isian
	);
}

function tangani_batalkan(): void {
	pastikan_boleh( 'pikat_batalkan' );
	$id    = kiriman_angka( 'id' );
	$isian = array( 'alasan' => kiriman_teks( 'alasan' ) );

	selesaikan(
		'pikat_batalkan',
		static function () use ( $id, $isian ): string {
			Pinjaman\batalkan( $id, $isian['alasan'] );
			/* translators: %s: nomor unit. */
			return sprintf( __( 'Pinjaman %s dibatalkan.', 'pikat-pinjam-alat' ), Pinjaman\ambil( $id )->nomor );
		},
		alamat( 'pikat' ),
		alamat( 'pikat', array( 'tampil' => 'detail', 'id' => $id ) ),
		$isian
	);
}
