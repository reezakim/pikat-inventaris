<?php
/**
 * Kerangka halaman situs PIKAT: siapa boleh melihat bagian apa, menu, dan form masuk.
 */

namespace Pikat\Publik;

use Pikat\Admin;
use Pikat\Pendaftaran;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/gambar.php';
require_once __DIR__ . '/katalog.php';
require_once __DIR__ . '/pinjaman-saya.php';
require_once __DIR__ . '/pantau.php';
require_once __DIR__ . '/daftar.php';
require_once __DIR__ . '/foto-kasus.php';
require_once __DIR__ . '/lembar.php';

/** Isian alamat yang ikut dibawa melewati form masuk. */
const ISIAN_ALAMAT = array( 'tampil', 'id', 'saring', 'cari', 'jenis_id', 'dari', 'kategori', 'status', 'hal', 'mulai', 'sampai', 'tempat', 'bentuk', 'petugas', 'aksi' );

/**
 * Izin null berarti terbuka tanpa login. Kembaran berarti petugas sudah melihat isinya di
 * bagiannya sendiri, jadi tidak ditawarkan dua kali di menunya.
 *
 * @return array<string, array{judul: string, izin: ?string, isi: callable, angka?: callable, kembaran?: bool}>
 */
function daftar_bagian(): array {
	return array(
		'meja'     => array(
			'judul' => __( 'Meja', 'pikat-inventaris' ),
			'izin'  => 'pikat_kelola',
			'isi'   => 'Pikat\\Admin\\halaman_pinjaman',
			'angka' => 'Pikat\\Meja\\jumlah_menunggu',
		),
		'barang'   => array(
			'judul' => __( 'Barang', 'pikat-inventaris' ),
			'izin'  => 'pikat_kelola',
			'isi'   => 'Pikat\\Admin\\halaman_unit',
		),
		'stok'     => array(
			'judul' => __( 'Stok', 'pikat-inventaris' ),
			'izin'  => 'pikat_kelola',
			'isi'   => 'Pikat\\Admin\\halaman_stok',
			'angka' => 'Pikat\\Stok\\jumlah_menipis',
		),
		'peminjam' => array(
			'judul' => __( 'Peminjam', 'pikat-inventaris' ),
			'izin'  => 'pikat_kelola',
			'isi'   => 'Pikat\\Admin\\halaman_peminjam',
			'angka' => 'Pikat\\Pendaftaran\\jumlah_menunggu',
		),
		'tempat'   => array(
			'judul' => __( 'Tempat', 'pikat-inventaris' ),
			'izin'  => 'pikat_kelola',
			'isi'   => 'Pikat\\Admin\\tampilkan_halaman_tempat',
		),
		'pantau' => array(
			'judul'    => __( 'Pinjaman', 'pikat-inventaris' ),
			'izin'     => 'pikat_pantau',
			'kembaran' => true,
			'isi'      => __NAMESPACE__ . '\\halaman_pantau',
		),
		'pantau-barang' => array(
			'judul'    => __( 'Barang', 'pikat-inventaris' ),
			'izin'     => 'pikat_pantau',
			'kembaran' => true,
			'isi'      => __NAMESPACE__ . '\\halaman_pantau_barang',
		),
		// Setelah pantau, supaya halaman pertama Penanggung jawab tetap Pinjaman.
		'kerusakan' => array(
			'judul'          => __( 'Kerusakan', 'pikat-inventaris' ),
			'izin'           => 'pikat_pantau',
			'isi'            => 'Pikat\\Admin\\halaman_kerusakan',
			'angka'          => 'Pikat\\Kasus\\jumlah_terbuka',
			'khusus_petugas' => Admin\KASUS_PETUGAS,
		),
		'laporan' => array(
			'judul'          => __( 'Laporan', 'pikat-inventaris' ),
			'izin'           => 'pikat_pantau',
			'isi'            => 'Pikat\\Admin\\halaman_laporan',
			'khusus_petugas' => Admin\LAPORAN_PETUGAS,
		),
		'katalog' => array(
			'judul' => __( 'Barang', 'pikat-inventaris' ),
			'izin'  => 'pikat_ajukan',
			'isi'   => __NAMESPACE__ . '\\halaman_katalog',
		),
		'pinjaman-saya' => array(
			'judul' => __( 'Pinjaman saya', 'pikat-inventaris' ),
			'izin'  => 'pikat_ajukan',
			'isi'   => __NAMESPACE__ . '\\halaman_pinjaman_saya',
			'angka' => __NAMESPACE__ . '\\jumlah_urusan',
		),
		'daftar' => array(
			'judul' => __( 'Daftar', 'pikat-inventaris' ),
			'izin'  => null,
			'isi'   => __NAMESPACE__ . '\\halaman_daftar',
		),
	);
}

/** Yang tampil di menu orang ini. */
function menu_orang(): array {
	$petugas = current_user_can( 'pikat_kelola' );
	return array_filter(
		daftar_bagian(),
		static fn( $b ) => null !== $b['izin'] && current_user_can( $b['izin'] ) && ! ( $petugas && ! empty( $b['kembaran'] ) )
	);
}

/** Kosong kalau alamatnya tidak menyebut bagian yang dikenal. */
function bagian_diminta(): string {
	$bagian = Admin\teks_alamat( 'bagian' );
	return isset( daftar_bagian()[ $bagian ] ) ? $bagian : '';
}

/** Tanpa bagian di alamatnya, setiap orang mendarat di bagian pertamanya sendiri. */
function bagian_sekarang(): string {
	$diminta = bagian_diminta();
	return '' !== $diminta ? $diminta : ( array_key_first( menu_orang() ) ?? 'meja' );
}

/** Dicek di server untuk setiap bagian (H-7). Menyembunyikan menunya saja tidak cukup. */
function keadaan( string $bagian ): string {
	$satu = daftar_bagian()[ $bagian ];
	$izin = $satu['izin'];
	if ( null === $izin ) {
		return 'boleh';
	}
	if ( ! is_user_logged_in() ) {
		return 'masuk';
	}
	// Sebagian tampilan di bagian yang boleh dipantau tetap hanya untuk petugas.
	if ( in_array( Admin\kata_alamat( 'tampil' ), $satu['khusus_petugas'] ?? array(), true ) && ! current_user_can( 'pikat_kelola' ) ) {
		return 'ditolak';
	}
	return current_user_can( $izin ) ? 'boleh' : 'ditolak';
}

function kirim_kepala(): void {
	// Halamannya berbeda untuk setiap orang, jadi tidak boleh disimpan cache mana pun.
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- nama ini yang dikenali plugin cache.
		define( 'DONOTCACHEPAGE', true );
	}
	nocache_headers();
	header( 'X-Robots-Tag: noindex, nofollow' );
	// Dashboard punya dua pelindung ini, halaman situs biasa tidak. Yang pertama mencegah
	// situs lain menampilkan PIKAT di dalam bingkai supaya petugas salah menekan tombol.
	send_frame_options_header();
	header( 'Referrer-Policy: strict-origin-when-cross-origin' );
	if ( 'ditolak' === keadaan( bagian_sekarang() ) ) {
		status_header( 403 );
	}
	daftarkan_aset();
}

function daftarkan_aset(): void {
	wp_register_style( 'pikat', plugins_url( 'assets/gaya.css', PIKAT_FILE ), array(), PIKAT_VERSI );
	foreach ( array( 'serahkan', 'foto', 'barang', 'daftar', 'kerusakan', 'cetak' ) as $skrip ) {
		wp_register_script( 'pikat-' . $skrip, plugins_url( "assets/$skrip.js", PIKAT_FILE ), array(), PIKAT_VERSI, true );
	}
	wp_register_style( 'pikat-cetak', plugins_url( 'assets/cetak.css', PIKAT_FILE ), array(), PIKAT_VERSI );
	wp_register_script( 'pikat-angka', plugins_url( 'assets/angka.js', PIKAT_FILE ), array( 'heartbeat' ), PIKAT_VERSI, true );
}

/** @return string[] */
function skrip_sekarang(): array {
	if ( 'boleh' !== keadaan( bagian_sekarang() ) ) {
		return array();
	}
	$halaman = array(
		'serahkan'     => array( 'pikat-serahkan' ),
		'periksa'      => array( 'pikat-foto', 'pikat-kerusakan' ),
		'lapor'        => array( 'pikat-foto' ),
		'tambah-jenis' => array( 'pikat-foto', 'pikat-barang' ),
		'ubah-jenis'   => array( 'pikat-foto', 'pikat-barang' ),
		'tambah'       => array( 'pikat-barang' ),
		'ubah'         => array( 'pikat-barang' ),
	)[ Admin\kata_alamat( 'tampil' ) ] ?? array();
	if ( 'peminjam' === bagian_sekarang() && 'menunggu' === Admin\kata_alamat( 'saring' ) ) {
		$halaman[] = 'pikat-daftar';
	}
	if ( 'kerusakan' === bagian_sekarang() && 'lihat' === Admin\kata_alamat( 'tampil' ) ) {
		$halaman[] = 'pikat-foto';
	}
	return current_user_can( 'pikat_kelola' ) ? array( ...$halaman, 'pikat-angka' ) : $halaman;
}

function tampilkan_situs(): void {
	$bagian  = bagian_sekarang();
	$keadaan = keadaan( $bagian );
	tampilkan_kepala( 'boleh' === $keadaan ? $bagian : '' );
	echo '<main class="pikat-dalam" id="pikat-isi">';
	match ( $keadaan ) {
		'masuk'   => tampilkan_form_masuk(),
		'ditolak' => tampilkan_ditolak(),
		'boleh'   => daftar_bagian()[ $bagian ]['isi'](),
	};
	echo '</main>';
}

/** @param string $aktif Kosong kalau orangnya belum boleh melihat apa pun. */
function tampilkan_kepala( string $aktif ): void {
	?>
	<header class="pikat-kepala">
		<div class="pikat-dalam">
			<img src="<?php echo esc_url( plugins_url( 'assets/pikat-logo-putih.svg', PIKAT_FILE ) ); ?>" alt="PIKAT">
			<?php if ( '' !== $aktif && menu_orang() ) : ?>
			<nav class="pikat-menu" aria-label="<?php esc_attr_e( 'Menu PIKAT', 'pikat-inventaris' ); ?>">
				<?php foreach ( menu_orang() as $kode => $bagian ) : ?>
					<?php $angka = isset( $bagian['angka'] ) ? $bagian['angka']() : 0; ?>
				<a href="<?php echo esc_url( Admin\alamat( $kode ) ); ?>"<?php echo $kode === $aktif ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $bagian['judul'] ); ?><?php echo $angka ? ' <span class="pikat-angka">' . (int) $angka . '</span>' : ''; ?></a>
				<?php endforeach; ?>
			</nav>
			<?php endif; ?>
			<?php if ( is_user_logged_in() ) : ?>
			<div class="pikat-akun">
				<span><?php echo esc_html( wp_get_current_user()->display_name ); ?></span>
				<a href="<?php echo esc_url( alamat_keluar() ); ?>"><?php esc_html_e( 'Keluar', 'pikat-inventaris' ); ?></a>
			</div>
			<?php endif; ?>
		</div>
	</header>
	<?php
}

/** Tanpa bagian, karena yang masuk berikutnya bisa orang dengan role lain. */
function alamat_keluar(): string {
	return wp_logout_url( Admin\alamat( '' ) );
}

/** Alamat yang sedang dibuka, supaya setelah masuk orangnya sampai ke tujuan semula. */
function alamat_sekarang(): string {
	$isian = array_filter( array( 'pilih' => pilihan_alamat() ) );
	foreach ( ISIAN_ALAMAT as $kunci ) {
		$nilai = Admin\teks_alamat( $kunci );
		if ( '' !== $nilai ) {
			$isian[ $kunci ] = rawurlencode( $nilai );
		}
	}
	return Admin\alamat( bagian_diminta(), $isian );
}

function tampilkan_form_masuk(): void {
	$pesan = array(
		'gagal' => __( 'Nama pengguna atau kata sandinya salah. Coba lagi.', 'pikat-inventaris' ),
		'habis' => __( 'Kamu sudah keluar, jadi isian tadi belum tersimpan. Masuk lagi, lalu ulangi.', 'pikat-inventaris' ),
	)[ Admin\kata_alamat( 'masuk' ) ] ?? '';
	?>
	<div class="pikat-halaman pikat-sempit">
		<h1><?php esc_html_e( 'Masuk ke PIKAT', 'pikat-inventaris' ); ?></h1>
		<?php
		if ( $pesan ) {
			Admin\kotak_pesan( 'error', $pesan );
		}
		?>
		<form method="post" action="<?php echo esc_url( site_url( 'wp-login.php', 'login_post' ) ); ?>">
			<input type="hidden" name="pikat_masuk" value="1">
			<input type="hidden" name="redirect_to" value="<?php echo esc_attr( alamat_sekarang() ); ?>">
			<label class="pikat-isi"><?php esc_html_e( 'Nama pengguna atau email', 'pikat-inventaris' ); ?><input type="text" name="log" autocomplete="username" autocapitalize="off" required></label>
			<label class="pikat-isi"><?php esc_html_e( 'Kata sandi', 'pikat-inventaris' ); ?><input type="password" name="pwd" autocomplete="current-password" required></label>
			<label class="pikat-centang"><input type="checkbox" name="rememberme" value="forever"> <?php esc_html_e( 'Ingat saya', 'pikat-inventaris' ); ?></label>
			<div class="pikat-deret">
				<button type="submit" class="pikat-tombol pikat-utama"><?php esc_html_e( 'Masuk', 'pikat-inventaris' ); ?></button>
				<a href="<?php echo esc_url( wp_lostpassword_url() ); ?>"><?php esc_html_e( 'Lupa kata sandi?', 'pikat-inventaris' ); ?></a>
			</div>
		</form>
		<?php if ( Pendaftaran\menyala() ) : ?>
		<p class="pikat-redup"><?php esc_html_e( 'Belum punya akun? Minta tautan pendaftaran ke petugas.', 'pikat-inventaris' ); ?></p>
		<?php endif; ?>
	</div>
	<?php
}

function tampilkan_ditolak(): void {
	$milik = array_key_first( menu_orang() );
	?>
	<h1><?php esc_html_e( 'Akunmu tidak punya izin', 'pikat-inventaris' ); ?></h1>
	<p><?php esc_html_e( 'Kamu sudah masuk, tapi akunmu tidak punya izin membuka halaman ini. Hubungi admin situs, atau masuk dengan akun lain.', 'pikat-inventaris' ); ?></p>
	<div class="pikat-deret">
		<?php
		if ( $milik ) {
			Admin\tombol( Admin\alamat( $milik ), __( 'Buka halamanku', 'pikat-inventaris' ), true );
		}
		Admin\tombol( alamat_keluar(), __( 'Keluar', 'pikat-inventaris' ) );
		?>
	</div>
	<?php
}
