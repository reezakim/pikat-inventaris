<?php
/**
 * Unit yang tidak pernah kembali: nyatakan hilang, lalu terima kalau ketemu.
 */

namespace Pikat\Tes;

use Pikat\Admin;
use Pikat\Database;
use Pikat\Penerimaan;
use Pikat\Pinjaman;
use Pikat\Status;
use Pikat\Unit;

defined( 'ABSPATH' ) || exit;

function pinjaman_hilang( int $unit, array $ganti = array() ): int {
	$id = pinjam( $unit, $ganti );
	atur_pinjaman( $id, array( 'tenggat' => jam_utc( '-3 days' ) ) );
	Pinjaman\nyatakan_hilang( $id, 'Sudah dihubungi tiga kali' );
	return $id;
}

/** Membuat ulang satu tabel seperti versi lama, yaitu tanpa kolom yang disebut. */
function tabel_lama( string $nama, string $pola_kolom ): void {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'DROP TABLE %i', Database\tabel( $nama ) ) );
	$wpdb->query( preg_replace( '/^\s+(' . $pola_kolom . ')\b.*\n/m', '', Database\struktur()[ $nama ] ) );
}

function kolom( string $tabel ): array {
	global $wpdb;
	return $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', Database\tabel( $tabel ) ) );
}

tes( 'A-25 pinjaman terlambat lama tidak pernah menjadi hilang sendiri', function () {
	$id = pinjam( $unit = unit_baru() );
	atur_pinjaman( $id, array( 'tenggat' => jam_utc( '-400 days' ) ) );
	sama( 'terlambat', status( $unit ) );
	sama( array( 'terlambat' ), array_column( Pinjaman\yang_diurus(), 'kode' ) );
} );

tes( 'A-26 alasan wajib, dan data peminjam tetap tersimpan', function () {
	$id = pinjam( $unit = unit_baru(), array( 'peminjam_identitas' => 'NIM contoh', 'keperluan' => 'Praktikum' ) );
	ditolak( fn() => Pinjaman\nyatakan_hilang( $id, ' ' ), 'Alasan wajib diisi' );
	$sebelum = Pinjaman\ambil( $id );
	sama( 'dipinjam', $sebelum->status );

	Pinjaman\nyatakan_hilang( $id, 'Tidak bisa dihubungi' );
	$sesudah = Pinjaman\ambil( $id );
	sama( array( 'hilang', 'Tidak bisa dihubungi', (string) get_current_user_id() ), array( $sesudah->status, $sesudah->hilang_alasan, $sesudah->hilang_oleh ) );
	sama( true, abs( strtotime( $sesudah->hilang_pada . ' UTC' ) - time() ) < 5, 'waktu dinyatakan hilang' );
	foreach ( array( 'peminjam_nama', 'peminjam_identitas', 'keperluan', 'tenggat' ) as $kolom ) {
		sama( $sebelum->$kolom, $sesudah->$kolom, $kolom );
	}
	sama( 'hilang', status( $unit ) );
	sama( 1, jumlah_log( 'nyatakan_hilang' ) );
} );

tes( 'A-26 log tidak memuat nama peminjam atau alasannya', function () {
	pinjaman_hilang( unit_baru(), array( 'peminjam_nama' => 'Nama Rahasia' ) );
	sama( array(), data_log( 'nyatakan_hilang' ) );
} );

tes( 'A-27 unit hilang tidak bisa diserahkan atau diarsipkan, dijaga database juga', function () {
	global $wpdb;
	$id = pinjaman_hilang( $unit = unit_baru() );
	sama( (string) $unit, Pinjaman\ambil( $id )->kunci_unit_id );
	ditolak( fn() => pinjam( $unit ), 'dinyatakan hilang' );
	ditolak( fn() => Unit\arsipkan( $unit ), 'masih punya pinjaman' );
	sama( false, $wpdb->insert( Database\tabel( 'pinjaman' ), array(
		'unit_id'         => $unit,
		'kunci_unit_id'   => $unit,
		'peminjam_nama'   => 'Peminjam Lain',
		'diserahkan_pada' => jam_utc( 'now' ),
		'diserahkan_oleh' => 1,
		'tenggat'         => jam_utc( '+1 day' ),
	) ) );
	sama( Database\KODE_GANDA, Database\kode_error() );
	sama( 1, jumlah_baris( 'pinjaman' ) );
} );

tes( 'A-28 hilang, diterima, diperiksa layak: tersedia lagi dan jejaknya tetap ada', function () {
	$id     = pinjaman_hilang( $unit = unit_baru() );
	$hilang = Pinjaman\ambil( $id );
	ditolak( fn() => Penerimaan\periksa( $id, 'layak' ), 'sudah diproses' );
	ditolak( fn() => terima( $id, array( 'Adaptor' => 'lengkap' ) ), 'Kabel LAN' );
	terima( $id, LENGKAP, 1, 'Ditemukan di lemari' );
	sama( 'perlu_dicek', status( $unit ), 'tetap harus diperiksa' );
	Penerimaan\periksa( $id, 'layak' );
	sama( 'tersedia', status( $unit ) );

	$akhir = Pinjaman\ambil( $id );
	foreach ( array( 'hilang_pada', 'hilang_oleh', 'hilang_alasan', 'tenggat' ) as $kolom ) {
		sama( $hilang->$kolom, $akhir->$kolom, $kolom );
	}
	sama( 'Ditemukan di lemari', $akhir->catatan );
	sama( true, Status\terlambat( $akhir->tenggat, $akhir->diterima_pada ), 'tetap tercatat terlambat' );
	$html = isi_halaman( fn() => Admin\tampilkan_detail_pinjaman( $id ) );
	foreach ( array( 'Dinyatakan hilang', 'Sudah dihubungi tiga kali', 'Terlambat' ) as $teks ) {
		sama( true, str_contains( $html, $teks ), $teks );
	}
	pinjam( $unit );
} );

tes( 'A-29 pinjaman hilang tidak bisa dibatalkan atau diubah tenggatnya', function () {
	$id = pinjaman_hilang( $unit = unit_baru() );
	ditolak( fn() => Pinjaman\batalkan( $id, 'Coba-coba' ), 'sudah diproses' );
	ditolak( fn() => Pinjaman\ubah_tenggat( $id, jam_form( '+1 day' ) ), 'sudah diproses' );
	sama( 'hilang', status( $unit ) );
	$html = isi_halaman( fn() => Admin\tampilkan_detail_pinjaman( $id ) );
	foreach ( array( 'pikat_batalkan', 'pikat_ubah_tenggat', 'tampil=hilang' ) as $form ) {
		sama( false, str_contains( $html, $form ), $form );
	}
} );

tes( 'A-26 pinjaman yang sudah diterima tidak bisa dinyatakan hilang', function () {
	$id = pinjam( $unit = unit_baru() );
	terima( $id, LENGKAP );
	ditolak( fn() => Pinjaman\nyatakan_hilang( $id, 'Telat menekan' ), 'sudah diproses' );
	Penerimaan\periksa( $id, 'layak' );
	ditolak( fn() => Pinjaman\nyatakan_hilang( $id, 'Telat menekan' ), 'sudah diproses' );
	sama( 'tersedia', status( $unit ) );
} );

tes( 'Nyatakan hilang yang tertekan dua kali hanya berlaku sekali', function () {
	$id = pinjam( unit_baru() );
	$satu = kirim_form( 'pikat_nyatakan_hilang', array( 'id' => $id, 'alasan' => 'Pertama' ) );
	$dua  = kirim_form( 'pikat_nyatakan_hilang', array( 'id' => $id, 'alasan' => 'Kedua' ) );
	sama( array( 'success', 'error' ), array( $satu['jenis'], $dua['jenis'] ) );
	sama( 'Pertama', Pinjaman\ambil( $id )->hilang_alasan );
	sama( 1, jumlah_log( 'nyatakan_hilang' ) );
} );

tes( 'Daftar: Hilang di paling bawah, bisa disaring, tombolnya Terima', function () {
	$hilang = pinjaman_hilang( unit_baru( 'Raib' ), array( 'peminjam_nama' => 'Contoh Raib' ) );
	pinjam( unit_baru( 'Biasa' ) );
	$semua = Pinjaman\yang_diurus();
	sama( array( 'Biasa', 'Raib' ), array_column( $semua, 'nomor' ) );
	sama( 1, Pinjaman\hitungan( $semua )['hilang'] );
	sama( array( 'Raib' ), array_column( Pinjaman\saring( $semua, 'hilang' ), 'nomor' ) );
	sama( array( 'Biasa' ), array_column( Pinjaman\saring( $semua, 'dipinjam' ), 'nomor' ) );

	$html = isi_halaman( fn() => Admin\tampilkan_daftar_pinjaman() );
	sama( true, str_contains( $html, 'Contoh Raib' ), 'peminjamnya terlihat' );
	sama( 1, preg_match( '/pikat-status-hilang[^>]*>Hilang</', $html ) );
	sama( true, str_contains( $html, 'tampil=terima&#038;id=' . $hilang ), 'tombol Terima' );
	sama( true, str_contains( isi_halaman( fn() => Admin\tampilkan_form_terima( $hilang ) ), 'pikat_terima' ), 'form Terima terbuka' );
} );

tes( 'Konfirmasi hilang menampilkan data peminjam dengan aman', function () {
	$jahat = '<script>alert(1)</script>';
	$id    = pinjam( $unit = unit_baru(), array( 'peminjam_nama' => $jahat, 'peminjam_identitas' => 'NIM contoh', 'keperluan' => 'Praktikum' ) );
	sama( true, str_contains( isi_halaman( fn() => Admin\tampilkan_detail_pinjaman( $id ) ), 'tampil=hilang' ), 'tombol di detail' );
	sama( false, str_contains( isi_halaman( fn() => Admin\tampilkan_daftar_pinjaman() ), 'tampil=hilang' ), 'tidak ada di daftar' );
	$html = isi_halaman( fn() => Admin\tampilkan_form_hilang( $id ) );
	foreach ( array( '&lt;script&gt;alert', 'NIM contoh', 'Praktikum', 'Tenggat', 'pikat_nyatakan_hilang' ) as $teks ) {
		sama( true, str_contains( $html, $teks ), $teks );
	}
	Pinjaman\nyatakan_hilang( $id, $jahat );
	$halaman = array(
		$html,
		isi_halaman( fn() => Admin\tampilkan_detail_pinjaman( $id ) ),
		isi_halaman( fn() => Admin\tampilkan_unit( $unit ) ),
	);
	foreach ( $halaman as $satu ) {
		sama( false, str_contains( $satu, '<script>alert' ), 'script mentah' );
	}
	sama( 1, preg_match( '/pikat-status-hilang[^>]*>Hilang</', $halaman[2] ), 'riwayat unit' );
} );

tes( 'Struktur versi 2 yang sudah berisi pinjaman diperbarui tanpa kehilangan data', function () {
	global $wpdb;
	tabel_lama( 'pinjaman', 'hilang_\w+' );
	try {
		sama( false, in_array( 'hilang_pada', kolom( 'pinjaman' ), true ), 'struktur lama' );
		sama( false, Database\struktur_lengkap(), 'versi jangan dicatat kalau kolomnya belum ada' );
		$id    = pinjam( $unit = unit_baru(), array( 'peminjam_identitas' => 'NIM contoh' ) );
		$semua = fn() => $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i', Database\tabel( 'pinjaman' ) ), ARRAY_A );
		$lama  = $semua();
	} finally {
		Database\buat_tabel();
	}
	sama( true, Database\struktur_lengkap() );
	$baru = $semua();
	sama( $lama, array_intersect_key( $baru, $lama ) );
	sama( array( null, null, null ), array( $baru['hilang_pada'], $baru['hilang_oleh'], $baru['hilang_alasan'] ) );
	Pinjaman\nyatakan_hilang( $id, 'Sesudah pembaruan' );
	sama( 'hilang', status( $unit ) );
} );
