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
			<h1><?php esc_html_e( 'Barang', 'pikat-inventaris' ); ?></h1>
			<div class="pikat-deret">
				<?php
				tombol( alamat( 'barang', array( 'tampil' => 'kategori' ) ), __( 'Kategori', 'pikat-inventaris' ) );
				tombol( alamat( 'barang', array( 'tampil' => 'tambah-jenis' ) ), __( 'Tambah barang', 'pikat-inventaris' ), true );
				?>
			</div>
		</div>
		<?php
		tampilkan_pesan();
		echo '<div class="pikat-alat">';
		tampilkan_saringan( 'barang', array( '' => __( 'Dipakai', 'pikat-inventaris' ), 'arsip' => __( 'Arsip', 'pikat-inventaris' ) ), $arsip ? 'arsip' : '' );
		kotak_cari( 'barang', $arsip ? 'arsip' : '', $cari, __( 'Nama atau nomor unit', 'pikat-inventaris' ) );
		echo '</div>';
		?>

		<?php
		if ( ! $daftar ) :
			if ( '' !== $cari ) {
				daftar_kosong( __( 'Tidak ada barang yang cocok.', 'pikat-inventaris' ), alamat( 'barang' ), __( 'Tampilkan semua', 'pikat-inventaris' ) );
			} elseif ( $arsip ) {
				daftar_kosong( __( 'Belum ada barang yang diarsipkan. Unit yang diarsipkan ada di halaman barangnya.', 'pikat-inventaris' ), alamat( 'barang' ), __( 'Lihat yang dipakai', 'pikat-inventaris' ) );
			} else {
				daftar_kosong( __( 'Belum ada barang.', 'pikat-inventaris' ), alamat( 'barang', array( 'tampil' => 'tambah-jenis' ) ), __( 'Tambah barang pertama', 'pikat-inventaris' ) );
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
					tombol( alamat( 'stok', array( 'tampil' => 'tambah', 'jenis_id' => $jenis->id ) ), __( 'Tambah stok', 'pikat-inventaris' ) );
				} elseif ( ! $arsip ) {
					tombol( alamat( 'barang', array( 'tampil' => 'tambah', 'jenis_id' => $jenis->id ) ), __( 'Tambah unit', 'pikat-inventaris' ) );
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
		? sprintf( __( '%1$d tersedia dari %2$d unit', 'pikat-inventaris' ), $hitungan['tersedia'], $hitungan['unit'] )
		: __( 'Belum ada unit aktif', 'pikat-inventaris' );
}

function jenis_atau_pesan( int $id ): ?object {
	$jenis = Jenis\ambil( $id );
	if ( ! $jenis ) {
		tampilkan_tidak_ditemukan( __( 'Jenis tidak ditemukan.', 'pikat-inventaris' ), alamat( 'barang' ) );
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
		<p class="pikat-kembali"><a href="<?php echo esc_url( alamat( 'barang' ) ); ?>"><?php esc_html_e( 'Kembali ke daftar barang', 'pikat-inventaris' ); ?></a></p>
		<div class="pikat-bingkai"><?php gambar_jenis( $jenis, 'large' ); ?></div>

		<dl class="pikat-rincian">
			<?php
			if ( $jenis->diarsipkan_pada ) {
				baris_rincian( __( 'Diarsipkan', 'pikat-inventaris' ), Waktu\tampil_lengkap( $jenis->diarsipkan_pada ) );
			}
			baris_rincian( __( 'Kategori', 'pikat-inventaris' ), $jenis->kategori );
			baris_rincian( __( 'Merek', 'pikat-inventaris' ), $jenis->merek );
			baris_rincian( __( 'Spesifikasi', 'pikat-inventaris' ), $jenis->spesifikasi );
			if ( $habis ) {
				/* translators: %s: satuan. */
				baris_rincian( __( 'Dicatat sebagai', 'pikat-inventaris' ), sprintf( __( 'Barang habis pakai, dalam %s', 'pikat-inventaris' ), $jenis->satuan ) );
			} else {
				baris_rincian( __( 'Kelengkapan baku', 'pikat-inventaris' ), ringkas_kelengkapan( Jenis\kelengkapan( $id ) ) );
			}
			baris_rincian( __( 'Pengajuan', 'pikat-inventaris' ), Jenis\nama_izin( $jenis->izin ) );
			baris_rincian( __( 'Paling banyak per orang', 'pikat-inventaris' ), $jenis->maks_per_orang ? Teks\jumlah( (int) $jenis->maks_per_orang, $jenis->satuan ?? __( 'unit', 'pikat-inventaris' ) ) : null );
			?>
		</dl>

		<?php if ( null === $jenis->diarsipkan_pada ) : ?>
		<div class="pikat-deret">
			<?php
			if ( $habis ) {
				tombol( alamat( 'stok', array( 'tampil' => 'tambah', 'jenis_id' => $id ) ), __( 'Tambah stok', 'pikat-inventaris' ), true );
			} else {
				tombol( alamat( 'barang', array( 'tampil' => 'tambah', 'jenis_id' => $id ) ), __( 'Tambah unit', 'pikat-inventaris' ), true );
			}
			tombol( alamat_jenis( $id, 'ubah-jenis' ), __( 'Ubah barang', 'pikat-inventaris' ) );
			if ( ! $aktif ) {
				tombol( alamat_jenis( $id, 'arsipkan-jenis' ), __( 'Arsipkan', 'pikat-inventaris' ) );
			}
			?>
		</div>
		<?php endif; ?>

		<h2><?php $habis ? esc_html_e( 'Stok', 'pikat-inventaris' ) : esc_html_e( 'Unit', 'pikat-inventaris' ); ?></h2>
		<?php if ( $habis ) : ?>
			<?php tampilkan_stok_jenis( $id, true ); ?>
		<?php elseif ( ! $unit ) : ?>
			<p><?php esc_html_e( 'Belum ada unit. Tekan Tambah unit di atas.', 'pikat-inventaris' ); ?></p>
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
		echo '<p>' . esc_html__( 'Belum ada stok.', 'pikat-inventaris' ) . '</p>';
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
					tombol( alamat( 'barang', array( 'tampil' => 'ubah', 'id' => $unit->id ) ), __( 'Ubah', 'pikat-inventaris' ) );
				}
				if ( $jenis_aktif ) {
					tombol( alamat( 'barang', array( 'tampil' => 'tambah', 'dari' => $unit->id ) ), __( 'Duplikat', 'pikat-inventaris' ) );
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
		<h1><?php /* translators: %s: nama jenis. */ echo esc_html( sprintf( __( 'Arsipkan %s?', 'pikat-inventaris' ), $jenis->nama ) ); ?></h1>
		<p><?php esc_html_e( 'Jenis ini tidak bisa diubah atau ditambah unitnya lagi, dan namanya tidak bisa dipakai jenis lain. Unit dan riwayatnya tetap ada di Arsip.', 'pikat-inventaris' ); ?></p>
		<?php buka_form( 'pikat_arsipkan_jenis', array( 'id' => $id ) ); ?>
			<div class="pikat-deret">
				<button type="submit" class="pikat-tombol pikat-bahaya"><?php esc_html_e( 'Ya, arsipkan', 'pikat-inventaris' ); ?></button>
				<?php tombol( alamat_jenis( $id ), __( 'Tidak jadi', 'pikat-inventaris' ) ); ?>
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
		<h1><?php echo $id ? esc_html__( 'Ubah barang', 'pikat-inventaris' ) : esc_html__( 'Tambah barang', 'pikat-inventaris' ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<?php buka_form( 'pikat_simpan_jenis', array( 'id' => $id ), true ); ?>
			<div class="pikat-form">
				<div>
					<?php isian_foto( __( 'Bisa dilihat semua orang. Foto barangnya saja.', 'pikat-inventaris' ), ! empty( $lama['foto_dipilih'] ), $jenis ); ?>
					<?php if ( $jenis && $jenis->foto_id ) : ?>
					<label class="pikat-centang"><input type="checkbox" name="hapus_foto" value="1"> <?php esc_html_e( 'Hapus foto ini', 'pikat-inventaris' ); ?></label>
					<?php endif; ?>
				</div>
				<div>
					<div class="pikat-isi">
						<label for="pikat-nama"><?php esc_html_e( 'Nama barang', 'pikat-inventaris' ); ?></label>
						<input type="text" id="pikat-nama" name="nama" maxlength="191" required value="<?php echo esc_attr( $isian['nama'] ); ?>">
						<?php if ( $id ) : ?>
						<p class="pikat-redup"><?php esc_html_e( 'Kalau diganti, nama semua unitnya ikut berubah.', 'pikat-inventaris' ); ?></p>
						<?php endif; ?>
					</div>
					<div class="pikat-dua">
						<div class="pikat-isi">
							<label for="pikat-kategori_id"><?php esc_html_e( 'Kategori', 'pikat-inventaris' ); ?></label>
							<select name="kategori_id" id="pikat-kategori_id">
								<option value="0"><?php esc_html_e( 'Tanpa kategori', 'pikat-inventaris' ); ?></option>
								<?php foreach ( Kategori\daftar() as $kategori ) : ?>
								<option value="<?php echo (int) $kategori->id; ?>" <?php selected( (int) $kategori->id, (int) $isian['kategori_id'] ); ?>><?php echo esc_html( $kategori->nama ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="pikat-isi">
							<label for="pikat-merek"><?php esc_html_e( 'Merek (opsional)', 'pikat-inventaris' ); ?></label>
							<input type="text" id="pikat-merek" name="merek" maxlength="191" value="<?php echo esc_attr( $isian['merek'] ); ?>">
						</div>
					</div>
					<?php if ( ! $tetap ) : ?>
					<fieldset class="pikat-isi" id="pikat-cara-catat">
						<legend><?php esc_html_e( 'Dicatat sebagai', 'pikat-inventaris' ); ?></legend>
						<label class="pikat-centang"><input type="radio" name="cara_catat" value="unit" <?php checked( 'unit', $cara ); ?>> <?php esc_html_e( 'Alat yang dipinjam dan kembali', 'pikat-inventaris' ); ?></label>
						<label class="pikat-centang"><input type="radio" name="cara_catat" value="jumlah" <?php checked( 'jumlah', $cara ); ?>> <?php esc_html_e( 'Barang habis pakai', 'pikat-inventaris' ); ?></label>
						<p class="pikat-redup"><?php esc_html_e( 'Tidak bisa diganti lagi setelah ada unit, stok, atau pengajuannya.', 'pikat-inventaris' ); ?></p>
					</fieldset>
					<?php endif; ?>
					<?php if ( ! $tetap || 'unit' === $cara ) : ?>
					<div data-cara="unit">
						<fieldset class="pikat-isi">
							<legend><?php esc_html_e( 'Kelengkapan yang ikut dipinjam', 'pikat-inventaris' ); ?></legend>
							<?php isian_kelengkapan( $isian['kelengkapan'] ); ?>
							<?php if ( $id ) : ?>
							<p class="pikat-redup"><?php esc_html_e( 'Untuk unit berikutnya. Unit yang sudah ada tidak ikut berubah.', 'pikat-inventaris' ); ?></p>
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
						<label for="pikat-spesifikasi"><?php esc_html_e( 'Spesifikasi (opsional)', 'pikat-inventaris' ); ?></label>
						<textarea id="pikat-spesifikasi" name="spesifikasi" rows="2" maxlength="5000"><?php echo esc_textarea( $isian['spesifikasi'] ); ?></textarea>
					</div>
					<?php isian_pengajuan( $isian ); ?>
					<div class="pikat-deret">
						<button type="submit" class="pikat-tombol pikat-utama" id="pikat-simpan" data-satu="<?php esc_attr_e( 'Simpan barang', 'pikat-inventaris' ); ?>" data-banyak="<?php /* translators: %d: jumlah unit. Tandanya diisi JavaScript. */ esc_attr_e( 'Simpan barang dan %d unit', 'pikat-inventaris' ); ?>"><?php esc_html_e( 'Simpan barang', 'pikat-inventaris' ); ?></button>
						<?php tombol( $id ? alamat_jenis( $id ) : alamat( 'barang' ), __( 'Batal', 'pikat-inventaris' ) ); ?>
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
			<p><?php esc_html_e( 'Belum ada tempat, jadi unitnya belum bisa ditambah.', 'pikat-inventaris' ); ?> <a href="<?php echo esc_url( alamat( 'tempat' ) ); ?>"><?php esc_html_e( 'Tambah tempat dulu', 'pikat-inventaris' ); ?></a></p>
		</div>
		<?php
		return;
	}
	?>
	<div class="pikat-dua">
		<div class="pikat-isi">
			<label for="pikat-jumlah_unit"><?php esc_html_e( 'Jumlah unit', 'pikat-inventaris' ); ?></label>
			<input type="number" id="pikat-jumlah_unit" name="jumlah_unit" min="0" max="<?php echo (int) Unit\UNIT_SEKALIGUS; ?>" required value="<?php echo (int) $isian['jumlah_unit']; ?>">
			<p class="pikat-redup"><?php /* translators: %d: jumlah unit terbanyak. */ echo esc_html( sprintf( __( 'Paling banyak %d. Isi 0 kalau unitnya menyusul.', 'pikat-inventaris' ), Unit\UNIT_SEKALIGUS ) ); ?></p>
		</div>
		<div class="pikat-isi">
			<label for="pikat-nomor"><?php esc_html_e( 'Nomor pertama', 'pikat-inventaris' ); ?></label>
			<input type="text" id="pikat-nomor" name="nomor" maxlength="100" placeholder="RTR-01" value="<?php echo esc_attr( $isian['nomor'] ); ?>">
			<?php petunjuk_nomor(); ?>
		</div>
	</div>
	<div class="pikat-isi">
		<label for="pikat-tempat_asal_id"><?php esc_html_e( 'Tempat asal', 'pikat-inventaris' ); ?></label>
		<?php pilihan_tempat( 'tempat_asal_id', (int) $isian['tempat_asal_id'], __( 'Pilih tempat', 'pikat-inventaris' ), false ); ?>
	</div>
	<?php
}

/** Tanpa JavaScript, isian ini tampil bersama isian unit. Server hanya membaca yang sesuai pilihannya. */
function isian_habis_pakai( array $isian, int $id ): void {
	?>
	<div class="pikat-isi">
		<label for="pikat-satuan"><?php esc_html_e( 'Satuan, untuk barang habis pakai', 'pikat-inventaris' ); ?></label>
		<input type="text" id="pikat-satuan" name="satuan" maxlength="30" placeholder="<?php esc_attr_e( 'Misalnya meter atau buah', 'pikat-inventaris' ); ?>" value="<?php echo esc_attr( $isian['satuan'] ); ?>">
		<?php if ( $id ) : ?>
		<p class="pikat-redup"><?php esc_html_e( 'Mengganti satuan hanya mengganti tulisannya. Angka stoknya tidak ikut dihitung ulang.', 'pikat-inventaris' ); ?></p>
		<?php endif; ?>
	</div>
	<?php
	if ( $id || ! Tempat\daftar( true ) ) {
		return;
	}
	?>
	<div class="pikat-dua">
		<div class="pikat-isi">
			<label for="pikat-stok_awal"><?php esc_html_e( 'Stok awal', 'pikat-inventaris' ); ?></label>
			<?php isian_jumlah( 'stok_awal', (string) $isian['stok_awal'], 1, false ); ?>
			<p class="pikat-redup"><?php esc_html_e( 'Kosongkan kalau stoknya menyusul.', 'pikat-inventaris' ); ?></p>
		</div>
		<div class="pikat-isi">
			<label for="pikat-batas_menipis"><?php esc_html_e( 'Tandai menipis kalau kurang dari', 'pikat-inventaris' ); ?></label>
			<?php isian_jumlah( 'batas_menipis', (string) $isian['batas_menipis'], 0, false ); ?>
			<p class="pikat-redup"><?php esc_html_e( 'Kosongkan kalau tidak perlu diawasi.', 'pikat-inventaris' ); ?></p>
		</div>
	</div>
	<div class="pikat-isi">
		<label for="pikat-tempat_stok_id"><?php esc_html_e( 'Tempat menyimpan stok', 'pikat-inventaris' ); ?></label>
		<?php pilihan_tempat( 'tempat_stok_id', (int) $isian['tempat_stok_id'], __( 'Pilih tempat', 'pikat-inventaris' ), false ); ?>
	</div>
	<?php
}

/** Diganti barang.js menjadi deretan nomor yang sebenarnya. */
function petunjuk_nomor(): void {
	printf(
		'<p class="pikat-redup" id="pikat-nomor-jadi" data-jadi="%s">%s</p>',
		/* translators: 1: nomor pertama, 2: nomor terakhir. Tandanya diisi JavaScript. */
		esc_attr__( 'Jadi %1$s sampai %2$s', 'pikat-inventaris' ),
		esc_html__( 'Seperti di label alatnya. Unit berikutnya otomatis berurutan.', 'pikat-inventaris' )
	);
}

function isian_pengajuan( array $isian ): void {
	?>
	<div class="pikat-dua">
		<div class="pikat-isi">
			<label for="pikat-izin"><?php esc_html_e( 'Siapa yang boleh mengajukan', 'pikat-inventaris' ); ?></label>
			<select name="izin" id="pikat-izin">
				<?php foreach ( Jenis\IZIN as $kode ) : ?>
				<option value="<?php echo esc_attr( $kode ); ?>" <?php selected( $kode, $isian['izin'] ); ?>><?php echo esc_html( Jenis\nama_izin( $kode ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<p class="pikat-redup"><?php esc_html_e( 'Barang yang tidak bisa diajukan tidak tampil di katalog peminjam. Petugas tetap bisa menyerahkannya.', 'pikat-inventaris' ); ?></p>
		</div>
		<div class="pikat-isi">
			<label for="pikat-maks_per_orang"><?php esc_html_e( 'Paling banyak per orang (opsional)', 'pikat-inventaris' ); ?></label>
			<input type="number" id="pikat-maks_per_orang" name="maks_per_orang" min="1" max="<?php echo (int) Jenis\MAKS_PER_ORANG; ?>" value="<?php echo esc_attr( $isian['maks_per_orang'] ); ?>">
			<p class="pikat-redup"><?php /* translators: %d: jumlah unit. */ echo esc_html( sprintf( __( 'Kalau kosong, batasnya %d untuk alat. Barang habis pakai tidak dibatasi.', 'pikat-inventaris' ), Pengaturan\batas_per_jenis() ) ); ?></p>
		</div>
	</div>
	<?php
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
			<input type="text" name="kelengkapan[<?php echo (int) $i; ?>][nama]" maxlength="191" value="<?php echo esc_attr( $barang['nama'] ); ?>" placeholder="<?php esc_attr_e( 'Misalnya adaptor', 'pikat-inventaris' ); ?>"
				aria-label="<?php /* translators: %d: nomor baris. */ echo esc_attr( sprintf( __( 'Nama kelengkapan %d', 'pikat-inventaris' ), $i + 1 ) ); ?>">
			<input type="number" name="kelengkapan[<?php echo (int) $i; ?>][jumlah]" min="1" max="<?php echo (int) Unit\JUMLAH_MAKSIMAL; ?>" value="<?php echo (int) $barang['jumlah']; ?>"
				aria-label="<?php /* translators: %d: nomor baris. */ echo esc_attr( sprintf( __( 'Jumlah kelengkapan %d', 'pikat-inventaris' ), $i + 1 ) ); ?>">
			<?php // Butuh JavaScript, jadi baru ditampilkan oleh barang.js. ?>
			<button type="button" class="pikat-tombol" hidden aria-label="<?php /* translators: %d: nomor baris. */ echo esc_attr( sprintf( __( 'Hapus kelengkapan %d', 'pikat-inventaris' ), $i + 1 ) ); ?>">&times;</button>
		</div>
		<?php
	endforeach;
	echo '</div>';
	printf( '<button type="button" class="pikat-tombol" id="pikat-tambah-keping" hidden>%s</button>', esc_html__( 'Tambah kelengkapan', 'pikat-inventaris' ) );
	echo '<p class="pikat-redup" id="pikat-petunjuk-keping">' . esc_html__( 'Kosongkan namanya untuk menghapus. Kalau barisnya kurang, simpan dulu lalu buka lagi.', 'pikat-inventaris' ) . '</p>';
}
