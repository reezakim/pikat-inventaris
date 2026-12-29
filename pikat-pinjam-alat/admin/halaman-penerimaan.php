<?php
/**
 * Halaman Terima, Periksa, dan Tutup kelengkapan.
 */

namespace Pikat\Admin;

use Pikat\Penerimaan;
use Pikat\Pinjaman;
use Pikat\Status;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

/**
 * Pinjaman yang statusnya sudah berubah tidak lagi menampilkan form lamanya,
 * karena form itu pasti ditolak saat dikirim.
 */
function pinjaman_berstatus( int $id, string|array $status ): ?object {
	$pinjaman = Pinjaman\ambil( $id );
	if ( ! $pinjaman ) {
		tampilkan_tidak_ditemukan( __( 'Pinjaman tidak ditemukan.', 'pikat-pinjam-alat' ), alamat( 'pikat' ) );
		return null;
	}
	if ( ! in_array( $pinjaman->status, (array) $status, true ) ) {
		tampilkan_detail_pinjaman( $id );
		return null;
	}
	return $pinjaman;
}

function tampilkan_form_terima( int $id ): void {
	$pinjaman = pinjaman_berstatus( $id, Penerimaan\BISA_DITERIMA );
	if ( ! $pinjaman ) {
		return;
	}
	$lama = isian_lama( 'pikat_terima' );
	?>
	<div class="wrap pikat">
		<h1><?php /* translators: 1: nomor unit, 2: nama peminjam. */ echo esc_html( sprintf( __( 'Terima %1$s dari %2$s', 'pikat-pinjam-alat' ), $pinjaman->nomor, $pinjaman->peminjam_nama ) ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<p><?php /* translators: %s: tenggat. */ echo esc_html( sprintf( __( 'Tenggat: %s', 'pikat-pinjam-alat' ), Waktu\tampil( $pinjaman->tenggat ) ) ); ?></p>

		<?php buka_form( 'pikat_terima', array( 'id' => $id ) ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="pikat-tempat_id"><?php esc_html_e( 'Diterima di', 'pikat-pinjam-alat' ); ?></label></th>
					<td>
						<?php pilihan_tempat( 'tempat_id', (int) ( $lama['tempat_id'] ?? 0 ), __( 'Pilih tempat', 'pikat-pinjam-alat' ) ); ?>
						<p class="description"><?php esc_html_e( 'Tempat alat ini sekarang berada, walaupun bukan tempat asalnya.', 'pikat-pinjam-alat' ); ?></p>
					</td>
				</tr>
				<?php foreach ( Pinjaman\kelengkapan( $id ) as $barang ) : ?>
				<tr>
					<th scope="row"><?php echo esc_html( sprintf( '%s (%d)', $barang->nama, $barang->jumlah_diserahkan ) ); ?></th>
					<td><?php pilihan_hasil( $barang, $lama['hasil'][ (int) $barang->id ] ?? array() ); ?></td>
				</tr>
				<?php endforeach; ?>
				<tr>
					<th scope="row"><label for="pikat-catatan"><?php esc_html_e( 'Catatan', 'pikat-pinjam-alat' ); ?></label></th>
					<td>
						<textarea class="large-text" id="pikat-catatan" name="catatan" rows="3" maxlength="5000"><?php echo esc_textarea( $lama['catatan'] ?? '' ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Wajib diisi kalau ada kelengkapan yang rusak.', 'pikat-pinjam-alat' ); ?></p>
					</td>
				</tr>
			</table>
			<p class="submit">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Simpan penerimaan', 'pikat-pinjam-alat' ); ?></button>
				<a class="button" href="<?php echo esc_url( alamat( 'pikat' ) ); ?>"><?php esc_html_e( 'Batal', 'pikat-pinjam-alat' ); ?></a>
			</p>
		<?php tutup_form(); ?>
	</div>
	<?php
}

/** Sengaja tidak ada yang terpilih, supaya petugas benar-benar melihat barangnya (A-14). */
function pilihan_hasil( object $barang, array $lama ): void {
	$nama = 'hasil[' . (int) $barang->id . ']';
	?>
	<fieldset class="pikat-hasil">
		<legend class="screen-reader-text"><?php echo esc_html( $barang->nama ); ?></legend>
		<?php foreach ( Penerimaan\HASIL_TERIMA as $kode ) : ?>
		<label>
			<input type="radio" required name="<?php echo esc_attr( $nama ); ?>[hasil]" value="<?php echo esc_attr( $kode ); ?>" <?php checked( $lama['hasil'] ?? '', $kode ); ?>>
			<?php echo esc_html( Status\nama_kelengkapan( $kode ) ); ?>
		</label>
		<?php endforeach; ?>
	</fieldset>
	<?php if ( (int) $barang->jumlah_diserahkan > 1 ) : ?>
	<label class="pikat-baris">
		<input type="number" class="small-text" min="0" max="<?php echo (int) $barang->jumlah_diserahkan; ?>" name="<?php echo esc_attr( $nama ); ?>[jumlah]" value="<?php echo esc_attr( (string) ( $lama['jumlah'] ?? '' ) ); ?>">
		<span><?php esc_html_e( 'yang kembali dalam keadaan baik. Isi kalau tidak lengkap.', 'pikat-pinjam-alat' ); ?></span>
	</label>
		<?php
	endif;
}

function tampilkan_periksa( int $id ): void {
	$pinjaman = pinjaman_berstatus( $id, 'diterima' );
	if ( ! $pinjaman ) {
		return;
	}
	$belum = Penerimaan\belum_beres( Pinjaman\kelengkapan( $id ) );
	?>
	<div class="wrap pikat">
		<h1><?php /* translators: %s: nomor unit. */ echo esc_html( sprintf( __( 'Periksa %s', 'pikat-pinjam-alat' ), $pinjaman->nomor ) ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<p><a href="<?php echo esc_url( alamat( 'pikat' ) ); ?>"><?php esc_html_e( 'Kembali ke daftar pinjaman', 'pikat-pinjam-alat' ); ?></a></p>
		<?php if ( $pinjaman->catatan ) : ?>
			<p><?php /* translators: %s: catatan saat alat diterima. */ echo nl2br( esc_html( sprintf( __( 'Catatan saat diterima: %s', 'pikat-pinjam-alat' ), $pinjaman->catatan ) ) ); ?></p>
		<?php endif; ?>

		<?php if ( $belum ) : ?>
			<h2><?php esc_html_e( 'Kelengkapan yang belum beres', 'pikat-pinjam-alat' ); ?></h2>
			<p><?php esc_html_e( 'Unit baru bisa diperiksa setelah semua ini beres.', 'pikat-pinjam-alat' ); ?></p>
			<table class="wp-list-table widefat striped pikat-tabel">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Kelengkapan', 'pikat-pinjam-alat' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Keadaan', 'pikat-pinjam-alat' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Aksi', 'pikat-pinjam-alat' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $belum as $barang ) : ?>
					<tr>
						<td class="column-primary"><strong><?php echo esc_html( $barang->nama ); ?></strong></td>
						<td data-colname="<?php esc_attr_e( 'Keadaan', 'pikat-pinjam-alat' ); ?>"><?php echo esc_html( keadaan_barang( $barang ) ); ?></td>
						<td data-colname="<?php esc_attr_e( 'Aksi', 'pikat-pinjam-alat' ); ?>">
							<div class="pikat-tombol">
								<?php
								if ( 'belum_kembali' === $barang->status ) {
									form_susulan( $barang );
								}
								tombol( alamat( 'pikat', array( 'tampil' => 'tutup', 'id' => $barang->id ) ), __( 'Tutup', 'pikat-pinjam-alat' ) );
								?>
							</div>
						</td>
					</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php else : ?>
			<p><?php esc_html_e( 'Semua kelengkapan sudah beres. Nyalakan atau coba unitnya, lalu pilih hasilnya.', 'pikat-pinjam-alat' ); ?></p>
			<?php buka_form( 'pikat_periksa', array( 'id' => $id ) ); ?>
				<fieldset class="pikat-hasil">
					<legend class="screen-reader-text"><?php esc_html_e( 'Hasil pemeriksaan', 'pikat-pinjam-alat' ); ?></legend>
					<label><input type="radio" name="hasil" value="layak" required> <?php esc_html_e( 'Layak, boleh dipinjam lagi', 'pikat-pinjam-alat' ); ?></label>
					<label><input type="radio" name="hasil" value="rusak" required> <?php esc_html_e( 'Rusak, tahan dulu sampai diperbaiki', 'pikat-pinjam-alat' ); ?></label>
				</fieldset>
				<p class="submit"><button type="submit" class="button button-primary"><?php esc_html_e( 'Simpan hasil', 'pikat-pinjam-alat' ); ?></button></p>
			<?php tutup_form(); ?>
		<?php endif; ?>
	</div>
	<?php
}

/** Misalnya "Belum kembali, 1 dari 3 sudah ada". */
function keadaan_barang( object $barang ): string {
	$nama = Status\nama_kelengkapan( $barang->status );
	if ( 'menunggu' === $barang->status || (int) $barang->jumlah_diserahkan < 2 || 0 === Penerimaan\sisa( $barang ) ) {
		return $nama;
	}
	/* translators: 1: keadaan, 2: jumlah yang kembali baik, 3: jumlah yang diserahkan. */
	return sprintf( __( '%1$s, %2$d dari %3$d kembali baik', 'pikat-pinjam-alat' ), $nama, $barang->jumlah_kembali, $barang->jumlah_diserahkan );
}

function form_susulan( object $barang ): void {
	$sisa = Penerimaan\sisa( $barang );
	buka_form( 'pikat_terima_susulan', array( 'id' => $barang->id, 'pinjaman_id' => $barang->pinjaman_id ) );
	echo '<span class="pikat-tombol">';
	if ( $sisa > 1 ) {
		printf(
			'<input type="number" class="small-text" name="jumlah" min="1" max="%1$d" value="%1$d" required aria-label="%2$s">',
			(int) $sisa,
			/* translators: %s: nama kelengkapan. */
			esc_attr( sprintf( __( 'Jumlah %s yang menyusul', 'pikat-pinjam-alat' ), $barang->nama ) )
		);
	}
	printf( '<button type="submit" class="button">%s</button></span>', esc_html__( 'Terima susulan', 'pikat-pinjam-alat' ) );
	tutup_form();
}

/** Halaman tersendiri, karena penutupan tidak bisa dibuka lagi. */
function tampilkan_form_tutup( int $barang_id ): void {
	$barang = Penerimaan\ambil_barang( $barang_id );
	if ( ! $barang ) {
		tampilkan_tidak_ditemukan( __( 'Kelengkapan tidak ditemukan.', 'pikat-pinjam-alat' ), alamat( 'pikat' ) );
		return;
	}
	if ( ! in_array( $barang->status, array( 'belum_kembali', 'rusak' ), true ) ) {
		tampilkan_detail_pinjaman( (int) $barang->pinjaman_id );
		return;
	}
	$pinjaman = Pinjaman\ambil( (int) $barang->pinjaman_id );
	$lama     = isian_lama( 'pikat_tutup' );
	$jumlah   = Penerimaan\sisa( $barang );
	?>
	<div class="wrap pikat">
		<h1><?php /* translators: 1: nama kelengkapan, 2: nomor unit. */ echo esc_html( sprintf( __( 'Tutup %1$s milik %2$s?', 'pikat-pinjam-alat' ), $barang->nama, $pinjaman->nomor ) ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<p><?php /* translators: 1: jumlah, 2: nama kelengkapan. */ echo esc_html( sprintf( __( 'Artinya %1$d %2$s ini tidak ditunggu lagi. Penutupan tidak bisa dibuka lagi.', 'pikat-pinjam-alat' ), $jumlah, $barang->nama ) ); ?></p>

		<?php buka_form( 'pikat_tutup', array( 'id' => $barang_id, 'pinjaman_id' => $barang->pinjaman_id ) ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Penggantinya', 'pikat-pinjam-alat' ); ?></th>
					<td>
						<fieldset class="pikat-hasil">
							<legend class="screen-reader-text"><?php esc_html_e( 'Penggantinya', 'pikat-pinjam-alat' ); ?></legend>
							<label><input type="radio" name="ganti" value="ada" required <?php checked( $lama['ganti'] ?? '', 'ada' ); ?>> <?php esc_html_e( 'Sudah ada. Daftar kelengkapan unit tetap.', 'pikat-pinjam-alat' ); ?></label>
							<label><input type="radio" name="ganti" value="belum" required <?php checked( $lama['ganti'] ?? '', 'belum' ); ?>> <?php /* translators: %d: jumlah. */ echo esc_html( sprintf( __( 'Belum ada. Daftar kelengkapan unit dikurangi %d.', 'pikat-pinjam-alat' ), $jumlah ) ); ?></label>
						</fieldset>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="pikat-alasan"><?php esc_html_e( 'Alasan', 'pikat-pinjam-alat' ); ?></label></th>
					<td><input type="text" class="regular-text" id="pikat-alasan" name="alasan" maxlength="500" required value="<?php echo esc_attr( $lama['alasan'] ?? '' ); ?>"></td>
				</tr>
			</table>
			<div class="pikat-tombol">
				<button type="submit" class="button pikat-bahaya"><?php esc_html_e( 'Ya, tutup', 'pikat-pinjam-alat' ); ?></button>
				<?php tombol( alamat( 'pikat', array( 'tampil' => 'periksa', 'id' => $pinjaman->id ) ), __( 'Tidak jadi', 'pikat-pinjam-alat' ) ); ?>
			</div>
		<?php tutup_form(); ?>
	</div>
	<?php
}
