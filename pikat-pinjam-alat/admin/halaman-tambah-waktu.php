<?php
/**
 * Memutuskan satu permintaan tambah waktu.
 */

namespace Pikat\Admin;

use Pikat\Peminjam;
use Pikat\TambahWaktu;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

function tampilkan_tambah_waktu( int $id ): void {
	$waktu = TambahWaktu\ambil( $id );
	if ( ! $waktu ) {
		tampilkan_tidak_ditemukan( TambahWaktu\pesan_tidak_ditemukan(), alamat( 'meja' ) );
		return;
	}
	?>
	<div class="pikat-halaman">
		<h1><?php /* translators: %s: nama peminjam. */ echo esc_html( sprintf( __( '%s minta tambah waktu', 'pikat-pinjam-alat' ), Peminjam\sebutan( $waktu->peminjam_nama, $waktu->peminjam_kelompok ) ) ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<p class="pikat-kembali"><a href="<?php echo esc_url( alamat( 'meja' ) ); ?>"><?php esc_html_e( 'Kembali ke Meja', 'pikat-pinjam-alat' ); ?></a></p>
		<dl class="pikat-rincian">
			<?php
			baris_rincian( __( 'Status', 'pikat-pinjam-alat' ), TambahWaktu\nama_status( $waktu->status ) );
			baris_rincian(
				__( 'Unit', 'pikat-pinjam-alat' ),
				static fn() => printf( '<a href="%s">%s</a>', esc_url( alamat( 'meja', array( 'tampil' => 'detail', 'id' => $waktu->pinjaman_id ) ) ), esc_html( $waktu->nama_unit . ' ' . $waktu->nomor ) )
			);
			baris_rincian( __( 'Tenggat saat diminta', 'pikat-pinjam-alat' ), Waktu\tampil_lengkap( $waktu->tenggat_lama ) );
			baris_rincian( __( 'Minta sampai', 'pikat-pinjam-alat' ), Waktu\tampil_lengkap( $waktu->tenggat_diminta ) );
			baris_rincian( __( 'Alasan', 'pikat-pinjam-alat' ), $waktu->alasan );
			baris_rincian( __( 'Dikirim', 'pikat-pinjam-alat' ), Waktu\tampil_lengkap( $waktu->dibuat_pada ) );
			if ( $waktu->diputus_pada ) {
				baris_rincian( __( 'Diputuskan', 'pikat-pinjam-alat' ), oleh( $waktu->diputus_pada, $waktu->diputus_oleh ) );
				baris_rincian( __( 'Diberi sampai', 'pikat-pinjam-alat' ), $waktu->tenggat_diberikan ? Waktu\tampil_lengkap( $waktu->tenggat_diberikan ) : null );
				baris_rincian( __( 'Jawaban', 'pikat-pinjam-alat' ), $waktu->jawaban );
			}
			?>
		</dl>
		<?php
		if ( 'menunggu' === $waktu->status ) {
			tampilkan_form_setujui_waktu( $waktu );
			tampilkan_form_alasan( 'pikat_tolak_waktu', $id, __( 'Tolak', 'pikat-pinjam-alat' ), __( 'Tenggatnya tetap. Alasannya dibaca peminjam di halaman Pinjaman saya.', 'pikat-pinjam-alat' ), __( 'Tolak', 'pikat-pinjam-alat' ), 255 );
		}
		?>
	</div>
	<?php
}

function tampilkan_form_setujui_waktu( object $waktu ): void {
	$lama  = isian_lama( 'pikat_setujui_waktu' );
	$lewat = $waktu->tenggat_diminta <= Waktu\sekarang();
	?>
	<h2><?php esc_html_e( 'Beri waktu', 'pikat-pinjam-alat' ); ?></h2>
	<?php buka_form( 'pikat_setujui_waktu', array( 'id' => $waktu->id ) ); ?>
		<div class="pikat-isi">
			<label for="pikat-tenggat"><?php esc_html_e( 'Tenggat baru', 'pikat-pinjam-alat' ); ?></label>
			<input type="datetime-local" id="pikat-tenggat" name="tenggat" required value="<?php echo esc_attr( $lama['tenggat'] ?? ( $lewat ? '' : Waktu\untuk_form( $waktu->tenggat_diminta ) ) ); ?>">
			<?php if ( $lewat ) : ?>
			<p><?php esc_html_e( 'Waktu yang diminta sudah lewat. Isi tenggat lain.', 'pikat-pinjam-alat' ); ?></p>
			<?php endif; ?>
			<p class="pikat-redup"><?php esc_html_e( 'Boleh berbeda dari yang diminta.', 'pikat-pinjam-alat' ); ?></p>
			<?php keterangan_zona(); ?>
		</div>
		<button type="submit" class="pikat-tombol pikat-utama"><?php esc_html_e( 'Setujui', 'pikat-pinjam-alat' ); ?></button>
	<?php
	tutup_form();
}
