<?php
/**
 * Satu halaman untuk satu pengajuan: memutuskannya, menyerahkan unitnya, lalu melihat hasilnya.
 */

namespace Pikat\Admin;

use Pikat\Jenis;
use Pikat\Peminjam;
use Pikat\Pengajuan;
use Pikat\Status;
use Pikat\Unit;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

function tampilkan_pengajuan( int $id ): void {
	$pengajuan = Pengajuan\ambil( $id );
	if ( ! $pengajuan ) {
		tampilkan_tidak_ditemukan( Pengajuan\pesan_tidak_ditemukan(), alamat( 'meja' ) );
		return;
	}
	$pinjaman = Pengajuan\pinjaman( $id );
	$siap     = array_filter( $pinjaman, static fn( $p ) => 'disiapkan' === $p->status );
	$lainnya  = array_udiff( $pinjaman, $siap, static fn( $a, $b ) => (int) $a->id <=> (int) $b->id );
	$status   = Pengajuan\hitung_status( $pengajuan, $pinjaman );
	?>
	<div class="pikat-halaman">
		<h1><?php /* translators: 1: nama peminjam, 2: jumlah barang. */ echo esc_html( sprintf( __( '%1$s mengajukan %2$d barang', 'pikat-pinjam-alat' ), Peminjam\sebutan( $pengajuan->peminjam_nama, $pengajuan->peminjam_kelompok ), array_sum( array_column( $pengajuan->isi, 'jumlah_diminta' ) ) ) ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<p class="pikat-kembali"><a href="<?php echo esc_url( alamat( 'meja' ) ); ?>"><?php esc_html_e( 'Kembali ke Meja', 'pikat-pinjam-alat' ); ?></a></p>
		<dl class="pikat-rincian">
			<?php
			baris_rincian( __( 'Status', 'pikat-pinjam-alat' ), Pengajuan\nama_status( $status ) );
			baris_rincian( __( 'Barang', 'pikat-pinjam-alat' ), implode( "\n", array_map( __NAMESPACE__ . '\\kalimat_isi', $pengajuan->isi ) ) );
			baris_rincian( __( 'Keperluan', 'pikat-pinjam-alat' ), $pengajuan->keperluan );
			baris_rincian( __( 'Tenggat diminta', 'pikat-pinjam-alat' ), Waktu\tampil_lengkap( $pengajuan->tenggat_diminta ) );
			baris_rincian( __( 'Dikirim', 'pikat-pinjam-alat' ), Waktu\tampil_lengkap( $pengajuan->dibuat_pada ) );
			if ( $pengajuan->diputus_pada ) {
				baris_rincian( __( 'Diputuskan', 'pikat-pinjam-alat' ), oleh( $pengajuan->diputus_pada, $pengajuan->diputus_oleh ) );
			}
			baris_rincian( __( 'Alasan', 'pikat-pinjam-alat' ), $pengajuan->alasan );
			if ( 'menunggu' === $status ) {
				baris_rincian( __( 'Tanggungan', 'pikat-pinjam-alat' ), kalimat_tanggungan( (object) array( 'nama' => $pengajuan->peminjam_nama ), Peminjam\tanggungan( (int) $pengajuan->peminjam_id ) ) );
			}
			?>
		</dl>
		<?php
		if ( 'menunggu' === $status ) {
			tampilkan_form_setujui( $pengajuan );
			tampilkan_form_alasan( 'pikat_tolak', $id, __( 'Tolak pengajuan', 'pikat-pinjam-alat' ), __( 'Alasannya dibaca peminjam di halaman Pinjaman saya.', 'pikat-pinjam-alat' ), __( 'Tolak', 'pikat-pinjam-alat' ) );
		}
		if ( $siap ) {
			tampilkan_form_ambil( $id, $siap );
			tampilkan_form_alasan( 'pikat_lepas', $id, __( 'Tidak jadi diambil', 'pikat-pinjam-alat' ), __( 'Semua unit yang masih disiapkan di pengajuan ini dilepas dan bisa dipinjam orang lain.', 'pikat-pinjam-alat' ), __( 'Lepas unit', 'pikat-pinjam-alat' ) );
		}
		if ( $lainnya ) :
			?>
		<h2><?php esc_html_e( 'Unit yang sudah diproses', 'pikat-pinjam-alat' ); ?></h2>
		<ul class="pikat-daftar">
			<?php foreach ( $lainnya as $satu ) : ?>
			<li class="pikat-baris pikat-polos">
				<p><strong><a href="<?php echo esc_url( alamat( 'meja', array( 'tampil' => 'detail', 'id' => $satu->id ) ) ); ?>"><?php echo esc_html( $satu->nama_unit . ' ' . $satu->nomor ); ?></a></strong></p>
				<?php label_status( Status\hitung_pinjaman( $satu ) ); ?>
			</li>
			<?php endforeach; ?>
		</ul>
		<?php endif; ?>
	</div>
	<?php
}

/** Misalnya "Router: diminta 3, disetujui 2, diserahkan 1". */
function kalimat_isi( object $isi ): string {
	if ( null === $isi->jumlah_disetujui ) {
		return $isi->jumlah_diminta . ' ' . $isi->nama_jenis;
	}
	/* translators: 1: nama jenis, 2: jumlah diminta, 3: jumlah disetujui, 4: jumlah diserahkan. */
	return sprintf( __( '%1$s: diminta %2$d, disetujui %3$d, diserahkan %4$d', 'pikat-pinjam-alat' ), $isi->nama_jenis, $isi->jumlah_diminta, $isi->jumlah_disetujui, $isi->jumlah_diserahkan );
}

function tampilkan_form_setujui( object $pengajuan ): void {
	$lama  = isian_lama( 'pikat_setujui' );
	$orang = Peminjam\ambil( (int) $pengajuan->peminjam_id );
	$lewat = $pengajuan->tenggat_diminta <= Waktu\sekarang();
	?>
	<h2><?php esc_html_e( 'Pilih unitnya', 'pikat-pinjam-alat' ); ?></h2>
	<p class="pikat-redup"><?php esc_html_e( 'Unit yang sudah dicentang hanya saran. Boleh diganti, dan boleh kurang dari yang diminta.', 'pikat-pinjam-alat' ); ?></p>
	<?php
	buka_form( 'pikat_setujui', array( 'id' => $pengajuan->id ) );
	foreach ( $pengajuan->isi as $isi ) {
		pilihan_unit( $isi, $orang->golongan, $lama['unit'] ?? null );
	}
	?>
		<div class="pikat-isi">
			<label for="pikat-tenggat"><?php esc_html_e( 'Tenggat', 'pikat-pinjam-alat' ); ?></label>
			<input type="datetime-local" id="pikat-tenggat" name="tenggat" required value="<?php echo esc_attr( $lama['tenggat'] ?? ( $lewat ? '' : Waktu\untuk_form( $pengajuan->tenggat_diminta ) ) ); ?>">
			<?php if ( $lewat ) : ?>
			<p><?php esc_html_e( 'Tenggat yang diminta sudah lewat. Isi tenggat baru.', 'pikat-pinjam-alat' ); ?></p>
			<?php endif; ?>
			<?php keterangan_zona(); ?>
		</div>
		<button type="submit" class="pikat-tombol pikat-utama"><?php esc_html_e( 'Setujui', 'pikat-pinjam-alat' ); ?></button>
	<?php
	tutup_form();
}

/** @param int[]|null $lama Unit yang tadi dicentang petugas, kalau form gagal disimpan. */
function pilihan_unit( object $isi, string $golongan, ?array $lama ): void {
	$jenis    = Jenis\ambil( (int) $isi->jenis_id );
	$boleh    = $jenis && Jenis\boleh_diajukan( $jenis, $golongan );
	$tersedia = $boleh ? array_values( array_filter( Unit\milik_jenis( (int) $isi->jenis_id ), static fn( $u ) => 'tersedia' === Status\hitung( $u ) ) ) : array();
	$diminta  = (int) $isi->jumlah_diminta;
	?>
	<fieldset class="pikat-pilihan">
		<legend><?php echo esc_html( $isi->nama_jenis . ' (' . $diminta . ')' ); ?></legend>
		<?php foreach ( $tersedia as $ke => $unit ) : ?>
		<label class="pikat-centang"><input type="checkbox" name="unit[]" value="<?php echo (int) $unit->id; ?>" <?php checked( null === $lama ? $ke < $diminta : in_array( (int) $unit->id, $lama, true ) ); ?>> <?php echo esc_html( $unit->nomor ); ?></label>
		<?php endforeach; ?>
	</fieldset>
	<?php
	if ( ! $boleh ) {
		$kurang = __( 'Barang ini tidak lagi boleh diajukan peminjam ini, jadi tidak bisa diberikan.', 'pikat-pinjam-alat' );
	} elseif ( ! $tersedia ) {
		/* translators: %d: jumlah yang diminta. */
		$kurang = sprintf( __( 'Diminta %d, tidak ada yang tersedia.', 'pikat-pinjam-alat' ), $diminta );
	} elseif ( count( $tersedia ) < $diminta ) {
		/* translators: 1: jumlah yang diminta, 2: jumlah yang tersedia. */
		$kurang = sprintf( __( 'Diminta %1$d, tersedia %2$d. Yang disetujui %2$d.', 'pikat-pinjam-alat' ), $diminta, count( $tersedia ) );
	} else {
		return;
	}
	echo '<p>' . esc_html( $kurang ) . '</p>';
}

/** @param object[] $siap Pinjaman yang disiapkan. Tenggatnya sama, karena ditetapkan saat disetujui. */
function tampilkan_form_ambil( int $id, array $siap ): void {
	$lama    = isian_lama( 'pikat_serahkan_siap' );
	$tenggat = (string) reset( $siap )->tenggat;
	$lewat   = $tenggat <= Waktu\sekarang();
	?>
	<h2><?php esc_html_e( 'Serahkan', 'pikat-pinjam-alat' ); ?></h2>
	<p class="pikat-redup"><?php esc_html_e( 'Cek kelengkapan tiap unit. Kurangi jumlahnya kalau ada yang tidak ikut dibawa. Unit yang tidak dicentang tetap disiapkan.', 'pikat-pinjam-alat' ); ?></p>
	<?php
	buka_form( 'pikat_serahkan_siap', array( 'id' => $id ) );
	foreach ( $siap as $satu ) :
		$unit_id = (int) $satu->unit_id;
		?>
		<div class="pikat-isi">
			<label class="pikat-centang"><input type="checkbox" name="pinjaman[]" value="<?php echo (int) $satu->id; ?>" <?php checked( ! isset( $lama['pinjaman'] ) || in_array( (int) $satu->id, $lama['pinjaman'], true ) ); ?>> <strong><?php echo esc_html( $satu->nama_unit . ' ' . $satu->nomor ); ?></strong></label>
			<?php pilihan_kelengkapan( (object) array( 'id' => $unit_id, 'nomor' => $satu->nomor ), Unit\kelengkapan( $unit_id ), $lama['kelengkapan'][ $unit_id ] ?? array(), false ); ?>
		</div>
	<?php endforeach; ?>
		<div class="pikat-isi">
			<label for="pikat-tenggat"><?php esc_html_e( 'Tenggat', 'pikat-pinjam-alat' ); ?></label>
			<input type="datetime-local" id="pikat-tenggat" name="tenggat" required value="<?php echo esc_attr( $lama['tenggat'] ?? ( $lewat ? '' : Waktu\untuk_form( $tenggat ) ) ); ?>">
			<?php if ( $lewat ) : ?>
			<p><?php /* translators: %s: tenggat sebelumnya. */ echo esc_html( sprintf( __( 'Tenggat %s sudah lewat. Isi tenggat baru.', 'pikat-pinjam-alat' ), Waktu\tampil_kalimat( $tenggat ) ) ); ?></p>
			<?php endif; ?>
			<?php keterangan_zona(); ?>
		</div>
		<button type="submit" class="pikat-tombol pikat-utama"><?php esc_html_e( 'Serahkan', 'pikat-pinjam-alat' ); ?></button>
	<?php
	tutup_form();
}

function tampilkan_form_alasan( string $aksi, int $id, string $judul, string $penjelasan, string $tombol, int $maksimal = 500 ): void {
	$lama = isian_lama( $aksi );
	?>
	<h2><?php echo esc_html( $judul ); ?></h2>
	<p><?php echo esc_html( $penjelasan ); ?></p>
	<?php buka_form( $aksi, array( 'id' => $id ) ); ?>
		<div class="pikat-isi">
			<label for="pikat-alasan"><?php esc_html_e( 'Alasan', 'pikat-pinjam-alat' ); ?></label>
			<input type="text" id="pikat-alasan" name="alasan" maxlength="<?php echo (int) $maksimal; ?>" required value="<?php echo esc_attr( $lama['alasan'] ?? '' ); ?>">
		</div>
		<button type="submit" class="pikat-tombol pikat-bahaya"><?php echo esc_html( $tombol ); ?></button>
	<?php
	tutup_form();
}
