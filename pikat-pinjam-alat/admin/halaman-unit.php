<?php
/**
 * Halaman PIKAT > Unit.
 */

namespace Pikat\Admin;

use Pikat\Tempat;
use Pikat\Unit;

defined( 'ABSPATH' ) || exit;

/** Baris kosong di form. Sesudah disimpan, form menyediakan yang baru lagi. */
const BARIS_KOSONG = 3;

function halaman_unit(): void {
	switch ( kata_alamat( 'tampil' ) ) {
		case 'tambah':
			tampilkan_form_unit( 0, angka_alamat( 'dari' ) );
			break;
		case 'ubah':
			tampilkan_form_unit( angka_alamat( 'id' ) );
			break;
		default:
			tampilkan_daftar_unit();
	}
}

function tampilkan_daftar_unit(): void {
	$daftar      = Unit\daftar();
	$kelengkapan = Unit\semua_kelengkapan();
	?>
	<div class="wrap pikat">
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Unit', 'pikat-pinjam-alat' ); ?></h1>
		<a class="page-title-action" href="<?php echo esc_url( alamat( 'pikat-unit', array( 'tampil' => 'tambah' ) ) ); ?>"><?php esc_html_e( 'Tambah unit', 'pikat-pinjam-alat' ); ?></a>
		<hr class="wp-header-end">
		<?php tampilkan_pesan(); ?>

		<?php if ( ! $daftar ) : ?>
			<p><?php esc_html_e( 'Belum ada unit. Tambahkan unit pertama.', 'pikat-pinjam-alat' ); ?></p>
		<?php else : ?>
		<table class="wp-list-table widefat striped pikat-tabel">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Unit', 'pikat-pinjam-alat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Tempat asal', 'pikat-pinjam-alat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Kelengkapan', 'pikat-pinjam-alat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Aksi', 'pikat-pinjam-alat' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $daftar as $unit ) : ?>
				<tr>
					<td class="column-primary"><strong><?php echo esc_html( $unit->nomor ); ?></strong><br><?php echo esc_html( $unit->nama ); ?></td>
					<td data-colname="<?php esc_attr_e( 'Tempat asal', 'pikat-pinjam-alat' ); ?>"><?php echo esc_html( $unit->tempat_asal ); ?></td>
					<td data-colname="<?php esc_attr_e( 'Kelengkapan', 'pikat-pinjam-alat' ); ?>"><?php echo esc_html( ringkas_kelengkapan( $kelengkapan[ (int) $unit->id ] ?? array() ) ); ?></td>
					<td data-colname="<?php esc_attr_e( 'Aksi', 'pikat-pinjam-alat' ); ?>">
						<div class="pikat-tombol">
							<a class="button" href="<?php echo esc_url( alamat( 'pikat-unit', array( 'tampil' => 'ubah', 'id' => $unit->id ) ) ); ?>"><?php esc_html_e( 'Ubah', 'pikat-pinjam-alat' ); ?></a>
							<a class="button" href="<?php echo esc_url( alamat( 'pikat-unit', array( 'tampil' => 'tambah', 'dari' => $unit->id ) ) ); ?>"><?php esc_html_e( 'Duplikat', 'pikat-pinjam-alat' ); ?></a>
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

function ringkas_kelengkapan( array $daftar ): string {
	if ( ! $daftar ) {
		return __( 'Tanpa kelengkapan', 'pikat-pinjam-alat' );
	}
	return implode( ', ', array_map( static fn( $b ) => sprintf( '%s (%d)', $b->nama, $b->jumlah ), $daftar ) );
}

/**
 * @param int $id   0 untuk unit baru.
 * @param int $dari ID unit yang diduplikat. Hanya mengisi form, belum menyimpan
 *                  apa pun, karena nomor unit baru tetap harus diketik petugas.
 */
function tampilkan_form_unit( int $id, int $dari = 0 ): void {
	$sumber = $id || $dari ? Unit\ambil( $id ? $id : $dari ) : null;
	if ( ( $id || $dari ) && ! $sumber ) {
		tampilkan_tidak_ditemukan( __( 'Unit tidak ditemukan.', 'pikat-pinjam-alat' ), alamat( 'pikat-unit' ) );
		return;
	}

	$isian = isian_lama( 'pikat_simpan_unit' );
	if ( ! $isian ) {
		$isian = array(
			'nomor'          => $id ? $sumber->nomor : '',
			'nama'           => $sumber->nama ?? '',
			'tempat_asal_id' => (int) ( $sumber->tempat_asal_id ?? 0 ),
			// Catatan menceritakan satu barang tertentu, jadi tidak ikut diduplikat.
			'catatan'        => $id ? (string) $sumber->catatan : '',
			'kelengkapan'    => array_map( static fn( $b ) => (array) $b, $sumber ? Unit\kelengkapan( (int) $sumber->id ) : array() ),
		);
	}
	$baris = array_merge(
		array_filter( $isian['kelengkapan'], static fn( $b ) => '' !== $b['nama'] ),
		array_fill( 0, BARIS_KOSONG, array( 'nama' => '', 'jumlah' => 1 ) )
	);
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
					<th scope="row"><label for="pikat-nomor"><?php esc_html_e( 'Nomor unit', 'pikat-pinjam-alat' ); ?></label></th>
					<td>
						<input type="text" class="regular-text" id="pikat-nomor" name="nomor" maxlength="100" required value="<?php echo esc_attr( $isian['nomor'] ); ?>">
						<p class="description"><?php esc_html_e( 'Tulisan di label alatnya, misalnya Router 03. Tidak boleh sama dengan unit lain.', 'pikat-pinjam-alat' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="pikat-nama"><?php esc_html_e( 'Nama unit', 'pikat-pinjam-alat' ); ?></label></th>
					<td>
						<input type="text" class="regular-text" id="pikat-nama" name="nama" maxlength="191" required value="<?php echo esc_attr( $isian['nama'] ); ?>">
						<p class="description"><?php esc_html_e( 'Jenis atau merek alatnya.', 'pikat-pinjam-alat' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="pikat-tempat_asal_id"><?php esc_html_e( 'Tempat asal', 'pikat-pinjam-alat' ); ?></label></th>
					<td><?php pilihan_tempat( 'tempat_asal_id', (int) $isian['tempat_asal_id'], __( 'Pilih tempat', 'pikat-pinjam-alat' ) ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Kelengkapan', 'pikat-pinjam-alat' ); ?></th>
					<td>
						<?php foreach ( array_values( $baris ) as $i => $barang ) : ?>
						<div class="pikat-baris">
							<input type="text" name="kelengkapan[<?php echo (int) $i; ?>][nama]" maxlength="191" value="<?php echo esc_attr( $barang['nama'] ); ?>"
								aria-label="<?php /* translators: %d: nomor baris. */ echo esc_attr( sprintf( __( 'Nama kelengkapan %d', 'pikat-pinjam-alat' ), $i + 1 ) ); ?>">
							<input type="number" class="small-text" name="kelengkapan[<?php echo (int) $i; ?>][jumlah]" min="1" max="<?php echo (int) Unit\JUMLAH_MAKSIMAL; ?>" value="<?php echo (int) $barang['jumlah']; ?>"
								aria-label="<?php /* translators: %d: nomor baris. */ echo esc_attr( sprintf( __( 'Jumlah kelengkapan %d', 'pikat-pinjam-alat' ), $i + 1 ) ); ?>">
						</div>
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'Barang yang ikut unit, misalnya adaptor (1) dan kabel power (1). Kosongkan namanya untuk menghapus. Kalau barisnya kurang, simpan dulu lalu buka lagi.', 'pikat-pinjam-alat' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="pikat-catatan"><?php esc_html_e( 'Catatan', 'pikat-pinjam-alat' ); ?></label></th>
					<td><textarea class="large-text" id="pikat-catatan" name="catatan" rows="3" maxlength="5000"><?php echo esc_textarea( $isian['catatan'] ); ?></textarea></td>
				</tr>
			</table>
			<p class="submit">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Simpan unit', 'pikat-pinjam-alat' ); ?></button>
				<a class="button" href="<?php echo esc_url( alamat( 'pikat-unit' ) ); ?>"><?php esc_html_e( 'Batal', 'pikat-pinjam-alat' ); ?></a>
			</p>
		<?php tutup_form(); ?>
	</div>
	<?php
}
