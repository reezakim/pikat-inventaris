<?php
/**
 * Impor: unggah, lihat hasil pemeriksaannya, lalu simpan. Hanya untuk petugas.
 */

namespace Pikat\Admin;

use Pikat\Csv;
use Pikat\Impor;
use Pikat\Teks;

defined( 'ABSPATH' ) || exit;

function alamat_pratinjau( int $id, int $halaman = 1 ): string {
	return alamat( 'laporan', array( 'tampil' => 'pratinjau', 'id' => $id ) + ( $halaman > 1 ? array( 'hal' => $halaman ) : array() ) );
}

function tampilkan_form_impor(): void {
	$dipilih = isian_lama( 'pikat_unggah_impor' )['jenis'] ?? '';
	$isi     = array(
		'barang'   => __( 'Barang yang dipinjam dan kembali, satu baris per unit', 'pikat-pinjam-alat' ),
		'stok'     => __( 'Stok awal barang habis pakai, satu baris per tempat', 'pikat-pinjam-alat' ),
		'peminjam' => __( 'Peminjam, satu baris per orang', 'pikat-pinjam-alat' ),
	);
	buka_laporan( 'impor' );
	?>
		<h2><?php esc_html_e( 'Impor dari Excel', 'pikat-pinjam-alat' ); ?></h2>
		<p><?php esc_html_e( 'Isi contohnya di Excel atau Google Sheets, simpan sebagai CSV UTF-8, lalu unggah. Isinya diperiksa dulu, dan baru tersimpan setelah kamu menekan Simpan.', 'pikat-pinjam-alat' ); ?></p>
		<?php buka_form( 'pikat_unggah_impor', array(), true ); ?>
			<fieldset class="pikat-isi">
				<legend><?php esc_html_e( 'Isi berkasnya', 'pikat-pinjam-alat' ); ?></legend>
				<?php foreach ( $isi as $jenis => $teks ) : ?>
				<label class="pikat-centang"><input type="radio" name="jenis" value="<?php echo esc_attr( $jenis ); ?>" required <?php checked( $jenis, $dipilih ); ?>> <?php echo esc_html( $teks ); ?></label>
				<p class="pikat-redup">
					<?php
					/* translators: %s: daftar nama kolom. */
					echo esc_html( sprintf( __( 'Kolom wajib: %s. Boleh ditambah:', 'pikat-pinjam-alat' ), implode( ', ', Impor\KOLOM[ $jenis ]['wajib'] ) ) . ' ' . implode( ', ', Impor\KOLOM[ $jenis ]['lain'] ) . '.' );
					?>
					<a href="<?php echo esc_url( plugins_url( "assets/contoh-impor-$jenis.csv", PIKAT_FILE ) ); ?>" download><?php /* translators: %s: barang, stok, atau peminjam. */ echo esc_html( sprintf( __( 'Unduh contoh %s', 'pikat-pinjam-alat' ), Impor\nama_jenis( $jenis ) ) ); ?></a>
				</p>
				<?php endforeach; ?>
			</fieldset>
			<div class="pikat-isi">
				<label for="pikat-berkas"><?php esc_html_e( 'Berkas CSV', 'pikat-pinjam-alat' ); ?></label>
				<input type="file" id="pikat-berkas" name="berkas" accept=".csv,text/csv" required aria-describedby="pikat-berkas-bantuan">
				<p class="pikat-redup" id="pikat-berkas-bantuan">
					<?php
					/* translators: %s: jumlah baris terbanyak. */
					echo esc_html( sprintf( __( 'Paling besar 1 MB dan %s baris. Urutan kolomnya bebas. Yang sudah ada di PIKAT dilewati, tidak ditimpa.', 'pikat-pinjam-alat' ), Teks\jumlah( Csv\BARIS_MAKSIMAL ) ) );
					?>
				</p>
			</div>
			<div class="pikat-deret"><button type="submit" class="pikat-tombol pikat-utama"><?php esc_html_e( 'Periksa isinya', 'pikat-pinjam-alat' ); ?></button></div>
		<?php tutup_form(); ?>
	</div>
	<?php
}

function tampilkan_pratinjau( int $id ): void {
	$impor = Impor\milik( $id );
	if ( ! $impor ) {
		tampilkan_tidak_ditemukan( Impor\pesan_tidak_ditemukan(), alamat( 'laporan', array( 'tampil' => 'impor' ) ) );
		return;
	}
	$hasil  = Impor\periksa( $impor->jenis, $impor->baris );
	$jumlah = $hasil['jumlah'];
	buka_laporan( 'impor' );
	?>
		<h2><?php /* translators: %s: barang, stok, atau peminjam. */ echo esc_html( sprintf( __( 'Periksa impor %s', 'pikat-pinjam-alat' ), Impor\nama_jenis( $impor->jenis ) ) ); ?></h2>
		<p><strong>
			<?php
			/* translators: 1: jumlah baris baru, 2: jumlah yang dilewati, 3: jumlah yang salah. */
			echo esc_html( sprintf( __( '%1$s baru, %2$s dilewati, %3$s salah.', 'pikat-pinjam-alat' ), Teks\jumlah( $jumlah['baru'] ), Teks\jumlah( $jumlah['lewat'] ), Teks\jumlah( $jumlah['salah'] ) ) );
			?>
		</strong>
		<?php
		if ( $jumlah['salah'] ) {
			esc_html_e( 'Belum bisa disimpan. Betulkan baris yang salah di berkasnya, lalu unggah lagi.', 'pikat-pinjam-alat' );
		} elseif ( ! $jumlah['baru'] ) {
			esc_html_e( 'Semuanya sudah ada, jadi tidak ada yang perlu disimpan.', 'pikat-pinjam-alat' );
		}
		?>
		</p>
		<?php
		tampilkan_nama_baru( Impor\nama_baru( $hasil ) );
		if ( $impor->diabaikan ) {
			/* translators: %s: daftar judul kolom. */
			echo '<p>' . esc_html( sprintf( __( 'Kolom yang tidak dikenal dan diabaikan: %s.', 'pikat-pinjam-alat' ), implode( ', ', $impor->diabaikan ) ) ) . '</p>';
		}
		if ( ! $jumlah['salah'] && $jumlah['baru'] ) {
			buka_form( 'pikat_simpan_impor', array( 'id' => $id, 'sidik' => Impor\sidik( $hasil ) ) );
			/* translators: %s: jumlah baris. */
			echo '<div class="pikat-deret"><button type="submit" class="pikat-tombol pikat-utama">' . esc_html( sprintf( __( 'Simpan %s yang baru', 'pikat-pinjam-alat' ), Teks\jumlah( $jumlah['baru'] ) ) ) . '</button></div>';
			tutup_form();
		}
		buka_form( 'pikat_batal_impor', array( 'id' => $id ) );
		echo '<div class="pikat-deret"><button type="submit" class="pikat-tombol">' . esc_html__( 'Batal, pakai berkas lain', 'pikat-pinjam-alat' ) . '</button></div>';
		tutup_form();
		tampilkan_baris_impor( $impor, $hasil['baris'] );
		?>
	</div>
	<?php
}

/** Disebut semua, supaya salah ketik seperti "Lab Jaringn" ketahuan sebelum disimpan (L-9). */
function tampilkan_nama_baru( array $nama ): void {
	$label = array(
		'kategori' => __( 'Kategori baru', 'pikat-pinjam-alat' ),
		'tempat'   => __( 'Tempat baru', 'pikat-pinjam-alat' ),
		'jenis'    => __( 'Jenis baru', 'pikat-pinjam-alat' ),
	);
	if ( ! array_filter( $nama ) ) {
		return;
	}
	echo '<h3>' . esc_html__( 'Yang akan dibuatkan', 'pikat-pinjam-alat' ) . '</h3><p>' . esc_html__( 'Belum ada di PIKAT. Kalau ada yang salah ketik, betulkan dulu di berkasnya.', 'pikat-pinjam-alat' ) . '</p><dl class="pikat-rincian">';
	foreach ( array_filter( $nama ) as $tabel => $daftar ) {
		baris_rincian( $label[ $tabel ] . ' (' . count( $daftar ) . ')', implode( "\n", $daftar ) );
	}
	echo '</dl>';
}

function tampilkan_baris_impor( object $impor, array $baris ): void {
	$isi     = array_column( $impor->baris, 'isi', 'no' );
	$urutan  = array( 'salah' => 0, 'baru' => 1, 'lewat' => 2 );
	$label   = array(
		'salah' => array( 'rusak', __( 'Salah', 'pikat-pinjam-alat' ) ),
		'baru'  => array( 'tersedia', __( 'Baru', 'pikat-pinjam-alat' ) ),
		'lewat' => array( 'diarsipkan', __( 'Dilewati', 'pikat-pinjam-alat' ) ),
	);
	$semua   = (int) ceil( count( $baris ) / Impor\PER_HALAMAN );
	$halaman = min( $semua, max( 1, angka_alamat( 'hal' ) ) );
	usort( $baris, static fn( $a, $b ) => array( $urutan[ $a['hasil'] ], $a['no'] ) <=> array( $urutan[ $b['hasil'] ], $b['no'] ) );

	echo '<h3>' . esc_html__( 'Isi berkasnya', 'pikat-pinjam-alat' ) . '</h3><ul class="pikat-daftar">';
	foreach ( array_slice( $baris, ( $halaman - 1 ) * Impor\PER_HALAMAN, Impor\PER_HALAMAN ) as $satu ) {
		$kolom = array_filter( array_map( 'Pikat\\Teks\\bersihkan', $isi[ $satu['no'] ] ), static fn( $t ) => '' !== $t );
		$judul = array_shift( $kolom );
		?>
		<li class="pikat-baris pikat-polos">
			<div>
				<p><strong><?php /* translators: 1: nomor baris, 2: isi kolom pertamanya. */ echo esc_html( sprintf( __( 'Baris %1$d: %2$s', 'pikat-pinjam-alat' ), $satu['no'], $judul ) ); ?></strong></p>
				<?php foreach ( array( ...$satu['sebab'], ...$satu['peringatan'] ) as $teks ) : ?>
				<p><?php echo esc_html( $teks ); ?></p>
				<?php endforeach; ?>
				<?php if ( $kolom ) : ?>
				<p class="pikat-redup"><?php echo esc_html( implode( ', ', array_map( static fn( $k, $t ) => str_replace( '_', ' ', $k ) . ': ' . mb_strimwidth( $t, 0, HURUF_RINGKASAN, '...' ), array_keys( $kolom ), $kolom ) ) ); ?></p>
				<?php endif; ?>
			</div>
			<span class="pikat-status pikat-status-<?php echo esc_attr( $label[ $satu['hasil'] ][0] ); ?>"><?php echo esc_html( $label[ $satu['hasil'] ][1] ); ?></span>
		</li>
		<?php
	}
	echo '</ul>';
	tampilkan_pindah_halaman( $halaman, $semua, static fn( int $hal ): string => alamat_pratinjau( $impor->id, $hal ) );
}
