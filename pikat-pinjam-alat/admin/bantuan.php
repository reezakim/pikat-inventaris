<?php
/**
 * Potongan yang dipakai banyak halaman: alamat, pesan, dan form.
 */

namespace Pikat\Admin;

use Pikat\Halaman;
use Pikat\Status;
use Pikat\Teks;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

/** Alamat satu bagian di halaman situs PIKAT: meja, barang, peminjam, atau tempat. */
function alamat( string $bagian, array $tambahan = array() ): string {
	return Halaman\alamat( $bagian, $tambahan );
}

/** Membaca angka dari alamat. Hanya untuk memilih tampilan, tidak mengubah data. */
function angka_alamat( string $kunci ): int {
	return absint( $_GET[ $kunci ] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
}

function kata_alamat( string $kunci ): string {
	return sanitize_key( $_GET[ $kunci ] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
}

function teks_alamat( string $kunci ): string {
	return Teks\bersihkan( wp_unslash( $_GET[ $kunci ] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
}

/**
 * Setelah form diproses halaman dialihkan, jadi pesannya dititipkan dulu di
 * database. Isian lama ikut dititipkan supaya petugas tidak mengetik ulang.
 */
function titip_pesan( string $jenis, string $teks, string $aksi = '', array $isian = array() ): void {
	set_transient( 'pikat_pesan_' . get_current_user_id(), compact( 'jenis', 'teks', 'aksi', 'isian' ), 5 * MINUTE_IN_SECONDS );
}

/** Titipan langsung dihapus begitu dibaca, karena isiannya bisa memuat nama peminjam. */
function ambil_titipan(): array {
	static $titipan = null;
	if ( null === $titipan ) {
		$kunci   = 'pikat_pesan_' . get_current_user_id();
		$titipan = get_transient( $kunci );
		$titipan = is_array( $titipan ) ? $titipan : array();
		if ( $titipan ) {
			delete_transient( $kunci );
		}
	}
	return $titipan;
}

function tampilkan_pesan(): void {
	$titipan = ambil_titipan();
	if ( $titipan ) {
		kotak_pesan( $titipan['jenis'], $titipan['teks'] );
	}
}

/** @param string $jenis success, warning, atau error. */
function kotak_pesan( string $jenis, string $teks ): void {
	printf( '<div class="pikat-pesan pikat-pesan-%s" role="%s"><p>%s</p></div>', esc_attr( $jenis ), 'error' === $jenis ? 'alert' : 'status', esc_html( $teks ) );
}

/** Isian yang tadi gagal disimpan, hanya untuk form yang sama. */
function isian_lama( string $aksi ): array {
	$titipan = ambil_titipan();
	return ( $titipan['aksi'] ?? '' ) === $aksi ? $titipan['isian'] : array();
}

/**
 * Pembuka form yang mengubah data. Nonce-nya selalu ikut, jadi tidak bisa terlupa.
 *
 * @param bool $berkas Formnya mengirim berkas. Nama aksinya ikut ditulis di alamat,
 *                     karena PHP mengosongkan seluruh isian kalau kirimannya terlalu besar.
 */
function buka_form( string $aksi, array $tersembunyi = array(), bool $berkas = false ): void {
	$tujuan = admin_url( 'admin-post.php' . ( $berkas ? '?action=' . $aksi : '' ) );
	?>
	<form method="post" action="<?php echo esc_url( $tujuan ); ?>"<?php echo $berkas ? ' enctype="multipart/form-data"' : ''; ?>>
		<input type="hidden" name="action" value="<?php echo esc_attr( $aksi ); ?>">
		<?php
		wp_nonce_field( $aksi );
		foreach ( $tersembunyi as $nama => $nilai ) {
			printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $nama ), esc_attr( (string) $nilai ) );
		}
}

/**
 * Pembuka form yang hanya memilih tampilan, misalnya pencarian. Browser membuang isi
 * alamat setelah tanda tanya, padahal di tautan polos di situlah nomor halamannya.
 */
function buka_form_cari( string $bagian, array $tambahan = array(), string $kelas = 'pikat-cari' ): void {
	$pecahan = explode( '?', alamat( $bagian, $tambahan ), 2 );
	printf( '<form method="get" action="%s"%s>', esc_url( $pecahan[0] ), $kelas ? ' class="' . esc_attr( $kelas ) . '"' : '' );
	wp_parse_str( $pecahan[1] ?? '', $isian );
	foreach ( $isian as $nama => $nilai ) {
		printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $nama ), esc_attr( $nilai ) );
	}
}

function tutup_form(): void {
	echo '</form>';
}

/** Pilihan tempat. Tempat nonaktif hanya muncul kalau memang sedang terpilih. */
function pilihan_tempat( string $nama, int $terpilih, string $ajakan ): void {
	printf( '<select name="%1$s" id="pikat-%1$s" required>', esc_attr( $nama ) );
	printf( '<option value="">%s</option>', esc_html( $ajakan ) );
	foreach ( \Pikat\Tempat\daftar() as $tempat ) {
		if ( (int) $tempat->aktif || (int) $tempat->id === $terpilih ) {
			printf(
				'<option value="%d" %s>%s</option>',
				(int) $tempat->id,
				selected( (int) $tempat->id, $terpilih, false ),
				esc_html( $tempat->nama )
			);
		}
	}
	echo '</select>';
}

function tombol( string $alamat, string $teks, bool $utama = false ): void {
	printf( '<a class="button%s" href="%s">%s</a>', $utama ? ' button-primary' : '', esc_url( $alamat ), esc_html( $teks ) );
}

/** Warnanya hanya bantuan, tulisannya selalu ada. */
function label_status( string $kode ): void {
	printf( '<span class="pikat-status pikat-status-%s">%s</span>', esc_attr( $kode ), esc_html( Status\nama( $kode ) ) );
}

/** Satu baris rincian. Yang tidak diisi dilewati. */
function baris_rincian( string $label, string|\Closure|null $isi ): void {
	if ( null === $isi || '' === $isi ) {
		return;
	}
	echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>';
	if ( $isi instanceof \Closure ) {
		$isi();
	} else {
		echo nl2br( esc_html( $isi ) );
	}
	echo '</td></tr>';
}

/** Misalnya "Hari ini 15.00 oleh Petugas Satu". Akun petugas bisa saja sudah dihapus. */
function oleh( string $utc, ?string $user_id ): string {
	$user = get_userdata( (int) $user_id );
	/* translators: 1: waktu, 2: nama petugas. */
	return sprintf( __( '%1$s oleh %2$s', 'pikat-pinjam-alat' ), Waktu\tampil( $utc ), $user ? $user->display_name : __( 'petugas yang akunnya sudah dihapus', 'pikat-pinjam-alat' ) );
}

/** Zona waktu yang salah membuat tenggat meleset berjam-jam, jadi selalu diperlihatkan. */
function keterangan_zona(): void {
	printf(
		'<p class="description">%s</p>',
		/* translators: 1: jam sekarang, 2: nama zona waktu. */
		esc_html( sprintf( __( 'Menurut jam situs, sekarang %1$s (%2$s).', 'pikat-pinjam-alat' ), Waktu\tampil_kalimat( Waktu\sekarang() ), wp_timezone_string() ) )
	);
}

/** Dipakai kalau ID di alamat tidak menunjuk ke data mana pun. */
function tampilkan_tidak_ditemukan( string $teks, string $kembali ): void {
	?>
	<div class="wrap pikat">
		<h1><?php esc_html_e( 'PIKAT', 'pikat-pinjam-alat' ); ?></h1>
		<p><?php echo esc_html( $teks ); ?></p>
		<p><a class="button" href="<?php echo esc_url( $kembali ); ?>"><?php esc_html_e( 'Kembali', 'pikat-pinjam-alat' ); ?></a></p>
	</div>
	<?php
}
