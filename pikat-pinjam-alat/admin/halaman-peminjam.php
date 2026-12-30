<?php
/**
 * Halaman Peminjam.
 */

namespace Pikat\Admin;

use Pikat\Akun;
use Pikat\Penahanan;
use Pikat\Peminjam;
use Pikat\Pendaftaran;
use Pikat\Pengajuan;
use Pikat\Status;
use Pikat\Stok;
use Pikat\Teks;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

function halaman_peminjam(): void {
	switch ( kata_alamat( 'tampil' ) ) {
		case 'tambah':
			tampilkan_form_peminjam( 0 );
			break;
		case 'ubah':
			tampilkan_form_peminjam( angka_alamat( 'id' ) );
			break;
		case 'lihat':
			tampilkan_peminjam( angka_alamat( 'id' ) );
			break;
		case 'arsipkan':
			tampilkan_arsip_peminjam( angka_alamat( 'id' ) );
			break;
		case 'sandi-baru':
			tampilkan_sandi_baru( angka_alamat( 'id' ) );
			break;
		case 'periksa-daftar':
			tampilkan_periksa_pendaftaran( angka_alamat( 'id' ) );
			break;
		case 'hapus-daftar':
			tampilkan_hapus_pendaftaran( id_alamat( 'pilih' ) );
			break;
		default:
			if ( 'menunggu' === kata_alamat( 'saring' ) ) {
				tampilkan_daftar_menunggu();
			} else {
				tampilkan_daftar_peminjam();
			}
	}
}

function saringan_peminjam( string $terpilih ): void {
	$pilihan = array(
		''         => __( 'Aktif', 'pikat-pinjam-alat' ),
		'arsip'    => __( 'Arsip', 'pikat-pinjam-alat' ),
		/* translators: %d: jumlah pendaftaran. */
		'menunggu' => sprintf( __( 'Menunggu diterima (%d)', 'pikat-pinjam-alat' ), Pendaftaran\jumlah_menunggu() ),
	);
	tampilkan_saringan( 'peminjam', $pilihan, $terpilih );
}

function tampilkan_daftar_peminjam(): void {
	$arsip      = 'arsip' === kata_alamat( 'saring' );
	$cari       = teks_alamat( 'cari' );
	$daftar     = Peminjam\daftar( $arsip, $cari );
	$tanggungan = Peminjam\semua_tanggungan();
	?>
	<div class="pikat-halaman">
		<div class="pikat-judul">
			<h1><?php esc_html_e( 'Peminjam', 'pikat-pinjam-alat' ); ?></h1>
			<?php tombol( alamat( 'peminjam', array( 'tampil' => 'tambah' ) ), __( 'Tambah peminjam', 'pikat-pinjam-alat' ), true ); ?>
		</div>
		<?php
		tampilkan_pesan();
		echo '<div class="pikat-alat">';
		saringan_peminjam( $arsip ? 'arsip' : '' );
		kotak_cari( 'peminjam', $arsip ? 'arsip' : '', $cari, __( 'Nama, identitas, atau kelompok', 'pikat-pinjam-alat' ) );
		echo '</div>';
		?>

		<?php
		if ( ! $daftar ) :
			if ( '' !== $cari ) {
				daftar_kosong( __( 'Tidak ada peminjam yang cocok.', 'pikat-pinjam-alat' ), alamat( 'peminjam' ), __( 'Tampilkan semua', 'pikat-pinjam-alat' ) );
			} elseif ( $arsip ) {
				daftar_kosong( __( 'Belum ada peminjam yang diarsipkan.', 'pikat-pinjam-alat' ), alamat( 'peminjam' ), __( 'Lihat yang aktif', 'pikat-pinjam-alat' ) );
			} else {
				daftar_kosong( __( 'Belum ada peminjam.', 'pikat-pinjam-alat' ), alamat( 'peminjam', array( 'tampil' => 'tambah' ) ), __( 'Tambah peminjam pertama', 'pikat-pinjam-alat' ) );
			}
			?>
		<?php else : ?>
		<ul class="pikat-daftar">
			<?php
			foreach ( $daftar as $orang ) :
				$ringkas = Peminjam\ringkas_tanggungan( $tanggungan[ (int) $orang->id ] ?? array() );
				?>
			<li class="pikat-baris pikat-polos">
				<div>
					<p><strong><a href="<?php echo esc_url( alamat( 'peminjam', array( 'tampil' => 'lihat', 'id' => $orang->id ) ) ); ?>"><?php echo esc_html( $orang->nama ); ?></a></strong> <span class="pikat-redup"><?php echo esc_html( (string) $orang->kelompok ); ?></span></p>
					<p class="pikat-redup"><?php echo esc_html( implode( ', ', array_filter( array( $orang->identitas, $orang->whatsapp ? '+' . $orang->whatsapp : null ) ) ) ); ?></p>
					<?php if ( $ringkas ) : ?>
					<p><?php echo esc_html( ucfirst( $ringkas ) ); ?></p>
					<?php endif; ?>
				</div>
				<?php
				if ( ! $arsip ) {
					tombol( alamat( 'peminjam', array( 'tampil' => 'ubah', 'id' => $orang->id ) ), __( 'Ubah', 'pikat-pinjam-alat' ) );
				}
				?>
			</li>
			<?php endforeach; ?>
		</ul>
		<?php endif; ?>
	</div>
	<?php
}

function peminjam_atau_pesan( int $id ): ?object {
	$orang = Peminjam\ambil( $id );
	if ( ! $orang ) {
		tampilkan_tidak_ditemukan( __( 'Peminjam tidak ditemukan.', 'pikat-pinjam-alat' ), alamat( 'peminjam' ) );
	}
	return $orang;
}

function kalimat_tanggungan( object $orang, array $tanggungan ): string {
	$ringkas = Peminjam\ringkas_tanggungan( $tanggungan );
	return $ringkas
		? $orang->nama . ' ' . $ringkas . '.'
		/* translators: %s: nama peminjam. */
		: sprintf( __( '%s tidak punya tanggungan.', 'pikat-pinjam-alat' ), $orang->nama );
}

function tampilkan_peminjam( int $id ): void {
	$orang = peminjam_atau_pesan( $id );
	if ( ! $orang ) {
		return;
	}
	$tanggungan = Peminjam\tanggungan( $id );
	$riwayat    = Peminjam\riwayat( $id );
	$siap       = Pengajuan\habis_pakai_siap( $id );
	$diterima   = Stok\diterima( $id );
	?>
	<div class="pikat-halaman">
		<h1><?php echo esc_html( Peminjam\sebutan( $orang->nama, $orang->kelompok ) ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<p class="pikat-kembali"><a href="<?php echo esc_url( alamat( 'peminjam' ) ); ?>"><?php esc_html_e( 'Kembali ke daftar peminjam', 'pikat-pinjam-alat' ); ?></a></p>

		<dl class="pikat-rincian">
			<?php
			if ( $orang->diarsipkan_pada ) {
				baris_rincian( __( 'Diarsipkan', 'pikat-pinjam-alat' ), Waktu\tampil_lengkap( $orang->diarsipkan_pada ) );
			}
			baris_rincian( __( 'Identitas', 'pikat-pinjam-alat' ), $orang->identitas );
			baris_rincian( __( 'Kelompok', 'pikat-pinjam-alat' ), $orang->kelompok );
			baris_rincian( __( 'Golongan', 'pikat-pinjam-alat' ), Peminjam\nama_golongan( $orang->golongan ) );
			baris_rincian( __( 'WhatsApp', 'pikat-pinjam-alat' ), $orang->whatsapp ? '+' . $orang->whatsapp : null );
			baris_rincian( __( 'Email', 'pikat-pinjam-alat' ), $orang->email );
			baris_rincian( __( 'Catatan', 'pikat-pinjam-alat' ), $orang->catatan );
			baris_rincian( __( 'Tanggungan', 'pikat-pinjam-alat' ), kalimat_tanggungan( $orang, $tanggungan ) );
			baris_rincian( __( 'Belum diambil', 'pikat-pinjam-alat' ), Pengajuan\ringkas_isi( $siap, 'jumlah_disetujui' ) );
			?>
		</dl>

		<?php tampilkan_penahanan( Penahanan\sebab( $orang ) ); ?>

		<?php if ( null === $orang->diarsipkan_pada ) : ?>
		<div class="pikat-deret">
			<?php
			tombol( alamat( 'peminjam', array( 'tampil' => 'ubah', 'id' => $id ) ), __( 'Ubah data', 'pikat-pinjam-alat' ) );
			if ( ! $tanggungan && ! $siap ) {
				tombol( alamat( 'peminjam', array( 'tampil' => 'arsipkan', 'id' => $id ) ), __( 'Arsipkan', 'pikat-pinjam-alat' ) );
			}
			?>
		</div>
			<?php tampilkan_akun( $orang ); ?>
		<?php else : ?>
			<?php buka_form( 'pikat_pulihkan_peminjam', array( 'id' => $id ) ); ?>
			<button type="submit" class="pikat-tombol"><?php esc_html_e( 'Kembalikan dari arsip', 'pikat-pinjam-alat' ); ?></button>
			<?php tutup_form(); ?>
		<?php endif; ?>

		<?php if ( $diterima ) : ?>
		<h2><?php esc_html_e( 'Barang habis pakai yang diterima', 'pikat-pinjam-alat' ); ?></h2>
		<ul class="pikat-daftar">
			<?php foreach ( $diterima as $mutasi ) : ?>
			<li class="pikat-baris pikat-polos">
				<div>
					<p><strong><a href="<?php echo esc_url( alamat_stok( (int) $mutasi->stok_id ) ); ?>"><?php echo esc_html( Teks\jumlah( abs( (int) $mutasi->perubahan ), $mutasi->satuan, $mutasi->nama ) ); ?></a></strong></p>
					<p><?php /* translators: 1: keperluan, 2: nama tempat. */ echo esc_html( sprintf( __( 'Untuk %1$s, dari %2$s', 'pikat-pinjam-alat' ), $mutasi->alasan, $mutasi->tempat ) ); ?></p>
					<p class="pikat-redup"><?php echo esc_html( oleh( $mutasi->dibuat_pada, $mutasi->dibuat_oleh ) ); ?></p>
				</div>
			</li>
			<?php endforeach; ?>
		</ul>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Riwayat pinjaman', 'pikat-pinjam-alat' ); ?></h2>
		<?php if ( ! $riwayat ) : ?>
			<p><?php esc_html_e( 'Belum pernah meminjam.', 'pikat-pinjam-alat' ); ?></p>
		<?php else : ?>
		<ul class="pikat-daftar">
			<?php foreach ( $riwayat as $pinjaman ) : ?>
			<li class="pikat-baris pikat-polos">
				<div>
					<p><strong><a href="<?php echo esc_url( alamat( 'meja', array( 'tampil' => 'detail', 'id' => $pinjaman->id ) ) ); ?>"><?php echo esc_html( $pinjaman->nomor ); ?></a></strong> <?php label_status( Status\hitung_pinjaman( $pinjaman ) ); ?></p>
					<p class="pikat-redup"><?php echo esc_html( kalimat_riwayat( $pinjaman ) ); ?></p>
				</div>
			</li>
			<?php endforeach; ?>
		</ul>
		<?php endif; ?>
	</div>
	<?php
}

/** Yang bisa dilepas petugas hanya unit hilang dan sanksi. Sisanya lepas sendiri begitu unitnya diurus (W-4). */
function tampilkan_penahanan( array $sebab ): void {
	if ( ! $sebab ) {
		return;
	}
	$tombol = array(
		'hilang' => array( 'pikat_lepas_hilang', __( 'Lepas penahanan', 'pikat-pinjam-alat' ) ),
		'sanksi' => array( 'pikat_cabut_sanksi', __( 'Cabut sanksi', 'pikat-pinjam-alat' ) ),
	);
	echo '<h2>' . esc_html__( 'Belum bisa mengajukan', 'pikat-pinjam-alat' ) . '</h2>';
	echo '<p>' . esc_html__( 'Lepas sendiri begitu semuanya beres. Kamu tetap bisa menyerahkan alat langsung ke orang ini.', 'pikat-pinjam-alat' ) . '</p>';
	foreach ( $sebab as $satu ) {
		echo '<p>' . esc_html( $satu['teks'] ) . '</p>';
		if ( isset( $tombol[ $satu['kode'] ] ) ) {
			form_lepas( ...$tombol[ $satu['kode'] ], id: $satu['id'] );
		}
	}
}

/** Bisa muncul beberapa kali di satu halaman, jadi id isiannya memuat ID barisnya. */
function form_lepas( string $aksi, string $tombol, int $id ): void {
	$lama  = isian_lama( $aksi );
	$kotak = str_replace( '_', '-', $aksi ) . '-' . $id;
	buka_form( $aksi, array( 'id' => $id ) );
	?>
		<div class="pikat-isi">
			<label for="<?php echo esc_attr( $kotak ); ?>"><?php esc_html_e( 'Alasan', 'pikat-pinjam-alat' ); ?></label>
			<input type="text" id="<?php echo esc_attr( $kotak ); ?>" name="alasan" maxlength="255" required value="<?php echo esc_attr( ( $lama['id'] ?? 0 ) === $id ? $lama['alasan'] : '' ); ?>">
		</div>
		<p><button type="submit" class="pikat-tombol"><?php echo esc_html( $tombol ); ?></button></p>
	<?php
	tutup_form();
}

/** Akun untuk mengajukan sendiri. Menghubungkan akun yang sudah ada hanya ditawarkan ke yang boleh mengubah akun (O-7). */
function tampilkan_akun( object $orang ): void {
	echo '<h2>' . esc_html__( 'Akun', 'pikat-pinjam-alat' ) . '</h2>';
	if ( null !== $orang->user_id ) {
		$user = get_userdata( (int) $orang->user_id );
		/* translators: %s: nama pengguna. */
		echo '<p>' . esc_html( $user ? sprintf( __( 'Bisa masuk dan mengajukan sendiri sebagai %s.', 'pikat-pinjam-alat' ), $user->user_login ) : __( 'Akunnya tidak ditemukan. Hubungi admin situs.', 'pikat-pinjam-alat' ) ) . '</p>';
		if ( $user && Akun\murni_peminjam( $user ) ) {
			tombol( alamat( 'peminjam', array( 'tampil' => 'sandi-baru', 'id' => $orang->id ) ), __( 'Buat kata sandi baru', 'pikat-pinjam-alat' ) );
		} elseif ( $user ) {
			echo '<p class="pikat-redup">' . esc_html( Akun\pesan_izin_lain() ) . '</p>';
		}
		return;
	}
	$lama = isian_lama( 'pikat_buat_akun' );
	?>
	<p>
		<?php
		echo esc_html(
			$orang->email
				/* translators: %s: email. */
				? sprintf( __( 'Dengan akun, orang ini bisa mengajukan pinjaman sendiri. Tautan untuk membuat kata sandi dikirim ke %s.', 'pikat-pinjam-alat' ), $orang->email )
				: __( 'Dengan akun, orang ini bisa mengajukan pinjaman sendiri. Emailnya kosong, jadi kata sandi awalnya tampil sekali di sini untuk kamu berikan ke orangnya.', 'pikat-pinjam-alat' )
		);
		?>
	</p>
	<?php buka_form( 'pikat_buat_akun', array( 'id' => $orang->id ) ); ?>
		<div class="pikat-isi">
			<label for="pikat-username"><?php esc_html_e( 'Nama pengguna', 'pikat-pinjam-alat' ); ?></label>
			<input type="text" id="pikat-username" name="username" minlength="3" maxlength="60" autocomplete="off" autocapitalize="off" required value="<?php echo esc_attr( $lama['username'] ?? Akun\usulan_username( $orang ) ); ?>">
		</div>
		<p><button type="submit" class="pikat-tombol"><?php esc_html_e( 'Buat akun', 'pikat-pinjam-alat' ); ?></button></p>
	<?php
	tutup_form();
	if ( ! current_user_can( 'edit_users' ) ) {
		return;
	}
	buka_form( 'pikat_hubungkan_akun', array( 'id' => $orang->id ) );
	?>
		<div class="pikat-isi">
			<label for="pikat-akun"><?php esc_html_e( 'Atau hubungkan akun yang sudah ada', 'pikat-pinjam-alat' ); ?></label>
			<input type="text" id="pikat-akun" name="akun" maxlength="100" autocomplete="off" autocapitalize="off" required value="<?php echo esc_attr( isian_lama( 'pikat_hubungkan_akun' )['akun'] ?? '' ); ?>">
			<p class="pikat-redup"><?php esc_html_e( 'Nama pengguna atau email. Pastikan akunnya memang milik orang ini.', 'pikat-pinjam-alat' ); ?></p>
		</div>
		<p><button type="submit" class="pikat-tombol"><?php esc_html_e( 'Hubungkan', 'pikat-pinjam-alat' ); ?></button></p>
	<?php
	tutup_form();
}

/** Muncul setelah identitas yang diketik ternyata milik orang lain, mungkin yang ada di arsip (O-10). */
function tautan_pemilik_identitas( string $identitas, int $kecuali ): void {
	$pemilik = '' === $identitas ? null : Peminjam\pemilik_identitas( $identitas );
	if ( $pemilik && (int) $pemilik->id !== $kecuali ) {
		printf(
			'<p class="pikat-kembali"><a href="%s">%s</a></p>',
			esc_url( alamat( 'peminjam', array( 'tampil' => 'lihat', 'id' => $pemilik->id ) ) ),
			/* translators: %s: nama peminjam. */
			esc_html( sprintf( __( 'Buka data %s', 'pikat-pinjam-alat' ), Peminjam\sebutan( $pemilik->nama, $pemilik->kelompok ) ) )
		);
	}
}

/** Misalnya "Diserahkan 5 Januari 2027 09.00, tenggat 6 Januari 2027 15.00. Tepat waktu." */
function kalimat_riwayat( object $pinjaman ): string {
	// Unit yang baru disiapkan, atau dilepas sebelum diambil, tidak punya waktu penyerahan.
	if ( null === $pinjaman->diserahkan_pada ) {
		/* translators: 1: waktu disiapkan, 2: tenggat. */
		return sprintf( __( 'Disiapkan %1$s, tenggat %2$s. Belum pernah diserahkan.', 'pikat-pinjam-alat' ), Waktu\tampil_kalimat( $pinjaman->disiapkan_pada ), Waktu\tampil_kalimat( $pinjaman->tenggat ) );
	}
	/* translators: 1: waktu diserahkan, 2: tenggat. */
	$kalimat   = sprintf( __( 'Diserahkan %1$s, tenggat %2$s.', 'pikat-pinjam-alat' ), Waktu\tampil_kalimat( $pinjaman->diserahkan_pada ), Waktu\tampil_kalimat( $pinjaman->tenggat ) );
	$ketepatan = ketepatan( $pinjaman );
	return '-' === $ketepatan ? $kalimat : $kalimat . ' ' . $ketepatan . '.';
}

/** Dinilai dari waktu diterima (A-17). Yang belum kembali baru bisa dinilai kalau tenggatnya lewat. */
function ketepatan( object $pinjaman ): string {
	if ( 'dibatalkan' === $pinjaman->status ) {
		return '-';
	}
	if ( Status\terlambat( $pinjaman->tenggat, $pinjaman->diterima_pada ) ) {
		return __( 'Terlambat', 'pikat-pinjam-alat' );
	}
	return $pinjaman->diterima_pada ? __( 'Tepat waktu', 'pikat-pinjam-alat' ) : '-';
}

/** Halaman tersendiri, supaya orangnya tidak hilang dari daftar karena salah tekan. */
function tampilkan_arsip_peminjam( int $id ): void {
	$orang = peminjam_atau_pesan( $id );
	if ( ! $orang ) {
		return;
	}
	?>
	<div class="pikat-halaman">
		<h1><?php /* translators: %s: nama peminjam. */ echo esc_html( sprintf( __( 'Arsipkan %s?', 'pikat-pinjam-alat' ), Peminjam\sebutan( $orang->nama, $orang->kelompok ) ) ); ?></h1>
		<p><?php esc_html_e( 'Orang ini tidak bisa dipilih saat menyerahkan alat, datanya tidak bisa diubah, dan identitasnya tidak bisa dipakai peminjam lain. Datanya bisa dikembalikan dari Arsip kapan saja.', 'pikat-pinjam-alat' ); ?></p>
		<?php buka_form( 'pikat_arsipkan_peminjam', array( 'id' => $id ) ); ?>
			<div class="pikat-deret">
				<button type="submit" class="pikat-tombol pikat-bahaya"><?php esc_html_e( 'Ya, arsipkan', 'pikat-pinjam-alat' ); ?></button>
				<?php tombol( alamat( 'peminjam', array( 'tampil' => 'lihat', 'id' => $id ) ), __( 'Tidak jadi', 'pikat-pinjam-alat' ) ); ?>
			</div>
		<?php tutup_form(); ?>
	</div>
	<?php
}

/** Halaman tersendiri yang menyebut nama orangnya, karena salah orang berarti mengeluarkan orang lain dari akunnya. */
function tampilkan_sandi_baru( int $id ): void {
	$orang = peminjam_atau_pesan( $id );
	if ( ! $orang ) {
		return;
	}
	$user = null === $orang->user_id || null !== $orang->diarsipkan_pada ? false : get_userdata( (int) $orang->user_id );
	if ( ! $user || ! Akun\murni_peminjam( $user ) ) {
		tampilkan_peminjam( $id );
		return;
	}
	?>
	<div class="pikat-halaman">
		<h1><?php /* translators: %s: nama peminjam. */ echo esc_html( sprintf( __( 'Buat kata sandi baru untuk %s?', 'pikat-pinjam-alat' ), Peminjam\sebutan( $orang->nama, $orang->kelompok ) ) ); ?></h1>
		<p><?php /* translators: %s: nama pengguna. */ echo esc_html( sprintf( __( 'Kata sandi lama akun %s langsung tidak berlaku, dan orangnya keluar dari semua perangkat. Kata sandi barunya tampil sekali untuk kamu berikan langsung ke orangnya.', 'pikat-pinjam-alat' ), $user->user_login ) ); ?></p>
		<?php if ( $user->user_email ) : ?>
		<p><?php esc_html_e( 'Akun ini punya email, jadi orangnya juga bisa memakai Lupa kata sandi sendiri di halaman masuk.', 'pikat-pinjam-alat' ); ?></p>
		<?php endif; ?>
		<?php buka_form( 'pikat_sandi_baru', array( 'id' => $id ) ); ?>
			<div class="pikat-deret">
				<button type="submit" class="pikat-tombol pikat-bahaya"><?php esc_html_e( 'Ya, buat yang baru', 'pikat-pinjam-alat' ); ?></button>
				<?php tombol( alamat( 'peminjam', array( 'tampil' => 'lihat', 'id' => $id ) ), __( 'Tidak jadi', 'pikat-pinjam-alat' ) ); ?>
			</div>
		<?php tutup_form(); ?>
	</div>
	<?php
}

/** @param int $id 0 untuk peminjam baru. */
function tampilkan_form_peminjam( int $id ): void {
	$orang = $id ? peminjam_atau_pesan( $id ) : null;
	if ( $id && ! $orang ) {
		return;
	}
	$lama  = isian_lama( 'pikat_simpan_peminjam' );
	$isian = $lama['peminjam'] ?? ( $orang ? array_map( 'strval', (array) $orang ) : array() );
	?>
	<div class="pikat-halaman">
		<h1><?php echo $id ? esc_html__( 'Ubah peminjam', 'pikat-pinjam-alat' ) : esc_html__( 'Tambah peminjam', 'pikat-pinjam-alat' ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<?php if ( $id ) : ?>
			<p><?php esc_html_e( 'Nama dan identitas di pinjaman lama tidak ikut berubah.', 'pikat-pinjam-alat' ); ?></p>
		<?php endif; ?>
		<?php buka_form( 'pikat_simpan_peminjam', array( 'id' => $id ) ); ?>
			<?php foreach ( isian_data_peminjam() as $kunci => $satu ) : ?>
			<div class="pikat-isi">
				<label for="pikat-peminjam-<?php echo esc_attr( $kunci ); ?>"><?php echo esc_html( $satu['label'] ); ?></label>
				<?php
				kotak_peminjam( $kunci, $satu, $isian, 'nama' === $kunci );
				if ( 'nama' === $kunci && $lama ) {
					pilihan_nama_kembar( $isian['nama'], $id, false );
				}
				if ( 'identitas' === $kunci && $lama ) {
					tautan_pemilik_identitas( $isian['identitas'], $id );
				}
				?>
			</div>
			<?php endforeach; ?>
			<div class="pikat-isi">
				<label for="pikat-golongan"><?php esc_html_e( 'Golongan', 'pikat-pinjam-alat' ); ?></label>
				<select id="pikat-golongan" name="peminjam[golongan]">
					<?php foreach ( Peminjam\GOLONGAN as $kode ) : ?>
					<option value="<?php echo esc_attr( $kode ); ?>" <?php selected( $kode, $isian['golongan'] ?? 'anggota' ); ?>><?php echo esc_html( Peminjam\nama_golongan( $kode ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="pikat-redup"><?php esc_html_e( 'Khusus boleh mengajukan barang yang dibatasi, dan tidak kena batas jumlah per jenis.', 'pikat-pinjam-alat' ); ?></p>
			</div>
			<div class="pikat-isi">
				<label for="pikat-catatan"><?php esc_html_e( 'Catatan', 'pikat-pinjam-alat' ); ?></label>
				<textarea id="pikat-catatan" name="peminjam[catatan]" rows="3" maxlength="5000"><?php echo esc_textarea( $isian['catatan'] ?? '' ); ?></textarea>
			</div>
			<div class="pikat-deret">
				<button type="submit" class="pikat-tombol pikat-utama"><?php esc_html_e( 'Simpan peminjam', 'pikat-pinjam-alat' ); ?></button>
				<a class="pikat-tombol" href="<?php echo esc_url( alamat( 'peminjam' ) ); ?>"><?php esc_html_e( 'Batal', 'pikat-pinjam-alat' ); ?></a>
			</div>
		<?php tutup_form(); ?>
	</div>
	<?php
}

/** Dipakai form Peminjam dan Serahkan, supaya isiannya selalu sama. */
function isian_data_peminjam(): array {
	return array(
		'nama'      => array( 'label' => __( 'Nama', 'pikat-pinjam-alat' ), 'jenis' => 'text', 'maks' => 191, 'bantuan' => '' ),
		'identitas' => array( 'label' => __( 'Identitas (opsional)', 'pikat-pinjam-alat' ), 'jenis' => 'text', 'maks' => 100, 'bantuan' => __( 'Misalnya NIM. Tidak boleh sama dengan orang lain.', 'pikat-pinjam-alat' ) ),
		'kelompok'  => array( 'label' => __( 'Kelompok (opsional)', 'pikat-pinjam-alat' ), 'jenis' => 'text', 'maks' => 100, 'bantuan' => __( 'Kelas, prodi, atau divisi.', 'pikat-pinjam-alat' ) ),
		'whatsapp'  => array( 'label' => __( 'Nomor WhatsApp (opsional)', 'pikat-pinjam-alat' ), 'jenis' => 'tel', 'maks' => 30, 'bantuan' => __( 'Misalnya 0812 3456 7890.', 'pikat-pinjam-alat' ) ),
		'email'     => array( 'label' => __( 'Email (opsional)', 'pikat-pinjam-alat' ), 'jenis' => 'email', 'maks' => 191, 'bantuan' => '' ),
	);
}

function kotak_peminjam( string $kunci, array $satu, array $isian, bool $wajib ): void {
	printf(
		'<input type="%1$s" id="pikat-peminjam-%2$s" name="peminjam[%2$s]" maxlength="%3$d" autocomplete="off" value="%4$s"%5$s>',
		esc_attr( $satu['jenis'] ),
		esc_attr( $kunci ),
		(int) $satu['maks'],
		esc_attr( $isian[ $kunci ] ?? '' ),
		$wajib ? ' required' : ''
	);
	if ( $satu['bantuan'] ) {
		printf( '<p class="pikat-redup">%s</p>', esc_html( $satu['bantuan'] ) );
	}
}

/**
 * Muncul setelah nama yang diketik ternyata sudah ada (O-3).
 *
 * @param bool $bisa_pakai Di Serahkan, orang yang sudah ada bisa langsung dipakai.
 */
function pilihan_nama_kembar( string $nama, int $kecuali, bool $bisa_pakai ): void {
	$kembar = '' === $nama ? array() : Peminjam\bernama( $nama, $kecuali );
	if ( ! $kembar ) {
		return;
	}
	?>
	<fieldset class="pikat-kembar">
		<legend><?php esc_html_e( 'Nama ini sudah ada', 'pikat-pinjam-alat' ); ?></legend>
		<input type="hidden" name="nama_dikonfirmasi" value="<?php echo esc_attr( $nama ); ?>">
		<?php foreach ( $kembar as $orang ) : ?>
			<?php if ( $bisa_pakai ) : ?>
			<label class="pikat-centang"><input type="radio" name="nama_sama" value="<?php echo (int) $orang->id; ?>"> <?php /* translators: %s: nama peminjam. */ echo esc_html( sprintf( __( 'Pakai %s', 'pikat-pinjam-alat' ), teks_pilihan_peminjam( $orang, array() ) ) ); ?></label>
			<?php else : ?>
			<a href="<?php echo esc_url( alamat( 'peminjam', array( 'tampil' => 'lihat', 'id' => $orang->id ) ) ); ?>"><?php /* translators: %s: nama peminjam. */ echo esc_html( sprintf( __( 'Lihat %s', 'pikat-pinjam-alat' ), teks_pilihan_peminjam( $orang, array() ) ) ); ?></a>
			<?php endif; ?>
		<?php endforeach; ?>
		<label class="pikat-centang"><input type="<?php echo $bisa_pakai ? 'radio' : 'checkbox'; ?>" name="nama_sama" value="baru"> <?php esc_html_e( 'Simpan sebagai orang lain', 'pikat-pinjam-alat' ); ?></label>
	</fieldset>
	<?php
}

/** Misalnya "Andi (TI-1A), NIM-001 - sedang membawa 2 unit, 1 terlambat". */
function teks_pilihan_peminjam( object $orang, array $tanggungan ): string {
	$teks    = Peminjam\sebutan( $orang->nama, $orang->kelompok ) . ( $orang->identitas ? ', ' . $orang->identitas : '' );
	$ringkas = Peminjam\ringkas_tanggungan( $tanggungan );
	return $ringkas ? $teks . ' - ' . $ringkas : $teks;
}

/** Tanggungannya ikut ditulis di pilihannya, supaya tetap terlihat tanpa JavaScript (O-9). */
function pilihan_peminjam( array $daftar, int $terpilih ): void {
	$tanggungan = Peminjam\semua_tanggungan();
	echo '<select name="peminjam_id" id="pikat-peminjam_id">';
	printf( '<option value="">%s</option>', esc_html__( 'Pilih peminjam', 'pikat-pinjam-alat' ) );
	foreach ( $daftar as $orang ) {
		$milik = $tanggungan[ (int) $orang->id ] ?? array();
		printf(
			'<option value="%d" data-tanggungan="%s" %s>%s</option>',
			(int) $orang->id,
			esc_attr( $milik ? kalimat_tanggungan( $orang, $milik ) : '' ),
			selected( (int) $orang->id, $terpilih, false ),
			esc_html( teks_pilihan_peminjam( $orang, $milik ) )
		);
	}
	echo '</select>';
}
