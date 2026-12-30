<?php
/**
 * Paket G: halaman Log. Datanya karangan.
 */

namespace Pikat\Tes;

use Pikat\Database;
use Pikat\Ekspor;
use Pikat\Kasus;
use Pikat\Kategori;
use Pikat\Log;
use Pikat\Publik;
use Pikat\Stok;

defined( 'ABSPATH' ) || exit;

function log_buka( array $alamat = array() ): string {
	return petugas_buka( $alamat + array( 'bagian' => 'laporan', 'tampil' => 'log' ) );
}

function catat_tes( string $aksi, string $objek, int $id, int $user_id, string $kapan = '2026-12-10 03:00:00' ): int {
	return Database\sisip( 'log', array( 'user_id' => $user_id, 'aksi' => $aksi, 'objek' => $objek, 'objek_id' => $id, 'dibuat_pada' => $kapan ) );
}

/**
 * Semua kemungkinan argumen pertama catat() di kode plugin. Yang disambung dengan variabel
 * dikembalikan dengan * di ujungnya.
 *
 * @return string[]
 */
function aksi_di_kode(): array {
	$hasil  = array();
	$folder = dirname( PIKAT_FILE );
	foreach ( array_merge( ...array_map( 'glob', array( "$folder/includes/*.php", "$folder/admin/*.php", "$folder/publik/*.php" ) ) ) as $berkas ) {
		$token = array_values( array_filter( token_get_all( file_get_contents( $berkas ) ), fn( $t ) => ! is_array( $t ) || ! in_array( $t[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) );
		foreach ( $token as $i => $satu ) {
			if ( ! is_array( $satu ) || ! preg_match( '/(^|\\\\)catat$/', $satu[1] ) || '(' !== $token[ $i + 1 ] || ( is_array( $token[ $i - 1 ] ) && T_FUNCTION === $token[ $i - 1 ][0] ) ) {
				continue;
			}
			$teks = array();
			for ( $j = $i + 2; ',' !== $token[ $j ]; $j++ ) {
				if ( is_array( $token[ $j ] ) && T_CONSTANT_ENCAPSED_STRING === $token[ $j ][0] ) {
					$teks[] = trim( $token[ $j ][1], '\'"' ) . ( '.' === $token[ $j + 1 ] ? '*' : '' );
				}
			}
			sama( true, (bool) $teks, 'nama aksi tidak terbaca di ' . basename( $berkas ) . ':' . $satu[2] );
			$hasil = array_merge( $hasil, $teks );
		}
	}
	return array_values( array_unique( $hasil ) );
}

tes( 'Setiap aksi di kode punya nama yang bisa dibaca, termasuk yang disambung', function () {
	$sambungan = array( 'stok_*' => array( 'stok_masuk', 'stok_keluar', 'stok_koreksi' ), 'ekspor_*' => array_map( fn( $j ) => 'ekspor_' . $j, Ekspor\HANYA_PETUGAS ) );
	$kode      = array();
	foreach ( aksi_di_kode() as $aksi ) {
		sama( true, ! str_ends_with( $aksi, '*' ) || isset( $sambungan[ $aksi ] ), "sambungan $aksi belum dikenal tes ini" );
		array_push( $kode, ...( $sambungan[ $aksi ] ?? array( $aksi ) ) );
	}
	sama( true, count( $kode ) > 45 );
	sama( array(), array_values( array_diff( $kode, array_keys( Log\daftar_nama() ) ) ), 'belum punya nama' );
	sama( array(), array_values( array_diff( array_keys( Log\daftar_nama() ), $kode ) ), 'nama untuk aksi yang tidak ada' );
	sama( 'Menerima kembali', Log\nama_aksi( 'terima' ) );
	sama( 'aksi_masa_depan', Log\nama_aksi( 'aksi_masa_depan' ) );
} );

tes( 'Log menampilkan nomor unit dan nama barang dengan tautan, tanpa nama orangnya', function () {
	pinjam( unit_baru( 'RTR-01' ), array( 'peminjam' => isian_peminjam( array( 'nama' => 'Contoh Rahasia', 'identitas' => 'RHS-1' ) ) ) );
	Kasus\buka( unit_baru( 'RTR-02' ), RUSAK );
	list( , $stok ) = kabel( 30, 'Kabel <b>' );
	Stok\keluar( $stok, 5, 'Lab' );
	$kategori = Kategori\simpan( 0, 'Sementara', 'archive' );
	Kategori\hapus( $kategori );
	$html = log_buka();
	periksa_markup( 'log', $html );
	memuat( $html, array( 'Menyerahkan', 'Pinjaman RTR-01', 'Kerusakan RTR-02', 'Kabel &lt;b&gt; di Jurusan', 'Data peminjam 1', 'Kategori 1 (sudah dihapus)', '-5, sisa 25', 'tampil=detail&#038;id=1' ), array( 'Contoh Rahasia', 'RHS-1', 'Kabel <b>', 'tampil=kategori' ) );
	sama( 0, preg_match( '/<form method="post"/', $html ), 'hanya bisa dibaca' );
} );

tes( 'Pelaku: petugas dengan namanya, sistem, akun yang dihapus, dan peminjam tanpa nama', function () {
	dengan_akun( function () {
		$satu  = wp_insert_user( array( 'user_login' => 'p1', 'user_pass' => 'x', 'display_name' => 'Petugas Contoh', 'role' => 'pikat_petugas' ) );
		$orang = wp_insert_user( array( 'user_login' => 'o1', 'user_pass' => 'x', 'display_name' => 'Peminjam Rahasia', 'role' => 'pikat_peminjam' ) );
		$ada   = unit_baru();
		foreach ( array( $satu, 0, 987654, $orang ) as $user_id ) {
			catat_tes( 'aksi_baru', 'unit', $ada, $user_id );
		}
		$html = isi_halaman( fn() => \Pikat\Admin\tampilkan_log() );
		memuat( $html, array( 'Petugas Contoh', 'Sistem', 'Akun yang sudah dihapus', 'aksi_baru', "Peminjam (akun $orang)" ), array( 'Peminjam Rahasia' ) );
	} );
} );

tes( 'Saringan petugas, aksi, dan tanggal menurut jam situs', function () {
	$unit = unit_baru();
	$GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( 'DELETE FROM %i', Database\tabel( 'log' ) ) );
	catat_tes( 'ubah', 'unit', $unit, 0, utc_dari( '2026-12-09T23:30' ) );
	catat_tes( 'ubah', 'unit', $unit, 0, utc_dari( '2026-12-10T00:30' ) );
	catat_tes( 'periksa', 'unit', $unit, 0, utc_dari( '2026-12-10T23:30' ) );
	catat_tes( 'ubah', 'unit', $unit, 987654, utc_dari( '2026-12-11T00:30' ) );
	$jumlah = fn( string $petugas, string $aksi, string $mulai, string $sampai ) => Log\jumlah( Log\saringan( $petugas, $aksi, $mulai, $sampai ) );
	sama( array( 4, 3, 1, 2, 3, 1, 1 ), array( $jumlah( '', '', '', '' ), $jumlah( '0', '', '', '' ), $jumlah( '987654', '', '', '' ), $jumlah( '', '', '2026-12-10', '2026-12-10' ), $jumlah( '', 'ubah', '', '' ), $jumlah( '', '', '', '2026-12-09' ), $jumlah( '0', 'ubah', '2026-12-10', '' ) ) );
	memuat( log_buka( array( 'mulai' => '2026-12-11', 'sampai' => '2026-12-10' ) ), array( 'terbalik' ), array( 'pikat-daftar' ) );
	$html = log_buka( array( 'aksi' => 'periksa' ) );
	sama( 1, substr_count( $html, 'class="pikat-baris' ) );
	memuat( log_buka( array( 'aksi' => 'terima' ) ), array( 'Tidak ada yang cocok' ) );
} );

tes( 'Lima puluh baris per halaman, terbaru dulu, dan jumlah kuerinya tidak ikut bertambah', function () {
	global $wpdb;
	foreach ( range( 1, 6 ) as $i ) {
		unit_baru( "U-$i" );
	}
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', Database\tabel( 'log' ) ) );
	catat_tes( 'ubah', 'unit', 1, 0 );
	$buka = static function () use ( $wpdb ): int {
		$awal = $wpdb->num_queries;
		Log\sasaran( Log\daftar( Log\saringan( '', '', '', '' ), 1 ) );
		return $wpdb->num_queries - $awal;
	};
	$sedikit = $buka();
	foreach ( range( 1, 60 ) as $i ) {
		catat_tes( 'ubah', 'unit', $i % 6 + 1, 0 );
	}
	sama( $sedikit, $buka() );
	$satu = log_buka( array( 'aksi' => 'ubah' ) );
	$dua  = log_buka( array( 'aksi' => 'ubah', 'hal' => '2' ) );
	sama( array( 50, 11 ), array( substr_count( $satu, 'class="pikat-baris' ), substr_count( $dua, 'class="pikat-baris' ) ) );
	memuat( $satu, array( 'Halaman 1 dari 2', 'aksi=ubah', 'hal=2' ) );
	$semua = Log\daftar( Log\saringan( '', '', '', '' ), 1 );
	sama( true, (int) $semua[0]->id > (int) $semua[49]->id );
} );

tes( 'Log ditolak untuk selain petugas', function () {
	unit_baru( 'RTR-01' );
	foreach ( array( '', 'subscriber', 'pikat_peminjam', 'pikat_penanggung_jawab' ) as $role ) {
		memuat( sebagai( $role, fn() => buka_situs( array( 'bagian' => 'laporan', 'tampil' => 'log' ) ) ), array(), array( 'RTR-01', 'Menambah' ) );
	}
	memuat( pj_buka( array( 'bagian' => 'laporan' ) ), array( 'tampil=cetak' ), array( 'tampil=log', 'tampil=impor' ) );
	memuat( petugas_buka( array( 'bagian' => 'laporan' ) ), array( 'tampil=log' ) );
} );

tes( 'Tampilan khusus petugas ditolak sejak kepalanya, jadi statusnya 403 dan bukan 200', function () {
	$khusus = array(
		'laporan'   => array( 'impor', 'pratinjau', 'log' ),
		'kerusakan' => array( 'lapor', 'diperbaiki', 'tidak-diperbaiki', 'hapus-foto' ),
	);
	// Dibaca kirim_kepala() untuk menentukan statusnya.
	$keadaan = static function ( string $role, string $bagian, string $tampil ): string {
		$semula = $_GET;
		$_GET   = array( 'bagian' => $bagian, 'tampil' => $tampil );
		try {
			return sebagai( $role, static fn() => Publik\keadaan( $bagian ) );
		} finally {
			$_GET = $semula;
		}
	};
	foreach ( $khusus as $bagian => $semua ) {
		foreach ( $semua as $tampil ) {
			sama( 'ditolak', $keadaan( 'pikat_penanggung_jawab', $bagian, $tampil ), "$bagian $tampil" );
			sama( 'boleh', $keadaan( 'pikat_petugas', $bagian, $tampil ), "$bagian $tampil untuk petugas" );
		}
	}
	sama( 'boleh', $keadaan( 'pikat_penanggung_jawab', 'laporan', 'cetak' ) );
	sama( 'boleh', $keadaan( 'pikat_penanggung_jawab', 'kerusakan', 'lihat' ) );
} );
