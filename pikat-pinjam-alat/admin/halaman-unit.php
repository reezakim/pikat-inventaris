<?php
/**
 * Halaman satu unit di PIKAT > Barang. Daftarnya ada di halaman-jenis.php.
 */

namespace Pikat\Admin;

use Pikat\Jenis;
use Pikat\Pinjaman;
use Pikat\Status;
use Pikat\Tempat;
use Pikat\Unit;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

/** Baris kosong di form. Sesudah disimpan, form menyediakan yang baru lagi. */
const BARIS_KOSONG = 3;

function ringkas_kelengkapan( array $daftar ): string {
	if ( ! $daftar ) {
		return __( 'Tanpa kelengkapan', 'pikat-pinjam-alat' );
	}
	return implode( ', ', array_map( static fn( $b ) => sprintf( '%s (%d)', $b->nama, $b->jumlah ), $daftar ) );
}

function tampilkan_unit( int $id ): void {
	$unit = Unit\ambil( $id );
	if ( ! $unit ) {
		tampilkan_tidak_ditemukan( __( 'Unit tidak ditemukan.', 'pikat-pinjam-alat' ), alamat( 'pikat-unit' ) );
		return;
	}
	$riwayat = Pinjaman\riwayat( $id );
	?>
	<div class="wrap pikat">
		<h1><?php echo esc_html( $unit->nomor ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<p><a href="<?php echo esc_url( alamat_jenis( (int) $unit->jenis_id ) ); ?>"><?php /* translators: %s: nama jenis. */ echo esc_html( sprintf( __( 'Kembali ke %s', 'pikat-pinjam-alat' ), $unit->nama ) ); ?></a></p>

		<table class="form-table pikat-rincian">
			<?php
			baris_rincian( __( 'Status', 'pikat-pinjam-alat' ), static fn() => label_status( Status\hitung( $unit ) ) );
			baris_rincian( __( 'Jenis', 'pikat-pinjam-alat' ), $unit->nama );
			baris_rincian( __( 'Tempat asal', 'pikat-pinjam-alat' ), $unit->tempat_asal );
			// Selama dipinjam atau hilang, tempat terakhirnya menyesatkan.
			$tempat_sekarang = match ( $unit->status_pinjaman ) {
				'dipinjam' => __( 'Dibawa peminjam', 'pikat-pinjam-alat' ),
				'hilang'   => __( 'Tidak diketahui', 'pikat-pinjam-alat' ),
				default    => $unit->tempat_sekarang,
			};
			baris_rincian( __( 'Tempat sekarang', 'pikat-pinjam-alat' ), $tempat_sekarang );
			baris_rincian( __( 'Kelengkapan', 'pikat-pinjam-alat' ), ringkas_kelengkapan( Unit\kelengkapan( $id ) ) );
			baris_rincian( __( 'Catatan', 'pikat-pinjam-alat' ), $unit->catatan );
			?>
		</table>

		<?php if ( null === $unit->diarsipkan_pada ) : ?>
		<div class="pikat-tombol">
			<?php
			if ( null !== $unit->pinjaman_id ) {
				tombol_lanjut( (int) $unit->pinjaman_id, $unit->status_pinjaman );
			} elseif ( (int) $unit->tempat_sekarang_id !== (int) $unit->tempat_asal_id ) {
				form_sudah_pulang( $unit, 'pikat-unit' );
			}
			if ( null === $unit->pinjaman_id && 'rusak' === $unit->kondisi ) {
				buka_form( 'pikat_diperbaiki', array( 'id' => $id ) );
				printf( '<button type="submit" class="button button-primary">%s</button>', esc_html__( 'Sudah diperbaiki', 'pikat-pinjam-alat' ) );
				tutup_form();
			}
			tombol( alamat( 'pikat-unit', array( 'tampil' => 'ubah', 'id' => $id ) ), __( 'Ubah unit', 'pikat-pinjam-alat' ) );
			if ( null === $unit->pinjaman_id ) {
				tombol( alamat( 'pikat-unit', array( 'tampil' => 'arsipkan', 'id' => $id ) ), __( 'Arsipkan', 'pikat-pinjam-alat' ) );
			}
			?>
		</div>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Riwayat pinjaman', 'pikat-pinjam-alat' ); ?></h2>
		<?php if ( ! $riwayat ) : ?>
			<p><?php esc_html_e( 'Unit ini belum pernah dipinjam.', 'pikat-pinjam-alat' ); ?></p>
		<?php else : ?>
		<table class="wp-list-table widefat striped pikat-tabel">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Peminjam', 'pikat-pinjam-alat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Diserahkan', 'pikat-pinjam-alat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Tenggat', 'pikat-pinjam-alat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'pikat-pinjam-alat' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $riwayat as $pinjaman ) : ?>
				<tr>
					<td class="column-primary"><strong><a href="<?php echo esc_url( alamat( 'pikat', array( 'tampil' => 'detail', 'id' => $pinjaman->id ) ) ); ?>"><?php echo esc_html( $pinjaman->peminjam_nama ); ?></a></strong></td>
					<td data-colname="<?php esc_attr_e( 'Diserahkan', 'pikat-pinjam-alat' ); ?>"><?php echo esc_html( Waktu\tampil( $pinjaman->diserahkan_pada ) ); ?></td>
					<td data-colname="<?php esc_attr_e( 'Tenggat', 'pikat-pinjam-alat' ); ?>"><?php echo esc_html( Waktu\tampil( $pinjaman->tenggat ) ); ?></td>
					<td data-colname="<?php esc_attr_e( 'Status', 'pikat-pinjam-alat' ); ?>"><?php label_status( Status\hitung_pinjaman( $pinjaman ) ); ?></td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php endif; ?>
	</div>
	<?php
}

/** Halaman tersendiri, karena arsip tidak punya tombol untuk mengembalikannya. */
function tampilkan_konfirmasi_arsip( int $id ): void {
	$unit = Unit\ambil( $id );
	if ( ! $unit ) {
		tampilkan_tidak_ditemukan( __( 'Unit tidak ditemukan.', 'pikat-pinjam-alat' ), alamat( 'pikat-unit' ) );
		return;
	}
	?>
	<div class="wrap pikat">
		<h1><?php /* translators: %s: nomor unit. */ echo esc_html( sprintf( __( 'Arsipkan %s?', 'pikat-pinjam-alat' ), $unit->nomor ) ); ?></h1>
		<p><?php esc_html_e( 'Unit ini tidak bisa dipinjam atau diubah lagi, dan nomornya tidak bisa dipakai unit lain. Unit dan riwayatnya tetap bisa dibuka dari halaman jenisnya.', 'pikat-pinjam-alat' ); ?></p>
		<?php buka_form( 'pikat_arsipkan', array( 'id' => $id ) ); ?>
			<div class="pikat-tombol">
				<button type="submit" class="button pikat-bahaya"><?php esc_html_e( 'Ya, arsipkan', 'pikat-pinjam-alat' ); ?></button>
				<?php tombol( alamat( 'pikat-unit', array( 'tampil' => 'lihat', 'id' => $id ) ), __( 'Tidak jadi', 'pikat-pinjam-alat' ) ); ?>
			</div>
		<?php tutup_form(); ?>
	</div>
	<?php
}

/**
 * @param int $id       0 untuk unit baru.
 * @param int $dari     ID unit yang diduplikat. Hanya mengisi form, belum menyimpan
 *                      apa pun, karena nomor unit baru tetap harus diketik petugas.
 * @param int $jenis_id Untuk unit baru. Kelengkapan bakunya dipakai mengisi form.
 */
function tampilkan_form_unit( int $id, int $dari = 0, int $jenis_id = 0 ): void {
	$sumber = $id || $dari ? Unit\ambil( $id ? $id : $dari ) : null;
	if ( ( $id || $dari ) && ! $sumber ) {
		tampilkan_tidak_ditemukan( __( 'Unit tidak ditemukan.', 'pikat-pinjam-alat' ), alamat( 'pikat-unit' ) );
		return;
	}

	$isian = isian_lama( 'pikat_simpan_unit' );
	$jenis = Jenis\ambil( (int) ( $isian['jenis_id'] ?? $sumber->jenis_id ?? $jenis_id ) );
	if ( ! $id && ( ! $jenis || null !== $jenis->diarsipkan_pada ) ) {
		tampilkan_pilih_jenis();
		return;
	}
	if ( ! $isian ) {
		$barang = $sumber ? Unit\kelengkapan( (int) $sumber->id ) : Jenis\kelengkapan( (int) $jenis->id );
		$isian  = array(
			'nomor'          => $id ? $sumber->nomor : '',
			'jumlah_unit'    => 1,
			'tempat_asal_id' => (int) ( $sumber->tempat_asal_id ?? 0 ),
			// Catatan menceritakan satu barang tertentu, jadi tidak ikut diduplikat.
			'catatan'        => $id ? (string) $sumber->catatan : '',
			'kelengkapan'    => array_map( static fn( $b ) => (array) $b, $barang ),
		);
	}
	?>
	<div class="wrap pikat">
		<h1><?php echo $id ? esc_html__( 'Ubah unit', 'pikat-pinjam-alat' ) : esc_html__( 'Tambah unit', 'pikat-pinjam-alat' ); ?></h1>
		<?php tampilkan_pesan(); ?>

		<?php if ( ! Tempat\daftar( true ) && ! $id ) : ?>
			<p><?php esc_html_e( 'Unit butuh tempat asal, dan belum ada tempat yang bisa dipilih.', 'pikat-pinjam-alat' ); ?></p>
			<p><a class="button button-primary" href="<?php echo esc_url( alamat( 'pikat-tempat' ) ); ?>"><?php esc_html_e( 'Tambah tempat dulu', 'pikat-pinjam-alat' ); ?></a></p>
	</div>
			<?php
			return;
		endif;

		buka_form( 'pikat_simpan_unit', array( 'id' => $id, 'sidik' => $id ? Unit\sidik_kelengkapan( $id ) : '' ) );
		?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php echo $id ? '<label for="pikat-jenis_id">' . esc_html__( 'Jenis', 'pikat-pinjam-alat' ) . '</label>' : esc_html__( 'Jenis', 'pikat-pinjam-alat' ); ?></th>
					<td>
						<?php if ( $id ) : ?>
							<?php pilihan_jenis( (int) ( $jenis->id ?? 0 ) ); ?>
							<p class="description"><?php esc_html_e( 'Mengganti jenis tidak mengganti kelengkapan unit ini.', 'pikat-pinjam-alat' ); ?></p>
						<?php else : ?>
							<input type="hidden" name="jenis_id" value="<?php echo (int) $jenis->id; ?>">
							<strong><?php echo esc_html( $jenis->nama ); ?></strong>
							<a href="<?php echo esc_url( alamat( 'pikat-unit', array( 'tampil' => 'tambah' ) ) ); ?>"><?php esc_html_e( 'Ganti jenis', 'pikat-pinjam-alat' ); ?></a>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="pikat-nomor"><?php esc_html_e( 'Nomor unit', 'pikat-pinjam-alat' ); ?></label></th>
					<td>
						<input type="text" class="regular-text" id="pikat-nomor" name="nomor" maxlength="100" required value="<?php echo esc_attr( $isian['nomor'] ); ?>">
						<p class="description"><?php esc_html_e( 'Tulisan di label alatnya, misalnya RTR-01. Tidak boleh sama dengan unit lain.', 'pikat-pinjam-alat' ); ?></p>
					</td>
				</tr>
				<?php if ( ! $id ) : ?>
				<tr>
					<th scope="row"><label for="pikat-jumlah_unit"><?php esc_html_e( 'Jumlah unit', 'pikat-pinjam-alat' ); ?></label></th>
					<td>
						<input type="number" class="small-text" id="pikat-jumlah_unit" name="jumlah_unit" min="1" max="<?php echo (int) Unit\UNIT_SEKALIGUS; ?>" required value="<?php echo (int) $isian['jumlah_unit']; ?>">
						<p class="description"><?php /* translators: %d: jumlah unit terbanyak. */ echo esc_html( sprintf( __( 'Lebih dari satu berarti nomornya berurutan. RTR-01 dengan jumlah 10 menjadi RTR-01 sampai RTR-10. Paling banyak %d.', 'pikat-pinjam-alat' ), Unit\UNIT_SEKALIGUS ) ); ?></p>
					</td>
				</tr>
				<?php endif; ?>
				<tr>
					<th scope="row"><label for="pikat-tempat_asal_id"><?php esc_html_e( 'Tempat asal', 'pikat-pinjam-alat' ); ?></label></th>
					<td><?php pilihan_tempat( 'tempat_asal_id', (int) $isian['tempat_asal_id'], __( 'Pilih tempat', 'pikat-pinjam-alat' ) ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Kelengkapan', 'pikat-pinjam-alat' ); ?></th>
					<td><?php isian_kelengkapan( $isian['kelengkapan'] ); ?></td>
				</tr>
				<tr>
					<th scope="row"><label for="pikat-catatan"><?php esc_html_e( 'Catatan', 'pikat-pinjam-alat' ); ?></label></th>
					<td><textarea class="large-text" id="pikat-catatan" name="catatan" rows="3" maxlength="5000"><?php echo esc_textarea( $isian['catatan'] ); ?></textarea></td>
				</tr>
			</table>
			<p class="submit">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Simpan unit', 'pikat-pinjam-alat' ); ?></button>
				<a class="button" href="<?php echo esc_url( $id ? alamat( 'pikat-unit', array( 'tampil' => 'lihat', 'id' => $id ) ) : alamat_jenis( (int) $jenis->id ) ); ?>"><?php esc_html_e( 'Batal', 'pikat-pinjam-alat' ); ?></a>
			</p>
		<?php tutup_form(); ?>
	</div>
	<?php
}

/** Langkah pertama menambah unit. Dengan begini kelengkapan bakunya terisi tanpa JavaScript. */
function tampilkan_pilih_jenis(): void {
	?>
	<div class="wrap pikat">
		<h1><?php esc_html_e( 'Tambah unit', 'pikat-pinjam-alat' ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<?php if ( Jenis\daftar() ) : ?>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
			<input type="hidden" name="page" value="pikat-unit">
			<input type="hidden" name="tampil" value="tambah">
			<p><label for="pikat-jenis_id"><?php esc_html_e( 'Jenis barangnya apa?', 'pikat-pinjam-alat' ); ?></label></p>
			<p><?php pilihan_jenis( 0 ); ?></p>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Lanjut', 'pikat-pinjam-alat' ); ?></button></p>
		</form>
		<p><?php esc_html_e( 'Belum ada di daftar?', 'pikat-pinjam-alat' ); ?></p>
		<?php else : ?>
		<p><?php esc_html_e( 'Setiap unit butuh jenis, dan belum ada jenis yang bisa dipilih.', 'pikat-pinjam-alat' ); ?></p>
		<?php endif; ?>
		<p><?php tombol( alamat( 'pikat-unit', array( 'tampil' => 'tambah-jenis' ) ), __( 'Tambah jenis', 'pikat-pinjam-alat' ) ); ?></p>
	</div>
	<?php
}

function pilihan_jenis( int $terpilih ): void {
	echo '<select name="jenis_id" id="pikat-jenis_id" required>';
	printf( '<option value="">%s</option>', esc_html__( 'Pilih jenis', 'pikat-pinjam-alat' ) );
	foreach ( Jenis\daftar() as $jenis ) {
		printf( '<option value="%d" %s>%s</option>', (int) $jenis->id, selected( (int) $jenis->id, $terpilih, false ), esc_html( $jenis->nama ) );
	}
	echo '</select>';
}
