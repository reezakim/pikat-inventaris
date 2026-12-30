<?php
/**
 * Mengurus orang yang mendaftar sendiri. Tampil di menu Peminjam, saringan Menunggu diterima.
 */

namespace Pikat\Admin;

use Pikat\Peminjam;
use Pikat\Pendaftaran;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

/** @param string $pesan Hanya tampil kalau tidak ada pesan titipan. */
function tampilkan_daftar_menunggu( string $pesan = '' ): void {
	$semua = Pendaftaran\menunggu();
	?>
	<div class="pikat-halaman">
		<div class="pikat-judul">
			<h1><?php esc_html_e( 'Peminjam', 'pikat-pinjam-alat' ); ?></h1>
			<?php tombol( alamat( 'peminjam', array( 'tampil' => 'tambah' ) ), __( 'Tambah peminjam', 'pikat-pinjam-alat' ), true ); ?>
		</div>
		<?php
		if ( '' !== $pesan && ! ambil_titipan() ) {
			kotak_pesan( 'warning', $pesan );
		}
		tampilkan_pesan();
		echo '<div class="pikat-alat">';
		saringan_peminjam( 'menunggu' );
		echo '</div>';
		tampilkan_tautan_daftar();
		if ( ! $semua ) {
			daftar_kosong( __( 'Tidak ada pendaftaran yang menunggu.', 'pikat-pinjam-alat' ), alamat( 'peminjam' ), __( 'Lihat peminjam aktif', 'pikat-pinjam-alat' ) );
		} else {
			tampilkan_form_pilih_daftar( $semua );
		}
		tampilkan_yang_ditolak( Pendaftaran\ditolak() );
		?>
	</div>
	<?php
}

/** Yang ditolak tidak menunggu petugas, jadi tidak ikut angka di menu dan tidak bisa dicentang bersama. */
function tampilkan_yang_ditolak( array $semua ): void {
	if ( ! $semua ) {
		return;
	}
	?>
	<h2><?php /* translators: %d: jumlah pendaftaran. */ echo esc_html( sprintf( __( 'Ditolak, belum diperbaiki (%d)', 'pikat-pinjam-alat' ), count( $semua ) ) ); ?></h2>
	<p class="pikat-redup"><?php esc_html_e( 'Orangnya masih bisa memperbaiki datanya dan mengirim lagi. Hapus kalau pendaftarannya memang palsu.', 'pikat-pinjam-alat' ); ?></p>
	<ul class="pikat-daftar">
		<?php foreach ( $semua as $baris ) : ?>
		<li class="pikat-baris pikat-polos">
			<div>
				<p><strong><?php echo esc_html( $baris->nama ); ?></strong> <span class="pikat-redup"><?php echo esc_html( $baris->kelompok ); ?></span></p>
				<p class="pikat-redup"><?php echo esc_html( $baris->identitas ); ?></p>
				<p><?php /* translators: 1: waktu, 2: alasan. */ echo esc_html( sprintf( __( 'Ditolak %1$s: %2$s', 'pikat-pinjam-alat' ), Waktu\tampil_kalimat( $baris->diputus_pada ), $baris->alasan ) ); ?></p>
			</div>
			<?php tombol( alamat( 'peminjam', array( 'tampil' => 'hapus-daftar', 'pilih' => array( $baris->id ), 'status' => 'ditolak' ) ), __( 'Hapus', 'pikat-pinjam-alat' ) ); ?>
		</li>
		<?php endforeach; ?>
	</ul>
	<?php
}

function tampilkan_tautan_daftar(): void {
	if ( ! Pendaftaran\menyala() ) {
		echo '<p>' . esc_html__( 'Pendaftaran sedang mati, jadi belum ada tautan yang bisa dibagikan. Admin situs bisa menyalakannya di dashboard, menu PIKAT.', 'pikat-pinjam-alat' ) . '</p>';
		return;
	}
	buka_form( 'pikat_ganti_kode_daftar' );
	?>
		<div class="pikat-isi">
			<label for="pikat-tautan-daftar"><?php esc_html_e( 'Tautan pendaftaran', 'pikat-pinjam-alat' ); ?></label>
			<input type="text" id="pikat-tautan-daftar" readonly value="<?php echo esc_attr( alamat( 'daftar', array( 'kode' => Pendaftaran\kode() ) ) ); ?>">
			<p class="pikat-redup"><?php esc_html_e( 'Salin dan bagikan, misalnya di grup kelas. Siapa pun yang punya tautan ini bisa mendaftar. Kalau tersebar ke orang luar, buat tautan baru, dan yang lama langsung tidak berlaku.', 'pikat-pinjam-alat' ); ?></p>
		</div>
		<p><button type="submit" class="pikat-tombol"><?php esc_html_e( 'Buat tautan baru', 'pikat-pinjam-alat' ); ?></button></p>
	<?php
	tutup_form();
}

/** Tombolnya di atas daftar, supaya tetap terjangkau saat pendaftarnya satu kelas. */
function tampilkan_form_pilih_daftar( array $semua ): void {
	buka_form( 'pikat_pilih_daftar' );
	?>
		<div class="pikat-deret">
			<button type="submit" class="pikat-tombol" name="kerja" value="terima"><?php esc_html_e( 'Terima yang dicentang', 'pikat-pinjam-alat' ); ?></button>
			<button type="submit" class="pikat-tombol pikat-bahaya" name="kerja" value="hapus"><?php esc_html_e( 'Hapus yang dicentang', 'pikat-pinjam-alat' ); ?></button>
			<span class="pikat-redup"><?php /* translators: %d: jumlah paling banyak. */ echo esc_html( sprintf( __( 'Paling banyak %d sekaligus.', 'pikat-pinjam-alat' ), Pendaftaran\MAKS_SEKALIGUS ) ); ?></span>
		</div>
		<label class="pikat-centang" id="pikat-centang-semua" data-paling="<?php echo (int) Pendaftaran\MAKS_SEKALIGUS; ?>" hidden><input type="checkbox"> <?php esc_html_e( 'Centang semua yang tidak perlu diperiksa', 'pikat-pinjam-alat' ); ?></label>
		<ul class="pikat-daftar">
			<?php
			foreach ( $semua as $baris ) :
				$masalah = Pendaftaran\masalah( $baris );
				?>
			<li class="pikat-baris pikat-polos">
				<div>
					<label class="pikat-centang"><input type="checkbox" name="pilih[]" value="<?php echo (int) $baris->id; ?>"<?php echo '' !== $masalah ? ' data-periksa="1"' : ''; ?>> <span><strong><?php echo esc_html( $baris->nama ); ?></strong> <span class="pikat-redup"><?php echo esc_html( $baris->kelompok ); ?></span></span></label>
					<p class="pikat-redup"><?php echo esc_html( $baris->identitas . ', +' . $baris->whatsapp ); ?></p>
					<p class="pikat-redup"><?php /* translators: %s: waktu mendaftar. */ echo esc_html( sprintf( __( 'Mendaftar %s', 'pikat-pinjam-alat' ), Waktu\tampil_kalimat( $baris->dibuat_pada ) ) ); ?></p>
					<?php if ( '' !== $masalah ) : ?>
					<p><strong><?php esc_html_e( 'Perlu diperiksa.', 'pikat-pinjam-alat' ); ?></strong> <?php echo esc_html( $masalah ); ?></p>
					<?php endif; ?>
				</div>
				<?php
				if ( '' !== $masalah ) {
					tombol( alamat_periksa_daftar( (int) $baris->id ), __( 'Periksa', 'pikat-pinjam-alat' ) );
				} else {
					printf(
						'<button type="submit" class="pikat-tombol" name="satu" value="%d" aria-label="%s">%s</button>',
						(int) $baris->id,
						/* translators: %s: nama pendaftar. */
						esc_attr( sprintf( __( 'Terima %s', 'pikat-pinjam-alat' ), $baris->nama ) ),
						esc_html__( 'Terima', 'pikat-pinjam-alat' )
					);
				}
				?>
			</li>
			<?php endforeach; ?>
		</ul>
	<?php
	tutup_form();
}

/** Data pendaftar bersebelahan dengan data yang sudah tercatat, supaya petugas bisa membandingkan (P-7). */
function tampilkan_periksa_pendaftaran( int $id ): void {
	$baris = Pendaftaran\rincian( $id );
	if ( ! $baris ) {
		tampilkan_daftar_menunggu( Pendaftaran\pesan_sudah_diurus() );
		return;
	}
	$masalah   = Pendaftaran\masalah( $baris );
	$terhalang = Pendaftaran\terhalang( $baris );
	$calon     = $terhalang ? array() : Pendaftaran\calon( $baris );
	?>
	<div class="pikat-halaman">
		<h1><?php /* translators: %s: nama pendaftar. */ echo esc_html( sprintf( __( 'Periksa pendaftaran %s', 'pikat-pinjam-alat' ), Peminjam\sebutan( $baris->nama, $baris->kelompok ) ) ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<p class="pikat-kembali"><a href="<?php echo esc_url( alamat_menunggu() ); ?>"><?php esc_html_e( 'Kembali ke yang menunggu', 'pikat-pinjam-alat' ); ?></a></p>
		<?php if ( '' !== $masalah ) : ?>
		<p><strong><?php echo esc_html( $masalah ); ?></strong></p>
		<?php endif; ?>
		<div class="pikat-sanding">
			<?php
			kartu_orang( __( 'Yang mendaftar', 'pikat-pinjam-alat' ), $baris, __( 'Mendaftar', 'pikat-pinjam-alat' ) );
			foreach ( $calon as $orang ) {
				kartu_orang( __( 'Yang sudah tercatat', 'pikat-pinjam-alat' ), $orang, __( 'Dicatat', 'pikat-pinjam-alat' ) );
			}
			?>
		</div>
		<?php
		foreach ( Pendaftaran\kembaran( $baris ) as $lain ) {
			printf(
				'<p class="pikat-kembali"><a href="%s">%s</a></p>',
				esc_url( alamat_periksa_daftar( (int) $lain->id ) ),
				/* translators: %s: nama pendaftar. */
				esc_html( sprintf( __( 'Bandingkan dengan pendaftaran %s', 'pikat-pinjam-alat' ), Peminjam\sebutan( $lain->nama, $lain->kelompok ) ) )
			);
		}
		if ( $terhalang ) {
			tampilkan_arahan_pemilik( $baris );
		} else {
			tampilkan_form_terima_daftar( $baris, $calon );
		}
		tampilkan_form_alasan( 'pikat_tolak_daftar', $id, __( 'Tolak', 'pikat-pinjam-alat' ), __( 'Orangnya membaca alasan ini, lalu bisa memperbaiki datanya dan mengirim lagi.', 'pikat-pinjam-alat' ), __( 'Tolak', 'pikat-pinjam-alat' ), Pendaftaran\MAKS_ALASAN );
		?>
		<h2><?php esc_html_e( 'Hapus', 'pikat-pinjam-alat' ); ?></h2>
		<p><?php esc_html_e( 'Untuk pendaftaran palsu. Akunnya ikut terhapus.', 'pikat-pinjam-alat' ); ?></p>
		<?php tombol( alamat( 'peminjam', array( 'tampil' => 'hapus-daftar', 'pilih' => array( $id ) ) ), __( 'Hapus pendaftaran', 'pikat-pinjam-alat' ) ); ?>
	</div>
	<?php
}

/** @param object $orang Baris pendaftaran atau peminjam. Nama kolomnya sama. */
function kartu_orang( string $judul, object $orang, string $label_waktu ): void {
	echo '<section><h2>' . esc_html( $judul ) . '</h2><dl class="pikat-rincian">';
	$kosong = __( '(kosong)', 'pikat-pinjam-alat' );
	$isi    = array(
		__( 'Nama', 'pikat-pinjam-alat' )      => $orang->nama,
		__( 'Identitas', 'pikat-pinjam-alat' ) => $orang->identitas,
		__( 'Kelompok', 'pikat-pinjam-alat' )  => $orang->kelompok,
		__( 'WhatsApp', 'pikat-pinjam-alat' )  => $orang->whatsapp ? '+' . $orang->whatsapp : null,
		__( 'Email', 'pikat-pinjam-alat' )     => $orang->email,
		$label_waktu                           => Waktu\tampil_lengkap( $orang->dibuat_pada ),
	);
	foreach ( $isi as $label => $nilai ) {
		// Yang kosong tetap ditulis, karena di sinilah kedua datanya dibandingkan.
		baris_rincian( $label, $nilai ? $nilai : $kosong );
	}
	echo '</dl></section>';
}

/** Menerimanya akan membuat akun kedua untuk orang yang sama, jadi petugas diarahkan ke orangnya. */
function tampilkan_arahan_pemilik( object $baris ): void {
	echo '<p>' . esc_html(
		null !== $baris->pemilik_arsip
			? __( 'Kalau memang orang yang sama, kembalikan dulu datanya dari arsip.', 'pikat-pinjam-alat' )
			: __( 'Kalau memang orang yang sama, mungkin dia lupa kata sandi akun lamanya. Bantu dari halaman orangnya, lalu hapus pendaftaran ini.', 'pikat-pinjam-alat' )
	) . '</p>';
	/* translators: %s: nama peminjam. */
	tombol( alamat( 'peminjam', array( 'tampil' => 'lihat', 'id' => $baris->pemilik_id ) ), sprintf( __( 'Buka data %s', 'pikat-pinjam-alat' ), Peminjam\sebutan( $baris->pemilik_nama, $baris->pemilik_kelompok ) ), true );
}

/** Tidak ada yang terpilih dari awal, supaya petugas benar-benar membandingkan dulu. */
function tampilkan_form_terima_daftar( object $baris, array $calon ): void {
	echo '<h2>' . esc_html__( 'Terima', 'pikat-pinjam-alat' ) . '</h2>';
	buka_form( 'pikat_terima_daftar', array( 'id' => $baris->id ) );
	?>
		<fieldset>
			<legend><?php esc_html_e( 'Siapa yang mendaftar ini?', 'pikat-pinjam-alat' ); ?></legend>
			<?php if ( null === $baris->pemilik_id ) : ?>
			<label class="pikat-centang"><input type="radio" name="orang" value="baru" required> <?php esc_html_e( 'Orang baru', 'pikat-pinjam-alat' ); ?></label>
			<?php endif; ?>
			<?php foreach ( $calon as $orang ) : ?>
			<label class="pikat-centang"><input type="radio" name="orang" value="<?php echo (int) $orang->id; ?>" required> <?php /* translators: %s: nama peminjam. */ echo esc_html( sprintf( __( 'Ini orangnya: %s', 'pikat-pinjam-alat' ), teks_pilihan_peminjam( $orang, array() ) ) ); ?></label>
			<?php endforeach; ?>
		</fieldset>
		<?php if ( $calon ) : ?>
		<p><?php esc_html_e( 'Pastikan orangnya sama. Setelah dihubungkan, akun ini bisa melihat seluruh riwayat pinjamannya.', 'pikat-pinjam-alat' ); ?></p>
		<p class="pikat-redup"><?php esc_html_e( 'Data yang sudah tercatat tidak ditimpa. Hanya isian yang kosong yang dilengkapi.', 'pikat-pinjam-alat' ); ?></p>
		<?php endif; ?>
		<button type="submit" class="pikat-tombol pikat-utama"><?php esc_html_e( 'Terima', 'pikat-pinjam-alat' ); ?></button>
	<?php
	tutup_form();
}

/** @param int[] $pilih ID pendaftaran. Yang sudah diurus petugas lain tidak ikut tampil. */
function tampilkan_hapus_pendaftaran( array $pilih ): void {
	$pilih = array_slice( $pilih, 0, Pendaftaran\MAKS_SEKALIGUS );
	// Dibawa dari tombol yang ditekan, supaya yang berubah di antara dua halaman ini ketahuan.
	$ditolak = 'ditolak' === kata_alamat( 'status' );
	$semua   = array_filter( $ditolak ? Pendaftaran\ditolak() : Pendaftaran\menunggu(), static fn( $b ) => in_array( (int) $b->id, $pilih, true ) );
	if ( ! $semua ) {
		$diperbaiki = $ditolak && $pilih && Pendaftaran\rincian( $pilih[0] );
		tampilkan_daftar_menunggu( $diperbaiki ? Pendaftaran\pesan_baru_diperbaiki() : Pendaftaran\pesan_sudah_diurus() );
		return;
	}
	?>
	<div class="pikat-halaman">
		<h1><?php /* translators: %d: jumlah pendaftaran. */ echo esc_html( sprintf( __( 'Hapus %d pendaftaran?', 'pikat-pinjam-alat' ), count( $semua ) ) ); ?></h1>
		<p><?php esc_html_e( 'Akunnya ikut terhapus dan tidak bisa dikembalikan. Kalau hanya datanya yang salah, tolak saja supaya orangnya bisa memperbaiki.', 'pikat-pinjam-alat' ); ?></p>
		<?php buka_form( 'pikat_hapus_daftar', array( 'status' => $ditolak ? 'ditolak' : 'menunggu' ) ); ?>
			<ul class="pikat-poin">
				<?php foreach ( $semua as $baris ) : ?>
				<li><?php echo esc_html( Peminjam\sebutan( $baris->nama, $baris->kelompok ) . ', ' . $baris->identitas ); ?><input type="hidden" name="pilih[]" value="<?php echo (int) $baris->id; ?>"></li>
				<?php endforeach; ?>
			</ul>
			<div class="pikat-deret">
				<button type="submit" class="pikat-tombol pikat-bahaya"><?php esc_html_e( 'Ya, hapus', 'pikat-pinjam-alat' ); ?></button>
				<?php tombol( alamat_menunggu(), __( 'Tidak jadi', 'pikat-pinjam-alat' ) ); ?>
			</div>
		<?php tutup_form(); ?>
	</div>
	<?php
}
