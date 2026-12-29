<?php
/**
 * Paket C: katalog, pengajuan, dan Pinjaman saya dari sisi peminjam. Datanya karangan.
 */

namespace Pikat\Tes;

use Pikat\Admin;
use Pikat\Database;
use Pikat\Jenis;
use Pikat\Peminjam;
use Pikat\Pengajuan;
use Pikat\Publik;
use Pikat\Unit;

defined( 'ABSPATH' ) || exit;

/** Sebagai peminjam ini. Akunnya tiruan, tidak ada di tabel pengguna. */
function sebagai_peminjam( int $id, callable $kerja ): mixed {
	Database\perbarui( 'peminjam', array( 'user_id' => null ), array( 'user_id' => 987654321 ) );
	Database\perbarui( 'peminjam', array( 'user_id' => 987654321 ), array( 'id' => $id ) );
	return sebagai( 'pikat_peminjam', $kerja );
}

/** Jenis yang boleh diajukan semua orang, beserta unitnya. */
function jenis_diajukan( string $nama = 'Router', int $unit = 3, array $ganti = array() ): int {
	tempat_tes();
	$isian = array_merge( array( 'nama' => $nama, 'izin' => 'semua' ), $ganti );
	if ( $unit ) {
		$isian['unit'] = array( 'nomor' => strtoupper( substr( $nama, 0, 3 ) ) . '-01', 'tempat_asal_id' => 1, 'jumlah' => $unit );
	}
	return jenis_baru( $isian );
}

function tempat_tes(): void {
	if ( ! \Pikat\Tempat\ambil( 1 ) ) {
		\Pikat\Tempat\simpan( 0, 'Jurusan' );
		\Pikat\Tempat\simpan( 0, 'Fakultas' );
	}
}

function isian_ajukan( array $jumlah, array $ganti = array() ): array {
	return array_merge( array( 'jumlah' => $jumlah, 'keperluan' => 'Praktikum contoh', 'tenggat' => jam_form( '+1 day' ) ), $ganti );
}

function ajukan( int $orang, array $jumlah, array $ganti = array() ): int {
	return Pengajuan\ajukan( $orang, isian_ajukan( $jumlah, $ganti ) );
}

tes( 'Aksi peminjam terpisah, dan semuanya mengecek hak akses, nonce, lalu kepemilikan', function () {
	$aksi = Publik\daftar_aksi();
	sama( array( 'pikat_ajukan', 'pikat_batalkan_pengajuan', 'pikat_minta_waktu', 'pikat_perbaiki_daftar' ), array_keys( $aksi ) );
	sama( array(), array_intersect_key( $aksi, Admin\daftar_aksi() ), 'tidak bercampur dengan milik petugas' );
	$orang = peminjam_baru();
	foreach ( $aksi as $nama => $penangan ) {
		foreach ( array( '', 'subscriber', 'pikat_petugas', 'pikat_penanggung_jawab', 'administrator' ) as $role ) {
			sebagai( $role, function () use ( $nama, $penangan, $role ) {
				$_REQUEST['_wpnonce'] = wp_create_nonce( $nama );
				sama( 403, kode_penolakan( $penangan ), "$nama sebagai $role" );
			} );
		}
		sebagai_peminjam( $orang, function () use ( $nama, $penangan ) {
			unset( $_REQUEST['_wpnonce'] );
			sama( 403, kode_penolakan( $penangan ), $nama . ' tanpa nonce' );
			$_REQUEST['_wpnonce'] = 'salah';
			sama( 403, kode_penolakan( $penangan ), $nama . ' nonce salah' );
			unset( $_REQUEST['_wpnonce'] );
		} );
		sama( true, false !== has_action( 'admin_post_nopriv_' . $nama ), $nama . ' tanpa login' );
	}
	// Peminjam juga tidak bisa memakai aksi petugas.
	sebagai_peminjam( $orang, function () {
		foreach ( Admin\daftar_aksi() as $nama => $penangan ) {
			$_REQUEST['_wpnonce'] = wp_create_nonce( $nama );
			sama( 403, kode_penolakan( $penangan ), $nama );
		}
		unset( $_REQUEST['_wpnonce'] );
	} );
} );

tes( 'J-2 pengajuan berisi beberapa jenis tersimpan bersama', function () {
	$router = jenis_diajukan();
	$laptop = jenis_diajukan( 'Laptop', 1 );
	$orang  = peminjam_baru();
	$hasil  = sebagai_peminjam( $orang, fn() => kirim_form( 'pikat_ajukan', array(
		'jumlah'      => array( $router => '2', $laptop => '1' ),
		'keperluan'   => 'Praktikum jaringan',
		'tenggat'     => jam_form( '+1 day' ),
		'peminjam_id' => 999,
	) ) );
	sama( 'success', $hasil['jenis'], $hasil['teks'] );
	sama( true, str_contains( $hasil['tujuan'], 'bagian=pinjaman-saya' ) );
	$satu = Pengajuan\milik( $orang )[0];
	sama( array( 'menunggu', 'Praktikum jaringan', (string) $orang ), array( $satu->status, $satu->keperluan, $satu->peminjam_id ) );
	sama( array( 'Router' => '2', 'Laptop' => '1' ), array_column( $satu->isi, 'jumlah_diminta', 'nama_jenis' ) );
	sama( 0, jumlah_baris( 'pinjaman' ), 'belum ada unit yang terkunci' );
} );

tes( 'J-2 keperluan, tenggat, dan jumlah diperiksa', function () {
	$jenis = jenis_diajukan( 'Router', 3, array( 'maks_per_orang' => '30' ) );
	$orang = peminjam_baru();
	ditolak( fn() => ajukan( $orang, array( $jenis => 1 ), array( 'keperluan' => ' ' ) ), 'Keperluan' );
	ditolak( fn() => ajukan( $orang, array( $jenis => 1 ), array( 'tenggat' => '' ) ), 'Tenggat' );
	ditolak( fn() => ajukan( $orang, array( $jenis => 1 ), array( 'tenggat' => jam_form( '-1 hour' ) ) ), 'setelah waktu sekarang' );
	ditolak( fn() => ajukan( $orang, array( $jenis => 0 ) ), 'Pilih' );
	ditolak( fn() => ajukan( $orang, array() ), 'Pilih' );
	ditolak( fn() => ajukan( $orang, array( $jenis => 21 ) ), 'paling banyak 20' );
	sama( array( 0, 0 ), array( jumlah_baris( 'pengajuan' ), jumlah_baris( 'pengajuan_isi' ) ) );
	ajukan( $orang, array( $jenis => 20 ) );
} );

tes( 'J-1 jenis yang ditutup atau diarsipkan tidak bisa diajukan walaupun ID-nya dikirim langsung', function () {
	$tutup  = jenis_diajukan( 'Router', 1, array( 'izin' => 'tidak' ) );
	$khusus = jenis_diajukan( 'Laptop', 1, array( 'izin' => 'khusus' ) );
	$arsip  = jenis_diajukan( 'Obeng', 0 );
	$buka   = jenis_diajukan( 'Kabel', 1 );
	Jenis\arsipkan( $arsip );
	$orang = peminjam_baru();
	$bos   = peminjam_baru( array( 'nama' => 'Contoh Khusus', 'golongan' => 'khusus' ) );
	foreach ( array( $tutup, $khusus, $arsip, 999 ) as $id ) {
		$pesan[] = sebagai_peminjam( $orang, fn() => kirim_form( 'pikat_ajukan', isian_ajukan( array( $buka => 1, $id => 1 ) ) ) )['teks'];
	}
	sama( 1, count( array_unique( $pesan ) ), 'pesannya sama, jadi tidak membocorkan jenis yang ada' );
	sama( 0, jumlah_baris( 'pengajuan' ) );
	foreach ( array( $tutup, $arsip ) as $id ) {
		ditolak( fn() => ajukan( $bos, array( $id => 1 ) ), 'tidak bisa diajukan' );
	}
	ajukan( $bos, array( $khusus => 1, $buka => 1 ) );
} );

tes( 'J-5 batas per jenis menghitung yang diminta, dipinjam, dan hilang', function () {
	// Yang diuji bukan penahanan (W-4), yang akan menolak orang ini lebih dulu.
	atur_opsi( array( 'pikat_tahan_tanggungan' => 0 ) );
	$jenis = jenis_diajukan( 'Router', 6 );
	$orang = peminjam_baru();
	$unit  = array_map( 'intval', array_column( Unit\milik_jenis( $jenis ), 'id' ) );
	pinjam( $unit[0], array( 'peminjam_id' => $orang ) );
	pinjaman_hilang( $unit[1], array( 'peminjam_id' => $orang ) );
	$selesai = pinjam( $unit[2], array( 'peminjam_id' => $orang ) );
	\Pikat\Penerimaan\terima( $selesai, 1, array(), '' );
	$minta = ajukan( $orang, array( $jenis => 2 ) );
	ditolak( fn() => ajukan( $orang, array( $jenis => 2 ) ), 'paling banyak 1 lagi' );
	ajukan( $orang, array( $jenis => 1 ) );
	ditolak( fn() => ajukan( $orang, array( $jenis => 1 ) ), 'paling banyak 5' );
	Pengajuan\batalkan( $minta, $orang );
	ajukan( $orang, array( $jenis => 2 ) );
	// Orang lain punya jatahnya sendiri, dan golongan Khusus tidak dibatasi angka ini.
	ajukan( peminjam_baru( array( 'nama' => 'Contoh Lain' ) ), array( $jenis => 5 ) );
	ajukan( peminjam_baru( array( 'nama' => 'Contoh Khusus', 'golongan' => 'khusus' ) ), array( $jenis => 20 ) );
	$satu = jenis_diajukan( 'Laptop', 2, array( 'maks_per_orang' => '1' ) );
	ditolak( fn() => ajukan( $orang, array( $satu => 2 ) ), 'paling banyak 1' );
} );

tes( 'J-3 pengajuan orang lain dijawab sama persis dengan ID yang tidak ada', function () {
	$jenis = jenis_diajukan();
	$andi  = peminjam_baru( array( 'nama' => 'Contoh Andi' ) );
	$budi  = peminjam_baru( array( 'nama' => 'Contoh Budi' ) );
	$milik = ajukan( $andi, array( $jenis => 1 ) );
	$jawab = fn( int $id ) => sebagai_peminjam( $budi, fn() => kirim_form( 'pikat_batalkan_pengajuan', array( 'id' => $id ) ) );
	$lain  = $jawab( $milik );
	$tiada = $jawab( 999 );
	sama( $tiada, $lain );
	sama( true, str_contains( $lain['teks'], 'tidak ditemukan' ) );
	sama( 'menunggu', Pengajuan\milik( $andi )[0]->status );
} );

tes( 'J-6 pengajuan yang menunggu bisa dibatalkan sekali', function () {
	$orang = peminjam_baru();
	$id    = ajukan( $orang, array( jenis_diajukan() => 1 ) );
	sama( 'success', sebagai_peminjam( $orang, fn() => kirim_form( 'pikat_batalkan_pengajuan', array( 'id' => $id ) ) )['jenis'] );
	sama( 'dibatalkan', Pengajuan\milik( $orang )[0]->status );
	ditolak( fn() => Pengajuan\batalkan( $id, $orang ), 'sudah' );
} );

tes( 'J-4 katalog menampilkan yang boleh diajukan, jumlahnya, dan perkiraan kembali tanpa nama', function () {
	jenis_diajukan( 'Obeng', 1, array( 'izin' => 'tidak' ) );
	jenis_diajukan( 'Laptop', 1, array( 'izin' => 'khusus' ) );
	$router = jenis_diajukan( 'Router', 2, array( 'merek' => 'Mikrotik' ) );
	$monitor = jenis_diajukan( 'Monitor', 2 );
	$lain   = peminjam_baru( array( 'nama' => 'Contoh Rahasia', 'identitas' => 'NIM-RAHASIA' ) );
	foreach ( Unit\milik_jenis( $monitor ) as $ke => $unit ) {
		$id = pinjam( (int) $unit->id, array( 'peminjam_id' => $lain ) );
		// Yang sudah lewat tidak boleh jadi perkiraan.
		atur_pinjaman( $id, array( 'tenggat' => $ke ? jam_utc( '+2 hours' ) : jam_utc( '-2 hours' ) ) );
	}
	$orang = peminjam_baru( array( 'nama' => 'Contoh Andi' ) );
	$html  = sebagai_peminjam( $orang, fn() => buka_situs( array( 'bagian' => 'katalog' ) ) );
	sama( 0, preg_match( '/rahasia|Obeng|Laptop/i', $html ) );
	sama( true, str_contains( $html, 'Tersedia 2' ) && str_contains( $html, 'Mikrotik' ) );
	sama( true, str_contains( $html, 'Kembali ' . \Pikat\Waktu\tampil_kalimat( jam_utc( '+2 hours' ) ) ), 'perkiraan kembali' );
	sama( 1, substr_count( $html, '>Pinjam<' ), 'yang habis tidak punya tombol' );
	Database\perbarui( 'pinjaman', array( 'tenggat' => jam_utc( '-1 hour' ) ), array( 'peminjam_id' => $lain ) );
	$html = sebagai_peminjam( $orang, fn() => buka_situs( array( 'bagian' => 'katalog' ) ) );
	sama( true, str_contains( $html, 'Sedang habis' ) );
	sama( 0, preg_match( '/Kembali (kemarin|hari ini)/', $html ), 'tanpa perkiraan kalau semuanya sudah lewat' );
	// Kotak cari dan kategori.
	$html = sebagai_peminjam( $orang, fn() => buka_situs( array( 'bagian' => 'katalog', 'cari' => 'mikro' ) ) );
	sama( array( true, false ), array( str_contains( $html, 'Router' ), str_contains( $html, 'Monitor' ) ) );
	// Nomor unit bukan urusan peminjam, jadi tidak ikut dicari.
	sama( false, str_contains( sebagai_peminjam( $orang, fn() => buka_situs( array( 'bagian' => 'katalog', 'cari' => 'ROU-01' ) ) ), 'Tersedia 2' ) );
	$khusus = peminjam_baru( array( 'nama' => 'Contoh Khusus', 'golongan' => 'khusus' ) );
	sama( true, str_contains( sebagai_peminjam( $khusus, fn() => buka_situs( array( 'bagian' => 'katalog' ) ) ), 'Laptop' ) );
} );

tes( 'Pilihan katalog dibawa lewat alamat, jadi jalan tanpa JavaScript', function () {
	$router = jenis_diajukan();
	$tutup  = jenis_diajukan( 'Obeng', 1, array( 'izin' => 'tidak' ) );
	$orang  = peminjam_baru();
	$html   = sebagai_peminjam( $orang, fn() => buka_situs( array( 'bagian' => 'katalog', 'cari' => 'rout', 'pilih' => array( $router => '2', $tutup => '1', 'x' => 'y', 999 => '3' ) ) ) );
	$cari   = dokumen( $html );
	sama( 1, preg_match( '/<strong>2 barang<\/strong> dipilih/', $html ), 'yang ditutup tidak ikut dihitung' );
	sama( '2', $cari->query( '//form[@method="get"]//input[@name="pilih[' . $router . ']"]' )[0]?->getAttribute( 'value' ), 'pencarian membawa pilihannya' );
	$lanjut = urldecode( (string) $cari->query( '//*[@class="pikat-keranjang"]//a' )[0]?->getAttribute( 'href' ) );
	sama( true, str_contains( $lanjut, 'tampil=ajukan' ) && str_contains( $lanjut, "pilih[$router]=2" ), $lanjut );
	$html = sebagai_peminjam( $orang, fn() => buka_situs( array( 'bagian' => 'katalog', 'tampil' => 'ajukan', 'pilih' => array( $router => '2' ) ) ) );
	$cari = dokumen( $html );
	sama( '2', $cari->query( '//input[@name="jumlah[' . $router . ']"]' )[0]?->getAttribute( 'value' ) );
	sama( 1, $cari->query( '//form[@method="post"]//input[@name="keperluan"]' )->length );
	foreach ( array( array( 'pilih' => 'bukan daftar' ), array( 'pilih' => array( $router => array( 'x' ) ) ), array( 'pilih' => array( $router => '-5' ) ), array( 'tampil' => 'ajukan' ) ) as $aneh ) {
		$html = sebagai_peminjam( $orang, fn() => buka_situs( array( 'bagian' => 'katalog' ) + $aneh ) );
		sama( array( true, false ), array( str_contains( $html, '</main>' ), str_contains( $html, 'dipilih' ) ), wp_json_encode( $aneh ) );
	}
} );

tes( 'Pinjaman saya memakai kalimat peminjam dan tidak memuat orang lain', function () {
	// Yang diuji bukan penahanan (W-4), yang akan menolak orang ini lebih dulu.
	atur_opsi( array( 'pikat_tahan_tanggungan' => 0 ) );
	$jenis = jenis_diajukan( 'Router', 6 );
	$unit  = array_map( 'intval', array_column( Unit\milik_jenis( $jenis ), 'id' ) );
	$orang = peminjam_baru( array( 'nama' => 'Contoh Andi' ) );
	$lain  = peminjam_baru( array( 'nama' => 'Contoh Rahasia' ) );
	pinjam( $unit[0], array( 'peminjam_id' => $lain, 'keperluan' => 'Rahasia' ) );
	ajukan( $lain, array( $jenis => 1 ), array( 'keperluan' => 'Rahasia juga' ) );
	$dibawa = pinjam( $unit[1], array( 'peminjam_id' => $orang, 'tenggat' => jam_form( '+3 hours' ) ) );
	$telat  = pinjam( $unit[2], array( 'peminjam_id' => $orang ) );
	atur_pinjaman( $telat, array( 'tenggat' => jam_utc( '-25 hours' ) ) );
	$cek = pinjam( $unit[3], array( 'peminjam_id' => $orang ) );
	\Pikat\Penerimaan\terima( $cek, 1, array(), 'Catatan petugas' );
	pinjaman_hilang( $unit[4], array( 'peminjam_id' => $orang ) );
	ajukan( $orang, array( $jenis => 1 ) );
	$html = sebagai_peminjam( $orang, fn() => buka_situs( array( 'bagian' => 'pinjaman-saya' ) ) );
	foreach ( array( 'Menunggu keputusan petugas.', 'Kembalikan sebelum ' . \Pikat\Waktu\tampil_kalimat( pinjaman_tenggat( $dibawa ) ) . '.', 'Terlambat 1 hari. Segera kembalikan ke Jurusan.', 'Sudah diterima. Tidak ada yang perlu kamu lakukan.', 'pikat_batalkan_pengajuan' ) as $teks ) {
		sama( true, str_contains( $html, $teks ), $teks );
	}
	sama( 0, preg_match( '/rahasia|Catatan petugas|bagian=(meja|barang|peminjam|tempat)\b/i', $html ) );
	sama( 1, preg_match( '/Pinjaman saya\s*<span class="pikat-angka">5</', $html ), 'angka di menu' );
} );

function pinjaman_tenggat( int $id ): string {
	return \Pikat\Pinjaman\ambil( $id )->tenggat;
}

tes( 'Kelengkapan yang belum kembali disebutkan ke peminjamnya', function () {
	$orang = peminjam_baru();
	$id    = pinjam( unit_baru(), array( 'peminjam_id' => $orang ) );
	terima( $id, array( 'Adaptor' => 'belum_kembali' ) + LENGKAP );
	$html  = sebagai_peminjam( $orang, fn() => buka_situs( array( 'bagian' => 'pinjaman-saya' ) ) );
	sama( true, str_contains( $html, 'Adaptor belum kembali.' ) && ! str_contains( $html, 'Tidak ada yang perlu kamu lakukan' ) );
} );

tes( 'Peminjam tanpa data atau yang diarsipkan diberi tahu harus menghubungi siapa', function () {
	jenis_diajukan();
	foreach ( array( 'katalog', 'pinjaman-saya' ) as $bagian ) {
		$html = sebagai( 'pikat_peminjam', fn() => buka_situs( array( 'bagian' => $bagian ) ) );
		sama( array( true, false ), array( str_contains( $html, 'Hubungi petugas' ), str_contains( $html, 'Router' ) ), $bagian );
	}
	$orang = peminjam_baru();
	Peminjam\arsipkan( $orang );
	$html = sebagai_peminjam( $orang, fn() => buka_situs( array( 'bagian' => 'katalog' ) ) );
	sama( true, str_contains( $html, 'Hubungi petugas' ) );
	$hasil = sebagai_peminjam( $orang, fn() => kirim_form( 'pikat_ajukan', isian_ajukan( array( 1 => 1 ) ) ) );
	sama( 'error', $hasil['jenis'] );
	sama( 0, jumlah_baris( 'pengajuan' ) );
} );

tes( 'Peminjam dengan pengajuan yang menunggu tidak bisa diarsipkan', function () {
	$orang = peminjam_baru();
	$id    = ajukan( $orang, array( jenis_diajukan() => 1 ) );
	ditolak( fn() => Peminjam\arsipkan( $orang ), 'pengajuan' );
	Pengajuan\batalkan( $id, $orang );
	Peminjam\arsipkan( $orang );
} );

tes( 'Halaman peminjam dan Penanggung jawab memakai kelas PIKAT, berlabel, dan tidak menuju wp-admin', function () {
	$jenis = jenis_diajukan();
	$orang = peminjam_baru();
	ajukan( $orang, array( $jenis => 1 ) );
	$semua = array();
	foreach ( array( array( 'bagian' => 'katalog', 'pilih' => array( $jenis => 1 ) ), array( 'bagian' => 'katalog', 'tampil' => 'ajukan', 'pilih' => array( $jenis => 1 ) ), array( 'bagian' => 'pinjaman-saya' ) ) as $alamat ) {
		$semua[ wp_json_encode( $alamat ) ] = sebagai_peminjam( $orang, fn() => buka_situs( $alamat ) );
	}
	foreach ( array( array( 'bagian' => 'pantau' ), array( 'bagian' => 'pantau-barang' ), array( 'bagian' => 'pantau-barang', 'id' => $jenis ) ) as $alamat ) {
		$semua[ wp_json_encode( $alamat ) ] = sebagai( 'pikat_penanggung_jawab', fn() => buka_situs( $alamat ) );
	}
	foreach ( $semua as $nama => $html ) {
		periksa_markup( $nama, $html );
		sama( false, str_contains( str_replace( admin_url( 'admin-post.php' ), '', $html ), 'wp-admin' ), $nama );
	}
} );
