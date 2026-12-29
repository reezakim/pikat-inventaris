<?php
/**
 * Pinjaman saya: pengajuan dan pinjaman milik orang yang login, dengan bahasa peminjam.
 *
 * Catatan petugas dan alasan hilang tidak pernah ditampilkan di sini.
 */

namespace Pikat\Publik;

use Pikat\Admin;
use Pikat\Akun;
use Pikat\Peminjam;
use Pikat\Penerimaan;
use Pikat\Pengajuan;
use Pikat\Status;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

/** Angka di menu: yang masih berjalan, termasuk yang tinggal menunggu petugas. */
function jumlah_urusan(): int {
	$orang = Akun\peminjam_sekarang();
	return $orang ? Pengajuan\jumlah_menunggu( (int) $orang->id ) + Peminjam\jumlah_berjalan( (int) $orang->id ) : 0;
}

function halaman_pinjaman_saya(): void {
	$orang = peminjam_atau_penjelasan();
	if ( ! $orang ) {
		return;
	}
	$pengajuan = Pengajuan\milik( (int) $orang->id );
	$menunggu  = array_filter( $pengajuan, static fn( $p ) => 'menunggu' === $p->status );
	$riwayat   = Peminjam\riwayat( (int) $orang->id );
	$berjalan  = array_filter( $riwayat, static fn( $p ) => ! in_array( $p->status, Peminjam\SUDAH_BERAKHIR, true ) );
	$belum     = array_filter( $berjalan, static fn( $p ) => 'diterima' === $p->status ) ? Penerimaan\semua_belum_beres() : array();
	$lampau    = array_udiff( $riwayat, $berjalan, static fn( $a, $b ) => (int) $a->id <=> (int) $b->id );
	$ditutup   = array_filter( $pengajuan, static fn( $p ) => in_array( $p->status, array( 'ditolak', 'dibatalkan' ), true ) );
	// Yang dikabulkan penuh sudah terlihat dari unitnya. Yang sebagian perlu disebut (J-7).
	$dipakai   = array_map( 'intval', array_column( $berjalan, 'pengajuan_isi_id' ) );
	foreach ( array_filter( $pengajuan, __NAMESPACE__ . '\\disetujui_sebagian' ) as $satu ) {
		if ( array_intersect( array_map( 'intval', array_column( $satu->isi, 'id' ) ), $dipakai ) ) {
			$menunggu[] = $satu;
		} else {
			$ditutup[] = $satu;
		}
	}
	?>
	<div class="pikat-halaman">
		<h1><?php esc_html_e( 'Pinjaman saya', 'pikat-pinjam-alat' ); ?></h1>
		<?php
		Admin\tampilkan_pesan();
		if ( ! $pengajuan && ! $riwayat ) {
			Admin\daftar_kosong( __( 'Kamu belum pernah meminjam.', 'pikat-pinjam-alat' ), Admin\alamat( 'katalog' ), __( 'Pilih barang', 'pikat-pinjam-alat' ) );
		}
		if ( $menunggu ) {
			buka_bagian_saya( __( 'Pengajuan', 'pikat-pinjam-alat' ) );
			array_walk( $menunggu, __NAMESPACE__ . '\\baris_pengajuan' );
			echo '</ul>';
		}
		if ( $berjalan ) {
			buka_bagian_saya( __( 'Sedang berjalan', 'pikat-pinjam-alat' ) );
			foreach ( $berjalan as $pinjaman ) {
				baris_pinjaman_saya( $pinjaman, $belum[ (int) $pinjaman->id ] ?? array() );
			}
			echo '</ul>';
		}
		if ( $lampau || $ditutup ) {
			buka_bagian_saya( __( 'Sudah lewat', 'pikat-pinjam-alat' ) );
			array_walk( $ditutup, __NAMESPACE__ . '\\baris_pengajuan' );
			foreach ( $lampau as $pinjaman ) {
				baris_pinjaman_saya( $pinjaman, array() );
			}
			echo '</ul>';
		}
		?>
	</div>
	<?php
}

function buka_bagian_saya( string $judul ): void {
	echo '<h2>' . esc_html( $judul ) . '</h2><ul class="pikat-daftar">';
}

function baris_pengajuan( object $pengajuan ): void {
	$menunggu = 'menunggu' === $pengajuan->status;
	?>
	<li class="pikat-baris pikat-polos">
		<div>
			<p><strong><?php echo esc_html( Pengajuan\ringkas_isi( $pengajuan->isi ) ); ?></strong></p>
			<p><?php echo esc_html( kalimat_pengajuan( $pengajuan ) ); ?></p>
			<p class="pikat-redup">
				<?php
				echo esc_html(
					'disetujui' === $pengajuan->status
						// Tenggatnya bisa sudah diubah petugas, dan yang berlaku tertulis di tiap unit.
						/* translators: %s: keperluan. */
						? sprintf( __( 'Untuk %s.', 'pikat-pinjam-alat' ), $pengajuan->keperluan )
						/* translators: 1: keperluan, 2: tenggat. */
						: sprintf( __( 'Untuk %1$s. Dikembalikan paling lambat %2$s.', 'pikat-pinjam-alat' ), $pengajuan->keperluan, Waktu\tampil_kalimat( $pengajuan->tenggat_diminta ) )
				);
				?>
			</p>
		</div>
		<?php
		if ( $menunggu ) {
			Admin\buka_form( 'pikat_batalkan_pengajuan', array( 'id' => $pengajuan->id ) );
			printf( '<button type="submit" class="pikat-tombol">%s</button>', esc_html__( 'Batalkan', 'pikat-pinjam-alat' ) );
			Admin\tutup_form();
		}
		?>
	</li>
	<?php
}

function disetujui_sebagian( object $pengajuan ): bool {
	return 'disetujui' === $pengajuan->status
		&& array_sum( array_column( $pengajuan->isi, 'jumlah_disetujui' ) ) < array_sum( array_column( $pengajuan->isi, 'jumlah_diminta' ) );
}

/** Misalnya "2 dari 3 Router". */
function kalimat_diberikan( object $isi ): string {
	/* translators: 1: jumlah disetujui, 2: jumlah diminta, 3: nama jenis. */
	return sprintf( __( '%1$d dari %2$d %3$s', 'pikat-pinjam-alat' ), $isi->jumlah_disetujui, $isi->jumlah_diminta, $isi->nama_jenis );
}

function kalimat_pengajuan( object $pengajuan ): string {
	return match ( $pengajuan->status ) {
		'menunggu'   => __( 'Menunggu keputusan petugas.', 'pikat-pinjam-alat' ),
		/* translators: %s: misalnya 2 dari 3 Router. */
		'disetujui'  => sprintf( __( 'Disetujui %s.', 'pikat-pinjam-alat' ), implode( ', ', array_map( __NAMESPACE__ . '\\kalimat_diberikan', $pengajuan->isi ) ) ),
		/* translators: %s: alasan dari petugas. */
		'ditolak'    => sprintf( __( 'Ditolak: %s', 'pikat-pinjam-alat' ), $pengajuan->alasan ),
		'dibatalkan' => __( 'Kamu batalkan.', 'pikat-pinjam-alat' ),
		default      => '',
	};
}

/** @param object[] $belum Kelengkapan yang belum beres. */
function baris_pinjaman_saya( object $pinjaman, array $belum ): void {
	?>
	<li class="pikat-baris pikat-polos">
		<div>
			<p><strong><?php echo esc_html( $pinjaman->nama_unit . ' ' . $pinjaman->nomor ); ?></strong></p>
			<p><?php echo esc_html( kalimat_pinjaman( $pinjaman, $belum ) ); ?></p>
		</div>
	</li>
	<?php
}

function kalimat_pinjaman( object $pinjaman, array $belum ): string {
	return match ( Status\hitung_pinjaman( $pinjaman ) ) {
		/* translators: %s: nama tempat. */
		'disiapkan'   => sprintf( __( 'Sudah disetujui. Ambil di %s.', 'pikat-pinjam-alat' ), $pinjaman->tempat_asal ),
		/* translators: %s: tenggat. */
		'dipinjam'    => sprintf( __( 'Kembalikan sebelum %s.', 'pikat-pinjam-alat' ), Waktu\tampil_kalimat( $pinjaman->tenggat ) ),
		/* translators: 1: lama terlambat, 2: nama tempat. */
		'terlambat'   => sprintf( __( 'Terlambat %1$s. Segera kembalikan ke %2$s.', 'pikat-pinjam-alat' ), Waktu\lama_sejak( $pinjaman->tenggat ), $pinjaman->tempat_asal ),
		'perlu_dicek' => $belum
			? implode( ' ', array_map( __NAMESPACE__ . '\\kalimat_kurang', $belum ) )
			: __( 'Sudah diterima. Tidak ada yang perlu kamu lakukan.', 'pikat-pinjam-alat' ),
		/* translators: %s: nama tempat. */
		'hilang'      => sprintf( __( 'Dinyatakan hilang. Kalau ketemu, kembalikan ke %s.', 'pikat-pinjam-alat' ), $pinjaman->tempat_asal ),
		'selesai'     => __( 'Selesai.', 'pikat-pinjam-alat' ),
		'dibatalkan'  => __( 'Dibatalkan petugas.', 'pikat-pinjam-alat' ),
		default       => '',
	};
}

function kalimat_kurang( object $barang ): string {
	return 'rusak' === $barang->status
		/* translators: %s: nama kelengkapan. */
		? sprintf( __( '%s kembali dalam keadaan rusak. Hubungi petugas.', 'pikat-pinjam-alat' ), $barang->nama )
		/* translators: %s: nama kelengkapan. */
		: sprintf( __( '%s belum kembali.', 'pikat-pinjam-alat' ), $barang->nama );
}
