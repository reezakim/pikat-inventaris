<?php
/**
 * Kerangka halaman situs PIKAT: siapa boleh melihat bagian apa, menu, dan form masuk.
 */

namespace Pikat\Publik;

use Pikat\Admin;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/gambar.php';

/** Isian alamat yang ikut dibawa melewati form masuk. */
const ISIAN_ALAMAT = array( 'tampil', 'id', 'saring', 'cari', 'jenis_id', 'dari' );

/** @return array<string, array{judul: string, izin: string, isi: callable}> */
function daftar_bagian(): array {
	return array(
		'meja'     => array(
			'judul' => __( 'Meja', 'pikat-pinjam-alat' ),
			'izin'  => 'pikat_kelola',
			'isi'   => 'Pikat\\Admin\\halaman_pinjaman',
		),
		'barang'   => array(
			'judul' => __( 'Barang', 'pikat-pinjam-alat' ),
			'izin'  => 'pikat_kelola',
			'isi'   => 'Pikat\\Admin\\halaman_unit',
		),
		'peminjam' => array(
			'judul' => __( 'Peminjam', 'pikat-pinjam-alat' ),
			'izin'  => 'pikat_kelola',
			'isi'   => 'Pikat\\Admin\\halaman_peminjam',
		),
		'tempat'   => array(
			'judul' => __( 'Tempat', 'pikat-pinjam-alat' ),
			'izin'  => 'pikat_kelola',
			'isi'   => 'Pikat\\Admin\\tampilkan_halaman_tempat',
		),
	);
}

/** Bagian yang diminta alamatnya. Yang tidak dikenal kembali ke Meja. */
function bagian_sekarang(): string {
	$bagian = Admin\teks_alamat( 'bagian' );
	return isset( daftar_bagian()[ $bagian ] ) ? $bagian : 'meja';
}

/** Dicek di server untuk setiap bagian (H-7). Menyembunyikan menunya saja tidak cukup. */
function keadaan( string $bagian ): string {
	if ( ! is_user_logged_in() ) {
		return 'masuk';
	}
	return current_user_can( daftar_bagian()[ $bagian ]['izin'] ) ? 'boleh' : 'ditolak';
}

function kirim_kepala(): void {
	// Halamannya berbeda untuk setiap orang, jadi tidak boleh disimpan cache mana pun.
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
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
	foreach ( array( 'serahkan', 'foto', 'barang' ) as $skrip ) {
		wp_register_script( 'pikat-' . $skrip, plugins_url( "assets/$skrip.js", PIKAT_FILE ), array(), PIKAT_VERSI, true );
	}
}

/** @return string[] */
function skrip_sekarang(): array {
	if ( 'boleh' !== keadaan( bagian_sekarang() ) ) {
		return array();
	}
	return array(
		'serahkan'     => array( 'pikat-serahkan' ),
		'tambah-jenis' => array( 'pikat-foto', 'pikat-barang' ),
		'ubah-jenis'   => array( 'pikat-foto', 'pikat-barang' ),
		'tambah'       => array( 'pikat-barang' ),
		'ubah'         => array( 'pikat-barang' ),
	)[ Admin\kata_alamat( 'tampil' ) ] ?? array();
}

function tampilkan_situs(): void {
	$bagian  = bagian_sekarang();
	$keadaan = keadaan( $bagian );
	tampilkan_kepala( 'boleh' === $keadaan ? $bagian : '' );
	echo '<main class="pikat-dalam" id="pikat-isi">';
	match ( $keadaan ) {
		'masuk'   => tampilkan_form_masuk( $bagian ),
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
			<?php if ( '' !== $aktif ) : ?>
			<nav class="pikat-menu" aria-label="<?php esc_attr_e( 'Menu PIKAT', 'pikat-pinjam-alat' ); ?>">
				<?php foreach ( daftar_bagian() as $kode => $bagian ) : ?>
					<?php if ( current_user_can( $bagian['izin'] ) ) : ?>
				<a href="<?php echo esc_url( Admin\alamat( $kode ) ); ?>"<?php echo $kode === $aktif ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $bagian['judul'] ); ?></a>
					<?php endif; ?>
				<?php endforeach; ?>
			</nav>
			<?php endif; ?>
			<?php if ( is_user_logged_in() ) : ?>
			<div class="pikat-akun">
				<span><?php echo esc_html( wp_get_current_user()->display_name ); ?></span>
				<a href="<?php echo esc_url( alamat_keluar() ); ?>"><?php esc_html_e( 'Keluar', 'pikat-pinjam-alat' ); ?></a>
			</div>
			<?php endif; ?>
		</div>
	</header>
	<?php
}

function alamat_keluar(): string {
	return wp_logout_url( Admin\alamat( 'meja' ) );
}

/** Alamat yang sedang dibuka, supaya setelah masuk orangnya sampai ke tujuan semula. */
function alamat_sekarang( string $bagian ): string {
	$isian = array();
	foreach ( ISIAN_ALAMAT as $kunci ) {
		$nilai = Admin\teks_alamat( $kunci );
		if ( '' !== $nilai ) {
			$isian[ $kunci ] = rawurlencode( $nilai );
		}
	}
	return Admin\alamat( $bagian, $isian );
}

function tampilkan_form_masuk( string $bagian ): void {
	$pesan = array(
		'gagal' => __( 'Nama pengguna atau kata sandinya salah. Coba lagi.', 'pikat-pinjam-alat' ),
		'habis' => __( 'Kamu sudah keluar, jadi isian tadi belum tersimpan. Masuk lagi, lalu ulangi.', 'pikat-pinjam-alat' ),
	)[ Admin\kata_alamat( 'masuk' ) ] ?? '';
	?>
	<div class="pikat-halaman pikat-sempit">
		<h1><?php esc_html_e( 'Masuk ke PIKAT', 'pikat-pinjam-alat' ); ?></h1>
		<?php
		if ( $pesan ) {
			Admin\kotak_pesan( 'error', $pesan );
		}
		?>
		<form method="post" action="<?php echo esc_url( site_url( 'wp-login.php', 'login_post' ) ); ?>">
			<input type="hidden" name="pikat_masuk" value="1">
			<input type="hidden" name="redirect_to" value="<?php echo esc_attr( alamat_sekarang( $bagian ) ); ?>">
			<label class="pikat-isi"><?php esc_html_e( 'Nama pengguna atau email', 'pikat-pinjam-alat' ); ?><input type="text" name="log" autocomplete="username" autocapitalize="off" required></label>
			<label class="pikat-isi"><?php esc_html_e( 'Kata sandi', 'pikat-pinjam-alat' ); ?><input type="password" name="pwd" autocomplete="current-password" required></label>
			<label class="pikat-centang"><input type="checkbox" name="rememberme" value="forever"> <?php esc_html_e( 'Ingat saya', 'pikat-pinjam-alat' ); ?></label>
			<div class="pikat-deret">
				<button type="submit" class="pikat-tombol pikat-utama"><?php esc_html_e( 'Masuk', 'pikat-pinjam-alat' ); ?></button>
				<a href="<?php echo esc_url( wp_lostpassword_url() ); ?>"><?php esc_html_e( 'Lupa kata sandi?', 'pikat-pinjam-alat' ); ?></a>
			</div>
		</form>
	</div>
	<?php
}

function tampilkan_ditolak(): void {
	?>
	<h1><?php esc_html_e( 'Akunmu tidak punya izin', 'pikat-pinjam-alat' ); ?></h1>
	<p><?php esc_html_e( 'Kamu sudah masuk, tapi akunmu tidak punya izin membuka halaman ini. Hubungi admin situs, atau masuk dengan akun lain.', 'pikat-pinjam-alat' ); ?></p>
	<p><a class="pikat-tombol" href="<?php echo esc_url( alamat_keluar() ); ?>"><?php esc_html_e( 'Keluar', 'pikat-pinjam-alat' ); ?></a></p>
	<?php
}
