<?php
/**
 * Halaman PIKAT > Barang: daftar jenis dan rinciannya. Unitnya ada di halaman-unit.php.
 */

namespace Pikat\Admin;

use Pikat\Jenis;
use Pikat\Kategori;
use Pikat\Status;
use Pikat\Unit;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

/** Alamatnya tetap pikat-unit, supaya tautan yang sudah disimpan petugas tidak mati. */
function halaman_unit(): void {
	$id = angka_alamat( 'id' );
	switch ( kata_alamat( 'tampil' ) ) {
		case 'jenis':
			tampilkan_jenis( $id );
			break;
		case 'tambah-jenis':
			tampilkan_form_jenis( 0 );
			break;
		case 'ubah-jenis':
			tampilkan_form_jenis( $id );
			break;
		case 'arsipkan-jenis':
			tampilkan_arsip_jenis( $id );
			break;
		case 'kategori':
			tampilkan_kategori( $id );
			break;
		case 'tambah':
			tampilkan_form_unit( 0, angka_alamat( 'dari' ), angka_alamat( 'jenis_id' ) );
			break;
		case 'ubah':
			tampilkan_form_unit( $id );
			break;
		case 'lihat':
			tampilkan_unit( $id );
			break;
		case 'arsipkan':
			tampilkan_konfirmasi_arsip( $id );
			break;
		default:
			tampilkan_daftar_jenis();
	}
}

function alamat_jenis( int $id, string $tampil = 'jenis' ): string {
	return alamat( 'pikat-unit', array( 'tampil' => $tampil, 'id' => $id ) );
}

function tampilkan_daftar_jenis(): void {
	$arsip    = 'arsip' === kata_alamat( 'saring' );
	$cari     = teks_alamat( 'cari' );
	$daftar   = Jenis\daftar( $arsip, $cari );
	$hitungan = Jenis\hitungan();
	// Semua foto disiapkan sekali ambil. Tanpa ini tiap baris menjalankan kuerinya sendiri.
	_prime_post_caches( array_map( 'intval', array_filter( array_column( $daftar, 'foto_id' ) ) ), false );
	?>
	<div class="wrap pikat">
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Barang', 'pikat-pinjam-alat' ); ?></h1>
		<a class="page-title-action" href="<?php echo esc_url( alamat( 'pikat-unit', array( 'tampil' => 'tambah-jenis' ) ) ); ?>"><?php esc_html_e( 'Tambah jenis', 'pikat-pinjam-alat' ); ?></a>
		<a class="page-title-action" href="<?php echo esc_url( alamat( 'pikat-unit', array( 'tampil' => 'tambah' ) ) ); ?>"><?php esc_html_e( 'Tambah unit', 'pikat-pinjam-alat' ); ?></a>
		<a class="page-title-action" href="<?php echo esc_url( alamat( 'pikat-unit', array( 'tampil' => 'kategori' ) ) ); ?>"><?php esc_html_e( 'Kategori', 'pikat-pinjam-alat' ); ?></a>
		<hr class="wp-header-end">
		<?php tampilkan_pesan(); ?>

		<ul class="subsubsub">
			<li><a href="<?php echo esc_url( alamat( 'pikat-unit' ) ); ?>" <?php echo $arsip ? '' : 'class="current" aria-current="page"'; ?>><?php esc_html_e( 'Dipakai', 'pikat-pinjam-alat' ); ?></a> |</li>
			<li><a href="<?php echo esc_url( alamat( 'pikat-unit', array( 'saring' => 'arsip' ) ) ); ?>" <?php echo $arsip ? 'class="current" aria-current="page"' : ''; ?>><?php esc_html_e( 'Arsip', 'pikat-pinjam-alat' ); ?></a></li>
		</ul>

		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="pikat-cari">
			<input type="hidden" name="page" value="pikat-unit">
			<?php if ( $arsip ) : ?>
				<input type="hidden" name="saring" value="arsip">
			<?php endif; ?>
			<label class="screen-reader-text" for="pikat-cari"><?php esc_html_e( 'Cari nama, merek, kategori, atau nomor unit', 'pikat-pinjam-alat' ); ?></label>
			<input type="search" id="pikat-cari" name="cari" value="<?php echo esc_attr( $cari ); ?>" placeholder="<?php esc_attr_e( 'Nama atau nomor unit', 'pikat-pinjam-alat' ); ?>">
			<button type="submit" class="button"><?php esc_html_e( 'Cari', 'pikat-pinjam-alat' ); ?></button>
		</form>

		<?php if ( ! $daftar ) : ?>
			<p class="pikat-bersih">
				<?php
				if ( '' !== $cari ) {
					esc_html_e( 'Tidak ada barang yang cocok dengan pencarian ini.', 'pikat-pinjam-alat' );
				} elseif ( $arsip ) {
					esc_html_e( 'Belum ada jenis yang diarsipkan. Unit yang diarsipkan ada di halaman jenisnya.', 'pikat-pinjam-alat' );
				} else {
					esc_html_e( 'Belum ada barang. Tambah jenisnya dulu, misalnya Router Mikrotik, lalu unitnya.', 'pikat-pinjam-alat' );
				}
				?>
			</p>
		<?php else : ?>
		<table class="wp-list-table widefat striped pikat-tabel pikat-bersih">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Jenis', 'pikat-pinjam-alat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Kategori', 'pikat-pinjam-alat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Unit', 'pikat-pinjam-alat' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Aksi', 'pikat-pinjam-alat' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $daftar as $jenis ) : ?>
				<tr>
					<td class="column-primary">
						<div class="pikat-barang">
							<?php gambar_jenis( $jenis ); ?>
							<div><strong><a href="<?php echo esc_url( alamat_jenis( (int) $jenis->id ) ); ?>"><?php echo esc_html( $jenis->nama ); ?></a></strong><br><?php echo esc_html( (string) $jenis->merek ); ?></div>
						</div>
					</td>
					<td data-colname="<?php esc_attr_e( 'Kategori', 'pikat-pinjam-alat' ); ?>"><?php echo esc_html( $jenis->kategori ?? '-' ); ?></td>
					<td data-colname="<?php esc_attr_e( 'Unit', 'pikat-pinjam-alat' ); ?>"><?php echo esc_html( kalimat_tersedia( $hitungan[ (int) $jenis->id ] ?? null ) ); ?></td>
					<td data-colname="<?php esc_attr_e( 'Aksi', 'pikat-pinjam-alat' ); ?>">
						<div class="pikat-tombol">
							<?php
							tombol( alamat_jenis( (int) $jenis->id ), __( 'Lihat unit', 'pikat-pinjam-alat' ) );
							if ( ! $arsip ) {
								tombol( alamat( 'pikat-unit', array( 'tampil' => 'tambah', 'jenis_id' => $jenis->id ) ), __( 'Tambah unit', 'pikat-pinjam-alat' ) );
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

function kalimat_tersedia( ?array $hitungan ): string {
	return $hitungan
		/* translators: 1: jumlah tersedia, 2: jumlah unit. */
		? sprintf( __( '%1$d tersedia dari %2$d unit', 'pikat-pinjam-alat' ), $hitungan['tersedia'], $hitungan['unit'] )
		: __( 'Belum ada unit aktif', 'pikat-pinjam-alat' );
}

/** Foto, atau ikon kategorinya. Fotonya bisa saja sudah dihapus admin dari Media Library. */
function gambar_jenis( object $jenis, string $ukuran = 'thumbnail' ): void {
	$foto = $jenis->foto_id ? wp_get_attachment_image( (int) $jenis->foto_id, $ukuran, false, array( 'alt' => $jenis->nama, 'class' => 'pikat-foto pikat-foto-' . $ukuran ) ) : '';
	if ( $foto ) {
		echo $foto; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sudah di-escape WordPress.
		return;
	}
	printf( '<span class="pikat-foto pikat-ikon dashicons dashicons-%s" aria-hidden="true"></span>', esc_attr( $jenis->ikon ?? Kategori\IKON_UMUM ) );
}

function jenis_atau_pesan( int $id ): ?object {
	$jenis = Jenis\ambil( $id );
	if ( ! $jenis ) {
		tampilkan_tidak_ditemukan( __( 'Jenis tidak ditemukan.', 'pikat-pinjam-alat' ), alamat( 'pikat-unit' ) );
	}
	return $jenis;
}

function tampilkan_jenis( int $id ): void {
	$jenis = jenis_atau_pesan( $id );
	if ( ! $jenis ) {
		return;
	}
	$unit        = Unit\milik_jenis( $id );
	$kelengkapan = Unit\semua_kelengkapan();
	$aktif       = array_filter( $unit, static fn( $u ) => null === $u->diarsipkan_pada );
	?>
	<div class="wrap pikat">
		<h1><?php echo esc_html( $jenis->nama ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<p><a href="<?php echo esc_url( alamat( 'pikat-unit' ) ); ?>"><?php esc_html_e( 'Kembali ke daftar barang', 'pikat-pinjam-alat' ); ?></a></p>
		<?php gambar_jenis( $jenis, 'medium' ); ?>

		<table class="form-table pikat-rincian">
			<?php
			if ( $jenis->diarsipkan_pada ) {
				baris_rincian( __( 'Diarsipkan', 'pikat-pinjam-alat' ), Waktu\tampil( $jenis->diarsipkan_pada ) );
			}
			baris_rincian( __( 'Kategori', 'pikat-pinjam-alat' ), $jenis->kategori );
			baris_rincian( __( 'Merek', 'pikat-pinjam-alat' ), $jenis->merek );
			baris_rincian( __( 'Spesifikasi', 'pikat-pinjam-alat' ), $jenis->spesifikasi );
			baris_rincian( __( 'Kelengkapan baku', 'pikat-pinjam-alat' ), ringkas_kelengkapan( Jenis\kelengkapan( $id ) ) );
			baris_rincian( __( 'Pengajuan', 'pikat-pinjam-alat' ), Jenis\nama_izin( $jenis->izin ) );
			/* translators: %d: jumlah unit. */
			baris_rincian( __( 'Paling banyak per orang', 'pikat-pinjam-alat' ), $jenis->maks_per_orang ? sprintf( __( '%d unit', 'pikat-pinjam-alat' ), $jenis->maks_per_orang ) : null );
			?>
		</table>

		<?php if ( null === $jenis->diarsipkan_pada ) : ?>
		<div class="pikat-tombol">
			<?php
			tombol( alamat( 'pikat-unit', array( 'tampil' => 'tambah', 'jenis_id' => $id ) ), __( 'Tambah unit', 'pikat-pinjam-alat' ), true );
			tombol( alamat_jenis( $id, 'ubah-jenis' ), __( 'Ubah jenis', 'pikat-pinjam-alat' ) );
			if ( ! $aktif ) {
				tombol( alamat_jenis( $id, 'arsipkan-jenis' ), __( 'Arsipkan jenis', 'pikat-pinjam-alat' ) );
			}
			?>
		</div>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Unit', 'pikat-pinjam-alat' ); ?></h2>
		<?php if ( ! $unit ) : ?>
			<p><?php esc_html_e( 'Jenis ini belum punya unit.', 'pikat-pinjam-alat' ); ?></p>
		<?php else : ?>
			<?php tampilkan_tabel_unit( $unit, $kelengkapan, null === $jenis->diarsipkan_pada ); ?>
		<?php endif; ?>
	</div>
	<?php
}

function tampilkan_tabel_unit( array $daftar, array $kelengkapan, bool $jenis_aktif ): void {
	?>
	<table class="wp-list-table widefat striped pikat-tabel">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Unit', 'pikat-pinjam-alat' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Status', 'pikat-pinjam-alat' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Tempat asal', 'pikat-pinjam-alat' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Kelengkapan', 'pikat-pinjam-alat' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Aksi', 'pikat-pinjam-alat' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $daftar as $unit ) : ?>
			<tr>
				<td class="column-primary"><strong><a href="<?php echo esc_url( alamat( 'pikat-unit', array( 'tampil' => 'lihat', 'id' => $unit->id ) ) ); ?>"><?php echo esc_html( $unit->nomor ); ?></a></strong></td>
				<td data-colname="<?php esc_attr_e( 'Status', 'pikat-pinjam-alat' ); ?>"><?php label_status( Status\hitung( $unit ) ); ?></td>
				<td data-colname="<?php esc_attr_e( 'Tempat asal', 'pikat-pinjam-alat' ); ?>"><?php echo esc_html( $unit->tempat_asal ); ?></td>
				<td data-colname="<?php esc_attr_e( 'Kelengkapan', 'pikat-pinjam-alat' ); ?>"><?php echo esc_html( ringkas_kelengkapan( $kelengkapan[ (int) $unit->id ] ?? array() ) ); ?></td>
				<td data-colname="<?php esc_attr_e( 'Aksi', 'pikat-pinjam-alat' ); ?>">
					<div class="pikat-tombol">
						<?php
						tombol( alamat( 'pikat-unit', array( 'tampil' => 'lihat', 'id' => $unit->id ) ), __( 'Detail', 'pikat-pinjam-alat' ) );
						if ( null === $unit->diarsipkan_pada ) {
							tombol( alamat( 'pikat-unit', array( 'tampil' => 'ubah', 'id' => $unit->id ) ), __( 'Ubah', 'pikat-pinjam-alat' ) );
						}
						if ( $jenis_aktif ) {
							tombol( alamat( 'pikat-unit', array( 'tampil' => 'tambah', 'dari' => $unit->id ) ), __( 'Duplikat', 'pikat-pinjam-alat' ) );
						}
						?>
					</div>
				</td>
			</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

/** Halaman tersendiri, karena arsip tidak punya tombol untuk mengembalikannya. */
function tampilkan_arsip_jenis( int $id ): void {
	$jenis = jenis_atau_pesan( $id );
	if ( ! $jenis ) {
		return;
	}
	?>
	<div class="wrap pikat">
		<h1><?php /* translators: %s: nama jenis. */ echo esc_html( sprintf( __( 'Arsipkan %s?', 'pikat-pinjam-alat' ), $jenis->nama ) ); ?></h1>
		<p><?php esc_html_e( 'Jenis ini tidak bisa diubah atau ditambah unitnya lagi, dan namanya tidak bisa dipakai jenis lain. Unit dan riwayatnya tetap ada di Arsip.', 'pikat-pinjam-alat' ); ?></p>
		<?php buka_form( 'pikat_arsipkan_jenis', array( 'id' => $id ) ); ?>
			<div class="pikat-tombol">
				<button type="submit" class="button pikat-bahaya"><?php esc_html_e( 'Ya, arsipkan', 'pikat-pinjam-alat' ); ?></button>
				<?php tombol( alamat_jenis( $id ), __( 'Tidak jadi', 'pikat-pinjam-alat' ) ); ?>
			</div>
		<?php tutup_form(); ?>
	</div>
	<?php
}

/** @param int $id 0 untuk jenis baru. */
function tampilkan_form_jenis( int $id ): void {
	$jenis = $id ? jenis_atau_pesan( $id ) : null;
	if ( $id && ! $jenis ) {
		return;
	}
	$lama  = isian_lama( 'pikat_simpan_jenis' );
	$isian = $lama ? $lama : array(
		'nama'           => $jenis->nama ?? '',
		'kategori_id'    => (int) ( $jenis->kategori_id ?? 0 ),
		'merek'          => (string) ( $jenis->merek ?? '' ),
		'spesifikasi'    => (string) ( $jenis->spesifikasi ?? '' ),
		'izin'           => $jenis->izin ?? Jenis\IZIN[0],
		'maks_per_orang' => (string) ( $jenis->maks_per_orang ?? '' ),
		'kelengkapan'    => $id ? array_map( static fn( $b ) => (array) $b, Jenis\kelengkapan( $id ) ) : array(),
	);
	?>
	<div class="wrap pikat">
		<h1><?php echo $id ? esc_html__( 'Ubah jenis', 'pikat-pinjam-alat' ) : esc_html__( 'Tambah jenis', 'pikat-pinjam-alat' ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<?php buka_form( 'pikat_simpan_jenis', array( 'id' => $id ), true ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="pikat-nama"><?php esc_html_e( 'Nama jenis', 'pikat-pinjam-alat' ); ?></label></th>
					<td>
						<input type="text" class="regular-text" id="pikat-nama" name="nama" maxlength="191" required value="<?php echo esc_attr( $isian['nama'] ); ?>">
						<p class="description"><?php echo $id ? esc_html__( 'Kalau diganti, nama semua unitnya ikut berubah.', 'pikat-pinjam-alat' ) : esc_html__( 'Misalnya Router Mikrotik RB951. Nomor tiap unit diisi nanti.', 'pikat-pinjam-alat' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="pikat-kategori_id"><?php esc_html_e( 'Kategori', 'pikat-pinjam-alat' ); ?></label></th>
					<td>
						<select name="kategori_id" id="pikat-kategori_id">
							<option value="0"><?php esc_html_e( 'Tanpa kategori', 'pikat-pinjam-alat' ); ?></option>
							<?php foreach ( Kategori\daftar() as $kategori ) : ?>
							<option value="<?php echo (int) $kategori->id; ?>" <?php selected( (int) $kategori->id, (int) $isian['kategori_id'] ); ?>><?php echo esc_html( $kategori->nama ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Ikon kategorinya dipakai kalau jenis ini belum punya foto.', 'pikat-pinjam-alat' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="pikat-merek"><?php esc_html_e( 'Merek (opsional)', 'pikat-pinjam-alat' ); ?></label></th>
					<td><input type="text" class="regular-text" id="pikat-merek" name="merek" maxlength="191" value="<?php echo esc_attr( $isian['merek'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="pikat-spesifikasi"><?php esc_html_e( 'Spesifikasi (opsional)', 'pikat-pinjam-alat' ); ?></label></th>
					<td><textarea class="large-text" id="pikat-spesifikasi" name="spesifikasi" rows="3" maxlength="5000"><?php echo esc_textarea( $isian['spesifikasi'] ); ?></textarea></td>
				</tr>
				<tr>
					<th scope="row"><label for="pikat-foto"><?php esc_html_e( 'Foto (opsional)', 'pikat-pinjam-alat' ); ?></label></th>
					<td><?php isian_foto( $jenis, ! empty( $lama['foto_dipilih'] ) ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Kelengkapan baku', 'pikat-pinjam-alat' ); ?></th>
					<td>
						<?php isian_kelengkapan( $isian['kelengkapan'] ); ?>
						<p class="description"><?php esc_html_e( 'Terisi otomatis saat menambah unit. Mengubahnya di sini tidak mengubah unit yang sudah ada.', 'pikat-pinjam-alat' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="pikat-izin"><?php esc_html_e( 'Siapa yang boleh mengajukan', 'pikat-pinjam-alat' ); ?></label></th>
					<td>
						<select name="izin" id="pikat-izin">
							<?php foreach ( Jenis\IZIN as $kode ) : ?>
							<option value="<?php echo esc_attr( $kode ); ?>" <?php selected( $kode, $isian['izin'] ); ?>><?php echo esc_html( Jenis\nama_izin( $kode ) ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Halaman pengajuan untuk peminjam menyusul, jadi pilihan ini belum berpengaruh. Petugas tetap bisa menyerahkan jenis apa pun.', 'pikat-pinjam-alat' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="pikat-maks_per_orang"><?php esc_html_e( 'Paling banyak per orang (opsional)', 'pikat-pinjam-alat' ); ?></label></th>
					<td>
						<input type="number" class="small-text" id="pikat-maks_per_orang" name="maks_per_orang" min="1" max="<?php echo (int) Jenis\MAKS_PER_ORANG; ?>" value="<?php echo esc_attr( $isian['maks_per_orang'] ); ?>">
						<p class="description"><?php esc_html_e( 'Juga baru berlaku di halaman pengajuan nanti.', 'pikat-pinjam-alat' ); ?></p>
					</td>
				</tr>
			</table>
			<p class="submit">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Simpan jenis', 'pikat-pinjam-alat' ); ?></button>
				<a class="button" href="<?php echo esc_url( $id ? alamat_jenis( $id ) : alamat( 'pikat-unit' ) ); ?>"><?php esc_html_e( 'Batal', 'pikat-pinjam-alat' ); ?></a>
			</p>
		<?php tutup_form(); ?>
	</div>
	<?php
}

/** @param bool $pilih_ulang Browser tidak mengisi ulang pilihan berkas setelah gagal disimpan. */
function isian_foto( ?object $jenis, bool $pilih_ulang ): void {
	$batas = wp_max_upload_size();
	if ( $jenis && $jenis->foto_id ) {
		gambar_jenis( $jenis );
		printf( '<p><label><input type="checkbox" name="hapus_foto" value="1"> %s</label></p>', esc_html__( 'Hapus foto ini', 'pikat-pinjam-alat' ) );
	}
	printf(
		'<input type="file" id="pikat-foto" name="foto" accept="image/jpeg,image/png,image/webp" aria-describedby="pikat-foto-bantuan pikat-foto-status" data-batas="%1$d" data-sisi="%2$d" data-proses="%3$s" data-siap="%4$s" data-besar="%5$s">',
		(int) $batas,
		(int) \Pikat\Foto\SISI_TERPANJANG,
		esc_attr__( 'Mengecilkan foto...', 'pikat-pinjam-alat' ),
		/* translators: %s: ukuran berkas. */
		esc_attr__( 'Foto siap dikirim, %s.', 'pikat-pinjam-alat' ),
		esc_attr( pesan_foto_besar() )
	);
	echo '<p id="pikat-foto-status" role="status"></p>';
	if ( $pilih_ulang ) {
		echo '<p><strong>' . esc_html__( 'Pilih fotonya lagi, karena tadi belum tersimpan.', 'pikat-pinjam-alat' ) . '</strong></p>';
	}
	printf(
		'<p class="description" id="pikat-foto-bantuan">%s<br>%s</p>',
		esc_html__( 'Foto ini bisa dilihat umum. Foto barangnya saja, jangan orang.', 'pikat-pinjam-alat' ),
		/* translators: %s: ukuran berkas. */
		esc_html( sprintf( __( 'JPEG, PNG, atau WebP, paling besar %s.', 'pikat-pinjam-alat' ), size_format( $batas ) ) )
	);
}

function pesan_foto_besar(): string {
	/* translators: %s: ukuran berkas. */
	return sprintf( __( 'Fotonya terlalu besar. Situs ini menerima paling besar %s. Kecilkan dulu, atau nyalakan JavaScript supaya dikecilkan otomatis.', 'pikat-pinjam-alat' ), size_format( wp_max_upload_size() ) );
}

function isian_kelengkapan( array $daftar ): void {
	$baris = array_merge(
		array_filter( $daftar, static fn( $b ) => '' !== $b['nama'] ),
		array_fill( 0, BARIS_KOSONG, array( 'nama' => '', 'jumlah' => 1 ) )
	);
	foreach ( array_values( $baris ) as $i => $barang ) :
		?>
		<div class="pikat-baris">
			<input type="text" name="kelengkapan[<?php echo (int) $i; ?>][nama]" maxlength="191" value="<?php echo esc_attr( $barang['nama'] ); ?>"
				aria-label="<?php /* translators: %d: nomor baris. */ echo esc_attr( sprintf( __( 'Nama kelengkapan %d', 'pikat-pinjam-alat' ), $i + 1 ) ); ?>">
			<input type="number" class="small-text" name="kelengkapan[<?php echo (int) $i; ?>][jumlah]" min="1" max="<?php echo (int) Unit\JUMLAH_MAKSIMAL; ?>" value="<?php echo (int) $barang['jumlah']; ?>"
				aria-label="<?php /* translators: %d: nomor baris. */ echo esc_attr( sprintf( __( 'Jumlah kelengkapan %d', 'pikat-pinjam-alat' ), $i + 1 ) ); ?>">
		</div>
		<?php
	endforeach;
	echo '<p class="description">' . esc_html__( 'Barang yang ikut unit, misalnya adaptor (1) dan kabel power (1). Kosongkan namanya untuk menghapus. Kalau barisnya kurang, simpan dulu lalu buka lagi.', 'pikat-pinjam-alat' ) . '</p>';
}
