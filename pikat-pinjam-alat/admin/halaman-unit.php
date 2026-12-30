<?php
/**
 * Halaman satu unit di bagian Barang. Daftarnya ada di halaman-jenis.php.
 */

namespace Pikat\Admin;

use Pikat\Jenis;
use Pikat\Kasus;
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
		tampilkan_tidak_ditemukan( __( 'Unit tidak ditemukan.', 'pikat-pinjam-alat' ), alamat( 'barang' ) );
		return;
	}
	$riwayat = Pinjaman\riwayat( $id );
	$kasus   = Kasus\milik_unit( $id );
	?>
	<div class="pikat-halaman">
		<h1><?php echo esc_html( $unit->nomor ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<p class="pikat-kembali"><a href="<?php echo esc_url( alamat_jenis( (int) $unit->jenis_id ) ); ?>"><?php /* translators: %s: nama jenis. */ echo esc_html( sprintf( __( 'Kembali ke %s', 'pikat-pinjam-alat' ), $unit->nama ) ); ?></a></p>

		<dl class="pikat-rincian">
			<?php
			baris_rincian( __( 'Status', 'pikat-pinjam-alat' ), static fn() => label_status( Status\hitung( $unit ) ) );
			baris_rincian( __( 'Barang', 'pikat-pinjam-alat' ), $unit->nama );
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
		</dl>

		<?php if ( null === $unit->diarsipkan_pada ) : ?>
		<div class="pikat-deret">
			<?php
			if ( null !== $unit->pinjaman_id ) {
				tombol_lanjut( (int) $unit->pinjaman_id, $unit->status_pinjaman, (int) $unit->pengajuan_id );
			} elseif ( (int) $unit->tempat_sekarang_id !== (int) $unit->tempat_asal_id ) {
				form_sudah_pulang( $unit, 'barang' );
			}
			$rusak = 'rusak' === $unit->kondisi;
			if ( $rusak && $kasus ) {
				tombol( alamat_kasus( (int) $kasus[0]->id ), __( 'Buka laporan kerusakan', 'pikat-pinjam-alat' ), true );
			}
			tombol( alamat( 'barang', array( 'tampil' => 'ubah', 'id' => $id ) ), __( 'Ubah unit', 'pikat-pinjam-alat' ) );
			if ( ! $rusak && null === $unit->pinjaman_id ) {
				tombol( alamat_kasus( $id, 'lapor' ), __( 'Laporkan rusak', 'pikat-pinjam-alat' ) );
				tombol( alamat( 'barang', array( 'tampil' => 'arsipkan', 'id' => $id ) ), __( 'Arsipkan', 'pikat-pinjam-alat' ) );
			}
			?>
		</div>
		<?php endif; ?>

		<?php if ( $kasus ) : ?>
		<h2><?php esc_html_e( 'Riwayat kerusakan', 'pikat-pinjam-alat' ); ?></h2>
			<?php tampilkan_baris_kasus( $kasus ); ?>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Riwayat pinjaman', 'pikat-pinjam-alat' ); ?></h2>
		<?php if ( ! $riwayat ) : ?>
			<p><?php esc_html_e( 'Unit ini belum pernah dipinjam.', 'pikat-pinjam-alat' ); ?></p>
		<?php else : ?>
		<ul class="pikat-daftar">
			<?php foreach ( $riwayat as $pinjaman ) : ?>
			<li class="pikat-baris pikat-polos">
				<div>
					<p><strong><a href="<?php echo esc_url( alamat( 'meja', array( 'tampil' => 'detail', 'id' => $pinjaman->id ) ) ); ?>"><?php echo esc_html( $pinjaman->peminjam_nama ); ?></a></strong> <?php label_status( Status\hitung_pinjaman( $pinjaman ) ); ?></p>
					<p class="pikat-redup"><?php echo esc_html( kalimat_riwayat( $pinjaman ) ); ?></p>
				</div>
			</li>
			<?php endforeach; ?>
		</ul>
		<?php endif; ?>
	</div>
	<?php
}

/** Halaman tersendiri, karena arsip tidak punya tombol untuk mengembalikannya. */
function tampilkan_konfirmasi_arsip( int $id ): void {
	$unit = Unit\ambil( $id );
	if ( ! $unit ) {
		tampilkan_tidak_ditemukan( __( 'Unit tidak ditemukan.', 'pikat-pinjam-alat' ), alamat( 'barang' ) );
		return;
	}
	?>
	<div class="pikat-halaman">
		<h1><?php /* translators: %s: nomor unit. */ echo esc_html( sprintf( __( 'Arsipkan %s?', 'pikat-pinjam-alat' ), $unit->nomor ) ); ?></h1>
		<p><?php esc_html_e( 'Unit ini tidak bisa dipinjam atau diubah lagi, dan nomornya tidak bisa dipakai unit lain. Unit dan riwayatnya tetap bisa dibuka dari halaman jenisnya.', 'pikat-pinjam-alat' ); ?></p>
		<?php buka_form( 'pikat_arsipkan', array( 'id' => $id ) ); ?>
			<div class="pikat-deret">
				<button type="submit" class="pikat-tombol pikat-bahaya"><?php esc_html_e( 'Ya, arsipkan', 'pikat-pinjam-alat' ); ?></button>
				<?php tombol( alamat( 'barang', array( 'tampil' => 'lihat', 'id' => $id ) ), __( 'Tidak jadi', 'pikat-pinjam-alat' ) ); ?>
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
		tampilkan_tidak_ditemukan( __( 'Unit tidak ditemukan.', 'pikat-pinjam-alat' ), alamat( 'barang' ) );
		return;
	}

	$isian = isian_lama( 'pikat_simpan_unit' );
	$jenis = Jenis\ambil( (int) ( $isian['jenis_id'] ?? $sumber->jenis_id ?? $jenis_id ) );
	if ( ! $id && ( ! $jenis || null !== $jenis->diarsipkan_pada || Jenis\habis_pakai( $jenis ) ) ) {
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
	<div class="pikat-halaman">
		<h1><?php echo $id ? esc_html__( 'Ubah unit', 'pikat-pinjam-alat' ) : esc_html__( 'Tambah unit', 'pikat-pinjam-alat' ); ?></h1>
		<?php tampilkan_pesan(); ?>

		<?php if ( ! Tempat\daftar( true ) && ! $id ) : ?>
			<p><?php esc_html_e( 'Unit butuh tempat asal, dan belum ada tempat yang bisa dipilih.', 'pikat-pinjam-alat' ); ?></p>
			<p><a class="pikat-tombol pikat-utama" href="<?php echo esc_url( alamat( 'tempat' ) ); ?>"><?php esc_html_e( 'Tambah tempat dulu', 'pikat-pinjam-alat' ); ?></a></p>
	</div>
			<?php
			return;
		endif;

		buka_form( 'pikat_simpan_unit', array( 'id' => $id, 'sidik' => $id ? Unit\sidik_kelengkapan( $id ) : '' ) );
		?>
			<div class="pikat-isi">
				<?php if ( $id ) : ?>
					<label for="pikat-jenis_id"><?php esc_html_e( 'Barang', 'pikat-pinjam-alat' ); ?></label>
					<?php pilihan_jenis( (int) ( $jenis->id ?? 0 ) ); ?>
					<p class="pikat-redup"><?php esc_html_e( 'Mengganti barang tidak mengganti kelengkapan unit ini.', 'pikat-pinjam-alat' ); ?></p>
				<?php else : ?>
					<input type="hidden" name="jenis_id" value="<?php echo (int) $jenis->id; ?>">
					<strong><?php echo esc_html( $jenis->nama ); ?></strong>
					<a href="<?php echo esc_url( alamat( 'barang', array( 'tampil' => 'tambah' ) ) ); ?>"><?php esc_html_e( 'Ganti barang', 'pikat-pinjam-alat' ); ?></a>
				<?php endif; ?>
			</div>
			<div class="pikat-isi">
				<label for="pikat-nomor"><?php esc_html_e( 'Nomor unit', 'pikat-pinjam-alat' ); ?></label>
				<input type="text" id="pikat-nomor" name="nomor" maxlength="100" required value="<?php echo esc_attr( $isian['nomor'] ); ?>">
				<?php
				if ( ! $id ) {
					petunjuk_nomor();
				}
				?>
			</div>
			<?php if ( ! $id ) : ?>
			<div class="pikat-isi">
				<label for="pikat-jumlah_unit"><?php esc_html_e( 'Jumlah unit', 'pikat-pinjam-alat' ); ?></label>
				<input type="number" id="pikat-jumlah_unit" name="jumlah_unit" min="1" max="<?php echo (int) Unit\UNIT_SEKALIGUS; ?>" required value="<?php echo (int) $isian['jumlah_unit']; ?>">
				<p class="pikat-redup"><?php /* translators: %d: jumlah unit terbanyak. */ echo esc_html( sprintf( __( 'Paling banyak %d.', 'pikat-pinjam-alat' ), Unit\UNIT_SEKALIGUS ) ); ?></p>
			</div>
			<?php endif; ?>
			<div class="pikat-isi">
				<label for="pikat-tempat_asal_id"><?php esc_html_e( 'Tempat asal', 'pikat-pinjam-alat' ); ?></label>
				<?php pilihan_tempat( 'tempat_asal_id', (int) $isian['tempat_asal_id'], __( 'Pilih tempat', 'pikat-pinjam-alat' ) ); ?>
			</div>
			<fieldset class="pikat-isi">
				<legend><?php esc_html_e( 'Kelengkapan', 'pikat-pinjam-alat' ); ?></legend>
				<?php isian_kelengkapan( $isian['kelengkapan'] ); ?>
			</fieldset>
			<div class="pikat-isi">
				<label for="pikat-catatan"><?php esc_html_e( 'Catatan', 'pikat-pinjam-alat' ); ?></label>
				<textarea id="pikat-catatan" name="catatan" rows="3" maxlength="5000"><?php echo esc_textarea( $isian['catatan'] ); ?></textarea>
			</div>
			<div class="pikat-deret">
				<button type="submit" class="pikat-tombol pikat-utama"><?php esc_html_e( 'Simpan unit', 'pikat-pinjam-alat' ); ?></button>
				<a class="pikat-tombol" href="<?php echo esc_url( $id ? alamat( 'barang', array( 'tampil' => 'lihat', 'id' => $id ) ) : alamat_jenis( (int) $jenis->id ) ); ?>"><?php esc_html_e( 'Batal', 'pikat-pinjam-alat' ); ?></a>
			</div>
		<?php tutup_form(); ?>
	</div>
	<?php
}

/** Langkah pertama menambah unit. Dengan begini kelengkapan bakunya terisi tanpa JavaScript. */
function tampilkan_pilih_jenis(): void {
	?>
	<div class="pikat-halaman">
		<h1><?php esc_html_e( 'Tambah unit', 'pikat-pinjam-alat' ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<?php if ( Jenis\daftar_alat() ) : ?>
		<?php buka_form_cari( 'barang', array( 'tampil' => 'tambah' ), '' ); ?>
			<p><label for="pikat-jenis_id"><?php esc_html_e( 'Barangnya apa?', 'pikat-pinjam-alat' ); ?></label></p>
			<p><?php pilihan_jenis( 0 ); ?></p>
			<p><button type="submit" class="pikat-tombol pikat-utama"><?php esc_html_e( 'Lanjut', 'pikat-pinjam-alat' ); ?></button></p>
		</form>
		<p><?php esc_html_e( 'Belum ada di daftar?', 'pikat-pinjam-alat' ); ?></p>
		<?php else : ?>
		<p><?php esc_html_e( 'Belum ada barang yang bisa dipilih.', 'pikat-pinjam-alat' ); ?></p>
		<?php endif; ?>
		<p><?php tombol( alamat( 'barang', array( 'tampil' => 'tambah-jenis' ) ), __( 'Tambah barang', 'pikat-pinjam-alat' ) ); ?></p>
	</div>
	<?php
}

function pilihan_jenis( int $terpilih ): void {
	echo '<select name="jenis_id" id="pikat-jenis_id" required>';
	printf( '<option value="">%s</option>', esc_html__( 'Pilih barang', 'pikat-pinjam-alat' ) );
	foreach ( Jenis\daftar_alat() as $jenis ) {
		printf( '<option value="%d" %s>%s</option>', (int) $jenis->id, selected( (int) $jenis->id, $terpilih, false ), esc_html( $jenis->nama ) );
	}
	echo '</select>';
}
