<?php
/**
 * Penerima form yang boleh dipakai Penanggung jawab. Terpisah dari milik petugas, supaya
 * jelas hanya tiga ini yang dijaga pikat_pantau: mencatat, mengirim pesan (M-8), dan
 * mengekspor unit atau stok (L-14).
 */

namespace Pikat\Publik;

use Pikat\Admin;
use Pikat\Ekspor;
use Pikat\Gagal;
use Pikat\Kasus;
use Pikat\Peminjam;

defined( 'ABSPATH' ) || exit;

/** @return array<string, callable> Nama aksi => penangannya. */
function daftar_aksi_pantau(): array {
	return array(
		'pikat_catat_kasus' => __NAMESPACE__ . '\\tangani_catat_kasus',
		'pikat_pesan_kasus' => __NAMESPACE__ . '\\tangani_pesan_kasus',
		'pikat_ekspor'      => __NAMESPACE__ . '\\tangani_ekspor',
	);
}

foreach ( daftar_aksi_pantau() as $pikat_aksi => $pikat_penangan ) {
	add_action( 'admin_post_' . $pikat_aksi, $pikat_penangan );
	add_action( 'admin_post_nopriv_' . $pikat_aksi, 'Pikat\\Admin\\minta_masuk' );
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
			return __( 'Catatan disimpan.', 'pikat-inventaris' );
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
				return array( 'warning', sprintf( __( 'Pesan disimpan, tapi belum bisa dibaca %s. Hubungi langsung orangnya.', 'pikat-inventaris' ), $kasus->peminjam_nama ) );
			}
			return __( 'Pesan disimpan dan tampil di Pinjaman saya milik peminjamnya.', 'pikat-inventaris' );
		},
		$kembali,
		$kembali,
		$isian
	);
}

/** Berhasil berarti berkasnya langsung terkirim, jadi tidak ada halaman yang dialihkan. */
function tangani_ekspor(): void {
	Admin\pastikan_akses( 'pikat_pantau' );
	$jenis = Admin\kiriman_teks( 'isi' );
	// Izinnya tergantung isi berkasnya, jadi dicek sebelum apa pun dibaca dari database.
	if ( in_array( $jenis, Ekspor\HANYA_PETUGAS, true ) ) {
		Admin\pastikan_akses( 'pikat_kelola' );
	}
	check_admin_referer( 'pikat_ekspor' );
	$isian = array(
		'isi'     => $jenis,
		'pemisah' => Admin\kiriman_teks( 'pemisah' ),
		'mulai'   => Admin\kiriman_teks( 'mulai' ),
		'sampai'  => Admin\kiriman_teks( 'sampai' ),
	);
	try {
		Ekspor\pastikan_pilihan( $jenis, $isian['pemisah'] );
		$berkas = Ekspor\buat( $jenis, Ekspor\PEMISAH[ $isian['pemisah'] ], current_user_can( 'pikat_kelola' ), $isian['mulai'], $isian['sampai'] );
	} catch ( Gagal $e ) {
		Admin\titip_pesan( 'error', $e->getMessage(), 'pikat_ekspor', $isian );
		wp_safe_redirect( Admin\alamat( 'laporan', array( 'tampil' => 'ekspor' ) ) );
		exit;
	}
	Admin\kirim_berkas(
		200,
		$berkas['isi'],
		array(
			'Content-Type'        => 'text/csv; charset=utf-8',
			'Content-Disposition' => 'attachment; filename="' . $berkas['nama'] . '"',
		)
	);
}
