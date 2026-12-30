<?php
/**
 * Satu halaman untuk satu pengajuan: memutuskannya, menyerahkan unitnya, lalu melihat hasilnya.
 */

namespace Pikat\Admin;

use Pikat\Jenis;
use Pikat\Peminjam;
use Pikat\Pengajuan;
use Pikat\Status;
use Pikat\Stok;
use Pikat\Teks;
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
	$habis    = array_filter( $pengajuan->isi, 'Pikat\\Pengajuan\\belum_diambil' );
	$status   = Pengajuan\hitung_status( $pengajuan, $pinjaman );
	?>
	<div class="pikat-halaman">
		<h1><?php /* translators: 1: nama peminjam, 2: jumlah barang. */ echo esc_html( sprintf( __( '%1$s mengajukan %2$d barang', 'pikat-pinjam-alat' ), Peminjam\sebutan( $pengajuan->peminjam_nama, $pengajuan->peminjam_kelompok ), Pengajuan\jumlah_barang( $pengajuan->isi ) ) ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<p class="pikat-kembali"><a href="<?php echo esc_url( alamat( 'meja' ) ); ?>"><?php esc_html_e( 'Kembali ke Meja', 'pikat-pinjam-alat' ); ?></a></p>
		<dl class="pikat-rincian">
			<?php
			baris_rincian( __( 'Status', 'pikat-pinjam-alat' ), Pengajuan\nama_status( $status ) );
			baris_rincian( __( 'Barang', 'pikat-pinjam-alat' ), implode( "\n", array_map( __NAMESPACE__ . '\\kalimat_isi', $pengajuan->isi ) ) );
			baris_rincian( __( 'Keperluan', 'pikat-pinjam-alat' ), $pengajuan->keperluan );
			baris_rincian( __( 'Tenggat diminta', 'pikat-pinjam-alat' ), null === $pengajuan->tenggat_diminta ? null : Waktu\tampil_lengkap( $pengajuan->tenggat_diminta ) );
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
		if ( $siap || $habis ) {
			tampilkan_form_ambil( $id, $siap, $habis );
			tampilkan_form_alasan( 'pikat_lepas', $id, __( 'Tidak jadi diambil', 'pikat-pinjam-alat' ), __( 'Semua yang masih disiapkan di pengajuan ini dilepas dan bisa diberikan ke orang lain.', 'pikat-pinjam-alat' ), __( 'Lepas', 'pikat-pinjam-alat' ), Pengajuan\MAKS_ALASAN_LEPAS );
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

/** Misalnya "Kabel UTP: diminta 20 meter, disetujui 20 meter, diserahkan 15 meter". */
function kalimat_isi( object $isi ): string {
	if ( null === $isi->jumlah_disetujui ) {
		return Pengajuan\ringkas_isi( array( $isi ) );
	}
	$tulis = static fn( string $jumlah ) => Teks\jumlah( (int) $jumlah, $isi->satuan );
	/* translators: 1: nama jenis, 2: jumlah diminta, 3: jumlah disetujui, 4: jumlah diserahkan. */
	return sprintf( __( '%1$s: diminta %2$s, disetujui %3$s, diserahkan %4$s', 'pikat-pinjam-alat' ), $isi->nama_jenis, $tulis( $isi->jumlah_diminta ), $tulis( $isi->jumlah_disetujui ), $tulis( $isi->jumlah_diserahkan ) );
}

function tampilkan_form_setujui( object $pengajuan ): void {
	$lama  = isian_lama( 'pikat_setujui' );
	$orang = Peminjam\ambil( (int) $pengajuan->peminjam_id );
	$habis = array_filter( $pengajuan->isi, 'Pikat\\Pengajuan\\habis_pakai' );
	$alat  = array_diff_key( $pengajuan->isi, $habis );
	$stok  = $habis ? Stok\hitungan( array_map( 'intval', array_column( $habis, 'jenis_id' ) ) ) : array();
	?>
	<h2><?php $alat ? esc_html_e( 'Pilih unitnya', 'pikat-pinjam-alat' ) : esc_html_e( 'Isi jumlahnya', 'pikat-pinjam-alat' ); ?></h2>
	<p class="pikat-redup">
		<?php
		echo $alat
			? esc_html__( 'Unit yang sudah dicentang hanya saran. Boleh diganti, dan boleh kurang dari yang diminta.', 'pikat-pinjam-alat' )
			: esc_html__( 'Boleh kurang dari yang diminta. Stoknya baru berkurang saat diserahkan.', 'pikat-pinjam-alat' );
		?>
	</p>
	<?php
	buka_form( 'pikat_setujui', array( 'id' => $pengajuan->id ) );
	foreach ( $pengajuan->isi as $isi ) {
		if ( Pengajuan\habis_pakai( $isi ) ) {
			isian_beri( $isi, $orang->golongan, $stok[ (int) $isi->jenis_id ]['tersedia'] ?? 0, $lama['beri'][ (int) $isi->id ] ?? null );
		} else {
			pilihan_unit( $isi, $orang->golongan, $lama['unit'] ?? null );
		}
	}
	if ( $alat ) {
		isian_tenggat( (string) $pengajuan->tenggat_diminta, $lama['tenggat'] ?? null, __( 'Tenggat yang diminta sudah lewat. Isi tenggat baru.', 'pikat-pinjam-alat' ), (bool) $habis );
	}
	?>
		<button type="submit" class="pikat-tombol pikat-utama"><?php esc_html_e( 'Setujui', 'pikat-pinjam-alat' ); ?></button>
	<?php
	tutup_form();
}

/**
 * Hanya ditampilkan kalau ada alat. Kalau tercampur dengan habis pakai, petugas bisa saja
 * tidak memberikan alatnya, jadi browser tidak boleh memaksa isian ini.
 */
function isian_tenggat( string $tenggat, ?string $lama, string $kalau_lewat, bool $tercampur ): void {
	$lewat = $tenggat <= Waktu\sekarang();
	?>
	<div class="pikat-isi">
		<label for="pikat-tenggat"><?php esc_html_e( 'Tenggat', 'pikat-pinjam-alat' ); ?></label>
		<input type="datetime-local" id="pikat-tenggat" name="tenggat"<?php echo $tercampur ? '' : ' required'; ?> value="<?php echo esc_attr( $lama ?? ( $lewat ? '' : Waktu\untuk_form( $tenggat ) ) ); ?>">
		<?php if ( $lewat ) : ?>
		<p><?php echo esc_html( $kalau_lewat ); ?></p>
		<?php endif; ?>
		<?php if ( $tercampur ) : ?>
		<p class="pikat-redup"><?php esc_html_e( 'Untuk alatnya saja. Barang habis pakai tidak ditagih kembali.', 'pikat-pinjam-alat' ); ?></p>
		<?php endif; ?>
		<?php keterangan_zona(); ?>
	</div>
	<?php
}

/** @param string|null $lama Yang tadi diketik petugas, kalau form gagal disimpan. */
function isian_beri( object $isi, string $golongan, int $tersedia, ?string $lama ): void {
	$jenis = Jenis\ambil( (int) $isi->jenis_id );
	$boleh = $jenis && Jenis\boleh_diajukan( $jenis, $golongan );
	$batas = min( (int) $isi->jumlah_diminta, $tersedia );
	$id    = 'pikat-beri-' . (int) $isi->id;
	?>
	<div class="pikat-isi">
		<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( sprintf( '%s (%s)', $isi->nama_jenis, $isi->satuan ) ); ?></label>
		<input type="number" id="<?php echo esc_attr( $id ); ?>" name="beri[<?php echo (int) $isi->id; ?>]" min="0" max="<?php echo (int) ( $boleh ? $batas : 0 ); ?>" step="1" inputmode="numeric" required value="<?php echo esc_attr( $lama ?? (string) ( $boleh ? $batas : 0 ) ); ?>">
		<p class="pikat-redup">
			<?php
			echo esc_html(
				$boleh
					/* translators: 1: jumlah yang diminta, 2: jumlah yang tersedia, dengan satuannya. */
					? sprintf( __( 'Diminta %1$s, tersedia %2$s.', 'pikat-pinjam-alat' ), Teks\jumlah( (int) $isi->jumlah_diminta, $isi->satuan ), Teks\jumlah( $tersedia, $isi->satuan ) )
					: __( 'Barang ini tidak lagi boleh diajukan peminjam ini, jadi tidak bisa diberikan.', 'pikat-pinjam-alat' )
			);
			?>
		</p>
	</div>
	<?php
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

/**
 * @param object[] $siap  Pinjaman yang disiapkan. Tenggatnya sama, karena ditetapkan saat disetujui.
 * @param object[] $habis Isi habis pakai yang belum diambil.
 */
function tampilkan_form_ambil( int $id, array $siap, array $habis ): void {
	$lama = isian_lama( 'pikat_serahkan_siap' );
	?>
	<h2><?php esc_html_e( 'Serahkan', 'pikat-pinjam-alat' ); ?></h2>
	<?php if ( $siap ) : ?>
	<p class="pikat-redup"><?php esc_html_e( 'Cek kelengkapan tiap unit. Kurangi jumlahnya kalau ada yang tidak ikut dibawa. Unit yang tidak dicentang tetap disiapkan.', 'pikat-pinjam-alat' ); ?></p>
	<?php endif; ?>
	<?php
	buka_form( 'pikat_serahkan_siap', array( 'id' => $id ) );
	foreach ( $siap as $satu ) :
		$unit_id = (int) $satu->unit_id;
		?>
		<div class="pikat-isi">
			<label class="pikat-centang"><input type="checkbox" name="pinjaman[]" value="<?php echo (int) $satu->id; ?>" <?php checked( ! isset( $lama['pinjaman'] ) || in_array( (int) $satu->id, $lama['pinjaman'], true ) ); ?>> <strong><?php echo esc_html( $satu->nama_unit . ' ' . $satu->nomor ); ?></strong></label>
			<?php pilihan_kelengkapan( (object) array( 'id' => $unit_id, 'nomor' => $satu->nomor ), Unit\kelengkapan( $unit_id ), $lama['kelengkapan'][ $unit_id ] ?? array(), false ); ?>
		</div>
		<?php
	endforeach;
	if ( $siap ) {
		$tenggat = (string) reset( $siap )->tenggat;
		/* translators: %s: tenggat sebelumnya. */
		isian_tenggat( $tenggat, $lama['tenggat'] ?? null, sprintf( __( 'Tenggat %s sudah lewat. Isi tenggat baru.', 'pikat-pinjam-alat' ), Waktu\tampil_kalimat( $tenggat ) ), (bool) $habis );
	}
	$berisi = Stok\berisi( array_map( 'intval', array_column( $habis, 'jenis_id' ) ) );
	foreach ( $habis as $isi ) {
		isian_ambil( $isi, $berisi[ (int) $isi->jenis_id ] ?? array(), $lama['ambil'][ (int) $isi->id ] ?? array() );
	}
	if ( $habis ) :
		?>
		<p><?php esc_html_e( 'Isi 0 di semua tempat kalau barangnya belum diambil. Kalau yang diserahkan kurang dari yang disetujui, sisanya tidak lagi dijanjikan untuk orang ini.', 'pikat-pinjam-alat' ); ?></p>
	<?php endif; ?>
		<button type="submit" class="pikat-tombol pikat-utama"><?php esc_html_e( 'Serahkan', 'pikat-pinjam-alat' ); ?></button>
	<?php
	tutup_form();
}

/**
 * Satu isian untuk tiap tempat, terisi dari yang saldonya paling banyak.
 *
 * @param object[] $berisi Hasil Stok\berisi() untuk jenis ini.
 * @param string[] $lama   ID stok => yang tadi diketik petugas.
 */
function isian_ambil( object $isi, array $berisi, array $lama ): void {
	$sisa = (int) $isi->jumlah_disetujui;
	?>
	<fieldset class="pikat-pilihan">
		<legend><?php /* translators: %s: misalnya 20 meter Kabel UTP. */ echo esc_html( sprintf( __( '%s disetujui', 'pikat-pinjam-alat' ), Pengajuan\ringkas_isi( array( $isi ), 'jumlah_disetujui' ) ) ); ?></legend>
		<?php if ( ! $berisi ) : ?>
		<p><?php esc_html_e( 'Stoknya sedang habis di semua tempat. Tambah dulu di menu Stok, atau lepas pengajuannya.', 'pikat-pinjam-alat' ); ?></p>
		<?php endif; ?>
		<?php
		foreach ( $berisi as $stok ) :
			$stok_id = (int) $stok->id;
			$saran   = min( $sisa, (int) $stok->jumlah );
			$sisa   -= $saran;
			?>
		<div class="pikat-isi">
			<label for="pikat-ambil-<?php echo (int) $stok_id; ?>"><?php /* translators: 1: nama tempat, 2: saldo beserta satuannya. */ echo esc_html( sprintf( __( 'Dari %1$s, yang ada %2$s', 'pikat-pinjam-alat' ), $stok->tempat, Teks\jumlah( (int) $stok->jumlah, $isi->satuan ) ) ); ?></label>
			<input type="number" id="pikat-ambil-<?php echo (int) $stok_id; ?>" name="ambil[<?php echo (int) $isi->id; ?>][<?php echo (int) $stok_id; ?>]" min="0" max="<?php echo (int) min( $stok->jumlah, $isi->jumlah_disetujui ); ?>" step="1" inputmode="numeric" required value="<?php echo esc_attr( $lama[ $stok_id ] ?? (string) $saran ); ?>">
		</div>
		<?php endforeach; ?>
	</fieldset>
	<?php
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
