<?php
/**
 * Halaman Log: siapa, kapan, dan apa (L-7). Hanya untuk petugas, dan hanya bisa dibaca.
 */

namespace Pikat\Admin;

use Pikat\Gagal;
use Pikat\Log;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

function tampilkan_log(): void {
	$isian = array();
	foreach ( array( 'petugas', 'aksi', 'mulai', 'sampai' ) as $kunci ) {
		$isian[ $kunci ] = teks_alamat( $kunci );
	}
	$pelaku = Log\semua_pelaku();
	cache_users( array_filter( $pelaku ) );
	buka_laporan( 'log' );
	echo '<h2>' . esc_html__( 'Log', 'pikat-pinjam-alat' ) . '</h2>';
	tampilkan_saringan_log( $isian, $pelaku );
	try {
		$saringan = Log\saringan( ...array_values( $isian ) );
	} catch ( Gagal $e ) {
		kotak_pesan( 'error', $e->getMessage() );
		echo '</div>';
		return;
	}
	$semua   = (int) max( 1, ceil( Log\jumlah( $saringan ) / Log\PER_HALAMAN ) );
	$halaman = min( $semua, max( 1, angka_alamat( 'hal' ) ) );
	$baris   = Log\daftar( $saringan, $halaman );
	if ( ! $baris ) {
		daftar_kosong( __( 'Tidak ada yang cocok.', 'pikat-pinjam-alat' ), alamat( 'laporan', array( 'tampil' => 'log' ) ), __( 'Tampilkan semua', 'pikat-pinjam-alat' ) );
		echo '</div>';
		return;
	}
	$sasaran = Log\sasaran( $baris );
	echo '<ul class="pikat-daftar">';
	foreach ( $baris as $satu ) {
		tampilkan_baris_log( $satu, $sasaran[ $satu->objek . '-' . $satu->objek_id ] ?? null );
	}
	echo '</ul>';
	$dipakai = array_map( 'rawurlencode', array_filter( $isian, static fn( $t ) => '' !== $t ) );
	tampilkan_pindah_halaman( $halaman, $semua, static fn( int $hal ): string => alamat( 'laporan', array( 'tampil' => 'log', 'hal' => $hal ) + $dipakai ) );
	echo '</div>';
}

/** Yang ditawarkan hanya petugas dan Penanggung jawab. Peminjam tidak perlu ditelusuri satu per satu. */
function tampilkan_saringan_log( array $isian, array $pelaku ): void {
	$pilihan = array();
	foreach ( $pelaku as $user_id ) {
		if ( 0 === $user_id || user_can( $user_id, 'pikat_pantau' ) ) {
			$pilihan[ $user_id ] = Log\nama_pelaku( $user_id );
		}
	}
	$aksi = Log\daftar_nama();
	asort( $aksi );
	buka_form_cari( 'laporan', array( 'tampil' => 'log' ), 'pikat-rentang' );
	pilihan_log( 'petugas', __( 'Petugas', 'pikat-pinjam-alat' ), __( 'Semua', 'pikat-pinjam-alat' ), $pilihan, $isian['petugas'] );
	pilihan_log( 'aksi', __( 'Yang dilakukan', 'pikat-pinjam-alat' ), __( 'Semua', 'pikat-pinjam-alat' ), $aksi, $isian['aksi'] );
	isian_rentang( $isian['mulai'], $isian['sampai'] );
	echo '<button type="submit" class="pikat-tombol">' . esc_html__( 'Saring', 'pikat-pinjam-alat' ) . '</button>';
	tutup_form();
}

function pilihan_log( string $nama, string $label, string $kosong, array $pilihan, string $terpilih ): void {
	printf( '<label class="pikat-isi">%s<select name="%s"><option value="">%s</option>', esc_html( $label ), esc_attr( $nama ), esc_html( $kosong ) );
	foreach ( $pilihan as $kode => $teks ) {
		printf( '<option value="%s"%s>%s</option>', esc_attr( (string) $kode ), selected( (string) $kode, $terpilih, false ), esc_html( $teks ) );
	}
	echo '</select></label>';
}

/** @param array|null $sasaran Dari Log\sasaran(). Kosong kalau aksinya tidak menyebut satu data. */
function tampilkan_baris_log( object $baris, ?array $sasaran ): void {
	$rincian = Log\rincian( $baris );
	echo '<li class="pikat-baris pikat-polos"><div><p><strong>' . esc_html( Log\nama_aksi( $baris->aksi ) ) . '</strong></p>';
	if ( $sasaran || '' !== $rincian ) {
		echo '<p>';
		if ( $sasaran ) {
			$tautan = $sasaran['ada'] ? tautan_sasaran( $baris->objek, $sasaran['id'] ) : '';
			echo '' === $tautan ? esc_html( $sasaran['teks'] ) : '<a href="' . esc_url( $tautan ) . '">' . esc_html( $sasaran['teks'] ) . '</a>';
		}
		echo '' === $rincian ? '' : esc_html( ( $sasaran ? ': ' : '' ) . $rincian );
		echo '</p>';
	}
	/* translators: 1: waktu, 2: nama petugas. */
	echo '<p class="pikat-redup">' . esc_html( sprintf( __( '%1$s oleh %2$s', 'pikat-pinjam-alat' ), Waktu\tampil_lengkap( $baris->dibuat_pada ), Log\nama_pelaku( (int) $baris->user_id ) ) ) . '</p></div></li>';
}

function tautan_sasaran( string $objek, int $id ): string {
	return match ( $objek ) {
		'unit'                     => alamat( 'barang', array( 'tampil' => 'lihat', 'id' => $id ) ),
		'jenis'                    => alamat_jenis( $id ),
		'kategori'                 => alamat( 'barang', array( 'tampil' => 'kategori', 'id' => $id ) ),
		'tempat'                   => alamat( 'tempat', array( 'id' => $id ) ),
		'peminjam', 'sanksi'       => alamat( 'peminjam', array( 'tampil' => 'lihat', 'id' => $id ) ),
		'pinjaman', 'tambah_waktu' => alamat( 'meja', array( 'tampil' => 'detail', 'id' => $id ) ),
		'pengajuan'                => alamat( 'meja', array( 'tampil' => 'pengajuan', 'id' => $id ) ),
		'stok'                     => alamat_stok( $id ),
		'kasus'                    => alamat_kasus( $id ),
		default                    => '',
	};
}
