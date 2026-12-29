<?php
/**
 * Halaman Tindak lanjut, dan potongannya yang tampil di halaman lain.
 */

namespace Pikat\Admin;

use Pikat\Penerimaan;
use Pikat\Peminjam;
use Pikat\Pinjaman;
use Pikat\Status;
use Pikat\TindakLanjut;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

function tampilkan_tindak_lanjut( int $id ): void {
	$pinjaman = pinjaman_berstatus( $id, TindakLanjut\BISA_DITINDAKLANJUTI );
	if ( ! $pinjaman ) {
		return;
	}
	$lama   = isian_lama( 'pikat_tindak_lanjut' );
	$dibawa = in_array( $pinjaman->status, Penerimaan\BISA_DITERIMA, true );
	$judul  = $dibawa
		/* translators: 1: nomor unit, 2: nama peminjam. */
		? __( 'Tindak lanjut %1$s, dibawa %2$s', 'pikat-pinjam-alat' )
		/* translators: 1: nomor unit, 2: nama peminjam. */
		: __( 'Tindak lanjut %1$s, dipinjam %2$s', 'pikat-pinjam-alat' );
	?>
	<div class="wrap pikat">
		<h1><?php echo esc_html( sprintf( $judul, $pinjaman->nomor, $pinjaman->peminjam_nama ) ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<p><a href="<?php echo esc_url( alamat( 'pikat' ) ); ?>"><?php esc_html_e( 'Kembali ke daftar pinjaman', 'pikat-pinjam-alat' ); ?></a></p>
		<p>
			<?php
			label_status( Status\hitung_pinjaman( $pinjaman ) );
			echo esc_html( lama_terlambat( $pinjaman ) );
			?>
			<br>
			<?php /* translators: %s: tenggat. */ echo esc_html( sprintf( __( 'Tenggat: %s', 'pikat-pinjam-alat' ), Waktu\tampil_lengkap( $pinjaman->tenggat ) ) ); ?>
		</p>

		<h2><?php esc_html_e( 'Hubungi', 'pikat-pinjam-alat' ); ?></h2>
		<?php tampilkan_tombol_whatsapp( $pinjaman ); ?>

		<h2><?php esc_html_e( 'Catat hasilnya setelah menghubungi', 'pikat-pinjam-alat' ); ?></h2>
		<?php buka_form( 'pikat_tindak_lanjut', array( 'id' => $id ) ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Lewat', 'pikat-pinjam-alat' ); ?></th>
					<td>
						<fieldset class="pikat-hasil">
							<legend class="screen-reader-text"><?php esc_html_e( 'Lewat', 'pikat-pinjam-alat' ); ?></legend>
							<?php foreach ( TindakLanjut\CARA as $kode ) : ?>
							<label><input type="radio" name="cara" required value="<?php echo esc_attr( $kode ); ?>" <?php checked( $lama['cara'] ?? '', $kode ); ?>> <?php echo esc_html( TindakLanjut\nama_cara( $kode ) ); ?></label>
							<?php endforeach; ?>
						</fieldset>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="pikat-hasil"><?php esc_html_e( 'Hasil', 'pikat-pinjam-alat' ); ?></label></th>
					<td>
						<textarea class="large-text" id="pikat-hasil" name="hasil" rows="3" maxlength="5000" required><?php echo esc_textarea( $lama['hasil'] ?? '' ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Catatan tidak bisa diubah atau dihapus. Kalau salah, tambah catatan baru.', 'pikat-pinjam-alat' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="pikat-janji"><?php esc_html_e( 'Janji kembali (opsional)', 'pikat-pinjam-alat' ); ?></label></th>
					<td>
						<input type="datetime-local" id="pikat-janji" name="janji" value="<?php echo esc_attr( $lama['janji'] ?? '' ); ?>">
						<p class="description"><?php esc_html_e( 'Tenggatnya tidak ikut berubah. Kalau memang memberi waktu, pakai Ubah tenggat di halaman detail.', 'pikat-pinjam-alat' ); ?></p>
						<?php keterangan_zona(); ?>
					</td>
				</tr>
			</table>
			<div class="pikat-tombol">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Simpan catatan', 'pikat-pinjam-alat' ); ?></button>
				<?php tombol( alamat( 'pikat', array( 'tampil' => 'detail', 'id' => $id ) ), __( 'Detail pinjaman', 'pikat-pinjam-alat' ) ); ?>
			</div>
		<?php tutup_form(); ?>

		<h2><?php esc_html_e( 'Riwayat', 'pikat-pinjam-alat' ); ?></h2>
		<?php tampilkan_riwayat_tindak_lanjut( $id ); ?>
	</div>
	<?php
}

/** Tautan biasa. Menekannya tidak dihitung sudah menghubungi, karena pesannya bisa saja tidak jadi dikirim (T-3). */
function tampilkan_tombol_whatsapp( object $pinjaman ): void {
	$orang = $pinjaman->peminjam_id ? Peminjam\ambil( (int) $pinjaman->peminjam_id ) : null;
	if ( ! $orang ) {
		echo '<p>' . esc_html__( 'Pinjaman ini belum terhubung ke data peminjam, jadi nomornya tidak diketahui.', 'pikat-pinjam-alat' ) . '</p>';
		tombol( alamat( 'pikat', array( 'tampil' => 'detail', 'id' => $pinjaman->id ) ), __( 'Hubungkan di halaman detail', 'pikat-pinjam-alat' ) );
		return;
	}
	if ( null === $orang->whatsapp ) {
		/* translators: %s: nama peminjam. */
		echo '<p>' . esc_html( sprintf( __( 'Nomor WhatsApp %s belum diisi.', 'pikat-pinjam-alat' ), $orang->nama ) ) . '</p>';
		tombol( alamat( 'pikat-peminjam', array( 'tampil' => null === $orang->diarsipkan_pada ? 'ubah' : 'lihat', 'id' => $orang->id ) ), __( 'Buka data peminjam', 'pikat-pinjam-alat' ) );
		return;
	}
	$pesan = TindakLanjut\pesan_whatsapp( $pinjaman, $orang->nama );
	?>
	<p>
		<a class="button" href="<?php echo esc_url( TindakLanjut\tautan_whatsapp( $orang->whatsapp, $pesan ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Buka WhatsApp', 'pikat-pinjam-alat' ); ?></a>
		<?php echo esc_html( '+' . $orang->whatsapp ); ?>
	</p>
	<p class="description"><?php /* translators: %s: isi pesan. */ echo esc_html( sprintf( __( 'Pesan yang sudah terisi: "%s" Kamu yang menekan kirim, dan membukanya belum tercatat sebagai sudah menghubungi.', 'pikat-pinjam-alat' ), $pesan ) ); ?></p>
	<?php
}

function tampilkan_riwayat_tindak_lanjut( int $pinjaman_id ): void {
	$riwayat = TindakLanjut\riwayat( $pinjaman_id );
	if ( ! $riwayat ) {
		echo '<p>' . esc_html__( 'Belum pernah dihubungi.', 'pikat-pinjam-alat' ) . '</p>';
		return;
	}
	echo '<ul class="ul-disc">';
	foreach ( $riwayat as $satu ) {
		echo '<li>' . esc_html( oleh( $satu->dibuat_pada, $satu->dibuat_oleh ) . ', ' . TindakLanjut\nama_cara( $satu->cara ) ) . '<br>' . nl2br( esc_html( $satu->hasil ) );
		if ( $satu->janji_kembali ) {
			/* translators: %s: waktu. */
			echo '<br>' . esc_html( sprintf( __( 'Janji kembali: %s', 'pikat-pinjam-alat' ), Waktu\tampil_kalimat( $satu->janji_kembali ) ) );
		}
		echo '</li>';
	}
	echo '</ul>';
}

/** Misalnya "Dihubungi 2 jam lalu. Janji: besok 09.00" (T-5). */
function kalimat_kontak( ?object $akhir ): string {
	if ( ! $akhir ) {
		return __( 'Belum pernah dihubungi.', 'pikat-pinjam-alat' );
	}
	/* translators: %s: lama, misalnya 2 jam. */
	$kalimat = sprintf( __( 'Dihubungi %s lalu.', 'pikat-pinjam-alat' ), Waktu\lama_sejak( $akhir->dibuat_pada ) );
	if ( null === $akhir->janji_kembali ) {
		return $kalimat;
	}
	$janji = $akhir->janji_kembali < Waktu\sekarang()
		/* translators: %s: waktu. */
		? __( 'Janji terlewat: %s', 'pikat-pinjam-alat' )
		/* translators: %s: waktu. */
		: __( 'Janji: %s', 'pikat-pinjam-alat' );
	return $kalimat . ' ' . sprintf( $janji, Waktu\tampil_kalimat( $akhir->janji_kembali ) );
}

/** Keterangan di belakang label Terlambat, misalnya " 1 hari". Kosong untuk status lain. */
function lama_terlambat( object $pinjaman ): string {
	return 'terlambat' === Status\hitung_pinjaman( $pinjaman ) ? ' ' . Waktu\lama_sejak( $pinjaman->tenggat ) : '';
}
