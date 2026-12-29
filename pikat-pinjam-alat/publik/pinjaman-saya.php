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
use Pikat\Pendaftaran;
use Pikat\Penerimaan;
use Pikat\Pengajuan;
use Pikat\Status;
use Pikat\TambahWaktu;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

/** Angka di menu: yang masih berjalan, termasuk yang tinggal menunggu petugas. */
function jumlah_urusan(): int {
	$orang = Akun\peminjam_sekarang();
	return $orang ? Pengajuan\jumlah_menunggu( (int) $orang->id ) + Peminjam\jumlah_berjalan( (int) $orang->id ) : 0;
}

function halaman_pinjaman_saya(): void {
	$pendaftaran = Pendaftaran\milik_sekarang();
	if ( $pendaftaran ) {
		tampilkan_pendaftaranku( $pendaftaran );
		return;
	}
	$orang = peminjam_atau_penjelasan();
	if ( ! $orang ) {
		return;
	}
	if ( 'tambah-waktu' === Admin\kata_alamat( 'tampil' ) ) {
		tampilkan_form_minta_waktu( $orang, Admin\angka_alamat( 'id' ) );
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
			$minta = TambahWaktu\terakhir_milik( (int) $orang->id );
			buka_bagian_saya( __( 'Sedang berjalan', 'pikat-pinjam-alat' ) );
			foreach ( $berjalan as $pinjaman ) {
				baris_pinjaman_saya( $pinjaman, $belum[ (int) $pinjaman->id ] ?? array(), $minta[ (int) $pinjaman->id ] ?? null );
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

/**
 * @param object[]    $belum Kelengkapan yang belum beres.
 * @param object|null $minta Permintaan tambah waktu terakhir untuk pinjaman ini.
 */
function baris_pinjaman_saya( object $pinjaman, array $belum, ?object $minta = null ): void {
	$kabar = kalimat_tambah_waktu( $pinjaman, $minta );
	?>
	<li class="pikat-baris pikat-polos">
		<div>
			<p><strong><?php echo esc_html( $pinjaman->nama_unit . ' ' . $pinjaman->nomor ); ?></strong></p>
			<p><?php echo esc_html( kalimat_pinjaman( $pinjaman, $belum ) ); ?></p>
			<?php if ( '' !== $kabar ) : ?>
			<p class="pikat-redup"><?php echo esc_html( $kabar ); ?></p>
			<?php endif; ?>
		</div>
		<?php
		if ( '' === TambahWaktu\halangan( $pinjaman ) && 'menunggu' !== ( $minta->status ?? '' ) ) {
			Admin\tombol( Admin\alamat( 'pinjaman-saya', array( 'tampil' => 'tambah-waktu', 'id' => $pinjaman->id ) ), __( 'Minta tambah waktu', 'pikat-pinjam-alat' ) );
		}
		?>
	</li>
	<?php
}

function kalimat_tambah_waktu( object $pinjaman, ?object $minta ): string {
	if ( ! $minta || 'dipinjam' !== $pinjaman->status ) {
		return '';
	}
	if ( 'menunggu' === $minta->status ) {
		/* translators: %s: tenggat yang diminta. */
		return sprintf( __( 'Kamu minta waktu sampai %s. Menunggu jawaban petugas.', 'pikat-pinjam-alat' ), Waktu\tampil_kalimat( $minta->tenggat_diminta ) );
	}
	// Kalau tenggatnya sudah berubah sejak itu, jawabannya tidak berarti lagi.
	return 'ditolak' === $minta->status && $minta->tenggat_lama === $pinjaman->tenggat
		/* translators: %s: alasan dari petugas. */
		? sprintf( __( 'Tambah waktu ditolak: %s', 'pikat-pinjam-alat' ), $minta->jawaban )
		: '';
}

function tampilkan_form_minta_waktu( object $orang, int $id ): void {
	$pinjaman = TambahWaktu\milik( $id, (int) $orang->id );
	$kembali  = Admin\alamat( 'pinjaman-saya' );
	if ( ! $pinjaman ) {
		Admin\tampilkan_tidak_ditemukan( __( 'Pinjaman tidak ditemukan.', 'pikat-pinjam-alat' ), $kembali );
		return;
	}
	$halangan = TambahWaktu\halangan( $pinjaman );
	if ( '' === $halangan && TambahWaktu\menunggu_untuk( $id ) ) {
		$halangan = __( 'Permintaanmu sebelumnya masih menunggu jawaban petugas.', 'pikat-pinjam-alat' );
	}
	$lama = Admin\isian_lama( 'pikat_minta_waktu' );
	?>
	<div class="pikat-halaman">
		<h1><?php esc_html_e( 'Minta tambah waktu', 'pikat-pinjam-alat' ); ?></h1>
		<?php Admin\tampilkan_pesan(); ?>
		<p class="pikat-kembali"><a href="<?php echo esc_url( $kembali ); ?>"><?php esc_html_e( 'Kembali ke Pinjaman saya', 'pikat-pinjam-alat' ); ?></a></p>
		<?php if ( '' !== $halangan ) : ?>
		<p><?php echo esc_html( $halangan ); ?></p>
	</div>
			<?php
			return;
		endif;
		?>
		<p><?php /* translators: 1: unit, 2: tenggat. */ echo esc_html( sprintf( __( '%1$s harus kembali sebelum %2$s. Tenggat itu tetap berlaku sampai petugas menyetujui permintaanmu.', 'pikat-pinjam-alat' ), $pinjaman->nama_unit . ' ' . $pinjaman->nomor, Waktu\tampil_kalimat( $pinjaman->tenggat ) ) ); ?></p>
		<?php Admin\buka_form( 'pikat_minta_waktu', array( 'id' => $id ) ); ?>
			<div class="pikat-isi">
				<label for="pikat-tenggat"><?php esc_html_e( 'Minta waktu sampai', 'pikat-pinjam-alat' ); ?></label>
				<input type="datetime-local" id="pikat-tenggat" name="tenggat" required value="<?php echo esc_attr( $lama['tenggat'] ?? '' ); ?>">
				<?php Admin\keterangan_zona(); ?>
			</div>
			<div class="pikat-isi">
				<label for="pikat-alasan"><?php esc_html_e( 'Alasan', 'pikat-pinjam-alat' ); ?></label>
				<input type="text" id="pikat-alasan" name="alasan" maxlength="255" required value="<?php echo esc_attr( $lama['alasan'] ?? '' ); ?>">
			</div>
			<button type="submit" class="pikat-tombol pikat-utama"><?php esc_html_e( 'Kirim permintaan', 'pikat-pinjam-alat' ); ?></button>
		<?php Admin\tutup_form(); ?>
	</div>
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
