<?php
/**
 * Halaman Kerusakan, dipakai petugas dan Penanggung jawab.
 *
 * Penanggung jawab hanya melihat, mencatat, dan mengirim pesan (M-8). Tombol dan tautan
 * milik petugas selalu di balik pikat_kelola. Nomor WhatsApp, email, identitas, dan
 * keperluan peminjam tidak pernah ditulis di berkas ini (H-6).
 */

namespace Pikat\Admin;

use Pikat\Email;
use Pikat\Kasus;
use Pikat\Peminjam;
use Pikat\Publik;
use Pikat\Unit;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

/** Ringkasan kerusakan di daftar. */
const HURUF_RINGKASAN = 140;

function halaman_kerusakan(): void {
	$tampil = kata_alamat( 'tampil' );
	$id     = angka_alamat( 'id' );
	if ( in_array( $tampil, array( 'lapor', 'diperbaiki', 'tidak-diperbaiki', 'hapus-foto' ), true ) && ! current_user_can( 'pikat_kelola' ) ) {
		Publik\tampilkan_ditolak();
		return;
	}
	switch ( $tampil ) {
		case 'lihat':
			tampilkan_kasus( $id );
			break;
		case 'lapor':
			tampilkan_form_lapor( $id );
			break;
		case 'diperbaiki':
			tampilkan_form_tutup_kasus( $id, 'diperbaiki' );
			break;
		case 'tidak-diperbaiki':
			tampilkan_form_tutup_kasus( $id, 'tidak_diperbaiki' );
			break;
		case 'hapus-foto':
			tampilkan_hapus_foto( $id );
			break;
		default:
			tampilkan_daftar_kasus();
	}
}

/** Untuk tampil=lapor, ID-nya milik unit, karena kasusnya belum ada. */
function alamat_kasus( int $id, string $tampil = 'lihat' ): string {
	return alamat( 'kerusakan', array( 'tampil' => $tampil, 'id' => $id ) );
}

function alamat_foto_kasus( int $foto_id ): string {
	return alamat( 'kerusakan', array( 'foto' => $foto_id ) );
}

function tampilkan_daftar_kasus(): void {
	$saring  = 'selesai' === kata_alamat( 'saring' ) ? 'selesai' : 'terbuka';
	$cari    = teks_alamat( 'cari' );
	$semua   = (int) max( 1, ceil( Kasus\jumlah( $saring, $cari ) / Kasus\PER_HALAMAN ) );
	$halaman = min( $semua, max( 1, angka_alamat( 'hal' ) ) );
	$daftar  = Kasus\daftar( $saring, $cari, $halaman );
	$pilihan = array(
		/* translators: %d: jumlah laporan. */
		'terbuka' => sprintf( __( 'Terbuka (%d)', 'pikat-pinjam-alat' ), Kasus\jumlah_terbuka() ),
		/* translators: %d: jumlah laporan. */
		'selesai' => sprintf( __( 'Selesai (%d)', 'pikat-pinjam-alat' ), Kasus\jumlah( 'selesai' ) ),
	);

	echo '<div class="pikat-halaman"><div class="pikat-judul"><h1>' . esc_html__( 'Kerusakan', 'pikat-pinjam-alat' ) . '</h1></div>';
	tampilkan_pesan();
	echo '<div class="pikat-alat">';
	tampilkan_saringan( 'kerusakan', $pilihan, $saring );
	kotak_cari( 'kerusakan', $saring, $cari, __( 'Nomor atau nama barang', 'pikat-pinjam-alat' ) );
	echo '</div>';
	if ( ! $daftar ) {
		if ( '' !== $cari ) {
			daftar_kosong( __( 'Tidak ada yang cocok.', 'pikat-pinjam-alat' ), alamat( 'kerusakan', array( 'saring' => $saring ) ), __( 'Tampilkan semua', 'pikat-pinjam-alat' ) );
		} elseif ( 'selesai' === $saring ) {
			daftar_kosong( __( 'Belum ada laporan yang selesai.', 'pikat-pinjam-alat' ), alamat( 'kerusakan' ), __( 'Lihat yang terbuka', 'pikat-pinjam-alat' ) );
		} else {
			daftar_kosong( __( 'Tidak ada kerusakan yang terbuka.', 'pikat-pinjam-alat' ), alamat( current_user_can( 'pikat_kelola' ) ? 'barang' : 'pantau-barang' ), __( 'Lihat barang', 'pikat-pinjam-alat' ) );
		}
		echo '</div>';
		return;
	}
	tampilkan_baris_kasus( $daftar );
	if ( $semua > 1 ) {
		$tujuan = static fn( int $hal ): string => alamat( 'kerusakan', array( 'saring' => $saring, 'hal' => $hal ) + ( '' === $cari ? array() : array( 'cari' => rawurlencode( $cari ) ) ) );
		echo '<div class="pikat-deret">';
		if ( $halaman > 1 ) {
			tombol( $tujuan( $halaman - 1 ), __( 'Sebelumnya', 'pikat-pinjam-alat' ) );
		}
		/* translators: 1: halaman sekarang, 2: jumlah halaman. */
		echo '<span class="pikat-redup">' . esc_html( sprintf( __( 'Halaman %1$d dari %2$d', 'pikat-pinjam-alat' ), $halaman, $semua ) ) . '</span>';
		if ( $halaman < $semua ) {
			tombol( $tujuan( $halaman + 1 ), __( 'Berikutnya', 'pikat-pinjam-alat' ) );
		}
		echo '</div>';
	}
	echo '</div>';
}

/** Dipakai daftar Kerusakan dan riwayat di halaman unit. */
function tampilkan_baris_kasus( array $daftar ): void {
	echo '<ul class="pikat-daftar">';
	foreach ( $daftar as $kasus ) {
		?>
		<li class="pikat-baris pikat-polos">
			<div>
				<p><strong><a href="<?php echo esc_url( alamat_kasus( (int) $kasus->id ) ); ?>"><?php echo esc_html( $kasus->nomor ); ?></a></strong> <?php echo esc_html( $kasus->nama_unit ); ?></p>
				<p><?php echo esc_html( mb_strimwidth( $kasus->kerusakan, 0, HURUF_RINGKASAN, '...' ) ); ?></p>
				<p class="pikat-redup"><?php echo esc_html( kalimat_kasus( $kasus ) ); ?></p>
			</div>
			<?php label_kasus( $kasus->status ); ?>
		</li>
		<?php
	}
	echo '</ul>';
}

/** Misalnya "Sudah 3 hari, 2 foto" atau "Ditutup kemarin 10.12, tanpa foto". */
function kalimat_kasus( object $kasus ): string {
	$lama = 'terbuka' === $kasus->status
		/* translators: %s: lama, misalnya 3 hari. */
		? sprintf( __( 'Sudah %s', 'pikat-pinjam-alat' ), Waktu\lama_sejak( $kasus->dibuka_pada ) )
		/* translators: %s: waktu. */
		: sprintf( __( 'Ditutup %s', 'pikat-pinjam-alat' ), Waktu\tampil_kalimat( $kasus->ditutup_pada ) );
	$foto = (int) $kasus->jumlah_foto
		/* translators: %d: jumlah foto. */
		? sprintf( __( '%d foto', 'pikat-pinjam-alat' ), $kasus->jumlah_foto )
		: __( 'tanpa foto', 'pikat-pinjam-alat' );
	return "$lama, $foto";
}

/** Warnanya meminjam milik unit, karena keadaannya sejalan. Tulisannya selalu ada. */
function label_kasus( string $status ): void {
	$warna = array( 'terbuka' => 'rusak', 'diperbaiki' => 'selesai' )[ $status ] ?? 'diarsipkan';
	printf( '<span class="pikat-status pikat-status-%s">%s</span>', esc_attr( $warna ), esc_html( Kasus\nama_status( $status ) ) );
}

function kasus_atau_pesan( int $id ): ?object {
	$kasus = Kasus\ambil( $id );
	if ( ! $kasus ) {
		tampilkan_tidak_ditemukan( Kasus\pesan_tidak_ditemukan(), alamat( 'kerusakan' ) );
	}
	return $kasus;
}

function tampilkan_kasus( int $id ): void {
	$kasus = kasus_atau_pesan( $id );
	if ( ! $kasus ) {
		return;
	}
	$petugas = current_user_can( 'pikat_kelola' );
	$terbuka = 'terbuka' === $kasus->status;
	$orang   = $kasus->peminjam_id ? Peminjam\ambil( (int) $kasus->peminjam_id ) : null;
	$foto    = Kasus\foto( $id );
	?>
	<div class="pikat-halaman">
		<h1><?php /* translators: %s: nomor unit. */ echo esc_html( sprintf( __( 'Kerusakan %s', 'pikat-pinjam-alat' ), $kasus->nomor ) ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<p class="pikat-kembali"><a href="<?php echo esc_url( alamat( 'kerusakan', $terbuka ? array() : array( 'saring' => 'selesai' ) ) ); ?>"><?php esc_html_e( 'Kembali ke Kerusakan', 'pikat-pinjam-alat' ); ?></a></p>

		<dl class="pikat-rincian">
			<?php
			baris_rincian( __( 'Status', 'pikat-pinjam-alat' ), static fn() => label_kasus( $kasus->status ) );
			baris_rincian( __( 'Unit', 'pikat-pinjam-alat' ), static fn() => tautan_petugas( alamat( 'barang', array( 'tampil' => 'lihat', 'id' => $kasus->unit_id ) ), $kasus->nomor . ' - ' . $kasus->nama_unit ) );
			if ( $kasus->pinjaman_id ) {
				baris_rincian( __( 'Peminjam terakhir', 'pikat-pinjam-alat' ), static fn() => tautan_petugas( alamat( 'meja', array( 'tampil' => 'detail', 'id' => $kasus->pinjaman_id ) ), $kasus->peminjam_nama ) );
			}
			baris_rincian( __( 'Kerusakan', 'pikat-pinjam-alat' ), $kasus->kerusakan );
			baris_rincian( __( 'Dugaan penyebab', 'pikat-pinjam-alat' ), Kasus\nama_penyebab( $kasus->penyebab ) );
			// 0 berarti dibuatkan saat plugin diperbarui, dan pelapornya memang tidak tercatat.
			baris_rincian( __( 'Dilaporkan', 'pikat-pinjam-alat' ), (int) $kasus->dibuka_oleh ? oleh( $kasus->dibuka_pada, $kasus->dibuka_oleh ) : Waktu\tampil_lengkap( $kasus->dibuka_pada ) );
			if ( ! $terbuka ) {
				baris_rincian( __( 'Ditutup', 'pikat-pinjam-alat' ), oleh( $kasus->ditutup_pada, $kasus->ditutup_oleh ) );
				baris_rincian( __( 'Hasil', 'pikat-pinjam-alat' ), $kasus->hasil );
			}
			?>
		</dl>
		<?php if ( $terbuka && $petugas ) : ?>
		<div class="pikat-deret">
			<?php
			tombol( alamat_kasus( $id, 'diperbaiki' ), __( 'Sudah diperbaiki', 'pikat-pinjam-alat' ), true );
			tombol( alamat_kasus( $id, 'tidak-diperbaiki' ), __( 'Tidak diperbaiki', 'pikat-pinjam-alat' ) );
			?>
		</div>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Foto', 'pikat-pinjam-alat' ); ?></h2>
		<?php
		tampilkan_foto_kasus( $kasus, $foto, $terbuka && $petugas );
		if ( $terbuka && $petugas && count( $foto ) < Kasus\FOTO_MAKSIMAL ) {
			buka_form( 'pikat_tambah_foto_kasus', array( 'id' => $id ), true );
			isian_foto( petunjuk_foto_kasus(), false, null, false );
			printf( '<div class="pikat-deret"><button type="submit" class="pikat-tombol">%s</button></div>', esc_html__( 'Tambah foto', 'pikat-pinjam-alat' ) );
			tutup_form();
		}
		?>

		<h2><?php esc_html_e( 'Catatan dan pesan', 'pikat-pinjam-alat' ); ?></h2>
		<?php
		tampilkan_catatan_kasus( $kasus );
		if ( $terbuka ) {
			tampilkan_form_catatan( $id );
			if ( $orang ) {
				tampilkan_form_pesan( $kasus, $orang );
			}
		}
		?>
	</div>
	<?php
}

/** Penanggung jawab tidak bisa membuka halaman petugas, jadi baginya cukup tulisan. */
function tautan_petugas( string $alamat, string $teks ): void {
	if ( current_user_can( 'pikat_kelola' ) ) {
		printf( '<a href="%s">%s</a>', esc_url( $alamat ), esc_html( $teks ) );
	} else {
		echo esc_html( $teks );
	}
}

function petunjuk_foto_kasus(): string {
	return __( 'Foto alatnya saja, jangan sampai ada orangnya.', 'pikat-pinjam-alat' );
}

/** @param int[] $foto */
function tampilkan_foto_kasus( object $kasus, array $foto, bool $bisa_dihapus ): void {
	if ( ! $foto ) {
		echo '<p>' . esc_html__( 'Belum ada foto.', 'pikat-pinjam-alat' ) . '</p>';
		return;
	}
	echo '<ul class="pikat-kisi">';
	foreach ( $foto as $ke => $id ) {
		/* translators: 1: nomor unit, 2: foto keberapa, 3: jumlah foto. */
		$alt = sprintf( __( 'Foto kerusakan %1$s, %2$d dari %3$d', 'pikat-pinjam-alat' ), $kasus->nomor, $ke + 1, count( $foto ) );
		printf( '<li><a class="pikat-gambar" href="%1$s"><img src="%1$s" alt="%2$s" loading="lazy"></a>', esc_url( alamat_foto_kasus( $id ) ), esc_attr( $alt ) );
		if ( $bisa_dihapus ) {
			/* translators: %d: foto keberapa. */
			printf( '<p><a href="%s">%s</a></p>', esc_url( alamat_kasus( $id, 'hapus-foto' ) ), esc_html( sprintf( __( 'Hapus foto %d', 'pikat-pinjam-alat' ), $ke + 1 ) ) );
		}
		echo '</li>';
	}
	echo '</ul>';
}

function tampilkan_catatan_kasus( object $kasus ): void {
	$semua = Kasus\catatan( (int) $kasus->id );
	if ( ! $semua ) {
		echo '<p>' . esc_html__( 'Belum ada catatan.', 'pikat-pinjam-alat' ) . '</p>';
		return;
	}
	cache_users( array_unique( array_map( 'intval', array_column( $semua, 'dibuat_oleh' ) ) ) );
	echo '<ul class="pikat-daftar">';
	foreach ( $semua as $satu ) {
		$jenis = (int) $satu->untuk_peminjam
			/* translators: %s: nama peminjam. */
			? sprintf( __( 'Pesan ke %s', 'pikat-pinjam-alat' ), $kasus->peminjam_nama )
			: __( 'Catatan internal', 'pikat-pinjam-alat' );
		?>
		<li class="pikat-baris pikat-polos">
			<div>
				<p><strong><?php echo esc_html( $jenis ); ?></strong></p>
				<p><?php echo nl2br( esc_html( $satu->isi ) ); ?></p>
				<p class="pikat-redup"><?php echo esc_html( oleh( $satu->dibuat_pada, $satu->dibuat_oleh ) ); ?></p>
			</div>
		</li>
		<?php
	}
	echo '</ul>';
}

function tampilkan_form_catatan( int $id ): void {
	?>
	<h2><?php esc_html_e( 'Tambah catatan internal', 'pikat-pinjam-alat' ); ?></h2>
	<?php buka_form( 'pikat_catat_kasus', array( 'id' => $id ) ); ?>
		<div class="pikat-isi">
			<label for="pikat-catatan"><?php esc_html_e( 'Catatan, tidak dibaca peminjam', 'pikat-pinjam-alat' ); ?></label>
			<textarea id="pikat-catatan" name="catatan" rows="3" maxlength="<?php echo (int) Kasus\HURUF_MAKSIMAL; ?>" required><?php echo esc_textarea( isian_lama( 'pikat_catat_kasus' )['catatan'] ?? '' ); ?></textarea>
			<p class="pikat-redup"><?php esc_html_e( 'Catatan tidak bisa diubah atau dihapus. Kalau salah, tambah catatan baru.', 'pikat-pinjam-alat' ); ?></p>
		</div>
		<div class="pikat-deret"><button type="submit" class="pikat-tombol"><?php esc_html_e( 'Simpan catatan', 'pikat-pinjam-alat' ); ?></button></div>
	<?php
	tutup_form();
}

function tampilkan_form_pesan( object $kasus, object $orang ): void {
	?>
	<h2><?php /* translators: %s: nama peminjam. */ echo esc_html( sprintf( __( 'Kirim pesan ke %s', 'pikat-pinjam-alat' ), $kasus->peminjam_nama ) ); ?></h2>
	<?php if ( ! bisa_membaca_pesan( $orang ) ) : ?>
	<p><?php /* translators: %s: nama peminjam. */ echo esc_html( sprintf( __( '%s belum punya akun, dan tidak bisa dikirimi email. Pesannya tetap tersimpan, tapi belum bisa ia baca.', 'pikat-pinjam-alat' ), $kasus->peminjam_nama ) ); ?></p>
	<?php endif; ?>
	<?php buka_form( 'pikat_pesan_kasus', array( 'id' => $kasus->id ) ); ?>
		<div class="pikat-isi">
			<label for="pikat-pesan"><?php /* translators: %s: nama peminjam. */ echo esc_html( sprintf( __( 'Akan dibaca %s', 'pikat-pinjam-alat' ), $kasus->peminjam_nama ) ); ?></label>
			<textarea id="pikat-pesan" name="pesan" rows="3" maxlength="<?php echo (int) Kasus\HURUF_MAKSIMAL; ?>" required><?php echo esc_textarea( isian_lama( 'pikat_pesan_kasus' )['pesan'] ?? '' ); ?></textarea>
			<p class="pikat-redup"><?php esc_html_e( 'Pesan yang sudah dikirim tidak bisa ditarik.', 'pikat-pinjam-alat' ); ?></p>
		</div>
		<div class="pikat-deret"><button type="submit" class="pikat-tombol"><?php esc_html_e( 'Kirim pesan', 'pikat-pinjam-alat' ); ?></button></div>
	<?php
	tutup_form();
}

/** Lewat Pinjaman saya kalau punya akun, atau lewat email. */
function bisa_membaca_pesan( object $orang ): bool {
	return null !== $orang->user_id || ( Email\menyala() && '' !== Email\alamat_peminjam( $orang ) );
}

/**
 * Dipakai Periksa dan Laporkan rusak.
 *
 * @param array $isian Isian yang tadi ditolak.
 * @param bool  $wajib false di Periksa, karena tanpa JavaScript isian ini juga tampil untuk Layak.
 */
function isian_kerusakan( array $isian, bool $wajib ): void {
	?>
	<div class="pikat-isi">
		<label for="pikat-kerusakan"><?php esc_html_e( 'Apa yang rusak', 'pikat-pinjam-alat' ); ?></label>
		<textarea id="pikat-kerusakan" name="kerusakan" rows="3" maxlength="<?php echo (int) Kasus\HURUF_MAKSIMAL; ?>"<?php echo $wajib ? ' required' : ''; ?>><?php echo esc_textarea( $isian['kerusakan'] ?? '' ); ?></textarea>
	</div>
	<fieldset class="pikat-pilihan">
		<legend><?php esc_html_e( 'Dugaan penyebab', 'pikat-pinjam-alat' ); ?></legend>
		<?php foreach ( Kasus\PENYEBAB as $kode ) : ?>
		<label class="pikat-centang"><input type="radio" name="penyebab" value="<?php echo esc_attr( $kode ); ?>"<?php echo $wajib ? ' required' : ''; ?> <?php checked( $isian['penyebab'] ?? '', $kode ); ?>> <?php echo esc_html( Kasus\nama_penyebab( $kode ) ); ?></label>
		<?php endforeach; ?>
	</fieldset>
	<p class="pikat-label"><?php esc_html_e( 'Foto (opsional)', 'pikat-pinjam-alat' ); ?></p>
	<?php
	isian_foto( petunjuk_foto_kasus(), ! empty( $isian['foto_dipilih'] ), null, false );
}

function tampilkan_form_lapor( int $unit_id ): void {
	$unit = Unit\ambil( $unit_id );
	if ( ! $unit ) {
		tampilkan_tidak_ditemukan( __( 'Unit tidak ditemukan.', 'pikat-pinjam-alat' ), alamat( 'barang' ) );
		return;
	}
	$halangan = match ( true ) {
		/* translators: %s: nomor unit. */
		null !== $unit->diarsipkan_pada => __( '%s sudah diarsipkan.', 'pikat-pinjam-alat' ),
		/* translators: %s: nomor unit. */
		null !== $unit->pinjaman_id     => __( '%s masih punya pinjaman berjalan. Selesaikan dulu pinjamannya, lalu pilih Rusak saat memeriksanya.', 'pikat-pinjam-alat' ),
		/* translators: %s: nomor unit. */
		'rusak' === $unit->kondisi      => __( '%s sudah punya laporan kerusakan yang masih terbuka.', 'pikat-pinjam-alat' ),
		default                         => '',
	};
	$kembali = alamat( 'barang', array( 'tampil' => 'lihat', 'id' => $unit_id ) );
	if ( '' !== $halangan ) {
		tampilkan_tidak_ditemukan( sprintf( $halangan, $unit->nomor ), $kembali );
		return;
	}
	?>
	<div class="pikat-halaman">
		<h1><?php /* translators: %s: nomor unit. */ echo esc_html( sprintf( __( 'Laporkan %s rusak', 'pikat-pinjam-alat' ), $unit->nomor ) ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<p><?php esc_html_e( 'Unit ini tidak bisa dipinjam sampai laporannya ditutup.', 'pikat-pinjam-alat' ); ?></p>
		<?php
		buka_form( 'pikat_lapor_rusak', array( 'unit_id' => $unit_id ), true );
		isian_kerusakan( isian_lama( 'pikat_lapor_rusak' ), true );
		?>
			<div class="pikat-deret">
				<button type="submit" class="pikat-tombol pikat-utama"><?php esc_html_e( 'Simpan laporan', 'pikat-pinjam-alat' ); ?></button>
				<?php tombol( $kembali, __( 'Tidak jadi', 'pikat-pinjam-alat' ) ); ?>
			</div>
		<?php tutup_form(); ?>
	</div>
	<?php
}

/** Halaman tersendiri, karena kasus yang ditutup tidak bisa dibuka lagi (M-11). */
function tampilkan_form_tutup_kasus( int $id, string $status ): void {
	$kasus = kasus_atau_pesan( $id );
	if ( ! $kasus ) {
		return;
	}
	if ( 'terbuka' !== $kasus->status ) {
		tampilkan_tidak_ditemukan( __( 'Laporan kerusakan ini sudah ditutup.', 'pikat-pinjam-alat' ), alamat_kasus( $id ) );
		return;
	}
	$baik = 'diperbaiki' === $status;
	/* translators: %s: nomor unit. */
	$judul = $baik ? __( '%s sudah diperbaiki?', 'pikat-pinjam-alat' ) : __( '%s tidak diperbaiki?', 'pikat-pinjam-alat' );
	?>
	<div class="pikat-halaman">
		<h1><?php echo esc_html( sprintf( $judul, $kasus->nomor ) ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<p>
			<?php
			echo $baik
				? esc_html__( 'Laporannya ditutup dan unitnya bisa dipinjam lagi. Laporan yang sudah ditutup tidak bisa dibuka lagi.', 'pikat-pinjam-alat' )
				: esc_html__( 'Laporannya ditutup dan unitnya diarsipkan. Unit yang diarsipkan tidak bisa dipinjam lagi, dan nomornya tidak bisa dipakai lagi. Ini tidak bisa dibatalkan.', 'pikat-pinjam-alat' );
			?>
		</p>
		<?php buka_form( 'pikat_tutup_kasus', array( 'id' => $id, 'status' => $status ) ); ?>
			<div class="pikat-isi">
				<label for="pikat-hasil"><?php echo $baik ? esc_html__( 'Apa yang diperbaiki', 'pikat-pinjam-alat' ) : esc_html__( 'Kenapa tidak diperbaiki', 'pikat-pinjam-alat' ); ?></label>
				<textarea id="pikat-hasil" name="hasil" rows="3" maxlength="<?php echo (int) Kasus\HURUF_MAKSIMAL; ?>" required><?php echo esc_textarea( isian_lama( 'pikat_tutup_kasus' )['hasil'] ?? '' ); ?></textarea>
			</div>
			<div class="pikat-deret">
				<button type="submit" class="pikat-tombol <?php echo $baik ? 'pikat-utama' : 'pikat-bahaya'; ?>"><?php echo $baik ? esc_html__( 'Tutup laporan', 'pikat-pinjam-alat' ) : esc_html__( 'Tutup laporan dan arsipkan', 'pikat-pinjam-alat' ); ?></button>
				<?php tombol( alamat_kasus( $id ), __( 'Tidak jadi', 'pikat-pinjam-alat' ) ); ?>
			</div>
		<?php tutup_form(); ?>
	</div>
	<?php
}

/** Halaman tersendiri, karena foto yang dihapus tidak bisa dikembalikan. */
function tampilkan_hapus_foto( int $foto_id ): void {
	$kasus_id = Kasus\kasus_foto( $foto_id );
	$kasus    = $kasus_id ? Kasus\ambil( $kasus_id ) : null;
	if ( ! $kasus || 'terbuka' !== $kasus->status ) {
		tampilkan_tidak_ditemukan( __( 'Foto ini tidak ada, atau laporannya sudah ditutup.', 'pikat-pinjam-alat' ), $kasus ? alamat_kasus( $kasus_id ) : alamat( 'kerusakan' ) );
		return;
	}
	?>
	<div class="pikat-halaman">
		<h1><?php /* translators: %s: nomor unit. */ echo esc_html( sprintf( __( 'Hapus foto %s?', 'pikat-pinjam-alat' ), $kasus->nomor ) ); ?></h1>
		<div class="pikat-bingkai"><span class="pikat-gambar"><img src="<?php echo esc_url( alamat_foto_kasus( $foto_id ) ); ?>" alt="<?php esc_attr_e( 'Foto yang akan dihapus', 'pikat-pinjam-alat' ); ?>"></span></div>
		<p><?php esc_html_e( 'Foto yang dihapus tidak bisa dikembalikan.', 'pikat-pinjam-alat' ); ?></p>
		<?php buka_form( 'pikat_hapus_foto_kasus', array( 'id' => $foto_id, 'kasus_id' => $kasus_id ) ); ?>
			<div class="pikat-deret">
				<button type="submit" class="pikat-tombol pikat-bahaya"><?php esc_html_e( 'Ya, hapus', 'pikat-pinjam-alat' ); ?></button>
				<?php tombol( alamat_kasus( $kasus_id ), __( 'Tidak jadi', 'pikat-pinjam-alat' ) ); ?>
			</div>
		<?php tutup_form(); ?>
	</div>
	<?php
}
