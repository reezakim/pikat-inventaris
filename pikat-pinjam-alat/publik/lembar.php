<?php
/**
 * Lembar yang dicetak: halaman tersendiri tanpa menu. Dipakai petugas dan Penanggung jawab,
 * jadi nama peminjam dan catatan unit tidak pernah ditulis di berkas ini (H-6).
 */

namespace Pikat\Publik;

use Pikat\Admin;
use Pikat\Kop;
use Pikat\Laporan;
use Pikat\Teks;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

/** Pilihan yang tidak dikenal kembali ke form, supaya tidak mencetak lembar kosong. */
function lembar_diminta(): bool {
	return 'laporan' === bagian_sekarang()
		&& 'lembar' === Admin\kata_alamat( 'tampil' )
		&& 'boleh' === keadaan( 'laporan' )
		&& in_array( Admin\kata_alamat( 'bentuk' ), Laporan\BENTUK_CETAK, true )
		&& null !== tempat_lembar();
}

function tempat_lembar(): ?object {
	return array_column( Laporan\tempat_cetak(), null, 'id' )[ Admin\angka_alamat( 'tempat' ) ] ?? null;
}

function tampilkan_lembar(): void {
	$tempat = tempat_lembar();
	$bentuk = Admin\kata_alamat( 'bentuk' );
	$isi    = Laporan\isi_cetak( (int) $tempat->id );
	$kop    = Kop\ambil();
	?>
	<div class="pikat-alat-cetak">
		<a href="<?php echo esc_url( Admin\alamat( 'laporan', array( 'tampil' => 'cetak', 'tempat' => $tempat->id, 'bentuk' => $bentuk ) ) ); ?>"><?php esc_html_e( 'Kembali ke pilihan cetak', 'pikat-pinjam-alat' ); ?></a>
		<button type="button" id="pikat-cetak" hidden><?php esc_html_e( 'Cetak', 'pikat-pinjam-alat' ); ?></button>
		<p><?php esc_html_e( 'Untuk mencetak atau menyimpan PDF, tekan Ctrl+P. Di HP, buka menu browser, lalu pilih Bagikan dan Cetak. Kertasnya A4 mendatar.', 'pikat-pinjam-alat' ); ?></p>
	</div>
	<main class="pikat-lembar">
		<header class="pikat-kop">
			<?php foreach ( Kop\baris_cetak( $kop ) as $baris ) : ?>
			<p<?php echo '' === $baris ? ' class="pikat-kop-garis"' : ''; ?>><?php echo esc_html( $baris ); ?></p>
			<?php endforeach; ?>
		</header>
		<h1><?php /* translators: %s: nama tempat. */ echo esc_html( sprintf( __( 'Daftar barang di %s', 'pikat-pinjam-alat' ), $tempat->nama ) ); ?></h1>
		<p class="pikat-keterangan"><?php /* translators: %s: waktu. */ echo esc_html( sprintf( __( 'Keadaan %s', 'pikat-pinjam-alat' ), Waktu\tampil_lengkap( Waktu\sekarang() ) ) ); ?></p>
		<?php
		if ( ! $isi['unit'] && ! $isi['stok'] ) {
			echo '<p>' . esc_html__( 'Belum ada barang di tempat ini.', 'pikat-pinjam-alat' ) . '</p>';
		}
		if ( $isi['unit'] && 'unit' === $bentuk ) {
			tabel_cetak(
				array( __( 'Nomor', 'pikat-pinjam-alat' ), __( 'Barang', 'pikat-pinjam-alat' ), __( 'Merek', 'pikat-pinjam-alat' ), __( 'Spesifikasi', 'pikat-pinjam-alat' ), __( 'Kelengkapan', 'pikat-pinjam-alat' ), __( 'Keadaan', 'pikat-pinjam-alat' ) ),
				$isi['unit']
			);
			/* translators: %s: jumlah unit. */
			echo '<p>' . esc_html( sprintf( __( 'Jumlah: %s unit.', 'pikat-pinjam-alat' ), Teks\jumlah( count( $isi['unit'] ) ) ) ) . '</p>';
		} elseif ( $isi['unit'] ) {
			tabel_cetak(
				array( __( 'Barang', 'pikat-pinjam-alat' ), __( 'Merek', 'pikat-pinjam-alat' ), __( 'Spesifikasi', 'pikat-pinjam-alat' ), __( 'Jumlah', 'pikat-pinjam-alat' ), __( 'Baik', 'pikat-pinjam-alat' ), __( 'Rusak', 'pikat-pinjam-alat' ), __( 'Hilang', 'pikat-pinjam-alat' ) ),
				$isi['jenis']
			);
			/* translators: %s: jumlah unit. */
			echo '<p>' . esc_html( sprintf( __( 'Jumlah: %s unit. Baik berarti tidak rusak dan tidak hilang, termasuk yang sedang dipinjam.', 'pikat-pinjam-alat' ), Teks\jumlah( count( $isi['unit'] ) ) ) ) . '</p>';
		}
		if ( $isi['stok'] ) {
			echo '<h2>' . esc_html__( 'Barang habis pakai', 'pikat-pinjam-alat' ) . '</h2>';
			tabel_cetak(
				array( __( 'Barang', 'pikat-pinjam-alat' ), __( 'Jumlah', 'pikat-pinjam-alat' ) ),
				array_map( static fn( $s ) => array( $s->nama, Teks\jumlah( (int) $s->jumlah, $s->satuan ) ), $isi['stok'] ),
				'pikat-tabel-sempit'
			);
		}
		tanda_tangan( $kop );
		?>
	</main>
	<?php
}

/** @param array[] $baris Isinya seurutan dengan judulnya. Nomor urut ditambahkan sendiri. */
function tabel_cetak( array $judul, array $baris, string $kelas = '' ): void {
	echo '<div class="pikat-gulir"><table class="pikat-tabel ' . esc_attr( $kelas ) . '"><thead><tr><th scope="col">' . esc_html__( 'No.', 'pikat-pinjam-alat' ) . '</th>';
	foreach ( $judul as $teks ) {
		echo '<th scope="col">' . esc_html( $teks ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	foreach ( $baris as $ke => $sel ) {
		echo '<tr><td>' . (int) ( $ke + 1 ) . '</td>';
		foreach ( $sel as $teks ) {
			echo '<td>' . nl2br( esc_html( (string) $teks ) ) . '</td>';
		}
		echo '</tr>';
	}
	echo '</tbody></table></div>';
}

/** Yang kosong jadi garis, supaya bisa diisi dengan tangan. */
function tanda_tangan( array $kop ): void {
	$garis = '<span class="pikat-garis"></span>';
	$isi   = static fn( string $teks ): string => '' === $teks ? $garis : esc_html( $teks );
	$hari  = Waktu\lokal( Waktu\sekarang() );
	echo '<section class="pikat-ttd"><p class="pikat-ttd-tanggal">';
	echo $isi( $kop['kota'] ) . ', ' . esc_html( $hari->format( 'j' ) . ' ' . Waktu\nama_bulan( (int) $hari->format( 'n' ) ) . ' ' . $hari->format( 'Y' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sudah di-escape di $isi.
	echo '</p><div class="pikat-ttd-deret">';
	foreach ( Kop\penanda_cetak( $kop ) as $orang ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sudah di-escape di $isi.
		echo '<div class="pikat-ttd-orang"><p>' . $isi( $orang['jabatan'] ) . '</p><p class="pikat-ttd-nama">' . $isi( $orang['nama'] ) . '</p><p>' . $isi( $orang['nomor'] ) . '</p></div>';
	}
	echo '</div></section>';
}
