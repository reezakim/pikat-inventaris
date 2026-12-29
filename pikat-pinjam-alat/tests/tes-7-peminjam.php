<?php
/**
 * Paket A: data peminjam dan tindak lanjut. Semua nama dan nomor di sini karangan.
 */

namespace Pikat\Tes;

use Pikat\Admin;
use Pikat\Database;
use Pikat\Penerimaan;
use Pikat\Peminjam;
use Pikat\Pinjaman;
use Pikat\TindakLanjut;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

function peminjam_baru( array $ganti = array() ): int {
	return Peminjam\tambah( isian_peminjam( $ganti ) );
}

/** Pinjaman yang tenggatnya sudah lewat sehari. */
function pinjaman_telat( array $ganti = array(), string $nomor = 'Router 03' ): int {
	$id = pinjam( unit_baru( $nomor ), $ganti );
	atur_pinjaman( $id, array( 'tenggat' => jam_utc( '-25 hours' ) ) );
	return $id;
}

function halaman_detail( int $id ): string {
	return isi_halaman( fn() => Admin\tampilkan_detail_pinjaman( $id ) );
}

function halaman_tindak_lanjut( int $id ): string {
	return isi_halaman( fn() => Admin\tampilkan_tindak_lanjut( $id ) );
}

tes( 'Struktur versi 3 berisi pinjaman, termasuk yang hilang, diperbarui tanpa kehilangan data', function () {
	global $wpdb;
	$biasa = pinjam( unit_baru( 'Satu' ), array( 'peminjam_nama' => 'Contoh Lama', 'peminjam_identitas' => 'LAMA-1' ) );
	$raib  = pinjaman_hilang( unit_baru( 'Dua' ), array( 'peminjam_nama' => 'Contoh Raib' ) );
	$semua = fn() => $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id', Database\tabel( 'pinjaman' ) ), ARRAY_A );
	$isi   = $semua();
	tabel_lama( 'pinjaman', 'peminjam_id|KEY peminjam_id' );
	$wpdb->query( $wpdb->prepare( 'DROP TABLE %i, %i', Database\tabel( 'peminjam' ), Database\tabel( 'tindak_lanjut' ) ) );
	try {
		foreach ( $isi as $baris ) {
			unset( $baris['peminjam_id'] );
			sama( 1, $wpdb->insert( Database\tabel( 'pinjaman' ), $baris ) );
		}
		$lama = $semua();
		sama( false, array_key_exists( 'peminjam_id', $lama[0] ), 'struktur lama' );
		sama( false, Database\struktur_lengkap() );
	} finally {
		Database\buat_tabel();
	}
	sama( true, Database\struktur_lengkap() );
	sama( array(), Database\buat_tabel(), 'dijalankan lagi tidak mengubah apa pun' );
	foreach ( $semua() as $ke => $baris ) {
		sama( null, $baris['peminjam_id'], 'orangnya tidak ditebak dari nama (O-5)' );
		unset( $baris['peminjam_id'] );
		sama( $lama[ $ke ], $baris );
	}
	sama( 0, jumlah_baris( 'peminjam' ) );
	// Pinjaman lama tetap terbaca lengkap dan tetap bisa diurus.
	foreach ( array( 'Contoh Lama', 'LAMA-1' ) as $teks ) {
		sama( true, str_contains( halaman_detail( $biasa ), $teks ), $teks );
	}
	terima( $raib, LENGKAP );
	Penerimaan\periksa( $raib, 'layak' );
	sama( 'selesai', Pinjaman\ambil( $raib )->status );
} );

tes( 'Pembaruan struktur dilewati kalau sedang dikerjakan orang lain', function () {
	$dicatat = null;
	$lama    = static fn() => '3';
	// Versi asli situs tidak boleh ikut berubah, jadi pencatatannya hanya disadap.
	$sadap = static function ( $baru, $semula ) use ( &$dicatat ) {
		$dicatat = $baru;
		return $semula;
	};
	add_filter( 'pre_option_pikat_versi_db', $lama );
	add_filter( 'pre_update_option_pikat_versi_db', $sadap, 10, 2 );
	$lain = new \mysqli( DB_HOST, DB_USER, DB_PASSWORD, DB_NAME );
	try {
		$lain->query( "SELECT GET_LOCK('" . Database\nama_kunci_pembaruan() . "', 0)" );
		Database\perbarui_struktur();
		sama( null, $dicatat, 'selagi dikunci' );
		$lain->close();
		usleep( 200000 );
		Database\perbarui_struktur();
		sama( Database\VERSI, $dicatat, 'setelah kuncinya lepas' );
	} finally {
		remove_filter( 'pre_option_pikat_versi_db', $lama );
		remove_filter( 'pre_update_option_pikat_versi_db', $sadap );
	}
} );

tes( 'O-1 peminjam disimpan lengkap, isian kosong menjadi NULL', function () {
	$satu = Peminjam\ambil( peminjam_baru( array( 'nama' => 'Andi Contoh', 'identitas' => 'NIM-001', 'kelompok' => 'TI-1A', 'whatsapp' => '0812-3456-7890', 'email' => 'andi@example.com', 'catatan' => 'Ketua kelas' ) ) );
	sama( array( 'Andi Contoh', 'NIM-001', 'TI-1A', '6281234567890', 'andi@example.com', 'Ketua kelas', 'anggota', null ), array( $satu->nama, $satu->identitas, $satu->kelompok, $satu->whatsapp, $satu->email, $satu->catatan, $satu->golongan, $satu->user_id ) );
	$dua = Peminjam\ambil( peminjam_baru( array( 'nama' => 'Budi Contoh' ) ) );
	sama( array( null, null, null, null, null ), array( $dua->identitas, $dua->kelompok, $dua->whatsapp, $dua->email, $dua->catatan ) );
	ditolak( fn() => peminjam_baru( array( 'nama' => ' ' ) ), 'Nama peminjam wajib diisi' );
	ditolak( fn() => peminjam_baru( array( 'nama' => 'Citra', 'email' => 'bukan email' ) ), 'Email' );
	sama( 2, jumlah_log( 'tambah' ) );
} );

tes( 'Nomor WhatsApp disamakan bentuknya, yang salah ditolak', function () {
	foreach ( array( '0812-3456-7890', '+62 812 3456 7890', '6281234567890', '(0812) 3456.7890' ) as $tulisan ) {
		sama( '6281234567890', Peminjam\nomor_whatsapp( $tulisan ), $tulisan );
	}
	sama( null, Peminjam\nomor_whatsapp( ' ' ) );
	foreach ( array( '0812abc67890', 'nomor saya', '0812', '08123456789012345', '0812/3456/7890' ) as $salah ) {
		ditolak( fn() => Peminjam\nomor_whatsapp( $salah ), 'Nomor WhatsApp' );
	}
} );

tes( 'O-3 identitas ganda ditolak, tanpa identitas boleh banyak', function () {
	peminjam_baru( array( 'identitas' => 'NIM-001' ) );
	ditolak( fn() => peminjam_baru( array( 'nama' => 'Orang Lain', 'identitas' => 'NIM-001' ) ), 'Identitas "NIM-001" sudah dipakai' );
	$dua = peminjam_baru( array( 'nama' => 'Budi Contoh' ) );
	peminjam_baru( array( 'nama' => 'Citra Contoh' ) );
	ditolak( fn() => Peminjam\ubah( $dua, isian_peminjam( array( 'nama' => 'Budi Contoh', 'identitas' => 'NIM-001' ) ) ), 'sudah dipakai' );
	sama( 3, jumlah_baris( 'peminjam' ) );
} );

tes( 'O-3 nama yang sama diperingatkan, tidak digabung', function () {
	$satu = peminjam_baru( array( 'nama' => 'Andi Contoh', 'kelompok' => 'TI-1A' ) );
	ditolak( fn() => peminjam_baru( array( 'nama' => 'andi contoh' ) ), 'Sudah ada Andi Contoh (TI-1A)' );
	// Persetujuan hanya berlaku untuk nama yang diperingatkan.
	ditolak( fn() => Peminjam\tambah( isian_peminjam( array( 'nama' => 'Andi Contoh' ) ), 'Budi Contoh' ), 'Sudah ada' );
	$dua = Peminjam\tambah( isian_peminjam( array( 'nama' => 'Andi Contoh' ) ), 'Andi Contoh' );
	sama( true, $satu !== $dua );
	sama( 2, jumlah_baris( 'peminjam' ) );
	// Mengubah data lain milik orang yang namanya kembar tidak perlu diperingatkan lagi.
	Peminjam\ubah( $dua, isian_peminjam( array( 'nama' => 'Andi Contoh', 'kelompok' => 'TI-2B' ) ) );
	$tiga = peminjam_baru( array( 'nama' => 'Citra Contoh' ) );
	ditolak( fn() => Peminjam\ubah( $tiga, isian_peminjam( array( 'nama' => 'Andi Contoh' ) ) ), 'Sudah ada' );
} );

tes( 'O-3 form Serahkan menawarkan orang yang sudah ada, dan pilihannya dipakai', function () {
	$unit = unit_baru();
	$ada  = peminjam_baru( array( 'nama' => 'Andi Contoh', 'kelompok' => 'TI-1A' ) );
	$isi  = array(
		'unit_id'     => $unit,
		'peminjam'    => array( 'nama' => 'Andi Contoh' ),
		'tenggat'     => jam_form( '+3 hours' ),
		'kelengkapan' => array( $unit => isian_serahkan( $unit )['kelengkapan'] ),
	);
	$hasil = kirim_form( 'pikat_serahkan', $isi );
	sama( 'error', $hasil['jenis'] );
	sama( true, str_contains( $hasil['teks'], 'Pakai yang itu, atau simpan sebagai orang lain?' ), $hasil['teks'] );
	sama( 0, jumlah_baris( 'pinjaman' ) );

	sama( 'success', kirim_form( 'pikat_serahkan', $isi + array( 'nama_sama' => (string) $ada, 'nama_dikonfirmasi' => 'Andi Contoh' ) )['jenis'] );
	sama( 1, jumlah_baris( 'peminjam' ), 'memakai yang sudah ada' );
	sama( (string) $ada, Pinjaman\ambil( 1 )->peminjam_id );
	Pinjaman\batalkan( 1, 'Ulangi' );
	sama( 'success', kirim_form( 'pikat_serahkan', $isi + array( 'nama_sama' => 'baru', 'nama_dikonfirmasi' => 'Andi Contoh' ) )['jenis'] );
	sama( 2, jumlah_baris( 'peminjam' ), 'orang lain' );
} );

tes( 'O-2 peminjam baru dan pinjamannya tersimpan bersama', function () {
	$id = pinjam( unit_baru(), array( 'peminjam_nama' => 'Andi Contoh', 'peminjam_identitas' => 'NIM-001' ) );
	$pinjaman = Pinjaman\ambil( $id );
	$orang    = Peminjam\ambil( (int) $pinjaman->peminjam_id );
	sama( array( 'Andi Contoh', 'NIM-001' ), array( $orang->nama, $orang->identitas ) );
	sama( array( 'Andi Contoh', 'NIM-001' ), array( $pinjaman->peminjam_nama, $pinjaman->peminjam_identitas ) );
} );

tes( 'O-2 peminjam baru ikut batal kalau unitnya ternyata sudah dipinjam', function () {
	pinjam( $unit = unit_baru() );
	$log = jumlah_baris( 'log' );
	ditolak( fn() => pinjam( $unit, array( 'peminjam_nama' => 'Budi Contoh' ) ), 'baru saja dipinjam' );
	sama( 1, jumlah_baris( 'peminjam' ) );
	sama( 1, jumlah_baris( 'pinjaman' ) );
	sama( $log, jumlah_baris( 'log' ) );
} );

tes( 'Serahkan mengunci peminjam sebelum unit', function () {
	$orang  = peminjam_baru();
	$unit   = unit_baru();
	$urutan = array();
	$catat  = static function ( string $kueri ) use ( &$urutan ): string {
		if ( preg_match( '/pikat_(\w+)`.* FOR UPDATE/', $kueri, $cocok ) ) {
			$urutan[] = $cocok[1];
		}
		return $kueri;
	};
	add_filter( 'query', $catat );
	try {
		pinjam( $unit, array( 'peminjam_id' => $orang ) );
	} finally {
		remove_filter( 'query', $catat );
	}
	sama( array( 'peminjam', 'unit' ), $urutan );
} );

tes( 'Memilih peminjam sekaligus mengisi yang baru ditolak', function () {
	$orang = peminjam_baru();
	ditolak( fn() => pinjam( unit_baru(), array( 'peminjam_id' => $orang, 'peminjam_nama' => 'Budi Contoh' ) ), 'salah satu' );
	ditolak( fn() => pinjam( 1, array( 'peminjam_id' => 99 ) ), 'Peminjam tidak ditemukan' );
	sama( 0, jumlah_baris( 'pinjaman' ) );
} );

tes( 'O-4 mengubah data peminjam tidak mengubah pinjaman lama', function () {
	$id    = pinjam( unit_baru(), array( 'peminjam_nama' => 'Andi Contoh', 'peminjam_identitas' => 'NIM-001' ) );
	$orang = (int) Pinjaman\ambil( $id )->peminjam_id;
	Peminjam\ubah( $orang, isian_peminjam( array( 'nama' => 'Andi Perbaikan', 'identitas' => 'NIM-002' ) ) );
	$pinjaman = Pinjaman\ambil( $id );
	sama( array( 'Andi Contoh', 'NIM-001' ), array( $pinjaman->peminjam_nama, $pinjaman->peminjam_identitas ) );
	sama( 'Andi Perbaikan', Peminjam\ambil( $orang )->nama );
} );

tes( 'O-5 pinjaman lama bisa dihubungkan, nama tersalin tidak berubah', function () {
	$id = pinjam( unit_baru(), array( 'peminjam_nama' => 'Nama Lama' ) );
	atur_pinjaman( $id, array( 'peminjam_id' => null ) );
	sama( true, str_contains( halaman_detail( $id ), 'pikat_hubungkan_peminjam' ) );
	$orang = peminjam_baru( array( 'nama' => 'Andi Contoh' ) );
	sama( 'success', kirim_form( 'pikat_hubungkan_peminjam', array( 'id' => $id, 'peminjam_id' => $orang ) )['jenis'] );
	$pinjaman = Pinjaman\ambil( $id );
	sama( array( (string) $orang, 'Nama Lama' ), array( $pinjaman->peminjam_id, $pinjaman->peminjam_nama ) );
	sama( array( 'peminjam_id' => $orang ), data_log( 'hubungkan_peminjam' ) );
	sama( false, str_contains( halaman_detail( $id ), 'pikat_hubungkan_peminjam' ) );
	ditolak( fn() => Pinjaman\hubungkan( $id, peminjam_baru( array( 'nama' => 'Budi Contoh' ) ) ), 'sudah terhubung' );
	sama( 1, jumlah_log( 'hubungkan_peminjam' ) );
} );

tes( 'O-6 peminjam dengan tanggungan tidak bisa diarsipkan', function () {
	$orang = peminjam_baru( array( 'nama' => 'Andi Contoh' ) );
	$ganti = array( 'peminjam_id' => $orang );

	$id = pinjam( unit_baru( 'Satu' ), $ganti );
	ditolak( fn() => Peminjam\arsipkan( $orang ), 'Satu' );
	Pinjaman\nyatakan_hilang( $id, 'Tidak ketemu' );
	ditolak( fn() => Peminjam\arsipkan( $orang ), 'masih punya tanggungan' );
	terima( $id, array( 'Adaptor' => 'belum_kembali' ) + LENGKAP );
	ditolak( fn() => Peminjam\arsipkan( $orang ), 'masih punya tanggungan' );
	Penerimaan\terima_susulan( barang( $id, 'Adaptor' ) );
	// Tinggal diperiksa petugas, jadi bukan lagi urusan peminjamnya.
	sama( array(), Peminjam\tanggungan( $orang ) );
	Peminjam\arsipkan( $orang );

	sama( array(), Peminjam\daftar() );
	sama( 1, count( Peminjam\daftar( true ) ) );
	sama( 1, count( Peminjam\riwayat( $orang ) ) );
	ditolak( fn() => Peminjam\arsipkan( $orang ), 'sudah diarsipkan' );
	ditolak( fn() => Peminjam\ubah( $orang, isian_peminjam() ), 'diarsipkan' );
	ditolak( fn() => pinjam( unit_baru( 'Dua' ), $ganti ), 'diarsipkan' );
	sama( 1, jumlah_baris( 'pinjaman' ) );
} );

tes( 'Peminjam dicari dari nama, identitas, atau kelompok', function () {
	peminjam_baru( array( 'nama' => 'Andi Contoh', 'identitas' => 'NIM-001', 'kelompok' => 'TI-1A' ) );
	peminjam_baru( array( 'nama' => 'Budi 100%', 'identitas' => 'NIM-002', 'kelompok' => 'SI-2B' ) );
	$cari = static fn( $teks ) => array_column( Peminjam\daftar( false, $teks ), 'nama' );
	sama( array( 'Andi Contoh', 'Budi 100%' ), $cari( '' ) );
	sama( array( 'Andi Contoh' ), $cari( 'ANDI' ) );
	sama( array( 'Budi 100%' ), $cari( 'nim-002' ) );
	sama( array( 'Andi Contoh' ), $cari( 'TI-1' ) );
	sama( array( 'Budi 100%' ), $cari( '%' ), 'tanda persen dicari apa adanya' );
} );

tes( 'O-9 Serahkan memperlihatkan tanggungan, tapi tetap membolehkan', function () {
	$orang = peminjam_baru( array( 'nama' => 'Andi Contoh' ) );
	pinjam( unit_baru( 'Satu' ), array( 'peminjam_id' => $orang ) );
	atur_pinjaman( pinjam( unit_baru( 'Dua' ), array( 'peminjam_id' => $orang ) ), array( 'tenggat' => jam_utc( '-1 day' ) ) );
	$unit = unit_baru( 'Tiga' );
	$html = isi_halaman( fn() => Admin\tampilkan_form_serahkan() );
	sama( true, str_contains( $html, 'sedang membawa 2 unit, 1 terlambat' ) );
	pinjam( $unit, array( 'peminjam_id' => $orang ) );
	sama( 3, count( Peminjam\tanggungan( $orang ) ) );
} );

tes( 'T-1 tindak lanjut tersimpan dan hanya bisa ditambah', function () {
	$id    = pinjaman_telat();
	$janji = jam_form( '+1 day' );
	TindakLanjut\tambah( $id, 'whatsapp', 'Masih dipakai praktikum', $janji );
	TindakLanjut\tambah( $id, 'telepon', 'Tidak diangkat', '' );
	$riwayat = TindakLanjut\riwayat( $id );
	sama( array( 'Tidak diangkat', 'Masih dipakai praktikum' ), array_column( $riwayat, 'hasil' ) );
	sama( array( null, Waktu\dari_form( $janji, 'Janji' ) ), array_column( $riwayat, 'janji_kembali' ) );
	sama( (string) get_current_user_id(), $riwayat[0]->dibuat_oleh );
	foreach ( array( 'ubah', 'hapus' ) as $terlarang ) {
		sama( false, function_exists( 'Pikat\\TindakLanjut\\' . $terlarang ), $terlarang );
	}
	ditolak( fn() => TindakLanjut\tambah( $id, 'merpati', 'Terbang', '' ), 'Pilih lewat apa' );
	ditolak( fn() => TindakLanjut\tambah( $id, 'telepon', ' ', '' ), 'Hasil wajib diisi' );
	ditolak( fn() => TindakLanjut\tambah( $id, 'telepon', 'Janji kemarin', jam_form( '-1 hour' ) ), 'Janji kembali harus setelah waktu sekarang' );
	ditolak( fn() => TindakLanjut\tambah( $id, 'telepon', 'Tidak diangkat', '' ), 'baru saja disimpan' );
	sama( 2, jumlah_baris( 'tindak_lanjut' ) );
	sama( 2, jumlah_log( 'tindak_lanjut' ) );
} );

tes( 'T-2 berlaku untuk semua pinjaman kecuali yang dibatalkan', function () {
	$id = pinjam( unit_baru( 'Satu' ) );
	TindakLanjut\tambah( $id, 'langsung', 'Masih dipinjam', '' );
	Pinjaman\nyatakan_hilang( $id, 'Tidak ketemu' );
	TindakLanjut\tambah( $id, 'langsung', 'Sudah hilang', '' );
	terima( $id, LENGKAP );
	TindakLanjut\tambah( $id, 'langsung', 'Sudah diterima', '' );
	Penerimaan\periksa( $id, 'layak' );
	TindakLanjut\tambah( $id, 'langsung', 'Sudah selesai', '' );
	sama( true, str_contains( halaman_detail( $id ), 'tampil=tindak-lanjut' ) );

	$batal = pinjam( unit_baru( 'Dua' ) );
	Pinjaman\batalkan( $batal, 'Salah catat' );
	ditolak( fn() => TindakLanjut\tambah( $batal, 'langsung', 'Percuma', '' ), 'dibatalkan' );
	sama( false, str_contains( halaman_detail( $batal ), 'tampil=tindak-lanjut' ) );
	sama( 4, jumlah_baris( 'tindak_lanjut' ) );
} );

tes( 'T-3 tombol WhatsApp hanya tautan, tidak mencatat apa pun', function () {
	$orang = peminjam_baru( array( 'nama' => 'Andi Contoh', 'whatsapp' => '081234567890', 'catatan' => 'Catatan rahasia petugas' ) );
	$id    = pinjaman_telat( array( 'peminjam_id' => $orang ) );
	atur_pinjaman( $id, array( 'tenggat' => '2026-01-05 08:00:00', 'keperluan' => 'Keperluan rahasia' ) );
	TindakLanjut\tambah( $id, 'telepon', 'Hasil rahasia', '' );
	$log  = jumlah_baris( 'log' );
	$html = halaman_tindak_lanjut( $id );
	sama( 1, preg_match( '/<a[^>]*href="(https:\/\/wa\.me\/6281234567890\?text=[^"]+)"[^>]*>/', $html, $cocok ) );
	sama( true, str_contains( $cocok[0], 'target="_blank"' ) && str_contains( $cocok[0], 'rel="noopener noreferrer"' ) );
	parse_str( (string) wp_parse_url( html_entity_decode( $cocok[1] ), PHP_URL_QUERY ), $isi );
	sama( 'Halo Andi Contoh, Router 03 yang kamu pinjam tenggatnya ' . Waktu\tampil_lengkap( '2026-01-05 08:00:00' ) . '. Kapan bisa dikembalikan?', $isi['text'] );
	sama( 1, jumlah_baris( 'tindak_lanjut' ) );
	sama( $log, jumlah_baris( 'log' ) );
} );

tes( 'T-6 pesan untuk alat yang sudah diterima hanya menyebut kelengkapan yang kurang', function () {
	$orang = peminjam_baru( array( 'nama' => 'Andi Contoh', 'whatsapp' => '081234567890' ) );
	$id    = pinjam( unit_baru(), array( 'peminjam_id' => $orang ) );
	terima( $id, array( 'Adaptor' => 'rusak', 'Kabel LAN' => array( 'belum_kembali', 1 ) ), 1, 'Catatan internal' );
	$pesan = TindakLanjut\pesan_whatsapp( Pinjaman\ambil( $id ), 'Andi Contoh' );
	sama( 'Halo Andi Contoh, kelengkapan Router 03 yang belum kembali: Kabel LAN (2). Kapan bisa dikembalikan?', $pesan );
} );

tes( 'Tanggal di pesan WhatsApp memakai nama hari Indonesia', function () {
	$zona = static fn() => 'Asia/Jakarta';
	add_filter( 'pre_option_timezone_string', $zona );
	try {
		sama( 'Senin, 4 Januari 2027 15.00', Waktu\tampil_lengkap( '2027-01-04 08:00:00' ) );
		sama( 'Minggu, 10 Januari 2027 01.00', Waktu\tampil_lengkap( '2027-01-09 18:00:00' ) );
	} finally {
		remove_filter( 'pre_option_timezone_string', $zona );
	}
	sama( array( '1 menit', '59 menit', '1 jam', '23 jam', '1 hari', '3 hari' ), array_map( fn( $detik ) => Waktu\lama( $detik ), array( 5, 3599, 3600, 86399, 86400, 3 * 86400 + 5 ) ) );
} );

tes( 'Tanpa nomor WhatsApp atau tanpa data peminjam, petugas diberi langkah berikutnya', function () {
	$id   = pinjaman_telat( array( 'peminjam_nama' => 'Andi Contoh' ) );
	$html = halaman_tindak_lanjut( $id );
	sama( true, str_contains( $html, 'Nomor WhatsApp Andi Contoh belum diisi.' ) );
	sama( true, str_contains( $html, 'bagian=peminjam' ) );
	atur_pinjaman( $id, array( 'peminjam_id' => null ) );
	$html = halaman_tindak_lanjut( $id );
	sama( true, str_contains( $html, 'belum terhubung' ) );
	sama( false, str_contains( $html, 'wa.me' ) );
	TindakLanjut\tambah( $id, 'langsung', 'Tetap bisa dicatat', '' );
} );

tes( 'T-4 janji kembali tidak mengubah tenggat, statusnya tetap Terlambat', function () {
	$id    = pinjaman_telat();
	$semula = Pinjaman\ambil( $id );
	TindakLanjut\tambah( $id, 'telepon', 'Besok dikembalikan', jam_form( '+1 day' ) );
	$sesudah = Pinjaman\ambil( $id );
	sama( array( $semula->tenggat, 'dipinjam' ), array( $sesudah->tenggat, $sesudah->status ) );
	sama( 'terlambat', status( (int) $sesudah->unit_id ) );
} );

tes( 'T-5 daftar menampilkan terakhir dihubungi, janjinya, dan janji yang terlewat', function () {
	$satu = pinjaman_telat( array( 'peminjam_nama' => 'Andi Contoh' ), 'Satu' );
	$dua  = pinjaman_hilang( unit_baru( 'Dua' ), array( 'peminjam_nama' => 'Budi Contoh' ) );
	pinjam( unit_baru( 'Tiga' ), array( 'peminjam_nama' => 'Citra Contoh' ) );
	TindakLanjut\tambah( $satu, 'telepon', 'Pertama', '' );
	TindakLanjut\tambah( $satu, 'whatsapp', 'Kedua', jam_form( '+1 day' ) );
	Database\perbarui( 'tindak_lanjut', array( 'dibuat_pada' => jam_utc( '-2 hours' ) ), array( 'pinjaman_id' => $satu ) );
	$html = isi_halaman( fn() => Admin\tampilkan_daftar_pinjaman() );
	sama( true, str_contains( $html, 'Dihubungi 2 jam lalu. Janji: besok' ) );
	sama( true, str_contains( $html, 'Belum pernah dihubungi' ) );
	sama( true, str_contains( $html, 'Terlambat</span> 1 hari' ) );
	sama( array( 0, true ), array( substr_count( $html, 'tampil=tindak-lanjut' ), str_contains( halaman_detail( $satu ), 'tampil=tindak-lanjut' ) ), 'tombolnya di detail' );
	sama( false, str_contains( $html, 'Janji terlewat' ) );

	TindakLanjut\tambah( $dua, 'langsung', 'Janji', jam_form( '+1 day' ) );
	Database\perbarui( 'tindak_lanjut', array( 'janji_kembali' => jam_utc( '-1 hour' ) ), array( 'pinjaman_id' => $dua ) );
	sama( true, str_contains( isi_halaman( fn() => Admin\tampilkan_daftar_pinjaman() ), 'Janji terlewat' ) );
} );

tes( 'Jumlah kueri di daftar tidak bertambah mengikuti jumlah baris', function () {
	global $wpdb;
	$hitung = static function () use ( $wpdb ): int {
		$awal = $wpdb->num_queries;
		isi_halaman( fn() => Admin\tampilkan_daftar_pinjaman() );
		return $wpdb->num_queries - $awal;
	};
	TindakLanjut\tambah( pinjaman_telat( array(), 'Nol' ), 'telepon', 'Isi', '' );
	$hitung();
	$satu = $hitung();
	foreach ( range( 1, 5 ) as $i ) {
		TindakLanjut\tambah( pinjaman_telat( array(), 'Unit ' . $i ), 'telepon', 'Isi', '' );
	}
	sama( $satu, $hitung() );
} );

tes( 'Konfirmasi hilang memperlihatkan usaha menghubungi', function () {
	$id = pinjaman_telat();
	TindakLanjut\tambah( $id, 'telepon', 'Tiga kali tidak diangkat', '' );
	sama( true, str_contains( isi_halaman( fn() => Admin\tampilkan_form_hilang( $id ) ), 'Tiga kali tidak diangkat' ) );
} );

tes( 'Nama dan catatan berisi script atau & tampil sebagai teks dan tidak merusak tautan', function () {
	$jahat = '<script>alert(1)</script> & "Dua" #1';
	$orang = peminjam_baru( array( 'nama' => $jahat, 'identitas' => $jahat, 'kelompok' => $jahat, 'whatsapp' => '081234567890', 'catatan' => $jahat ) );
	$id    = pinjaman_telat( array( 'peminjam_id' => $orang ) );
	TindakLanjut\tambah( $id, 'telepon', $jahat, '' );
	unit_baru( 'Kosong' );
	$halaman = array(
		'daftar pinjaman' => isi_halaman( fn() => Admin\tampilkan_daftar_pinjaman() ),
		'detail pinjaman' => halaman_detail( $id ),
		'tindak lanjut'   => halaman_tindak_lanjut( $id ),
		'serahkan'        => isi_halaman( fn() => Admin\tampilkan_form_serahkan() ),
		'daftar peminjam' => isi_halaman( fn() => Admin\tampilkan_daftar_peminjam() ),
		'detail peminjam' => isi_halaman( fn() => Admin\tampilkan_peminjam( $orang ) ),
		'ubah peminjam'   => isi_halaman( fn() => Admin\tampilkan_form_peminjam( $orang ) ),
		'arsip peminjam'  => isi_halaman( fn() => Admin\tampilkan_arsip_peminjam( $orang ) ),
		'konfirmasi'      => isi_halaman( fn() => Admin\tampilkan_form_hilang( $id ) ),
	);
	foreach ( $halaman as $nama => $html ) {
		sama( false, str_contains( $html, '<script>alert' ), 'script mentah di ' . $nama );
		sama( true, str_contains( $html, '&lt;script&gt;alert' ), 'teks di ' . $nama );
	}
	sama( 1, preg_match( '/href="(https:\/\/wa\.me\/[^"]+)"/', $halaman['tindak lanjut'], $cocok ) );
	$alamat = html_entity_decode( $cocok[1] );
	parse_str( (string) wp_parse_url( $alamat, PHP_URL_QUERY ), $isi );
	sama( array( 'text' ), array_keys( $isi ) );
	sama( null, wp_parse_url( $alamat, PHP_URL_FRAGMENT ) );
	sama( true, str_starts_with( $isi['text'], 'Halo ' . $jahat . ', Router 03' ), $isi['text'] );
} );

tes( 'Log Paket A hanya berisi ID', function () {
	global $wpdb;
	$orang = peminjam_baru( array( 'nama' => 'Nama Rahasia', 'identitas' => 'NIM-RHS', 'whatsapp' => '081234567890', 'email' => 'rahasia@example.com', 'catatan' => 'Catatan rahasia' ) );
	Peminjam\ubah( $orang, isian_peminjam( array( 'nama' => 'Nama Rahasia', 'whatsapp' => '081234567891' ) ) );
	$id = pinjam( unit_baru(), array( 'peminjam_id' => $orang ) );
	TindakLanjut\tambah( $id, 'telepon', 'Isi rahasia', jam_form( '+1 day' ) );
	Pinjaman\batalkan( $id, 'Salah catat' );
	Peminjam\arsipkan( $orang );
	$isi = strtolower( implode( "\n", $wpdb->get_col( $wpdb->prepare( 'SELECT CONCAT_WS(" ", aksi, objek, data) FROM %i', Database\tabel( 'log' ) ) ) ) );
	foreach ( array( 'rahasia', 'rhs', '62812', '0812', '@' ) as $bocor ) {
		sama( false, str_contains( $isi, $bocor ), $bocor );
	}
	foreach ( array( 'tambah peminjam', 'ubah peminjam', 'arsipkan peminjam', 'tindak_lanjut pinjaman' ) as $aksi ) {
		sama( true, str_contains( $isi, $aksi ), $aksi );
	}
} );

tes( 'Detail peminjam menampilkan tanggungan dan ketepatan riwayatnya', function () {
	$orang = peminjam_baru( array( 'nama' => 'Andi Contoh', 'whatsapp' => '081234567890' ) );
	$telat = pinjaman_telat( array( 'peminjam_id' => $orang ), 'Satu' );
	terima( $telat, LENGKAP );
	Penerimaan\periksa( $telat, 'layak' );
	$tepat = pinjam( unit_baru( 'Dua' ), array( 'peminjam_id' => $orang ) );
	terima( $tepat, LENGKAP );
	Penerimaan\periksa( $tepat, 'layak' );
	pinjam( unit_baru( 'Tiga' ), array( 'peminjam_id' => $orang ) );
	$html = isi_halaman( fn() => Admin\tampilkan_peminjam( $orang ) );
	foreach ( array( 'Satu', 'Dua', 'Tiga', 'Terlambat', 'Tepat waktu', 'sedang membawa 1 unit', '+6281234567890' ) as $teks ) {
		sama( true, str_contains( $html, $teks ), $teks );
	}
} );

tes( 'O-3 jawaban untuk nama lama tidak berlaku setelah namanya diganti', function () {
	$unit = unit_baru();
	$andi = peminjam_baru( array( 'nama' => 'Andi Contoh' ) );
	peminjam_baru( array( 'nama' => 'Budi Contoh' ) );
	$isi = array(
		'unit_id'           => $unit,
		'peminjam'          => array( 'nama' => 'Budi Contoh' ),
		'nama_dikonfirmasi' => 'Andi Contoh',
		'tenggat'           => jam_form( '+3 hours' ),
		'kelengkapan'       => array( $unit => isian_serahkan( $unit )['kelengkapan'] ),
	);
	foreach ( array( (string) $andi, 'baru' ) as $jawaban ) {
		$hasil = kirim_form( 'pikat_serahkan', $isi + array( 'nama_sama' => $jawaban ) );
		sama( true, str_contains( $hasil['teks'], 'Budi Contoh' ), $jawaban . ': ' . $hasil['teks'] );
		sama( 0, jumlah_baris( 'pinjaman' ), $jawaban );
	}
} );

tes( 'Form Peminjam menambah, memperingatkan nama sama, mengubah, dan mengarsipkan', function () {
	$isi = array( 'peminjam' => array( 'nama' => 'Andi Contoh', 'whatsapp' => '0812-3456-7890' ) );
	sama( 'success', kirim_form( 'pikat_simpan_peminjam', $isi )['jenis'] );

	$kembar = kirim_form( 'pikat_simpan_peminjam', $isi );
	sama( 'error', $kembar['jenis'] );
	sama( '0812-3456-7890', $kembar['isian']['peminjam']['whatsapp'], 'isian dikembalikan' );
	$pasti = array( 'nama_sama' => 'baru', 'nama_dikonfirmasi' => 'Andi Contoh' );
	sama( 'success', kirim_form( 'pikat_simpan_peminjam', $isi + $pasti )['jenis'] );
	sama( 2, jumlah_baris( 'peminjam' ) );

	sama( 'success', kirim_form( 'pikat_simpan_peminjam', array( 'id' => 2, 'peminjam' => array( 'nama' => 'Budi Contoh' ) ) )['jenis'] );
	sama( 'Budi Contoh', Peminjam\ambil( 2 )->nama );
	sama( 'success', kirim_form( 'pikat_arsipkan_peminjam', array( 'id' => 2 ) )['jenis'] );
	sama( false, null === Peminjam\ambil( 2 )->diarsipkan_pada );
} );
