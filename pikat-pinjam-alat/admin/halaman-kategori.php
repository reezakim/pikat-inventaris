<?php
/**
 * Halaman PIKAT > Barang > Kategori.
 */

namespace Pikat\Admin;

use Pikat\Kategori;

defined( 'ABSPATH' ) || exit;

/** @param int $id 0 untuk kategori baru. */
function tampilkan_kategori( int $id = 0 ): void {
	$kategori = $id ? Kategori\ambil( $id ) : null;
	$kembali  = alamat( 'pikat-unit', array( 'tampil' => 'kategori' ) );
	if ( $id && ! $kategori ) {
		tampilkan_tidak_ditemukan( __( 'Kategori tidak ditemukan.', 'pikat-pinjam-alat' ), $kembali );
		return;
	}
	$lama     = isian_lama( 'pikat_simpan_kategori' );
	$terpilih = $lama['ikon'] ?? $kategori->ikon ?? '';
	$daftar   = Kategori\daftar();
	?>
	<div class="wrap pikat">
		<h1><?php esc_html_e( 'Kategori barang', 'pikat-pinjam-alat' ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<p><a href="<?php echo esc_url( alamat( 'pikat-unit' ) ); ?>"><?php esc_html_e( 'Kembali ke daftar barang', 'pikat-pinjam-alat' ); ?></a></p>

		<h2><?php echo $id ? esc_html__( 'Ubah kategori', 'pikat-pinjam-alat' ) : esc_html__( 'Tambah kategori', 'pikat-pinjam-alat' ); ?></h2>
		<?php buka_form( 'pikat_simpan_kategori', array( 'id' => $id ) ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="pikat-nama"><?php esc_html_e( 'Nama kategori', 'pikat-pinjam-alat' ); ?></label></th>
					<td><input type="text" class="regular-text" id="pikat-nama" name="nama" maxlength="191" required value="<?php echo esc_attr( $lama['nama'] ?? $kategori->nama ?? '' ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Ikon', 'pikat-pinjam-alat' ); ?></th>
					<td>
						<fieldset class="pikat-hasil">
							<legend class="screen-reader-text"><?php esc_html_e( 'Ikon', 'pikat-pinjam-alat' ); ?></legend>
							<?php foreach ( Kategori\IKON as $ikon ) : ?>
							<label><input type="radio" name="ikon" required value="<?php echo esc_attr( $ikon ); ?>" <?php checked( $ikon, $terpilih ); ?>> <span class="dashicons dashicons-<?php echo esc_attr( $ikon ); ?>" aria-hidden="true"></span> <?php echo esc_html( Kategori\nama_ikon( $ikon ) ); ?></label>
							<?php endforeach; ?>
						</fieldset>
					</td>
				</tr>
			</table>
			<p class="submit">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Simpan kategori', 'pikat-pinjam-alat' ); ?></button>
				<?php if ( $id ) : ?>
					<a class="button" href="<?php echo esc_url( $kembali ); ?>"><?php esc_html_e( 'Batal', 'pikat-pinjam-alat' ); ?></a>
				<?php endif; ?>
			</p>
		<?php tutup_form(); ?>

		<h2><?php esc_html_e( 'Daftar kategori', 'pikat-pinjam-alat' ); ?></h2>
		<?php if ( ! $daftar ) : ?>
			<p><?php esc_html_e( 'Belum ada kategori.', 'pikat-pinjam-alat' ); ?></p>
		<?php else : ?>
		<table class="wp-list-table widefat striped pikat-tabel">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Nama', 'pikat-pinjam-alat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Dipakai', 'pikat-pinjam-alat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Aksi', 'pikat-pinjam-alat' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $daftar as $baris ) : ?>
				<tr>
					<td class="column-primary"><span class="dashicons dashicons-<?php echo esc_attr( $baris->ikon ?? Kategori\IKON_UMUM ); ?>" aria-hidden="true"></span> <strong><?php echo esc_html( $baris->nama ); ?></strong></td>
					<td data-colname="<?php esc_attr_e( 'Dipakai', 'pikat-pinjam-alat' ); ?>"><?php /* translators: %d: jumlah jenis. */ echo esc_html( sprintf( __( '%d jenis', 'pikat-pinjam-alat' ), $baris->dipakai ) ); ?></td>
					<td data-colname="<?php esc_attr_e( 'Aksi', 'pikat-pinjam-alat' ); ?>">
						<div class="pikat-tombol">
							<?php
							tombol( alamat( 'pikat-unit', array( 'tampil' => 'kategori', 'id' => $baris->id ) ), __( 'Ubah', 'pikat-pinjam-alat' ) );
							if ( ! (int) $baris->dipakai ) {
								buka_form( 'pikat_hapus_kategori', array( 'id' => $baris->id ) );
								printf( '<button type="submit" class="button pikat-bahaya">%s</button>', esc_html__( 'Hapus', 'pikat-pinjam-alat' ) );
								tutup_form();
							}
							?>
						</div>
					</td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php endif; ?>
	</div>
	<?php
}
