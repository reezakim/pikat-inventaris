<?php
/**
 * Paket E: barang habis pakai di dalam pengajuan, dari katalog sampai diterima. Datanya karangan.
 */

namespace Pikat\Tes;

use Pikat\Database;
use Pikat\Peminjam;
use Pikat\Pengajuan;
use Pikat\Pinjaman;
use Pikat\Publik;
use Pikat\Status;
use Pikat\Stok;
use Pikat\Unit;

defined( 'ABSPATH' ) || exit;

/** @return int ID isi pengajuan untuk jenis ini. */
function isi_untuk( int $pengajuan, int $jenis ): int {
	return (int) array_column( Pengajuan\ambil( $pengajuan )->isi, 'id', 'jenis_id' )[ $jenis ];
}

function status_pengajuan( int $id ): string {
	return Pengajuan\hitung_status( Pengajuan\ambil( $id ) );
}

/** Pengajuan kabel saja yang sudah disetujui. @return array{int, int} ID pengajuan dan ID isinya. */
function kabel_disetujui( int $orang, int $jenis, int $jumlah = 20, int $disetujui = 0 ): array {
	$id  = ajukan( $orang, array( $jenis => $jumlah ), array( 'tenggat' => '' ) );
	$isi = isi_untuk( $id, $jenis );
	Pengajuan\setujui( $id, array(), '', array( $isi => $disetujui ? $disetujui : $jumlah ) );
	return array( $id, $isi );
}

function buka_peminjam( int $orang, array $alamat ): string {
	return sebagai_peminjam( $orang, fn() => buka_situs( $alamat ) );
}

function memuat( string $html, array $ada, array $tidak = array() ): void {
	foreach ( $ada as $satu ) {
		sama( true, str_contains( $html, $satu ), "harus ada: $satu" );
	}
	foreach ( $tidak as $satu ) {
		sama( false, str_contains( $html, $satu ), "tidak boleh ada: $satu" );
	}
}

tes( 'Transaksi bersarang melempar LogicException, dan transaksi luarnya dibatalkan', function () {
	$lempar = null;
	try {
		Database\transaksi( function () {
			Database\sisip( 'tempat', array( 'nama' => 'Luar' ) );
			Database\transaksi( fn() => Database\sisip( 'tempat', array( 'nama' => 'Dalam' ) ) );
		} );
	} catch ( \LogicException $e ) {
		$lempar = $e;
	}
	sama( array( true, 0 ), array( $lempar instanceof \LogicException, jumlah_baris( 'tempat' ) ) );
	sama( 7, Database\transaksi( fn() => 7 ), 'yang berikutnya tetap bisa' );
	ditolak( fn() => Database\transaksi( fn() => throw new \Pikat\Gagal( 'x' ) ), 'x' );
	sama( 7, Database\transaksi( fn() => 7 ), 'juga setelah yang gagal' );
} );

tes( 'S-4 30 meter kabel dan 2 router diajukan bersama, sedangkan 21 router tetap ditolak', function () {
	$router = jenis_diajukan( 'Router', 25 );
	$kabel  = kabel( 305 )[0];
	$orang  = peminjam_baru();
	$isi    = Pengajuan\ambil( ajukan( $orang, array( $router => 2, $kabel => 30 ) ) )->isi;
	sama( array( array( '2', null ), array( '30', 'meter' ) ), array_map( fn( $b ) => array( $b->jumlah_diminta, $b->satuan ), $isi ) );
	sama( '2 Router, 30 meter Kabel UTP', Pengajuan\ringkas_isi( $isi ) );
	sama( 3, Pengajuan\jumlah_barang( $isi ), 'kabelnya dihitung satu barang' );
	$khusus = peminjam_baru( array( 'nama' => 'Contoh Khusus', 'golongan' => 'khusus' ) );
	ditolak( fn() => ajukan( $khusus, array( $router => 21 ) ), 'paling banyak 20 unit' );
	ditolak( fn() => ajukan( $khusus, array( $router => 21, $kabel => 1 ) ), 'paling banyak 20 unit' );
	ajukan( $khusus, array( $router => 20, $kabel => 5000 ) );
	sama( 2, jumlah_baris( 'pengajuan' ) );
} );

tes( 'S-5 tenggat hanya wajib kalau ada alat, dan tanpa alat disimpan kosong apa pun yang dikirim', function () {
	$router = jenis_diajukan( 'Router', 1 );
	$kabel  = kabel( 305 )[0];
	$orang  = peminjam_baru();
	foreach ( array( '', 'ngawur', jam_form( '-2 days' ), jam_form( '+2 days' ) ) as $tenggat ) {
		$id = ajukan( $orang, array( $kabel => 5 ), array( 'tenggat' => $tenggat ) );
		sama( null, Pengajuan\ambil( $id )->tenggat_diminta, $tenggat );
	}
	ditolak( fn() => ajukan( $orang, array( $kabel => 5, $router => 1 ), array( 'tenggat' => '' ) ), 'Tenggat' );
	ditolak( fn() => ajukan( $orang, array( $kabel => 5, $router => 1 ), array( 'tenggat' => jam_form( '-1 hour' ) ) ), 'Tenggat' );
	sama( 4, jumlah_baris( 'pengajuan' ) );
} );

tes( 'S-7 batas per orang untuk habis pakai: yang diminta dan yang belum diambil dihitung, yang sudah dipakai tidak', function () {
	list( $bebas )        = kabel( 5000 );
	list( $kabel, $stok ) = kabel( 500, 'Kabel LAN', array( 'maks_per_orang' => '50' ) );
	$orang                = peminjam_baru();
	ajukan( $orang, array( $bebas => 4000 ) );
	ajukan( $orang, array( $bebas => 1000000 ) );
	ditolak( fn() => ajukan( $orang, array( $bebas => 1000001 ) ), 'bilangan bulat' );
	ditolak( fn() => ajukan( $orang, array( $kabel => 51 ) ), 'Kabel LAN paling banyak 50 meter per orang.' );
	list( $id, $isi ) = kabel_disetujui( $orang, $kabel, 30, 25 );
	sama( 25, Pengajuan\dipegang( $orang )[ $kabel ] );
	ditolak( fn() => ajukan( $orang, array( $kabel => 26 ) ), 'paling banyak 25 meter lagi' );
	$dua = ajukan( $orang, array( $kabel => 25 ) );
	ditolak( fn() => ajukan( $orang, array( $kabel => 1 ) ), '50 meter' );
	Pengajuan\batalkan( $dua, $orang );
	Pengajuan\serahkan( $id, array(), '', array( $isi => array( $stok => 25 ) ) );
	sama( false, isset( Pengajuan\dipegang( $orang )[ $kabel ] ) );
	ajukan( $orang, array( $kabel => 50 ) );
	ajukan( peminjam_baru( array( 'nama' => 'Contoh Khusus', 'golongan' => 'khusus' ) ), array( $kabel => 400 ) );
} );

tes( 'Jumlah di form pengajuan yang bukan bilangan bulat ditolak, bukan dibulatkan diam-diam', function () {
	$kabel = kabel( 305 )[0];
	$orang = peminjam_baru();
	foreach ( array( '1.5', '10m', '-3', '1000001' ) as $salah ) {
		$hasil = sebagai_peminjam( $orang, fn() => kirim_form( 'pikat_ajukan', array( 'jumlah' => array( $kabel => $salah ), 'keperluan' => 'Praktikum' ) ) );
		sama( array( 'error', 0 ), array( $hasil['jenis'], jumlah_baris( 'pengajuan' ) ), $salah );
	}
	$hasil = sebagai_peminjam( $orang, fn() => kirim_form( 'pikat_ajukan', array( 'jumlah' => array( $kabel => '30' ), 'keperluan' => 'Praktikum' ) ) );
	sama( array( 'success', '30' ), array( $hasil['jenis'], isi_tabel( 'pengajuan_isi' )[0]['jumlah_diminta'] ), $hasil['teks'] );
} );

tes( 'Habis pakai yang tidak boleh diajukan dijawab sama dengan jenis yang tidak ada', function () {
	$tutup = kabel( 305, 'Kabel rahasia', array( 'izin' => 'tidak' ) )[0];
	$orang = peminjam_baru();
	$pesan = array();
	foreach ( array( $tutup, 999 ) as $jenis ) {
		$pesan[] = sebagai_peminjam( $orang, fn() => kirim_form( 'pikat_ajukan', array( 'jumlah' => array( $jenis => '5' ), 'keperluan' => 'x' ) ) )['teks'];
	}
	sama( $pesan[0], $pesan[1] );
	sama( false, str_contains( buka_peminjam( $orang, array( 'bagian' => 'katalog' ) ), 'rahasia' ) );
	sama( 0, jumlah_baris( 'pengajuan' ) );
} );

tes( 'S-8 menyetujui: tidak lebih dari yang diminta maupun yang tersedia, dan yang 0 langsung ditutup', function () {
	list( $kabel, $stok ) = kabel( 50 );
	$router               = jenis_diajukan( 'Router', 1 );
	$orang                = peminjam_baru();
	$dua                  = peminjam_baru( array( 'nama' => 'Contoh Dua' ) );
	kabel_disetujui( $dua, $kabel, 30 );
	$id    = ajukan( $orang, array( $router => 1, $kabel => 40 ) );
	$isi   = isi_untuk( $id, $kabel );
	$alat  = isi_untuk( $id, $router );
	$orang = fn( array $unit, array $jumlah, string $tenggat = '' ) => fn() => Pengajuan\setujui( $id, $unit, $tenggat, $jumlah );
	ditolak( $orang( array(), array( $isi => 21 ) ), 'tersedia 20 meter' );
	ditolak( $orang( array(), array( $isi => 41 ) ), 'hanya diminta 40 meter' );
	ditolak( $orang( array(), array( $isi => 0 ) ), 'Tolak' );
	ditolak( $orang( array(), array() ), 'Tolak' );
	ditolak( $orang( array(), array( $isi => -1 ) ), 'bilangan bulat' );
	ditolak( $orang( array(), array( 999 => 5 ) ), 'tidak termasuk' );
	ditolak( $orang( array(), array( $alat => 1 ) ), 'tidak termasuk' );
	ditolak( $orang( unit_jenis( $router ), array( $isi => 5 ) ), 'Tenggat' );
	sama( array( 'menunggu', 50, 0 ), array( status_pengajuan( $id ), saldo( $stok ), jumlah_baris( 'pinjaman' ) ) );
	Pengajuan\setujui( $id, array(), '', array( $isi => 20 ) );
	sama( array( 'siap', 50, 0, 50 ), array( status_pengajuan( $id ), saldo( $stok ), Stok\tersedia( $kabel ), Stok\dijanjikan( $kabel ) ), 'saldo belum berkurang' );
	$tiga = ajukan( $dua, array( $router => 1, $kabel => 5 ) );
	Pengajuan\setujui( $tiga, unit_jenis( $router ), jam_form( '+1 day' ), array( isi_untuk( $tiga, $kabel ) => 0 ) );
	$nol = array_column( Pengajuan\ambil( $tiga )->isi, null, 'jenis_id' )[ $kabel ];
	sama( array( '0', true ), array( $nol->jumlah_disetujui, null !== $nol->ditutup_pada ) );
	Database\perbarui( 'jenis', array( 'izin' => 'tidak' ), array( 'id' => $kabel ) );
	$empat = ajukan_langsung( $kabel );
	ditolak( fn() => Pengajuan\setujui( $empat, array(), '', array( isi_untuk( $empat, $kabel ) => 1 ) ), 'tidak lagi boleh' );
} );

/** Pengajuan yang masuk sebelum izin jenisnya ditutup. */
function ajukan_langsung( int $jenis ): int {
	$id = Database\sisip( 'pengajuan', array( 'peminjam_id' => peminjam_baru( array( 'nama' => 'Contoh Lama' ) ), 'keperluan' => 'x', 'dibuat_pada' => jam_utc( 'now' ) ) );
	Database\sisip( 'pengajuan_isi', array( 'pengajuan_id' => $id, 'jenis_id' => $jenis, 'nama_jenis' => 'Kabel UTP', 'satuan' => 'meter', 'jumlah_diminta' => 5 ) );
	return $id;
}

tes( 'S-9 disetujui 20, diserahkan 15: saldo berkurang 15, 5 sisanya tersedia lagi, dan tidak bisa dua kali', function () {
	list( $kabel, $stok ) = kabel( 305 );
	$orang                = peminjam_baru();
	list( $id, $isi )     = kabel_disetujui( $orang, $kabel );
	sama( 285, Stok\tersedia( $kabel ) );
	Pengajuan\serahkan( $id, array(), '', array( $isi => array( $stok => 15 ) ) );
	sama( array( 290, 290, 0, 'selesai' ), array( saldo( $stok ), Stok\tersedia( $kabel ), Stok\dijanjikan( $kabel ), status_pengajuan( $id ) ) );
	$mutasi = isi_tabel( 'mutasi_stok' )[1];
	sama( array( 'keluar', '-15', (string) $isi, (string) $orang, 'Praktikum contoh' ), array( $mutasi['arah'], $mutasi['perubahan'], $mutasi['pengajuan_isi_id'], $mutasi['peminjam_id'], $mutasi['alasan'] ) );
	sama( '15', isi_tabel( 'pengajuan_isi' )[0]['jumlah_diserahkan'] );
	ditolak( fn() => Pengajuan\serahkan( $id, array(), '', array( $isi => array( $stok => 5 ) ) ), 'sudah diserahkan' );
	ditolak( fn() => Pengajuan\lepas( $id, 'x' ), 'Tidak ada' );
	sama( 290, saldo( $stok ) );
	pastikan_cocok();
} );

tes( 'S-9 diambil dari beberapa tempat, dan kiriman yang tidak cocok ditolak seluruhnya', function () {
	list( $kabel, $stok ) = kabel( 10 );
	Stok\masuk( $kabel, 2, 30 );
	$stok_dua         = stok_di( $kabel, 2 );
	$lain             = kabel( 50, 'Kabel LAN' );
	$orang            = peminjam_baru();
	list( $id, $isi ) = kabel_disetujui( $orang, $kabel );
	$lain_isi         = kabel_disetujui( $orang, $lain[0] )[1];
	$coba             = fn( array $ambil ) => fn() => Pengajuan\serahkan( $id, array(), '', $ambil );
	ditolak( $coba( array( $isi => array( $stok => 0, $stok_dua => 0 ) ) ), 'minimal satu' );
	ditolak( $coba( array() ), 'minimal satu' );
	ditolak( $coba( array( $isi => array( $stok => 10, $stok_dua => 11 ) ) ), 'disetujui 20 meter' );
	ditolak( $coba( array( $isi => array( $stok => -5, $stok_dua => 20 ) ) ), 'bilangan bulat' );
	ditolak( $coba( array( $isi => array( $lain[1] => 5 ) ) ), 'tidak ditemukan' );
	ditolak( $coba( array( $isi => array( 999 => 5 ) ) ), 'tidak ditemukan' );
	ditolak( $coba( array( $lain_isi => array( $lain[1] => 5 ) ) ), 'tidak termasuk' );
	ditolak( $coba( array( $isi => array( $stok => 11 ) ) ), 'Kabel UTP: Sisa di Jurusan tinggal 10 meter.' );
	sama( array( 10, 30, 'siap' ), array( saldo( $stok ), saldo( $stok_dua ), status_pengajuan( $id ) ) );
	Pengajuan\serahkan( $id, array(), '', array( $isi => array( $stok_dua => 12, $stok => 8 ) ) );
	sama( array( 2, 18, 'selesai' ), array( saldo( $stok ), saldo( $stok_dua ), status_pengajuan( $id ) ) );
	pastikan_cocok();
} );

tes( 'Alat dan kabel diserahkan bersama: kalau kabelnya kurang, alatnya tetap Disiapkan', function () {
	list( $kabel, $stok ) = kabel( 20 );
	$router               = jenis_diajukan( 'Router', 1 );
	$unit                 = unit_jenis( $router );
	$id                   = ajukan( peminjam_baru(), array( $router => 1, $kabel => 20 ) );
	$isi                  = isi_untuk( $id, $kabel );
	Pengajuan\setujui( $id, $unit, jam_form( '+1 day' ), array( $isi => 20 ) );
	$pinjaman = (int) Pengajuan\pinjaman( $id )[0]->id;
	$dibawa   = array( $pinjaman => dibawa_semua( $pinjaman ) );
	Stok\keluar( $stok, 15, 'Mendadak' );
	$log = jumlah_baris( 'log' );
	ditolak( fn() => Pengajuan\serahkan( $id, $dibawa, jam_form( '+1 day' ), array( $isi => array( $stok => 20 ) ) ), 'Kabel UTP: Sisa di Jurusan tinggal 5 meter.' );
	sama( array( 'disiapkan', 2, 5, '0', $log ), array( Status\hitung( Unit\ambil( $unit[0] ) ), jumlah_baris( 'mutasi_stok' ), saldo( $stok ), Pengajuan\ambil( $id )->isi[0]->jumlah_diserahkan, jumlah_baris( 'log' ) ) );
	ditolak( fn() => Pengajuan\serahkan( $id, $dibawa, '', array( $isi => array( $stok => 5 ) ) ), 'Tenggat' );
	sama( 5, saldo( $stok ), 'alatnya gagal, kabelnya juga tidak keluar' );
	// Kabelnya menyusul: alat dulu, lalu kabel.
	Pengajuan\serahkan( $id, $dibawa, jam_form( '+1 day' ), array( $isi => array( $stok => 0 ) ) );
	sama( array( 'dipinjam', 'siap', 5 ), array( Status\hitung( Unit\ambil( $unit[0] ) ), status_pengajuan( $id ), saldo( $stok ) ) );
	Pengajuan\serahkan( $id, array(), '', array( $isi => array( $stok => 5 ) ) );
	sama( array( 'berjalan', 0 ), array( status_pengajuan( $id ), saldo( $stok ) ) );
	pastikan_cocok();
} );

tes( 'Dilepas sebelum diambil: saldo tidak berubah, jumlahnya tersedia lagi, dan alatnya ikut lepas', function () {
	list( $kabel, $stok ) = kabel( 100 );
	$router               = jenis_diajukan( 'Router', 1 );
	$orang                = peminjam_baru();
	list( $id, $isi )     = kabel_disetujui( $orang, $kabel );
	ditolak( fn() => Pengajuan\lepas( $id, ' ' ), 'Alasan' );
	Pengajuan\lepas( $id, 'Tidak datang' );
	sama( array( 100, 100, 'tidak_diambil' ), array( saldo( $stok ), Stok\tersedia( $kabel ), status_pengajuan( $id ) ) );
	sama( array( 'Tidak datang', '0' ), array( isi_tabel( 'pengajuan_isi' )[0]['alasan_ditutup'], isi_tabel( 'pengajuan_isi' )[0]['jumlah_diserahkan'] ) );
	ditolak( fn() => Pengajuan\serahkan( $id, array(), '', array( $isi => array( $stok => 5 ) ) ), 'sudah' );
	$dua = ajukan( $orang, array( $router => 1, $kabel => 10 ) );
	Pengajuan\setujui( $dua, unit_jenis( $router ), jam_form( '+1 day' ), array( isi_untuk( $dua, $kabel ) => 10 ) );
	Pengajuan\lepas( $dua, 'Batal acara' );
	sama( array( 'tidak_diambil', 'tersedia', 0, 'dibatalkan' ), array( status_pengajuan( $dua ), Status\hitung( Unit\ambil( unit_jenis( $router )[0] ) ), Stok\dijanjikan( $kabel ), Pengajuan\pinjaman( $dua )[0]->status ) );
	sama( 0, preg_match( '/Tidak datang|Batal acara/', semua_log() ), 'alasannya tidak masuk log' );
	sama( 1, jumlah_baris( 'mutasi_stok' ) );
} );

tes( 'Pengajuan kabel saja berjalan tanpa tenggat dari awal sampai akhir, di semua halaman', function () {
	list( $kabel, $stok ) = kabel( 305 );
	Stok\atur_batas( $stok, 299 );
	$orang   = peminjam_baru( array( 'nama' => 'Contoh Andi' ) );
	$halaman = function ( int $id, string $status ) use ( $orang ): array {
		$semua = array(
			'saya'      => buka_peminjam( $orang, array( 'bagian' => 'pinjaman-saya' ) ),
			'pengajuan' => petugas_buka( array( 'bagian' => 'meja', 'tampil' => 'pengajuan', 'id' => $id ) ),
			'meja'      => petugas_buka( array( 'bagian' => 'meja' ) ),
			'orang'     => petugas_buka( array( 'bagian' => 'peminjam', 'tampil' => 'lihat', 'id' => $orang ) ),
		);
		foreach ( $semua as $nama => $html ) {
			periksa_markup( "$nama $status", $html );
			sama( 0, preg_match( '/terlambat|lewat|tenggat|kembali(kan)? (sebelum|paling)/i', str_replace( '<h2>Sudah lewat</h2>', '', wp_kses( $html, array( 'h2' => array() ) ) ) ), "$nama $status" );
		}
		memuat( $semua['pengajuan'], array( $status ) );
		return $semua;
	};
	$id   = ajukan( $orang, array( $kabel => 20 ), array( 'tenggat' => '' ) );
	$isi  = isi_untuk( $id, $kabel );
	$buka = $halaman( $id, 'Menunggu persetujuan' );
	memuat( $buka['meja'], array( '20 meter Kabel UTP', 'Untuk Praktikum contoh', 'Tinjau' ) );
	memuat( $buka['saya'], array( '20 meter Kabel UTP', 'Menunggu keputusan petugas.' ) );
	memuat( $buka['pengajuan'], array( 'mengajukan 1 barang', "name=\"beri[$isi]\"", 'value="20"' ), array( 'name="tenggat"', 'name="unit[]"' ) );

	$hasil = petugas_kirim( 'pikat_setujui', array( 'id' => $id, 'beri' => array( $isi => '20' ) ) );
	sama( 'success', $hasil['jenis'], $hasil['teks'] );
	$buka = $halaman( $id, 'Siap diambil' );
	memuat( $buka['meja'], array( 'Siap diambil (1)', '20 meter Kabel UTP', 'Contoh Andi', 'Serahkan' ), array( 'Tidak ada alat yang sedang dibawa' ) );
	memuat( $buka['saya'], array( 'Sudah disetujui 20 meter Kabel UTP. Ambil di Jurusan.' ), array( '305', '285', 'Menipis' ) );
	memuat( $buka['pengajuan'], array( "name=\"ambil[$isi][$stok]\"", 'Tidak jadi diambil' ), array( 'name="tenggat"' ) );

	$hasil = petugas_kirim( 'pikat_serahkan_siap', array( 'id' => $id, 'ambil' => array( $isi => array( $stok => '20' ) ) ) );
	sama( array( 'success', '20 meter Kabel UTP diserahkan ke Contoh Andi.' ), array( $hasil['jenis'], $hasil['teks'] ) );
	$buka = $halaman( $id, 'Selesai' );
	memuat( $buka['saya'], array( 'Diterima 20 meter Kabel UTP.', 'Sudah lewat' ), array( '285' ) );
	memuat( $buka['orang'], array( '20 meter Kabel UTP', 'Praktikum contoh' ) );
	memuat( $buka['meja'], array( 'Tidak ada alat yang sedang dibawa' ) );
} );

tes( 'Meja: kabel saja ikut dihitung dan bisa dicari, dan yang campuran tampil sebagai satu baris', function () {
	list( $kabel ) = kabel( 305 );
	$router        = jenis_diajukan( 'Router', 1 );
	$satu          = peminjam_baru( array( 'nama' => 'Contoh Andi' ) );
	$dua           = peminjam_baru( array( 'nama' => 'Contoh Budi' ) );
	kabel_disetujui( $satu, $kabel );
	$campur = ajukan( $dua, array( $router => 1, $kabel => 7 ) );
	Pengajuan\setujui( $campur, unit_jenis( $router ), jam_form( '+1 day' ), array( isi_untuk( $campur, $kabel ) => 7 ) );
	$meja = petugas_buka( array( 'bagian' => 'meja' ) );
	periksa_markup( 'meja campuran', $meja );
	memuat( $meja, array( 'Siap diambil (2)', 'Semua (2)', 'Disiapkan (2)', 'Router ROU-01', '7 meter Kabel UTP', '20 meter Kabel UTP' ) );
	sama( 2, substr_count( $meja, 'tampil=pengajuan' ), 'satu tombol untuk tiap pengajuan' );
	$cari = fn( string $kata ) => petugas_buka( array( 'bagian' => 'meja', 'saring' => 'disiapkan', 'cari' => $kata ) );
	memuat( $cari( 'andi' ), array( '20 meter Kabel UTP' ), array( 'Contoh Budi' ) );
	memuat( $cari( 'rou-01' ), array( 'Router ROU-01', '7 meter Kabel UTP' ), array( 'Contoh Andi' ) );
	memuat( $cari( 'kabel' ), array( 'Router ROU-01', '7 meter Kabel UTP', '20 meter Kabel UTP' ) );
	memuat( $cari( 'entah' ), array( 'Tidak ada yang cocok' ) );
	memuat( petugas_buka( array( 'bagian' => 'meja', 'tampil' => 'pengajuan', 'id' => $campur ) ), array( 'mengajukan 2 barang', 'name="tenggat"', 'name="pinjaman[]"', 'name="ambil[' ) );
} );

tes( 'Katalog: tombol Ambil, tanda Dipilih, dan satu jenis habis pakai dihitung satu barang', function () {
	list( $kabel, $stok ) = kabel( 285 );
	Stok\atur_batas( $stok, 999 );
	$router = jenis_diajukan( 'Router', 3 );
	$orang  = peminjam_baru();
	$buka   = fn( array $alamat = array() ) => buka_peminjam( $orang, array( 'bagian' => 'katalog' ) + $alamat );
	$html   = $buka();
	memuat( $html, array( 'Tersedia 285 meter', '>Ambil<', '>Pinjam<', 'Tersedia 3' ), array( 'Menipis', '999', 'Jurusan' ) );
	$html = $buka( array( 'pilih' => array( $kabel => '30', $router => '2' ) ) );
	periksa_markup( 'katalog habis pakai', $html );
	memuat( $html, array( '3 barang', 'Dipilih', 'Batalkan', 'Tambah Router' ), array( 'Tambah Kabel UTP', 'Kurangi Kabel UTP' ) );
	$form = $buka( array( 'tampil' => 'ajukan', 'pilih' => array( $kabel => '30' ) ) );
	periksa_markup( 'ajukan kabel', $form );
	memuat( $form, array( 'value="30"', 'meter' ), array( 'name="tenggat"' ) );
	memuat( $buka( array( 'tampil' => 'ajukan', 'pilih' => array( $kabel => '30', $router => '1' ) ) ), array( 'name="tenggat"' ) );
	$semua = $buka( array( 'pilih' => array( $router => '20', $kabel => '1' ) ) );
	sama( false, str_contains( $semua, '>Ambil<' ), 'yang sudah dipilih' );
	Stok\keluar( $stok, 285, 'x' );
	memuat( $buka(), array( 'Sedang habis' ), array( '>Ambil<' ) );
	// Angka di katalog hanya perkiraan, jadi meminta lebih banyak tetap boleh (J-8).
	ajukan( $orang, array( $kabel => 500 ) );
} );

tes( 'Batas 20 unit di katalog tidak ikut menghitung habis pakai', function () {
	$kabel  = kabel( 285 )[0];
	$router = jenis_diajukan( 'Router', 25 );
	$khusus = peminjam_baru( array( 'golongan' => 'khusus' ) );
	$pilih  = fn( array $pilih ) => buka_peminjam( $khusus, array( 'bagian' => 'katalog', 'pilih' => $pilih ) );
	memuat( $pilih( array( $kabel => '300', $router => '3' ) ), array( 'Tambah Router', '4 barang' ) );
	memuat( $pilih( array( $router => '20' ) ), array( '>Ambil<', 'Paling banyak' ) );
} );

tes( 'Pinjaman saya: semua tempat yang ada stoknya disebut, sebagian yang disetujui terlihat, dan angka menunya ikut', function () {
	list( $kabel, $stok ) = kabel( 40 );
	Stok\masuk( $kabel, 2, 30 );
	$orang            = peminjam_baru();
	list( $id, $isi ) = kabel_disetujui( $orang, $kabel, 20, 12 );
	$saya             = fn() => buka_peminjam( $orang, array( 'bagian' => 'pinjaman-saya' ) );
	sama( 1, sebagai_peminjam( $orang, fn() => Publik\jumlah_urusan() ) );
	memuat( $saya(), array( 'Ambil di Fakultas atau Jurusan.', '12 dari 20 meter Kabel UTP', '12 meter Kabel UTP' ), array( '40', '30 meter', '70' ) );
	Pengajuan\serahkan( $id, array(), '', array( $isi => array( $stok => 10 ) ) );
	memuat( $saya(), array( 'Diterima 10 meter Kabel UTP.' ) );
	sama( 0, sebagai_peminjam( $orang, fn() => Publik\jumlah_urusan() ) );
	list( $lepas ) = kabel_disetujui( $orang, $kabel, 9 );
	Pengajuan\lepas( $lepas, 'Alasan petugas' );
	memuat( $saya(), array( '9 meter Kabel UTP', 'Dibatalkan petugas.' ), array( 'Alasan petugas' ) );
	$lain = peminjam_baru( array( 'nama' => 'Contoh Lain' ) );
	memuat( buka_peminjam( $lain, array( 'bagian' => 'pinjaman-saya' ) ), array( 'Kamu belum pernah meminjam' ), array( 'Kabel UTP' ) );
} );

tes( 'Email memakai satuan, dan yang tanpa alat tidak menyebut kapan harus kembali', function () {
	list( $kabel ) = kabel( 305 );
	$router        = jenis_diajukan( 'Router', 1 );
	$orang         = peminjam_baru( array( 'email' => 'andi@contoh.test' ) );
	$id            = ajukan( $orang, array( $kabel => 20 ), array( 'tenggat' => '' ) );
	sama( true, str_contains( Surat::ambil()[0]['subject'], 'Pengajuan baru: 20 meter Kabel UTP' ) );
	Pengajuan\setujui( $id, array(), '', array( isi_untuk( $id, $kabel ) => 15 ) );
	$surat = Surat::ambil()[0]['message'];
	memuat( $surat, array( '15 dari 20 meter Kabel UTP', 'Ambil di Jurusan.' ), array( 'Kembalikan' ) );
	$dua = ajukan( $orang, array( $kabel => 5, $router => 1 ) );
	Surat::ambil();
	Pengajuan\setujui( $dua, unit_jenis( $router ), jam_form( '+1 day' ), array( isi_untuk( $dua, $kabel ) => 5 ) );
	memuat( Surat::ambil()[0]['message'], array( '1 dari 1 Router', '5 dari 5 meter Kabel UTP', 'Kembalikan paling lambat' ) );
} );

tes( 'S-14 peminjam tidak bisa diarsipkan selama kabelnya belum diambil, dan halamannya mencatat semua yang diterima', function () {
	list( $kabel, $stok ) = kabel( 305 );
	$orang                = peminjam_baru( array( 'nama' => 'Contoh Andi' ) );
	list( $id, $isi )     = kabel_disetujui( $orang, $kabel );
	$buka                 = fn() => petugas_buka( array( 'tampil' => 'lihat', 'id' => $orang ) );
	ditolak( fn() => Peminjam\arsipkan( $orang ), '20 meter Kabel UTP' );
	memuat( $buka(), array(), array( 'Arsipkan', 'Barang habis pakai yang diterima' ) );
	Pengajuan\serahkan( $id, array(), '', array( $isi => array( $stok => 20 ) ) );
	Stok\keluar( $stok, 3, 'Diambil langsung', $orang );
	Stok\keluar( $stok, 77, 'Milik lab' );
	$html = $buka();
	periksa_markup( 'peminjam habis pakai', $html );
	memuat( $html, array( '20 meter Kabel UTP', '3 meter Kabel UTP', 'Diambil langsung', 'Arsipkan' ), array( '77 meter' ) );
	Peminjam\arsipkan( $orang );
} );

tes( 'Form Setujui dan Serahkan: isiannya terisi, sisa stoknya terlihat, dan jumlah yang salah ditolak', function () {
	list( $kabel, $stok ) = kabel( 8 );
	Stok\masuk( $kabel, 2, 10 );
	$dua   = stok_di( $kabel, 2 );
	$orang = peminjam_baru();
	$id    = ajukan( $orang, array( $kabel => 30 ), array( 'tenggat' => '' ) );
	$isi   = isi_untuk( $id, $kabel );
	$buka  = fn() => petugas_buka( array( 'bagian' => 'meja', 'tampil' => 'pengajuan', 'id' => $id ) );
	$nilai = fn( string $nama ) => dokumen( $buka() )->query( '//input[@name="' . $nama . '"]' )->item( 0 )?->getAttribute( 'value' );
	sama( '18', $nilai( "beri[$isi]" ), 'yang tersedia lebih kecil dari yang diminta' );
	memuat( $buka(), array( 'Diminta 30 meter, tersedia 18 meter' ) );
	foreach ( array( '1.5', '10m', '-3', '', '1000001', '19' ) as $salah ) {
		$hasil = petugas_kirim( 'pikat_setujui', array( 'id' => $id, 'beri' => array( $isi => $salah ) ) );
		sama( array( 'error', $salah ), array( $hasil['jenis'], $hasil['isian']['beri'][ $isi ] ), $salah );
	}
	sama( 'success', petugas_kirim( 'pikat_setujui', array( 'id' => $id, 'beri' => array( $isi => '18' ) ) )['jenis'] );
	sama( array( '8', '10' ), array( $nilai( "ambil[$isi][$stok]" ), $nilai( "ambil[$isi][$dua]" ) ) );
	Stok\masuk( $kabel, 2, 5 );
	sama( array( '3', '15' ), array( $nilai( "ambil[$isi][$stok]" ), $nilai( "ambil[$isi][$dua]" ) ), 'dari yang paling banyak dulu' );
	memuat( $buka(), array( 'sisanya tidak lagi dijanjikan' ) );
	foreach ( array( '1.5', '10m', '-3', '1000001' ) as $salah ) {
		$hasil = petugas_kirim( 'pikat_serahkan_siap', array( 'id' => $id, 'ambil' => array( $isi => array( $stok => $salah ) ) ) );
		sama( array( 'error', $salah, 23 ), array( $hasil['jenis'], $hasil['isian']['ambil'][ $isi ][ $stok ], saldo( $stok ) + saldo( $dua ) ), $salah );
	}
} );

tes( 'S-2 rangkaian acak lewat pengajuan juga menjaga mutasi sama dengan saldo', function () {
	list( $kabel ) = kabel( 200 );
	Stok\masuk( $kabel, 2, 100 );
	$tempat = array( stok_di( $kabel, 1 ), stok_di( $kabel, 2 ) );
	$orang  = peminjam_baru();
	$siap   = array();
	mt_srand( 59 );
	for ( $i = 0; $i < 60; $i++ ) {
		$n = mt_rand( 1, 30 );
		try {
			switch ( mt_rand( 0, 5 ) ) {
				case 0:
					Stok\masuk( $kabel, mt_rand( 1, 2 ), $n );
					break;
				case 1:
					Stok\keluar( $tempat[ mt_rand( 0, 1 ) ], $n, 'Acak' );
					break;
				case 2:
					$satu = $tempat[ mt_rand( 0, 1 ) ];
					Stok\koreksi( $satu, $n, saldo( $satu ), 'Acak' );
					break;
				case 3:
					$siap[] = kabel_disetujui( $orang, $kabel, $n );
					break;
				default:
					if ( $siap ) {
						list( $id, $isi ) = array_pop( $siap );
						$n                = (int) array_column( isi_tabel( 'pengajuan_isi' ), 'jumlah_disetujui', 'id' )[ $isi ];
						Pengajuan\serahkan( $id, array(), '', array( $isi => array( $tempat[0] => intdiv( $n, 2 ), $tempat[1] => $n - intdiv( $n, 2 ) ) ) );
					}
			}
		} catch ( \Pikat\Gagal $e ) {
			sama( 1, preg_match( '/tinggal|Sudah cocok|tersedia/', $e->getMessage() ), $e->getMessage() );
		}
		pastikan_cocok();
	}
	sama( true, jumlah_log( 'stok_keluar' ) > 5 );
} );

tes( 'Jumlah kueri Meja dan Pinjaman saya tidak bertambah mengikuti banyaknya pengajuan kabel', function () {
	global $wpdb;
	$kabel  = kabel( 5000 )[0];
	$orang  = peminjam_baru();
	$hitung = function () use ( $wpdb, $orang ): array {
		$hasil = array();
		foreach ( array( fn() => buka_situs( array( 'bagian' => 'meja' ) ), fn() => buka_peminjam( $orang, array( 'bagian' => 'pinjaman-saya' ) ) ) as $buka ) {
			wp_cache_flush();
			$awal = $wpdb->num_queries;
			$buka();
			$hasil[] = $wpdb->num_queries - $awal;
		}
		return $hasil;
	};
	kabel_disetujui( $orang, $kabel, 5 );
	$hitung();
	$satu = $hitung();
	kabel_disetujui( $orang, $kabel, 6 );
	kabel_disetujui( $orang, $kabel, 7 );
	sama( $satu, $hitung() );
} );
