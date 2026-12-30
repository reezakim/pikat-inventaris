<?php
/**
 * Form ekspor. Yang ditawarkan mengikuti izin orangnya, dan izinnya dicek lagi saat dikirim.
 */

namespace Pikat\Admin;

use Pikat\Ekspor;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

function tampilkan_form_ekspor(): void {
	$petugas = current_user_can( 'pikat_kelola' );
	$bawaan  = Waktu\rentang( '', '' );
	$isian   = isian_lama( 'pikat_ekspor' ) + array( 'isi' => 'unit', 'pemisah' => 'titik_koma', 'mulai' => $bawaan->mulai, 'sampai' => $bawaan->sampai );
	$pilihan = array(
		'unit'     => __( 'Unit yang aktif, beserta tempat dan statusnya', 'pikat-pinjam-alat' ),
		'stok'     => __( 'Stok barang habis pakai', 'pikat-pinjam-alat' ),
		'peminjam' => __( 'Peminjam yang aktif', 'pikat-pinjam-alat' ),
		'pinjaman' => __( 'Pinjaman, menurut tanggal diserahkan', 'pikat-pinjam-alat' ),
	);
	if ( ! $petugas ) {
		$pilihan = array_diff_key( $pilihan, array_flip( Ekspor\HANYA_PETUGAS ) );
	}
	buka_laporan( 'ekspor' );
	?>
		<h2><?php esc_html_e( 'Ekspor ke Excel', 'pikat-pinjam-alat' ); ?></h2>
		<?php buka_form( 'pikat_ekspor' ); ?>
			<fieldset class="pikat-isi">
				<legend><?php esc_html_e( 'Yang diunduh', 'pikat-pinjam-alat' ); ?></legend>
				<?php foreach ( $pilihan as $kode => $teks ) : ?>
				<label class="pikat-centang"><input type="radio" name="isi" value="<?php echo esc_attr( $kode ); ?>" required <?php checked( $kode, $isian['isi'] ); ?>> <?php echo esc_html( $teks ); ?></label>
				<?php endforeach; ?>
			</fieldset>
			<?php if ( $petugas ) : ?>
			<div class="pikat-dua">
				<?php isian_rentang( $isian['mulai'], $isian['sampai'] ); ?>
			</div>
			<p class="pikat-redup"><?php esc_html_e( 'Tanggalnya hanya dipakai untuk pinjaman.', 'pikat-pinjam-alat' ); ?></p>
			<?php endif; ?>
			<fieldset class="pikat-isi">
				<legend><?php esc_html_e( 'Bahasa Excel', 'pikat-pinjam-alat' ); ?></legend>
				<label class="pikat-centang"><input type="radio" name="pemisah" value="titik_koma" required <?php checked( 'titik_koma', $isian['pemisah'] ); ?>> <?php esc_html_e( 'Indonesia, kolomnya dipisah titik koma', 'pikat-pinjam-alat' ); ?></label>
				<label class="pikat-centang"><input type="radio" name="pemisah" value="koma" required <?php checked( 'koma', $isian['pemisah'] ); ?>> <?php esc_html_e( 'Inggris atau Google Sheets, kolomnya dipisah koma', 'pikat-pinjam-alat' ); ?></label>
			</fieldset>
			<?php if ( $petugas ) : ?>
			<p class="pikat-redup"><?php esc_html_e( 'Berkas peminjam dan pinjaman berisi data pribadi. Simpan di tempat yang aman, dan hapus kalau sudah selesai. Pengunduhannya dicatat di Log.', 'pikat-pinjam-alat' ); ?></p>
			<?php endif; ?>
			<div class="pikat-deret"><button type="submit" class="pikat-tombol pikat-utama"><?php esc_html_e( 'Unduh CSV', 'pikat-pinjam-alat' ); ?></button></div>
		<?php tutup_form(); ?>
	</div>
	<?php
}

/** Dipakai ekspor, ringkasan, dan log. */
function isian_rentang( string $mulai, string $sampai ): void {
	foreach ( array( 'mulai' => array( __( 'Mulai', 'pikat-pinjam-alat' ), $mulai ), 'sampai' => array( __( 'Sampai', 'pikat-pinjam-alat' ), $sampai ) ) as $nama => list( $label, $nilai ) ) {
		printf( '<label class="pikat-isi">%s<input type="date" name="%s" value="%s"></label>', esc_html( $label ), esc_attr( $nama ), esc_attr( $nilai ) );
	}
}
