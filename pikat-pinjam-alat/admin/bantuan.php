<?php
/**
 * Potongan yang dipakai banyak halaman: alamat, pesan, dan form.
 */

namespace Pikat\Admin;

defined( 'ABSPATH' ) || exit;

/** Alamat halaman PIKAT di dashboard. */
function alamat( string $halaman, array $tambahan = array() ): string {
	return add_query_arg( array( 'page' => $halaman ) + $tambahan, admin_url( 'admin.php' ) );
}

/** Membaca angka dari alamat. Hanya untuk memilih tampilan, tidak mengubah data. */
function angka_alamat( string $kunci ): int {
	return absint( $_GET[ $kunci ] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
}

function kata_alamat( string $kunci ): string {
	return sanitize_key( $_GET[ $kunci ] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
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
		wp_admin_notice(
			esc_html( $titipan['teks'] ),
			array(
				'type'        => $titipan['jenis'],
				'dismissible' => true,
			)
		);
	}
}

/** Isian yang tadi gagal disimpan, hanya untuk form yang sama. */
function isian_lama( string $aksi ): array {
	$titipan = ambil_titipan();
	return ( $titipan['aksi'] ?? '' ) === $aksi ? $titipan['isian'] : array();
}

/** Pembuka form yang mengubah data. Nonce-nya selalu ikut, jadi tidak bisa terlupa. */
function buka_form( string $aksi, array $tersembunyi = array() ): void {
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( $aksi ); ?>">
		<?php
		wp_nonce_field( $aksi );
		foreach ( $tersembunyi as $nama => $nilai ) {
			printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $nama ), esc_attr( (string) $nilai ) );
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
