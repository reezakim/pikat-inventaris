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
use Pikat\Pendaftaran;
use Pikat\Pengajuan;
use Pikat\Stok;
use Pikat\TambahWaktu;
use Pikat\Teks;

defined( 'ABSPATH' ) || exit;

/** @return array<string, callable> Nama aksi => penangannya. */
function daftar_aksi(): array {
	return array(
		'pikat_ajukan'             => __NAMESPACE__ . '\\tangani_ajukan',
		'pikat_batalkan_pengajuan' => __NAMESPACE__ . '\\tangani_batalkan_pengajuan',
		'pikat_minta_waktu'        => __NAMESPACE__ . '\\tangani_minta_waktu',
		'pikat_perbaiki_daftar'    => __NAMESPACE__ . '\\tangani_perbaiki_daftar',
	);
}

foreach ( daftar_aksi() as $pikat_aksi => $pikat_penangan ) {
	add_action( 'admin_post_' . $pikat_aksi, $pikat_penangan );
	add_action( 'admin_post_nopriv_' . $pikat_aksi, 'Pikat\\Admin\\minta_masuk' );
}

function peminjam_pengirim(): int {
	$orang = Akun\peminjam_sekarang();
	if ( ! $orang ) {
		$pendaftaran = Pendaftaran\milik_sekarang();
		if ( $pendaftaran ) {
			Gagal::lempar( sebab_belum_diterima( $pendaftaran )[0]['teks'] );
		}
		Gagal::lempar( __( 'Akunmu belum terhubung ke data peminjam. Hubungi petugas.', 'pikat-inventaris' ) );
	}
	return (int) $orang->id;
}

/** Kalimat di atas katalog. Bentuknya sama dengan Penahanan\sebab(), supaya tombol Pinjam ikut hilang. */
function sebab_belum_diterima( object $pendaftaran ): array {
	return array(
		array(
			'kode' => 'pendaftaran',
			'teks' => 'ditolak' === $pendaftaran->status
				? __( 'Pendaftaranmu ditolak petugas. Lihat alasannya di Pinjaman saya, lalu perbaiki datamu.', 'pikat-inventaris' )
				: __( 'Pendaftaranmu menunggu petugas. Kamu sudah bisa melihat barang, tapi belum bisa mengajukan.', 'pikat-inventaris' ),
		),
	);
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
	$mentah = Admin\kiriman_daftar( 'jumlah' );
	$jumlah = jumlah_per_jenis( $mentah );
	$isian  = array(
		'keperluan' => Admin\kiriman_teks( 'keperluan' ),
		'tenggat'   => Admin\kiriman_teks( 'tenggat' ),
	);

	Admin\selesaikan(
		'pikat_ajukan',
		static function () use ( $mentah, $jumlah, $isian ): string {
			foreach ( array_filter( $mentah, static fn( $n ) => is_string( $n ) && '' !== trim( $n ) ) as $teks ) {
				// Angka yang dibaca jumlah_per_jenis() sudah dibulatkan, jadi "1.5" harus ditolak dari teksnya.
				Stok\jumlah_sah( $teks, '', 0 );
			}
			Pengajuan\ajukan( peminjam_pengirim(), $isian + array( 'jumlah' => $jumlah ) );
			return __( 'Pengajuan terkirim. Tunggu keputusan petugas di sini.', 'pikat-inventaris' );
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
			return __( 'Pengajuan dibatalkan.', 'pikat-inventaris' );
		},
		$halaman,
		$halaman
	);
}

function tangani_minta_waktu(): void {
	Admin\pastikan_boleh( 'pikat_minta_waktu', 'pikat_ajukan' );
	$id    = Admin\kiriman_angka( 'id' );
	$isian = array(
		'tenggat' => Admin\kiriman_teks( 'tenggat' ),
		'alasan'  => Admin\kiriman_teks( 'alasan' ),
	);

	Admin\selesaikan(
		'pikat_minta_waktu',
		static function () use ( $id, $isian ): string {
			TambahWaktu\minta( $id, peminjam_pengirim(), $isian['tenggat'], $isian['alasan'] );
			return __( 'Permintaan terkirim. Tenggat lama tetap berlaku sampai petugas menyetujuinya.', 'pikat-inventaris' );
		},
		Admin\alamat( 'pinjaman-saya' ),
		Admin\alamat( 'pinjaman-saya', array( 'tampil' => 'tambah-waktu', 'id' => $id ) ),
		$isian
	);
}

/** @param bool $dengan_akun Form Daftar juga mengisi nama pengguna. Kata sandinya dibaca terpisah. */
function kiriman_data_diri( bool $dengan_akun = false ): array {
	$kiriman = Admin\kiriman_daftar( 'daftar' );
	$hasil   = array();
	foreach ( array( ...Pendaftaran\DATA_DIRI, ...( $dengan_akun ? array( 'username' ) : array() ) ) as $kunci ) {
		$hasil[ $kunci ] = Teks\bersihkan( $kiriman[ $kunci ] ?? '' );
	}
	return $hasil;
}

/** Yang diperbaiki selalu milik akun yang login. */
function tangani_perbaiki_daftar(): void {
	Admin\pastikan_boleh( 'pikat_perbaiki_daftar', 'pikat_ajukan' );
	$isian = array( 'daftar' => kiriman_data_diri() );

	Admin\selesaikan(
		'pikat_perbaiki_daftar',
		static function () use ( $isian ): string {
			Pendaftaran\perbaiki( get_current_user_id(), $isian['daftar'] );
			return __( 'Datamu terkirim lagi. Tunggu petugas memeriksanya.', 'pikat-inventaris' );
		},
		Admin\alamat( 'pinjaman-saya' ),
		Admin\alamat( 'pinjaman-saya', array( 'tampil' => 'perbaiki' ) ),
		$isian
	);
}

/** @param array<int, int> $pilihan ID jenis => jumlah. Dibawa lewat alamat, jadi jalan tanpa JavaScript. */
function alamat_katalog( array $pilihan, array $tambahan = array() ): string {
	return Admin\alamat( 'katalog', $tambahan + ( $pilihan ? array( 'pilih' => $pilihan ) : array() ) );
}
