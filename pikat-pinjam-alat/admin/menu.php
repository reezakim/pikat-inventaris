<?php
/**
 * Menu PIKAT di dashboard. Kerja hariannya ada di halaman situs, jadi di sini hanya pintunya.
 */

namespace Pikat\Admin;

use Pikat\Halaman;
use Pikat\Jenis;
use Pikat\Kop;
use Pikat\Pendaftaran;
use Pikat\Pengaturan;

defined( 'ABSPATH' ) || exit;

/** Slug menu dashboard sebelum pindah ke halaman situs => bagiannya sekarang. */
const ALAMAT_LAMA = array(
	'pikat'          => 'meja',
	'pikat-peminjam' => 'peminjam',
	'pikat-unit'     => 'barang',
	'pikat-tempat'   => 'tempat',
);

// Lebih dulu dari pendaftaran menu. WordPress menolak slug yang tidak terdaftar tepat
// setelah hook ini selesai, dan itu terjadi sebelum admin_init.
add_action( 'admin_menu', __NAMESPACE__ . '\\alihkan_alamat_lama', 1 );
add_action( 'admin_menu', __NAMESPACE__ . '\\daftarkan_menu' );

/** Tautan yang sudah disimpan petugas tetap sampai ke tempat yang sama. */
function alihkan_alamat_lama(): void {
	$halaman = kata_alamat( 'page' );
	if ( 'admin.php' !== $GLOBALS['pagenow'] || ! isset( ALAMAT_LAMA[ $halaman ] ) ) {
		return;
	}
	$isian = array();
	foreach ( array( 'tampil', 'id', 'saring', 'cari', 'jenis_id', 'dari' ) as $kunci ) {
		$nilai = teks_alamat( $kunci );
		if ( '' !== $nilai ) {
			$isian[ $kunci ] = rawurlencode( $nilai );
		}
	}
	// Alamat menunya sendiri tidak dialihkan, karena di situ tombol Buka PIKAT berada.
	if ( 'pikat' === $halaman && ( ! $isian || ! Halaman\id() ) ) {
		return;
	}
	wp_safe_redirect( alamat( ALAMAT_LAMA[ $halaman ], $isian ) );
	exit;
}

function daftarkan_menu(): void {
	add_menu_page(
		__( 'PIKAT', 'pikat-pinjam-alat' ),
		__( 'PIKAT', 'pikat-pinjam-alat' ),
		'pikat_kelola',
		'pikat',
		__NAMESPACE__ . '\\tampilkan_menu_dashboard',
		'dashicons-clipboard',
		26
	);
}

/** Satu-satunya halaman PIKAT yang masih memakai gaya dashboard. */
function tampilkan_menu_dashboard(): void {
	$titipan = ambil_titipan();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'PIKAT', 'pikat-pinjam-alat' ); ?></h1>
		<?php
		if ( $titipan ) {
			wp_admin_notice( esc_html( $titipan['teks'] ), array( 'type' => $titipan['jenis'] ) );
		}
		if ( Halaman\id() ) {
			echo '<p>' . esc_html__( 'Serah terima, barang, peminjam, dan tempat diurus di halaman PIKAT di situsmu.', 'pikat-pinjam-alat' ) . '</p>';
			printf( '<p><a class="button button-primary" href="%s">%s</a></p>', esc_url( alamat( 'meja' ) ), esc_html__( 'Buka PIKAT', 'pikat-pinjam-alat' ) );
		} elseif ( current_user_can( 'manage_options' ) ) {
			echo '<p>' . esc_html__( 'Halaman PIKAT tidak ada, mungkin terhapus. Datanya tetap aman. Buat halamannya lagi supaya petugas bisa bekerja.', 'pikat-pinjam-alat' ) . '</p>';
			buka_form( 'pikat_buat_halaman' );
			printf( '<p><button type="submit" class="button button-primary">%s</button></p>', esc_html__( 'Buat halaman PIKAT', 'pikat-pinjam-alat' ) );
			tutup_form();
		} else {
			echo '<p>' . esc_html__( 'Halaman PIKAT tidak ada, mungkin terhapus. Minta admin situs membuatnya lagi dari menu ini.', 'pikat-pinjam-alat' ) . '</p>';
		}
		if ( current_user_can( 'manage_options' ) ) {
			tampilkan_form_pengaturan();
		}
		?>
	</div>
	<?php
}

function tampilkan_form_pengaturan(): void {
	$lama = isian_lama( 'pikat_simpan_pengaturan' );
	echo '<h2>' . esc_html__( 'Pengaturan', 'pikat-pinjam-alat' ) . '</h2>';
	buka_form( 'pikat_simpan_pengaturan' );
	?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="pikat-batas"><?php esc_html_e( 'Batas unit per jenis', 'pikat-pinjam-alat' ); ?></label></th>
				<td>
					<input type="number" class="small-text" id="pikat-batas" name="batas_per_jenis" min="1" max="<?php echo (int) Jenis\MAKS_PER_ORANG; ?>" required aria-describedby="pikat-batas-bantuan" value="<?php echo esc_attr( $lama['batas_per_jenis'] ?? (string) Pengaturan\batas_per_jenis() ); ?>">
					<p class="description" id="pikat-batas-bantuan"><?php esc_html_e( 'Paling banyak unit dari satu jenis yang boleh diminta dan dibawa satu peminjam golongan Anggota. Jenis yang punya batas sendiri memakai batasnya sendiri.', 'pikat-pinjam-alat' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Penahanan', 'pikat-pinjam-alat' ); ?></th>
				<td>
					<label><input type="checkbox" name="tahan_tanggungan" value="1" aria-describedby="pikat-tahan-bantuan" <?php checked( $lama['tahan_tanggungan'] ?? (bool) Pengaturan\nilai( 'pikat_tahan_tanggungan' ) ); ?>> <?php esc_html_e( 'Peminjam yang punya tanggungan belum bisa mengajukan', 'pikat-pinjam-alat' ); ?></label>
					<p class="description" id="pikat-tahan-bantuan"><?php esc_html_e( 'Tanggungan artinya unit terlambat, unit hilang, atau kelengkapan yang belum beres. Hanya untuk golongan Anggota, dan lepas sendiri begitu beres. Petugas tetap bisa menyerahkan alat langsung.', 'pikat-pinjam-alat' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="pikat-sanksi"><?php esc_html_e( 'Lama sanksi (jam)', 'pikat-pinjam-alat' ); ?></label></th>
				<td>
					<input type="number" class="small-text" id="pikat-sanksi" name="sanksi_jam" min="0" max="<?php echo (int) Pengaturan\MAKS_SANKSI; ?>" required aria-describedby="pikat-sanksi-bantuan" value="<?php echo esc_attr( $lama['sanksi_jam'] ?? (string) Pengaturan\nilai( 'pikat_sanksi_jam' ) ); ?>">
					<p class="description" id="pikat-sanksi-bantuan"><?php esc_html_e( 'Setelah mengembalikan unit yang terlambat, peminjam golongan Anggota belum bisa mengajukan selama ini. Isi 0 untuk tanpa sanksi. Mengubahnya tidak mengubah sanksi yang sudah berjalan.', 'pikat-pinjam-alat' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Email', 'pikat-pinjam-alat' ); ?></th>
				<td>
					<label><input type="checkbox" name="kirim_email" value="1" aria-describedby="pikat-email-bantuan" <?php checked( $lama['kirim_email'] ?? (bool) Pengaturan\nilai( 'pikat_kirim_email' ) ); ?>> <?php esc_html_e( 'Kirim email ke petugas dan peminjam', 'pikat-pinjam-alat' ); ?></label>
					<p class="description" id="pikat-email-bantuan"><?php esc_html_e( 'Petugas dikirimi saat ada pengajuan atau permintaan tambah waktu, tanpa nama peminjamnya. Peminjam dikirimi saat disetujui, ditolak, tenggatnya mendekat, tenggatnya lewat, dan ada pesan dari petugas. Penanggung jawab dikirimi saat ada laporan kerusakan baru, tanpa nama peminjam dan kerusakannya. Email kata sandi untuk akun baru tetap dikirim walaupun ini dimatikan.', 'pikat-pinjam-alat' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="pikat-ingatkan"><?php esc_html_e( 'Jarak pengingat (jam)', 'pikat-pinjam-alat' ); ?></label></th>
				<td>
					<input type="number" class="small-text" id="pikat-ingatkan" name="ingatkan_jam" min="0" max="<?php echo (int) Pengaturan\MAKS_INGATKAN; ?>" required aria-describedby="pikat-ingatkan-bantuan" value="<?php echo esc_attr( $lama['ingatkan_jam'] ?? (string) Pengaturan\nilai( 'pikat_ingatkan_jam' ) ); ?>">
					<p class="description" id="pikat-ingatkan-bantuan"><?php esc_html_e( 'Peminjam diingatkan sekian jam sebelum tenggat. Isi 0 untuk tanpa pengingat. Tenggat diperiksa tiap jam, tapi WordPress hanya memeriksanya saat ada yang membuka situs. Jadi emailnya bisa telat. Status Terlambat tidak pernah telat, karena selalu dihitung saat halamannya dibuka.', 'pikat-pinjam-alat' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Pendaftaran', 'pikat-pinjam-alat' ); ?></th>
				<td>
					<label><input type="checkbox" name="pendaftaran" value="1" aria-describedby="pikat-pendaftaran-bantuan" <?php checked( $lama['pendaftaran'] ?? Pendaftaran\menyala() ); ?>> <?php esc_html_e( 'Peminjam bisa mendaftar sendiri', 'pikat-pinjam-alat' ); ?></label>
					<p class="description" id="pikat-pendaftaran-bantuan"><?php esc_html_e( 'Hanya lewat tautan berkode yang dibagikan petugas, di menu Peminjam bagian Menunggu diterima. Pendaftar bisa melihat barang, tapi baru bisa mengajukan setelah diterima petugas.', 'pikat-pinjam-alat' ); ?></p>
				</td>
			</tr>
		</table>
		<p><button type="submit" class="button"><?php esc_html_e( 'Simpan pengaturan', 'pikat-pinjam-alat' ); ?></button></p>
	<?php
	tutup_form();

	tampilkan_form_kop();

	echo '<h2>' . esc_html__( 'Email percobaan', 'pikat-pinjam-alat' ) . '</h2>';
	/* translators: %s: email admin yang sedang login. */
	echo '<p>' . esc_html( sprintf( __( 'Dikirim ke %s untuk mengecek apakah server situsmu bisa mengirim email.', 'pikat-pinjam-alat' ), wp_get_current_user()->user_email ) ) . '</p>';
	buka_form( 'pikat_email_percobaan' );
	printf( '<p><button type="submit" class="button">%s</button></p>', esc_html__( 'Kirim email percobaan', 'pikat-pinjam-alat' ) );
	tutup_form();
}

/** Nama dan NIP di sini hanya tampil di cetakan, dan tidak pernah ditulis ke log. */
function tampilkan_form_kop(): void {
	$isi   = Kop\rapikan( isian_lama( 'pikat_simpan_kop' ) ?: Kop\ambil() );
	$label = array(
		'jabatan' => __( 'Jabatan', 'pikat-pinjam-alat' ),
		'nama'    => __( 'Nama', 'pikat-pinjam-alat' ),
		'nomor'   => __( 'NIP atau nomor lain, misalnya NIP 0001', 'pikat-pinjam-alat' ),
	);
	echo '<h2>' . esc_html__( 'Kop dan penanda tangan', 'pikat-pinjam-alat' ) . '</h2>';
	echo '<p>' . esc_html__( 'Dipakai di daftar barang yang dicetak dari menu Laporan. Yang kosong dicetak sebagai garis, supaya bisa ditulis tangan.', 'pikat-pinjam-alat' ) . '</p>';
	buka_form( 'pikat_simpan_kop' );
	echo '<table class="form-table" role="presentation">';
	foreach ( $isi['baris'] as $ke => $teks ) {
		/* translators: %d: nomor baris kop. */
		baris_isian_kop( sprintf( __( 'Kop baris %d', 'pikat-pinjam-alat' ), $ke + 1 ), "pikat-kop-$ke", "baris[$ke]", $teks );
	}
	baris_isian_kop( __( 'Kota', 'pikat-pinjam-alat' ), 'pikat-kop-kota', 'kota', $isi['kota'] );
	foreach ( $isi['penanda'] as $ke => $orang ) {
		foreach ( $orang as $kolom => $teks ) {
			/* translators: 1: urutan penanda tangan, 2: nama isian. */
			baris_isian_kop( sprintf( __( 'Penanda tangan %1$d: %2$s', 'pikat-pinjam-alat' ), $ke + 1, $label[ $kolom ] ), "pikat-penanda-$ke-$kolom", "penanda[$ke][$kolom]", $teks );
		}
	}
	echo '</table>';
	printf( '<p><button type="submit" class="button">%s</button></p>', esc_html__( 'Simpan kop', 'pikat-pinjam-alat' ) );
	tutup_form();
}

function baris_isian_kop( string $label, string $id, string $nama, string $nilai ): void {
	printf(
		'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="text" class="regular-text" id="%1$s" name="%3$s" maxlength="191" value="%4$s"></td></tr>',
		esc_attr( $id ),
		esc_html( $label ),
		esc_attr( $nama ),
		esc_attr( $nilai )
	);
}
