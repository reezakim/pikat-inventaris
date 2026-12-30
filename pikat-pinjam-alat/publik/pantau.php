<?php
/**
 * Halaman Penanggung jawab: melihat siapa membawa apa, tanpa bisa mengubahnya.
 *
 * Nomor WhatsApp, email, identitas, keperluan, dan catatan sengaja tidak pernah
 * ditulis di berkas ini, supaya tidak ada di HTML-nya (H-6).
 */

namespace Pikat\Publik;

use Pikat\Admin;
use Pikat\Jenis;
use Pikat\Kasus;
use Pikat\Pinjaman;
use Pikat\Status;
use Pikat\Unit;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

function halaman_pantau(): void {
	// Yang salah tempat tidak dibawa siapa pun, jadi hanya tampil di Barang.
	$semua    = array_values( array_filter( Pinjaman\yang_diurus(), static fn( $u ) => 'salah_tempat' !== $u->kode ) );
	$hitungan = array_filter( Pinjaman\hitungan( $semua ) );
	$saring   = Admin\kata_alamat( 'saring' );
	$saring   = isset( $hitungan[ $saring ] ) ? $saring : '';
	$cari     = Admin\teks_alamat( 'cari' );
	$daftar   = Pinjaman\saring( $semua, $saring, $cari );

	echo '<div class="pikat-halaman"><div class="pikat-judul"><h1>' . esc_html__( 'Pinjaman', 'pikat-pinjam-alat' ) . '</h1></div>';
	if ( ! $semua ) {
		Admin\daftar_kosong( __( 'Tidak ada alat yang sedang dibawa.', 'pikat-pinjam-alat' ), Admin\alamat( 'pantau-barang' ), __( 'Lihat barang', 'pikat-pinjam-alat' ) );
		echo '</div>';
		return;
	}
	/* translators: %d: jumlah unit. */
	$pilihan = array( '' => sprintf( __( 'Semua (%d)', 'pikat-pinjam-alat' ), count( $semua ) ) );
	foreach ( $hitungan as $kode => $jumlah ) {
		$pilihan[ $kode ] = Status\nama( $kode ) . " ($jumlah)";
	}
	echo '<div class="pikat-alat">';
	Admin\tampilkan_saringan( 'pantau', $pilihan, $saring );
	Admin\kotak_cari( 'pantau', $saring, $cari, __( 'Unit atau peminjam', 'pikat-pinjam-alat' ) );
	echo '</div>';
	if ( ! $daftar ) {
		Admin\daftar_kosong( __( 'Tidak ada yang cocok.', 'pikat-pinjam-alat' ), Admin\alamat( 'pantau' ), __( 'Tampilkan semua', 'pikat-pinjam-alat' ) );
	} else {
		echo '<ul class="pikat-daftar">';
		foreach ( $daftar as $unit ) {
			?>
			<li class="pikat-baris pikat-polos">
				<div>
					<p><strong><?php echo esc_html( $unit->peminjam_nama ); ?></strong></p>
					<p><?php echo esc_html( $unit->nama . ' ' . $unit->nomor ); ?></p>
					<p class="pikat-redup"><?php echo esc_html( kalimat_tenggat( $unit ) ); ?></p>
				</div>
				<?php Admin\label_status( $unit->kode ); ?>
			</li>
			<?php
		}
		echo '</ul>';
	}
	echo '</div>';
}

function kalimat_tenggat( object $unit ): string {
	return sprintf(
		match ( $unit->kode ) {
			/* translators: %s: tenggat. */
			'dipinjam'  => __( 'Kembali %s', 'pikat-pinjam-alat' ),
			/* translators: %s: tenggat. */
			'disiapkan' => __( 'Belum diambil. Tenggat %s', 'pikat-pinjam-alat' ),
			/* translators: %s: tenggat. */
			default     => __( 'Tenggat %s', 'pikat-pinjam-alat' ),
		},
		Waktu\tampil_kalimat( $unit->tenggat )
	);
}

function halaman_pantau_barang(): void {
	$id    = Admin\angka_alamat( 'id' );
	$jenis = $id ? Jenis\ambil( $id ) : null;
	if ( $id && ( ! $jenis || $jenis->diarsipkan_pada ) ) {
		Admin\tampilkan_tidak_ditemukan( __( 'Barang tidak ditemukan.', 'pikat-pinjam-alat' ), Admin\alamat( 'pantau-barang' ) );
	} elseif ( $jenis ) {
		pantau_satu_jenis( $jenis );
	} else {
		pantau_semua_jenis();
	}
}

function pantau_semua_jenis(): void {
	$cari     = Admin\teks_alamat( 'cari' );
	$daftar   = Jenis\daftar( false, $cari );
	$hitungan = Jenis\hitungan();
	_prime_post_caches( array_map( 'intval', array_filter( array_column( $daftar, 'foto_id' ) ) ), false );
	echo '<div class="pikat-halaman"><div class="pikat-judul"><h1>' . esc_html__( 'Barang', 'pikat-pinjam-alat' ) . '</h1></div>';
	echo '<div class="pikat-alat">';
	Admin\kotak_cari( 'pantau-barang', '', $cari, __( 'Nama atau nomor unit', 'pikat-pinjam-alat' ) );
	echo '</div>';
	if ( ! $daftar ) {
		Admin\daftar_kosong( __( 'Tidak ada barang yang cocok.', 'pikat-pinjam-alat' ), Admin\alamat( 'pantau-barang' ), __( 'Tampilkan semua', 'pikat-pinjam-alat' ) );
	} else {
		echo '<ul class="pikat-daftar">';
		foreach ( $daftar as $jenis ) {
			?>
			<li class="pikat-baris">
				<?php gambar_jenis( $jenis ); ?>
				<div>
					<p><strong><a href="<?php echo esc_url( Admin\alamat( 'pantau-barang', array( 'id' => $jenis->id ) ) ); ?>"><?php echo esc_html( $jenis->nama ); ?></a></strong></p>
					<p><?php Admin\tampilkan_tersedia( $hitungan[ (int) $jenis->id ] ?? null ); ?></p>
				</div>
			</li>
			<?php
		}
		echo '</ul>';
	}
	echo '</div>';
}

function pantau_satu_jenis( object $jenis ): void {
	$unit  = array_filter( Unit\milik_jenis( (int) $jenis->id ), static fn( $u ) => null === $u->diarsipkan_pada );
	$kasus = Kasus\terbuka_untuk( (int) $jenis->id );
	?>
	<div class="pikat-halaman">
		<h1><?php echo esc_html( $jenis->nama ); ?></h1>
		<p class="pikat-kembali"><a href="<?php echo esc_url( Admin\alamat( 'pantau-barang' ) ); ?>"><?php esc_html_e( 'Kembali ke daftar barang', 'pikat-pinjam-alat' ); ?></a></p>
		<?php
		if ( Jenis\habis_pakai( $jenis ) ) {
			// Saldo dan tanda menipis saja. Riwayatnya menyebut nama orang.
			Admin\tampilkan_stok_jenis( (int) $jenis->id, false );
			echo '</div>';
			return;
		}
		?>
		<?php if ( ! $unit ) : ?>
		<p><?php esc_html_e( 'Belum ada unit aktif.', 'pikat-pinjam-alat' ); ?></p>
		<?php endif; ?>
		<ul class="pikat-daftar">
			<?php foreach ( $unit as $satu ) : ?>
			<li class="pikat-baris pikat-polos">
				<div>
					<p><strong><?php echo esc_html( $satu->nomor ); ?></strong></p>
					<?php if ( isset( $kasus[ (int) $satu->id ] ) ) : ?>
					<p><a href="<?php echo esc_url( Admin\alamat_kasus( $kasus[ (int) $satu->id ] ) ); ?>"><?php esc_html_e( 'Buka laporan kerusakan', 'pikat-pinjam-alat' ); ?></a></p>
					<?php endif; ?>
				</div>
				<?php Admin\label_status( Status\hitung( $satu ) ); ?>
			</li>
			<?php endforeach; ?>
		</ul>
	</div>
	<?php
}
