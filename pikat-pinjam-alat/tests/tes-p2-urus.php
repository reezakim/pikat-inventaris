<?php
/**
 * P58 bagian 2: petugas menerima, menghubungkan, menolak, dan menghapus pendaftaran.
 * Semua nama, nomor, dan akun di sini karangan.
 */

namespace Pikat\Tes;

use Pikat\Admin;
use Pikat\Akun;
use Pikat\Database;
use Pikat\Peminjam;
use Pikat\Pendaftaran;

defined( 'ABSPATH' ) || exit;

const AKSI_PENDAFTARAN = array( 'pikat_pilih_daftar', 'pikat_terima_daftar', 'pikat_tolak_daftar', 'pikat_hapus_daftar', 'pikat_ganti_kode_daftar' );

/** @return array{0: int, 1: int} ID akun dan ID pendaftarannya. */
function pendaftar( array $ganti = array() ): array {
	$akun = daftarkan( $ganti );
	Surat::ambil();
	return array( $akun, (int) Pendaftaran\milik( $akun )->id );
}

/** Kiriman form petugas, dengan hak akses Petugas PIKAT saja. */
function petugas_kirim( string $aksi, array $kiriman ): array {
	return sebagai( 'pikat_petugas', fn() => kirim_form( $aksi, $kiriman ) );
}

function petugas_buka( array $alamat ): string {
	return sebagai( 'pikat_petugas', fn() => buka_situs( array( 'bagian' => 'peminjam' ) + $alamat ) );
}

/** Menggagalkan pencatatan log, yaitu langkah terakhir di setiap transaksi. */
function dengan_log_rusak( callable $kerja ): void {
	$rusak = static fn( string $kueri ) => str_contains( $kueri, 'INSERT INTO `' . Database\tabel( 'log' ) . '`' ) ? 'BUKAN SQL' : $kueri;
	add_filter( 'query', $rusak );
	try {
		$kerja();
	} finally {
		remove_filter( 'query', $rusak );
	}
}

tes( 'P-7 diterima sebagai orang baru: golongan Anggota, emailnya terpasang, lalu bisa mengajukan', function () {
	dengan_akun( function () {
		nyalakan_pendaftaran();
		$jenis = jenis_diajukan();
		list( $akun, $id ) = pendaftar( array( 'nama' => "Contoh D'Arc", 'email' => 'dewi@contoh.test' ) );
		sama( true, Pendaftaran\terima( $id ) );
		$orang = sebagai_akun( $akun, fn() => Akun\peminjam_sekarang() );
		sama(
			array( "Contoh D'Arc", 'NIM-D1', 'TI-1A', '6281200000001', 'dewi@contoh.test', 'anggota', null ),
			array( $orang->nama, $orang->identitas, $orang->kelompok, $orang->whatsapp, $orang->email, $orang->golongan, $orang->diarsipkan_pada )
		);
		sama( array( null, 0 ), array( Pendaftaran\ambil( $id ), jumlah_baris( 'pendaftaran' ) ), 'data pribadinya tidak tersimpan di dua tempat' );
		sama( 'dewi@contoh.test', get_userdata( $akun )->user_email );
		$surat = Surat::ambil();
		sama( array( array( 'dewi@contoh.test' ) ), array_column( $surat, 'ke' ), 'satu email, tanpa pemberitahuan ganti email dari WordPress' );
		sama( true, str_contains( isi_surat( $surat ), 'Pendaftaranmu diterima' ) && ! $surat[0]['dalam_transaksi'] );
		sama( array( 'user_id' => $akun, 'peminjam_id' => (int) $orang->id ), data_log( 'terima_daftar' ) );
		sama( 0, preg_match( '/Arc|NIM-D1|812000|contoh\.test/', semua_log() ) );
		$hasil = sebagai_akun( $akun, fn() => kirim_form( 'pikat_ajukan', isian_ajukan( array( $jenis => 1 ) ) ) );
		sama( 'success', $hasil['jenis'], $hasil['teks'] );
		sama( false, has_filter( 'send_email_change_email', '__return_false' ), 'hanya dimatikan selama dipasang' );
	} );
} );

tes( 'P-7 dihubungkan ke data yang dicatat petugas: riwayat terlihat, isian lama utuh, yang kosong terisi', function () {
	dengan_akun( function () {
		nyalakan_pendaftaran();
		$lama = peminjam_baru( array( 'nama' => 'Contoh Dewi', 'identitas' => '', 'kelompok' => 'Lama', 'catatan' => 'Catatan petugas', 'golongan' => 'khusus' ) );
		pinjam( unit_baru( 'RTR-77' ), array( 'peminjam_id' => $lama ) );
		list( $akun, $id ) = pendaftar( array( 'email' => 'dewi@contoh.test' ) );
		sama( array( $lama ), array_map( 'intval', array_column( Pendaftaran\calon( Pendaftaran\ambil( $id ) ), 'id' ) ) );
		sama( true, Pendaftaran\terima( $id, $lama ) );
		$orang = Peminjam\ambil( $lama );
		sama(
			array( (string) $akun, 'Contoh Dewi', 'NIM-D1', 'Lama', '6281200000001', 'dewi@contoh.test', 'khusus', 'Catatan petugas' ),
			array( $orang->user_id, $orang->nama, $orang->identitas, $orang->kelompok, $orang->whatsapp, $orang->email, $orang->golongan, $orang->catatan )
		);
		sama( array( 1, 0 ), array( jumlah_baris( 'peminjam' ), jumlah_baris( 'pendaftaran' ) ) );
		sama( true, str_contains( sebagai_akun( $akun, fn() => buka_situs( array( 'bagian' => 'pinjaman-saya' ) ) ), 'RTR-77' ) );
	} );
} );

tes( 'P-7 yang bisa dihubungkan hanya calonnya, walaupun ID lain dikirim langsung', function () {
	dengan_akun( function () {
		nyalakan_pendaftaran();
		$sama  = peminjam_baru( array( 'nama' => 'Orang Lain', 'identitas' => 'NIM-D1' ) );
		$nama  = peminjam_baru( array( 'nama' => 'Contoh Dewi', 'identitas' => '' ) );
		$bukan = array(
			'nama sama tapi identitasnya beda' => Peminjam\tambah( isian_peminjam( array( 'nama' => 'Contoh Dewi', 'identitas' => 'NIM-X' ) ), 'Contoh Dewi' ),
			'nama lain tanpa identitas'        => peminjam_baru( array( 'nama' => 'Contoh Budi', 'identitas' => '' ) ),
			'sudah punya akun'                 => Peminjam\tambah( isian_peminjam( array( 'nama' => 'Contoh Dewi', 'identitas' => '' ) ), 'Contoh Dewi' ),
			'di arsip'                         => Peminjam\tambah( isian_peminjam( array( 'nama' => 'Contoh Dewi', 'identitas' => '' ) ), 'Contoh Dewi' ),
			'tidak ada'                        => 999,
		);
		Akun\buat( $bukan['sudah punya akun'], 'contoh.punya' );
		Peminjam\arsipkan( $bukan['di arsip'] );
		list( , $id ) = pendaftar();
		$calon = array_map( 'intval', array_column( Pendaftaran\calon( Pendaftaran\ambil( $id ) ), 'id' ) );
		sort( $calon );
		sama( array( $sama, $nama ), $calon );
		$lama = isi_tabel( 'peminjam' );
		foreach ( $bukan as $soal => $orang ) {
			ditolak( fn() => Pendaftaran\terima( $id, $orang ), 'bukan pilihan' );
			sama( 'error', petugas_kirim( 'pikat_terima_daftar', array( 'id' => $id, 'orang' => (string) $orang ) )['jenis'], $soal );
		}
		sama( array( $lama, 1 ), array( isi_tabel( 'peminjam' ), jumlah_baris( 'pendaftaran' ) ) );
		// Identitasnya milik $sama, jadi tidak boleh ikut terpasang ke orang lain.
		ditolak( fn() => Pendaftaran\terima( $id, $nama ), 'sudah dipakai' );
		ditolak( fn() => Pendaftaran\terima( $id ), 'sudah dipakai' );
		sama( $lama, isi_tabel( 'peminjam' ) );
		Pendaftaran\terima( $id, $sama );
		sama( 'Orang Lain', Peminjam\ambil( $sama )->nama );
	} );
} );

tes( 'P-7 identitas milik orang yang sudah punya akun atau di arsip diarahkan ke orangnya', function () {
	dengan_akun( function () {
		nyalakan_pendaftaran();
		$andi = peminjam_baru( array( 'nama' => 'Contoh Andi', 'identitas' => 'NIM-A' ) );
		Akun\buat( $andi, 'contoh.andi' );
		$arsip = peminjam_baru( array( 'nama' => 'Contoh Arsip', 'identitas' => 'NIM-Z' ) );
		Peminjam\arsipkan( $arsip );
		$lama = isi_tabel( 'peminjam' );
		foreach ( array( array( 'NIM-A', $andi, 'lupa kata sandi', 'orang1' ), array( 'NIM-Z', $arsip, 'arsip', 'orang2' ) ) as list( $identitas, $orang, $pesan, $nama ) ) {
			list( , $id ) = pendaftar( array( 'identitas' => $identitas, 'username' => $nama ) );
			ditolak( fn() => Pendaftaran\terima( $id ), $pesan );
			ditolak( fn() => Pendaftaran\terima( $id, $orang ), 'bukan pilihan' );
			$html = petugas_buka( array( 'tampil' => 'periksa-daftar', 'id' => $id ) );
			sama( true, str_contains( $html, 'tampil=lihat&#038;id=' . $orang . '"' ), 'tautan ke orangnya' );
			sama( false, str_contains( $html, 'pikat_terima_daftar' ), 'tidak bisa diterima dari sini' );
			sama( true, str_contains( $html, 'pikat_tolak_daftar' ) );
		}
		sama( $lama, isi_tabel( 'peminjam' ) );
	} );
} );

tes( 'Email yang dipakai akun lain: tetap diterima, akunnya tanpa email, dan petugas diberi tahu', function () {
	dengan_akun( function () {
		nyalakan_pendaftaran();
		petugas_contoh( 'contohpetugas', 'dewi@contoh.test' );
		list( $akun, $id ) = pendaftar( array( 'email' => 'dewi@contoh.test' ) );
		$hasil = petugas_kirim( 'pikat_terima_daftar', array( 'id' => $id, 'orang' => 'baru' ) );
		sama( array( 'warning', true ), array( $hasil['jenis'], str_contains( $hasil['teks'], 'Emailnya' ) ), $hasil['teks'] );
		sama( '', get_userdata( $akun )->user_email );
		sama( 'dewi@contoh.test', get_user_by( 'login', 'contohpetugas' )->user_email );
		sama( 1, jumlah_baris( 'peminjam' ) );
		sama( 1, count( Surat::ambil() ), 'orangnya tetap dikabari' );
		list( , $id ) = pendaftar( array( 'username' => 'tanpa.email', 'identitas' => 'NIM-D9' ) );
		$hasil        = petugas_kirim( 'pikat_terima_daftar', array( 'id' => $id, 'orang' => 'baru' ) );
		sama( 'success', $hasil['jenis'], 'yang memang tidak mengisi email tidak diperingatkan' );
		sama( 0, count( Surat::ambil() ) );
	} );
} );

tes( 'P-8 ditolak dengan alasan, diperbaiki, lalu diterima', function () {
	dengan_akun( function () {
		nyalakan_pendaftaran();
		list( $akun, $id ) = pendaftar( array( 'email' => 'dewi@contoh.test' ) );
		ditolak( fn() => Pendaftaran\tolak( $id, ' ' ), 'wajib diisi' );
		ditolak( fn() => Pendaftaran\tolak( $id, str_repeat( 'x', 256 ) ), 'paling panjang' );
		$hasil = petugas_kirim( 'pikat_tolak_daftar', array( 'id' => $id, 'alasan' => 'NIM salah ketik' ) );
		sama( 'success', $hasil['jenis'], $hasil['teks'] );
		$baris = Pendaftaran\ambil( $id );
		sama( array( 'ditolak', 'NIM salah ketik', true, '987654321' ), array( $baris->status, $baris->alasan, null !== $baris->diputus_pada, $baris->diputus_oleh ) );
		$surat = Surat::ambil();
		sama( array( array( 'dewi@contoh.test' ) ), array_column( $surat, 'ke' ) );
		sama( true, str_contains( isi_surat( $surat ), 'NIM salah ketik' ) && str_contains( isi_surat( $surat ), 'bagian=pinjaman-saya' ) );
		sama( false, str_contains( semua_log(), 'salah ketik' ), 'alasan tidak masuk log' );
		sama( array( 'user_id' => $akun ), data_log( 'tolak_daftar' ) );
		sama( 0, Pendaftaran\jumlah_menunggu() );
		foreach ( array( fn() => Pendaftaran\terima( $id ), fn() => Pendaftaran\tolak( $id, 'x' ), fn() => Pendaftaran\hapus( $id ) ) as $lagi ) {
			ditolak( $lagi, 'sudah diurus' );
		}
		$baru = array_intersect_key( isian_daftar( array( 'identitas' => 'NIM-D2' ) ), array_flip( Pendaftaran\DATA_DIRI ) );
		sama( 'success', sebagai_akun( $akun, fn() => kirim_form( 'pikat_perbaiki_daftar', array( 'daftar' => $baru ) ) )['jenis'] );
		Pendaftaran\terima( $id );
		sama( 'NIM-D2', sebagai_akun( $akun, fn() => Akun\peminjam_sekarang() )->identitas );
	} );
} );

tes( 'P-8 Hapus menghilangkan akunnya, dan nama penggunanya bisa dipakai lagi', function () {
	dengan_akun( fn() => dengan_media( function () {
		nyalakan_pendaftaran();
		$semula            = jumlah_akun();
		list( $akun, $id ) = pendaftar( array( 'email' => 'dewi@contoh.test' ) );
		ditolak( fn() => dengan_log_rusak( fn() => Pendaftaran\hapus( $id ) ), 'gangguan' );
		sama( array( true, true ), array( null !== Pendaftaran\ambil( $id ), false !== get_userdata( $akun ) ), 'batal berarti akunnya masih ada' );
		Pendaftaran\hapus( $id );
		sama( array( $semula, 0, false ), array( jumlah_akun(), jumlah_baris( 'pendaftaran' ), get_user_by( 'login', 'contoh.dewi' ) ) );
		sama( 0, count( Surat::ambil() ) );
		sama( array( 'user_id' => $akun ), data_log( 'hapus_daftar' ) );
		sama( true, daftarkan() > 0 );
	} ) );
} );

tes( 'P-8 akun yang sudah dinaikkan admin tidak terhapus dan tidak diterima', function () {
	dengan_akun( fn() => dengan_media( function () {
		nyalakan_pendaftaran();
		$naik = array(
			'jadi petugas'       => static fn( \WP_User $u ) => $u->set_role( 'pikat_petugas' ),
			'role kedua'         => static fn( \WP_User $u ) => $u->add_role( 'pikat_petugas' ),
			'kemampuan tambahan' => static fn( \WP_User $u ) => $u->add_cap( 'edit_posts' ),
			'tanpa role'         => static fn( \WP_User $u ) => $u->set_role( '' ),
		);
		$ke = 0;
		foreach ( $naik as $soal => $naikkan ) {
			++$ke;
			list( $akun, $id ) = pendaftar( array( 'username' => 'naik.' . $ke, 'identitas' => 'N-' . $ke ) );
			$naikkan( get_userdata( $akun ) );
			ditolak( fn() => Pendaftaran\hapus( $id ), 'izin lain' );
			ditolak( fn() => Pendaftaran\terima( $id ), 'izin lain' );
			sama( true, false !== get_userdata( $akun ) && null !== Pendaftaran\ambil( $id ), $soal );
		}
		sama( 0, jumlah_baris( 'peminjam' ) );
		// Akun yang hilang tanpa lewat WordPress tetap bisa dibersihkan.
		list( $akun, $id ) = pendaftar( array( 'username' => 'hilang', 'identitas' => 'N-9' ) );
		$GLOBALS['wpdb']->delete( $GLOBALS['wpdb']->users, array( 'ID' => $akun ) );
		clean_user_cache( $akun );
		ditolak( fn() => Pendaftaran\terima( $id ), 'sudah tidak ada' );
		Pendaftaran\hapus( $id );
		sama( null, Pendaftaran\ambil( $id ) );
	} ) );
} );

tes( 'Terima yang gagal di tengah jalan tidak mengubah apa pun', function () {
	dengan_akun( function () {
		nyalakan_pendaftaran();
		list( $akun, $id ) = pendaftar( array( 'email' => 'dewi@contoh.test' ) );
		ditolak( fn() => dengan_log_rusak( fn() => Pendaftaran\terima( $id ) ), 'gangguan' );
		sama( array( 0, 'menunggu', '' ), array( jumlah_baris( 'peminjam' ), Pendaftaran\ambil( $id )->status, get_userdata( $akun )->user_email ) );
		sama( 0, count( Surat::ambil() ) );
	} );
} );

tes( 'Daftar menunggu: yang bersih bisa langsung diterima, yang meragukan harus diperiksa', function () {
	dengan_akun( function () {
		$kode = nyalakan_pendaftaran();
		peminjam_baru( array( 'nama' => 'Contoh Calon', 'identitas' => '' ) );
		peminjam_baru( array( 'nama' => 'Contoh Tercatat', 'identitas' => 'NIM-T' ) );
		$siapa = array();
		foreach ( array(
			'bersih'    => array(),
			'calon'     => array( 'nama' => 'contoh calon', 'identitas' => 'NIM-C' ),
			'tercatat'  => array( 'nama' => 'Orang Baru', 'identitas' => 'nim-t' ),
			'kembar1'   => array( 'identitas' => 'NIM-K' ),
			'kembar2'   => array( 'identitas' => 'NIM-K' ),
			'nama_sama' => array( 'nama' => 'Contoh Tercatat', 'identitas' => 'NIM-LAIN' ),
		) as $nama => $ganti ) {
			$siapa[ $nama ] = pendaftar( $ganti + array( 'username' => 'daftar.' . str_replace( '_', '.', $nama ) ) )[1];
		}
		$tanda = array();
		foreach ( Pendaftaran\menunggu() as $baris ) {
			$tanda[ (int) $baris->id ] = '' !== Pendaftaran\masalah( $baris );
		}
		sama( array_combine( $siapa, array( false, true, true, true, true, false ) ), $tanda );

		$html = petugas_buka( array( 'saring' => 'menunggu' ) );
		sama( true, str_contains( $html, 'Menunggu diterima (6)' ) );
		foreach ( $siapa as $nama => $id ) {
			$ragu = $tanda[ $id ];
			sama( array( ! $ragu, $ragu ), array( str_contains( $html, 'name="satu" value="' . $id . '"' ), str_contains( $html, 'tampil=periksa-daftar&#038;id=' . $id . '"' ) && ! str_contains( $html, 'name="satu" value="' . $id . '"' ) ), $nama );
		}
		foreach ( array( 'NIM-D1', 'TI-1A', '+6281200000001', 'Mendaftar', 'kode=' . $kode, 'Buat tautan baru', 'Terima yang dicentang', 'Hapus yang dicentang' ) as $ada ) {
			sama( true, str_contains( $html, $ada ), $ada );
		}
		periksa_markup( 'menunggu', $html );
		$html = petugas_buka( array( 'tampil' => 'periksa-daftar', 'id' => $siapa['calon'] ) );
		periksa_markup( 'periksa', $html );
		foreach ( array( 'Orang baru', 'Ini orangnya', 'Pastikan orangnya sama. Setelah dihubungkan, akun ini bisa melihat seluruh riwayat pinjamannya.' ) as $ada ) {
			sama( true, str_contains( $html, $ada ), $ada );
		}
		sama( 0, preg_match( '/type="radio"[^>]*checked/', $html ), 'petugas memilih sendiri' );
		$html = petugas_buka( array( 'tampil' => 'periksa-daftar', 'id' => $siapa['tercatat'] ) );
		sama( array( true, false ), array( str_contains( $html, 'Ini orangnya' ), str_contains( $html, 'value="baru"' ) ), 'identitasnya sudah ada, jadi tidak mungkin orang baru' );
		sama( true, str_contains( petugas_buka( array( 'tampil' => 'periksa-daftar', 'id' => $siapa['kembar1'] ) ), 'id=' . $siapa['kembar2'] . '"' ), 'tautan ke kembarannya' );
	} );
} );

tes( 'Tanpa JavaScript: Terima satu, terima yang dicentang, dan yang meragukan dilewati', function () {
	dengan_akun( function () {
		nyalakan_pendaftaran();
		$semua = array();
		for ( $i = 1; $i <= 6; $i++ ) {
			$semua[] = pendaftar( array( 'username' => 'kelas.' . $i, 'identitas' => $i > 4 ? 'KEMBAR' : 'K-' . $i, 'email' => 1 === $i ? '' : "kelas$i@contoh.test" ) )[1];
		}
		$hasil = petugas_kirim( 'pikat_pilih_daftar', array( 'satu' => (string) $semua[0], 'pilih' => array( $semua[1] ) ) );
		sama( array( 'success', 1 ), array( $hasil['jenis'], jumlah_baris( 'peminjam' ) ), 'tombol di barisnya tidak ikut menerima yang dicentang' );
		$hasil = petugas_kirim( 'pikat_pilih_daftar', array( 'satu' => (string) $semua[4] ) );
		sama( array( 'error', true ), array( $hasil['jenis'], str_contains( $hasil['tujuan'], 'periksa-daftar' ) ), 'berubah meragukan sejak halamannya dibuka' );
		$hasil = petugas_kirim( 'pikat_pilih_daftar', array( 'kerja' => 'terima', 'pilih' => array_slice( $semua, 1 ) ) );
		sama( array( 'warning', '3 diterima, 2 perlu diperiksa.' ), array( $hasil['jenis'], $hasil['teks'] ) );
		sama( array( 4, 2 ), array( jumlah_baris( 'peminjam' ), Pendaftaran\jumlah_menunggu() ) );
		sama( 3, count( Surat::ambil() ) );
		$hasil = petugas_kirim( 'pikat_pilih_daftar', array( 'kerja' => 'terima', 'pilih' => array( $semua[1] ) ) );
		sama( true, str_contains( $hasil['teks'], '1 sudah diurus' ), $hasil['teks'] );
		foreach ( array(
			array( array( 'kerja' => 'terima' ), 'Centang dulu' ),
			array( array( 'kerja' => 'hapus', 'pilih' => 'bukan daftar' ), 'Centang dulu' ),
			array( array( 'kerja' => 'terima', 'pilih' => range( 1, 51 ) ), 'aling banyak 50' ),
			array( array( 'kerja' => 'apa saja', 'pilih' => array( $semua[4] ) ), 'Pilih' ),
		) as list( $kiriman, $pesan ) ) {
			$hasil = petugas_kirim( 'pikat_pilih_daftar', $kiriman );
			sama( array( 'error', true ), array( $hasil['jenis'], str_contains( $hasil['teks'], $pesan ) ), $hasil['teks'] );
		}
		sama( 2, Pendaftaran\jumlah_menunggu() );
	} );
} );

tes( 'Hapus yang dicentang bertanya dulu di halaman berikutnya', function () {
	dengan_akun( function () {
		nyalakan_pendaftaran();
		$semula = jumlah_akun();
		$semua  = array();
		foreach ( array( 'palsu.1', 'palsu.2', 'palsu.3', 'asli' ) as $ke => $nama ) {
			$semua[] = pendaftar( array( 'username' => $nama, 'nama' => 'Contoh ' . $nama, 'identitas' => 'H-' . $ke ) );
		}
		$pilih = array_column( array_slice( $semua, 0, 3 ), 1 );
		$hasil = petugas_kirim( 'pikat_pilih_daftar', array( 'kerja' => 'hapus', 'pilih' => $pilih ) );
		sama( array( 4, false ), array( Pendaftaran\jumlah_menunggu(), isset( $hasil['jenis'] ) ), 'belum ada yang terhapus' );
		parse_str( (string) wp_parse_url( $hasil['tujuan'], PHP_URL_QUERY ), $alamat );
		sama( 'hapus-daftar', $alamat['tampil'] );
		$html = petugas_buka( $alamat );
		sama( array( true, true, false ), array( str_contains( $html, 'Contoh palsu.1' ), str_contains( $html, 'Contoh palsu.3' ), str_contains( $html, 'Contoh asli' ) ) );
		periksa_markup( 'hapus', $html );
		get_userdata( $semua[2][0] )->set_role( 'pikat_petugas' );
		dengan_media( function () use ( $pilih, &$hasil ) {
			$hasil = petugas_kirim( 'pikat_hapus_daftar', array( 'pilih' => $pilih ) );
		} );
		sama( array( 'warning', true ), array( $hasil['jenis'], str_contains( $hasil['teks'], '2 pendaftaran dihapus' ) && str_contains( $hasil['teks'], 'izin lain' ) ), $hasil['teks'] );
		sama( array( $semula + 2, 2 ), array( jumlah_akun(), jumlah_baris( 'pendaftaran' ) ) );
		sama( true, false !== get_userdata( $semua[2][0] ) );
	} );
} );

tes( 'P-2 petugas membagikan dan mengganti tautannya, atau diberi tahu kalau pendaftaran mati', function () {
	$kode  = nyalakan_pendaftaran();
	$hasil = petugas_kirim( 'pikat_ganti_kode_daftar', array() );
	sama( array( 'success', false ), array( $hasil['jenis'], Pendaftaran\kode_sah( $kode ) ), $hasil['teks'] );
	sama( true, str_contains( petugas_buka( array( 'saring' => 'menunggu' ) ), 'kode=' . Pendaftaran\kode() ) );
	atur_opsi( array( 'pikat_pendaftaran' => 0 ) );
	$html = petugas_buka( array( 'saring' => 'menunggu' ) );
	sama( array( false, true ), array( str_contains( $html, 'kode=' ), str_contains( $html, 'menu PIKAT' ) ) );
	sama( 'error', petugas_kirim( 'pikat_ganti_kode_daftar', array() )['jenis'] );
} );

tes( 'Petugas kedua melihat bahwa pendaftarannya sudah diurus, beserta keadaan terbarunya', function () {
	dengan_akun( function () {
		nyalakan_pendaftaran();
		list( , $id ) = pendaftar();
		Pendaftaran\terima( $id );
		foreach ( array( array( 'pikat_terima_daftar', array( 'orang' => 'baru' ) ), array( 'pikat_tolak_daftar', array( 'alasan' => 'x' ) ) ) as list( $aksi, $isi ) ) {
			$hasil = petugas_kirim( $aksi, array( 'id' => $id ) + $isi );
			sama( array( 'error', 'Pendaftaran ini sudah diurus. Lihat keadaan terbarunya di bawah.' ), array( $hasil['jenis'], $hasil['teks'] ) );
		}
		sama( 1, jumlah_baris( 'peminjam' ) );
		$html = petugas_buka( array( 'tampil' => 'periksa-daftar', 'id' => $id ) );
		sama( array( true, true ), array( str_contains( $html, 'sudah diurus' ), str_contains( $html, 'Menunggu diterima (0)' ) ) );
	} );
} );

tes( 'H-6 Penanggung jawab dan peminjam ditolak di semua halaman dan aksi pendaftaran', function () {
	dengan_akun( function () {
		nyalakan_pendaftaran();
		list( $akun, $id ) = pendaftar( array( 'nama' => 'Contoh Rahasia' ) );
		sama( array(), array_diff( AKSI_PENDAFTARAN, array_keys( Admin\daftar_aksi() ) ) );
		foreach ( array( 'pikat_penanggung_jawab', 'pikat_peminjam', 'subscriber', '' ) as $role ) {
			foreach ( array( array( 'saring' => 'menunggu' ), array( 'tampil' => 'periksa-daftar', 'id' => $id ), array( 'tampil' => 'hapus-daftar', 'pilih' => array( $id ) ) ) as $alamat ) {
				$html = sebagai( $role, fn() => buka_situs( array( 'bagian' => 'peminjam' ) + $alamat ) );
				sama( 0, preg_match( '/Rahasia|NIM-D1|Menunggu diterima/', $html ), $role );
			}
			foreach ( array_keys( Admin\daftar_aksi() ) as $aksi ) {
				sama( 403, kode_untuk( $role, $aksi ), $role . ' ' . $aksi );
			}
		}
		$html = sebagai( 'pikat_penanggung_jawab', fn() => buka_situs( array( 'bagian' => 'pantau' ) ) );
		sama( 0, preg_match( '/pendaftar|Rahasia/i', $html ) );
	} );
} );

tes( 'Angka Peminjam ada di menu dan Heartbeat, hanya untuk petugas', function () {
	dengan_akun( function () {
		nyalakan_pendaftaran();
		pendaftar();
		$menu = petugas_buka( array( 'bagian' => 'tempat' ) );
		sama( 1, preg_match( '#bagian=peminjam"[^>]*>Peminjam\s*<span class="pikat-angka">1</span>#', $menu ), 'angka di menu' );
		$detak = fn( array $data = array( 'pikat_peminjam' => 1 ) ) => apply_filters( 'heartbeat_received', array(), $data, 'front' );
		sama( array( 'pikat_peminjam' => 1 ), sebagai( 'pikat_petugas', $detak ) );
		sama( array( 'pikat_meja' => 0, 'pikat_peminjam' => 1 ), sebagai( 'pikat_petugas', fn() => $detak( array( 'pikat_meja' => 1, 'pikat_peminjam' => 1 ) ) ) );
		foreach ( array( 'pikat_peminjam', 'pikat_penanggung_jawab', 'subscriber', '' ) as $role ) {
			sama( array(), sebagai( $role, $detak ), $role );
		}
	} );
} );
