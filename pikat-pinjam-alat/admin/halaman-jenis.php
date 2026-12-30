<?php
/**
 * Halaman Barang: daftar jenis dan rinciannya. Unitnya ada di halaman-unit.php.
 */

namespace Pikat\Admin;

use Pikat\Jenis;
use Pikat\Kategori;
use Pikat\Pengaturan;
use Pikat\Status;
use Pikat\Stok;
use Pikat\Teks;
use Pikat\Tempat;
use Pikat\Unit;
use Pikat\Waktu;

use function Pikat\Publik\gambar_jenis;

defined( 'ABSPATH' ) || exit;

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
	return alamat( 'barang', array( 'tampil' => $tampil, 'id' => $id ) );
}

function tampilkan_daftar_jenis(): void {
	$arsip    = 'arsip' === kata_alamat( 'saring' );
	$cari     = teks_alamat( 'cari' );
	$daftar   = Jenis\daftar( $arsip, $cari );
	$hitungan = Jenis\hitungan();
	// Semua foto disiapkan sekali ambil. Tanpa ini tiap baris menjalankan kuerinya sendiri.
	_prime_post_caches( array_map( 'intval', array_filter( array_column( $daftar, 'foto_id' ) ) ), false );
	?>
	<div class="pikat-halaman">
		<div class="pikat-judul">
			<h1><?php esc_html_e( 'Barang', 'pikat-pinjam-alat' ); ?></h1>
			<div class="pikat-deret">
				<?php
				tombol( alamat( 'barang', array( 'tampil' => 'kategori' ) ), __( 'Kategori', 'pikat-pinjam-alat' ) );
				tombol( alamat( 'barang', array( 'tampil' => 'tambah-jenis' ) ), __( 'Tambah barang', 'pikat-pinjam-alat' ), true );
				?>
			</div>
		</div>
		<?php
		tampilkan_pesan();
		echo '<div class="pikat-alat">';
		tampilkan_saringan( 'barang', array( '' => __( 'Dipakai', 'pikat-pinjam-alat' ), 'arsip' => __( 'Arsip', 'pikat-pinjam-alat' ) ), $arsip ? 'arsip' : '' );
		kotak_cari( 'barang', $arsip ? 'arsip' : '', $cari, __( 'Nama atau nomor unit', 'pikat-pinjam-alat' ) );
		echo '</div>';
		?>

		<?php
		if ( ! $daftar ) :
			if ( '' !== $cari ) {
				daftar_kosong( __( 'Tidak ada barang yang cocok.', 'pikat-pinjam-alat' ), alamat( 'barang' ), __( 'Tampilkan semua', 'pikat-pinjam-alat' ) );
			} elseif ( $arsip ) {
				daftar_kosong( __( 'Belum ada barang yang diarsipkan. Unit yang diarsipkan ada di halaman barangnya.', 'pikat-pinjam-alat' ), alamat( 'barang' ), __( 'Lihat yang dipakai', 'pikat-pinjam-alat' ) );
			} else {
				daftar_kosong( __( 'Belum ada barang.', 'pikat-pinjam-alat' ), alamat( 'barang', array( 'tampil' => 'tambah-jenis' ) ), __( 'Tambah barang pertama', 'pikat-pinjam-alat' ) );
			}
			?>
		<?php else : ?>
		<ul class="pikat-daftar">
			<?php foreach ( $daftar as $jenis ) : ?>
			<li class="pikat-baris">
				<?php gambar_jenis( $jenis ); ?>
				<div>
					<p><strong><a href="<?php echo esc_url( alamat_jenis( (int) $jenis->id ) ); ?>"><?php echo esc_html( $jenis->nama ); ?></a></strong></p>
					<p class="pikat-redup"><?php echo esc_html( implode( ', ', array_filter( array( $jenis->merek, $jenis->kategori ) ) ) ); ?></p>
					<p><?php tampilkan_tersedia( $hitungan[ (int) $jenis->id ] ?? null ); ?></p>
				</div>
				<?php
				if ( ! $arsip && Jenis\habis_pakai( $jenis ) ) {
					tombol( alamat( 'stok', array( 'tampil' => 'tambah', 'jenis_id' => $jenis->id ) ), __( 'Tambah stok', 'pikat-pinjam-alat' ) );
				} elseif ( ! $arsip ) {
					tombol( alamat( 'barang', array( 'tampil' => 'tambah', 'jenis_id' => $jenis->id ) ), __( 'Tambah unit', 'pikat-pinjam-alat' ) );
				}
				?>
			</li>
			<?php endforeach; ?>
		</ul>
		<?php endif; ?>
	</div>
	<?php
}

/** Untuk petugas dan Penanggung jawab. */
function tampilkan_tersedia( ?array $hitungan ): void {
	echo esc_html( kalimat_tersedia( $hitungan ) );
	if ( ! empty( $hitungan['menipis'] ) ) {
		printf( ' <span class="pikat-status pikat-status-menipis">%s</span>', esc_html( Stok\nama_tanda( 'menipis' ) ) );
	}
}

/** @param array|null $hitungan Lihat Jenis\hitungan(). Yang punya satuan adalah barang habis pakai. */
function kalimat_tersedia( ?array $hitungan ): string {
	if ( isset( $hitungan['satuan'] ) ) {
		return Teks\jumlah( $hitungan['saldo'], $hitungan['satuan'] );
	}
	return $hitungan
		/* translators: 1: jumlah tersedia, 2: jumlah unit. */
		? sprintf( __( '%1$d tersedia dari %2$d unit', 'pikat-pinjam-alat' ), $hitungan['tersedia'], $hitungan['unit'] )
		: __( 'Belum ada unit aktif', 'pikat-pinjam-alat' );
}

function jenis_atau_pesan( int $id ): ?object {
	$jenis = Jenis\ambil( $id );
	if ( ! $jenis ) {
		tampilkan_tidak_ditemukan( __( 'Jenis tidak ditemukan.', 'pikat-pinjam-alat' ), alamat( 'barang' ) );
	}
	return $jenis;
}

function tampilkan_jenis( int $id ): void {
	$jenis = jenis_atau_pesan( $id );
	if ( ! $jenis ) {
		return;
	}
	$habis       = Jenis\habis_pakai( $jenis );
	$unit        = Unit\milik_jenis( $id );
	$kelengkapan = Unit\semua_kelengkapan();
	$hitungan    = $habis ? Stok\hitungan( array( $id ) )[ $id ] : array();
	$aktif       = $habis ? $hitungan['saldo'] || $hitungan['dijanjikan'] : array_filter( $unit, static fn( $u ) => null === $u->diarsipkan_pada );
	?>
	<div class="pikat-halaman">
		<h1><?php echo esc_html( $jenis->nama ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<p class="pikat-kembali"><a href="<?php echo esc_url( alamat( 'barang' ) ); ?>"><?php esc_html_e( 'Kembali ke daftar barang', 'pikat-pinjam-alat' ); ?></a></p>
		<div class="pikat-bingkai"><?php gambar_jenis( $jenis, 'large' ); ?></div>

		<dl class="pikat-rincian">
			<?php
			if ( $jenis->diarsipkan_pada ) {
				baris_rincian( __( 'Diarsipkan', 'pikat-pinjam-alat' ), Waktu\tampil_lengkap( $jenis->diarsipkan_pada ) );
			}
			baris_rincian( __( 'Kategori', 'pikat-pinjam-alat' ), $jenis->kategori );
			baris_rincian( __( 'Merek', 'pikat-pinjam-alat' ), $jenis->merek );
			baris_rincian( __( 'Spesifikasi', 'pikat-pinjam-alat' ), $jenis->spesifikasi );
			if ( $habis ) {
				/* translators: %s: satuan. */
				baris_rincian( __( 'Dicatat sebagai', 'pikat-pinjam-alat' ), sprintf( __( 'Barang habis pakai, dalam %s', 'pikat-pinjam-alat' ), $jenis->satuan ) );
			} else {
				baris_rincian( __( 'Kelengkapan baku', 'pikat-pinjam-alat' ), ringkas_kelengkapan( Jenis\kelengkapan( $id ) ) );
			}
			baris_rincian( __( 'Pengajuan', 'pikat-pinjam-alat' ), Jenis\nama_izin( $jenis->izin ) );
			baris_rincian( __( 'Paling banyak per orang', 'pikat-pinjam-alat' ), $jenis->maks_per_orang ? Teks\jumlah( (int) $jenis->maks_per_orang, $jenis->satuan ?? __( 'unit', 'pikat-pinjam-alat' ) ) : null );
			?>
		</dl>

		<?php if ( null === $jenis->diarsipkan_pada ) : ?>
		<div class="pikat-deret">
			<?php
			if ( $habis ) {
				tombol( alamat( 'stok', array( 'tampil' => 'tambah', 'jenis_id' => $id ) ), __( 'Tambah stok', 'pikat-pinjam-alat' ), true );
			} else {
				tombol( alamat( 'barang', array( 'tampil' => 'tambah', 'jenis_id' => $id ) ), __( 'Tambah unit', 'pikat-pinjam-alat' ), true );
			}
			tombol( alamat_jenis( $id, 'ubah-jenis' ), __( 'Ubah barang', 'pikat-pinjam-alat' ) );
			if ( ! $aktif ) {
				tombol( alamat_jenis( $id, 'arsipkan-jenis' ), __( 'Arsipkan', 'pikat-pinjam-alat' ) );
			}
			?>
		</div>
		<?php endif; ?>

		<h2><?php $habis ? esc_html_e( 'Stok', 'pikat-pinjam-alat' ) : esc_html_e( 'Unit', 'pikat-pinjam-alat' ); ?></h2>
		<?php if ( $habis ) : ?>
			<?php tampilkan_stok_jenis( $id, true ); ?>
		<?php elseif ( ! $unit ) : ?>
			<p><?php esc_html_e( 'Belum ada unit. Tekan Tambah unit di atas.', 'pikat-pinjam-alat' ); ?></p>
		<?php else : ?>
			<?php tampilkan_tabel_unit( $unit, $kelengkapan, null === $jenis->diarsipkan_pada ); ?>
		<?php endif; ?>
	</div>
	<?php
}

/** @param bool $tautan Hanya petugas yang bisa membuka rincian stoknya (H-6). */
function tampilkan_stok_jenis( int $jenis_id, bool $tautan ): void {
	$daftar = array_filter( Stok\daftar( false, '', $jenis_id ), static fn( $s ) => null !== $s->id );
	if ( ! $daftar ) {
		echo '<p>' . esc_html__( 'Belum ada stok.', 'pikat-pinjam-alat' ) . '</p>';
		return;
	}
	echo '<ul class="pikat-daftar">';
	foreach ( $daftar as $stok ) {
		echo '<li class="pikat-baris pikat-polos"><div><p><strong>';
		if ( $tautan ) {
			printf( '<a href="%s">%s</a>', esc_url( alamat_stok( (int) $stok->id ) ), esc_html( $stok->tempat ) );
		} else {
			echo esc_html( $stok->tempat );
		}
		echo '</strong></p><p>' . esc_html( Teks\jumlah( (int) $stok->jumlah, $stok->satuan ) );
		label_stok( $stok );
		echo '</p></div></li>';
	}
	echo '</ul>';
}

function tampilkan_tabel_unit( array $daftar, array $kelengkapan, bool $jenis_aktif ): void {
	?>
	<ul class="pikat-daftar">
		<?php foreach ( $daftar as $unit ) : ?>
		<li class="pikat-baris pikat-polos">
			<div>
				<p><strong><a href="<?php echo esc_url( alamat( 'barang', array( 'tampil' => 'lihat', 'id' => $unit->id ) ) ); ?>"><?php echo esc_html( $unit->nomor ); ?></a></strong> <?php label_status( Status\hitung( $unit ) ); ?></p>
				<p class="pikat-redup"><?php echo esc_html( $unit->tempat_asal . '. ' . ringkas_kelengkapan( $kelengkapan[ (int) $unit->id ] ?? array() ) ); ?></p>
			</div>
			<div class="pikat-deret">
				<?php
				if ( null === $unit->diarsipkan_pada ) {
					tombol( alamat( 'barang', array( 'tampil' => 'ubah', 'id' => $unit->id ) ), __( 'Ubah', 'pikat-pinjam-alat' ) );
				}
				if ( $jenis_aktif ) {
					tombol( alamat( 'barang', array( 'tampil' => 'tambah', 'dari' => $unit->id ) ), __( 'Duplikat', 'pikat-pinjam-alat' ) );
				}
				?>
			</div>
		</li>
		<?php endforeach; ?>
	</ul>
	<?php
}

/** Halaman tersendiri, karena arsip tidak punya tombol untuk mengembalikannya. */
function tampilkan_arsip_jenis( int $id ): void {
	$jenis = jenis_atau_pesan( $id );
	if ( ! $jenis ) {
		return;
	}
	?>
	<div class="pikat-halaman">
		<h1><?php /* translators: %s: nama jenis. */ echo esc_html( sprintf( __( 'Arsipkan %s?', 'pikat-pinjam-alat' ), $jenis->nama ) ); ?></h1>
		<p><?php esc_html_e( 'Jenis ini tidak bisa diubah atau ditambah unitnya lagi, dan namanya tidak bisa dipakai jenis lain. Unit dan riwayatnya tetap ada di Arsip.', 'pikat-pinjam-alat' ); ?></p>
		<?php buka_form( 'pikat_arsipkan_jenis', array( 'id' => $id ) ); ?>
			<div class="pikat-deret">
				<button type="submit" class="pikat-tombol pikat-bahaya"><?php esc_html_e( 'Ya, arsipkan', 'pikat-pinjam-alat' ); ?></button>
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
	// Setelah ada catatannya, cara catatnya tidak bisa diganti lagi (S-13).
	$tetap = $jenis && Jenis\sudah_dipakai( $id );
	$cara  = $tetap ? $jenis->cara_catat : $lama['cara_catat'] ?? $jenis->cara_catat ?? Jenis\CARA_CATAT[0];
	$isian = $lama ? $lama : array(
		'nama'           => $jenis->nama ?? '',
		'kategori_id'    => (int) ( $jenis->kategori_id ?? 0 ),
		'merek'          => (string) ( $jenis->merek ?? '' ),
		'spesifikasi'    => (string) ( $jenis->spesifikasi ?? '' ),
		'izin'           => $jenis->izin ?? Jenis\IZIN[0],
		'maks_per_orang' => (string) ( $jenis->maks_per_orang ?? '' ),
		'kelengkapan'    => $id ? array_map( static fn( $b ) => (array) $b, Jenis\kelengkapan( $id ) ) : array(),
		'jumlah_unit'    => 1,
		'nomor'          => '',
		'tempat_asal_id' => 0,
		'satuan'         => (string) ( $jenis->satuan ?? '' ),
		'stok_awal'      => '',
		'tempat_stok_id' => 0,
		'batas_menipis'  => '',
	);
	?>
	<div class="pikat-halaman">
		<h1><?php echo $id ? esc_html__( 'Ubah barang', 'pikat-pinjam-alat' ) : esc_html__( 'Tambah barang', 'pikat-pinjam-alat' ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<?php buka_form( 'pikat_simpan_jenis', array( 'id' => $id ), true ); ?>
			<div class="pikat-form">
				<div><?php isian_foto( $jenis, ! empty( $lama['foto_dipilih'] ) ); ?></div>
				<div>
					<div class="pikat-isi">
						<label for="pikat-nama"><?php esc_html_e( 'Nama barang', 'pikat-pinjam-alat' ); ?></label>
						<input type="text" id="pikat-nama" name="nama" maxlength="191" required value="<?php echo esc_attr( $isian['nama'] ); ?>">
						<?php if ( $id ) : ?>
						<p class="pikat-redup"><?php esc_html_e( 'Kalau diganti, nama semua unitnya ikut berubah.', 'pikat-pinjam-alat' ); ?></p>
						<?php endif; ?>
					</div>
					<div class="pikat-dua">
						<div class="pikat-isi">
							<label for="pikat-kategori_id"><?php esc_html_e( 'Kategori', 'pikat-pinjam-alat' ); ?></label>
							<select name="kategori_id" id="pikat-kategori_id">
								<option value="0"><?php esc_html_e( 'Tanpa kategori', 'pikat-pinjam-alat' ); ?></option>
								<?php foreach ( Kategori\daftar() as $kategori ) : ?>
								<option value="<?php echo (int) $kategori->id; ?>" <?php selected( (int) $kategori->id, (int) $isian['kategori_id'] ); ?>><?php echo esc_html( $kategori->nama ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="pikat-isi">
							<label for="pikat-merek"><?php esc_html_e( 'Merek (opsional)', 'pikat-pinjam-alat' ); ?></label>
							<input type="text" id="pikat-merek" name="merek" maxlength="191" value="<?php echo esc_attr( $isian['merek'] ); ?>">
						</div>
					</div>
					<?php if ( ! $tetap ) : ?>
					<fieldset class="pikat-isi" id="pikat-cara-catat">
						<legend><?php esc_html_e( 'Dicatat sebagai', 'pikat-pinjam-alat' ); ?></legend>
						<label class="pikat-centang"><input type="radio" name="cara_catat" value="unit" <?php checked( 'unit', $cara ); ?>> <?php esc_html_e( 'Alat yang dipinjam dan kembali', 'pikat-pinjam-alat' ); ?></label>
						<label class="pikat-centang"><input type="radio" name="cara_catat" value="jumlah" <?php checked( 'jumlah', $cara ); ?>> <?php esc_html_e( 'Barang habis pakai', 'pikat-pinjam-alat' ); ?></label>
						<p class="pikat-redup"><?php esc_html_e( 'Tidak bisa diganti lagi setelah ada unit, stok, atau pengajuannya.', 'pikat-pinjam-alat' ); ?></p>
					</fieldset>
					<?php endif; ?>
					<?php if ( ! $tetap || 'unit' === $cara ) : ?>
					<div data-cara="unit">
						<fieldset class="pikat-isi">
							<legend><?php esc_html_e( 'Kelengkapan yang ikut dipinjam', 'pikat-pinjam-alat' ); ?></legend>
							<?php isian_kelengkapan( $isian['kelengkapan'] ); ?>
							<?php if ( $id ) : ?>
							<p class="pikat-redup"><?php esc_html_e( 'Untuk unit berikutnya. Unit yang sudah ada tidak ikut berubah.', 'pikat-pinjam-alat' ); ?></p>
							<?php endif; ?>
						</fieldset>
						<?php
						if ( ! $id ) {
							isian_unit_pertama( $isian );
						}
						?>
					</div>
					<?php endif; ?>
					<?php if ( ! $tetap || 'jumlah' === $cara ) : ?>
					<div data-cara="jumlah">
						<?php isian_habis_pakai( $isian, $id ); ?>
					</div>
					<?php endif; ?>
					<div class="pikat-isi">
						<label for="pikat-spesifikasi"><?php esc_html_e( 'Spesifikasi (opsional)', 'pikat-pinjam-alat' ); ?></label>
						<textarea id="pikat-spesifikasi" name="spesifikasi" rows="2" maxlength="5000"><?php echo esc_textarea( $isian['spesifikasi'] ); ?></textarea>
					</div>
					<?php isian_pengajuan( $isian ); ?>
					<div class="pikat-deret">
						<button type="submit" class="pikat-tombol pikat-utama" id="pikat-simpan" data-satu="<?php esc_attr_e( 'Simpan barang', 'pikat-pinjam-alat' ); ?>" data-banyak="<?php /* translators: %d: jumlah unit. Tandanya diisi JavaScript. */ esc_attr_e( 'Simpan barang dan %d unit', 'pikat-pinjam-alat' ); ?>"><?php esc_html_e( 'Simpan barang', 'pikat-pinjam-alat' ); ?></button>
						<?php tombol( $id ? alamat_jenis( $id ) : alamat( 'barang' ), __( 'Batal', 'pikat-pinjam-alat' ) ); ?>
					</div>
				</div>
			</div>
		<?php tutup_form(); ?>
	</div>
	<?php
}

/** Unit butuh tempat asal. Tanpa tempat, barangnya tetap bisa disimpan dan unitnya menyusul. */
function isian_unit_pertama( array $isian ): void {
	if ( ! Tempat\daftar( true ) ) {
		?>
		<div class="pikat-isi">
			<p><?php esc_html_e( 'Belum ada tempat, jadi unitnya belum bisa ditambah.', 'pikat-pinjam-alat' ); ?> <a href="<?php echo esc_url( alamat( 'tempat' ) ); ?>"><?php esc_html_e( 'Tambah tempat dulu', 'pikat-pinjam-alat' ); ?></a></p>
		</div>
		<?php
		return;
	}
	?>
	<div class="pikat-dua">
		<div class="pikat-isi">
			<label for="pikat-jumlah_unit"><?php esc_html_e( 'Jumlah unit', 'pikat-pinjam-alat' ); ?></label>
			<input type="number" id="pikat-jumlah_unit" name="jumlah_unit" min="0" max="<?php echo (int) Unit\UNIT_SEKALIGUS; ?>" required value="<?php echo (int) $isian['jumlah_unit']; ?>">
			<p class="pikat-redup"><?php /* translators: %d: jumlah unit terbanyak. */ echo esc_html( sprintf( __( 'Paling banyak %d. Isi 0 kalau unitnya menyusul.', 'pikat-pinjam-alat' ), Unit\UNIT_SEKALIGUS ) ); ?></p>
		</div>
		<div class="pikat-isi">
			<label for="pikat-nomor"><?php esc_html_e( 'Nomor pertama', 'pikat-pinjam-alat' ); ?></label>
			<input type="text" id="pikat-nomor" name="nomor" maxlength="100" placeholder="RTR-01" value="<?php echo esc_attr( $isian['nomor'] ); ?>">
			<?php petunjuk_nomor(); ?>
		</div>
	</div>
	<div class="pikat-isi">
		<label for="pikat-tempat_asal_id"><?php esc_html_e( 'Tempat asal', 'pikat-pinjam-alat' ); ?></label>
		<?php pilihan_tempat( 'tempat_asal_id', (int) $isian['tempat_asal_id'], __( 'Pilih tempat', 'pikat-pinjam-alat' ), false ); ?>
	</div>
	<?php
}

/** Tanpa JavaScript, isian ini tampil bersama isian unit. Server hanya membaca yang sesuai pilihannya. */
function isian_habis_pakai( array $isian, int $id ): void {
	?>
	<div class="pikat-isi">
		<label for="pikat-satuan"><?php esc_html_e( 'Satuan, untuk barang habis pakai', 'pikat-pinjam-alat' ); ?></label>
		<input type="text" id="pikat-satuan" name="satuan" maxlength="30" placeholder="<?php esc_attr_e( 'Misalnya meter atau buah', 'pikat-pinjam-alat' ); ?>" value="<?php echo esc_attr( $isian['satuan'] ); ?>">
		<?php if ( $id ) : ?>
		<p class="pikat-redup"><?php esc_html_e( 'Mengganti satuan hanya mengganti tulisannya. Angka stoknya tidak ikut dihitung ulang.', 'pikat-pinjam-alat' ); ?></p>
		<?php endif; ?>
	</div>
	<?php
	if ( $id || ! Tempat\daftar( true ) ) {
		return;
	}
	?>
	<div class="pikat-dua">
		<div class="pikat-isi">
			<label for="pikat-stok_awal"><?php esc_html_e( 'Stok awal', 'pikat-pinjam-alat' ); ?></label>
			<?php isian_jumlah( 'stok_awal', (string) $isian['stok_awal'], 1, false ); ?>
			<p class="pikat-redup"><?php esc_html_e( 'Kosongkan kalau stoknya menyusul.', 'pikat-pinjam-alat' ); ?></p>
		</div>
		<div class="pikat-isi">
			<label for="pikat-batas_menipis"><?php esc_html_e( 'Tandai menipis kalau kurang dari', 'pikat-pinjam-alat' ); ?></label>
			<?php isian_jumlah( 'batas_menipis', (string) $isian['batas_menipis'], 0, false ); ?>
			<p class="pikat-redup"><?php esc_html_e( 'Kosongkan kalau tidak perlu diawasi.', 'pikat-pinjam-alat' ); ?></p>
		</div>
	</div>
	<div class="pikat-isi">
		<label for="pikat-tempat_stok_id"><?php esc_html_e( 'Tempat menyimpan stok', 'pikat-pinjam-alat' ); ?></label>
		<?php pilihan_tempat( 'tempat_stok_id', (int) $isian['tempat_stok_id'], __( 'Pilih tempat', 'pikat-pinjam-alat' ), false ); ?>
	</div>
	<?php
}

/** Diganti barang.js menjadi deretan nomor yang sebenarnya. */
function petunjuk_nomor(): void {
	printf(
		'<p class="pikat-redup" id="pikat-nomor-jadi" data-jadi="%s">%s</p>',
		/* translators: 1: nomor pertama, 2: nomor terakhir. Tandanya diisi JavaScript. */
		esc_attr__( 'Jadi %1$s sampai %2$s', 'pikat-pinjam-alat' ),
		esc_html__( 'Seperti di label alatnya. Unit berikutnya otomatis berurutan.', 'pikat-pinjam-alat' )
	);
}

function isian_pengajuan( array $isian ): void {
	?>
	<div class="pikat-dua">
		<div class="pikat-isi">
			<label for="pikat-izin"><?php esc_html_e( 'Siapa yang boleh mengajukan', 'pikat-pinjam-alat' ); ?></label>
			<select name="izin" id="pikat-izin">
				<?php foreach ( Jenis\IZIN as $kode ) : ?>
				<option value="<?php echo esc_attr( $kode ); ?>" <?php selected( $kode, $isian['izin'] ); ?>><?php echo esc_html( Jenis\nama_izin( $kode ) ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<div class="pikat-isi">
			<label for="pikat-maks_per_orang"><?php esc_html_e( 'Paling banyak per orang (opsional)', 'pikat-pinjam-alat' ); ?></label>
			<input type="number" id="pikat-maks_per_orang" name="maks_per_orang" min="1" max="<?php echo (int) Jenis\MAKS_PER_ORANG; ?>" value="<?php echo esc_attr( $isian['maks_per_orang'] ); ?>">
			<p class="pikat-redup"><?php /* translators: %d: jumlah unit. */ echo esc_html( sprintf( __( 'Kalau kosong, batasnya %d untuk alat. Barang habis pakai tidak dibatasi.', 'pikat-pinjam-alat' ), Pengaturan\batas_per_jenis() ) ); ?></p>
		</div>
	</div>
	<?php
}

/** @param bool $pilih_ulang Browser tidak mengisi ulang pilihan berkas setelah gagal disimpan. */
function isian_foto( ?object $jenis, bool $pilih_ulang ): void {
	$batas = wp_max_upload_size();
	?>
	<div class="pikat-bingkai" id="pikat-pratinjau"><?php gambar_jenis( $jenis ?? (object) array( 'nama' => __( 'Belum ada foto', 'pikat-pinjam-alat' ), 'foto_id' => null ), 'large' ); ?></div>
	<div class="pikat-pilih-foto" id="pikat-pilih-foto"
		data-batas="<?php echo (int) $batas; ?>" data-sisi="<?php echo (int) \Pikat\Foto\SISI_TERPANJANG; ?>"
		data-proses="<?php esc_attr_e( 'Mengecilkan foto...', 'pikat-pinjam-alat' ); ?>"
		data-siap="<?php /* translators: %s: ukuran berkas. */ esc_attr_e( 'Foto siap dikirim, %s.', 'pikat-pinjam-alat' ); ?>"
		data-besar="<?php echo esc_attr( pesan_foto_besar() ); ?>">
		<label class="pikat-berkas pikat-utama"><?php esc_html_e( 'Ambil foto', 'pikat-pinjam-alat' ); ?><input type="file" name="foto_kamera" accept="image/jpeg,image/png,image/webp" capture="environment" aria-describedby="pikat-foto-bantuan pikat-foto-status"></label>
		<label class="pikat-berkas"><?php esc_html_e( 'Pilih dari galeri', 'pikat-pinjam-alat' ); ?><input type="file" name="foto" accept="image/jpeg,image/png,image/webp" aria-describedby="pikat-foto-bantuan pikat-foto-status"></label>
	</div>
	<p id="pikat-foto-status" role="status"></p>
	<?php if ( $pilih_ulang ) : ?>
	<p><strong><?php esc_html_e( 'Pilih fotonya lagi, karena tadi belum tersimpan.', 'pikat-pinjam-alat' ); ?></strong></p>
	<?php endif; ?>
	<p class="pikat-redup" id="pikat-foto-bantuan">
		<?php
		esc_html_e( 'Bisa dilihat semua orang. Foto barangnya saja.', 'pikat-pinjam-alat' );
		/* translators: %s: ukuran berkas. */
		echo ' ' . esc_html( sprintf( __( 'JPEG, PNG, atau WebP, paling besar %s.', 'pikat-pinjam-alat' ), size_format( $batas ) ) );
		?>
	</p>
	<?php if ( $jenis && $jenis->foto_id ) : ?>
	<label class="pikat-centang"><input type="checkbox" name="hapus_foto" value="1"> <?php esc_html_e( 'Hapus foto ini', 'pikat-pinjam-alat' ); ?></label>
		<?php
	endif;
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
	echo '<div id="pikat-daftar-keping">';
	foreach ( array_values( $baris ) as $i => $barang ) :
		?>
		<div class="pikat-keping">
			<input type="text" name="kelengkapan[<?php echo (int) $i; ?>][nama]" maxlength="191" value="<?php echo esc_attr( $barang['nama'] ); ?>" placeholder="<?php esc_attr_e( 'Misalnya adaptor', 'pikat-pinjam-alat' ); ?>"
				aria-label="<?php /* translators: %d: nomor baris. */ echo esc_attr( sprintf( __( 'Nama kelengkapan %d', 'pikat-pinjam-alat' ), $i + 1 ) ); ?>">
			<input type="number" name="kelengkapan[<?php echo (int) $i; ?>][jumlah]" min="1" max="<?php echo (int) Unit\JUMLAH_MAKSIMAL; ?>" value="<?php echo (int) $barang['jumlah']; ?>"
				aria-label="<?php /* translators: %d: nomor baris. */ echo esc_attr( sprintf( __( 'Jumlah kelengkapan %d', 'pikat-pinjam-alat' ), $i + 1 ) ); ?>">
			<?php // Butuh JavaScript, jadi baru ditampilkan oleh barang.js. ?>
			<button type="button" class="pikat-tombol" hidden aria-label="<?php /* translators: %d: nomor baris. */ echo esc_attr( sprintf( __( 'Hapus kelengkapan %d', 'pikat-pinjam-alat' ), $i + 1 ) ); ?>">&times;</button>
		</div>
		<?php
	endforeach;
	echo '</div>';
	printf( '<button type="button" class="pikat-tombol" id="pikat-tambah-keping" hidden>%s</button>', esc_html__( 'Tambah kelengkapan', 'pikat-pinjam-alat' ) );
	echo '<p class="pikat-redup" id="pikat-petunjuk-keping">' . esc_html__( 'Kosongkan namanya untuk menghapus. Kalau barisnya kurang, simpan dulu lalu buka lagi.', 'pikat-pinjam-alat' ) . '</p>';
}
