<?php
/**
 * Penerima form milik peminjam. Sengaja terpisah dari milik petugas, supaya jelas
 * mana yang dijaga pikat_ajukan dan mana yang dijaga pikat_kelola.
 *
 * Orangnya selalu dari akun yang login. ID peminjam tidak pernah dibaca dari form.
 */

namespace Pikat\Publik;

use Pikat\Admin;
use Pikat\Akun;
use Pikat\Gagal;
use Pikat\Pengajuan;

defined( 'ABSPATH' ) || exit;

/** @return array<string, callable> Nama aksi => penangannya. */
function daftar_aksi(): array {
	return array(
		'pikat_ajukan'             => __NAMESPACE__ . '\\tangani_ajukan',
		'pikat_batalkan_pengajuan' => __NAMESPACE__ . '\\tangani_batalkan_pengajuan',
	);
}

foreach ( daftar_aksi() as $nama_aksi => $penangan ) {
	add_action( 'admin_post_' . $nama_aksi, $penangan );
	add_action( 'admin_post_nopriv_' . $nama_aksi, 'Pikat\\Admin\\minta_masuk' );
}

function peminjam_pengirim(): int {
	$orang = Akun\peminjam_sekarang();
	if ( ! $orang ) {
		throw new Gagal( __( 'Akunmu belum terhubung ke data peminjam. Hubungi petugas.', 'pikat-pinjam-alat' ) );
	}
	return (int) $orang->id;
}

/** @return array<int, int> ID jenis => jumlah, dari isian bertingkat di form atau alamat. */
function jumlah_per_jenis( mixed $kiriman ): array {
	$hasil = array();
	foreach ( is_array( $kiriman ) ? $kiriman : array() as $id => $jumlah ) {
		if ( is_int( $id ) && $id > 0 && Admin\angka( $jumlah ) > 0 ) {
			$hasil[ $id ] = Admin\angka( $jumlah );
		}
	}
	return $hasil;
}

function tangani_ajukan(): void {
	Admin\pastikan_boleh( 'pikat_ajukan', 'pikat_ajukan' );
	$jumlah = jumlah_per_jenis( Admin\kiriman_daftar( 'jumlah' ) );
	$isian  = array(
		'keperluan' => Admin\kiriman_teks( 'keperluan' ),
		'tenggat'   => Admin\kiriman_teks( 'tenggat' ),
	);

	Admin\selesaikan(
		'pikat_ajukan',
		static function () use ( $jumlah, $isian ): string {
			Pengajuan\ajukan( peminjam_pengirim(), $isian + array( 'jumlah' => $jumlah ) );
			return __( 'Pengajuan terkirim. Tunggu keputusan petugas di sini.', 'pikat-pinjam-alat' );
		},
		Admin\alamat( 'pinjaman-saya' ),
		alamat_katalog( $jumlah, array( 'tampil' => 'ajukan' ) ),
		$isian
	);
}

function tangani_batalkan_pengajuan(): void {
	Admin\pastikan_boleh( 'pikat_batalkan_pengajuan', 'pikat_ajukan' );
	$id      = Admin\kiriman_angka( 'id' );
	$halaman = Admin\alamat( 'pinjaman-saya' );

	Admin\selesaikan(
		'pikat_batalkan_pengajuan',
		static function () use ( $id ): string {
			Pengajuan\batalkan( $id, peminjam_pengirim() );
			return __( 'Pengajuan dibatalkan.', 'pikat-pinjam-alat' );
		},
		$halaman,
		$halaman
	);
}

/** @param array<int, int> $pilihan ID jenis => jumlah. Dibawa lewat alamat, jadi jalan tanpa JavaScript. */
function alamat_katalog( array $pilihan, array $tambahan = array() ): string {
	return Admin\alamat( 'katalog', $tambahan + ( $pilihan ? array( 'pilih' => $pilihan ) : array() ) );
}
