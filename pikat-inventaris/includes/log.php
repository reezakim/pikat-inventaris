<?php
/**
 * Membaca log (U-1, L-7). Menulisnya lewat Database\catat(). Nama peminjam tidak pernah
 * diambil di sini, cukup nomor datanya.
 */

namespace Pikat\Log;

use Pikat\Database;
use Pikat\Teks;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

const PER_HALAMAN = 50;

/** @return array<string, string> Aksi => nama yang bisa dibaca. Tes memastikan tidak ada yang tertinggal. */
function daftar_nama(): array {
	return array(
		'serahkan'              => __( 'Menyerahkan', 'pikat-inventaris' ),
		'terima'                => __( 'Menerima kembali', 'pikat-inventaris' ),
		'terima_susulan'        => __( 'Menerima kelengkapan susulan', 'pikat-inventaris' ),
		'tutup_kelengkapan'     => __( 'Menutup kelengkapan yang belum kembali', 'pikat-inventaris' ),
		'periksa'               => __( 'Memeriksa unit', 'pikat-inventaris' ),
		'ubah_tenggat'          => __( 'Mengubah tenggat', 'pikat-inventaris' ),
		'tindak_lanjut'         => __( 'Mencatat tindak lanjut', 'pikat-inventaris' ),
		'nyatakan_hilang'       => __( 'Menyatakan hilang', 'pikat-inventaris' ),
		'batalkan'              => __( 'Membatalkan', 'pikat-inventaris' ),
		'lepas'                 => __( 'Melepas yang sudah disiapkan', 'pikat-inventaris' ),
		'hubungkan_peminjam'    => __( 'Menghubungkan pinjaman ke data peminjam', 'pikat-inventaris' ),
		'ajukan'                => __( 'Mengajukan', 'pikat-inventaris' ),
		'setujui'               => __( 'Menyetujui pengajuan', 'pikat-inventaris' ),
		'tolak'                 => __( 'Menolak pengajuan', 'pikat-inventaris' ),
		'minta_waktu'           => __( 'Meminta tambah waktu', 'pikat-inventaris' ),
		'setujui_waktu'         => __( 'Menyetujui tambah waktu', 'pikat-inventaris' ),
		'tolak_waktu'           => __( 'Menolak tambah waktu', 'pikat-inventaris' ),
		'gugur_waktu'           => __( 'Permintaan tambah waktu gugur', 'pikat-inventaris' ),
		'beri_sanksi'           => __( 'Memberi sanksi', 'pikat-inventaris' ),
		'cabut_sanksi'          => __( 'Mencabut sanksi', 'pikat-inventaris' ),
		'lepas_penahanan'       => __( 'Melepas penahanan', 'pikat-inventaris' ),
		'tambah'                => __( 'Menambah', 'pikat-inventaris' ),
		'ubah'                  => __( 'Mengubah', 'pikat-inventaris' ),
		'hapus'                 => __( 'Menghapus', 'pikat-inventaris' ),
		'arsipkan'              => __( 'Mengarsipkan', 'pikat-inventaris' ),
		'pulihkan'              => __( 'Mengembalikan dari arsip', 'pikat-inventaris' ),
		'sudah_pulang'          => __( 'Memulangkan unit ke tempat asalnya', 'pikat-inventaris' ),
		'kelompokkan_unit'      => __( 'Mengelompokkan unit lama ke jenisnya', 'pikat-inventaris' ),
		'stok_masuk'            => __( 'Menambah stok', 'pikat-inventaris' ),
		'stok_keluar'           => __( 'Mengeluarkan stok', 'pikat-inventaris' ),
		'stok_koreksi'          => __( 'Mengoreksi stok', 'pikat-inventaris' ),
		'ubah_batas_stok'       => __( 'Mengubah batas menipis', 'pikat-inventaris' ),
		'buka_kasus'            => __( 'Melaporkan kerusakan', 'pikat-inventaris' ),
		'kasus_dari_unit_rusak' => __( 'Membuatkan laporan untuk unit yang sudah rusak', 'pikat-inventaris' ),
		'catat_kasus'           => __( 'Menambah catatan kerusakan', 'pikat-inventaris' ),
		'pesan_kasus'           => __( 'Mengirim pesan kerusakan ke peminjam', 'pikat-inventaris' ),
		'tambah_foto_kasus'     => __( 'Menambah foto kerusakan', 'pikat-inventaris' ),
		'hapus_foto_kasus'      => __( 'Menghapus foto kerusakan', 'pikat-inventaris' ),
		'tutup_kasus'           => __( 'Menutup laporan kerusakan', 'pikat-inventaris' ),
		'daftar'                => __( 'Mendaftar', 'pikat-inventaris' ),
		'perbaiki_daftar'       => __( 'Memperbaiki pendaftaran', 'pikat-inventaris' ),
		'terima_daftar'         => __( 'Menerima pendaftaran', 'pikat-inventaris' ),
		'tolak_daftar'          => __( 'Menolak pendaftaran', 'pikat-inventaris' ),
		'hapus_daftar'          => __( 'Menghapus pendaftaran', 'pikat-inventaris' ),
		'ganti_kode_daftar'     => __( 'Mengganti kode pendaftaran', 'pikat-inventaris' ),
		'buat_akun'             => __( 'Membuat akun', 'pikat-inventaris' ),
		'hubungkan_akun'        => __( 'Menghubungkan akun', 'pikat-inventaris' ),
		'sandi_baru'            => __( 'Membuat kata sandi baru', 'pikat-inventaris' ),
		'impor'                 => __( 'Mengimpor', 'pikat-inventaris' ),
		'ekspor_peminjam'       => __( 'Mengekspor data peminjam', 'pikat-inventaris' ),
		'ekspor_pinjaman'       => __( 'Mengekspor data pinjaman', 'pikat-inventaris' ),
		'ubah_pengaturan'       => __( 'Mengubah pengaturan', 'pikat-inventaris' ),
		'ubah_hapus_data'       => __( 'Mengubah pilihan hapus data', 'pikat-inventaris' ),
		'ubah_kop'              => __( 'Mengubah kop dan penanda tangan', 'pikat-inventaris' ),
		'email_gagal'           => __( 'Email gagal dikirim', 'pikat-inventaris' ),
	);
}

/** Yang tidak dikenal tetap tampil dengan kodenya, supaya tidak ada catatan yang seolah hilang. */
function nama_aksi( string $aksi ): string {
	return daftar_nama()[ $aksi ] ?? $aksi;
}

/**
 * @param string $petugas ID akun. "0" berarti dikerjakan sistem, kosong berarti semuanya.
 * @return array{syarat: string, nilai: array} Potongan WHERE dan isinya untuk prepare().
 */
function saringan( string $petugas, string $aksi, string $mulai, string $sampai ): array {
	$syarat = array( '1 = 1' );
	$nilai  = array();
	if ( '' !== $petugas ) {
		$syarat[] = 'user_id = %d';
		$nilai[]  = absint( $petugas );
	}
	if ( '' !== $aksi ) {
		$syarat[] = 'aksi = %s';
		$nilai[]  = $aksi;
	}
	if ( '' !== $mulai || '' !== $sampai ) {
		// Tanpa tanggal mulai berarti sejak awal, bukan 30 hari terakhir seperti di Ringkasan.
		$rentang  = Waktu\rentang( '' === $mulai ? '2000-01-01' : $mulai, $sampai );
		$syarat[] = 'dibuat_pada >= %s AND dibuat_pada < %s';
		array_push( $nilai, $rentang->dari, $rentang->sebelum );
	}
	return array( 'syarat' => implode( ' AND ', $syarat ), 'nilai' => $nilai );
}

/** Terbaru dulu. */
function daftar( array $saringan, int $halaman ): array {
	global $wpdb;
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- syaratnya disusun saringan() dari teks tetap.
	return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE {$saringan['syarat']} ORDER BY id DESC LIMIT %d OFFSET %d", Database\tabel( 'log' ), ...$saringan['nilai'], ...array( PER_HALAMAN, ( max( 1, $halaman ) - 1 ) * PER_HALAMAN ) ) );
}

function jumlah( array $saringan ): int {
	global $wpdb;
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- syaratnya disusun saringan() dari teks tetap.
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$saringan['syarat']}", Database\tabel( 'log' ), ...$saringan['nilai'] ) );
}

/** @return int[] Semua akun yang pernah tercatat. */
function semua_pelaku(): array {
	global $wpdb;
	return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT user_id FROM %i ORDER BY user_id', Database\tabel( 'log' ) ) ) );
}

/** Pengajuan dan pendaftaran dikirim peminjam sendiri, dan namanya tidak ditulis di sini. */
function nama_pelaku( int $user_id ): string {
	if ( 0 === $user_id ) {
		return __( 'Sistem', 'pikat-inventaris' );
	}
	$akun = get_userdata( $user_id );
	if ( ! $akun ) {
		return __( 'Akun yang sudah dihapus', 'pikat-inventaris' );
	}
	/* translators: %d: ID akun. */
	return user_can( $akun, 'pikat_pantau' ) ? $akun->display_name : sprintf( __( 'Peminjam (akun %d)', 'pikat-inventaris' ), $user_id );
}

/**
 * Nama sasaran semua baris, satu kueri per jenis objek.
 *
 * @param object[] $baris
 * @return array<string, array{teks: string, ada: bool, id: int}> "objek-id" => tulisannya, apakah
 *         masih ada, dan ID untuk tautannya, yang untuk tambah waktu dan sanksi bukan ID-nya sendiri.
 */
function sasaran( array $baris ): array {
	$diminta = array();
	foreach ( $baris as $satu ) {
		if ( (int) $satu->objek_id ) {
			$diminta[ $satu->objek ][ (int) $satu->objek_id ] = (int) $satu->objek_id;
		}
	}
	$kueri = array(
		'unit'         => array( 'SELECT id, nomor AS nama, id AS tujuan FROM %i WHERE id', array( 'unit' ) ),
		'jenis'        => array( 'SELECT id, nama, id AS tujuan FROM %i WHERE id', array( 'jenis' ) ),
		'kategori'     => array( 'SELECT id, nama, id AS tujuan FROM %i WHERE id', array( 'kategori' ) ),
		'tempat'       => array( 'SELECT id, nama, id AS tujuan FROM %i WHERE id', array( 'tempat' ) ),
		'pinjaman'     => array( 'SELECT p.id, u.nomor AS nama, p.id AS tujuan FROM %i p JOIN %i u ON u.id = p.unit_id WHERE p.id', array( 'pinjaman', 'unit' ) ),
		'tambah_waktu' => array( 'SELECT t.id, u.nomor AS nama, p.id AS tujuan FROM %i t JOIN %i p ON p.id = t.pinjaman_id JOIN %i u ON u.id = p.unit_id WHERE t.id', array( 'tambah_waktu', 'pinjaman', 'unit' ) ),
		'kasus'        => array( 'SELECT k.id, u.nomor AS nama, k.id AS tujuan FROM %i k JOIN %i u ON u.id = k.unit_id WHERE k.id', array( 'kasus', 'unit' ) ),
		'stok'         => array( "SELECT s.id, CONCAT( j.nama, ' di ', t.nama ) AS nama, s.id AS tujuan FROM %i s JOIN %i j ON j.id = s.jenis_id JOIN %i t ON t.id = s.tempat_id WHERE s.id", array( 'stok', 'jenis', 'tempat' ) ),
		'sanksi'       => array( 'SELECT id, peminjam_id AS nama, peminjam_id AS tujuan FROM %i WHERE id', array( 'sanksi' ) ),
	);
	$hasil = array();
	foreach ( $diminta as $objek => $id ) {
		$ada = isset( $kueri[ $objek ] ) ? ambil_nama( $kueri[ $objek ], $id ) : array();
		foreach ( $id as $satu ) {
			$hasil[ "$objek-$satu" ] = array(
				'teks' => tulis_sasaran( (string) $objek, $satu, isset( $ada[ $satu ] ) ? (string) $ada[ $satu ]->nama : null, isset( $kueri[ $objek ] ) ),
				'ada'  => ! isset( $kueri[ $objek ] ) || isset( $ada[ $satu ] ),
				'id'   => (int) ( $ada[ $satu ]->tujuan ?? $satu ),
			);
		}
	}
	return $hasil;
}

/** @return array<int, object> */
function ambil_nama( array $kueri, array $id ): array {
	global $wpdb;
	$tanda = implode( ', ', array_fill( 0, count( $id ), '%d' ) );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- teks tetap dari sasaran() dan deretan %d.
	return array_column( $wpdb->get_results( $wpdb->prepare( "{$kueri[0]} IN ( $tanda )", ...array_map( 'Pikat\\Database\\tabel', $kueri[1] ), ...array_values( $id ) ) ), null, 'id' );
}

function tulis_sasaran( string $objek, int $id, ?string $nama, bool $dicari ): string {
	$jenis = array(
		'unit'         => __( 'Unit', 'pikat-inventaris' ),
		'jenis'        => __( 'Jenis', 'pikat-inventaris' ),
		'kategori'     => __( 'Kategori', 'pikat-inventaris' ),
		'tempat'       => __( 'Tempat', 'pikat-inventaris' ),
		'peminjam'     => __( 'Data peminjam', 'pikat-inventaris' ),
		'pinjaman'     => __( 'Pinjaman', 'pikat-inventaris' ),
		'pengajuan'    => __( 'Pengajuan', 'pikat-inventaris' ),
		'tambah_waktu' => __( 'Tambah waktu', 'pikat-inventaris' ),
		'sanksi'       => __( 'Sanksi data peminjam', 'pikat-inventaris' ),
		'pendaftaran'  => __( 'Pendaftaran', 'pikat-inventaris' ),
		'stok'         => __( 'Stok', 'pikat-inventaris' ),
		'kasus'        => __( 'Kerusakan', 'pikat-inventaris' ),
		'akun'         => __( 'Akun', 'pikat-inventaris' ),
		'impor'        => __( 'Impor', 'pikat-inventaris' ),
	)[ $objek ] ?? $objek;
	if ( null !== $nama ) {
		return "$jenis $nama";
	}
	/* translators: 1: jenis data, 2: ID-nya. */
	return $dicari ? sprintf( __( '%1$s %2$d (sudah dihapus)', 'pikat-inventaris' ), $jenis, $id ) : "$jenis $id";
}

/** Angka yang membantu menelusuri. Selain itu tidak ditampilkan. */
function rincian( object $baris ): string {
	$data = (array) json_decode( (string) $baris->data, true );
	if ( isset( $data['perubahan'], $data['sisa'] ) ) {
		/* translators: 1: perubahan, misalnya -5, 2: sisanya. */
		return sprintf( __( '%1$s, sisa %2$s', 'pikat-inventaris' ), ( $data['perubahan'] > 0 ? '+' : '' ) . Teks\jumlah( (int) $data['perubahan'] ), Teks\jumlah( (int) $data['sisa'] ) );
	}
	if ( isset( $data['baru'], $data['lewat'], $data['jenis'] ) ) {
		/* translators: 1: jenis berkas, 2: jumlah baru, 3: jumlah dilewati. */
		return sprintf( __( '%1$s, %2$s baru, %3$s dilewati', 'pikat-inventaris' ), $data['jenis'], Teks\jumlah( (int) $data['baru'] ), Teks\jumlah( (int) $data['lewat'] ) );
	}
	if ( str_starts_with( $baris->aksi, 'ekspor_' ) && isset( $data['jumlah'] ) ) {
		/* translators: %s: jumlah baris. */
		return sprintf( __( '%s baris', 'pikat-inventaris' ), Teks\jumlah( (int) $data['jumlah'] ) );
	}
	return '';
}
