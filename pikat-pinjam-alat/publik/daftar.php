<?php
/**
 * Mendaftar sendiri, dan keadaan pendaftarannya sampai diterima petugas.
 *
 * Form Daftar tidak memakai Admin\titip_pesan(). Titipannya disimpan per ID akun, dan semua
 * pengunjung yang belum masuk ber-ID 0, jadi isian satu orang bisa muncul di layar orang lain.
 */

namespace Pikat\Publik;

use Pikat\Admin;
use Pikat\Gagal;
use Pikat\Halaman;
use Pikat\Pendaftaran;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

/**
 * Pesan dan isian dari kiriman yang gagal. Hanya hidup selama jawaban ini dibuat.
 *
 * @param array|null $baru Kosongkan untuk membaca.
 * @return array{pesan?: string, isian?: array}
 */
function kiriman_gagal( ?array $baru = null ): array {
	static $isi = array();
	if ( null !== $baru ) {
		$isi = $baru;
	}
	return $isi;
}

/** Dipanggil sebelum ada keluaran, karena yang berhasil langsung dibuatkan login lalu dialihkan. */
function terima_kiriman_daftar(): void {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || 'daftar' !== bagian_diminta() || is_user_logged_in() ) {
		return;
	}
	// Kode dulu, lalu nonce, baru isiannya (P-3). Tanpa kode yang benar, halamannya hanya menjawab tautannya tidak berlaku.
	if ( ! Pendaftaran\kode_sah( Admin\teks_alamat( 'kode' ) ) ) {
		return;
	}
	$nonce = $_POST['_wpnonce'] ?? '';
	$segar = is_string( $nonce ) && wp_verify_nonce( sanitize_key( $nonce ), 'pikat_daftar' );
	$isian = kiriman_data_diri( true );
	try {
		if ( ! $segar ) {
			throw new Gagal( __( 'Formnya terbuka terlalu lama. Periksa isiannya, lalu kirim sekali lagi.', 'pikat-pinjam-alat' ) );
		}
		$user_id = Pendaftaran\daftar(
			$isian + array(
				'sandi'      => kiriman_sandi( 'sandi' ),
				'sandi_lagi' => kiriman_sandi( 'sandi_lagi' ),
			)
		);
	} catch ( Gagal $e ) {
		kiriman_gagal(
			array(
				'pesan' => $e->getMessage(),
				'isian' => $isian,
			)
		);
		return;
	}
	wp_set_auth_cookie( $user_id );
	wp_safe_redirect( Admin\alamat( 'katalog' ) );
	exit;
}

/** Sengaja masih ber-slash dan tidak dibersihkan, alasannya di Pendaftaran\sandi_sah(). */
function kiriman_sandi( string $kunci ): string {
	// phpcs:ignore WordPress.Security -- nonce sudah dicek, dan sandi tidak pernah ditampilkan.
	$nilai = is_array( $_POST['daftar'] ?? null ) ? ( $_POST['daftar'][ $kunci ] ?? '' ) : '';
	return is_string( $nilai ) ? $nilai : '';
}

function halaman_daftar(): void {
	if ( is_user_logged_in() ) {
		tampilkan_sudah_masuk();
		return;
	}
	if ( ! Pendaftaran\kode_sah( Admin\teks_alamat( 'kode' ) ) ) {
		tampilkan_daftar_tertutup( __( 'Tautan pendaftaran ini tidak berlaku. Minta tautan terbaru ke petugas.', 'pikat-pinjam-alat' ) );
		return;
	}
	if ( Pendaftaran\penuh() ) {
		tampilkan_daftar_tertutup( Pendaftaran\pesan_penuh() );
		return;
	}
	tampilkan_form_daftar();
}

function tampilkan_daftar_tertutup( string $pesan ): void {
	?>
	<div class="pikat-halaman pikat-sempit">
		<h1><?php esc_html_e( 'Daftar', 'pikat-pinjam-alat' ); ?></h1>
		<p><?php echo esc_html( $pesan ); ?></p>
		<p><?php esc_html_e( 'Sudah punya akun?', 'pikat-pinjam-alat' ); ?></p>
		<?php Admin\tombol( Admin\alamat( '' ), __( 'Masuk', 'pikat-pinjam-alat' ) ); ?>
	</div>
	<?php
}

function tampilkan_sudah_masuk(): void {
	$milik = array_key_first( menu_orang() );
	?>
	<div class="pikat-halaman pikat-sempit">
		<h1><?php esc_html_e( 'Kamu sudah masuk', 'pikat-pinjam-alat' ); ?></h1>
		<p><?php /* translators: %s: nama orangnya. */ echo esc_html( sprintf( __( 'Kamu sedang masuk sebagai %s. Kalau mau mendaftarkan orang lain, keluar dulu lalu buka tautannya lagi.', 'pikat-pinjam-alat' ), wp_get_current_user()->display_name ) ); ?></p>
		<div class="pikat-deret">
			<?php
			if ( $milik ) {
				Admin\tombol( Admin\alamat( $milik ), __( 'Buka halamanku', 'pikat-pinjam-alat' ), true );
			}
			Admin\tombol( alamat_keluar(), __( 'Keluar', 'pikat-pinjam-alat' ) );
			?>
		</div>
	</div>
	<?php
}

/** @return array<string, array{label: string, jenis: string, maks: int, otomatis: string, bantuan: string}> */
function isian_data_diri(): array {
	return array(
		'nama'      => array( 'label' => __( 'Nama lengkap', 'pikat-pinjam-alat' ), 'jenis' => 'text', 'maks' => 191, 'otomatis' => 'name', 'bantuan' => '' ),
		'identitas' => array( 'label' => __( 'NIM atau nomor identitas', 'pikat-pinjam-alat' ), 'jenis' => 'text', 'maks' => 100, 'otomatis' => 'off', 'bantuan' => '' ),
		'kelompok'  => array( 'label' => __( 'Kelas, prodi, atau divisi', 'pikat-pinjam-alat' ), 'jenis' => 'text', 'maks' => 100, 'otomatis' => 'off', 'bantuan' => '' ),
		'whatsapp'  => array( 'label' => __( 'Nomor WhatsApp', 'pikat-pinjam-alat' ), 'jenis' => 'tel', 'maks' => 30, 'otomatis' => 'tel', 'bantuan' => __( 'Misalnya 0812 3456 7890.', 'pikat-pinjam-alat' ) ),
		'email'     => array( 'label' => __( 'Email (opsional)', 'pikat-pinjam-alat' ), 'jenis' => 'email', 'maks' => 191, 'otomatis' => 'email', 'bantuan' => __( 'Untuk kabar pinjaman, dan supaya kamu bisa memakai Lupa kata sandi setelah diterima.', 'pikat-pinjam-alat' ) ),
	);
}

/**
 * Nama isiannya bertingkat, karena WordPress membaca name, p, year, dan lainnya dari
 * kiriman form sebagai alamat halaman. Kiriman berisi "name" dijawab 404.
 */
function kotak_daftar( string $kunci, array $satu, string $nilai = '' ): void {
	?>
	<div class="pikat-isi">
		<label for="pikat-daftar-<?php echo esc_attr( $kunci ); ?>"><?php echo esc_html( $satu['label'] ); ?></label>
		<?php
		printf(
			'<input type="%1$s" id="pikat-daftar-%2$s" name="daftar[%2$s]" maxlength="%3$d" autocomplete="%4$s"%5$s%6$s%7$s>',
			esc_attr( $satu['jenis'] ),
			esc_attr( $kunci ),
			(int) $satu['maks'],
			esc_attr( $satu['otomatis'] ),
			'email' === $kunci ? '' : ' required',
			$satu['bantuan'] ? ' aria-describedby="pikat-daftar-' . esc_attr( $kunci ) . '-bantuan"' : '',
			// Kata sandi tidak pernah ditulis balik ke halaman.
			'password' === $satu['jenis'] ? ' minlength="' . (int) Pendaftaran\MIN_SANDI . '"' : ' value="' . esc_attr( $nilai ) . '"'
		);
		if ( $satu['bantuan'] ) {
			printf( '<p class="pikat-redup" id="pikat-daftar-%s-bantuan">%s</p>', esc_attr( $kunci ), esc_html( $satu['bantuan'] ) );
		}
		?>
	</div>
	<?php
}

function tampilkan_form_daftar(): void {
	$gagal = kiriman_gagal();
	$isian = $gagal['isian'] ?? array();
	/* translators: %d: jumlah karakter. */
	$minimal = sprintf( __( 'Minimal %d karakter.', 'pikat-pinjam-alat' ), Pendaftaran\MIN_SANDI );
	$akun    = array(
		'username'   => array( 'label' => __( 'Nama pengguna', 'pikat-pinjam-alat' ), 'jenis' => 'text', 'maks' => 60, 'otomatis' => 'username', 'bantuan' => __( 'Dipakai untuk masuk. Jangan pakai NIM atau nomor identitasmu.', 'pikat-pinjam-alat' ) . ' ' . __( 'Huruf kecil, angka, titik, garis bawah, dan tanda hubung.', 'pikat-pinjam-alat' ) ),
		'sandi'      => array( 'label' => __( 'Kata sandi', 'pikat-pinjam-alat' ), 'jenis' => 'password', 'maks' => Pendaftaran\MAKS_SANDI, 'otomatis' => 'new-password', 'bantuan' => $minimal ),
		'sandi_lagi' => array( 'label' => __( 'Ketik kata sandinya sekali lagi', 'pikat-pinjam-alat' ), 'jenis' => 'password', 'maks' => Pendaftaran\MAKS_SANDI, 'otomatis' => 'new-password', 'bantuan' => '' ),
	);
	?>
	<div class="pikat-halaman pikat-sempit">
		<h1><?php esc_html_e( 'Daftar', 'pikat-pinjam-alat' ); ?></h1>
		<p><?php esc_html_e( 'Setelah mendaftar kamu langsung bisa melihat barangnya. Mengajukan pinjaman baru bisa setelah petugas menerima pendaftaranmu.', 'pikat-pinjam-alat' ); ?></p>
		<?php
		if ( $gagal ) {
			Admin\kotak_pesan( 'error', $gagal['pesan'] . ' ' . __( 'Kata sandinya perlu diketik lagi.', 'pikat-pinjam-alat' ) );
		}
		?>
		<form method="post" action="<?php echo esc_url( Halaman\alamat( 'daftar', array( 'kode' => Pendaftaran\kode() ) ) ); ?>">
			<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'pikat_daftar' ) ); ?>">
			<?php
			foreach ( isian_data_diri() + $akun as $kunci => $satu ) {
				kotak_daftar( $kunci, $satu, $isian[ $kunci ] ?? '' );
			}
			?>
			<p class="pikat-redup"><?php esc_html_e( 'Datamu hanya dilihat petugas, untuk mengenali dan menghubungimu soal pinjaman.', 'pikat-pinjam-alat' ); ?></p>
			<div class="pikat-deret">
				<button type="submit" class="pikat-tombol pikat-utama"><?php esc_html_e( 'Daftar', 'pikat-pinjam-alat' ); ?></button>
				<a href="<?php echo esc_url( Admin\alamat( '' ) ); ?>"><?php esc_html_e( 'Sudah punya akun? Masuk', 'pikat-pinjam-alat' ); ?></a>
			</div>
		</form>
	</div>
	<?php
}

/** Pinjaman saya untuk yang belum diterima. */
function tampilkan_pendaftaranku( object $pendaftaran ): void {
	$ditolak = 'ditolak' === $pendaftaran->status;
	if ( $ditolak && 'perbaiki' === Admin\kata_alamat( 'tampil' ) ) {
		tampilkan_form_perbaiki( $pendaftaran );
		return;
	}
	?>
	<div class="pikat-halaman">
		<h1><?php esc_html_e( 'Pinjaman saya', 'pikat-pinjam-alat' ); ?></h1>
		<?php Admin\tampilkan_pesan(); ?>
		<h2><?php echo $ditolak ? esc_html__( 'Pendaftaranmu ditolak', 'pikat-pinjam-alat' ) : esc_html__( 'Pendaftaranmu menunggu petugas', 'pikat-pinjam-alat' ); ?></h2>
		<?php if ( $ditolak ) : ?>
		<p><?php /* translators: %s: alasan dari petugas. */ echo esc_html( sprintf( __( 'Alasannya: %s', 'pikat-pinjam-alat' ), $pendaftaran->alasan ) ); ?></p>
		<?php else : ?>
		<p><?php /* translators: %s: waktu mendaftar. */ echo esc_html( sprintf( __( 'Kamu mendaftar %s. Pinjamanmu tampil di sini setelah kamu diterima.', 'pikat-pinjam-alat' ), Waktu\tampil_kalimat( $pendaftaran->dibuat_pada ) ) ); ?></p>
		<?php endif; ?>
		<dl class="pikat-rincian">
			<?php
			foreach ( isian_data_diri() as $kunci => $satu ) {
				$nilai = $pendaftaran->$kunci;
				Admin\baris_rincian( 'email' === $kunci ? __( 'Email', 'pikat-pinjam-alat' ) : $satu['label'], 'whatsapp' === $kunci ? '+' . $nilai : $nilai );
			}
			?>
		</dl>
		<?php
		if ( $ditolak ) {
			Admin\tombol( Admin\alamat( 'pinjaman-saya', array( 'tampil' => 'perbaiki' ) ), __( 'Perbaiki data', 'pikat-pinjam-alat' ), true );
		} else {
			Admin\tombol( Admin\alamat( 'katalog' ), __( 'Lihat barang', 'pikat-pinjam-alat' ) );
		}
		?>
	</div>
	<?php
}

function tampilkan_form_perbaiki( object $pendaftaran ): void {
	$isian = Admin\isian_lama( 'pikat_perbaiki_daftar' )['daftar'] ?? array_map( 'strval', (array) $pendaftaran );
	?>
	<div class="pikat-halaman">
		<h1><?php esc_html_e( 'Perbaiki data', 'pikat-pinjam-alat' ); ?></h1>
		<?php Admin\tampilkan_pesan(); ?>
		<p class="pikat-kembali"><a href="<?php echo esc_url( Admin\alamat( 'pinjaman-saya' ) ); ?>"><?php esc_html_e( 'Kembali ke Pinjaman saya', 'pikat-pinjam-alat' ); ?></a></p>
		<p><?php /* translators: %s: alasan dari petugas. */ echo esc_html( sprintf( __( 'Alasan petugas: %s', 'pikat-pinjam-alat' ), $pendaftaran->alasan ) ); ?></p>
		<?php
		Admin\buka_form( 'pikat_perbaiki_daftar' );
		foreach ( isian_data_diri() as $kunci => $satu ) {
			kotak_daftar( $kunci, $satu, $isian[ $kunci ] ?? '' );
		}
		?>
			<button type="submit" class="pikat-tombol pikat-utama"><?php esc_html_e( 'Kirim lagi', 'pikat-pinjam-alat' ); ?></button>
		<?php Admin\tutup_form(); ?>
	</div>
	<?php
}
