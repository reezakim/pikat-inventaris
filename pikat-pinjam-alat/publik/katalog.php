<?php
/**
 * Barang dari sisi peminjam: memilih jenis dan jumlahnya, lalu mengisi pengajuan.
 */

namespace Pikat\Publik;

use Pikat\Admin;
use Pikat\Akun;
use Pikat\Jenis;
use Pikat\Penahanan;
use Pikat\Pendaftaran;
use Pikat\Peminjam;
use Pikat\Pengajuan;
use Pikat\Stok;
use Pikat\Teks;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

function halaman_katalog(): void {
	$pendaftaran = Pendaftaran\milik_sekarang();
	// Yang belum diterima melihat katalog golongan Anggota, karena itu golongannya nanti (P-4).
	$orang = $pendaftaran ? (object) array( 'golongan' => Peminjam\GOLONGAN[0] ) : peminjam_atau_penjelasan();
	if ( ! $orang ) {
		return;
	}
	$semua = Jenis\katalog( $orang->golongan );
	$sebab = $pendaftaran ? sebab_belum_diterima( $pendaftaran ) : Penahanan\sebab( $orang );
	// Yang tertahan tetap bisa melihat barangnya, tapi tidak bisa memilih apa pun (W-4).
	$pilihan = $sebab ? array() : array_intersect_key( pilihan_alamat(), array_column( $semua, null, 'id' ) );
	if ( $pilihan && 'ajukan' === Admin\kata_alamat( 'tampil' ) ) {
		tampilkan_form_ajukan( $orang, $semua, $pilihan );
	} else {
		tampilkan_katalog( $orang, $semua, $pilihan, $sebab );
	}
}

/** Akun peminjam belum tentu punya data peminjam, misalnya karena datanya diarsipkan petugas. */
function peminjam_atau_penjelasan(): ?object {
	$orang = Akun\peminjam_sekarang();
	if ( $orang && null === $orang->diarsipkan_pada ) {
		return $orang;
	}
	?>
	<div class="pikat-halaman">
		<h1><?php esc_html_e( 'Akunmu belum bisa meminjam', 'pikat-pinjam-alat' ); ?></h1>
		<p>
			<?php
			echo $orang
				? esc_html__( 'Datamu sedang diarsipkan. Hubungi petugas supaya datamu diaktifkan lagi.', 'pikat-pinjam-alat' )
				: esc_html__( 'Akunmu belum terhubung ke data peminjam. Hubungi petugas supaya dihubungkan.', 'pikat-pinjam-alat' );
			?>
		</p>
	</div>
	<?php
	return null;
}

/** @return array<int, int> */
function pilihan_alamat(): array {
	return jumlah_per_jenis( wp_unslash( $_GET['pilih'] ?? array() ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
}

/** Yang boleh dipilih di halaman. Aturan sebenarnya, termasuk yang sudah dipegang, ada di Pengajuan\ajukan(). */
function batas_pilih( object $jenis, object $orang ): int {
	if ( Jenis\habis_pakai( $jenis ) ) {
		return 'khusus' === $orang->golongan ? Stok\JUMLAH_MAKSIMAL : Jenis\batas_orang( $jenis ) ?? Stok\JUMLAH_MAKSIMAL;
	}
	return 'khusus' === $orang->golongan ? Pengajuan\UNIT_SEKALIGUS : min( Pengajuan\UNIT_SEKALIGUS, Jenis\batas_orang( $jenis ) );
}

/** Yang dihitung terhadap batas 20 hanya alatnya (S-7). */
function alat_dipilih( array $semua, array $pilihan ): int {
	return array_sum( array_diff_key( $pilihan, array_column( array_filter( $semua, 'Pikat\\Jenis\\habis_pakai' ), null, 'id' ) ) );
}

/** Satu jenis habis pakai dihitung satu barang, sama seperti Pengajuan\jumlah_barang(). */
function barang_dipilih( array $semua, array $pilihan ): int {
	return alat_dipilih( $semua, $pilihan ) + count( array_intersect_key( $pilihan, array_column( array_filter( $semua, 'Pikat\\Jenis\\habis_pakai' ), null, 'id' ) ) );
}

/** @param array $sebab Hasil Penahanan\sebab() atau sebab_belum_diterima(). Selama ada isinya, tombol Pinjam tidak tampil. */
function tampilkan_katalog( object $orang, array $semua, array $pilihan, array $sebab ): void {
	$cari     = Admin\teks_alamat( 'cari' );
	$kategori = Admin\angka_alamat( 'kategori' );
	$saringan = array_filter( array( 'cari' => rawurlencode( $cari ), 'kategori' => $kategori ) );
	$daftar   = $saringan ? Jenis\katalog( $orang->golongan, $cari, $kategori ) : $semua;
	$hitungan = Jenis\hitungan();
	_prime_post_caches( array_map( 'intval', array_filter( array_column( $daftar, 'foto_id' ) ) ), false );

	echo '<h1>' . esc_html__( 'Mau pinjam apa?', 'pikat-pinjam-alat' ) . '</h1>';
	Admin\tampilkan_pesan();
	if ( $sebab ) {
		tampilkan_sebab_tertahan( $sebab );
	}
	if ( $semua ) {
		tampilkan_cari_katalog( $semua, $pilihan, $cari, $kategori );
	}
	if ( ! $semua ) {
		Admin\daftar_kosong( __( 'Belum ada barang yang bisa diajukan.', 'pikat-pinjam-alat' ), Admin\alamat( 'pinjaman-saya' ), __( 'Lihat pinjaman saya', 'pikat-pinjam-alat' ) );
	} elseif ( ! $daftar ) {
		Admin\daftar_kosong( __( 'Tidak ada barang yang cocok.', 'pikat-pinjam-alat' ), alamat_katalog( $pilihan ), __( 'Tampilkan semua', 'pikat-pinjam-alat' ) );
	} else {
		$penuh = alat_dipilih( $semua, $pilihan ) >= Pengajuan\UNIT_SEKALIGUS;
		echo '<ul class="pikat-kisi">';
		foreach ( $daftar as $jenis ) {
			kartu_barang( $jenis, $orang, $hitungan[ (int) $jenis->id ] ?? array( 'tersedia' => 0, 'kembali' => null ), $pilihan, $saringan, ! $sebab, $penuh );
		}
		echo '</ul>';
	}
	if ( $pilihan ) {
		?>
		<div class="pikat-keranjang">
			<span><?php /* translators: %s: jumlah barang, sudah tebal. */ printf( esc_html__( '%s dipilih', 'pikat-pinjam-alat' ), '<strong>' . esc_html( sprintf( /* translators: %d: jumlah barang. */ __( '%d barang', 'pikat-pinjam-alat' ), barang_dipilih( $semua, $pilihan ) ) ) . '</strong>' ); ?></span>
			<?php Admin\tombol( alamat_katalog( $pilihan, array( 'tampil' => 'ajukan' ) ), __( 'Isi pengajuan', 'pikat-pinjam-alat' ) ); ?>
		</div>
		<?php
	}
}

function tampilkan_sebab_tertahan( array $sebab ): void {
	if ( 'pendaftaran' === $sebab[0]['kode'] ) {
		Admin\kotak_pesan( 'warning', $sebab[0]['teks'] );
		return;
	}
	echo '<div class="pikat-pesan pikat-pesan-warning"><p>' . esc_html__( 'Kamu belum bisa mengajukan.', 'pikat-pinjam-alat' ) . '</p><ul class="pikat-poin">';
	foreach ( $sebab as $satu ) {
		echo '<li>' . esc_html( $satu['teks'] ) . '</li>';
	}
	echo '</ul></div>';
}

function tampilkan_cari_katalog( array $semua, array $pilihan, string $cari, int $kategori ): void {
	$nama_kategori = array_filter( array_column( $semua, 'kategori', 'kategori_id' ) );
	asort( $nama_kategori );
	Admin\buka_form_cari( 'katalog', array(), 'pikat-cari pikat-cari-katalog' );
	foreach ( $pilihan as $id => $jumlah ) {
		printf( '<input type="hidden" name="pilih[%d]" value="%d">', (int) $id, (int) $jumlah );
	}
	?>
		<label class="pikat-sembunyi" for="pikat-cari"><?php esc_html_e( 'Cari barang', 'pikat-pinjam-alat' ); ?></label>
		<input type="search" id="pikat-cari" name="cari" value="<?php echo esc_attr( $cari ); ?>" placeholder="<?php esc_attr_e( 'Nama atau merek', 'pikat-pinjam-alat' ); ?>">
		<?php if ( $nama_kategori ) : ?>
		<label class="pikat-sembunyi" for="pikat-kategori"><?php esc_html_e( 'Kategori', 'pikat-pinjam-alat' ); ?></label>
		<select id="pikat-kategori" name="kategori">
			<option value="0"><?php esc_html_e( 'Semua kategori', 'pikat-pinjam-alat' ); ?></option>
			<?php foreach ( $nama_kategori as $id => $nama ) : ?>
			<option value="<?php echo (int) $id; ?>" <?php selected( (int) $id, $kategori ); ?>><?php echo esc_html( $nama ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php endif; ?>
		<button type="submit" class="pikat-tombol"><?php esc_html_e( 'Cari', 'pikat-pinjam-alat' ); ?></button>
	<?php
	Admin\tutup_form();
}

/**
 * @param array $hitungan Lihat Jenis\hitungan(). Tidak memuat nama siapa pun (J-4), dan tanda
 *                        menipisnya tidak ditampilkan ke peminjam.
 * @param bool  $penuh    Alat yang dipilih sudah sebanyak batas satu pengajuan.
 */
function kartu_barang( object $jenis, object $orang, array $hitungan, array $pilihan, array $saringan, bool $bisa, bool $penuh ): void {
	$id      = (int) $jenis->id;
	$dipilih = $pilihan[ $id ] ?? 0;
	?>
	<li class="pikat-barang<?php echo $hitungan['tersedia'] ? '' : ' pikat-habis'; ?>" id="pikat-barang-<?php echo (int) $id; ?>">
		<?php gambar_jenis( $jenis, 'medium' ); ?>
		<h2><?php echo esc_html( $jenis->nama ); ?></h2>
		<p class="pikat-redup"><?php echo esc_html( (string) $jenis->merek ); ?></p>
		<?php if ( $hitungan['tersedia'] ) : ?>
		<p class="pikat-ada"><?php /* translators: %s: jumlah, beserta satuannya untuk barang habis pakai. */ echo esc_html( sprintf( __( 'Tersedia %s', 'pikat-pinjam-alat' ), Teks\jumlah( $hitungan['tersedia'], $hitungan['satuan'] ?? null ) ) ); ?></p>
		<?php else : ?>
		<p><?php esc_html_e( 'Sedang habis', 'pikat-pinjam-alat' ); ?></p>
			<?php if ( ! empty( $hitungan['kembali'] ) ) : ?>
		<p class="pikat-redup"><?php /* translators: %s: perkiraan waktu kembali. */ echo esc_html( sprintf( __( 'Kembali %s', 'pikat-pinjam-alat' ), Waktu\tampil_kalimat( $hitungan['kembali'] ) ) ); ?></p>
			<?php endif; ?>
		<?php endif; ?>
		<?php
		$alamat = static fn( int $jumlah ) => alamat_katalog( array_filter( array( $id => $jumlah ) + $pilihan ), $saringan ) . '#pikat-barang-' . $id;
		if ( Jenis\habis_pakai( $jenis ) ) {
			tombol_ambil( $jenis, (bool) $dipilih, $bisa && $hitungan['tersedia'], $alamat );
		} elseif ( $dipilih ) {
			$tambah = $dipilih < batas_pilih( $jenis, $orang ) && ! $penuh;
			echo '<div class="pikat-langkah">';
			/* translators: %s: nama jenis. */
			printf( '<a class="pikat-tombol" href="%s" aria-label="%s">&minus;</a>', esc_url( $alamat( $dipilih - 1 ) ), esc_attr( sprintf( __( 'Kurangi %s', 'pikat-pinjam-alat' ), $jenis->nama ) ) );
			printf( '<strong>%d</strong>', (int) $dipilih );
			if ( $tambah ) {
				/* translators: %s: nama jenis. */
				printf( '<a class="pikat-tombol" href="%s" aria-label="%s">+</a>', esc_url( $alamat( $dipilih + 1 ) ), esc_attr( sprintf( __( 'Tambah %s', 'pikat-pinjam-alat' ), $jenis->nama ) ) );
			} else {
				echo '<span class="pikat-redup">' . esc_html__( 'Paling banyak', 'pikat-pinjam-alat' ) . '</span>';
			}
			echo '</div>';
		} elseif ( $bisa && $hitungan['tersedia'] && ! $penuh ) {
			/* translators: %s: nama jenis. */
			printf( '<a class="pikat-tombol pikat-utama" href="%s" aria-label="%s">%s</a>', esc_url( $alamat( 1 ) ), esc_attr( sprintf( __( 'Pinjam %s', 'pikat-pinjam-alat' ), $jenis->nama ) ), esc_html__( 'Pinjam', 'pikat-pinjam-alat' ) );
		}
		?>
	</li>
	<?php
}

/** Tanpa tombol tambah dan kurang. Jumlahnya diketik di Isi pengajuan, supaya 30 meter tidak perlu ditekan 30 kali. */
function tombol_ambil( object $jenis, bool $dipilih, bool $bisa, callable $alamat ): void {
	if ( $dipilih ) {
		echo '<div class="pikat-langkah pikat-dipilih"><strong>' . esc_html__( 'Dipilih', 'pikat-pinjam-alat' ) . '</strong> ';
		/* translators: %s: nama jenis. */
		printf( '<a href="%s" aria-label="%s">%s</a></div>', esc_url( $alamat( 0 ) ), esc_attr( sprintf( __( 'Batalkan %s', 'pikat-pinjam-alat' ), $jenis->nama ) ), esc_html__( 'Batalkan', 'pikat-pinjam-alat' ) );
	} elseif ( $bisa ) {
		/* translators: %s: nama jenis. */
		printf( '<a class="pikat-tombol pikat-utama" href="%s" aria-label="%s">%s</a>', esc_url( $alamat( 1 ) ), esc_attr( sprintf( __( 'Ambil %s', 'pikat-pinjam-alat' ), $jenis->nama ) ), esc_html__( 'Ambil', 'pikat-pinjam-alat' ) );
	}
}

function tampilkan_form_ajukan( object $orang, array $semua, array $pilihan ): void {
	$lama = Admin\isian_lama( 'pikat_ajukan' );
	$alat = alat_dipilih( $semua, $pilihan ) > 0;
	?>
	<div class="pikat-halaman">
		<h1><?php esc_html_e( 'Isi pengajuan', 'pikat-pinjam-alat' ); ?></h1>
		<?php Admin\tampilkan_pesan(); ?>
		<p class="pikat-kembali"><a href="<?php echo esc_url( alamat_katalog( $pilihan ) ); ?>"><?php esc_html_e( 'Kembali memilih barang', 'pikat-pinjam-alat' ); ?></a></p>
		<?php Admin\buka_form( 'pikat_ajukan' ); ?>
			<ul class="pikat-daftar">
				<?php
				foreach ( $semua as $jenis ) :
					if ( ! isset( $pilihan[ (int) $jenis->id ] ) ) {
						continue;
					}
					$batas = batas_pilih( $jenis, $orang );
					$habis = Jenis\habis_pakai( $jenis );
					// Angka sebesar ini hanya batas teknis, jadi tidak perlu dibaca peminjam.
					$bebas = Stok\JUMLAH_MAKSIMAL === $batas;
					?>
				<li class="pikat-baris">
					<?php gambar_jenis( $jenis ); ?>
					<label for="pikat-jumlah-<?php echo (int) $jenis->id; ?>"><strong><?php echo esc_html( $jenis->nama ); ?></strong><?php if ( ! $bebas ) : ?><br><span class="pikat-redup"><?php /* translators: %s: jumlah, beserta satuannya untuk barang habis pakai. */ echo esc_html( sprintf( __( 'Paling banyak %s', 'pikat-pinjam-alat' ), Teks\jumlah( $batas, $jenis->satuan ) ) ); ?></span><?php endif; ?></label>
					<span class="pikat-bersatuan"><input type="number" class="pikat-angka-kecil" id="pikat-jumlah-<?php echo (int) $jenis->id; ?>" name="jumlah[<?php echo (int) $jenis->id; ?>]" min="0" max="<?php echo (int) $batas; ?>" required value="<?php echo (int) $pilihan[ (int) $jenis->id ]; ?>"><?php echo $habis ? ' ' . esc_html( $jenis->satuan ) : ''; ?></span>
				</li>
				<?php endforeach; ?>
			</ul>
			<p class="pikat-redup"><?php esc_html_e( 'Isi 0 kalau barangnya tidak jadi diminta.', 'pikat-pinjam-alat' ); ?></p>
			<div class="pikat-isi">
				<label for="pikat-keperluan"><?php esc_html_e( 'Keperluan', 'pikat-pinjam-alat' ); ?></label>
				<input type="text" id="pikat-keperluan" name="keperluan" maxlength="255" required value="<?php echo esc_attr( $lama['keperluan'] ?? '' ); ?>">
			</div>
			<?php if ( $alat ) : ?>
			<div class="pikat-isi">
				<label for="pikat-tenggat"><?php esc_html_e( 'Dikembalikan paling lambat', 'pikat-pinjam-alat' ); ?></label>
				<input type="datetime-local" id="pikat-tenggat" name="tenggat" required value="<?php echo esc_attr( $lama['tenggat'] ?? '' ); ?>">
				<?php Admin\keterangan_zona(); ?>
			</div>
			<?php endif; ?>
			<button type="submit" class="pikat-tombol pikat-utama"><?php esc_html_e( 'Kirim pengajuan', 'pikat-pinjam-alat' ); ?></button>
		<?php Admin\tutup_form(); ?>
	</div>
	<?php
}
