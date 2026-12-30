<?php
/**
 * Memilih daftar yang mau dicetak. Lembarnya sendiri ada di publik/lembar.php.
 */

namespace Pikat\Admin;

use Pikat\Laporan;

defined( 'ABSPATH' ) || exit;

/** @param string $pesan Kalau pilihan di alamatnya tidak dikenal. */
function tampilkan_form_cetak( string $pesan = '' ): void {
	$bentuk = 'jenis' === kata_alamat( 'bentuk' ) ? 'jenis' : 'unit';
	$tempat = Laporan\tempat_cetak();
	buka_laporan( 'cetak' );
	echo '<h2>' . esc_html__( 'Cetak daftar barang', 'pikat-pinjam-alat' ) . '</h2>';
	if ( '' !== $pesan ) {
		kotak_pesan( 'error', $pesan );
	}
	if ( ! $tempat ) {
		echo '<p>' . esc_html__( 'Belum ada tempat yang bisa dicetak.', 'pikat-pinjam-alat' ) . '</p></div>';
		return;
	}
	buka_form_cari( 'laporan', array( 'tampil' => 'lembar' ), '' );
	?>
		<div class="pikat-isi">
			<label for="pikat-tempat"><?php esc_html_e( 'Tempat', 'pikat-pinjam-alat' ); ?></label>
			<select name="tempat" id="pikat-tempat" required>
				<option value=""><?php esc_html_e( 'Pilih tempat', 'pikat-pinjam-alat' ); ?></option>
				<?php foreach ( $tempat as $satu ) : ?>
				<option value="<?php echo (int) $satu->id; ?>" <?php selected( (int) $satu->id, angka_alamat( 'tempat' ) ); ?>><?php echo esc_html( (int) $satu->aktif ? $satu->nama : $satu->nama . ' ' . __( '(tidak dipakai lagi)', 'pikat-pinjam-alat' ) ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<fieldset class="pikat-isi">
			<legend><?php esc_html_e( 'Bentuk', 'pikat-pinjam-alat' ); ?></legend>
			<label class="pikat-centang"><input type="radio" name="bentuk" value="unit" required <?php checked( 'unit', $bentuk ); ?>> <?php esc_html_e( 'Per unit: nomor, kelengkapan, dan keadaannya satu per satu', 'pikat-pinjam-alat' ); ?></label>
			<label class="pikat-centang"><input type="radio" name="bentuk" value="jenis" required <?php checked( 'jenis', $bentuk ); ?>> <?php esc_html_e( 'Per jenis: jumlah yang baik, rusak, dan hilang', 'pikat-pinjam-alat' ); ?></label>
		</fieldset>
		<p class="pikat-redup"><?php esc_html_e( 'Isinya barang yang tempat asalnya di situ, walaupun sedang dipinjam. Kop dan penanda tangan diatur admin di menu PIKAT di dashboard.', 'pikat-pinjam-alat' ); ?></p>
		<div class="pikat-deret"><button type="submit" class="pikat-tombol pikat-utama"><?php esc_html_e( 'Lihat lembarnya', 'pikat-pinjam-alat' ); ?></button></div>
	<?php
	tutup_form();
	echo '</div>';
}
