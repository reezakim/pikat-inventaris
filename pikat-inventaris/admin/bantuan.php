<?php
/**
 * Potongan yang dipakai banyak halaman: alamat, pesan, dan form.
 */

namespace Pikat\Admin;

use Pikat\Halaman;
use Pikat\Status;
use Pikat\Teks;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

/** Alamat satu bagian di halaman situs PIKAT: meja, barang, peminjam, atau tempat. */
function alamat( string $bagian, array $tambahan = array() ): string {
	return Halaman\alamat( $bagian, $tambahan );
}

/** Membaca angka dari alamat. Hanya untuk memilih tampilan, tidak mengubah data. */
function angka_alamat( string $kunci ): int {
	return absint( $_GET[ $kunci ] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
}

/** @return int[] Untuk isian berulang di alamat, misalnya dengan[]=3. */
function id_alamat( string $kunci ): array {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- hanya membaca tampilan, dan daftar_id() mengambil angkanya saja.
	return daftar_id( wp_unslash( $_GET[ $kunci ] ?? array() ) );
}

/** @return int[] Yang bukan angka dibuang. */
function daftar_id( mixed $nilai ): array {
	$nilai = is_array( $nilai ) ? array_filter( $nilai, 'is_scalar' ) : array();
	return array_values( array_unique( array_filter( array_map( 'absint', $nilai ) ) ) );
}

function kata_alamat( string $kunci ): string {
	return sanitize_key( $_GET[ $kunci ] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
}

function teks_alamat( string $kunci ): string {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- hanya membaca tampilan, dan dibersihkan Teks\bersihkan().
	return Teks\bersihkan( wp_unslash( $_GET[ $kunci ] ?? '' ) );
}

/**
 * Setelah form diproses halaman dialihkan, jadi pesannya dititipkan dulu di
 * database. Isian lama ikut dititipkan supaya petugas tidak mengetik ulang.
 */
function titip_pesan( string $jenis, string $teks, string $aksi = '', array $isian = array() ): void {
	set_transient( 'pikat_pesan_' . get_current_user_id(), compact( 'jenis', 'teks', 'aksi', 'isian' ), 5 * MINUTE_IN_SECONDS );
}

/** Titipan langsung dihapus begitu dibaca, karena isiannya bisa memuat nama peminjam. */
function ambil_titipan(): array {
	static $titipan = null;
	if ( null === $titipan ) {
		$kunci   = 'pikat_pesan_' . get_current_user_id();
		$titipan = get_transient( $kunci );
		$titipan = is_array( $titipan ) ? $titipan : array();
		if ( $titipan ) {
			delete_transient( $kunci );
		}
	}
	return $titipan;
}

function tampilkan_pesan(): void {
	$titipan = ambil_titipan();
	if ( $titipan ) {
		kotak_pesan( $titipan['jenis'], $titipan['teks'] );
	}
}

/** @param string $jenis success, warning, atau error. */
function kotak_pesan( string $jenis, string $teks ): void {
	printf( '<div class="pikat-pesan pikat-pesan-%s" role="%s"><p>%s</p></div>', esc_attr( $jenis ), 'error' === $jenis ? 'alert' : 'status', esc_html( $teks ) );
}

/** Isian yang tadi gagal disimpan, hanya untuk form yang sama. */
function isian_lama( string $aksi ): array {
	$titipan = ambil_titipan();
	return ( $titipan['aksi'] ?? '' ) === $aksi ? $titipan['isian'] : array();
}

/**
 * Pembuka form yang mengubah data. Nonce-nya selalu ikut, jadi tidak bisa terlupa.
 *
 * @param bool $berkas Formnya mengirim berkas. Nama aksinya ikut ditulis di alamat,
 *                     karena PHP mengosongkan seluruh isian kalau kirimannya terlalu besar.
 */
function buka_form( string $aksi, array $tersembunyi = array(), bool $berkas = false ): void {
	$tujuan = admin_url( 'admin-post.php' . ( $berkas ? '?action=' . $aksi : '' ) );
	?>
	<form method="post" action="<?php echo esc_url( $tujuan ); ?>"<?php echo $berkas ? ' enctype="multipart/form-data"' : ''; ?>>
		<input type="hidden" name="action" value="<?php echo esc_attr( $aksi ); ?>">
		<?php
		// Bukan wp_nonce_field(), karena id-nya selalu sama dan satu halaman bisa punya beberapa form.
		printf( '<input type="hidden" name="_wpnonce" value="%s">', esc_attr( wp_create_nonce( $aksi ) ) );
		wp_referer_field();
		foreach ( $tersembunyi as $nama => $nilai ) {
			printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $nama ), esc_attr( (string) $nilai ) );
		}
}

/**
 * Pembuka form yang hanya memilih tampilan, misalnya pencarian. Browser membuang isi
 * alamat setelah tanda tanya, padahal di tautan polos di situlah nomor halamannya.
 */
function buka_form_cari( string $bagian, array $tambahan = array(), string $kelas = 'pikat-cari' ): void {
	$pecahan = explode( '?', alamat( $bagian, $tambahan ), 2 );
	printf( '<form method="get" action="%s"%s>', esc_url( $pecahan[0] ), $kelas ? ' class="' . esc_attr( $kelas ) . '"' : '' );
	wp_parse_str( $pecahan[1] ?? '', $isian );
	foreach ( $isian as $nama => $nilai ) {
		printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $nama ), esc_attr( $nilai ) );
	}
}

function tutup_form(): void {
	echo '</form>';
}

/** Pilihan tempat. Tempat nonaktif hanya muncul kalau memang sedang terpilih. */
function pilihan_tempat( string $nama, int $terpilih, string $ajakan, bool $wajib = true ): void {
	printf( '<select name="%1$s" id="pikat-%1$s"%2$s>', esc_attr( $nama ), $wajib ? ' required' : '' );
	printf( '<option value="">%s</option>', esc_html( $ajakan ) );
	foreach ( \Pikat\Tempat\daftar() as $tempat ) {
		if ( (int) $tempat->aktif || (int) $tempat->id === $terpilih ) {
			printf(
				'<option value="%d" %s>%s</option>',
				(int) $tempat->id,
				selected( (int) $tempat->id, $terpilih, false ),
				esc_html( $tempat->nama )
			);
		}
	}
	echo '</select>';
}

function tombol( string $alamat, string $teks, bool $utama = false ): void {
	printf( '<a class="pikat-tombol%s" href="%s">%s</a>', $utama ? ' pikat-utama' : '', esc_url( $alamat ), esc_html( $teks ) );
}

/** Warnanya hanya bantuan, tulisannya selalu ada. */
function label_status( string $kode ): void {
	printf( '<span class="pikat-status pikat-status-%s">%s</span>', esc_attr( $kode ), esc_html( Status\nama( $kode ) ) );
}

/** Satu baris rincian. Yang tidak diisi dilewati. */
function baris_rincian( string $label, string|\Closure|null $isi ): void {
	if ( null === $isi || '' === $isi ) {
		return;
	}
	echo '<div><dt>' . esc_html( $label ) . '</dt><dd>';
	if ( $isi instanceof \Closure ) {
		$isi();
	} else {
		echo nl2br( esc_html( $isi ) );
	}
	echo '</dd></div>';
}

/** Misalnya "Selasa, 29 Desember 2026 15.00 oleh Petugas Satu". Akun petugas bisa saja sudah dihapus. */
function oleh( string $utc, ?string $user_id ): string {
	$user = get_userdata( (int) $user_id );
	/* translators: 1: waktu, 2: nama petugas. */
	return sprintf( __( '%1$s oleh %2$s', 'pikat-inventaris' ), Waktu\tampil_lengkap( $utc ), $user ? $user->display_name : __( 'petugas yang akunnya sudah dihapus', 'pikat-inventaris' ) );
}

/** Zona waktu yang salah membuat tenggat meleset berjam-jam, jadi selalu diperlihatkan. */
function keterangan_zona(): void {
	printf(
		'<p class="pikat-redup">%s</p>',
		/* translators: 1: jam sekarang, 2: nama zona waktu. */
		esc_html( sprintf( __( 'Menurut jam situs, sekarang %1$s (%2$s).', 'pikat-inventaris' ), Waktu\tampil_kalimat( Waktu\sekarang() ), wp_timezone_string() ) )
	);
}

/** Tampilan kosong selalu punya satu langkah berikutnya. */
function daftar_kosong( string $teks, string $alamat, string $ajakan ): void {
	echo '<div class="pikat-kosong"><p>' . esc_html( $teks ) . '</p>';
	tombol( $alamat, $ajakan );
	echo '</div>';
}

/**
 * Saringan di atas daftar, berupa tautan supaya alamatnya bisa disimpan.
 *
 * @param array<string, string> $pilihan Kode => tulisan. Kode kosong berarti tanpa saringan.
 */
function tampilkan_saringan( string $bagian, array $pilihan, string $terpilih ): void {
	echo '<nav class="pikat-saring" aria-label="' . esc_attr__( 'Saringan', 'pikat-inventaris' ) . '">';
	foreach ( $pilihan as $kode => $teks ) {
		printf(
			'<a href="%s"%s>%s</a>',
			esc_url( alamat( $bagian, '' === $kode ? array() : array( 'saring' => $kode ) ) ),
			$kode === $terpilih ? ' aria-current="true"' : '',
			esc_html( $teks )
		);
	}
	echo '</nav>';
}

function kotak_cari( string $bagian, string $saring, string $cari, string $label ): void {
	buka_form_cari( $bagian, '' === $saring ? array() : array( 'saring' => $saring ) );
	printf(
		'<label class="pikat-sembunyi" for="pikat-cari">%1$s</label><input type="search" id="pikat-cari" name="cari" value="%2$s" placeholder="%1$s"><button type="submit" class="pikat-tombol">%3$s</button>',
		esc_attr( $label ),
		esc_attr( $cari ),
		esc_html__( 'Cari', 'pikat-inventaris' )
	);
	tutup_form();
}

/** Dipakai kalau ID di alamat tidak menunjuk ke data mana pun. */
function tampilkan_tidak_ditemukan( string $teks, string $kembali ): void {
	?>
	<div class="pikat-halaman">
		<h1><?php esc_html_e( 'PIKAT', 'pikat-inventaris' ); ?></h1>
		<p><?php echo esc_html( $teks ); ?></p>
		<p><a class="pikat-tombol" href="<?php echo esc_url( $kembali ); ?>"><?php esc_html_e( 'Kembali', 'pikat-inventaris' ); ?></a></p>
	</div>
	<?php
}

/**
 * Tombol kamera dan galeri, dipakai semua form berfoto. Cukup sekali per halaman, karena
 * foto.js mencarinya lewat ID.
 *
 * @param string      $petunjuk    Siapa yang bisa melihat fotonya, atau apa yang boleh difoto.
 * @param bool        $pilih_ulang Browser tidak mengisi ulang pilihan berkas setelah gagal disimpan.
 * @param object|null $sekarang    Yang fotonya sudah tersimpan: nama dan foto_id.
 * @param bool        $bingkai     false kalau tidak ada foto lama yang akan diganti. Bingkainya
 *                                 baru ditampilkan foto.js setelah fotonya dipilih.
 */
function isian_foto( string $petunjuk, bool $pilih_ulang = false, ?object $sekarang = null, bool $bingkai = true ): void {
	$batas = wp_max_upload_size();
	?>
	<div class="pikat-bingkai" id="pikat-pratinjau"<?php echo $bingkai ? '' : ' hidden'; ?>>
		<?php
		if ( $bingkai ) {
			\Pikat\Publik\gambar_jenis( $sekarang ?? (object) array( 'nama' => __( 'Belum ada foto', 'pikat-inventaris' ), 'foto_id' => null ), 'large' );
		}
		?>
	</div>
	<div class="pikat-pilih-foto" id="pikat-pilih-foto"
		data-batas="<?php echo (int) $batas; ?>" data-sisi="<?php echo (int) \Pikat\Foto\SISI_TERPANJANG; ?>"
		data-proses="<?php esc_attr_e( 'Mengecilkan foto...', 'pikat-inventaris' ); ?>"
		data-siap="<?php /* translators: %s: ukuran berkas. */ esc_attr_e( 'Foto siap dikirim, %s.', 'pikat-inventaris' ); ?>"
		data-besar="<?php echo esc_attr( pesan_foto_besar() ); ?>">
		<label class="pikat-berkas pikat-utama"><?php esc_html_e( 'Ambil foto', 'pikat-inventaris' ); ?><input type="file" name="foto_kamera" accept="image/jpeg,image/png,image/webp" capture="environment" aria-describedby="pikat-foto-bantuan pikat-foto-status"></label>
		<label class="pikat-berkas"><?php esc_html_e( 'Pilih dari galeri', 'pikat-inventaris' ); ?><input type="file" name="foto" accept="image/jpeg,image/png,image/webp" aria-describedby="pikat-foto-bantuan pikat-foto-status"></label>
	</div>
	<p id="pikat-foto-status" role="status"></p>
	<?php if ( $pilih_ulang ) : ?>
	<p><strong><?php esc_html_e( 'Pilih fotonya lagi, karena tadi belum tersimpan.', 'pikat-inventaris' ); ?></strong></p>
	<?php endif; ?>
	<p class="pikat-redup" id="pikat-foto-bantuan">
		<?php
		echo esc_html( $petunjuk );
		/* translators: %s: ukuran berkas. */
		echo ' ' . esc_html( sprintf( __( 'JPEG, PNG, atau WebP, paling besar %s.', 'pikat-inventaris' ), size_format( $batas ) ) );
		?>
	</p>
	<?php
}

function pesan_foto_besar(): string {
	/* translators: %s: ukuran berkas. */
	return sprintf( __( 'Fotonya terlalu besar. Situs ini menerima paling besar %s. Kecilkan dulu, atau nyalakan JavaScript supaya dikecilkan otomatis.', 'pikat-inventaris' ), size_format( wp_max_upload_size() ) );
}

/** Tautan ke halaman sebelum dan sesudahnya. @param callable $tujuan Nomor halaman => alamatnya. */
function tampilkan_pindah_halaman( int $halaman, int $semua, callable $tujuan ): void {
	if ( $semua < 2 ) {
		return;
	}
	echo '<div class="pikat-deret">';
	if ( $halaman > 1 ) {
		tombol( $tujuan( $halaman - 1 ), __( 'Sebelumnya', 'pikat-inventaris' ) );
	}
	/* translators: 1: halaman sekarang, 2: jumlah halaman. */
	echo '<span class="pikat-redup">' . esc_html( sprintf( __( 'Halaman %1$d dari %2$d', 'pikat-inventaris' ), $halaman, $semua ) ) . '</span>';
	if ( $halaman < $semua ) {
		tombol( $tujuan( $halaman + 1 ), __( 'Berikutnya', 'pikat-inventaris' ) );
	}
	echo '</div>';
}

/**
 * Mengirim foto atau CSV, bukan halaman. Isinya milik orang tertentu, jadi tidak boleh
 * disimpan cache mana pun.
 *
 * @param array<string, string> $kepala Header tambahan, misalnya Content-Type.
 */
function kirim_berkas( int $kode, string $isi, array $kepala ): never {
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- nama ini yang dikenali plugin cache.
		define( 'DONOTCACHEPAGE', true );
	}
	// Spasi atau peringatan dari plugin lain akan merusak isinya.
	while ( ob_get_level() && ob_end_clean() ) {
		continue;
	}
	// Kalau PHP memampatkannya lagi, Content-Length jadi salah dan isinya terpotong.
	// phpcs:ignore WordPress.PHP.IniSet.Risky, Squiz.PHP.DiscouragedFunctions.Discouraged -- hanya untuk satu jawaban ini.
	ini_set( 'zlib.output_compression', '0' );
	status_header( $kode );
	header( 'Cache-Control: private, no-store' );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'X-Robots-Tag: noindex, nofollow' );
	foreach ( $kepala as $nama => $nilai ) {
		header( $nama . ': ' . $nilai );
	}
	header( 'Content-Length: ' . strlen( $isi ) );
	echo $isi; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- isi berkas, bukan HTML.
	exit;
}
