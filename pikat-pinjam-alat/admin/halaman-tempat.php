<?php
/**
 * Halaman Tempat.
 */

namespace Pikat\Admin;

use Pikat\Tempat;

defined( 'ABSPATH' ) || exit;

function tampilkan_halaman_tempat(): void {
	$id     = angka_alamat( 'id' );
	$tempat = $id ? Tempat\ambil( $id ) : null;
	if ( $id && ! $tempat ) {
		tampilkan_tidak_ditemukan( __( 'Tempat tidak ditemukan.', 'pikat-pinjam-alat' ), alamat( 'tempat' ) );
		return;
	}

	$lama   = isian_lama( 'pikat_simpan_tempat' );
	$daftar = Tempat\daftar();
	?>
	<div class="pikat-halaman">
		<h1><?php esc_html_e( 'Tempat', 'pikat-pinjam-alat' ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<p><?php esc_html_e( 'Lokasi penyimpanan alat, misalnya Jurusan atau Fakultas.', 'pikat-pinjam-alat' ); ?></p>

		<h2><?php echo $tempat ? esc_html__( 'Ubah tempat', 'pikat-pinjam-alat' ) : esc_html__( 'Tambah tempat', 'pikat-pinjam-alat' ); ?></h2>
		<?php buka_form( 'pikat_simpan_tempat', array( 'id' => $id ) ); ?>
			<div class="pikat-isi">
				<label for="pikat-nama"><?php esc_html_e( 'Nama tempat', 'pikat-pinjam-alat' ); ?></label>
				<input type="text" id="pikat-nama" name="nama" maxlength="191" required value="<?php echo esc_attr( $lama['nama'] ?? $tempat->nama ?? '' ); ?>">
			</div>
			<?php if ( $tempat ) : ?>
			<div class="pikat-isi">
				<label class="pikat-centang">
					<input type="checkbox" name="aktif" value="1" <?php checked( (bool) ( $lama['aktif'] ?? $tempat->aktif ) ); ?>>
					<?php esc_html_e( 'Masih dipakai', 'pikat-pinjam-alat' ); ?>
				</label>
				<p class="pikat-redup"><?php esc_html_e( 'Kalau tidak dicentang, tempat ini tidak muncul lagi di pilihan. Catatan lama tetap ada.', 'pikat-pinjam-alat' ); ?></p>
			</div>
			<?php endif; ?>
			<div class="pikat-deret">
				<button type="submit" class="pikat-tombol pikat-utama"><?php esc_html_e( 'Simpan tempat', 'pikat-pinjam-alat' ); ?></button>
				<?php if ( $tempat ) : ?>
					<a class="pikat-tombol" href="<?php echo esc_url( alamat( 'tempat' ) ); ?>"><?php esc_html_e( 'Batal', 'pikat-pinjam-alat' ); ?></a>
				<?php endif; ?>
			</div>
		<?php tutup_form(); ?>

		<h2><?php esc_html_e( 'Daftar tempat', 'pikat-pinjam-alat' ); ?></h2>
		<?php if ( ! $daftar ) : ?>
			<p><?php esc_html_e( 'Belum ada tempat. Isi nama tempat pertama di atas.', 'pikat-pinjam-alat' ); ?></p>
		<?php else : ?>
		<ul class="pikat-daftar">
			<?php foreach ( $daftar as $baris ) : ?>
			<li class="pikat-baris pikat-polos">
				<div>
					<p><strong><?php echo esc_html( $baris->nama ); ?></strong></p>
					<p class="pikat-redup"><?php echo (int) $baris->aktif ? esc_html__( 'Dipakai', 'pikat-pinjam-alat' ) : esc_html__( 'Tidak dipakai lagi', 'pikat-pinjam-alat' ); ?></p>
				</div>
				<?php tombol( alamat( 'tempat', array( 'id' => $baris->id ) ), __( 'Ubah', 'pikat-pinjam-alat' ) ); ?>
			</li>
			<?php endforeach; ?>
		</ul>
		<?php endif; ?>
	</div>
	<?php
}
