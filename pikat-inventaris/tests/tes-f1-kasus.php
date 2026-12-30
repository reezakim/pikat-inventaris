<?php
/**
 * Paket F: membuka, mengurus, dan menutup kasus kerusakan. Datanya karangan.
 */

namespace Pikat\Tes;

use Pikat\Database;
use Pikat\Gagal;
use Pikat\Kasus;
use Pikat\Penerimaan;
use Pikat\Pinjaman;
use Pikat\Unit;

defined( 'ABSPATH' ) || exit;

/** Pinjaman yang sudah diterima lengkap dan tinggal diperiksa. */
function tinggal_diperiksa( int $unit, array $ganti = array() ): int {
	$id = pinjam( $unit, $ganti );
	terima( $id, LENGKAP );
	return $id;
}

/** @return array{int, int, int} ID kasus, unit, dan pinjamannya. */
function kasus_pinjaman( array $ganti = array(), string $nomor = 'Router 03' ): array {
	$unit     = unit_baru( $nomor );
	$pinjaman = tinggal_diperiksa( $unit, $ganti );
	return array( Penerimaan\periksa( $pinjaman, 'rusak', RUSAK ), $unit, $pinjaman );
}

/** M-7: unit aktif berkondisi rusak selalu punya satu kasus terbuka, dan sebaliknya. */
function periksa_m7( string $soal = '' ): void {
	global $wpdb;
	foreach ( isi_tabel( 'unit' ) as $unit ) {
		$terbuka = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE unit_id = %d AND status = 'terbuka'", Database\tabel( 'kasus' ), $unit['id'] ) );
		$rusak   = 'rusak' === $unit['kondisi'] && null === $unit['diarsipkan_pada'];
		sama( $rusak ? 1 : 0, $terbuka, "$soal kasus terbuka untuk {$unit['nomor']}" );
	}
	foreach ( isi_tabel( 'kasus' ) as $kasus ) {
		sama( 'terbuka' === $kasus['status'] ? $kasus['unit_id'] : null, $kasus['kunci_unit_id'], "$soal kunci kasus {$kasus['id']}" );
	}
}

/** Isi semua tabel yang bisa berubah karena kasus. */
function keadaan_kasus(): array {
	return array_map( __NAMESPACE__ . '\\isi_tabel', array( 'unit', 'pinjaman', 'kasus', 'kasus_catatan', 'kasus_foto', 'log' ) );
}

tes( 'Pembaruan dari versi 10: unit rusak mendapat satu kasus, unit lain tidak, dan aman diulang', function () {
	global $wpdb;
	$dipinjam = unit_baru( 'Satu' );
	$pertama  = tinggal_diperiksa( $dipinjam );
	Penerimaan\periksa( $pertama, 'layak' );
	atur_pinjaman( $pertama, array( 'hasil_periksa' => 'rusak' ) );
	$kedua = tinggal_diperiksa( $dipinjam );
	Penerimaan\periksa( $kedua, 'layak' );
	atur_pinjaman( $kedua, array( 'hasil_periksa' => 'rusak', 'diperiksa_pada' => '2026-01-02 03:04:05', 'diperiksa_oleh' => 77 ) );
	Penerimaan\periksa( tinggal_diperiksa( $dipinjam ), 'layak' );
	$tanpa = unit_baru( 'Dua' );
	$baik  = unit_baru( 'Tiga' );
	$arsip = unit_baru( 'Empat' );
	Unit\arsipkan( $arsip );
	foreach ( array( $dipinjam, $tanpa, $arsip ) as $id ) {
		Database\perbarui( 'unit', array( 'kondisi' => 'rusak' ), array( 'id' => $id ) );
	}
	$unit = isi_tabel( 'unit' );
	$wpdb->query( $wpdb->prepare( 'DROP TABLE %i, %i, %i', Database\tabel( 'kasus' ), Database\tabel( 'kasus_catatan' ), Database\tabel( 'kasus_foto' ) ) );

	sama( Database\VERSI, perbarui_dari( '10' ) );
	$kasus = isi_tabel( 'kasus' );
	sama( array( (string) $dipinjam, (string) $tanpa ), array_column( $kasus, 'unit_id' ) );
	$satu = $kasus[0];
	sama( array( (string) $kedua, '2026-01-02 03:04:05', '77', 'belum_jelas', 'terbuka' ), array( $satu['pinjaman_id'], $satu['dibuka_pada'], $satu['dibuka_oleh'], $satu['penyebab'], $satu['status'] ) );
	sama( 'Dicatat sebelum ada laporan kerusakan. Lihat catatan pinjamannya.', $satu['kerusakan'] );
	sama( array( null, '0' ), array( $kasus[1]['pinjaman_id'], $kasus[1]['dibuka_oleh'] ) );
	sama( $unit, isi_tabel( 'unit' ) );
	periksa_m7();
	sama( array(), Surat::ambil() );

	$keadaan = keadaan_kasus();
	sama( Database\VERSI, perbarui_dari( '10' ) );
	sama( $keadaan, keadaan_kasus(), 'dijalankan lagi' );
	Kasus\tutup( (int) $satu['id'], 'diperbaiki', 'Sudah diganti' );
	sama( Database\VERSI, perbarui_dari( '10' ) );
	sama( 2, jumlah_baris( 'kasus' ), 'yang sudah ditutup tidak dibuat lagi' );
} );

tes( 'M-1 periksa Rusak membuka kasus, dan tanpa kerusakan atau penyebab ditolak', function () {
	$unit = unit_baru();
	$id   = tinggal_diperiksa( $unit );
	foreach ( array(
		array( array(), 'Kerusakan' ),
		array( array( 'kerusakan' => '  ' ) + RUSAK, 'Kerusakan' ),
		array( array( 'kerusakan' => str_repeat( 'a', 2001 ) ) + RUSAK, '2000' ),
		array( array( 'penyebab' => '' ) + RUSAK, 'penyebab' ),
		array( array( 'penyebab' => 'disengaja' ) + RUSAK, 'penyebab' ),
	) as list( $isian, $pesan ) ) {
		ditolak( fn() => Penerimaan\periksa( $id, 'rusak', $isian ), $pesan );
		sama( array( 'diterima', 'perlu_dicek', 0 ), array( Pinjaman\ambil( $id )->status, status( $unit ), jumlah_baris( 'kasus' ) ) );
	}
	$kasus = Kasus\ambil( Penerimaan\periksa( $id, 'rusak', array( 'kerusakan' => str_repeat( 'é', 2000 ) ) + RUSAK ) );
	sama( array( (string) $unit, (string) $id, 'pemakaian', 'terbuka' ), array( $kasus->unit_id, $kasus->pinjaman_id, $kasus->penyebab, $kasus->status ) );
	sama( array( 'selesai', 'rusak' ), array( Pinjaman\ambil( $id )->status, status( $unit ) ) );
	ditolak( fn() => pinjam( $unit ), 'rusak' );
	periksa_m7();
} );

tes( 'Periksa Layak mengabaikan isian kerusakan', function () {
	$unit = unit_baru();
	sama( 0, Penerimaan\periksa( tinggal_diperiksa( $unit ), 'layak', array( 'kerusakan' => str_repeat( 'a', 3000 ), 'penyebab' => 'ngawur' ) ) );
	sama( array( 'tersedia', 0 ), array( status( $unit ), jumlah_baris( 'kasus' ) ) );
} );

tes( 'M-2 M-10 lapor tanpa pinjaman, dan ditolak selama unitnya sedang diurus', function () {
	$unit  = unit_baru( 'RTR-01' );
	$kasus = Kasus\ambil( Kasus\buka( $unit, RUSAK ) );
	sama( array( null, 'rusak' ), array( $kasus->pinjaman_id, status( $unit ) ) );
	ditolak( fn() => Kasus\buka( $unit, RUSAK ), 'RTR-01 sudah punya laporan kerusakan yang masih terbuka.' );
	ditolak( fn() => Kasus\buka( 999, RUSAK ), 'tidak ditemukan' );
	$lapor = fn( int $id ) => Kasus\buka( $id, RUSAK );
	$dibawa = unit_baru( 'RTR-02' );
	$id     = pinjam( $dibawa );
	ditolak( fn() => $lapor( $dibawa ), 'pinjaman berjalan' );
	terima( $id, LENGKAP );
	ditolak( fn() => $lapor( $dibawa ), 'pinjaman berjalan' );
	pinjaman_hilang( $raib = unit_baru( 'RTR-03' ) );
	ditolak( fn() => $lapor( $raib ), 'pinjaman berjalan' );
	ditolak( fn() => $lapor( satu_disiapkan()[2] ), 'pinjaman berjalan' );
	Unit\arsipkan( $arsip = unit_baru( 'RTR-04' ) );
	ditolak( fn() => $lapor( $arsip ), 'diarsipkan' );
	ditolak( fn() => Kasus\buka( $baik = unit_baru( 'RTR-05' ), array( 'kerusakan' => '' ) + RUSAK ), 'Kerusakan' );
	sama( 1, jumlah_baris( 'kasus' ) );
	periksa_m7();
} );

tes( 'M-3 diperbaiki membuat unitnya baik lagi, dan tetap Salah tempat kalau belum pulang', function () {
	$unit = unit_baru();
	$id   = pinjam( $unit );
	terima( $id, LENGKAP, 2 );
	$kasus = Penerimaan\periksa( $id, 'rusak', RUSAK );
	ditolak( fn() => Kasus\tutup( $kasus, 'diperbaiki', ' ' ), 'Hasil' );
	ditolak( fn() => Kasus\tutup( $kasus, 'diperbaiki', str_repeat( 'a', 2001 ) ), '2000' );
	ditolak( fn() => Kasus\tutup( $kasus, 'terbuka', 'Selesai' ), 'Pilih' );
	ditolak( fn() => Kasus\tutup( 999, 'diperbaiki', 'Selesai' ), 'tidak ditemukan' );
	sama( 'rusak', status( $unit ) );
	Kasus\tutup( $kasus, 'diperbaiki', 'Layarnya diganti' );
	$isi = Kasus\ambil( $kasus );
	sama( array( 'diperbaiki', 'Layarnya diganti', null, (string) get_current_user_id() ), array( $isi->status, $isi->hasil, $isi->kunci_unit_id, $isi->ditutup_oleh ) );
	sama( 'salah_tempat', status( $unit ) );
	Unit\sudah_pulang( $unit );
	sama( 'tersedia', status( $unit ) );
	pinjam( $unit );
	periksa_m7();
} );

tes( 'M-3 tidak diperbaiki mengarsipkan unitnya, dan kondisinya tetap rusak', function () {
	$unit  = unit_baru();
	$kasus = Kasus\buka( $unit, RUSAK );
	Kasus\tutup( $kasus, 'tidak_diperbaiki', 'Suku cadangnya tidak ada' );
	$isi = Unit\ambil( $unit );
	sama( array( 'rusak', true, 'diarsipkan' ), array( $isi->kondisi, null !== $isi->diarsipkan_pada, status( $unit ) ) );
	sama( 1, jumlah_log( 'arsipkan' ) );
	periksa_m7();
} );

tes( 'M-9 unit yang punya kasus terbuka tidak bisa diarsipkan langsung', function () {
	$unit  = unit_baru();
	$kasus = Kasus\buka( $unit, RUSAK );
	ditolak( fn() => Unit\arsipkan( $unit ), 'Tidak diperbaiki' );
	sama( null, Unit\ambil( $unit )->diarsipkan_pada );
	Kasus\tutup( $kasus, 'diperbaiki', 'Beres' );
	Unit\arsipkan( $unit );
} );

tes( 'M-11 kasus yang sudah ditutup menolak catatan, pesan, dan penutupan kedua', function () {
	$orang = peminjam_baru();
	foreach ( array( 'diperbaiki', 'tidak_diperbaiki' ) as $ke => $status ) {
		list( $id, $unit ) = kasus_pinjaman( array( 'peminjam_id' => $orang ), 'RTR-0' . $ke );
		Kasus\tambah_catatan( $id, 'Dibawa ke bengkel' );
		Kasus\kirim_pesan( $id, 'Datang ke lab ya' );
		Kasus\tutup( $id, $status, 'Selesai' );
		$keadaan = keadaan_kasus();
		foreach ( array(
			fn() => Kasus\tambah_catatan( $id, 'Lagi' ),
			fn() => Kasus\kirim_pesan( $id, 'Lagi' ),
			fn() => Kasus\tutup( $id, 'diperbaiki', 'Lagi' ),
			fn() => Kasus\tutup( $id, 'tidak_diperbaiki', 'Lagi' ),
		) as $lagi ) {
			ditolak( $lagi, 'sudah ditutup' );
		}
		sama( $keadaan, keadaan_kasus() );
	}
	$lagi = Kasus\buka( 1, RUSAK );
	sama( array( $lagi, 1 ), array_map( 'intval', array_column( Kasus\milik_unit( 1 ), 'id' ) ), 'rusak lagi berarti kasus baru' );
} );

tes( 'M-4 catatan dan pesan disimpan berurutan, wajib berisi, dan tidak kembar karena tombol tertekan dua kali', function () {
	list( $id ) = kasus_pinjaman( array( 'peminjam_id' => peminjam_baru() ) );
	foreach ( array( 'tambah_catatan', 'kirim_pesan' ) as $nama ) {
		$fungsi = 'Pikat\\Kasus\\' . $nama;
		ditolak( fn() => $fungsi( $id, " \n" ), 'wajib diisi' );
		ditolak( fn() => $fungsi( $id, str_repeat( 'a', 2001 ) ), '2000' );
		ditolak( fn() => $fungsi( 999, 'Halo' ), 'tidak ditemukan' );
		$fungsi( $id, 'Teks yang sama' );
		ditolak( fn() => $fungsi( $id, 'Teks yang sama' ), 'baru saja disimpan' );
	}
	Kasus\tambah_catatan( $id, 'Yang lain' );
	sama( array( array( 'Teks yang sama', '0' ), array( 'Teks yang sama', '1' ), array( 'Yang lain', '0' ) ), array_map( fn( $c ) => array( $c->isi, $c->untuk_peminjam ), Kasus\catatan( $id ) ) );
} );

tes( 'M-13 pesan ditolak kalau tidak ada peminjam yang terhubung', function () {
	$tanpa = Kasus\buka( unit_baru( 'Satu' ), RUSAK );
	ditolak( fn() => Kasus\kirim_pesan( $tanpa, 'Halo' ), 'tidak terhubung' );
	list( $lama, , $pinjaman ) = kasus_pinjaman( array(), 'Dua' );
	atur_pinjaman( $pinjaman, array( 'peminjam_id' => null ) );
	ditolak( fn() => Kasus\kirim_pesan( $lama, 'Halo' ), 'tidak terhubung' );
	Kasus\tambah_catatan( $tanpa, 'Boleh' );
	sama( 1, jumlah_baris( 'kasus_catatan' ) );
} );

tes( 'Pesan untuk satu orang berisi pesannya saja, dan tidak pernah milik orang lain', function () {
	$andi = peminjam_baru( array( 'nama' => 'Contoh Andi', 'identitas' => 'A-1' ) );
	$budi = peminjam_baru( array( 'nama' => 'Contoh Budi', 'identitas' => 'B-1' ) );
	list( $satu, , $pinjaman ) = kasus_pinjaman( array( 'peminjam_id' => $andi ), 'Satu' );
	list( $dua )               = kasus_pinjaman( array( 'peminjam_id' => $budi ), 'Dua' );
	Kasus\tambah_catatan( $satu, 'Catatan rahasia' );
	Kasus\kirim_pesan( $satu, 'Pesan Andi satu' );
	Kasus\kirim_pesan( $satu, 'Pesan Andi dua' );
	Kasus\kirim_pesan( $dua, 'Pesan Budi' );
	$pesan = Kasus\pesan_untuk( $andi );
	sama( array( $pinjaman ), array_keys( $pesan ) );
	sama( array( 'Pesan Andi satu', 'Pesan Andi dua' ), array_column( $pesan[ $pinjaman ], 'isi' ) );
	sama( array( 'dibuat_pada', 'isi', 'pinjaman_id' ), array_keys( (array) ( fn( $p ) => ( ksort( $p ) ? $p : $p ) )( (array) $pesan[ $pinjaman ][0] ) ), 'hanya yang boleh dibaca peminjam' );
	sama( array(), Kasus\pesan_untuk( 999 ) );
} );

tes( 'Kalau log-nya gagal ditulis, tidak ada kasus, perubahan kondisi, atau arsip yang tersimpan', function () {
	$orang      = peminjam_baru();
	list( $id ) = kasus_pinjaman( array( 'peminjam_id' => $orang ), 'Satu' );
	$bebas      = unit_baru( 'Dua' );
	$periksa    = tinggal_diperiksa( unit_baru( 'Tiga' ) );
	$keadaan    = keadaan_kasus();
	dengan_log_rusak( function () use ( $id, $bebas, $periksa ) {
		foreach ( array(
			'buka'    => fn() => Kasus\buka( $bebas, RUSAK ),
			'periksa' => fn() => Penerimaan\periksa( $periksa, 'rusak', RUSAK ),
			'baik'    => fn() => Kasus\tutup( $id, 'diperbaiki', 'Beres' ),
			'arsip'   => fn() => Kasus\tutup( $id, 'tidak_diperbaiki', 'Beres' ),
			'catatan' => fn() => Kasus\tambah_catatan( $id, 'Catatan' ),
			'pesan'   => fn() => Kasus\kirim_pesan( $id, 'Pesan' ),
		) as $kerja ) {
			ditolak( $kerja, 'belum tersimpan' );
		}
	} );
	sama( $keadaan, keadaan_kasus() );
} );

tes( 'U-1 log kasus berisi ID dan status, tanpa teksnya', function () {
	$orang      = peminjam_baru( array( 'nama' => 'Contoh Rahasia' ) );
	list( $id, $unit, $pinjaman ) = kasus_pinjaman( array( 'peminjam_id' => $orang ) );
	Kasus\tambah_catatan( $id, 'Catatan internal' );
	Kasus\kirim_pesan( $id, 'Pesan petugas' );
	Kasus\tutup( $id, 'diperbaiki', 'Diganti baru' );
	sama( array( 'unit_id' => $unit, 'pinjaman_id' => $pinjaman ), data_log( 'buka_kasus' ) );
	sama( array( 'status' => 'diperbaiki' ), data_log( 'tutup_kasus' ) );
	sama( array( 1, 1 ), array( jumlah_log( 'catat_kasus' ), jumlah_log( 'pesan_kasus' ) ) );
	sama( 0, preg_match( '/retak|internal|Pesan petugas|Diganti|Rahasia|pemakaian/', semua_log() ) );
} );

tes( 'Daftar kasus: saringan, pencarian, halaman, urutan, dan jumlahnya', function () {
	$id = array();
	foreach ( array( 'RTR-01', 'RTR-02', 'RTR-03' ) as $ke => $nomor ) {
		$id[] = Kasus\buka( unit_baru( $nomor ), RUSAK );
		Database\perbarui( 'kasus', array( 'dibuka_pada' => jam_utc( '-' . ( $ke + 1 ) . ' days' ) ), array( 'id' => $id[ $ke ] ) );
	}
	$nomor = fn( string $saring, string $cari = '', int $hal = 1 ) => array_column( Kasus\daftar( $saring, $cari, $hal ), 'nomor' );
	sama( array( 'RTR-03', 'RTR-02', 'RTR-01' ), $nomor( 'terbuka' ), 'terlama dulu' );
	sama( 3, Kasus\jumlah_terbuka() );
	Kasus\tutup( $id[0], 'diperbaiki', 'Beres' );
	Kasus\tutup( $id[2], 'tidak_diperbaiki', 'Beres' );
	sama( array( array( 'RTR-02' ), array( 'RTR-03', 'RTR-01' ) ), array( $nomor( 'terbuka' ), $nomor( 'selesai' ) ) );
	sama( array( 'RTR-01' ), $nomor( 'selesai', 'tr-01' ) );
	sama( array( 'RTR-03', 'RTR-01' ), $nomor( 'selesai', 'router' ), 'nama barang' );
	sama( array(), $nomor( 'selesai', '%' ), 'tanda persen bukan pencari' );
	sama( array( 1, 2, 1 ), array( Kasus\jumlah_terbuka(), Kasus\jumlah( 'selesai' ), Kasus\jumlah( 'selesai', 'RTR-01' ) ) );
	sama( array(), $nomor( 'selesai', '', 2 ) );
} );

tes( 'M-7 tetap benar setelah rangkaian acak pinjam, terima, periksa, lapor, dan tutup', function () {
	global $wpdb;
	mt_srand( 60 );
	$nomor    = 0;
	$berhasil = array();
	foreach ( range( 1, 4 ) as $ke ) {
		unit_baru( 'Acak ' . ++$nomor );
	}
	$pilih = static function ( string $tabel ) use ( $wpdb ): int {
		// Empat unit aktif ditambah satu yang sudah diarsipkan, supaya yang ditolak ikut dicoba.
		$urutan = 'unit' === $tabel ? 'diarsipkan_pada IS NULL DESC, id DESC' : 'id DESC';
		$id     = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i ORDER BY $urutan LIMIT 5", Database\tabel( $tabel ) ) );
		return $id ? (int) $id[ mt_rand( 0, count( $id ) - 1 ) ] : 0;
	};
	$aksi  = array(
		'pinjam'     => fn() => pinjam( $pilih( 'unit' ) ),
		'terima'     => fn() => terima( $pilih( 'pinjaman' ), LENGKAP, mt_rand( 1, 2 ) ),
		'layak'      => fn() => Penerimaan\periksa( $pilih( 'pinjaman' ), 'layak' ),
		'rusak'      => fn() => Penerimaan\periksa( $pilih( 'pinjaman' ), 'rusak', RUSAK ),
		'lapor'      => fn() => Kasus\buka( $pilih( 'unit' ), RUSAK ),
		'diperbaiki' => fn() => Kasus\tutup( $pilih( 'kasus' ), 'diperbaiki', 'Beres' ),
		'dibuang'    => fn() => Kasus\tutup( $pilih( 'kasus' ), 'tidak_diperbaiki', 'Beres' ),
		'arsip'      => fn() => Unit\arsipkan( $pilih( 'unit' ) ),
		'pulang'     => fn() => Unit\sudah_pulang( $pilih( 'unit' ) ),
	);
	for ( $i = 0; $i < 600; $i++ ) {
		$nama = array_keys( $aksi )[ mt_rand( 0, count( $aksi ) - 1 ) ];
		try {
			$aksi[ $nama ]();
			$berhasil[ $nama ] = ( $berhasil[ $nama ] ?? 0 ) + 1;
		} catch ( Gagal $e ) {
			// Yang ditolak memang bagian dari rangkaiannya.
			unset( $e );
		}
		if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE diarsipkan_pada IS NULL', Database\tabel( 'unit' ) ) ) < 4 ) {
			unit_baru( 'Acak ' . ++$nomor );
		}
		periksa_m7( "langkah $i ($nama)" );
	}
	sama( array(), array_diff( array_keys( $aksi ), array_keys( $berhasil ) ), 'setiap aksi pernah berhasil' );
} );

tes( 'Sisa P59: menyetujui alat dan kabel menyebut keduanya', function () {
	$router = jenis_diajukan( 'Router', 1 );
	$kabel  = kabel( 305 )[0];
	$orang  = peminjam_baru();
	$setuju = function ( int $meter ) use ( $orang, $router, $kabel ): string {
		$id = ajukan( $orang, array( $router => 1, $kabel => 20 ) );
		return petugas_kirim( 'pikat_setujui', array( 'id' => $id, 'unit' => unit_jenis( $router ), 'tenggat' => jam_form( '+1 day' ), 'beri' => array( isi_untuk( $id, $kabel ) => (string) $meter ) ) )['teks'];
	};
	memuat( $setuju( 15 ), array( '1 unit disiapkan', '15 meter Kabel UTP' ) );
	Pinjaman\batalkan( 1, 'Salah' );
	memuat( $setuju( 0 ), array( '1 unit disiapkan' ), array( 'Kabel UTP' ) );
} );
