<?php
/**
 * Halaman Stok: saldo barang habis pakai per tempat, dan riwayatnya.
 */

namespace Pikat\Admin;

use Pikat\Jenis;
use Pikat\Peminjam;
use Pikat\Stok;
use Pikat\Teks;

use function Pikat\Publik\gambar_jenis;

defined( 'ABSPATH' ) || exit;

function halaman_stok(): void {
	$id = angka_alamat( 'id' );
	switch ( kata_alamat( 'tampil' ) ) {
		case 'tambah':
			tampilkan_form_stok_masuk( $id, angka_alamat( 'jenis_id' ) );
			break;
		case 'lihat':
			tampilkan_stok( $id );
			break;
		case 'keluar':
			tampilkan_form_stok_keluar( $id );
			break;
		case 'koreksi':
			tampilkan_form_koreksi( $id );
			break;
		default:
			tampilkan_daftar_stok();
	}
}

/** @param array $tambahan Misalnya hal, untuk halaman riwayat berikutnya. */
function alamat_stok( int $id, string $tampil = 'lihat', array $tambahan = array() ): string {
	return alamat( 'stok', array( 'tampil' => $tampil, 'id' => $id ) + $tambahan );
}

/** Tulisannya selalu ada, warnanya hanya bantuan. */
function label_stok( object $stok ): void {
	$tanda = Stok\tanda( $stok );
	if ( '' !== $tanda ) {
		printf( ' <span class="pikat-status pikat-status-%s">%s</span>', esc_attr( $tanda ), esc_html( Stok\nama_tanda( $tanda ) ) );
	}
}

/** Janjinya per jenis, bukan per tempat, karena petugas baru memilih tempatnya saat menyerahkan. */
function kalimat_dijanjikan( int $dijanjikan, ?string $satuan ): string {
	/* translators: %s: jumlah beserta satuannya. */
	return sprintf( __( '%s dijanjikan ke peminjam, dari semua tempat', 'pikat-pinjam-alat' ), Teks\jumlah( $dijanjikan, $satuan ) );
}

function tampilkan_daftar_stok(): void {
	$menipis  = 'menipis' === kata_alamat( 'saring' );
	$cari     = teks_alamat( 'cari' );
	$daftar   = Stok\daftar( $menipis, $cari );
	$hitungan = Stok\hitungan();
	_prime_post_caches( array_map( 'intval', array_filter( array_column( $daftar, 'foto_id' ) ) ), false );
	?>
	<div class="pikat-halaman">
		<div class="pikat-judul">
			<h1><?php esc_html_e( 'Stok', 'pikat-pinjam-alat' ); ?></h1>
			<?php tombol( alamat( 'stok', array( 'tampil' => 'tambah' ) ), __( 'Tambah stok', 'pikat-pinjam-alat' ), true ); ?>
		</div>
		<?php
		tampilkan_pesan();
		echo '<div class="pikat-alat">';
		/* translators: %d: jumlah stok yang menipis. */
		tampilkan_saringan( 'stok', array( '' => __( 'Semua', 'pikat-pinjam-alat' ), 'menipis' => sprintf( __( 'Menipis (%d)', 'pikat-pinjam-alat' ), Stok\jumlah_menipis() ) ), $menipis ? 'menipis' : '' );
		kotak_cari( 'stok', $menipis ? 'menipis' : '', $cari, __( 'Nama barang atau tempat', 'pikat-pinjam-alat' ) );
		echo '</div>';

		if ( ! $daftar ) :
			if ( '' !== $cari ) {
				daftar_kosong( __( 'Tidak ada stok yang cocok.', 'pikat-pinjam-alat' ), alamat( 'stok' ), __( 'Tampilkan semua', 'pikat-pinjam-alat' ) );
			} elseif ( $menipis ) {
				daftar_kosong( __( 'Tidak ada yang menipis.', 'pikat-pinjam-alat' ), alamat( 'stok' ), __( 'Tampilkan semua', 'pikat-pinjam-alat' ) );
			} else {
				daftar_kosong( __( 'Belum ada barang habis pakai, misalnya kabel per meter atau konektor.', 'pikat-pinjam-alat' ), alamat( 'barang', array( 'tampil' => 'tambah-jenis' ) ), __( 'Tambah barang', 'pikat-pinjam-alat' ) );
			}
			?>
		<?php else : ?>
		<ul class="pikat-daftar">
			<?php
			foreach ( $daftar as $stok ) :
				$janji = $hitungan[ (int) $stok->jenis_id ]['dijanjikan'] ?? 0;
				?>
			<li class="pikat-baris">
				<?php gambar_jenis( $stok ); ?>
				<?php if ( null === $stok->id ) : ?>
				<div>
					<p><strong><?php echo esc_html( $stok->nama ); ?></strong></p>
					<p><?php esc_html_e( 'Belum ada stok', 'pikat-pinjam-alat' ); ?></p>
				</div>
					<?php tombol( alamat( 'stok', array( 'tampil' => 'tambah', 'jenis_id' => $stok->jenis_id ) ), __( 'Tambah stok', 'pikat-pinjam-alat' ) ); ?>
				<?php else : ?>
				<div>
					<p><strong><a href="<?php echo esc_url( alamat_stok( (int) $stok->id ) ); ?>"><?php echo esc_html( $stok->nama ); ?></a></strong> <span class="pikat-redup"><?php echo esc_html( $stok->tempat ); ?></span></p>
					<p><?php echo esc_html( Teks\jumlah( (int) $stok->jumlah, $stok->satuan ) ); ?><?php label_stok( $stok ); ?></p>
					<?php if ( $janji ) : ?>
					<p class="pikat-redup"><?php echo esc_html( kalimat_dijanjikan( $janji, $stok->satuan ) ); ?></p>
					<?php endif; ?>
				</div>
					<?php tombol( alamat_stok( (int) $stok->id, 'keluar' ), __( 'Keluarkan', 'pikat-pinjam-alat' ) ); ?>
				<?php endif; ?>
			</li>
			<?php endforeach; ?>
		</ul>
		<?php endif; ?>
	</div>
	<?php
}

function stok_atau_pesan( int $id ): ?object {
	$stok = Stok\ambil( $id );
	if ( ! $stok ) {
		tampilkan_tidak_ditemukan( Stok\pesan_tidak_ada(), alamat( 'stok' ) );
	}
	return $stok;
}

function judul_stok( object $stok ): string {
	/* translators: 1: nama barang, 2: nama tempat. */
	return sprintf( __( '%1$s di %2$s', 'pikat-pinjam-alat' ), $stok->nama, $stok->tempat );
}

function tampilkan_stok( int $id ): void {
	$stok = stok_atau_pesan( $id );
	if ( ! $stok ) {
		return;
	}
	$lama  = isian_lama( 'pikat_stok_batas' );
	$janji = Stok\dijanjikan( (int) $stok->jenis_id );
	$aktif = null === $stok->diarsipkan_pada;
	?>
	<div class="pikat-halaman">
		<h1><?php echo esc_html( judul_stok( $stok ) ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<p class="pikat-kembali"><a href="<?php echo esc_url( alamat( 'stok' ) ); ?>"><?php esc_html_e( 'Kembali ke daftar stok', 'pikat-pinjam-alat' ); ?></a></p>
		<dl class="pikat-rincian">
			<?php
			baris_rincian(
				__( 'Saldo', 'pikat-pinjam-alat' ),
				static function () use ( $stok ): void {
					echo esc_html( Teks\jumlah( (int) $stok->jumlah, $stok->satuan ) );
					label_stok( $stok );
				}
			);
			baris_rincian( __( 'Dijanjikan', 'pikat-pinjam-alat' ), $janji ? kalimat_dijanjikan( $janji, $stok->satuan ) : null );
			baris_rincian( __( 'Barang', 'pikat-pinjam-alat' ), static fn() => printf( '<a href="%s">%s</a>', esc_url( alamat_jenis( (int) $stok->jenis_id ) ), esc_html( $stok->nama ) ) );
			baris_rincian( __( 'Tempat', 'pikat-pinjam-alat' ), (int) $stok->tempat_aktif ? $stok->tempat : /* translators: %s: nama tempat. */ sprintf( __( '%s, tidak dipakai lagi', 'pikat-pinjam-alat' ), $stok->tempat ) );
			?>
		</dl>
		<?php if ( $aktif ) : ?>
		<div class="pikat-deret">
			<?php
			if ( (int) $stok->tempat_aktif ) {
				tombol( alamat_stok( $id, 'tambah' ), __( 'Tambah stok', 'pikat-pinjam-alat' ), true );
			}
			tombol( alamat_stok( $id, 'keluar' ), __( 'Keluarkan', 'pikat-pinjam-alat' ) );
			tombol( alamat_stok( $id, 'koreksi' ), __( 'Koreksi', 'pikat-pinjam-alat' ) );
			?>
		</div>
		<h2><?php esc_html_e( 'Batas menipis', 'pikat-pinjam-alat' ); ?></h2>
			<?php buka_form( 'pikat_stok_batas', array( 'id' => $id ) ); ?>
			<div class="pikat-isi">
				<label for="pikat-batas"><?php /* translators: %s: satuan. */ echo esc_html( sprintf( __( 'Tandai menipis kalau kurang dari (%s)', 'pikat-pinjam-alat' ), $stok->satuan ) ); ?></label>
				<?php isian_jumlah( 'batas', (string) ( $lama['batas'] ?? $stok->batas_menipis ), 0 ); ?>
				<p class="pikat-redup"><?php esc_html_e( 'Isi 0 kalau tidak perlu diawasi.', 'pikat-pinjam-alat' ); ?></p>
			</div>
			<button type="submit" class="pikat-tombol"><?php esc_html_e( 'Simpan batas', 'pikat-pinjam-alat' ); ?></button>
			<?php tutup_form(); ?>
		<?php endif; ?>
		<h2><?php esc_html_e( 'Riwayat', 'pikat-pinjam-alat' ); ?></h2>
		<?php tampilkan_riwayat_stok( $stok ); ?>
	</div>
	<?php
}

function tampilkan_riwayat_stok( object $stok ): void {
	$semua   = Stok\halaman_riwayat( (int) $stok->id );
	$halaman = min( $semua, max( 1, angka_alamat( 'hal' ) ) );
	$daftar  = Stok\riwayat( (int) $stok->id, $halaman );
	if ( ! $daftar ) {
		echo '<p>' . esc_html__( 'Belum ada yang tercatat.', 'pikat-pinjam-alat' ) . '</p>';
		return;
	}
	// Nama petugasnya disiapkan sekali ambil, supaya 50 baris tidak menjalankan 50 kueri.
	cache_users( array_unique( array_map( 'intval', array_column( $daftar, 'dibuat_oleh' ) ) ) );
	echo '<ul class="pikat-daftar">';
	foreach ( $daftar as $mutasi ) {
		?>
		<li class="pikat-baris pikat-polos">
			<div>
				<p><strong><?php echo esc_html( kalimat_mutasi( $mutasi, $stok->satuan ) ); ?></strong></p>
				<?php if ( null !== $mutasi->alasan ) : ?>
				<p><?php echo esc_html( $mutasi->alasan ); ?></p>
				<?php endif; ?>
				<p class="pikat-redup"><?php echo esc_html( oleh( $mutasi->dibuat_pada, $mutasi->dibuat_oleh ) ); ?></p>
			</div>
		</li>
		<?php
	}
	echo '</ul>';
	if ( $semua > 1 ) {
		echo '<div class="pikat-deret">';
		if ( $halaman > 1 ) {
			tombol( alamat_stok( (int) $stok->id, 'lihat', array( 'hal' => $halaman - 1 ) ), __( 'Lebih baru', 'pikat-pinjam-alat' ) );
		}
		/* translators: 1: halaman sekarang, 2: jumlah halaman. */
		echo '<span class="pikat-redup">' . esc_html( sprintf( __( 'Halaman %1$d dari %2$d', 'pikat-pinjam-alat' ), $halaman, $semua ) ) . '</span>';
		if ( $halaman < $semua ) {
			tombol( alamat_stok( (int) $stok->id, 'lihat', array( 'hal' => $halaman + 1 ) ), __( 'Lebih lama', 'pikat-pinjam-alat' ) );
		}
		echo '</div>';
	}
}

/** Misalnya "Keluar 20 meter untuk Andi, sisa 285 meter". */
function kalimat_mutasi( object $mutasi, ?string $satuan ): string {
	$banyak = Teks\jumlah( abs( (int) $mutasi->perubahan ), $satuan );
	$sisa   = Teks\jumlah( (int) $mutasi->sisa, $satuan );
	return match ( $mutasi->arah ) {
		/* translators: 1: jumlah, 2: sisa. */
		'masuk'   => sprintf( __( 'Masuk %1$s, sisa %2$s', 'pikat-pinjam-alat' ), $banyak, $sisa ),
		/* translators: 1: tanda plus atau minus, 2: jumlah, 3: sisa. */
		'koreksi' => sprintf( __( 'Koreksi %1$s%2$s, sisa %3$s', 'pikat-pinjam-alat' ), $mutasi->perubahan < 0 ? '-' : '+', $banyak, $sisa ),
		/* translators: 1: jumlah, 2: nama peminjam atau kebutuhan lab, 3: sisa. */
		default   => sprintf( __( 'Keluar %1$s untuk %2$s, sisa %3$s', 'pikat-pinjam-alat' ), $banyak, $mutasi->peminjam_nama ?? __( 'kebutuhan lab', 'pikat-pinjam-alat' ), $sisa ),
	};
}

/** Browser hanya membantu. Yang memutuskan tetap Stok\jumlah_sah(). */
function isian_jumlah( string $nama, string $nilai, int $paling_kecil = 1, bool $wajib = true ): void {
	printf(
		'<input type="number" id="pikat-%1$s" name="%1$s" min="%2$d" max="%3$d" step="1" inputmode="numeric" value="%4$s"%5$s>',
		esc_attr( $nama ),
		(int) $paling_kecil,
		(int) Stok\JUMLAH_MAKSIMAL,
		esc_attr( $nilai ),
		$wajib ? ' required' : ''
	);
}

/** @param int $id 0 kalau tempatnya belum punya stok. */
function tampilkan_form_stok_masuk( int $id, int $jenis_id ): void {
	$stok = $id ? stok_atau_pesan( $id ) : null;
	if ( $id && ! $stok ) {
		return;
	}
	$isian = isian_lama( 'pikat_stok_masuk' ) + array(
		'jenis_id'  => $stok ? (int) $stok->jenis_id : $jenis_id,
		'tempat_id' => $stok ? (int) $stok->tempat_id : 0,
		'jumlah'    => '',
		'alasan'    => '',
	);
	$pilihan = array_column( array_filter( Jenis\daftar(), 'Pikat\\Jenis\\habis_pakai' ), null, 'id' );
	?>
	<div class="pikat-halaman">
		<h1><?php esc_html_e( 'Tambah stok', 'pikat-pinjam-alat' ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<?php
		if ( ! $pilihan ) {
			daftar_kosong( __( 'Belum ada barang habis pakai.', 'pikat-pinjam-alat' ), alamat( 'barang', array( 'tampil' => 'tambah-jenis' ) ), __( 'Tambah barang', 'pikat-pinjam-alat' ) );
			echo '</div>';
			return;
		}
		if ( ! \Pikat\Tempat\daftar( true ) ) {
			daftar_kosong( __( 'Belum ada tempat yang bisa dipilih.', 'pikat-pinjam-alat' ), alamat( 'tempat' ), __( 'Tambah tempat dulu', 'pikat-pinjam-alat' ) );
			echo '</div>';
			return;
		}
		// ID stok hanya dipakai untuk kembali ke form yang sama.
		buka_form( 'pikat_stok_masuk', array( 'id' => $id ) );
		?>
			<div class="pikat-isi">
				<label for="pikat-jenis_id"><?php esc_html_e( 'Barang', 'pikat-pinjam-alat' ); ?></label>
				<select name="jenis_id" id="pikat-jenis_id" required>
					<option value=""><?php esc_html_e( 'Pilih barang', 'pikat-pinjam-alat' ); ?></option>
					<?php foreach ( $pilihan as $jenis ) : ?>
					<option value="<?php echo (int) $jenis->id; ?>" <?php selected( (int) $jenis->id, (int) $isian['jenis_id'] ); ?>><?php echo esc_html( $jenis->nama . ' (' . $jenis->satuan . ')' ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<div class="pikat-isi">
				<label for="pikat-tempat_id"><?php esc_html_e( 'Tempat', 'pikat-pinjam-alat' ); ?></label>
				<?php pilihan_tempat( 'tempat_id', (int) $isian['tempat_id'], __( 'Pilih tempat', 'pikat-pinjam-alat' ) ); ?>
			</div>
			<div class="pikat-isi">
				<label for="pikat-jumlah"><?php esc_html_e( 'Jumlah yang ditambah', 'pikat-pinjam-alat' ); ?></label>
				<?php isian_jumlah( 'jumlah', (string) $isian['jumlah'] ); ?>
			</div>
			<?php
			isian_alasan_stok( __( 'Keterangan (opsional)', 'pikat-pinjam-alat' ), (string) $isian['alasan'], false );
			tombol_simpan_stok( __( 'Tambah stok', 'pikat-pinjam-alat' ), $id );
			?>
		<?php tutup_form(); ?>
	</div>
	<?php
}

function isian_alasan_stok( string $label, string $nilai, bool $wajib = true ): void {
	printf(
		'<div class="pikat-isi"><label for="pikat-alasan">%s</label><input type="text" id="pikat-alasan" name="alasan" maxlength="255" value="%s"%s></div>',
		esc_html( $label ),
		esc_attr( $nilai ),
		$wajib ? ' required' : ''
	);
}

function tombol_simpan_stok( string $teks, int $id ): void {
	echo '<div class="pikat-deret"><button type="submit" class="pikat-tombol pikat-utama">' . esc_html( $teks ) . '</button>';
	tombol( $id ? alamat_stok( $id ) : alamat( 'stok' ), __( 'Batal', 'pikat-pinjam-alat' ) );
	echo '</div>';
}

function tampilkan_form_stok_keluar( int $id ): void {
	$stok = stok_atau_pesan( $id );
	if ( ! $stok ) {
		return;
	}
	$isian  = isian_lama( 'pikat_stok_keluar' ) + array( 'jumlah' => '', 'alasan' => '', 'untuk' => '', 'peminjam_id' => 0 );
	$janji  = Stok\dijanjikan( (int) $stok->jenis_id );
	$orang  = Peminjam\daftar();
	$satuan = $stok->satuan;
	?>
	<div class="pikat-halaman">
		<h1><?php /* translators: %s: nama barang dan tempatnya. */ echo esc_html( sprintf( __( 'Keluarkan %s', 'pikat-pinjam-alat' ), judul_stok( $stok ) ) ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<p><?php /* translators: %s: jumlah beserta satuannya. */ echo esc_html( sprintf( __( 'Saldonya %s. Barang yang dikeluarkan tidak ditagih kembali.', 'pikat-pinjam-alat' ), Teks\jumlah( (int) $stok->jumlah, $satuan ) ) ); ?></p>
		<?php if ( $janji ) : ?>
		<p><strong><?php /* translators: 1: jumlah yang dijanjikan, 2: yang masih bebas. */ echo esc_html( sprintf( __( '%1$s sudah dijanjikan ke peminjam. Yang bebas dari semua tempat %2$s.', 'pikat-pinjam-alat' ), Teks\jumlah( $janji, $satuan ), Teks\jumlah( Stok\tersedia( (int) $stok->jenis_id ), $satuan ) ) ); ?></strong></p>
		<?php endif; ?>
		<?php buka_form( 'pikat_stok_keluar', array( 'id' => $id ) ); ?>
			<div class="pikat-isi">
				<label for="pikat-jumlah"><?php /* translators: %s: satuan. */ echo esc_html( sprintf( __( 'Jumlah (%s)', 'pikat-pinjam-alat' ), $satuan ) ); ?></label>
				<?php isian_jumlah( 'jumlah', (string) $isian['jumlah'] ); ?>
			</div>
			<fieldset class="pikat-isi">
				<legend><?php esc_html_e( 'Untuk siapa?', 'pikat-pinjam-alat' ); ?></legend>
				<label class="pikat-centang"><input type="radio" name="untuk" value="lab" required <?php checked( 'lab', $isian['untuk'] ); ?>> <?php esc_html_e( 'Kebutuhan lab', 'pikat-pinjam-alat' ); ?></label>
				<?php if ( $orang ) : ?>
				<label class="pikat-centang"><input type="radio" name="untuk" value="orang" required <?php checked( 'orang', $isian['untuk'] ); ?>> <?php esc_html_e( 'Seorang peminjam', 'pikat-pinjam-alat' ); ?></label>
				<label class="pikat-sembunyi" for="pikat-peminjam_id"><?php esc_html_e( 'Peminjam', 'pikat-pinjam-alat' ); ?></label>
				<?php pilihan_peminjam( $orang, (int) $isian['peminjam_id'] ); ?>
				<p class="pikat-redup"><?php esc_html_e( 'Pilihan orangnya diabaikan kalau untuk kebutuhan lab.', 'pikat-pinjam-alat' ); ?></p>
				<?php endif; ?>
			</fieldset>
			<?php
			isian_alasan_stok( __( 'Keperluan', 'pikat-pinjam-alat' ), (string) $isian['alasan'] );
			tombol_simpan_stok( __( 'Keluarkan', 'pikat-pinjam-alat' ), $id );
			?>
		<?php tutup_form(); ?>
	</div>
	<?php
}

function tampilkan_form_koreksi( int $id ): void {
	$stok = stok_atau_pesan( $id );
	if ( ! $stok ) {
		return;
	}
	$isian = isian_lama( 'pikat_stok_koreksi' ) + array( 'jumlah' => '', 'alasan' => '' );
	?>
	<div class="pikat-halaman">
		<h1><?php /* translators: %s: nama barang dan tempatnya. */ echo esc_html( sprintf( __( 'Koreksi %s', 'pikat-pinjam-alat' ), judul_stok( $stok ) ) ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<p><?php /* translators: %s: jumlah beserta satuannya. */ echo esc_html( sprintf( __( 'Yang tercatat %s. Hitung barangnya di rak, lalu isi jumlah yang benar-benar ada, bukan selisihnya.', 'pikat-pinjam-alat' ), Teks\jumlah( (int) $stok->jumlah, $stok->satuan ) ) ); ?></p>
		<?php buka_form( 'pikat_stok_koreksi', array( 'id' => $id, 'saldo_dilihat' => $stok->jumlah ) ); ?>
			<div class="pikat-isi">
				<label for="pikat-jumlah"><?php /* translators: %s: satuan. */ echo esc_html( sprintf( __( 'Hasil hitung (%s)', 'pikat-pinjam-alat' ), $stok->satuan ) ); ?></label>
				<?php isian_jumlah( 'jumlah', (string) $isian['jumlah'], 0 ); ?>
				<p class="pikat-redup"><?php esc_html_e( 'Isi 0 kalau raknya memang kosong.', 'pikat-pinjam-alat' ); ?></p>
			</div>
			<?php
			isian_alasan_stok( __( 'Alasan', 'pikat-pinjam-alat' ), (string) $isian['alasan'] );
			tombol_simpan_stok( __( 'Simpan koreksi', 'pikat-pinjam-alat' ), $id );
			?>
		<?php tutup_form(); ?>
	</div>
	<?php
}
