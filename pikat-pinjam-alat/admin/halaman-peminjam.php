<?php
/**
 * Halaman PIKAT > Peminjam.
 */

namespace Pikat\Admin;

use Pikat\Peminjam;
use Pikat\Status;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

function halaman_peminjam(): void {
	switch ( kata_alamat( 'tampil' ) ) {
		case 'tambah':
			tampilkan_form_peminjam( 0 );
			break;
		case 'ubah':
			tampilkan_form_peminjam( angka_alamat( 'id' ) );
			break;
		case 'lihat':
			tampilkan_peminjam( angka_alamat( 'id' ) );
			break;
		case 'arsipkan':
			tampilkan_arsip_peminjam( angka_alamat( 'id' ) );
			break;
		default:
			tampilkan_daftar_peminjam();
	}
}

function tampilkan_daftar_peminjam(): void {
	$arsip      = 'arsip' === kata_alamat( 'saring' );
	$cari       = teks_alamat( 'cari' );
	$daftar     = Peminjam\daftar( $arsip, $cari );
	$tanggungan = Peminjam\semua_tanggungan();
	?>
	<div class="wrap pikat">
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Peminjam', 'pikat-pinjam-alat' ); ?></h1>
		<a class="page-title-action" href="<?php echo esc_url( alamat( 'pikat-peminjam', array( 'tampil' => 'tambah' ) ) ); ?>"><?php esc_html_e( 'Tambah peminjam', 'pikat-pinjam-alat' ); ?></a>
		<hr class="wp-header-end">
		<?php tampilkan_pesan(); ?>

		<ul class="subsubsub">
			<li><a href="<?php echo esc_url( alamat( 'pikat-peminjam' ) ); ?>" <?php echo $arsip ? '' : 'class="current" aria-current="page"'; ?>><?php esc_html_e( 'Aktif', 'pikat-pinjam-alat' ); ?></a> |</li>
			<li><a href="<?php echo esc_url( alamat( 'pikat-peminjam', array( 'saring' => 'arsip' ) ) ); ?>" <?php echo $arsip ? 'class="current" aria-current="page"' : ''; ?>><?php esc_html_e( 'Arsip', 'pikat-pinjam-alat' ); ?></a></li>
		</ul>

		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="pikat-cari">
			<input type="hidden" name="page" value="pikat-peminjam">
			<?php if ( $arsip ) : ?>
				<input type="hidden" name="saring" value="arsip">
			<?php endif; ?>
			<label class="screen-reader-text" for="pikat-cari"><?php esc_html_e( 'Cari nama, identitas, atau kelompok', 'pikat-pinjam-alat' ); ?></label>
			<input type="search" id="pikat-cari" name="cari" value="<?php echo esc_attr( $cari ); ?>" placeholder="<?php esc_attr_e( 'Nama atau identitas', 'pikat-pinjam-alat' ); ?>">
			<button type="submit" class="button"><?php esc_html_e( 'Cari', 'pikat-pinjam-alat' ); ?></button>
		</form>

		<?php if ( ! $daftar ) : ?>
			<p class="pikat-bersih">
				<?php
				if ( '' !== $cari ) {
					esc_html_e( 'Tidak ada peminjam yang cocok dengan pencarian ini.', 'pikat-pinjam-alat' );
				} elseif ( $arsip ) {
					esc_html_e( 'Belum ada peminjam yang diarsipkan.', 'pikat-pinjam-alat' );
				} else {
					esc_html_e( 'Belum ada peminjam. Tambahkan di sini, atau langsung saat menyerahkan alat.', 'pikat-pinjam-alat' );
				}
				?>
			</p>
		<?php else : ?>
		<table class="wp-list-table widefat striped pikat-tabel pikat-bersih">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Nama', 'pikat-pinjam-alat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Identitas', 'pikat-pinjam-alat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'WhatsApp', 'pikat-pinjam-alat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Tanggungan', 'pikat-pinjam-alat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Aksi', 'pikat-pinjam-alat' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				foreach ( $daftar as $orang ) :
					$ringkas = Peminjam\ringkas_tanggungan( $tanggungan[ (int) $orang->id ] ?? array() );
					?>
				<tr>
					<td class="column-primary"><strong><a href="<?php echo esc_url( alamat( 'pikat-peminjam', array( 'tampil' => 'lihat', 'id' => $orang->id ) ) ); ?>"><?php echo esc_html( Peminjam\sebutan( $orang->nama, $orang->kelompok ) ); ?></a></strong></td>
					<td data-colname="<?php esc_attr_e( 'Identitas', 'pikat-pinjam-alat' ); ?>"><?php echo esc_html( $orang->identitas ?? '-' ); ?></td>
					<td data-colname="<?php esc_attr_e( 'WhatsApp', 'pikat-pinjam-alat' ); ?>"><?php echo esc_html( $orang->whatsapp ? '+' . $orang->whatsapp : '-' ); ?></td>
					<td data-colname="<?php esc_attr_e( 'Tanggungan', 'pikat-pinjam-alat' ); ?>"><?php echo esc_html( $ringkas ? ucfirst( $ringkas ) : __( 'Tidak ada', 'pikat-pinjam-alat' ) ); ?></td>
					<td data-colname="<?php esc_attr_e( 'Aksi', 'pikat-pinjam-alat' ); ?>">
						<div class="pikat-tombol">
							<?php
							tombol( alamat( 'pikat-peminjam', array( 'tampil' => 'lihat', 'id' => $orang->id ) ), __( 'Detail', 'pikat-pinjam-alat' ) );
							if ( ! $arsip ) {
								tombol( alamat( 'pikat-peminjam', array( 'tampil' => 'ubah', 'id' => $orang->id ) ), __( 'Ubah', 'pikat-pinjam-alat' ) );
							}
							?>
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

function peminjam_atau_pesan( int $id ): ?object {
	$orang = Peminjam\ambil( $id );
	if ( ! $orang ) {
		tampilkan_tidak_ditemukan( __( 'Peminjam tidak ditemukan.', 'pikat-pinjam-alat' ), alamat( 'pikat-peminjam' ) );
	}
	return $orang;
}

function kalimat_tanggungan( object $orang, array $tanggungan ): string {
	$ringkas = Peminjam\ringkas_tanggungan( $tanggungan );
	return $ringkas
		? $orang->nama . ' ' . $ringkas . '.'
		/* translators: %s: nama peminjam. */
		: sprintf( __( '%s tidak punya tanggungan.', 'pikat-pinjam-alat' ), $orang->nama );
}

function tampilkan_peminjam( int $id ): void {
	$orang = peminjam_atau_pesan( $id );
	if ( ! $orang ) {
		return;
	}
	$tanggungan = Peminjam\tanggungan( $id );
	$riwayat    = Peminjam\riwayat( $id );
	?>
	<div class="wrap pikat">
		<h1><?php echo esc_html( Peminjam\sebutan( $orang->nama, $orang->kelompok ) ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<p><a href="<?php echo esc_url( alamat( 'pikat-peminjam' ) ); ?>"><?php esc_html_e( 'Kembali ke daftar peminjam', 'pikat-pinjam-alat' ); ?></a></p>

		<table class="form-table pikat-rincian">
			<?php
			if ( $orang->diarsipkan_pada ) {
				baris_rincian( __( 'Diarsipkan', 'pikat-pinjam-alat' ), Waktu\tampil( $orang->diarsipkan_pada ) );
			}
			baris_rincian( __( 'Identitas', 'pikat-pinjam-alat' ), $orang->identitas );
			baris_rincian( __( 'Kelompok', 'pikat-pinjam-alat' ), $orang->kelompok );
			baris_rincian( __( 'WhatsApp', 'pikat-pinjam-alat' ), $orang->whatsapp ? '+' . $orang->whatsapp : null );
			baris_rincian( __( 'Email', 'pikat-pinjam-alat' ), $orang->email );
			baris_rincian( __( 'Catatan', 'pikat-pinjam-alat' ), $orang->catatan );
			baris_rincian( __( 'Tanggungan', 'pikat-pinjam-alat' ), kalimat_tanggungan( $orang, $tanggungan ) );
			?>
		</table>

		<?php if ( null === $orang->diarsipkan_pada ) : ?>
		<div class="pikat-tombol">
			<?php
			tombol( alamat( 'pikat-peminjam', array( 'tampil' => 'ubah', 'id' => $id ) ), __( 'Ubah data', 'pikat-pinjam-alat' ) );
			if ( ! $tanggungan ) {
				tombol( alamat( 'pikat-peminjam', array( 'tampil' => 'arsipkan', 'id' => $id ) ), __( 'Arsipkan', 'pikat-pinjam-alat' ) );
			}
			?>
		</div>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Riwayat pinjaman', 'pikat-pinjam-alat' ); ?></h2>
		<?php if ( ! $riwayat ) : ?>
			<p><?php esc_html_e( 'Belum pernah meminjam.', 'pikat-pinjam-alat' ); ?></p>
		<?php else : ?>
		<table class="wp-list-table widefat striped pikat-tabel">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Unit', 'pikat-pinjam-alat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Diserahkan', 'pikat-pinjam-alat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Tenggat', 'pikat-pinjam-alat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'pikat-pinjam-alat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Ketepatan', 'pikat-pinjam-alat' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $riwayat as $pinjaman ) : ?>
				<tr>
					<td class="column-primary"><strong><a href="<?php echo esc_url( alamat( 'pikat', array( 'tampil' => 'detail', 'id' => $pinjaman->id ) ) ); ?>"><?php echo esc_html( $pinjaman->nomor ); ?></a></strong></td>
					<td data-colname="<?php esc_attr_e( 'Diserahkan', 'pikat-pinjam-alat' ); ?>"><?php echo esc_html( Waktu\tampil( $pinjaman->diserahkan_pada ) ); ?></td>
					<td data-colname="<?php esc_attr_e( 'Tenggat', 'pikat-pinjam-alat' ); ?>"><?php echo esc_html( Waktu\tampil( $pinjaman->tenggat ) ); ?></td>
					<td data-colname="<?php esc_attr_e( 'Status', 'pikat-pinjam-alat' ); ?>"><?php label_status( Status\hitung_pinjaman( $pinjaman ) ); ?></td>
					<td data-colname="<?php esc_attr_e( 'Ketepatan', 'pikat-pinjam-alat' ); ?>"><?php echo esc_html( ketepatan( $pinjaman ) ); ?></td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php endif; ?>
	</div>
	<?php
}

/** Dinilai dari waktu diterima (A-17). Yang belum kembali baru bisa dinilai kalau tenggatnya lewat. */
function ketepatan( object $pinjaman ): string {
	if ( 'dibatalkan' === $pinjaman->status ) {
		return '-';
	}
	if ( Status\terlambat( $pinjaman->tenggat, $pinjaman->diterima_pada ) ) {
		return __( 'Terlambat', 'pikat-pinjam-alat' );
	}
	return $pinjaman->diterima_pada ? __( 'Tepat waktu', 'pikat-pinjam-alat' ) : '-';
}

/** Halaman tersendiri, karena arsip tidak punya tombol untuk mengembalikannya. */
function tampilkan_arsip_peminjam( int $id ): void {
	$orang = peminjam_atau_pesan( $id );
	if ( ! $orang ) {
		return;
	}
	?>
	<div class="wrap pikat">
		<h1><?php /* translators: %s: nama peminjam. */ echo esc_html( sprintf( __( 'Arsipkan %s?', 'pikat-pinjam-alat' ), Peminjam\sebutan( $orang->nama, $orang->kelompok ) ) ); ?></h1>
		<p><?php esc_html_e( 'Orang ini tidak bisa dipilih saat menyerahkan alat, datanya tidak bisa diubah, dan identitasnya tidak bisa dipakai peminjam lain. Riwayat pinjamannya tetap ada di Arsip.', 'pikat-pinjam-alat' ); ?></p>
		<?php buka_form( 'pikat_arsipkan_peminjam', array( 'id' => $id ) ); ?>
			<div class="pikat-tombol">
				<button type="submit" class="button pikat-bahaya"><?php esc_html_e( 'Ya, arsipkan', 'pikat-pinjam-alat' ); ?></button>
				<?php tombol( alamat( 'pikat-peminjam', array( 'tampil' => 'lihat', 'id' => $id ) ), __( 'Tidak jadi', 'pikat-pinjam-alat' ) ); ?>
			</div>
		<?php tutup_form(); ?>
	</div>
	<?php
}

/** @param int $id 0 untuk peminjam baru. */
function tampilkan_form_peminjam( int $id ): void {
	$orang = $id ? peminjam_atau_pesan( $id ) : null;
	if ( $id && ! $orang ) {
		return;
	}
	$lama  = isian_lama( 'pikat_simpan_peminjam' );
	$isian = $lama['peminjam'] ?? ( $orang ? array_map( 'strval', (array) $orang ) : array() );
	?>
	<div class="wrap pikat">
		<h1><?php echo $id ? esc_html__( 'Ubah peminjam', 'pikat-pinjam-alat' ) : esc_html__( 'Tambah peminjam', 'pikat-pinjam-alat' ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<?php if ( $id ) : ?>
			<p><?php esc_html_e( 'Nama dan identitas di pinjaman lama tidak ikut berubah.', 'pikat-pinjam-alat' ); ?></p>
		<?php endif; ?>
		<?php buka_form( 'pikat_simpan_peminjam', array( 'id' => $id ) ); ?>
			<table class="form-table" role="presentation">
				<?php foreach ( isian_data_peminjam() as $kunci => $satu ) : ?>
				<tr>
					<th scope="row"><label for="pikat-peminjam-<?php echo esc_attr( $kunci ); ?>"><?php echo esc_html( $satu['label'] ); ?></label></th>
					<td>
						<?php
						kotak_peminjam( $kunci, $satu, $isian, 'nama' === $kunci );
						if ( 'nama' === $kunci && $lama ) {
							pilihan_nama_kembar( $isian['nama'], $id, false );
						}
						?>
					</td>
				</tr>
				<?php endforeach; ?>
				<tr>
					<th scope="row"><label for="pikat-catatan"><?php esc_html_e( 'Catatan', 'pikat-pinjam-alat' ); ?></label></th>
					<td><textarea class="large-text" id="pikat-catatan" name="peminjam[catatan]" rows="3" maxlength="5000"><?php echo esc_textarea( $isian['catatan'] ?? '' ); ?></textarea></td>
				</tr>
			</table>
			<p class="submit">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Simpan peminjam', 'pikat-pinjam-alat' ); ?></button>
				<a class="button" href="<?php echo esc_url( alamat( 'pikat-peminjam' ) ); ?>"><?php esc_html_e( 'Batal', 'pikat-pinjam-alat' ); ?></a>
			</p>
		<?php tutup_form(); ?>
	</div>
	<?php
}

/** Dipakai form Peminjam dan Serahkan, supaya isiannya selalu sama. */
function isian_data_peminjam(): array {
	return array(
		'nama'      => array( 'label' => __( 'Nama', 'pikat-pinjam-alat' ), 'jenis' => 'text', 'maks' => 191, 'bantuan' => '' ),
		'identitas' => array( 'label' => __( 'Identitas (opsional)', 'pikat-pinjam-alat' ), 'jenis' => 'text', 'maks' => 100, 'bantuan' => __( 'Misalnya NIM. Tidak boleh sama dengan orang lain.', 'pikat-pinjam-alat' ) ),
		'kelompok'  => array( 'label' => __( 'Kelompok (opsional)', 'pikat-pinjam-alat' ), 'jenis' => 'text', 'maks' => 100, 'bantuan' => __( 'Kelas, prodi, atau divisi.', 'pikat-pinjam-alat' ) ),
		'whatsapp'  => array( 'label' => __( 'Nomor WhatsApp (opsional)', 'pikat-pinjam-alat' ), 'jenis' => 'tel', 'maks' => 30, 'bantuan' => __( 'Misalnya 0812 3456 7890.', 'pikat-pinjam-alat' ) ),
		'email'     => array( 'label' => __( 'Email (opsional)', 'pikat-pinjam-alat' ), 'jenis' => 'email', 'maks' => 191, 'bantuan' => '' ),
	);
}

function kotak_peminjam( string $kunci, array $satu, array $isian, bool $wajib ): void {
	printf(
		'<input type="%1$s" class="regular-text" id="pikat-peminjam-%2$s" name="peminjam[%2$s]" maxlength="%3$d" autocomplete="off" value="%4$s"%5$s>',
		esc_attr( $satu['jenis'] ),
		esc_attr( $kunci ),
		(int) $satu['maks'],
		esc_attr( $isian[ $kunci ] ?? '' ),
		$wajib ? ' required' : ''
	);
	if ( $satu['bantuan'] ) {
		printf( '<p class="description">%s</p>', esc_html( $satu['bantuan'] ) );
	}
}

/**
 * Muncul setelah nama yang diketik ternyata sudah ada (O-3).
 *
 * @param bool $bisa_pakai Di Serahkan, orang yang sudah ada bisa langsung dipakai.
 */
function pilihan_nama_kembar( string $nama, int $kecuali, bool $bisa_pakai ): void {
	$kembar = '' === $nama ? array() : Peminjam\bernama( $nama, $kecuali );
	if ( ! $kembar ) {
		return;
	}
	?>
	<fieldset class="pikat-kembar">
		<legend><?php esc_html_e( 'Nama ini sudah ada', 'pikat-pinjam-alat' ); ?></legend>
		<input type="hidden" name="nama_dikonfirmasi" value="<?php echo esc_attr( $nama ); ?>">
		<?php foreach ( $kembar as $orang ) : ?>
			<?php if ( $bisa_pakai ) : ?>
			<label><input type="radio" name="nama_sama" value="<?php echo (int) $orang->id; ?>"> <?php /* translators: %s: nama peminjam. */ echo esc_html( sprintf( __( 'Pakai %s', 'pikat-pinjam-alat' ), teks_pilihan_peminjam( $orang, array() ) ) ); ?></label>
			<?php else : ?>
			<a href="<?php echo esc_url( alamat( 'pikat-peminjam', array( 'tampil' => 'lihat', 'id' => $orang->id ) ) ); ?>"><?php /* translators: %s: nama peminjam. */ echo esc_html( sprintf( __( 'Lihat %s', 'pikat-pinjam-alat' ), teks_pilihan_peminjam( $orang, array() ) ) ); ?></a>
			<?php endif; ?>
		<?php endforeach; ?>
		<label><input type="<?php echo $bisa_pakai ? 'radio' : 'checkbox'; ?>" name="nama_sama" value="baru"> <?php esc_html_e( 'Simpan sebagai orang lain', 'pikat-pinjam-alat' ); ?></label>
	</fieldset>
	<?php
}

/** Misalnya "Andi (TI-1A), NIM-001 - sedang membawa 2 unit, 1 terlambat". */
function teks_pilihan_peminjam( object $orang, array $tanggungan ): string {
	$teks    = Peminjam\sebutan( $orang->nama, $orang->kelompok ) . ( $orang->identitas ? ', ' . $orang->identitas : '' );
	$ringkas = Peminjam\ringkas_tanggungan( $tanggungan );
	return $ringkas ? $teks . ' - ' . $ringkas : $teks;
}

/** Tanggungannya ikut ditulis di pilihannya, supaya tetap terlihat tanpa JavaScript (O-9). */
function pilihan_peminjam( array $daftar, int $terpilih ): void {
	$tanggungan = Peminjam\semua_tanggungan();
	echo '<select name="peminjam_id" id="pikat-peminjam_id">';
	printf( '<option value="">%s</option>', esc_html__( 'Pilih peminjam', 'pikat-pinjam-alat' ) );
	foreach ( $daftar as $orang ) {
		$milik = $tanggungan[ (int) $orang->id ] ?? array();
		printf(
			'<option value="%d" data-tanggungan="%s" %s>%s</option>',
			(int) $orang->id,
			esc_attr( $milik ? kalimat_tanggungan( $orang, $milik ) : '' ),
			selected( (int) $orang->id, $terpilih, false ),
			esc_html( teks_pilihan_peminjam( $orang, $milik ) )
		);
	}
	echo '</select>';
}
