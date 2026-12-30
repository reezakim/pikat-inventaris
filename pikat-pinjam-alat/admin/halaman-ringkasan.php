<?php
/**
 * Ringkasan: keadaan sekarang, dan angka dalam rentang tanggal. Dipakai petugas dan
 * Penanggung jawab, jadi nama peminjam tidak pernah ditulis di berkas ini (L-15).
 */

namespace Pikat\Admin;

use Pikat\Gagal;
use Pikat\Laporan;
use Pikat\Status;
use Pikat\Teks;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

function tampilkan_ringkasan(): void {
	$mulai  = teks_alamat( 'mulai' );
	$sampai = teks_alamat( 'sampai' );
	$galat  = '';
	try {
		$rentang = Laporan\rentang( $mulai, $sampai );
		$mulai   = $rentang->mulai;
		$sampai  = $rentang->sampai;
	} catch ( Gagal $e ) {
		$rentang = null;
		$galat   = $e->getMessage();
	}
	buka_laporan( '' );
	echo '<h2>' . esc_html__( 'Ringkasan sekarang', 'pikat-pinjam-alat' ) . '</h2>';
	tampilkan_keadaan_sekarang( Laporan\sekarang() );

	echo '<h2 id="pikat-rentang">' . esc_html__( 'Menurut tanggal', 'pikat-pinjam-alat' ) . '</h2>';
	buka_form_cari( 'laporan', array(), 'pikat-rentang' );
	isian_rentang( $mulai, $sampai );
	echo '<button type="submit" class="pikat-tombol">' . esc_html__( 'Tampilkan', 'pikat-pinjam-alat' ) . '</button>';
	tutup_form();
	if ( $rentang ) {
		tampilkan_dalam_rentang( Laporan\dalam_rentang( $rentang ) );
	} else {
		kotak_pesan( 'error', $galat );
	}
	echo '</div>';
}

/** Tautannya hanya ke daftar yang boleh dibuka orangnya. */
function tampilkan_keadaan_sekarang( array $sekarang ): void {
	$petugas = current_user_can( 'pikat_kelola' );
	$daftar  = $petugas ? 'meja' : 'pantau';
	$tautan  = array( 'rusak' => alamat( 'kerusakan' ) );
	foreach ( array( 'dipinjam', 'terlambat', 'disiapkan', 'perlu_dicek', 'hilang' ) as $kode ) {
		$tautan[ $kode ] = alamat( $daftar, array( 'saring' => $kode ) );
	}
	if ( $petugas ) {
		$tautan['salah_tempat'] = alamat( 'meja', array( 'saring' => 'salah_tempat' ) );
	}
	echo '<ul class="pikat-angka-ringkas">';
	satu_angka( $sekarang['unit'], __( 'Unit aktif', 'pikat-pinjam-alat' ), alamat( $petugas ? 'barang' : 'pantau-barang' ) );
	foreach ( $sekarang['status'] as $kode => $jumlah ) {
		// Saringan Dipinjam juga memuat yang terlambat, jadi di sini dibedakan tulisannya.
		satu_angka( $jumlah, 'dipinjam' === $kode ? __( 'Dipinjam, belum terlambat', 'pikat-pinjam-alat' ) : Status\nama( $kode ), $jumlah ? $tautan[ $kode ] ?? '' : '' );
	}
	satu_angka( $sekarang['menipis'], __( 'Stok menipis', 'pikat-pinjam-alat' ), $petugas ? alamat( 'stok', array( 'saring' => 'menipis' ) ) : '' );
	satu_angka( $sekarang['kasus'], __( 'Laporan kerusakan terbuka', 'pikat-pinjam-alat' ), alamat( 'kerusakan' ) );
	echo '</ul>';
}

function satu_angka( int $jumlah, string $label, string $tautan = '' ): void {
	echo '<li><strong>' . esc_html( Teks\jumlah( $jumlah ) ) . '</strong> ';
	if ( '' === $tautan ) {
		echo '<span>' . esc_html( $label ) . '</span>';
	} else {
		printf( '<a href="%s">%s</a>', esc_url( $tautan ), esc_html( $label ) );
	}
	echo '</li>';
}

function tampilkan_dalam_rentang( array $hasil ): void {
	echo '<ul class="pikat-angka-ringkas">';
	satu_angka( $hasil['pinjaman'], __( 'Pinjaman diserahkan', 'pikat-pinjam-alat' ) );
	satu_angka( $hasil['kembali'], __( 'Sudah kembali', 'pikat-pinjam-alat' ) );
	satu_angka( $hasil['terlambat'], __( 'Terlambat, termasuk yang belum kembali', 'pikat-pinjam-alat' ) );
	satu_angka( $hasil['hilang'], __( 'Hilang', 'pikat-pinjam-alat' ) );
	satu_angka( $hasil['kasus_dibuka'], __( 'Kerusakan dilaporkan', 'pikat-pinjam-alat' ) );
	satu_angka( $hasil['kasus_ditutup'], __( 'Kerusakan selesai', 'pikat-pinjam-alat' ) );
	echo '</ul>';
	if ( $hasil['pinjaman'] ) {
		$judul = array(
			'hari'   => __( 'Pinjaman per hari', 'pikat-pinjam-alat' ),
			'minggu' => __( 'Pinjaman per minggu', 'pikat-pinjam-alat' ),
			'bulan'  => __( 'Pinjaman per bulan', 'pikat-pinjam-alat' ),
		)[ $hasil['satuan'] ];
		echo '<div class="pikat-sanding">';
		grafik_batang( __( 'Paling sering dipinjam', 'pikat-pinjam-alat' ), $hasil['per_jenis'] );
		grafik_batang( $judul, $hasil['per_waktu'] );
		echo '</div>';
	} else {
		echo '<p>' . esc_html__( 'Belum ada pinjaman yang diserahkan di rentang tanggal ini.', 'pikat-pinjam-alat' ) . '</p>';
	}
	if ( $hasil['stok_keluar'] ) {
		echo '<h3>' . esc_html__( 'Stok yang keluar', 'pikat-pinjam-alat' ) . '</h3><dl class="pikat-rincian">';
		foreach ( $hasil['stok_keluar'] as $stok ) {
			baris_rincian( $stok['nama'], Teks\jumlah( $stok['jumlah'], $stok['satuan'] ) );
		}
		echo '</dl>';
	}
}

/**
 * Tabel sungguhan yang selnya diberi batang, jadi angkanya tetap terbaca tanpa CSS dan
 * oleh pembaca layar.
 *
 * @param array<int, array{nama: string, jumlah: int}> $baris
 */
function grafik_batang( string $judul, array $baris ): void {
	$terbanyak = max( 1, ...array_column( $baris, 'jumlah' ) );
	echo '<table class="pikat-grafik"><caption>' . esc_html( $judul ) . '</caption><tbody>';
	foreach ( $baris as $satu ) {
		printf(
			'<tr><th scope="row">%s</th><td><span class="pikat-batang" style="width:%s%%"></span><span>%s</span></td></tr>',
			esc_html( $satu['nama'] ),
			// Titik, bukan koma, karena ini dibaca CSS.
			esc_attr( number_format( 80 * $satu['jumlah'] / $terbanyak, 1, '.', '' ) ),
			esc_html( Teks\jumlah( $satu['jumlah'] ) )
		);
	}
	echo '</tbody></table>';
}
