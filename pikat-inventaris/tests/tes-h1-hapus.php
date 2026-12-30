<?php
/**
 * Hapus data saat plugin dihapus (U-5), dan kode yang lebih lama dari strukturnya (U-6).
 *
 * Multisite ada di multisite.php, karena WordPress tidak bisa berpindah mode di tengah jalan.
 */

namespace Pikat\Tes;

use Pikat\Admin;
use Pikat\Database;
use Pikat\Halaman;
use Pikat\HapusData;
use Pikat\Pemasangan;
use Pikat\Pemeriksa;
use Pikat\Pengaturan;

defined( 'ABSPATH' ) || exit;

/** Semua yang disentuh penghapusan dialihkan ke salinan: opsi, role, akun, dan media. */
function dengan_situs_tiruan( callable $kerja ): void {
	dengan_media( static function () use ( $kerja ): void {
		dengan_akun( static function () use ( $kerja ): void {
			global $wpdb;
			$asli   = $wpdb->options;
			$tiruan = Hasil::$awalan . 'pikat_situs_options';
			try {
				$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $tiruan ) );
				$wpdb->query( $wpdb->prepare( 'CREATE TABLE %i LIKE %i', $tiruan, $asli ) );
				$wpdb->query( $wpdb->prepare( 'INSERT INTO %i SELECT * FROM %i', $tiruan, $asli ) );
				$wpdb->options = $tiruan;
				wp_cache_flush();
				$kerja();
			} finally {
				$wpdb->options = $asli;
				$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $tiruan ) );
				wp_cache_flush();
				wp_roles()->for_site();
				// Tabel PIKAT milik tes ikut terhapus, dan tes berikutnya membutuhkannya.
				Database\buat_tabel();
			}
		} );
	} );
}

/** @return string[] Sidik semua tabel PIKAT dan tabel WordPress yang dialihkan. */
function sidik_database(): array {
	global $wpdb;
	$sidik = array();
	foreach ( $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( Hasil::$awalan . 'pikat_' ) . '%' ) ) as $tabel ) {
		$sidik[ $tabel ] = $wpdb->get_row( $wpdb->prepare( 'CHECKSUM TABLE %i', $tabel ) )->Checksum;
	}
	return $sidik;
}

/** Mengisi setiap jenis barang milik PIKAT. @return object ID yang dipakai pemeriksaan sesudahnya. */
function situs_terisi(): object {
	$id = (object) array();
	pinjam( unit_baru() );
	jenis_baru( array( 'nama' => 'Berfoto' ), gambar_tes( 'imagejpeg' ) );
	$id->foto       = (int) $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT post_id FROM %i WHERE meta_key = %s', $GLOBALS['wpdb']->postmeta, '_pikat_foto' ) );
	$id->media_lain = wp_insert_attachment( array( 'post_title' => 'Milik orang lain', 'post_mime_type' => 'image/jpeg' ) );
	$id->halaman    = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'PIKAT' ) );
	update_option( Halaman\OPSI, $id->halaman );
	foreach ( array_keys( Pengaturan\BAWAAN ) as $opsi ) {
		$GLOBALS['wpdb']->replace( $GLOBALS['wpdb']->options, array( 'option_name' => $opsi, 'option_value' => '1' ) );
	}
	set_transient( 'pikat_pesan_77', array( 'teks' => 'titipan' ), 300 );
	set_transient( 'milik_lain', 'tetap', 300 );
	Pemasangan\pasang_role();
	Pemeriksa\jadwalkan();
	$id->peminjam = wp_insert_user( array( 'user_login' => 'contoh.murni', 'user_pass' => 'x', 'role' => 'pikat_peminjam' ) );
	$id->penulis  = wp_insert_user( array( 'user_login' => 'contoh.penulis', 'user_pass' => 'x', 'role' => 'author' ) );
	$penulis      = new \WP_User( $id->penulis );
	$penulis->add_role( 'pikat_petugas' );
	$penulis->add_cap( 'pikat_pantau' );
	get_role( 'editor' )->add_cap( 'pikat_pantau' );
	return $id;
}

tes( 'U-5 pilihannya bawaannya mati, dan menghapus plugin tidak mengubah apa pun', function () {
	dengan_situs_tiruan( function () {
		delete_option( HapusData\OPSI );
		$id = situs_terisi();
		sama( false, HapusData\menyala() );
		$semula = sidik_database();
		sama( true, count( $semula ) > count( Database\struktur() ), 'tabel tiruannya ikut dibandingkan' );
		HapusData\jalankan();
		update_option( HapusData\OPSI, '0', false );
		$dimatikan = sidik_database();
		HapusData\jalankan();
		sama( $dimatikan, sidik_database(), 'dimatikan' );
		delete_option( HapusData\OPSI );
		sama( $semula, sidik_database(), 'belum pernah diatur' );
		sama( true, file_exists( get_attached_file( $id->foto ) ) );
	} );
} );

tes( 'U-5 kalau menyala, semua milik PIKAT hilang dan yang lain tetap', function () {
	dengan_situs_tiruan( function () {
		global $wpdb;
		$id     = situs_terisi();
		$berkas = get_attached_file( $id->foto );
		$akun   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $wpdb->users ) );
		sama( true, file_exists( $berkas ) );
		HapusData\atur( true );
		HapusData\jalankan();
		wp_cache_flush();

		foreach ( array_keys( Database\struktur() ) as $nama ) {
			sama( null, $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( Database\tabel( $nama ) ) ) ), $nama );
		}
		sama( array(), $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, '%pikat%' ) ) );
		sama( 'tetap', get_transient( 'milik_lain' ) );
		sama( false, wp_next_scheduled( Pemeriksa\HOOK ) );

		wp_roles()->for_site();
		foreach ( wp_roles()->roles as $role => $isi ) {
			sama( array(), HapusData\milik_pikat( array( $role => true ) + $isi['capabilities'] ), $role );
		}
		sama( true, get_role( 'administrator' )->has_cap( 'manage_options' ) );

		sama( array( null, false ), array( get_post( $id->foto ), file_exists( $berkas ) ) );
		sama( 'attachment', get_post_type( $id->media_lain ) );
		sama( 'trash', get_post_status( $id->halaman ) );

		sama( $akun, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $wpdb->users ) ), 'tidak ada akun yang hilang' );
		sama( array( array(), array( 'author' ) ), array( ( new \WP_User( $id->peminjam ) )->roles, ( new \WP_User( $id->penulis ) )->roles ) );
		sama( '0', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE meta_value LIKE %s', $wpdb->usermeta, '%pikat%' ) ) );
	} );
} );

tes( 'U-5 penghapusan yang terputus bisa diulang', function () {
	dengan_situs_tiruan( function () {
		global $wpdb;
		situs_terisi();
		HapusData\atur( true );
		$putus = static function ( string $kueri ): string {
			if ( str_contains( $kueri, 'DROP TABLE' ) && str_contains( $kueri, Database\tabel( 'pinjaman' ) . '`' ) ) {
				throw new \RuntimeException( 'terputus' );
			}
			return $kueri;
		};
		add_filter( 'query', $putus );
		try {
			HapusData\jalankan();
			$sampai = 'selesai';
		} catch ( \RuntimeException $e ) {
			$sampai = $e->getMessage();
		} finally {
			remove_filter( 'query', $putus );
		}
		sama( array( 'terputus', true ), array( $sampai, HapusData\menyala() ) );
		HapusData\jalankan();
		wp_cache_flush();
		sama( array( null, false ), array( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( Database\tabel( 'pinjaman' ) ) ) ), HapusData\menyala() ) );
	} );
} );

/** @return string[] GLOB_BRACE tidak ada di Alpine, jadi tiap folder dibaca sendiri. */
function berkas_kode(): array {
	return array_merge( ...array_map( static fn( $folder ) => glob( dirname( PIKAT_FILE ) . "/$folder/*.php" ), array( 'includes', 'admin', 'publik' ) ) );
}

/** Nama opsi yang dipakai kode, dibaca dari berkasnya. */
function opsi_di_kode(): array {
	$ketemu = array();
	foreach ( berkas_kode() as $berkas ) {
		$isi = file_get_contents( $berkas );
		preg_match( '/^namespace ([\w\\\\]+);/m', $isi, $ruang );
		preg_match_all( '/\b(?:get|update|add|delete)_option\(\s*([^,)\s]+)/', $isi, $semua );
		foreach ( $semua[1] as $nama ) {
			if ( "'" === $nama[0] ) {
				$ketemu[] = trim( $nama, "'" );
			} elseif ( '$opsi' === $nama ) {
				array_push( $ketemu, ...array_keys( Pengaturan\BAWAAN ) );
			} else {
				// Nama yang tidak dikenali menggagalkan tes, supaya tidak ada opsi yang terlewat diam-diam.
				$ketemu[] = constant( str_contains( $nama, '\\' ) ? 'Pikat\\' . $nama : $ruang[1] . '\\' . $nama );
			}
		}
	}
	return HapusData\milik_pikat( array_flip( $ketemu ) );
}

tes( 'U-5 daftar yang dihapus sama dengan yang dipakai kode', function () {
	$kode   = opsi_di_kode();
	$daftar = HapusData\SEMUA_OPSI;
	sama( HapusData\OPSI, end( $daftar ), 'pilihannya dihapus paling akhir' );
	sort( $kode );
	sort( $daftar );
	sama( $kode, $daftar );

	$role = array_values( array_filter( array_keys( wp_roles()->roles ), static fn( $nama ) => str_starts_with( $nama, 'pikat_' ) ) );
	sama( array(), array_diff( $role, HapusData\SEMUA_ROLE ) );
	preg_match_all( "/^\t\t'(pikat_\w+)' +=> array\( '/m", file_get_contents( dirname( PIKAT_FILE ) . '/includes/pemasangan.php' ), $dipasang );
	sama( HapusData\SEMUA_ROLE, $dipasang[1] );

	// Transient dan jadwalnya dicari menurut nama ini.
	$kode = implode( '', array_map( 'file_get_contents', berkas_kode() ) );
	sama( 2, preg_match_all( "/\bset_transient\( (?:'pikat_|nama_jeda\(\))/", $kode ) );
	sama( 2, preg_match_all( '/\bset_transient\(/', $kode ) );
	sama( 1, preg_match_all( '/\bwp_schedule_(?:single_)?event\(/', $kode ) );
	sama( 0, preg_match_all( '/\b(?:add|update)_(?:user|site|network|term|comment)_(?:meta|option)\(/', $kode ) );
} );

tes( 'U-5 uninstall.php berhenti kalau tidak dipanggil WordPress', function () {
	$isi = file_get_contents( dirname( PIKAT_FILE ) . '/uninstall.php' );
	sama( true, strpos( $isi, "defined( 'WP_UNINSTALL_PLUGIN' ) || exit;" ) < strpos( $isi, 'require_once' ) );
} );

tes( 'U-5 hanya admin yang bisa mengubah pilihan hapus data, dan perubahannya masuk log', function () {
	dengan_situs_tiruan( function () {
		delete_option( HapusData\OPSI );
		foreach ( array( 'pikat_peminjam', 'pikat_petugas', 'pikat_penanggung_jawab' ) as $role ) {
			$_POST = array( 'hapus_data' => '1' );
			sama( 403, kode_untuk( $role, 'pikat_simpan_hapus_data' ), $role );
			$_POST = array();
		}
		sama( array( false, 0 ), array( HapusData\menyala(), jumlah_log( 'ubah_hapus_data' ) ) );
		sama( 'warning', kirim_form( 'pikat_simpan_hapus_data', array( 'hapus_data' => '1' ) )['jenis'] );
		sama( array( true, array( HapusData\OPSI => 1 ) ), array( HapusData\menyala(), data_log( 'ubah_hapus_data' ) ) );
		kirim_form( 'pikat_simpan_hapus_data', array( 'hapus_data' => '1' ) );
		sama( 1, jumlah_log( 'ubah_hapus_data' ), 'tidak berubah berarti tidak dicatat' );
		// Menyimpan pengaturan lain tidak menyentuh pilihan ini.
		kirim_form( 'pikat_simpan_pengaturan', isian_pengaturan() );
		sama( true, HapusData\menyala() );
		sama( 'success', kirim_form( 'pikat_simpan_hapus_data', array() )['jenis'] );
		sama( array( false, 2 ), array( HapusData\menyala(), jumlah_log( 'ubah_hapus_data' ) ) );
		dengan_log_rusak( static fn() => kirim_form( 'pikat_simpan_hapus_data', array( 'hapus_data' => '1' ) ) );
		sama( false, HapusData\menyala(), 'tanpa jejak, tidak menyala' );
	} );
} );

tes( 'U-5 formnya menyebut jumlah data dan nasib akunnya', function () {
	pinjam( unit_baru() );
	unit_baru( 'Dua' );
	$html = isi_halaman( fn() => Admin\tampilkan_menu_dashboard() );
	foreach ( array( 'Sekarang ada 2 unit dan 1 pinjaman', 'Akun WordPress milik orangnya tidak dihapus', 'tidak bisa dibatalkan' ) as $teks ) {
		sama( true, str_contains( $html, $teks ), $teks );
	}
	sama( false, str_contains( sebagai( 'pikat_petugas', fn() => isi_halaman( fn() => Admin\tampilkan_menu_dashboard() ) ), 'hapus_data' ), 'petugas tidak melihatnya' );
} );

tes( 'U-6 kode yang lebih lama tidak mengubah struktur dan tidak menurunkan versinya', function () {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'DROP TABLE %i', Database\tabel( 'impor' ) ) );
	try {
		$lebih_baru = (string) ( (int) Database\VERSI + 1 );
		sama( null, perbarui_dari( $lebih_baru ) );
		sama( false, Database\struktur_lengkap(), 'tidak ada yang dibuatkan' );
		sama( null, perbarui_dari( Database\VERSI ), 'versi yang sama' );
		sama( Database\VERSI, perbarui_dari( (string) ( (int) Database\VERSI - 1 ) ), 'pembanding: versi lama tetap diperbarui' );
		sama( true, Database\struktur_lengkap() );
	} finally {
		Database\buat_tabel();
	}
} );

tes( 'U-6 pemeriksa tenggat berhenti selama kodenya lebih lama', function () {
	pinjaman_telat_milik( peminjam_beremail() );
	$versi = static fn() => (string) ( (int) Database\VERSI + 1 );
	add_filter( 'pre_option_pikat_versi_db', $versi );
	try {
		sama( array(), periksa_tenggat() );
	} finally {
		remove_filter( 'pre_option_pikat_versi_db', $versi );
	}
	sama( 1, count( periksa_tenggat() ), 'pembanding: jalan lagi setelah kodenya cocok' );
} );

tes( 'Saran kebijakan privasi terdaftar dan menyebut WhatsApp', function () {
	sama( 10, has_action( 'admin_init', 'Pikat\\Privasi\\sarankan' ) );
	$teks = \Pikat\Privasi\teks();
	sama( $teks, wp_kses_post( $teks ) );
	foreach ( array( 'nomor identitas', 'WhatsApp', 'foto kerusakan', 'akunmu dihapus' ) as $isi ) {
		sama( true, str_contains( $teks, $isi ), $isi );
	}
} );
