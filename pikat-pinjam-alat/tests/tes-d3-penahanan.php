<?php
/**
 * Paket D: siapa yang belum bisa mengajukan, dan kenapa. Datanya karangan.
 */

namespace Pikat\Tes;

use Pikat\Admin;
use Pikat\Database;
use Pikat\Penahanan;
use Pikat\Peminjam;
use Pikat\Penerimaan;
use Pikat\Pengaturan;
use Pikat\Pengajuan;
use Pikat\Pinjaman;

defined( 'ABSPATH' ) || exit;

/** @return string[] Kode sebabnya. */
function tertahan( int $orang ): array {
	return array_column( Penahanan\sebab( Peminjam\ambil( $orang ) ), 'kode' );
}

function teks_tertahan( int $orang ): string {
	return implode( ' ', array_column( Penahanan\sebab( Peminjam\ambil( $orang ) ), 'teks' ) );
}

function pinjaman_telat_milik( int $orang, string $nomor = 'Router 03' ): int {
	return pinjaman_telat( array( 'peminjam_id' => $orang ), $nomor );
}

tes( 'W-4 pinjaman yang belum terlambat dan unit yang disiapkan tidak menahan', function () {
	$orang = peminjam_baru();
	list( $pengajuan ) = satu_disiapkan( $orang );
	pinjaman_milik( $orang );
	sama( 2, count( Peminjam\tanggungan( $orang ) ), 'tetap tanggungan' );
	sama( array(), tertahan( $orang ) );
	$jenis = (int) Pengajuan\ambil( $pengajuan )->isi[0]->jenis_id;
	ajukan( $orang, array( $jenis => 1 ) );
	sama( 1, Pengajuan\jumlah_menunggu( $orang ) );
} );

tes( 'W-4 unit terlambat menahan, lalu lepas sendiri setelah diterima', function () {
	$jenis = jenis_diajukan( 'Laptop', 1 );
	$orang = peminjam_baru();
	$lain  = peminjam_baru( array( 'nama' => 'Contoh Lain' ) );
	$id    = pinjaman_telat_milik( $orang );
	sama( array( 'terlambat' ), tertahan( $orang ) );
	sama( true, str_contains( teks_tertahan( $orang ), 'Router 03 terlambat 1 hari. Kembalikan dulu ke Jurusan.' ), teks_tertahan( $orang ) );
	ditolak( fn() => ajukan( $orang, array( $jenis => 1 ) ), 'Router 03 terlambat 1 hari' );
	ajukan( $lain, array( $jenis => 1 ) );
	terima( $id, LENGKAP );
	sama( array(), tertahan( $orang ), 'tinggal diperiksa petugas, bukan urusan peminjam' );
	ajukan( $orang, array( $jenis => 1 ) );
} );

tes( 'W-4 unit hilang menahan sampai dilepas, dan pinjamannya tetap hilang', function () {
	$orang = peminjam_baru();
	$id    = pinjaman_telat_milik( $orang );
	Pinjaman\nyatakan_hilang( $id, 'Rahasia tertinggal' );
	sama( array( 'hilang' ), tertahan( $orang ) );
	sama( false, str_contains( teks_tertahan( $orang ), 'Rahasia' ), 'alasan hilang tidak dibaca peminjam' );
	ditolak( fn() => Penahanan\lepas_hilang( $id, ' ' ), 'Alasan wajib' );
	ditolak( fn() => Penahanan\lepas_hilang( $id, str_repeat( 'a', 256 ) ), 'paling panjang 255' );
	Penahanan\lepas_hilang( $id, 'Sudah diganti' );
	$kini = Pinjaman\ambil( $id );
	sama( array( 'hilang', 'Sudah diganti', (string) get_current_user_id() ), array( $kini->status, $kini->alasan_dilepas, $kini->dilepas_oleh ) );
	sama( true, null !== $kini->dilepas_pada );
	sama( array(), tertahan( $orang ) );
	sama( array( 1, false ), array( jumlah_log( 'lepas_penahanan' ), str_contains( (string) wp_json_encode( data_log( 'lepas_penahanan' ) ), 'diganti' ) ) );
	ditolak( fn() => Penahanan\lepas_hilang( $id, 'Lagi' ), 'sudah dilepas' );
	ditolak( fn() => Penahanan\lepas_hilang( pinjaman_milik( $orang, 'Router 04' ), 'Contoh' ), 'sudah diproses' );
} );

tes( 'W-4 pelepasan tidak berlaku lagi setelah unitnya diterima dengan kelengkapan kurang', function () {
	$orang = peminjam_baru();
	$id    = pinjaman_telat_milik( $orang );
	Pinjaman\nyatakan_hilang( $id, 'Contoh' );
	Penahanan\lepas_hilang( $id, 'Sudah diganti' );
	terima( $id, array( 'Adaptor' => 'belum_kembali' ) + LENGKAP );
	sama( array( 'kelengkapan' ), tertahan( $orang ) );
	Penerimaan\terima_susulan( barang( $id, 'Adaptor' ) );
	sama( array(), tertahan( $orang ) );
} );

tes( 'W-4 kelengkapan yang belum beres menahan, lalu lepas setelah menyusul atau ditutup', function () {
	$orang = peminjam_baru();
	$id    = pinjaman_milik( $orang );
	terima( $id, array( 'Adaptor' => 'belum_kembali', 'Kabel LAN' => array( 'rusak', 1 ) ), 1, 'Catatan rahasia' );
	sama( array( 'kelengkapan' ), tertahan( $orang ) );
	$teks = teks_tertahan( $orang );
	sama( array( true, true, false ), array( str_contains( $teks, 'Adaptor' ), str_contains( $teks, 'Kabel LAN' ), str_contains( $teks, 'rahasia' ) ), $teks );
	Penerimaan\terima_susulan( barang( $id, 'Adaptor' ) );
	sama( array( 'kelengkapan' ), tertahan( $orang ) );
	Penerimaan\tutup( barang( $id, 'Kabel LAN' ), 'Contoh', 'ada' );
	sama( array(), tertahan( $orang ) );
} );

tes( 'W-4 golongan Khusus tidak pernah tertahan, dan pengaturannya bisa dimatikan', function () {
	atur_opsi( array( 'pikat_sanksi_jam' => 24 ) );
	$khusus = peminjam_baru( array( 'golongan' => 'khusus' ) );
	pinjaman_telat_milik( $khusus );
	$hilang = pinjaman_telat_milik( $khusus, 'Router 04' );
	Pinjaman\nyatakan_hilang( $hilang, 'Contoh' );
	terima( pinjaman_telat_milik( $khusus, 'Router 05' ), array( 'Adaptor' => 'belum_kembali' ) + LENGKAP );
	sama( array(), tertahan( $khusus ) );
	sama( 0, jumlah_baris( 'sanksi' ) );
	$orang = orang_lain();
	pinjaman_telat_milik( $orang, 'Router 06' );
	sama( array( 'terlambat' ), tertahan( $orang ) );
	atur_opsi( array( 'pikat_tahan_tanggungan' => 0 ) );
	sama( array(), tertahan( $orang ) );
	terima( pinjaman_telat_milik( $orang, 'Router 07' ), LENGKAP );
	sama( array( 'sanksi' ), tertahan( $orang ), 'sanksi punya pengaturannya sendiri' );
} );

tes( 'Pengajuan yang dikirim langsung ke admin-post.php oleh yang tertahan tetap ditolak', function () {
	$jenis = jenis_diajukan( 'Laptop', 2 );
	$orang = peminjam_baru();
	pinjaman_telat_milik( $orang );
	$hasil = sebagai_peminjam( $orang, fn() => kirim_form( 'pikat_ajukan', array( 'jumlah' => array( $jenis => '1' ), 'keperluan' => 'Contoh', 'tenggat' => jam_form( '+1 day' ) ) ) );
	sama( array( 'error', true ), array( $hasil['jenis'], str_contains( $hasil['teks'], 'terlambat' ) ) );
	sama( array( 0, 0 ), array( jumlah_baris( 'pengajuan' ), jumlah_baris( 'pengajuan_isi' ) ) );
} );

tes( 'W-5 pengajuan yang sudah terkirim tetap diproses, dan petugas tetap bisa menyerahkan langsung', function () {
	$jenis     = jenis_diajukan( 'Laptop', 2 );
	$orang     = peminjam_baru();
	$pengajuan = ajukan( $orang, array( $jenis => 1 ) );
	pinjaman_telat_milik( $orang );
	sama( array( 'terlambat' ), tertahan( $orang ) );
	setujui( $pengajuan, array( unit_jenis( $jenis )[0] ) );
	sama( 'disetujui', Pengajuan\ambil( $pengajuan )->status );
	pinjaman_milik( $orang, 'Router 09' );
} );

tes( 'W-6 terlambat kembali memberi satu sanksi sejak diterima, lalu habis sendiri', function () {
	atur_opsi( array( 'pikat_sanksi_jam' => 24 ) );
	$orang = peminjam_baru();
	$id    = pinjaman_telat_milik( $orang );
	terima( $id, LENGKAP );
	$sanksi = (object) isi_tabel( 'sanksi' )[0];
	$kini   = Pinjaman\ambil( $id );
	sama( array( (string) $orang, (string) $id, $kini->diterima_pada ), array( $sanksi->peminjam_id, $sanksi->pinjaman_id, $sanksi->mulai ) );
	sama( DAY_IN_SECONDS, strtotime( $sanksi->sampai ) - strtotime( $sanksi->mulai ) );
	sama( array( 'sanksi' ), tertahan( $orang ) );
	sama( true, str_contains( teks_tertahan( $orang ), 'esok' ), teks_tertahan( $orang ) );
	Database\perbarui( 'sanksi', array( 'sampai' => jam_utc( '-1 minute' ) ), array( 'id' => $sanksi->id ) );
	sama( array(), tertahan( $orang ) );
} );

tes( 'W-6 A-17 kembali tepat waktu lalu diperiksa besoknya tidak kena sanksi', function () {
	atur_opsi( array( 'pikat_sanksi_jam' => 24 ) );
	$orang = peminjam_baru();
	$id    = pinjaman_milik( $orang );
	terima( $id, LENGKAP );
	// Tenggatnya dua jam lalu dan alatnya diterima sebelum itu. Petugas baru memeriksanya sekarang.
	atur_pinjaman( $id, array( 'diterima_pada' => jam_utc( '-3 hours' ), 'tenggat' => jam_utc( '-2 hours' ) ) );
	Penerimaan\periksa( $id, 'layak' );
	sama( array( 0, array() ), array( jumlah_baris( 'sanksi' ), tertahan( $orang ) ) );
} );

tes( 'W-6 yang dinyatakan hilang, belum terhubung, atau saat pengaturannya mati tidak kena sanksi', function () {
	$orang = peminjam_baru();
	terima( pinjaman_telat_milik( $orang ), LENGKAP );
	sama( 0, jumlah_baris( 'sanksi' ), 'bawaannya mati' );
	atur_opsi( array( 'pikat_sanksi_jam' => 24 ) );
	$hilang = pinjaman_telat_milik( $orang, 'Router 04' );
	Pinjaman\nyatakan_hilang( $hilang, 'Contoh' );
	terima( $hilang, LENGKAP );
	$lepas = pinjaman_telat( array(), 'Router 05' );
	atur_pinjaman( $lepas, array( 'peminjam_id' => null ) );
	terima( $lepas, LENGKAP );
	sama( 0, jumlah_baris( 'sanksi' ) );
} );

tes( 'W-7 mengubah lama sanksi tidak mengubah sanksi yang sudah ada', function () {
	atur_opsi( array( 'pikat_sanksi_jam' => 24 ) );
	$orang = peminjam_baru();
	terima( pinjaman_telat_milik( $orang ), LENGKAP );
	$lama = isi_tabel( 'sanksi' );
	foreach ( array( 0, 720 ) as $jam ) {
		atur_opsi( array( 'pikat_sanksi_jam' => $jam ) );
		sama( array( $lama, array( 'sanksi' ) ), array( isi_tabel( 'sanksi' ), tertahan( $orang ) ), "diubah menjadi $jam" );
	}
} );

tes( 'W-6 petugas bisa mencabut sanksi dengan alasan', function () {
	atur_opsi( array( 'pikat_sanksi_jam' => 24 ) );
	$orang = peminjam_baru();
	terima( pinjaman_telat_milik( $orang ), LENGKAP );
	ditolak( fn() => Penahanan\cabut_sanksi( 1, '' ), 'Alasan wajib' );
	ditolak( fn() => Penahanan\cabut_sanksi( 99, 'Contoh' ), 'tidak ditemukan' );
	Penahanan\cabut_sanksi( 1, 'Sakit' );
	sama( array(), tertahan( $orang ) );
	$sanksi = (object) isi_tabel( 'sanksi' )[0];
	sama( array( 'Sakit', (string) get_current_user_id() ), array( $sanksi->alasan_cabut, $sanksi->dicabut_oleh ) );
	ditolak( fn() => Penahanan\cabut_sanksi( 1, 'Lagi' ), 'sudah dicabut' );
	sama( array( 1, false ), array( jumlah_log( 'cabut_sanksi' ), str_contains( (string) wp_json_encode( data_log( 'cabut_sanksi' ) ), 'Sakit' ) ) );
} );

tes( 'Katalog orang yang tertahan menulis sebabnya, tanpa tombol Pinjam', function () {
	$jenis = jenis_diajukan( 'Laptop', 2 );
	$orang = peminjam_baru();
	$buka  = fn( array $isian = array() ) => sebagai_peminjam( $orang, fn() => buka_situs( array( 'bagian' => 'katalog' ) + $isian ) );
	sama( array( true, false ), array( str_contains( $buka(), 'Pinjam Laptop' ), str_contains( $buka(), 'belum bisa mengajukan' ) ) );
	$id = pinjaman_telat_milik( $orang );
	foreach ( array( array(), array( 'pilih' => array( $jenis => '1' ) ), array( 'pilih' => array( $jenis => '1' ), 'tampil' => 'ajukan' ) ) as $isian ) {
		$html = $buka( $isian );
		sama( array( true, true, true ), array( str_contains( $html, 'belum bisa mengajukan' ), str_contains( $html, 'Router 03 terlambat 1 hari' ), str_contains( $html, 'Laptop' ) ) );
		sama( array( false, false, false ), array( str_contains( $html, 'Pinjam Laptop' ), str_contains( $html, 'Isi pengajuan' ), str_contains( $html, 'name="action" value="pikat_ajukan"' ) ) );
	}
	periksa_markup( 'katalog tertahan', $html );
	terima( $id, LENGKAP );
	sama( true, str_contains( $buka(), 'Pinjam Laptop' ) );
} );

tes( 'Data peminjam menampilkan sebabnya, dan tombol lepas atau cabut', function () {
	atur_opsi( array( 'pikat_sanksi_jam' => 24 ) );
	$orang  = peminjam_baru( array( 'nama' => 'Contoh Tahan' ) );
	$buka   = fn() => buka_situs( array( 'bagian' => 'peminjam', 'tampil' => 'lihat', 'id' => $orang ) );
	sama( false, str_contains( $buka(), 'Belum bisa mengajukan' ) );
	$hilang = pinjaman_telat_milik( $orang );
	Pinjaman\nyatakan_hilang( $hilang, 'Contoh' );
	terima( pinjaman_telat_milik( $orang, 'Router 04' ), LENGKAP );
	terima( pinjaman_telat_milik( $orang, 'Router 05' ), LENGKAP );
	$html = $buka();
	sama( array( true, 1, 2 ), array( str_contains( $html, 'Belum bisa mengajukan' ), substr_count( $html, 'value="pikat_lepas_hilang"' ), substr_count( $html, 'value="pikat_cabut_sanksi"' ) ) );
	periksa_markup( 'peminjam tertahan', $html );
	sama( 'error', kirim_form( 'pikat_lepas_hilang', array( 'id' => $hilang, 'alasan' => '' ) )['jenis'] );
	$hasil = kirim_form( 'pikat_lepas_hilang', array( 'id' => $hilang, 'alasan' => 'Diganti <b>baru</b>' ) );
	sama( array( 'success', true ), array( $hasil['jenis'], str_contains( $hasil['tujuan'], 'bagian=peminjam' ) ), $hasil['teks'] );
	sama( 'success', kirim_form( 'pikat_cabut_sanksi', array( 'id' => 1, 'alasan' => 'Alasan cabut' ) )['jenis'] );
	sama( 'success', kirim_form( 'pikat_cabut_sanksi', array( 'id' => 2, 'alasan' => 'Alasan cabut' ) )['jenis'] );
	sama( false, str_contains( $buka(), 'Belum bisa mengajukan' ) );
	sama( true, str_contains( halaman_detail( $hilang ), 'Diganti &lt;b&gt;baru' ), 'tetap tercatat di pinjamannya' );
	sama( true, str_contains( halaman_detail( 2 ), 'Alasan cabut' ) );
	$pantau = sebagai( 'pikat_penanggung_jawab', fn() => buka_situs( array( 'bagian' => 'pantau' ) ) );
	sama( array( true, false, false ), array( str_contains( $pantau, 'Contoh Tahan' ), str_contains( $pantau, 'Diganti' ), str_contains( $pantau, 'mengajukan' ) ) );
} );

tes( 'Pengaturan penahanan dan sanksi diperiksa semuanya sebelum ada yang disimpan', function () {
	sama( array( 1, 0 ), array( Pengaturan\BAWAAN['pikat_tahan_tanggungan'], Pengaturan\BAWAAN['pikat_sanksi_jam'] ) );
	$semula = Opsi::$isi;
	foreach ( array( '721', '-1', '1.5', 'abc', '' ) as $salah ) {
		$hasil = kirim_form( 'pikat_simpan_pengaturan', isian_pengaturan( array( 'tahan_tanggungan' => null, 'sanksi_jam' => $salah ) ) );
		sama( array( 'error', $semula ), array( $hasil['jenis'], Opsi::$isi ), "sanksi '$salah'" );
	}
	sama( 0, jumlah_log( 'ubah_pengaturan' ) );
	sama( 'success', kirim_form( 'pikat_simpan_pengaturan', isian_pengaturan( array( 'tahan_tanggungan' => null, 'sanksi_jam' => '720' ) ) )['jenis'] );
	sama( array( 0, 720 ), array( Opsi::$isi['pikat_tahan_tanggungan'], Opsi::$isi['pikat_sanksi_jam'] ) );
	sama( 1, jumlah_log( 'ubah_pengaturan' ) );
	$html = isi_halaman( fn() => Admin\tampilkan_menu_dashboard() );
	sama( array( true, true ), array( str_contains( $html, 'name="tahan_tanggungan"' ), str_contains( $html, 'name="sanksi_jam"' ) ) );
} );
