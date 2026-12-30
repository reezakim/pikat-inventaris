<?php
/**
 * Paket G: Ringkasan, Cetak, dan kopnya. Datanya karangan.
 */

namespace Pikat\Tes;

use Pikat\Kasus;
use Pikat\Kop;
use Pikat\Laporan;
use Pikat\Pinjaman;
use Pikat\Publik;
use Pikat\Stok;
use Pikat\Tempat;
use Pikat\Unit;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

const KOP_CONTOH = array(
	'baris'   => array( 'Universitas Contoh', 'Fakultas Teknik', '' ),
	'kota'    => 'Kota Contoh',
	'penanda' => array(
		array( 'jabatan' => 'Kepala Lab', 'nama' => 'Contoh Siti', 'nomor' => 'NIP 0001' ),
		array( 'jabatan' => 'Petugas', 'nama' => '', 'nomor' => '' ),
		array( 'jabatan' => '', 'nama' => '', 'nomor' => '' ),
	),
);

function utc_dari( string $lokal ): string {
	return Waktu\dari_form( $lokal, 'Waktu' );
}

/** Satu pinjaman yang diserahkan pada jam situs tertentu. */
function pinjaman_pada( string $nomor, string $diserahkan, array $data = array(), string $jenis = 'Router latihan' ): int {
	tempat_tes();
	$unit = Unit\tambah( isian_unit( array( 'nomor' => $nomor, 'nama' => $jenis ) ) );
	$id   = pinjam( $unit, array( 'peminjam' => isian_peminjam( array( 'nama' => "Orang $nomor", 'identitas' => "I-$nomor" ) ) ) );
	atur_pinjaman( $id, $data + array( 'diserahkan_pada' => utc_dari( $diserahkan ), 'tenggat' => '2036-01-01 00:00:00' ) );
	return $id;
}

function rentang_ringkas( string $mulai, string $sampai ): array {
	return Laporan\dalam_rentang( Waktu\rentang( $mulai, $sampai ) );
}

function lembar( array $alamat = array() ): string {
	$semula = $_GET;
	$_GET   = $alamat + array( 'bagian' => 'laporan', 'tampil' => 'lembar', 'tempat' => '1', 'bentuk' => 'unit' );
	try {
		return isi_halaman( fn() => Publik\tampilkan_lembar() );
	} finally {
		$_GET = $semula;
	}
}

tes( 'Pinjaman pukul 00.30 dan 23.30 masuk ke hari yang benar', function () {
	foreach ( array( 'A' => '2026-12-09T23:30', 'B' => '2026-12-10T00:30', 'C' => '2026-12-10T23:30', 'D' => '2026-12-11T00:30' ) as $nomor => $jam ) {
		pinjaman_pada( $nomor, $jam );
	}
	$hasil = rentang_ringkas( '2026-12-08', '2026-12-10' );
	sama( 3, $hasil['pinjaman'] );
	sama( array( 0, 1, 2 ), array_column( $hasil['per_waktu'], 'jumlah' ), 'hari tanpa pinjaman tetap ada' );
	memuat( $hasil['per_waktu'][2]['nama'], array( '10 Des' ) );
} );

tes( 'Angka dalam rentang: kembali, terlambat, dan hilang, tanpa yang dibatalkan dan disiapkan', function () {
	$h = '2026-12-10T08:00';
	pinjaman_pada( 'dibawa', $h );
	pinjaman_pada( 'telat', $h, array( 'tenggat' => utc_dari( '2026-12-11T08:00' ) ) );
	pinjaman_pada( 'kembali', $h, array( 'status' => 'selesai', 'diterima_pada' => utc_dari( '2026-12-11T08:00' ) ) );
	pinjaman_pada( 'kembali-telat', $h, array( 'status' => 'diterima', 'tenggat' => utc_dari( '2026-12-10T10:00' ), 'diterima_pada' => utc_dari( '2026-12-11T08:00' ) ) );
	pinjaman_pada( 'hilang', $h, array( 'status' => 'hilang', 'tenggat' => utc_dari( '2026-12-10T10:00' ) ) );
	pinjaman_pada( 'batal', $h, array( 'status' => 'dibatalkan' ) );
	pinjaman_pada( 'siap', $h, array( 'status' => 'disiapkan' ) );
	pinjaman_pada( 'bulan-lalu', '2026-11-10T08:00', array( 'tenggat' => utc_dari( '2026-12-11T08:00' ) ) );
	$hasil = rentang_ringkas( '2026-12-01', '2026-12-30' );
	sama( array( 5, 2, 2, 1 ), array( $hasil['pinjaman'], $hasil['kembali'], $hasil['terlambat'], $hasil['hilang'] ) );
} );

tes( 'Sepuluh jenis paling sering dipinjam, dan rentang panjang dikelompokkan per minggu atau bulan', function () {
	for ( $i = 1; $i <= 12; $i++ ) {
		pinjaman_pada( "U-$i", '2026-12-10T08:00', array(), sprintf( 'Jenis %02d', $i ) );
	}
	pinjaman_pada( 'U-13', '2026-12-11T08:00', array(), 'Jenis 12' );
	$hasil = rentang_ringkas( '2026-12-01', '2026-12-30' );
	sama( array( 10, 'Jenis 12', 2, 'Jenis 01' ), array( count( $hasil['per_jenis'] ), $hasil['per_jenis'][0]['nama'], $hasil['per_jenis'][0]['jumlah'], $hasil['per_jenis'][1]['nama'] ) );
	foreach ( array( array( '2026-12-01', '2026-12-31', 'hari', 31 ), array( '2026-12-01', '2027-01-01', 'minggu', 5 ), array( '2026-07-03', '2026-12-31', 'minggu', 27 ), array( '2026-07-02', '2026-12-31', 'bulan', 6 ), array( '2025-01-01', '2026-12-31', 'bulan', 24 ) ) as list( $mulai, $sampai, $satuan, $banyak ) ) {
		$hasil = rentang_ringkas( $mulai, $sampai );
		sama( array( $satuan, $banyak, 13 ), array( $hasil['satuan'], count( $hasil['per_waktu'] ), array_sum( array_column( $hasil['per_waktu'], 'jumlah' ) ) ), "$mulai $sampai" );
	}
} );

tes( 'Kasus dan stok keluar dihitung menurut waktunya sendiri', function () {
	list( , $stok ) = kabel( 100 );
	Stok\keluar( $stok, 20, 'Kebutuhan lab' );
	Stok\keluar( $stok, 5, 'Kebutuhan lab' );
	Stok\koreksi( $stok, 70, 75, 'Hitung ulang' );
	$kasus = Kasus\buka( unit_baru(), RUSAK );
	Kasus\tutup( $kasus, 'diperbaiki', 'Beres' );
	Kasus\buka( unit_baru( 'Router 04' ), RUSAK );
	$hari  = current_time( 'Y-m-d' );
	$hasil = rentang_ringkas( $hari, $hari );
	sama( array( 2, 1 ), array( $hasil['kasus_dibuka'], $hasil['kasus_ditutup'] ) );
	sama( array( array( 'nama' => 'Kabel UTP', 'satuan' => 'meter', 'jumlah' => 25 ) ), $hasil['stok_keluar'] );
	$lama = rentang_ringkas( '2025-01-01', '2025-01-31' );
	sama( array( 0, 0, array() ), array( $lama['kasus_dibuka'], $lama['kasus_ditutup'], $lama['stok_keluar'] ) );
} );

tes( 'Keadaan sekarang sama dengan unit yang aktif, dan menaut hanya ke yang boleh dibuka', function () {
	pinjaman_telat( array( 'peminjam' => isian_peminjam( array( 'nama' => 'Contoh Rahasia', 'identitas' => 'RHS-1', 'whatsapp' => '081234567890' ) ) ) );
	unit_baru( 'Router 04' );
	Kasus\buka( unit_baru( 'Router 05' ), RUSAK );
	Unit\arsipkan( unit_baru( 'Router 06' ) );
	list( , $stok ) = kabel( 5 );
	Stok\atur_batas( $stok, 10 );
	$sekarang = Laporan\sekarang();
	sama( array( 3, array( 'tersedia' => 1, 'terlambat' => 1, 'rusak' => 1 ), 1, 1 ), array( $sekarang['unit'], array_filter( $sekarang['status'] ), $sekarang['menipis'], $sekarang['kasus'] ) );

	$milik = petugas_buka( array( 'bagian' => 'laporan' ) );
	$pj    = pj_buka( array( 'bagian' => 'laporan' ) );
	foreach ( array( $milik, $pj ) as $html ) {
		periksa_markup( 'ringkasan', $html );
		memuat( $html, array( 'Ringkasan', 'Terlambat', 'Router latihan', 'bagian=kerusakan' ), array( 'Contoh Rahasia', 'RHS-1', '81234' ) );
	}
	memuat( $milik, array( 'bagian=meja&#038;saring=terlambat', 'bagian=stok&#038;saring=menipis' ) );
	memuat( $pj, array( 'bagian=pantau&#038;saring=terlambat' ), array( 'bagian=meja', 'bagian=stok', 'bagian=barang', 'tampil=impor' ) );
} );

tes( 'Rentang terbalik atau lebih dari dua tahun ditolak dengan jelas, dan yang kosong tetap rapi', function () {
	$buka = fn( string $mulai, string $sampai ) => petugas_buka( array( 'bagian' => 'laporan', 'mulai' => $mulai, 'sampai' => $sampai ) );
	memuat( $buka( '2026-12-10', '2026-12-01' ), array( 'terbalik', 'value="2026-12-10"' ), array( 'pikat-grafik' ) );
	memuat( $buka( '2024-12-31', '2026-12-31' ), array( 'dua tahun' ), array( 'pikat-grafik' ) );
	memuat( $buka( '2025-01-01', '2026-12-31' ), array( 'Belum ada pinjaman' ), array( 'dua tahun', 'pikat-grafik' ) );
	memuat( $buka( '<b>', '' ), array( 'tidak dikenali' ), array( '<b>' ) );
	$html = $buka( '', '' );
	memuat( $html, array( 'value="' . current_time( 'Y-m-d' ) . '"', 'Belum ada pinjaman' ) );
} );

tes( 'Jumlah unit di cetakan semua tempat sama dengan jumlah unit aktif, di kedua bentuk', function () {
	tempat_tes();
	Tempat\simpan( 0, 'Kosong' );
	foreach ( array( 'A' => 1, 'B' => 1, 'C' => 2, 'D' => 2 ) as $nomor => $tempat ) {
		Unit\tambah( isian_unit( array( 'nomor' => $nomor, 'tempat_asal_id' => $tempat, 'nama' => 'D' === $nomor ? 'Obeng' : 'Router latihan' ) ) );
	}
	Unit\arsipkan( unit_baru( 'E' ) );
	Tempat\simpan( 2, 'Fakultas', false );
	Tempat\simpan( 0, 'Mati dan kosong', false );
	sama( array( 'Fakultas', 'Jurusan', 'Kosong' ), array_values( array_map( fn( $t ) => $t->nama, Laporan\tempat_cetak() ) ), 'yang tidak dipakai tapi masih berisi tetap ada' );
	$unit  = 0;
	$jenis = 0;
	foreach ( Laporan\tempat_cetak() as $tempat ) {
		$isi    = Laporan\isi_cetak( (int) $tempat->id );
		$unit  += count( $isi['unit'] );
		$jenis += array_sum( array_column( $isi['jenis'], 'jumlah' ) );
	}
	sama( array( count( Unit\daftar() ), count( Unit\daftar() ) ), array( $unit, $jenis ) );
} );

tes( 'Cetakan: keadaan tanpa nama peminjam, dan per jenis dihitung baik, rusak, dan hilang', function () {
	pinjaman_pada( 'A', '2026-12-10T08:00' );
	$hilang = pinjaman_pada( 'B', '2026-12-10T08:00' );
	Pinjaman\nyatakan_hilang( $hilang, 'Alasan rahasia' );
	Kasus\buka( unit_baru( 'C' ), RUSAK );
	$jauh = unit_baru( 'D' );
	\Pikat\Database\perbarui( 'unit', array( 'tempat_sekarang_id' => 2 ), array( 'id' => $jauh ) );
	unit_baru( 'E' );
	kabel( 30 );
	$isi = Laporan\isi_cetak( 1 );
	sama( array( 'A' => 'Dipinjam', 'B' => 'Hilang', 'C' => 'Rusak', 'D' => 'Baik, sedang di Fakultas', 'E' => 'Baik' ), array_column( $isi['unit'], 'keadaan', 'nomor' ) );
	sama( array( array( 'nama' => 'Router latihan', 'jumlah' => 5, 'baik' => 3, 'rusak' => 1, 'hilang' => 1 ) ), array_map( fn( $j ) => array_intersect_key( $j, array_flip( array( 'nama', 'jumlah', 'baik', 'rusak', 'hilang' ) ) ), $isi['jenis'] ) );
	sama( array( array( 'Kabel UTP', 30, 'meter' ) ), array_map( fn( $s ) => array( $s->nama, (int) $s->jumlah, $s->satuan ), $isi['stok'] ) );
	foreach ( array( 'pikat_petugas', 'pikat_penanggung_jawab' ) as $role ) {
		foreach ( array( 'unit', 'jenis' ) as $bentuk ) {
			$html = sebagai( $role, fn() => lembar( array( 'bentuk' => $bentuk ) ) );
			periksa_markup( "lembar $bentuk", $html );
			memuat( $html, array( 'Jurusan', 'Kabel UTP', '30 meter', 'pikat-ttd', '<thead>' ), array( 'Orang A', 'Orang B', 'I-A', 'Alasan rahasia', 'pikat-menu' ) );
		}
	}
} );

tes( 'Kop dan penanda tangan tercetak, dan yang kosong jadi garis', function () {
	unit_baru();
	$kosong = sebagai( 'pikat_petugas', fn() => lembar() );
	sama( array( 3, 1 ), array( substr_count( $kosong, 'pikat-kop-garis' ), substr_count( $kosong, 'pikat-ttd-orang' ) ) );
	Kop\simpan( KOP_CONTOH );
	$html = sebagai( 'pikat_petugas', fn() => lembar() );
	memuat( $html, array( 'Universitas Contoh', 'Kota Contoh', 'Contoh Siti', 'NIP 0001', 'Petugas' ), array( 'pikat-kop-garis' ) );
	sama( 2, substr_count( $html, 'pikat-ttd-orang' ), 'yang kosong seluruhnya dilewati' );
	Kop\simpan( array( 'baris' => array( '<b>x</b>', '', '' ) ) + KOP_CONTOH );
	memuat( sebagai( 'pikat_petugas', fn() => lembar() ), array( '&lt;b&gt;x' ), array( '<b>x' ) );
} );

tes( 'Kop disimpan admin saja, lognya tidak memuat isinya, dan yang sama tidak dicatat lagi', function () {
	$kirim = array( 'baris' => KOP_CONTOH['baris'], 'kota' => KOP_CONTOH['kota'], 'penanda' => KOP_CONTOH['penanda'] );
	foreach ( array( '', 'subscriber', 'pikat_peminjam', 'pikat_petugas', 'pikat_penanggung_jawab' ) as $role ) {
		sama( 403, kode_untuk( $role, 'pikat_simpan_kop' ), $role );
	}
	sama( 'success', kirim_form( 'pikat_simpan_kop', $kirim )['jenis'] );
	sama( KOP_CONTOH, Kop\ambil() );
	kirim_form( 'pikat_simpan_kop', $kirim );
	sama( array( 1, null ), array( jumlah_log( 'ubah_kop' ), isi_tabel( 'log' )[0]['data'] ) );
	sama( 0, preg_match( '/Contoh|NIP|Kepala/', semua_log() ) );
	$gagal = kirim_form( 'pikat_simpan_kop', array( 'kota' => str_repeat( 'x', 200 ) ) + $kirim );
	sama( 'error', $gagal['jenis'] );
	sama( KOP_CONTOH, Kop\ambil(), 'yang salah tidak menyimpan sebagian' );
	atur_opsi( array( Kop\OPSI => 'rusak' ) );
	sama( Kop\KOSONG, Kop\ambil() );
} );

tes( 'Form cetak dan lembarnya untuk petugas dan Penanggung jawab saja', function () {
	unit_baru();
	$form = pj_buka( array( 'bagian' => 'laporan', 'tampil' => 'cetak' ) );
	periksa_markup( 'cetak', $form );
	memuat( $form, array( 'value="lembar"', 'name="tempat"', 'value="unit"', 'value="jenis"', 'Jurusan' ) );
	$diminta = function ( string $role, array $alamat ): bool {
		$semula = $_GET;
		$_GET   = $alamat + array( 'bagian' => 'laporan', 'tampil' => 'lembar', 'tempat' => '1', 'bentuk' => 'unit' );
		try {
			return sebagai( $role, fn() => Publik\lembar_diminta() );
		} finally {
			$_GET = $semula;
		}
	};
	sama( array( true, true, false, false ), array_map( fn( $r ) => $diminta( $r, array() ), array( 'pikat_petugas', 'pikat_penanggung_jawab', 'pikat_peminjam', '' ) ) );
	sama( array( false, false, false ), array( $diminta( 'pikat_petugas', array( 'tempat' => '99' ) ), $diminta( 'pikat_petugas', array( 'bentuk' => 'x' ) ), $diminta( 'pikat_petugas', array( 'tampil' => 'cetak' ) ) ) );
	memuat( petugas_buka( array( 'bagian' => 'laporan', 'tampil' => 'lembar', 'tempat' => '99' ) ), array( 'Pilih tempat', 'name="tempat"' ) );
	foreach ( array( '', 'pikat_peminjam' ) as $role ) {
		foreach ( array( '', 'cetak', 'lembar', 'ekspor' ) as $tampil ) {
			memuat( sebagai( $role, fn() => buka_situs( array( 'bagian' => 'laporan', 'tampil' => $tampil, 'tempat' => '1', 'bentuk' => 'unit' ) ) ), array(), array( 'Jurusan', 'Router', 'admin-post' ) );
		}
	}
} );

tes( 'Rentang dan pilihan cetak tidak hilang setelah login', function () {
	$semula = $_GET;
	$_GET   = array( 'bagian' => 'laporan', 'tampil' => 'lembar', 'tempat' => '1', 'bentuk' => 'jenis', 'mulai' => '2026-12-01', 'sampai' => '2026-12-30' );
	try {
		memuat( Publik\alamat_sekarang(), array( 'tempat=1', 'bentuk=jenis', 'mulai=2026-12-01', 'sampai=2026-12-30' ) );
	} finally {
		$_GET = $semula;
	}
} );
