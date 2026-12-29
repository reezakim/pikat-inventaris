<?php
/**
 * Halaman PIKAT > Pinjaman, halaman utama petugas.
 */

namespace Pikat\Admin;

use Pikat\Peminjam;
use Pikat\Penerimaan;
use Pikat\Pinjaman;
use Pikat\Status;
use Pikat\Tempat;
use Pikat\TindakLanjut;
use Pikat\Unit;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

/** Status yang peminjamnya perlu dihubungi. */
const PERLU_DIHUBUNGI = array( 'terlambat', 'hilang' );

function halaman_pinjaman(): void {
	switch ( kata_alamat( 'tampil' ) ) {
		case 'serahkan':
			tampilkan_form_serahkan();
			break;
		case 'detail':
			tampilkan_detail_pinjaman( angka_alamat( 'id' ) );
			break;
		case 'terima':
			tampilkan_form_terima( angka_alamat( 'id' ) );
			break;
		case 'periksa':
			tampilkan_periksa( angka_alamat( 'id' ) );
			break;
		case 'tindak-lanjut':
			tampilkan_tindak_lanjut( angka_alamat( 'id' ) );
			break;
		case 'hilang':
			tampilkan_form_hilang( angka_alamat( 'id' ) );
			break;
		case 'tutup':
			tampilkan_form_tutup( angka_alamat( 'id' ) );
			break;
		default:
			tampilkan_daftar_pinjaman();
	}
}

/** Jawaban untuk "siapa membawa apa". */
function tampilkan_daftar_pinjaman(): void {
	$semua     = Pinjaman\yang_diurus();
	$hitungan  = Pinjaman\hitungan( $semua );
	$saring    = kata_alamat( 'saring' );
	$saring    = isset( $hitungan[ $saring ] ) ? $saring : '';
	$cari      = teks_alamat( 'cari' );
	$daftar    = Pinjaman\saring( $semua, $saring, $cari );
	$dihubungi = array_filter( $daftar, static fn( $u ) => in_array( $u->kode, PERLU_DIHUBUNGI, true ) );
	$kontak    = TindakLanjut\terakhir( array_map( 'intval', array_column( $dihubungi, 'pinjaman_id' ) ) );
	?>
	<div class="wrap pikat">
		<h1 class="wp-heading-inline"><?php esc_html_e( 'PIKAT', 'pikat-pinjam-alat' ); ?></h1>
		<a class="page-title-action" href="<?php echo esc_url( alamat( 'pikat', array( 'tampil' => 'serahkan' ) ) ); ?>"><?php esc_html_e( 'Serahkan alat', 'pikat-pinjam-alat' ); ?></a>
		<hr class="wp-header-end">
		<?php tampilkan_pesan(); ?>

		<?php if ( ! $semua ) : ?>
			<p><?php esc_html_e( 'Tidak ada alat yang sedang dipinjam atau perlu diurus. Tekan Serahkan alat untuk mencatat pinjaman.', 'pikat-pinjam-alat' ); ?></p>
	</div>
			<?php
			return;
		endif;
		?>

		<ul class="subsubsub">
			<li><a href="<?php echo esc_url( alamat( 'pikat' ) ); ?>" <?php echo '' === $saring ? 'class="current" aria-current="page"' : ''; ?>><?php esc_html_e( 'Semua', 'pikat-pinjam-alat' ); ?> <span class="count">(<?php echo count( $semua ); ?>)</span></a></li>
			<?php foreach ( $hitungan as $kode => $jumlah ) : ?>
			<li>| <a href="<?php echo esc_url( alamat( 'pikat', array( 'saring' => $kode ) ) ); ?>" <?php echo $kode === $saring ? 'class="current" aria-current="page"' : ''; ?>><?php echo esc_html( Status\nama( $kode ) ); ?> <span class="count">(<?php echo (int) $jumlah; ?>)</span></a></li>
			<?php endforeach; ?>
		</ul>

		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="pikat-cari">
			<input type="hidden" name="page" value="pikat">
			<?php if ( $saring ) : ?>
				<input type="hidden" name="saring" value="<?php echo esc_attr( $saring ); ?>">
			<?php endif; ?>
			<label class="screen-reader-text" for="pikat-cari"><?php esc_html_e( 'Cari unit atau peminjam', 'pikat-pinjam-alat' ); ?></label>
			<input type="search" id="pikat-cari" name="cari" value="<?php echo esc_attr( $cari ); ?>" placeholder="<?php esc_attr_e( 'Unit atau peminjam', 'pikat-pinjam-alat' ); ?>">
			<button type="submit" class="button"><?php esc_html_e( 'Cari', 'pikat-pinjam-alat' ); ?></button>
		</form>

		<?php if ( ! $daftar ) : ?>
			<p class="pikat-bersih"><?php esc_html_e( 'Tidak ada yang cocok dengan pencarian atau saringan ini.', 'pikat-pinjam-alat' ); ?> <a href="<?php echo esc_url( alamat( 'pikat' ) ); ?>"><?php esc_html_e( 'Tampilkan semua', 'pikat-pinjam-alat' ); ?></a></p>
		<?php else : ?>
		<table class="wp-list-table widefat striped pikat-tabel pikat-bersih">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Unit', 'pikat-pinjam-alat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Peminjam', 'pikat-pinjam-alat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Tenggat', 'pikat-pinjam-alat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'pikat-pinjam-alat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Aksi', 'pikat-pinjam-alat' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $daftar as $unit ) : ?>
				<tr>
					<td class="column-primary">
						<strong><?php echo esc_html( $unit->nomor ); ?></strong><br><?php echo esc_html( $unit->nama ); ?>
					</td>
					<td data-colname="<?php esc_attr_e( 'Peminjam', 'pikat-pinjam-alat' ); ?>">
						<?php
						echo esc_html( null === $unit->pinjaman_id ? '-' : Peminjam\sebutan( $unit->peminjam_nama, $unit->peminjam_kelompok ) );
						if ( in_array( $unit->kode, PERLU_DIHUBUNGI, true ) ) {
							echo '<br><span class="description">' . esc_html( kalimat_kontak( $kontak[ (int) $unit->pinjaman_id ] ?? null ) ) . '</span>';
						}
						?>
					</td>
					<?php // Setelah alat diterima, tenggatnya sudah tidak perlu dikejar. ?>
					<td data-colname="<?php esc_attr_e( 'Tenggat', 'pikat-pinjam-alat' ); ?>"><?php echo esc_html( in_array( $unit->status_pinjaman, Penerimaan\BISA_DITERIMA, true ) ? Waktu\tampil( $unit->tenggat ) : '-' ); ?></td>
					<td data-colname="<?php esc_attr_e( 'Status', 'pikat-pinjam-alat' ); ?>">
						<?php
						label_status( $unit->kode );
						echo esc_html( 'terlambat' === $unit->kode ? ' ' . Waktu\lama_sejak( $unit->tenggat ) : '' );
						?>
					</td>
					<td data-colname="<?php esc_attr_e( 'Aksi', 'pikat-pinjam-alat' ); ?>"><div class="pikat-tombol"><?php tombol_aksi( $unit ); ?></div></td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php endif; ?>
	</div>
	<?php
}

function tombol_aksi( object $unit ): void {
	if ( null === $unit->pinjaman_id ) {
		form_sudah_pulang( $unit, 'pikat' );
		tombol( alamat( 'pikat-unit', array( 'tampil' => 'lihat', 'id' => $unit->id ) ), __( 'Lihat unit', 'pikat-pinjam-alat' ) );
		return;
	}
	tombol_lanjut( (int) $unit->pinjaman_id, $unit->status_pinjaman );
	if ( in_array( $unit->kode, PERLU_DIHUBUNGI, true ) ) {
		tombol( alamat( 'pikat', array( 'tampil' => 'tindak-lanjut', 'id' => $unit->pinjaman_id ) ), __( 'Tindak lanjut', 'pikat-pinjam-alat' ) );
	}
	tombol( alamat( 'pikat', array( 'tampil' => 'detail', 'id' => $unit->pinjaman_id ) ), __( 'Detail', 'pikat-pinjam-alat' ) );
}

/** Langkah berikutnya menurut status pinjaman. Yang sudah selesai tidak punya langkah lagi. */
function tombol_lanjut( int $id, string $status ): void {
	if ( in_array( $status, Penerimaan\BISA_DITERIMA, true ) ) {
		tombol( alamat( 'pikat', array( 'tampil' => 'terima', 'id' => $id ) ), __( 'Terima', 'pikat-pinjam-alat' ), true );
	} elseif ( 'diterima' === $status ) {
		tombol( alamat( 'pikat', array( 'tampil' => 'periksa', 'id' => $id ) ), __( 'Periksa', 'pikat-pinjam-alat' ), true );
	}
}

/** @param string $kembali Halaman yang dibuka setelahnya: pikat atau pikat-unit. */
function form_sudah_pulang( object $unit, string $kembali ): void {
	buka_form( 'pikat_sudah_pulang', array( 'id' => $unit->id, 'kembali' => $kembali ) );
	printf( '<button type="submit" class="button button-primary">%s</button>', esc_html__( 'Sudah pulang', 'pikat-pinjam-alat' ) );
	tutup_form();
}

function tampilkan_form_serahkan(): void {
	$tersedia    = array_filter( Unit\daftar(), static fn( $u ) => 'tersedia' === Status\hitung( $u ) );
	$kelengkapan = Unit\semua_kelengkapan();
	$lama        = isian_lama( 'pikat_serahkan' );
	$peminjam    = Peminjam\daftar();
	$orang_baru  = $lama['peminjam'] ?? array();
	$terpilih    = (int) ( $lama['unit_id'] ?? 0 );
	?>
	<div class="wrap pikat">
		<h1><?php esc_html_e( 'Serahkan alat', 'pikat-pinjam-alat' ); ?></h1>
		<?php tampilkan_pesan(); ?>

		<?php if ( ! $tersedia ) : ?>
			<p><?php esc_html_e( 'Belum ada unit yang tersedia. Tambahkan unit, atau selesaikan dulu pinjaman yang berjalan.', 'pikat-pinjam-alat' ); ?></p>
			<div class="pikat-tombol">
				<?php
				tombol( alamat( 'pikat-unit' ), __( 'Buka daftar barang', 'pikat-pinjam-alat' ) );
				tombol( alamat( 'pikat' ), __( 'Kembali ke pinjaman', 'pikat-pinjam-alat' ) );
				?>
			</div>
	</div>
			<?php
			return;
		endif;

		buka_form( 'pikat_serahkan' );
		?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="pikat-unit_id"><?php esc_html_e( 'Unit', 'pikat-pinjam-alat' ); ?></label></th>
					<td>
						<select name="unit_id" id="pikat-unit_id" required>
							<option value=""><?php esc_html_e( 'Pilih unit', 'pikat-pinjam-alat' ); ?></option>
							<?php foreach ( $tersedia as $unit ) : ?>
							<option value="<?php echo (int) $unit->id; ?>" <?php selected( (int) $unit->id, $terpilih ); ?>><?php echo esc_html( $unit->nomor . ' - ' . $unit->nama ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Hanya unit yang Tersedia yang muncul di sini.', 'pikat-pinjam-alat' ); ?></p>
					</td>
				</tr>
				<?php if ( $peminjam ) : ?>
				<tr>
					<th scope="row"><label for="pikat-peminjam_id"><?php esc_html_e( 'Peminjam', 'pikat-pinjam-alat' ); ?></label></th>
					<td>
						<?php // Kotak cari dan tombolnya butuh JavaScript, jadi baru ditampilkan oleh serahkan.js. ?>
						<input type="search" class="regular-text" id="pikat-saring-peminjam" hidden autocomplete="off" placeholder="<?php esc_attr_e( 'Cari nama atau identitas', 'pikat-pinjam-alat' ); ?>" aria-label="<?php esc_attr_e( 'Cari nama atau identitas', 'pikat-pinjam-alat' ); ?>">
						<?php pilihan_peminjam( $peminjam, (int) ( $lama['peminjam_id'] ?? 0 ) ); ?>
						<button type="button" class="button" id="pikat-tombol-baru" hidden data-pilih="<?php esc_attr_e( 'Pilih yang sudah ada', 'pikat-pinjam-alat' ); ?>"><?php esc_html_e( '+ Peminjam baru', 'pikat-pinjam-alat' ); ?></button>
						<p id="pikat-tanggungan" role="status"></p>
						<p class="description" id="pikat-petunjuk-peminjam"><?php esc_html_e( 'Kalau orangnya belum ada di daftar, biarkan kosong dan isi Peminjam baru di bawah.', 'pikat-pinjam-alat' ); ?></p>
					</td>
				</tr>
				<?php endif; ?>
				<tr id="pikat-peminjam-baru" data-buka="<?php echo ( $orang_baru['nama'] ?? '' ) !== '' ? '1' : ''; ?>">
					<th scope="row"><?php echo $peminjam ? esc_html__( 'Peminjam baru', 'pikat-pinjam-alat' ) : esc_html__( 'Peminjam', 'pikat-pinjam-alat' ); ?></th>
					<td>
						<fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Peminjam baru', 'pikat-pinjam-alat' ); ?></legend>
							<?php foreach ( isian_data_peminjam() as $kunci => $satu ) : ?>
							<div class="pikat-isian">
								<label for="pikat-peminjam-<?php echo esc_attr( $kunci ); ?>"><?php echo esc_html( $satu['label'] ); ?></label>
								<?php
								// Wajib hanya kalau tidak ada pilihan lain. Selebihnya diatur serahkan.js dan diperiksa server.
								kotak_peminjam( $kunci, $satu, $orang_baru, 'nama' === $kunci && ! $peminjam );
								if ( 'nama' === $kunci ) {
									pilihan_nama_kembar( $orang_baru['nama'] ?? '', 0, true );
								}
								?>
							</div>
							<?php endforeach; ?>
						</fieldset>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="pikat-keperluan"><?php esc_html_e( 'Keperluan (opsional)', 'pikat-pinjam-alat' ); ?></label></th>
					<td><input type="text" class="regular-text" id="pikat-keperluan" name="keperluan" maxlength="255" value="<?php echo esc_attr( $lama['keperluan'] ?? '' ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="pikat-tenggat"><?php esc_html_e( 'Tenggat', 'pikat-pinjam-alat' ); ?></label></th>
					<td>
						<input type="datetime-local" id="pikat-tenggat" name="tenggat" required value="<?php echo esc_attr( $lama['tenggat'] ?? '' ); ?>">
						<?php keterangan_zona(); ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Kelengkapan yang dibawa', 'pikat-pinjam-alat' ); ?></th>
					<td>
						<p id="pikat-pilih-dulu" hidden><?php esc_html_e( 'Pilih unit dulu untuk melihat kelengkapannya.', 'pikat-pinjam-alat' ); ?></p>
						<?php
						// Tanpa JavaScript semua unit tampil berjudul. Yang dipakai tetap hanya milik unit terpilih.
						foreach ( $tersedia as $unit ) {
							pilihan_kelengkapan( $unit, $kelengkapan[ (int) $unit->id ] ?? array(), (int) $unit->id === $terpilih ? $lama['kelengkapan'] : array() );
						}
						?>
						<p class="description"><?php esc_html_e( 'Kurangi jumlahnya, atau isi 0, kalau ada yang tidak ikut dibawa. Hanya yang dibawa yang ditagih.', 'pikat-pinjam-alat' ); ?></p>
					</td>
				</tr>
			</table>
			<p class="submit">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Serahkan', 'pikat-pinjam-alat' ); ?></button>
				<a class="button" href="<?php echo esc_url( alamat( 'pikat' ) ); ?>"><?php esc_html_e( 'Batal', 'pikat-pinjam-alat' ); ?></a>
			</p>
		<?php tutup_form(); ?>
	</div>
	<?php
}

/** @param array $lama Jumlah yang tadi diisi petugas, kalau form gagal disimpan. */
function pilihan_kelengkapan( object $unit, array $daftar, array $lama ): void {
	?>
	<fieldset class="pikat-kelengkapan" data-unit="<?php echo (int) $unit->id; ?>">
		<legend><?php echo esc_html( $unit->nomor ); ?></legend>
		<?php if ( ! $daftar ) : ?>
			<p><?php esc_html_e( 'Unit ini tanpa kelengkapan.', 'pikat-pinjam-alat' ); ?></p>
		<?php endif; ?>
		<?php foreach ( $daftar as $barang ) : ?>
		<label class="pikat-baris">
			<input type="number" class="small-text" required min="0" max="<?php echo (int) $barang->jumlah; ?>"
				name="kelengkapan[<?php echo (int) $unit->id; ?>][<?php echo (int) $barang->id; ?>]"
				value="<?php echo (int) ( $lama[ (int) $barang->id ] ?? $barang->jumlah ); ?>">
			<span><?php /* translators: 1: nama kelengkapan, 2: jumlah milik unit. */ echo esc_html( sprintf( __( '%1$s dari %2$d', 'pikat-pinjam-alat' ), $barang->nama, $barang->jumlah ) ); ?></span>
		</label>
		<?php endforeach; ?>
	</fieldset>
	<?php
}

function tampilkan_detail_pinjaman( int $id ): void {
	$pinjaman = Pinjaman\ambil( $id );
	if ( ! $pinjaman ) {
		tampilkan_tidak_ditemukan( __( 'Pinjaman tidak ditemukan.', 'pikat-pinjam-alat' ), alamat( 'pikat' ) );
		return;
	}
	$barang = Pinjaman\kelengkapan( $id );
	$orang  = $pinjaman->peminjam_id ? Peminjam\ambil( (int) $pinjaman->peminjam_id ) : null;
	?>
	<div class="wrap pikat">
		<h1><?php /* translators: %s: nomor unit. */ echo esc_html( sprintf( __( 'Pinjaman %s', 'pikat-pinjam-alat' ), $pinjaman->nomor ) ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<p><a href="<?php echo esc_url( alamat( 'pikat' ) ); ?>"><?php esc_html_e( 'Kembali ke daftar pinjaman', 'pikat-pinjam-alat' ); ?></a></p>

		<table class="form-table pikat-rincian">
			<?php
			baris_rincian( __( 'Status', 'pikat-pinjam-alat' ), static fn() => label_status( Status\hitung_pinjaman( $pinjaman ) ) );
			baris_rincian( __( 'Unit', 'pikat-pinjam-alat' ), $pinjaman->nomor . ' - ' . $pinjaman->nama_unit );
			// Nama yang tersalin saat diserahkan, walaupun data orangnya sudah diubah (O-4).
			baris_rincian( __( 'Peminjam', 'pikat-pinjam-alat' ), $pinjaman->peminjam_nama );
			baris_rincian( __( 'Identitas', 'pikat-pinjam-alat' ), $pinjaman->peminjam_identitas );
			if ( $orang ) {
				baris_rincian(
					__( 'Data peminjam', 'pikat-pinjam-alat' ),
					static fn() => printf( '<a href="%s">%s</a>', esc_url( alamat( 'pikat-peminjam', array( 'tampil' => 'lihat', 'id' => $orang->id ) ) ), esc_html( Peminjam\sebutan( $orang->nama, $orang->kelompok ) ) )
				);
			}
			baris_rincian( __( 'Keperluan', 'pikat-pinjam-alat' ), $pinjaman->keperluan );
			baris_rincian( __( 'Diserahkan', 'pikat-pinjam-alat' ), oleh( $pinjaman->diserahkan_pada, $pinjaman->diserahkan_oleh ) );
			baris_rincian( __( 'Tenggat', 'pikat-pinjam-alat' ), Waktu\tampil( $pinjaman->tenggat ) );
			if ( $pinjaman->hilang_pada ) {
				// Tetap tampil setelah unitnya ditemukan (A-28).
				baris_rincian( __( 'Dinyatakan hilang', 'pikat-pinjam-alat' ), oleh( $pinjaman->hilang_pada, $pinjaman->hilang_oleh ) );
				baris_rincian( __( 'Alasan hilang', 'pikat-pinjam-alat' ), $pinjaman->hilang_alasan );
			}
			if ( $pinjaman->diterima_pada ) {
				baris_rincian( __( 'Diterima', 'pikat-pinjam-alat' ), oleh( $pinjaman->diterima_pada, $pinjaman->diterima_oleh ) );
				baris_rincian( __( 'Diterima di', 'pikat-pinjam-alat' ), Tempat\ambil( (int) $pinjaman->diterima_di )->nama ?? null );
				// Dinilai dari waktu diterima, bukan waktu diperiksa (A-17).
				baris_rincian( __( 'Ketepatan', 'pikat-pinjam-alat' ), Status\terlambat( $pinjaman->tenggat, $pinjaman->diterima_pada ) ? __( 'Terlambat', 'pikat-pinjam-alat' ) : __( 'Tepat waktu', 'pikat-pinjam-alat' ) );
			}
			if ( $pinjaman->diperiksa_pada ) {
				baris_rincian( __( 'Diperiksa', 'pikat-pinjam-alat' ), oleh( $pinjaman->diperiksa_pada, $pinjaman->diperiksa_oleh ) );
				baris_rincian( __( 'Hasil periksa', 'pikat-pinjam-alat' ), 'layak' === $pinjaman->hasil_periksa ? __( 'Layak', 'pikat-pinjam-alat' ) : __( 'Rusak', 'pikat-pinjam-alat' ) );
			}
			baris_rincian( 'dibatalkan' === $pinjaman->status ? __( 'Alasan batal', 'pikat-pinjam-alat' ) : __( 'Catatan', 'pikat-pinjam-alat' ), $pinjaman->catatan );
			?>
		</table>
		<div class="pikat-tombol"><?php tombol_lanjut( $id, $pinjaman->status ); ?></div>

		<h2><?php esc_html_e( 'Kelengkapan yang dibawa', 'pikat-pinjam-alat' ); ?></h2>
		<?php if ( ! $barang ) : ?>
			<p><?php esc_html_e( 'Tidak ada kelengkapan yang dibawa.', 'pikat-pinjam-alat' ); ?></p>
		<?php else : ?>
		<ul class="ul-disc">
			<?php foreach ( $barang as $satu ) : ?>
			<li>
				<?php
				// Pinjaman yang dibatalkan tidak pernah diterima, jadi keadaan barangnya tidak berarti.
				$keadaan = 'dibatalkan' === $pinjaman->status ? '' : ': ' . keadaan_barang( $satu );
				echo esc_html( sprintf( '%s (%d)%s', $satu->nama, $satu->jumlah_diserahkan, $keadaan ) );
				if ( $satu->catatan ) {
					echo '<br><span class="description">' . nl2br( esc_html( $satu->catatan ) ) . '</span>';
				}
				?>
			</li>
			<?php endforeach; ?>
		</ul>
		<?php endif; ?>

		<?php
		if ( in_array( $pinjaman->status, TindakLanjut\BISA_DITINDAKLANJUTI, true ) ) {
			echo '<h2>' . esc_html__( 'Tindak lanjut', 'pikat-pinjam-alat' ) . '</h2>';
			tampilkan_riwayat_tindak_lanjut( $id );
			echo '<p>';
			tombol( alamat( 'pikat', array( 'tampil' => 'tindak-lanjut', 'id' => $id ) ), __( 'Tindak lanjut', 'pikat-pinjam-alat' ) );
			echo '</p>';
		}
		if ( ! $orang ) {
			tampilkan_form_hubungkan( $id );
		}
		if ( 'dipinjam' === $pinjaman->status ) {
			tampilkan_form_tenggat( $pinjaman );
			?>
			<h2><?php esc_html_e( 'Unit tidak kembali', 'pikat-pinjam-alat' ); ?></h2>
			<p><?php esc_html_e( 'Kalau peminjamnya sudah dihubungi dan unitnya memang tidak ketemu.', 'pikat-pinjam-alat' ); ?></p>
			<p><?php tombol( alamat( 'pikat', array( 'tampil' => 'hilang', 'id' => $id ) ), __( 'Nyatakan hilang', 'pikat-pinjam-alat' ) ); ?></p>
			<?php
			tampilkan_form_batal( $pinjaman );
		}
		?>
	</div>
	<?php
}

/** Hanya untuk pinjaman dari sebelum ada data peminjam (O-5). */
function tampilkan_form_hubungkan( int $id ): void {
	$daftar = Peminjam\daftar();
	?>
	<h2><?php esc_html_e( 'Hubungkan ke data peminjam', 'pikat-pinjam-alat' ); ?></h2>
	<p><?php esc_html_e( 'Pinjaman ini dibuat sebelum ada data peminjam. Pastikan orangnya benar, karena hubungannya tidak bisa diganti. Nama di pinjaman ini tidak ikut berubah.', 'pikat-pinjam-alat' ); ?></p>
	<?php
	buka_form( 'pikat_hubungkan_peminjam', array( 'id' => $id ) );
	if ( $daftar ) {
		echo '<p><label for="pikat-peminjam_id">' . esc_html__( 'Peminjam', 'pikat-pinjam-alat' ) . '</label><br>';
		pilihan_peminjam( $daftar, 0 );
		echo '</p>';
		printf( '<p><button type="submit" class="button">%s</button></p>', esc_html__( 'Hubungkan', 'pikat-pinjam-alat' ) );
	} else {
		echo '<p>';
		tombol( alamat( 'pikat-peminjam', array( 'tampil' => 'tambah' ) ), __( 'Tambah peminjam dulu', 'pikat-pinjam-alat' ) );
		echo '</p>';
	}
	tutup_form();
}

/** Halaman tersendiri yang menampilkan peminjamnya, supaya petugas menghubunginya dulu. */
function tampilkan_form_hilang( int $id ): void {
	$pinjaman = pinjaman_berstatus( $id, 'dipinjam' );
	if ( ! $pinjaman ) {
		return;
	}
	$lama = isian_lama( 'pikat_nyatakan_hilang' );
	?>
	<div class="wrap pikat">
		<h1><?php /* translators: %s: nomor unit. */ echo esc_html( sprintf( __( 'Nyatakan %s hilang?', 'pikat-pinjam-alat' ), $pinjaman->nomor ) ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<p><?php esc_html_e( 'Hubungi dulu peminjamnya. Setelah dinyatakan hilang, pinjaman ini tidak bisa dibatalkan dan tenggatnya tidak bisa diubah. Kalau unitnya ketemu, tekan Terima seperti biasa.', 'pikat-pinjam-alat' ); ?></p>

		<table class="form-table pikat-rincian">
			<?php
			baris_rincian( __( 'Status', 'pikat-pinjam-alat' ), static fn() => label_status( Status\hitung_pinjaman( $pinjaman ) ) );
			baris_rincian( __( 'Peminjam', 'pikat-pinjam-alat' ), $pinjaman->peminjam_nama );
			baris_rincian( __( 'Identitas', 'pikat-pinjam-alat' ), $pinjaman->peminjam_identitas );
			baris_rincian( __( 'Keperluan', 'pikat-pinjam-alat' ), $pinjaman->keperluan );
			baris_rincian( __( 'Tenggat', 'pikat-pinjam-alat' ), Waktu\tampil( $pinjaman->tenggat ) );
			?>
		</table>

		<h2><?php esc_html_e( 'Usaha menghubungi', 'pikat-pinjam-alat' ); ?></h2>
		<?php tampilkan_riwayat_tindak_lanjut( $id ); ?>
		<p><?php tombol( alamat( 'pikat', array( 'tampil' => 'tindak-lanjut', 'id' => $id ) ), __( 'Tindak lanjut', 'pikat-pinjam-alat' ) ); ?></p>

		<?php buka_form( 'pikat_nyatakan_hilang', array( 'id' => $id ) ); ?>
			<p>
				<label for="pikat-alasan"><?php esc_html_e( 'Alasan', 'pikat-pinjam-alat' ); ?></label><br>
				<input type="text" class="regular-text" id="pikat-alasan" name="alasan" maxlength="500" required value="<?php echo esc_attr( $lama['alasan'] ?? '' ); ?>">
			</p>
			<div class="pikat-tombol">
				<button type="submit" class="button pikat-bahaya"><?php esc_html_e( 'Ya, nyatakan hilang', 'pikat-pinjam-alat' ); ?></button>
				<?php tombol( alamat( 'pikat', array( 'tampil' => 'detail', 'id' => $id ) ), __( 'Tidak jadi', 'pikat-pinjam-alat' ) ); ?>
			</div>
		<?php tutup_form(); ?>
	</div>
	<?php
}

function tampilkan_form_tenggat( object $pinjaman ): void {
	$lama = isian_lama( 'pikat_ubah_tenggat' );
	?>
	<h2><?php esc_html_e( 'Ubah tenggat', 'pikat-pinjam-alat' ); ?></h2>
	<?php buka_form( 'pikat_ubah_tenggat', array( 'id' => $pinjaman->id ) ); ?>
		<p>
			<label for="pikat-tenggat"><?php esc_html_e( 'Tenggat baru', 'pikat-pinjam-alat' ); ?></label><br>
			<input type="datetime-local" id="pikat-tenggat" name="tenggat" required value="<?php echo esc_attr( $lama['tenggat'] ?? Waktu\untuk_form( $pinjaman->tenggat ) ); ?>">
		</p>
		<?php keterangan_zona(); ?>
		<p><button type="submit" class="button"><?php esc_html_e( 'Simpan tenggat', 'pikat-pinjam-alat' ); ?></button></p>
	<?php
	tutup_form();
}

function tampilkan_form_batal( object $pinjaman ): void {
	$lama = isian_lama( 'pikat_batalkan' );
	?>
	<h2><?php esc_html_e( 'Batalkan pinjaman', 'pikat-pinjam-alat' ); ?></h2>
	<p><?php esc_html_e( 'Hanya untuk salah catat, misalnya salah memilih unit. Kalau alatnya sudah kembali, jangan dibatalkan. Pinjaman yang dibatalkan tidak bisa dibuka lagi.', 'pikat-pinjam-alat' ); ?></p>
	<?php buka_form( 'pikat_batalkan', array( 'id' => $pinjaman->id ) ); ?>
		<p>
			<label for="pikat-alasan"><?php esc_html_e( 'Alasan', 'pikat-pinjam-alat' ); ?></label><br>
			<input type="text" class="regular-text" id="pikat-alasan" name="alasan" maxlength="500" required value="<?php echo esc_attr( $lama['alasan'] ?? '' ); ?>">
		</p>
		<p><button type="submit" class="button pikat-bahaya"><?php esc_html_e( 'Batalkan pinjaman', 'pikat-pinjam-alat' ); ?></button></p>
	<?php
	tutup_form();
}
