<?php
/**
 * Paket D: peminjam meminta tambah waktu, petugas memutuskan. Datanya karangan.
 */

namespace Pikat\Tes;

use Pikat\Admin;
use Pikat\Database;
use Pikat\Penahanan;
use Pikat\Peminjam;
use Pikat\Pengajuan;
use Pikat\Pinjaman;
use Pikat\Status;
use Pikat\TambahWaktu;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

/** Pinjaman yang tenggatnya 3 jam lagi, milik orang yang punya data. */
function pinjaman_milik( int $orang, string $nomor = 'Router 03', array $ganti = array() ): int {
	return pinjam( unit_baru( $nomor ), array( 'peminjam_id' => $orang ) + $ganti );
}

/** Orang yang namanya belum pernah dipakai, supaya tidak diperingatkan sebagai nama kembar (O-3). */
function orang_lain(): int {
	static $ke = 0;
	return peminjam_baru( array( 'nama' => 'Contoh Nomor ' . ++$ke ) );
}

function minta( int $id, string $tenggat = '+1 day', string $alasan = 'Praktikum belum selesai' ): int {
	return TambahWaktu\minta( $id, (int) Pinjaman\ambil( $id )->peminjam_id, jam_form( $tenggat ), $alasan );
}

function waktu( int $id ): object {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Database\tabel( 'tambah_waktu' ), $id ) );
}

/** Kalimat penolakan apa adanya, supaya dua jawaban bisa dibandingkan persis. */
function pesan_gagal( callable $aksi ): string {
	try {
		$aksi();
	} catch ( \Pikat\Gagal $e ) {
		return $e->getMessage();
	}
	return 'LOLOS';
}

tes( 'W-1 meminta tambah waktu menyimpan tenggat yang diminta dan alasannya, tanpa mengubah tenggat', function () {
	$id    = pinjaman_milik( peminjam_baru() );
	$lama  = Pinjaman\ambil( $id )->tenggat;
	$waktu = waktu( minta( $id ) );
	sama( array( 'menunggu', (string) $id, (string) $id, $lama, 'Praktikum belum selesai', null ), array( $waktu->status, $waktu->pinjaman_id, $waktu->kunci_pinjaman_id, $waktu->tenggat_lama, $waktu->alasan, $waktu->diputus_pada ) );
	sama( Waktu\dari_form( jam_form( '+1 day' ), '' ), $waktu->tenggat_diminta );
	sama( $lama, Pinjaman\ambil( $id )->tenggat, 'W-2 tenggat lama tetap berlaku' );
	sama( array( 1, 1 ), array( jumlah_log( 'minta_waktu' ), TambahWaktu\jumlah_menunggu() ) );
	sama( false, str_contains( (string) wp_json_encode( data_log( 'minta_waktu' ) ), 'Praktikum' ), 'alasannya tidak ikut di log' );
	ditolak( fn() => minta( $id, '+2 days' ), 'masih menunggu' );
	sama( 1, jumlah_baris( 'tambah_waktu' ) );
} );

tes( 'W-1 isian yang kurang, tenggat yang tidak lebih lama, dan pinjaman yang tidak berjalan ditolak', function () {
	$orang = peminjam_baru();
	$id    = pinjaman_milik( $orang );
	ditolak( fn() => minta( $id, '+1 day', '  ' ), 'Alasan wajib' );
	ditolak( fn() => minta( $id, '+1 day', str_repeat( 'a', 256 ) ), 'paling panjang 255' );
	ditolak( fn() => TambahWaktu\minta( $id, $orang, '', 'Contoh' ), 'wajib diisi' );
	ditolak( fn() => minta( $id, '+2 hours' ), 'setelah tenggat' );
	ditolak( fn() => minta( $id, '-1 hour' ), 'setelah waktu sekarang' );
	atur_pinjaman( $id, array( 'tenggat' => jam_utc( '-1 minute' ) ) );
	ditolak( fn() => minta( $id ), 'sudah lewat' );
	atur_pinjaman( $id, array( 'tenggat' => jam_utc( '+1 hour' ) ) );
	terima( $id, LENGKAP );
	ditolak( fn() => minta( $id ), 'tidak sedang dipinjam' );
	list( , $siap ) = satu_disiapkan( $orang );
	ditolak( fn() => minta( $siap, '+5 days' ), 'tidak sedang dipinjam' );
	sama( 0, jumlah_baris( 'tambah_waktu' ) );
} );

tes( 'J-3 pinjaman orang lain dijawab sama persis dengan yang tidak ada', function () {
	$andi  = peminjam_baru( array( 'nama' => 'Contoh Andi' ) );
	$budi  = pinjaman_milik( peminjam_baru( array( 'nama' => 'Contoh Budi' ) ) );
	$lepas = pinjam( unit_baru( 'Router 04' ) );
	$jawab = pesan_gagal( fn() => TambahWaktu\minta( 9999, $andi, jam_form( '+1 day' ), 'Contoh' ) );
	sama( 'Pinjaman tidak ditemukan.', $jawab );
	sama( $jawab, pesan_gagal( fn() => TambahWaktu\minta( $budi, $andi, jam_form( '+1 day' ), 'Contoh' ) ) );
	sama( $jawab, pesan_gagal( fn() => TambahWaktu\minta( $lepas, $andi, jam_form( '+1 day' ), 'Contoh' ) ), 'yang belum punya data peminjam' );
	// Isian yang salah juga tidak boleh membedakan keduanya.
	sama( pesan_gagal( fn() => TambahWaktu\minta( 9999, $andi, '', '' ) ), pesan_gagal( fn() => TambahWaktu\minta( $budi, $andi, '', '' ) ) );
	sebagai_peminjam( $andi, function () use ( $budi ) {
		$isian = array( 'tenggat' => jam_form( '+1 day' ), 'alasan' => 'Contoh' );
		sama( kirim_form( 'pikat_minta_waktu', array( 'id' => 9999 ) + $isian )['teks'], kirim_form( 'pikat_minta_waktu', array( 'id' => $budi, 'peminjam_id' => 2 ) + $isian )['teks'] );
		$buka = fn( $id ) => buka_situs( array( 'bagian' => 'pinjaman-saya', 'tampil' => 'tambah-waktu', 'id' => $id ) );
		sama( $buka( 9999 ), $buka( $budi ), 'halamannya juga sama' );
	} );
	sama( 0, jumlah_baris( 'tambah_waktu' ) );
} );

tes( 'W-2 diminta sebelum tenggat, disetujui sesudahnya: tidak terlambat, tidak tertahan, tidak ada sanksi', function () {
	atur_opsi( array( 'pikat_sanksi_jam' => 24 ) );
	$orang = peminjam_baru();
	$id    = pinjaman_milik( $orang );
	$minta = minta( $id );
	atur_pinjaman( $id, array( 'tenggat' => jam_utc( '-2 hours' ) ) );
	sama( 'terlambat', Status\hitung_pinjaman( Pinjaman\ambil( $id ) ), 'selama belum disetujui' );
	TambahWaktu\setujui( $minta, jam_form( '+1 day' ) );
	sama( 'dipinjam', Status\hitung_pinjaman( Pinjaman\ambil( $id ) ) );
	sama( array(), Penahanan\sebab( Peminjam\ambil( $orang ) ) );
	terima( $id, LENGKAP );
	sama( 0, jumlah_baris( 'sanksi' ) );
	sama( array(), Penahanan\sebab( Peminjam\ambil( $orang ) ) );
} );

tes( 'W-3 petugas boleh memberi waktu berbeda, asal setelah tenggat lama dan setelah sekarang', function () {
	$id    = pinjaman_milik( peminjam_baru() );
	$minta = minta( $id );
	ditolak( fn() => TambahWaktu\setujui( $minta, jam_form( '+2 hours' ) ), 'setelah tenggat' );
	ditolak( fn() => TambahWaktu\setujui( $minta, jam_form( '-1 hour' ) ), 'setelah waktu sekarang' );
	ditolak( fn() => TambahWaktu\setujui( 9999, jam_form( '+1 day' ) ), 'tidak ditemukan' );
	sama( 'menunggu', waktu( $minta )->status );
	TambahWaktu\setujui( $minta, jam_form( '+5 hours' ) );
	$waktu = waktu( $minta );
	$baru  = Waktu\dari_form( jam_form( '+5 hours' ), '' );
	sama( array( 'disetujui', $baru, null, (string) get_current_user_id() ), array( $waktu->status, $waktu->tenggat_diberikan, $waktu->kunci_pinjaman_id, $waktu->diputus_oleh ) );
	sama( $baru, Pinjaman\ambil( $id )->tenggat );
	sama( array( 1, 0 ), array( jumlah_log( 'setujui_waktu' ), TambahWaktu\jumlah_menunggu() ) );
	ditolak( fn() => TambahWaktu\setujui( $minta, jam_form( '+2 days' ) ), 'sudah diputuskan' );
	ditolak( fn() => TambahWaktu\tolak( $minta, 'Contoh' ), 'sudah diputuskan' );
	minta( $id, '+3 days' );
	sama( 1, TambahWaktu\jumlah_menunggu(), 'setelah diputuskan boleh meminta lagi' );
} );

tes( 'Tenggat lama dibaca dari yang tersimpan, bukan dari saat permintaannya dikirim', function () {
	$id    = pinjaman_milik( peminjam_baru() );
	$minta = minta( $id );
	// Meniru tenggat yang berubah di antara halaman dibuka dan tombol ditekan.
	atur_pinjaman( $id, array( 'tenggat' => jam_utc( '+4 days' ) ) );
	ditolak( fn() => TambahWaktu\setujui( $minta, jam_form( '+1 day' ) ), 'setelah tenggat' );
} );

tes( 'Menolak wajib memakai alasan, dan alasannya dibaca peminjam', function () {
	$orang = peminjam_baru();
	$id    = pinjaman_milik( $orang );
	$minta = minta( $id );
	$lama  = Pinjaman\ambil( $id )->tenggat;
	ditolak( fn() => TambahWaktu\tolak( $minta, ' ' ), 'Alasan wajib' );
	ditolak( fn() => TambahWaktu\tolak( $minta, str_repeat( 'a', 256 ) ), 'paling panjang 255' );
	$buka = fn() => sebagai_peminjam( $orang, fn() => buka_situs( array( 'bagian' => 'pinjaman-saya' ) ) );
	sama( true, str_contains( $buka(), 'Menunggu jawaban petugas' ) );
	sama( false, str_contains( $buka(), 'Minta tambah waktu' ), 'selama menunggu tidak bisa meminta lagi' );
	TambahWaktu\tolak( $minta, 'Dipakai <b>praktikum</b>' );
	sama( array( 'ditolak', 'Dipakai <b>praktikum</b>', $lama ), array( waktu( $minta )->status, waktu( $minta )->jawaban, Pinjaman\ambil( $id )->tenggat ) );
	sama( true, str_contains( $buka(), 'Tambah waktu ditolak: Dipakai &lt;b&gt;praktikum' ) );
	sama( true, str_contains( $buka(), 'Minta tambah waktu' ) );
	sama( false, str_contains( (string) wp_json_encode( data_log( 'tolak_waktu' ) ), 'praktikum' ) );
	Pinjaman\ubah_tenggat( $id, jam_form( '+2 days' ) );
	sama( false, str_contains( $buka(), 'ditolak' ), 'jawabannya tentang tenggat yang sudah tidak berlaku' );
} );

tes( 'W-9 permintaan gugur begitu pinjamannya diurus dengan cara lain', function () {
	$cara = array(
		'diterima'     => fn( $id ) => terima( $id, LENGKAP ),
		'hilang'       => fn( $id ) => Pinjaman\nyatakan_hilang( $id, 'Tidak ketemu' ),
		'dibatalkan'   => fn( $id ) => Pinjaman\batalkan( $id, 'Salah catat' ),
		'ubah tenggat' => fn( $id ) => Pinjaman\ubah_tenggat( $id, jam_form( '+2 days' ) ),
	);
	$lain = minta( pinjaman_milik( orang_lain(), 'Router 90' ) );
	$ke   = 0;
	foreach ( $cara as $nama => $kerja ) {
		$id    = pinjaman_milik( orang_lain(), 'Router 1' . $ke++ );
		$minta = minta( $id );
		sama( 2, TambahWaktu\jumlah_menunggu(), $nama );
		$kerja( $id );
		sama( array( 'gugur', null ), array( waktu( $minta )->status, waktu( $minta )->kunci_pinjaman_id ), $nama );
		sama( 1, TambahWaktu\jumlah_menunggu(), $nama . ', punya orang lain tidak ikut' );
		sama( true, 'LOLOS' !== pesan_gagal( fn() => TambahWaktu\setujui( $minta, jam_form( '+5 days' ) ) ), $nama );
		sama( 'gugur', waktu( $minta )->status );
	}
	sama( 'menunggu', waktu( $lain )->status );
	sama( 4, jumlah_log( 'gugur_waktu' ) );
} );

tes( 'Yang gagal di tengah tidak menggugurkan permintaannya', function () {
	$id    = pinjaman_milik( peminjam_baru() );
	$minta = minta( $id );
	ditolak( fn() => terima( $id, array( 'Adaptor' => 'lengkap', 'Kabel LAN' => '' ) ), 'Pilih dulu hasil' );
	sama( 'menunggu', waktu( $minta )->status );
} );

tes( 'Memutuskan mengunci unit, pinjaman, lalu permintaannya', function () {
	$minta   = minta( pinjaman_milik( peminjam_baru() ) );
	$dikunci = array();
	$sadap   = static function ( string $kueri ) use ( &$dikunci ): string {
		if ( preg_match( '/FROM `?tes\w*?_pikat_(\w+)`? .*FOR UPDATE/s', $kueri, $cocok ) ) {
			$dikunci[] = $cocok[1];
		}
		return $kueri;
	};
	add_filter( 'query', $sadap );
	try {
		TambahWaktu\setujui( $minta, jam_form( '+1 day' ) );
	} finally {
		remove_filter( 'query', $sadap );
	}
	sama( array( 'unit', 'pinjaman', 'tambah_waktu' ), $dikunci );
} );

tes( 'Meja: Minta tambah waktu setelah Menunggu persetujuan, dan tidak dihitung dua kali', function () {
	$jenis = jenis_diajukan( 'Laptop', 1 );
	ajukan( peminjam_baru( array( 'nama' => 'Contoh Ajukan' ) ), array( $jenis => 1 ) );
	$id    = pinjaman_milik( peminjam_baru( array( 'nama' => 'Contoh Minta', 'kelompok' => 'TI-9Z' ) ) );
	$minta = minta( $id, '+1 day', 'Belum <i>rampung</i>' );
	pinjaman_milik( peminjam_baru( array( 'nama' => 'Contoh Diam' ) ), 'Router 05' );
	$judul = fn( $html ) => array_map( fn( $e ) => $e->textContent, iterator_to_array( dokumen( $html )->query( '//section/h2' ) ) );
	$html  = buka_situs();
	sama( array( 'Menunggu persetujuan (1)', 'Minta tambah waktu (1)', 'Sedang dibawa (2)' ), $judul( $html ) );
	sama( 1, preg_match( '/>Meja\s*<span class="pikat-angka">2</', $html ), 'pengajuan dan tambah waktu dijumlahkan' );
	foreach ( array( 'Semua (3)', 'Minta tambah waktu (1)', 'Belum &lt;i&gt;rampung', 'TI-9Z' ) as $teks ) {
		sama( true, str_contains( $html, $teks ), $teks );
	}
	sama( array( 'Minta tambah waktu (1)' ), $judul( buka_situs( array( 'saring' => 'tambah_waktu' ) ) ) );
	sama( array( 'Minta tambah waktu (1)', 'Sedang dibawa (1)' ), $judul( buka_situs( array( 'cari' => 'contoh minta' ) ) ) );
	sama( array( 'Sedang dibawa (1)' ), $judul( buka_situs( array( 'cari' => 'contoh diam' ) ) ) );
	$tinjau = buka_situs( array( 'tampil' => 'tambah-waktu', 'id' => $minta ) );
	foreach ( array( 'Contoh Minta', 'Router 03', 'Belum &lt;i&gt;rampung', 'pikat_setujui_waktu', 'pikat_tolak_waktu', jam_form( '+1 day' ) ) as $teks ) {
		sama( true, str_contains( $tinjau, $teks ), $teks );
	}
	periksa_markup( 'tinjau tambah waktu', $tinjau );
	periksa_markup( 'meja', $html );
	sama( true, str_contains( halaman_detail( $id ), 'Minta tambah waktu' ), 'terlihat juga di detail pinjaman' );
	// H-6: penanggung jawab tidak melihat alasan atau permintaannya.
	$pantau = sebagai( 'pikat_penanggung_jawab', fn() => buka_situs( array( 'bagian' => 'pantau' ) ) );
	sama( array( true, false, false ), array( str_contains( $pantau, 'Contoh Minta' ), str_contains( $pantau, 'rampung' ), str_contains( $pantau, 'tambah waktu' ) ) );
	Pinjaman\ubah_tenggat( $id, jam_form( '+2 days' ) );
	sama( 1, preg_match( '/>Meja\s*<span class="pikat-angka">1</', buka_situs() ), 'gugur, jadi angkanya turun' );
	$tinjau = buka_situs( array( 'tampil' => 'tambah-waktu', 'id' => $minta ) );
	sama( array( true, false ), array( str_contains( $tinjau, 'Tidak berlaku lagi' ), str_contains( $tinjau, 'pikat_setujui_waktu' ) ) );
	sama( true, str_contains( buka_situs( array( 'tampil' => 'tambah-waktu', 'id' => 9999 ) ), 'tidak ditemukan' ) );
} );

tes( 'Meminta dan memutuskan lewat form, dan isian yang gagal tidak hilang', function () {
	$orang = peminjam_baru();
	$id    = pinjaman_milik( $orang );
	$html  = sebagai_peminjam( $orang, fn() => buka_situs( array( 'bagian' => 'pinjaman-saya', 'tampil' => 'tambah-waktu', 'id' => $id ) ) );
	sama( true, str_contains( $html, 'pikat_minta_waktu' ) );
	periksa_markup( 'form minta waktu', $html );
	$gagal = sebagai_peminjam( $orang, fn() => kirim_form( 'pikat_minta_waktu', array( 'id' => $id, 'tenggat' => jam_form( '+1 day' ), 'alasan' => '' ) ) );
	sama( array( 'error', jam_form( '+1 day' ) ), array( $gagal['jenis'], $gagal['isian']['tenggat'] ) );
	sama( true, str_contains( $gagal['tujuan'], 'tampil=tambah-waktu' ) );
	$hasil = sebagai_peminjam( $orang, fn() => kirim_form( 'pikat_minta_waktu', array( 'id' => $id, 'tenggat' => jam_form( '+1 day' ), 'alasan' => 'Contoh' ) ) );
	sama( 'success', $hasil['jenis'], $hasil['teks'] );
	$minta = (int) TambahWaktu\menunggu()[0]->id;
	sama( 'error', kirim_form( 'pikat_tolak_waktu', array( 'id' => $minta, 'alasan' => '' ) )['jenis'] );
	$hasil = kirim_form( 'pikat_setujui_waktu', array( 'id' => $minta, 'tenggat' => jam_form( '+1 day' ) ) );
	sama( 'success', $hasil['jenis'], $hasil['teks'] );
	$minta = minta( $id, '+4 days' );
	sama( 'success', kirim_form( 'pikat_tolak_waktu', array( 'id' => $minta, 'alasan' => 'Dipakai kelas' ) )['jenis'] );
	// Yang tenggatnya sudah lewat tidak ditawari tombol, dan formnya menjelaskan.
	atur_pinjaman( $id, array( 'tenggat' => jam_utc( '-1 hour' ) ) );
	sebagai_peminjam( $orang, function () use ( $id ) {
		sama( false, str_contains( buka_situs( array( 'bagian' => 'pinjaman-saya' ) ), 'Minta tambah waktu' ) );
		$html = buka_situs( array( 'bagian' => 'pinjaman-saya', 'tampil' => 'tambah-waktu', 'id' => $id ) );
		sama( array( false, true ), array( str_contains( $html, 'pikat_minta_waktu' ), str_contains( $html, 'sudah lewat' ) ) );
	} );
} );

tes( 'Pembaruan dari versi 7 menandai yang sudah terlambat, supaya tidak dibanjiri email', function () {
	global $wpdb;
	$telat   = pinjaman_telat( array( 'peminjam_id' => orang_lain() ) );
	$belum   = pinjaman_milik( orang_lain(), 'Router 05' );
	$kembali = pinjaman_telat( array(), 'Router 06' );
	terima( $kembali, LENGKAP );
	// Kolom ini belum ada di versi 7, sedangkan menyerahkan sekarang bisa mengisinya.
	$wpdb->query( $wpdb->prepare( 'UPDATE %i SET diingatkan_untuk = NULL', Database\tabel( 'pinjaman' ) ) );
	$lama = isi_tabel( 'pinjaman' );
	$wpdb->query( $wpdb->prepare( 'DROP TABLE %i, %i', Database\tabel( 'tambah_waktu' ), Database\tabel( 'sanksi' ) ) );
	$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP COLUMN diingatkan_untuk, DROP COLUMN ditegur_untuk, DROP COLUMN dilepas_pada, DROP COLUMN dilepas_oleh, DROP COLUMN alasan_dilepas', Database\tabel( 'pinjaman' ) ) );
	sama( Database\VERSI, perbarui_dari( '7' ) );
	$kini = array_column( isi_tabel( 'pinjaman' ), null, 'id' );
	sama( array( $kini[ $telat ]['tenggat'], null, null ), array( $kini[ $telat ]['ditegur_untuk'], $kini[ $belum ]['ditegur_untuk'], $kini[ $kembali ]['ditegur_untuk'] ) );
	foreach ( $lama as $baris ) {
		$baru = $kini[ $baris['id'] ];
		unset( $baris['ditegur_untuk'], $baru['ditegur_untuk'] );
		ksort( $baris );
		ksort( $baru );
		sama( $baris, $baru );
	}
	sama( array( 0, 0 ), array( jumlah_baris( 'tambah_waktu' ), jumlah_baris( 'sanksi' ) ) );
	// Yang terlambat sesudah versi 8 belum pernah dikirimi, jadi tidak boleh ikut ditandai pembaruan berikutnya.
	atur_pinjaman( $belum, array( 'tenggat' => jam_utc( '-1 hour' ) ) );
	perbarui_dari( '8.9' );
	sama( null, Pinjaman\ambil( $belum )->ditegur_untuk );
} );
