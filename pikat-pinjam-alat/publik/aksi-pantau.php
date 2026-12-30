<?php
/**
 * Penerima form yang boleh dipakai Penanggung jawab. Terpisah dari milik petugas, supaya
 * jelas hanya dua ini yang dijaga pikat_pantau: mencatat dan mengirim pesan (M-8).
 */

namespace Pikat\Publik;

use Pikat\Admin;
use Pikat\Kasus;
use Pikat\Peminjam;

defined( 'ABSPATH' ) || exit;

/** @return array<string, callable> Nama aksi => penangannya. */
function daftar_aksi_pantau(): array {
	return array(
		'pikat_catat_kasus' => __NAMESPACE__ . '\\tangani_catat_kasus',
		'pikat_pesan_kasus' => __NAMESPACE__ . '\\tangani_pesan_kasus',
	);
}

foreach ( daftar_aksi_pantau() as $nama_aksi => $penangan ) {
	add_action( 'admin_post_' . $nama_aksi, $penangan );
	add_action( 'admin_post_nopriv_' . $nama_aksi, 'Pikat\\Admin\\minta_masuk' );
}

function tangani_catat_kasus(): void {
	Admin\pastikan_boleh( 'pikat_catat_kasus', 'pikat_pantau' );
	$id      = Admin\kiriman_angka( 'id' );
	$isian   = array( 'catatan' => Admin\kiriman_paragraf( 'catatan' ) );
	$kembali = Admin\alamat_kasus( $id );

	Admin\selesaikan(
		'pikat_catat_kasus',
		static function () use ( $id, $isian ): string {
			Kasus\tambah_catatan( $id, $isian['catatan'] );
			return __( 'Catatan disimpan.', 'pikat-pinjam-alat' );
		},
		$kembali,
		$kembali,
		$isian
	);
}

function tangani_pesan_kasus(): void {
	Admin\pastikan_boleh( 'pikat_pesan_kasus', 'pikat_pantau' );
	$id      = Admin\kiriman_angka( 'id' );
	$isian   = array( 'pesan' => Admin\kiriman_paragraf( 'pesan' ) );
	$kembali = Admin\alamat_kasus( $id );

	Admin\selesaikan(
		'pikat_pesan_kasus',
		static function () use ( $id, $isian ): string|array {
			Kasus\kirim_pesan( $id, $isian['pesan'] );
			$kasus = Kasus\ambil( $id );
			if ( ! Admin\bisa_membaca_pesan( Peminjam\ambil( (int) $kasus->peminjam_id ) ) ) {
				/* translators: %s: nama peminjam. */
				return array( 'warning', sprintf( __( 'Pesan disimpan, tapi belum bisa dibaca %s. Hubungi langsung orangnya.', 'pikat-pinjam-alat' ), $kasus->peminjam_nama ) );
			}
			return __( 'Pesan disimpan dan tampil di Pinjaman saya milik peminjamnya.', 'pikat-pinjam-alat' );
		},
		$kembali,
		$kembali,
		$isian
	);
}
