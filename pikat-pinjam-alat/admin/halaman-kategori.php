<?php
/**
 * Halaman Kategori.
 */

namespace Pikat\Admin;

use Pikat\Kategori;

defined( 'ABSPATH' ) || exit;

/** @param int $id 0 untuk kategori baru. */
function tampilkan_kategori( int $id = 0 ): void {
	$kategori = $id ? Kategori\ambil( $id ) : null;
	$kembali  = alamat( 'barang', array( 'tampil' => 'kategori' ) );
	if ( $id && ! $kategori ) {
		tampilkan_tidak_ditemukan( __( 'Kategori tidak ditemukan.', 'pikat-pinjam-alat' ), $kembali );
		return;
	}
	$lama   = isian_lama( 'pikat_simpan_kategori' );
	$daftar = Kategori\daftar();
	?>
	<div class="pikat-halaman">
		<h1><?php esc_html_e( 'Kategori barang', 'pikat-pinjam-alat' ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<p class="pikat-kembali"><a href="<?php echo esc_url( alamat( 'barang' ) ); ?>"><?php esc_html_e( 'Kembali ke daftar barang', 'pikat-pinjam-alat' ); ?></a></p>

		<h2><?php echo $id ? esc_html__( 'Ubah kategori', 'pikat-pinjam-alat' ) : esc_html__( 'Tambah kategori', 'pikat-pinjam-alat' ); ?></h2>
		<?php
		// Ikon tidak dipakai lagi sejak ada siluet, tapi kolomnya masih wajib berisi nilai yang dikenal.
		buka_form( 'pikat_simpan_kategori', array( 'id' => $id, 'ikon' => $kategori->ikon ?? Kategori\IKON_UMUM ) );
		?>
			<div class="pikat-isi">
				<label for="pikat-nama"><?php esc_html_e( 'Nama kategori', 'pikat-pinjam-alat' ); ?></label>
				<input type="text" id="pikat-nama" name="nama" maxlength="191" required value="<?php echo esc_attr( $lama['nama'] ?? $kategori->nama ?? '' ); ?>">
			</div>
			<div class="pikat-deret">
				<button type="submit" class="pikat-tombol pikat-utama"><?php esc_html_e( 'Simpan kategori', 'pikat-pinjam-alat' ); ?></button>
				<?php if ( $id ) : ?>
					<a class="pikat-tombol" href="<?php echo esc_url( $kembali ); ?>"><?php esc_html_e( 'Batal', 'pikat-pinjam-alat' ); ?></a>
				<?php endif; ?>
			</div>
		<?php tutup_form(); ?>

		<h2><?php esc_html_e( 'Daftar kategori', 'pikat-pinjam-alat' ); ?></h2>
		<?php if ( ! $daftar ) : ?>
			<p><?php esc_html_e( 'Belum ada kategori.', 'pikat-pinjam-alat' ); ?></p>
		<?php else : ?>
		<ul class="pikat-daftar">
			<?php foreach ( $daftar as $baris ) : ?>
			<li class="pikat-baris pikat-polos">
				<div>
					<p><strong><?php echo esc_html( $baris->nama ); ?></strong></p>
					<p class="pikat-redup"><?php /* translators: %d: jumlah jenis. */ echo esc_html( sprintf( __( 'Dipakai %d barang', 'pikat-pinjam-alat' ), $baris->dipakai ) ); ?></p>
				</div>
				<div class="pikat-deret">
					<?php
					tombol( alamat( 'barang', array( 'tampil' => 'kategori', 'id' => $baris->id ) ), __( 'Ubah', 'pikat-pinjam-alat' ) );
					if ( ! (int) $baris->dipakai ) {
						buka_form( 'pikat_hapus_kategori', array( 'id' => $baris->id ) );
						printf( '<button type="submit" class="pikat-tombol pikat-bahaya">%s</button>', esc_html__( 'Hapus', 'pikat-pinjam-alat' ) );
						tutup_form();
					}
					?>
				</div>
			</li>
			<?php endforeach; ?>
		</ul>
		<?php endif; ?>
	</div>
	<?php
}
