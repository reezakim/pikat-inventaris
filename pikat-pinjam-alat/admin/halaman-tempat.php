<?php
/**
 * Halaman PIKAT > Tempat.
 */

namespace Pikat\Admin;

use Pikat\Tempat;

defined( 'ABSPATH' ) || exit;

function tampilkan_halaman_tempat(): void {
	$id     = angka_alamat( 'id' );
	$tempat = $id ? Tempat\ambil( $id ) : null;
	if ( $id && ! $tempat ) {
		tampilkan_tidak_ditemukan( __( 'Tempat tidak ditemukan.', 'pikat-pinjam-alat' ), alamat( 'pikat-tempat' ) );
		return;
	}

	$lama   = isian_lama( 'pikat_simpan_tempat' );
	$daftar = Tempat\daftar();
	?>
	<div class="wrap pikat">
		<h1><?php esc_html_e( 'Tempat', 'pikat-pinjam-alat' ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<p><?php esc_html_e( 'Lokasi penyimpanan alat, misalnya Jurusan atau Fakultas.', 'pikat-pinjam-alat' ); ?></p>

		<h2><?php echo $tempat ? esc_html__( 'Ubah tempat', 'pikat-pinjam-alat' ) : esc_html__( 'Tambah tempat', 'pikat-pinjam-alat' ); ?></h2>
		<?php buka_form( 'pikat_simpan_tempat', array( 'id' => $id ) ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="pikat-nama"><?php esc_html_e( 'Nama tempat', 'pikat-pinjam-alat' ); ?></label></th>
					<td><input type="text" class="regular-text" id="pikat-nama" name="nama" maxlength="191" required value="<?php echo esc_attr( $lama['nama'] ?? $tempat->nama ?? '' ); ?>"></td>
				</tr>
				<?php if ( $tempat ) : ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Status', 'pikat-pinjam-alat' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="aktif" value="1" <?php checked( (bool) ( $lama['aktif'] ?? $tempat->aktif ) ); ?>>
							<?php esc_html_e( 'Masih dipakai', 'pikat-pinjam-alat' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Kalau tidak dicentang, tempat ini tidak muncul lagi di pilihan. Catatan lama tetap ada.', 'pikat-pinjam-alat' ); ?></p>
					</td>
				</tr>
				<?php endif; ?>
			</table>
			<p class="submit">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Simpan tempat', 'pikat-pinjam-alat' ); ?></button>
				<?php if ( $tempat ) : ?>
					<a class="button" href="<?php echo esc_url( alamat( 'pikat-tempat' ) ); ?>"><?php esc_html_e( 'Batal', 'pikat-pinjam-alat' ); ?></a>
				<?php endif; ?>
			</p>
		<?php tutup_form(); ?>

		<h2><?php esc_html_e( 'Daftar tempat', 'pikat-pinjam-alat' ); ?></h2>
		<?php if ( ! $daftar ) : ?>
			<p><?php esc_html_e( 'Belum ada tempat. Isi nama tempat pertama di atas.', 'pikat-pinjam-alat' ); ?></p>
		<?php else : ?>
		<table class="wp-list-table widefat striped pikat-tabel">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Nama', 'pikat-pinjam-alat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'pikat-pinjam-alat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Aksi', 'pikat-pinjam-alat' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $daftar as $baris ) : ?>
				<tr>
					<td class="column-primary"><strong><?php echo esc_html( $baris->nama ); ?></strong></td>
					<td data-colname="<?php esc_attr_e( 'Status', 'pikat-pinjam-alat' ); ?>"><?php echo (int) $baris->aktif ? esc_html__( 'Dipakai', 'pikat-pinjam-alat' ) : esc_html__( 'Tidak dipakai lagi', 'pikat-pinjam-alat' ); ?></td>
					<td data-colname="<?php esc_attr_e( 'Aksi', 'pikat-pinjam-alat' ); ?>"><a class="button" href="<?php echo esc_url( alamat( 'pikat-tempat', array( 'id' => $baris->id ) ) ); ?>"><?php esc_html_e( 'Ubah', 'pikat-pinjam-alat' ); ?></a></td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php endif; ?>
	</div>
	<?php
}
