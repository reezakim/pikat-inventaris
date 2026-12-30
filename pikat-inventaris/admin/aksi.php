<?php
/**
 * Penerima semua form PIKAT.
 *
 * Setiap penangan memakai urutan yang sama: hak akses, nonce, bersihkan input,
 * lalu serahkan ke includes/ yang menjalankan aturannya.
 */

namespace Pikat\Admin;

use Pikat\Akun;
use Pikat\Csv;
use Pikat\Email;
use Pikat\Gagal;
use Pikat\Halaman;
use Pikat\HapusData;
use Pikat\Impor;
use Pikat\Jenis;
use Pikat\Kasus;
use Pikat\Kategori;
use Pikat\Kop;
use Pikat\Penahanan;
use Pikat\Peminjam;
use Pikat\Pendaftaran;
use Pikat\Penerimaan;
use Pikat\Pengajuan;
use Pikat\Pengaturan;
use Pikat\Pinjaman;
use Pikat\Status;
use Pikat\TambahWaktu;
use Pikat\Stok;
use Pikat\Teks;
use Pikat\Tempat;
use Pikat\TindakLanjut;
use Pikat\Unit;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

/**
 * Satu daftar untuk semua form, supaya tes bisa memastikan tidak ada yang
 * lupa memeriksa hak akses dan nonce.
 *
 * @return array<string, callable> Nama aksi => penangannya.
 */
function daftar_aksi(): array {
	return array(
		'pikat_simpan_tempat'      => __NAMESPACE__ . '\\tangani_simpan_tempat',
		'pikat_simpan_kategori'    => __NAMESPACE__ . '\\tangani_simpan_kategori',
		'pikat_hapus_kategori'     => __NAMESPACE__ . '\\tangani_hapus_kategori',
		'pikat_simpan_jenis'       => __NAMESPACE__ . '\\tangani_simpan_jenis',
		'pikat_arsipkan_jenis'     => __NAMESPACE__ . '\\tangani_arsipkan_jenis',
		'pikat_stok_masuk'         => __NAMESPACE__ . '\\tangani_stok_masuk',
		'pikat_stok_keluar'        => __NAMESPACE__ . '\\tangani_stok_keluar',
		'pikat_stok_koreksi'       => __NAMESPACE__ . '\\tangani_stok_koreksi',
		'pikat_stok_batas'         => __NAMESPACE__ . '\\tangani_stok_batas',
		'pikat_simpan_unit'        => __NAMESPACE__ . '\\tangani_simpan_unit',
		'pikat_arsipkan'           => __NAMESPACE__ . '\\tangani_arsipkan',
		'pikat_sudah_pulang'       => __NAMESPACE__ . '\\tangani_sudah_pulang',
		'pikat_simpan_peminjam'    => __NAMESPACE__ . '\\tangani_simpan_peminjam',
		'pikat_arsipkan_peminjam'  => __NAMESPACE__ . '\\tangani_arsipkan_peminjam',
		'pikat_pulihkan_peminjam'  => __NAMESPACE__ . '\\tangani_pulihkan_peminjam',
		'pikat_buat_akun'          => __NAMESPACE__ . '\\tangani_buat_akun',
		'pikat_hubungkan_akun'     => __NAMESPACE__ . '\\tangani_hubungkan_akun',
		'pikat_sandi_baru'         => __NAMESPACE__ . '\\tangani_sandi_baru',
		'pikat_pilih_daftar'       => __NAMESPACE__ . '\\tangani_pilih_daftar',
		'pikat_terima_daftar'      => __NAMESPACE__ . '\\tangani_terima_daftar',
		'pikat_tolak_daftar'       => __NAMESPACE__ . '\\tangani_tolak_daftar',
		'pikat_hapus_daftar'       => __NAMESPACE__ . '\\tangani_hapus_daftar',
		'pikat_ganti_kode_daftar'  => __NAMESPACE__ . '\\tangani_ganti_kode_daftar',
		'pikat_serahkan'           => __NAMESPACE__ . '\\tangani_serahkan',
		'pikat_setujui'            => __NAMESPACE__ . '\\tangani_setujui',
		'pikat_tolak'              => __NAMESPACE__ . '\\tangani_tolak',
		'pikat_serahkan_siap'      => __NAMESPACE__ . '\\tangani_serahkan_siap',
		'pikat_lepas'              => __NAMESPACE__ . '\\tangani_lepas',
		'pikat_setujui_waktu'      => __NAMESPACE__ . '\\tangani_setujui_waktu',
		'pikat_tolak_waktu'        => __NAMESPACE__ . '\\tangani_tolak_waktu',
		'pikat_lepas_hilang'       => __NAMESPACE__ . '\\tangani_lepas_hilang',
		'pikat_cabut_sanksi'       => __NAMESPACE__ . '\\tangani_cabut_sanksi',
		'pikat_hubungkan_peminjam' => __NAMESPACE__ . '\\tangani_hubungkan_peminjam',
		'pikat_tindak_lanjut'      => __NAMESPACE__ . '\\tangani_tindak_lanjut',
		'pikat_ubah_tenggat'       => __NAMESPACE__ . '\\tangani_ubah_tenggat',
		'pikat_nyatakan_hilang'    => __NAMESPACE__ . '\\tangani_nyatakan_hilang',
		'pikat_batalkan'           => __NAMESPACE__ . '\\tangani_batalkan',
		'pikat_terima'             => __NAMESPACE__ . '\\tangani_terima',
		'pikat_terima_susulan'     => __NAMESPACE__ . '\\tangani_terima_susulan',
		'pikat_tutup'              => __NAMESPACE__ . '\\tangani_tutup',
		'pikat_periksa'            => __NAMESPACE__ . '\\tangani_periksa',
		'pikat_lapor_rusak'        => __NAMESPACE__ . '\\tangani_lapor_rusak',
		'pikat_tutup_kasus'        => __NAMESPACE__ . '\\tangani_tutup_kasus',
		'pikat_tambah_foto_kasus'  => __NAMESPACE__ . '\\tangani_tambah_foto_kasus',
		'pikat_hapus_foto_kasus'   => __NAMESPACE__ . '\\tangani_hapus_foto_kasus',
		'pikat_unggah_impor'       => __NAMESPACE__ . '\\tangani_unggah_impor',
		'pikat_simpan_impor'       => __NAMESPACE__ . '\\tangani_simpan_impor',
		'pikat_batal_impor'        => __NAMESPACE__ . '\\tangani_batal_impor',
		'pikat_buat_halaman'       => __NAMESPACE__ . '\\tangani_buat_halaman',
		'pikat_simpan_pengaturan'  => __NAMESPACE__ . '\\tangani_simpan_pengaturan',
		'pikat_simpan_kop'         => __NAMESPACE__ . '\\tangani_simpan_kop',
		'pikat_simpan_hapus_data'  => __NAMESPACE__ . '\\tangani_simpan_hapus_data',
		'pikat_email_percobaan'    => __NAMESPACE__ . '\\tangani_email_percobaan',
	);
}

foreach ( daftar_aksi() as $pikat_aksi => $pikat_penangan ) {
	add_action( 'admin_post_' . $pikat_aksi, $pikat_penangan );
	add_action( 'admin_post_nopriv_' . $pikat_aksi, __NAMESPACE__ . '\\minta_masuk' );
}

/** Loginnya habis selagi form terbuka. Tanpa ini orangnya hanya melihat halaman kosong. */
function minta_masuk(): never {
	wp_safe_redirect( alamat( '', array( 'masuk' => 'habis' ) ) );
	exit;
}

/** Langkah 1 dan 2: hak akses, lalu nonce (H-2). */
function pastikan_boleh( string $aksi, string $izin = 'pikat_kelola' ): void {
	pastikan_akses( $izin );
	check_admin_referer( $aksi );
}

/**
 * Untuk form yang membawa berkas. Kiriman yang terlalu besar sampai di sini tanpa isi sama sekali.
 *
 * @param string $kembali Dipakai kalau browser tidak menyebut halaman asalnya.
 * @param string $pesan   Kalau berkasnya bukan foto.
 */
function pastikan_boleh_mengunggah( string $aksi, string $kembali, string $pesan = '' ): void {
	pastikan_akses();
	if ( kiriman_terpotong() ) {
		// Nonce-nya ikut hilang, jadi hanya boleh menjelaskan dan tidak menyimpan apa pun.
		titip_pesan( 'error', '' === $pesan ? pesan_foto_besar() : $pesan );
		wp_safe_redirect( wp_get_raw_referer() ? wp_get_raw_referer() : $kembali );
		exit;
	}
	check_admin_referer( $aksi );
}

function pastikan_akses( string $izin = 'pikat_kelola' ): void {
	if ( ! current_user_can( $izin ) ) {
		wp_die(
			esc_html__( 'Akunmu tidak punya izin untuk ini.', 'pikat-inventaris' ),
			esc_html__( 'Tidak punya izin', 'pikat-inventaris' ),
			array(
				'response'  => 403,
				'back_link' => true,
			)
		);
	}
}

/**
 * Menjalankan aksi lalu mengalihkan halaman, supaya menekan refresh tidak
 * mengirim form dua kali.
 *
 * @param callable $kerja Mengembalikan pesan berhasil, atau melempar Gagal. Kalau
 *                        tersimpan tapi ada yang perlu dicek, kembalikan peringatan().
 * @param string|\Closure $kalau_berhasil Alamat berikutnya. Fungsi, kalau alamatnya baru
 *                        diketahui setelah tersimpan.
 */
function selesaikan( string $aksi, callable $kerja, string|\Closure $kalau_berhasil, string $kalau_gagal, array $isian = array() ): never {
	try {
		$pesan = $kerja();
		titip_pesan( ...( is_array( $pesan ) ? $pesan : array( 'success', $pesan ) ) );
		$tujuan = is_string( $kalau_berhasil ) ? $kalau_berhasil : $kalau_berhasil();
	} catch ( Gagal $e ) {
		titip_pesan( 'error', $e->getMessage(), $aksi, Gagal::MUAT_ULANG === $e->getCode() ? array() : $isian );
		$tujuan = $kalau_gagal;
	}
	wp_safe_redirect( $tujuan );
	exit;
}

/** @return array{string, string} Jenis dan teks untuk titip_pesan(). */
function peringatan( string $teks ): array {
	return array( 'warning', $teks );
}

// Nonce sudah diperiksa pastikan_boleh() di awal setiap penangan.
// phpcs:disable WordPress.Security.NonceVerification.Missing

function kiriman_teks( string $kunci ): string {
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- dibersihkan Teks\bersihkan(), yang tidak membuang teks seperti "<2m>".
	return Teks\bersihkan( wp_unslash( $_POST[ $kunci ] ?? '' ) );
}

function kiriman_paragraf( string $kunci ): string {
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- dibersihkan Teks\bersihkan_paragraf().
	return Teks\bersihkan_paragraf( wp_unslash( $_POST[ $kunci ] ?? '' ) );
}

function kiriman_angka( string $kunci ): int {
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- angka() hanya mengembalikan bilangan bulat.
	return angka( $_POST[ $kunci ] ?? 0 );
}

/** Untuk isian bertingkat, misalnya kelengkapan[0][nama]. */
function kiriman_daftar( string $kunci ): array {
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- bentuknya berbeda tiap form, jadi setiap isinya dibersihkan pemanggilnya.
	$nilai = wp_unslash( $_POST[ $kunci ] ?? array() );
	return is_array( $nilai ) ? $nilai : array();
}

function kiriman_kelengkapan(): array {
	$hasil = array();
	foreach ( kiriman_daftar( 'kelengkapan' ) as $baris ) {
		if ( is_array( $baris ) ) {
			$hasil[] = array(
				'nama'   => Teks\bersihkan( $baris['nama'] ?? '' ),
				'jumlah' => angka( $baris['jumlah'] ?? 0 ),
			);
		}
	}
	return $hasil;
}

/** PHP mengosongkan semua isian kalau kirimannya melebihi post_max_size. */
function kiriman_terpotong(): bool {
	return ! $_POST && ! $_FILES && absint( $_SERVER['CONTENT_LENGTH'] ?? 0 ) > 0;
}

function kode_unggahan( string $kunci ): int {
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- hanya dibandingkan dengan kode milik PHP.
	$kode = $_FILES[ $kunci ]['error'] ?? UPLOAD_ERR_NO_FILE;
	return is_int( $kode ) ? $kode : UPLOAD_ERR_PARTIAL;
}

/** @return string|null Letak foto yang diunggah. Isinya diperiksa Foto\simpan(), bukan di sini. */
function kiriman_foto( string $kunci ): ?string {
	$kode = kode_unggahan( $kunci );
	if ( UPLOAD_ERR_NO_FILE === $kode ) {
		return null;
	}
	if ( UPLOAD_ERR_INI_SIZE === $kode || UPLOAD_ERR_FORM_SIZE === $kode ) {
		Gagal::lempar( pesan_foto_besar() );
	}
	// Memastikan letaknya benar dari PHP, bukan berkas server yang disebut pengirim.
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- letaknya dibuat PHP, dan ada kalau kodenya UPLOAD_ERR_OK.
	if ( UPLOAD_ERR_OK !== $kode || ! is_uploaded_file( $_FILES[ $kunci ]['tmp_name'] ) ) {
		Gagal::lempar( __( 'Fotonya tidak terkirim dengan utuh. Coba lagi.', 'pikat-inventaris' ) );
	}
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- sudah lolos is_uploaded_file() di atas.
	return $_FILES[ $kunci ]['tmp_name'];
}

/** Isi berkas CSV yang diunggah. Bentuknya diperiksa Csv\baca(). */
function kiriman_csv( string $kunci ): string {
	$kode = kode_unggahan( $kunci );
	if ( UPLOAD_ERR_NO_FILE === $kode ) {
		Gagal::lempar( __( 'Pilih dulu berkas CSV-nya.', 'pikat-inventaris' ) );
	}
	if ( UPLOAD_ERR_INI_SIZE === $kode || UPLOAD_ERR_FORM_SIZE === $kode ) {
		Gagal::lempar( Csv\pesan_besar() );
	}
	// Dibaca lebih satu byte saja, cukup untuk tahu berkasnya kebesaran tanpa memuat semuanya.
	// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- letaknya dibuat PHP, dan ada kalau kodenya UPLOAD_ERR_OK.
	$isi = UPLOAD_ERR_OK === $kode && is_uploaded_file( $_FILES[ $kunci ]['tmp_name'] )
		? file_get_contents( $_FILES[ $kunci ]['tmp_name'], false, null, 0, Csv\BYTE_MAKSIMAL + 1 )
		: false;
	// phpcs:enable WordPress.Security.ValidatedSanitizedInput
	if ( false === $isi ) {
		Gagal::lempar( __( 'Berkasnya tidak terkirim dengan utuh. Coba lagi.', 'pikat-inventaris' ) );
	}
	return $isi;
}

/** isian_foto() punya dua tombol: kamera dan galeri. */
function kiriman_satu_foto(): ?string {
	$dipilih = array_values( array_filter( array( 'foto_kamera', 'foto' ), static fn( $k ) => UPLOAD_ERR_NO_FILE !== kode_unggahan( $k ) ) );
	if ( count( $dipilih ) > 1 ) {
		Gagal::lempar( __( 'Fotonya terpilih dua. Pakai salah satu saja, dari kamera atau galeri.', 'pikat-inventaris' ) );
	}
	return $dipilih ? kiriman_foto( $dipilih[0] ) : null;
}

/** Dititipkan bersama isian yang ditolak, supaya petugas diberi tahu untuk memilihnya lagi. */
function foto_dipilih(): bool {
	return array( UPLOAD_ERR_NO_FILE, UPLOAD_ERR_NO_FILE ) !== array( kode_unggahan( 'foto_kamera' ), kode_unggahan( 'foto' ) );
}

function kiriman_peminjam(): array {
	$kiriman = kiriman_daftar( 'peminjam' );
	$hasil   = array();
	foreach ( array( 'nama', 'identitas', 'kelompok', 'whatsapp', 'email' ) as $kunci ) {
		$hasil[ $kunci ] = Teks\bersihkan( $kiriman[ $kunci ] ?? '' );
	}
	$hasil['catatan'] = Teks\bersihkan_paragraf( $kiriman['catatan'] ?? '' );
	// Form Serahkan tidak punya isian ini, dan yang tidak dikirim tidak boleh dianggap Anggota.
	if ( isset( $kiriman['golongan'] ) ) {
		$hasil['golongan'] = Teks\bersihkan( $kiriman['golongan'] );
	}
	return $hasil;
}

/**
 * Jawaban petugas atas peringatan nama kembar: 'baru', atau ID orang yang dipakai.
 * Kosong kalau namanya sudah diganti sejak peringatan itu muncul, karena jawabannya
 * untuk orang yang berbeda.
 */
function jawaban_nama_kembar( string $nama ): string {
	return kiriman_teks( 'nama_dikonfirmasi' ) === $nama ? kiriman_teks( 'nama_sama' ) : '';
}

// phpcs:enable

/** absint() mengubah -3 menjadi 3, padahal jumlah minus harus dianggap salah. */
function angka( mixed $nilai ): int {
	return is_scalar( $nilai ) ? max( 0, (int) $nilai ) : 0;
}

/** Hanya administrator, karena yang dibuat adalah halaman situs. */
function tangani_buat_halaman(): void {
	pastikan_boleh( 'pikat_buat_halaman', 'manage_options' );
	$menu = admin_url( 'admin.php?page=pikat' );
	selesaikan(
		'pikat_buat_halaman',
		static function (): string {
			if ( ! Halaman\buat() ) {
				Gagal::lempar( __( 'Halaman PIKAT belum bisa dibuat. Coba lagi sebentar.', 'pikat-inventaris' ) );
			}
			return __( 'Halaman PIKAT dibuat.', 'pikat-inventaris' );
		},
		$menu,
		$menu
	);
}

function tangani_simpan_pengaturan(): void {
	pastikan_boleh( 'pikat_simpan_pengaturan', 'manage_options' );
	$isian = array(
		'batas_per_jenis'  => kiriman_teks( 'batas_per_jenis' ),
		'tahan_tanggungan' => '1' === kiriman_teks( 'tahan_tanggungan' ),
		'sanksi_jam'       => kiriman_teks( 'sanksi_jam' ),
		'kirim_email'      => '1' === kiriman_teks( 'kirim_email' ),
		'ingatkan_jam'     => kiriman_teks( 'ingatkan_jam' ),
		'pendaftaran'      => '1' === kiriman_teks( 'pendaftaran' ),
	);
	$menu  = admin_url( 'admin.php?page=pikat' );
	selesaikan(
		'pikat_simpan_pengaturan',
		static function () use ( $isian ): string {
			Pengaturan\simpan( $isian );
			return __( 'Pengaturan disimpan.', 'pikat-inventaris' );
		},
		$menu,
		$menu,
		$isian
	);
}

/** Dibersihkan Kop\rapikan(), karena bentuknya sama dengan yang disimpan. */
function tangani_simpan_kop(): void {
	pastikan_boleh( 'pikat_simpan_kop', 'manage_options' );
	$isian = Kop\rapikan(
		array(
			'baris'   => kiriman_daftar( 'baris' ),
			'kota'    => kiriman_teks( 'kota' ),
			'penanda' => kiriman_daftar( 'penanda' ),
		)
	);
	$menu  = admin_url( 'admin.php?page=pikat' );
	selesaikan(
		'pikat_simpan_kop',
		static function () use ( $isian ): string {
			Kop\simpan( $isian );
			return __( 'Kop dan penanda tangan disimpan.', 'pikat-inventaris' );
		},
		$menu,
		$menu,
		$isian
	);
}

/** Terpisah dari pengaturan lain, supaya tidak ikut menyala karena menyimpan hal lain (U-5). */
function tangani_simpan_hapus_data(): void {
	pastikan_boleh( 'pikat_simpan_hapus_data', 'manage_options' );
	$nyala = '1' === kiriman_teks( 'hapus_data' );
	$menu  = admin_url( 'admin.php?page=pikat' );
	selesaikan(
		'pikat_simpan_hapus_data',
		static function () use ( $nyala ): string|array {
			HapusData\atur( $nyala );
			return $nyala
				? peringatan( __( 'Disimpan. Semua data PIKAT akan ikut terhapus kalau plugin ini dihapus.', 'pikat-inventaris' ) )
				: __( 'Disimpan. Datanya tetap ada walaupun plugin ini dihapus.', 'pikat-inventaris' );
		},
		$menu,
		$menu
	);
}

function tangani_email_percobaan(): void {
	pastikan_boleh( 'pikat_email_percobaan', 'manage_options' );
	$menu = admin_url( 'admin.php?page=pikat' );
	selesaikan(
		'pikat_email_percobaan',
		static function (): string {
			Email\percobaan();
			return __( 'Email diserahkan ke server. Cek kotak masukmu.', 'pikat-inventaris' );
		},
		$menu,
		$menu
	);
}

function tangani_simpan_tempat(): void {
	pastikan_boleh( 'pikat_simpan_tempat' );

	$id    = kiriman_angka( 'id' );
	$isian = array(
		'nama'  => kiriman_teks( 'nama' ),
		// Form tambah tidak punya pilihan ini, karena tempat baru pasti dipakai.
		'aktif' => 0 === $id || 1 === kiriman_angka( 'aktif' ),
	);

	selesaikan(
		'pikat_simpan_tempat',
		static function () use ( $id, $isian ): string {
			Tempat\simpan( $id, $isian['nama'], $isian['aktif'] );
			/* translators: %s: nama tempat. */
			return sprintf( __( 'Tempat "%s" disimpan.', 'pikat-inventaris' ), $isian['nama'] );
		},
		alamat( 'tempat' ),
		alamat( 'tempat', $id ? array( 'id' => $id ) : array() ),
		$isian
	);
}

function tangani_simpan_unit(): void {
	pastikan_boleh( 'pikat_simpan_unit' );

	$id    = kiriman_angka( 'id' );
	$sidik = kiriman_teks( 'sidik' );
	$isian = array(
		'nomor'          => kiriman_teks( 'nomor' ),
		'jenis_id'       => kiriman_angka( 'jenis_id' ),
		'jumlah_unit'    => kiriman_angka( 'jumlah_unit' ),
		'tempat_asal_id' => kiriman_angka( 'tempat_asal_id' ),
		'catatan'        => kiriman_paragraf( 'catatan' ),
		'kelengkapan'    => kiriman_kelengkapan(),
	);

	selesaikan(
		'pikat_simpan_unit',
		static function () use ( $id, $isian, $sidik ): string {
			if ( $id ) {
				Unit\ubah( $id, $isian, $sidik );
			} else {
				$baru = Unit\tambah_banyak( $isian, $isian['jumlah_unit'] );
				if ( count( $baru ) > 1 ) {
					/* translators: 1: jumlah unit, 2: nomor pertama, 3: nomor terakhir. */
					return sprintf( __( '%1$d unit disimpan: %2$s sampai %3$s.', 'pikat-inventaris' ), count( $baru ), Unit\ambil( $baru[0] )->nomor, Unit\ambil( end( $baru ) )->nomor );
				}
			}
			/* translators: %s: nomor unit. */
			return sprintf( __( 'Unit %s disimpan.', 'pikat-inventaris' ), $isian['nomor'] );
		},
		alamat_jenis( $isian['jenis_id'] ),
		alamat( 'barang', $id ? array( 'tampil' => 'ubah', 'id' => $id ) : array( 'tampil' => 'tambah', 'jenis_id' => $isian['jenis_id'] ) ),
		$isian
	);
}

function tangani_simpan_jenis(): void {
	pastikan_boleh_mengunggah( 'pikat_simpan_jenis', alamat( 'barang' ) );

	$id    = kiriman_angka( 'id' );
	$hapus = '1' === kiriman_teks( 'hapus_foto' );
	$isian = array(
		'nama'           => kiriman_teks( 'nama' ),
		'kategori_id'    => kiriman_angka( 'kategori_id' ),
		'merek'          => kiriman_teks( 'merek' ),
		'spesifikasi'    => kiriman_paragraf( 'spesifikasi' ),
		'izin'           => kiriman_teks( 'izin' ),
		'maks_per_orang' => kiriman_teks( 'maks_per_orang' ),
		'kelengkapan'    => kiriman_kelengkapan(),
		'jumlah_unit'    => kiriman_angka( 'jumlah_unit' ),
		'nomor'          => kiriman_teks( 'nomor' ),
		'tempat_asal_id' => kiriman_angka( 'tempat_asal_id' ),
		'satuan'         => kiriman_teks( 'satuan' ),
		'stok_awal'      => kiriman_teks( 'stok_awal' ),
		'tempat_stok_id' => kiriman_teks( 'tempat_stok_id' ),
		'batas_menipis'  => kiriman_teks( 'batas_menipis' ),
		'foto_dipilih'   => foto_dipilih(),
	);
	if ( '' !== kiriman_teks( 'cara_catat' ) ) {
		$isian['cara_catat'] = kiriman_teks( 'cara_catat' );
	}
	// Tanpa JavaScript semua isian tampil dan terkirim, jadi yang dibaca hanya milik pilihannya.
	$habis = 'jumlah' === ( $isian['cara_catat'] ?? '' );
	$unit  = $id || $habis ? 0 : $isian['jumlah_unit'];
	$baru  = 0;

	selesaikan(
		'pikat_simpan_jenis',
		static function () use ( $id, $isian, $hapus, $unit, $habis, &$baru ): string {
			$data = $isian;
			if ( ! $id && $habis && '' !== $isian['stok_awal'] ) {
				$data['stok'] = array(
					'tempat_id' => angka( $isian['tempat_stok_id'] ),
					'jumlah'    => Stok\jumlah_sah( $isian['stok_awal'], __( 'Stok awal', 'pikat-inventaris' ) ),
					'batas'     => '' === $isian['batas_menipis'] ? 0 : Stok\jumlah_sah( $isian['batas_menipis'], __( 'Batas menipis', 'pikat-inventaris' ), 0 ),
				);
			}
			if ( $unit ) {
				$data['unit'] = array(
					'nomor'          => $isian['nomor'],
					'tempat_asal_id' => $isian['tempat_asal_id'],
					'jumlah'         => $unit,
				);
			}
			$baru = Jenis\simpan( $id, $data, kiriman_satu_foto(), $hapus );
			if ( $unit ) {
				/* translators: 1: nama jenis, 2: jumlah unit. */
				return sprintf( __( '%1$s dan %2$d unit disimpan.', 'pikat-inventaris' ), $isian['nama'], $unit );
			}
			/* translators: %s: nama jenis. */
			return sprintf( __( '%s disimpan.', 'pikat-inventaris' ), $isian['nama'] );
		},
		static function () use ( &$baru ): string {
			return alamat_jenis( $baru );
		},
		$id ? alamat_jenis( $id, 'ubah-jenis' ) : alamat( 'barang', array( 'tampil' => 'tambah-jenis' ) ),
		$isian
	);
}

function tangani_stok_masuk(): void {
	pastikan_boleh( 'pikat_stok_masuk' );
	$dari  = kiriman_angka( 'id' );
	$isian = array(
		'jenis_id'  => kiriman_angka( 'jenis_id' ),
		'tempat_id' => kiriman_angka( 'tempat_id' ),
		'jumlah'    => kiriman_teks( 'jumlah' ),
		'alasan'    => kiriman_teks( 'alasan' ),
	);
	$id    = 0;

	selesaikan(
		'pikat_stok_masuk',
		static function () use ( $isian, &$id ): string {
			$id = Stok\masuk( $isian['jenis_id'], $isian['tempat_id'], Stok\jumlah_sah( $isian['jumlah'] ), $isian['alasan'] );
			return pesan_saldo( $id );
		},
		static function () use ( &$id ): string {
			return alamat_stok( $id );
		},
		$dari ? alamat_stok( $dari, 'tambah' ) : alamat( 'stok', array( 'tampil' => 'tambah' ) ),
		$isian
	);
}

function pesan_saldo( int $stok_id ): string {
	$stok = Stok\ambil( $stok_id );
	/* translators: 1: barang dan tempatnya, 2: jumlah beserta satuannya. */
	return sprintf( __( 'Tersimpan. %1$s sekarang %2$s.', 'pikat-inventaris' ), judul_stok( $stok ), Teks\jumlah( (int) $stok->jumlah, $stok->satuan ) );
}

function tangani_stok_keluar(): void {
	pastikan_boleh( 'pikat_stok_keluar' );
	$id    = kiriman_angka( 'id' );
	$isian = array(
		'jumlah'      => kiriman_teks( 'jumlah' ),
		'untuk'       => kiriman_teks( 'untuk' ),
		'peminjam_id' => kiriman_angka( 'peminjam_id' ),
		'alasan'      => kiriman_teks( 'alasan' ),
	);

	selesaikan(
		'pikat_stok_keluar',
		static function () use ( $id, $isian ): string {
			$jumlah = Stok\jumlah_sah( $isian['jumlah'] );
			if ( ! in_array( $isian['untuk'], array( 'lab', 'orang' ), true ) || ( 'orang' === $isian['untuk'] && ! $isian['peminjam_id'] ) ) {
				Gagal::lempar( __( 'Pilih untuk siapa barangnya: kebutuhan lab, atau seorang peminjam beserta namanya.', 'pikat-inventaris' ) );
			}
			Stok\keluar( $id, $jumlah, $isian['alasan'], 'orang' === $isian['untuk'] ? $isian['peminjam_id'] : null );
			return pesan_saldo( $id );
		},
		alamat_stok( $id ),
		alamat_stok( $id, 'keluar' ),
		$isian
	);
}

function tangani_stok_koreksi(): void {
	pastikan_boleh( 'pikat_stok_koreksi' );
	$id      = kiriman_angka( 'id' );
	$dilihat = kiriman_angka( 'saldo_dilihat' );
	$isian   = array(
		'jumlah' => kiriman_teks( 'jumlah' ),
		'alasan' => kiriman_teks( 'alasan' ),
	);

	selesaikan(
		'pikat_stok_koreksi',
		static function () use ( $id, $dilihat, $isian ): string {
			Stok\koreksi( $id, Stok\jumlah_sah( $isian['jumlah'], __( 'Hasil hitung', 'pikat-inventaris' ), 0 ), $dilihat, $isian['alasan'] );
			return pesan_saldo( $id );
		},
		alamat_stok( $id ),
		alamat_stok( $id, 'koreksi' ),
		$isian
	);
}

function tangani_stok_batas(): void {
	pastikan_boleh( 'pikat_stok_batas' );
	$id    = kiriman_angka( 'id' );
	$isian = array( 'batas' => kiriman_teks( 'batas' ) );

	selesaikan(
		'pikat_stok_batas',
		static function () use ( $id, $isian ): string {
			Stok\atur_batas( $id, Stok\jumlah_sah( $isian['batas'], __( 'Batas menipis', 'pikat-inventaris' ), 0 ) );
			return __( 'Batas menipis disimpan.', 'pikat-inventaris' );
		},
		alamat_stok( $id ),
		alamat_stok( $id ),
		$isian
	);
}

function tangani_arsipkan_jenis(): void {
	pastikan_boleh( 'pikat_arsipkan_jenis' );
	$id = kiriman_angka( 'id' );

	selesaikan(
		'pikat_arsipkan_jenis',
		static function () use ( $id ): string {
			Jenis\arsipkan( $id );
			/* translators: %s: nama jenis. */
			return sprintf( __( '%s diarsipkan. Unit dan riwayatnya tetap bisa dilihat di Arsip.', 'pikat-inventaris' ), Jenis\ambil( $id )->nama );
		},
		alamat( 'barang' ),
		alamat_jenis( $id )
	);
}

function tangani_simpan_kategori(): void {
	pastikan_boleh( 'pikat_simpan_kategori' );
	$id      = kiriman_angka( 'id' );
	$isian   = array(
		'nama' => kiriman_teks( 'nama' ),
		'ikon' => kiriman_teks( 'ikon' ),
	);
	$halaman = array( 'tampil' => 'kategori' );

	selesaikan(
		'pikat_simpan_kategori',
		static function () use ( $id, $isian ): string {
			Kategori\simpan( $id, $isian['nama'], $isian['ikon'] );
			/* translators: %s: nama kategori. */
			return sprintf( __( 'Kategori %s disimpan.', 'pikat-inventaris' ), $isian['nama'] );
		},
		alamat( 'barang', $halaman ),
		alamat( 'barang', $id ? $halaman + array( 'id' => $id ) : $halaman ),
		$isian
	);
}

function tangani_hapus_kategori(): void {
	pastikan_boleh( 'pikat_hapus_kategori' );
	$id      = kiriman_angka( 'id' );
	$halaman = alamat( 'barang', array( 'tampil' => 'kategori' ) );

	selesaikan(
		'pikat_hapus_kategori',
		static function () use ( $id ): string {
			Kategori\hapus( $id );
			return __( 'Kategori dihapus.', 'pikat-inventaris' );
		},
		$halaman,
		$halaman
	);
}

function tangani_arsipkan(): void {
	pastikan_boleh( 'pikat_arsipkan' );
	$id = kiriman_angka( 'id' );

	selesaikan(
		'pikat_arsipkan',
		static function () use ( $id ): string {
			Unit\arsipkan( $id );
			/* translators: %s: nomor unit. */
			return sprintf( __( '%s diarsipkan. Riwayatnya tetap bisa dibuka dari halaman jenisnya.', 'pikat-inventaris' ), Unit\ambil( $id )->nomor );
		},
		alamat_jenis( (int) ( Unit\ambil( $id )->jenis_id ?? 0 ) ),
		alamat( 'barang', array( 'tampil' => 'lihat', 'id' => $id ) )
	);
}

function tangani_serahkan(): void {
	pastikan_boleh( 'pikat_serahkan' );

	$unit_id = kiriman_angka( 'unit_id' );
	$orang   = kiriman_peminjam();
	$jawaban = jawaban_nama_kembar( $orang['nama'] );
	$pakai   = angka( $jawaban );
	$isian   = array(
		'unit_id'           => $unit_id,
		'peminjam_id'       => $pakai ? $pakai : kiriman_angka( 'peminjam_id' ),
		'peminjam'          => $pakai ? array() : $orang,
		'nama_dikonfirmasi' => 'baru' === $jawaban ? $orang['nama'] : '',
		'keperluan'         => kiriman_teks( 'keperluan' ),
		'tenggat'           => kiriman_teks( 'tenggat' ),
		'kelengkapan'       => kiriman_dibawa( $unit_id ),
	);
	selesaikan(
		'pikat_serahkan',
		static function () use ( $isian ): string {
			$pinjaman = Pinjaman\ambil( Pinjaman\serahkan( $isian ) );
			/* translators: 1: nomor unit, 2: nama peminjam, 3: tenggat. */
			return sprintf( __( '%1$s diserahkan ke %2$s sampai %3$s.', 'pikat-inventaris' ), $pinjaman->nomor, $pinjaman->peminjam_nama, Waktu\tampil_kalimat( $pinjaman->tenggat ) );
		},
		alamat( 'meja' ),
		alamat( 'meja', array( 'tampil' => 'serahkan' ) ),
		$isian
	);
}

/** @return array<int, int> ID kelengkapan unit => jumlah yang dibawa. */
function kiriman_dibawa( int $unit_id ): array {
	$hasil  = array();
	$dibawa = kiriman_daftar( 'kelengkapan' )[ $unit_id ] ?? array();
	foreach ( is_array( $dibawa ) ? $dibawa : array() as $id => $jumlah ) {
		// Isian yang dikosongkan bukan berarti 0. Dilewati, supaya petugas diminta mengecek lagi.
		if ( is_numeric( $jumlah ) ) {
			$hasil[ (int) $id ] = angka( $jumlah );
		}
	}
	return $hasil;
}

function alamat_pengajuan( int $id ): string {
	return alamat( 'meja', array( 'tampil' => 'pengajuan', 'id' => $id ) );
}

/**
 * @param array $isian ID => teks dari isian jumlah. 0 boleh, kosong tidak.
 * @return array<int, int>
 */
function jumlah_kiriman( array $isian ): array {
	$hasil = array();
	foreach ( $isian as $id => $teks ) {
		$hasil[ (int) $id ] = Stok\jumlah_sah( $teks, '', 0 );
	}
	return $hasil;
}

function tangani_setujui(): void {
	pastikan_boleh( 'pikat_setujui' );
	$id    = kiriman_angka( 'id' );
	$isian = array(
		'unit'    => daftar_id( kiriman_daftar( 'unit' ) ),
		'tenggat' => kiriman_teks( 'tenggat' ),
		'beri'    => array_map( 'Pikat\\Teks\\bersihkan', kiriman_daftar( 'beri' ) ),
	);

	selesaikan(
		'pikat_setujui',
		static function () use ( $id, $isian ): string {
			Pengajuan\setujui( $id, $isian['unit'], $isian['tenggat'], jumlah_kiriman( $isian['beri'] ) );
			$kalimat = array( __( 'Disetujui.', 'pikat-inventaris' ) );
			if ( $isian['unit'] ) {
				/* translators: %d: jumlah unit. */
				$kalimat[] = sprintf( __( '%d unit disiapkan dan terkunci sampai diambil.', 'pikat-inventaris' ), count( $isian['unit'] ) );
			}
			$habis = array_filter( Pengajuan\ambil( $id )->isi, 'Pikat\\Pengajuan\\belum_diambil' );
			if ( $habis ) {
				/* translators: %s: misalnya 20 meter Kabel UTP. */
				$kalimat[] = sprintf( __( '%s dijanjikan sampai diambil, dan stoknya baru berkurang saat diserahkan.', 'pikat-inventaris' ), Pengajuan\ringkas_isi( $habis, 'jumlah_disetujui' ) );
			}
			return implode( ' ', $kalimat );
		},
		alamat_pengajuan( $id ),
		alamat_pengajuan( $id ),
		$isian
	);
}

function tangani_tolak(): void {
	pastikan_boleh( 'pikat_tolak' );
	$id    = kiriman_angka( 'id' );
	$isian = array( 'alasan' => kiriman_teks( 'alasan' ) );

	selesaikan(
		'pikat_tolak',
		static function () use ( $id, $isian ): string {
			Pengajuan\tolak( $id, $isian['alasan'] );
			return __( 'Pengajuan ditolak.', 'pikat-inventaris' );
		},
		alamat( 'meja' ),
		alamat_pengajuan( $id ),
		$isian
	);
}

function tangani_serahkan_siap(): void {
	pastikan_boleh( 'pikat_serahkan_siap' );
	$id    = kiriman_angka( 'id' );
	$isian = array(
		'pinjaman'    => daftar_id( kiriman_daftar( 'pinjaman' ) ),
		'kelengkapan' => array(),
		'tenggat'     => kiriman_teks( 'tenggat' ),
		'ambil'       => array(),
	);
	foreach ( kiriman_daftar( 'ambil' ) as $isi_id => $per_stok ) {
		$isian['ambil'][ (int) $isi_id ] = array_map( 'Pikat\\Teks\\bersihkan', is_array( $per_stok ) ? $per_stok : array() );
	}
	$dibawa = array();
	foreach ( $isian['pinjaman'] as $satu ) {
		$unit_id                          = (int) ( Pinjaman\ambil( $satu )->unit_id ?? 0 );
		$dibawa[ $satu ]                  = kiriman_dibawa( $unit_id );
		$isian['kelengkapan'][ $unit_id ] = $dibawa[ $satu ];
	}

	selesaikan(
		'pikat_serahkan_siap',
		static function () use ( $id, $dibawa, $isian ): string {
			$diambil = array_map( __NAMESPACE__ . '\\jumlah_kiriman', $isian['ambil'] );
			Pengajuan\serahkan( $id, $dibawa, $isian['tenggat'], $diambil );
			return kalimat_diserahkan( $id, array_keys( $dibawa ), array_filter( array_map( 'array_sum', $diambil ) ) );
		},
		alamat( 'meja' ),
		alamat_pengajuan( $id ),
		$isian
	);
}

/**
 * @param int[]           $pinjaman Yang baru diserahkan.
 * @param array<int, int> $habis    ID isi => jumlah yang baru diserahkan.
 */
function kalimat_diserahkan( int $id, array $pinjaman, array $habis ): string {
	$pengajuan = Pengajuan\ambil( $id );
	$barang    = Pengajuan\ringkas_isi( array_filter( $pengajuan->isi, static fn( $b ) => isset( $habis[ (int) $b->id ] ) ), 'jumlah_diserahkan' );
	if ( ! $pinjaman ) {
		/* translators: 1: misalnya 20 meter Kabel UTP, 2: nama peminjam. */
		return sprintf( __( '%1$s diserahkan ke %2$s.', 'pikat-inventaris' ), $barang, $pengajuan->peminjam_nama );
	}
	$semua = array_map( 'Pikat\\Pinjaman\\ambil', $pinjaman );
	/* translators: 1: daftar nomor unit, 2: nama peminjam, 3: tenggat. */
	$kalimat = sprintf( __( '%1$s diserahkan ke %2$s sampai %3$s.', 'pikat-inventaris' ), implode( ', ', array_column( $semua, 'nomor' ) ), $semua[0]->peminjam_nama, Waktu\tampil_kalimat( $semua[0]->tenggat ) );
	// Terpisah dari kalimat tenggatnya, karena yang ini tidak kembali.
	/* translators: %s: misalnya 20 meter Kabel UTP. */
	return $barang ? $kalimat . ' ' . sprintf( __( 'Juga diserahkan: %s.', 'pikat-inventaris' ), $barang ) : $kalimat;
}

function tangani_lepas(): void {
	pastikan_boleh( 'pikat_lepas' );
	$id    = kiriman_angka( 'id' );
	$isian = array( 'alasan' => kiriman_teks( 'alasan' ) );

	selesaikan(
		'pikat_lepas',
		static function () use ( $id, $isian ): string {
			Pengajuan\lepas( $id, $isian['alasan'] );
			return __( 'Yang belum diambil sudah dilepas dan tersedia lagi.', 'pikat-inventaris' );
		},
		alamat( 'meja' ),
		alamat_pengajuan( $id ),
		$isian
	);
}

function tangani_setujui_waktu(): void {
	pastikan_boleh( 'pikat_setujui_waktu' );
	$id    = kiriman_angka( 'id' );
	$isian = array( 'tenggat' => kiriman_teks( 'tenggat' ) );

	selesaikan(
		'pikat_setujui_waktu',
		static function () use ( $id, $isian ): string {
			TambahWaktu\setujui( $id, $isian['tenggat'] );
			$waktu = TambahWaktu\ambil( $id );
			/* translators: 1: nomor unit, 2: tenggat. */
			return sprintf( __( 'Tenggat %1$s ditambah sampai %2$s.', 'pikat-inventaris' ), $waktu->nomor, Waktu\tampil_kalimat( $waktu->tenggat_diberikan ) );
		},
		alamat( 'meja' ),
		alamat( 'meja', array( 'tampil' => 'tambah-waktu', 'id' => $id ) ),
		$isian
	);
}

function tangani_tolak_waktu(): void {
	pastikan_boleh( 'pikat_tolak_waktu' );
	$id    = kiriman_angka( 'id' );
	$isian = array( 'alasan' => kiriman_teks( 'alasan' ) );

	selesaikan(
		'pikat_tolak_waktu',
		static function () use ( $id, $isian ): string {
			TambahWaktu\tolak( $id, $isian['alasan'] );
			/* translators: %s: nomor unit. */
			return sprintf( __( 'Permintaan tambah waktu %s ditolak. Tenggatnya tetap.', 'pikat-inventaris' ), TambahWaktu\ambil( $id )->nomor );
		},
		alamat( 'meja' ),
		alamat( 'meja', array( 'tampil' => 'tambah-waktu', 'id' => $id ) ),
		$isian
	);
}

function tangani_lepas_hilang(): void {
	pastikan_boleh( 'pikat_lepas_hilang' );
	$id      = kiriman_angka( 'id' );
	$isian   = array(
		'id'     => $id,
		'alasan' => kiriman_teks( 'alasan' ),
	);
	$halaman = halaman_orang( (int) ( Pinjaman\ambil( $id )->peminjam_id ?? 0 ) );

	selesaikan(
		'pikat_lepas_hilang',
		static function () use ( $id, $isian ): string {
			Penahanan\lepas_hilang( $id, $isian['alasan'] );
			/* translators: %s: nomor unit. */
			return sprintf( __( 'Penahanan karena %s dilepas. Unitnya tetap tercatat hilang.', 'pikat-inventaris' ), Pinjaman\ambil( $id )->nomor );
		},
		$halaman,
		$halaman,
		$isian
	);
}

function tangani_cabut_sanksi(): void {
	pastikan_boleh( 'pikat_cabut_sanksi' );
	$id      = kiriman_angka( 'id' );
	$isian   = array(
		'id'     => $id,
		'alasan' => kiriman_teks( 'alasan' ),
	);
	$halaman = halaman_orang( (int) ( Penahanan\ambil_sanksi( $id )->peminjam_id ?? 0 ) );

	selesaikan(
		'pikat_cabut_sanksi',
		static function () use ( $id, $isian ): string {
			Penahanan\cabut_sanksi( $id, $isian['alasan'] );
			return __( 'Sanksi dicabut.', 'pikat-inventaris' );
		},
		$halaman,
		$halaman,
		$isian
	);
}

function halaman_orang( int $id ): string {
	return alamat( 'peminjam', $id ? array( 'tampil' => 'lihat', 'id' => $id ) : array() );
}

function tangani_simpan_peminjam(): void {
	pastikan_boleh( 'pikat_simpan_peminjam' );
	$id    = kiriman_angka( 'id' );
	$isian = array( 'peminjam' => kiriman_peminjam() );
	$nama  = $isian['peminjam']['nama'];
	$pasti = 'baru' === jawaban_nama_kembar( $nama ) ? $nama : '';

	selesaikan(
		'pikat_simpan_peminjam',
		static function () use ( $id, $isian, $nama, $pasti ): string {
			if ( $id ) {
				Peminjam\ubah( $id, $isian['peminjam'], $pasti );
			} else {
				Peminjam\tambah( $isian['peminjam'], $pasti );
			}
			/* translators: %s: nama peminjam. */
			return sprintf( __( 'Data %s disimpan.', 'pikat-inventaris' ), $nama );
		},
		alamat( 'peminjam', $id ? array( 'tampil' => 'lihat', 'id' => $id ) : array() ),
		alamat( 'peminjam', $id ? array( 'tampil' => 'ubah', 'id' => $id ) : array( 'tampil' => 'tambah' ) ),
		$isian
	);
}

function tangani_arsipkan_peminjam(): void {
	pastikan_boleh( 'pikat_arsipkan_peminjam' );
	$id = kiriman_angka( 'id' );

	selesaikan(
		'pikat_arsipkan_peminjam',
		static function () use ( $id ): string {
			Peminjam\arsipkan( $id );
			/* translators: %s: nama peminjam. */
			return sprintf( __( '%s diarsipkan. Riwayatnya tetap bisa dilihat di Arsip.', 'pikat-inventaris' ), Peminjam\ambil( $id )->nama );
		},
		alamat( 'peminjam' ),
		alamat( 'peminjam', array( 'tampil' => 'lihat', 'id' => $id ) )
	);
}

function tangani_pulihkan_peminjam(): void {
	pastikan_boleh( 'pikat_pulihkan_peminjam' );
	$id      = kiriman_angka( 'id' );
	$halaman = alamat( 'peminjam', array( 'tampil' => 'lihat', 'id' => $id ) );

	selesaikan(
		'pikat_pulihkan_peminjam',
		static function () use ( $id ): string {
			Peminjam\pulihkan( $id );
			/* translators: %s: nama peminjam. */
			return sprintf( __( '%s dikembalikan dari arsip.', 'pikat-inventaris' ), Peminjam\ambil( $id )->nama );
		},
		$halaman,
		$halaman
	);
}

/** Role-nya ditentukan Akun\buat(). Apa pun yang dikirim form tentang role tidak dibaca (O-7). */
function tangani_buat_akun(): void {
	pastikan_boleh( 'pikat_buat_akun' );
	$id      = kiriman_angka( 'id' );
	$isian   = array( 'username' => kiriman_teks( 'username' ) );
	$halaman = alamat( 'peminjam', array( 'tampil' => 'lihat', 'id' => $id ) );

	selesaikan(
		'pikat_buat_akun',
		static function () use ( $id, $isian ): string {
			$akun = Akun\buat( $id, $isian['username'] );
			if ( null === $akun['sandi'] ) {
				/* translators: 1: nama pengguna, 2: email. */
				return sprintf( __( 'Akun %1$s dibuat. Tautan untuk membuat kata sandi dikirim ke %2$s.', 'pikat-inventaris' ), $akun['username'], $akun['email'] );
			}
			$awalan = '' === $akun['email'] ? '' : __( 'Emailnya tidak bisa dikirim.', 'pikat-inventaris' ) . ' ';
			/* translators: 1: nama pengguna, 2: kata sandi. */
			return $awalan . sprintf( __( 'Akun %1$s dibuat. Kata sandi awal: %2$s (catat sekarang, hanya tampil sekali)', 'pikat-inventaris' ), $akun['username'], $akun['sandi'] );
		},
		$halaman,
		$halaman,
		$isian
	);
}

/** Lebih ketat dari aksi lain, karena akun yang dihubungkan bisa milik siapa saja di situs (O-7). */
function tangani_hubungkan_akun(): void {
	pastikan_boleh( 'pikat_hubungkan_akun', 'edit_users' );
	$id      = kiriman_angka( 'id' );
	$isian   = array( 'akun' => kiriman_teks( 'akun' ) );
	$halaman = alamat( 'peminjam', array( 'tampil' => 'lihat', 'id' => $id ) );

	selesaikan(
		'pikat_hubungkan_akun',
		static function () use ( $id, $isian ): string {
			Akun\hubungkan( $id, $isian['akun'] );
			/* translators: 1: nama pengguna atau email, 2: nama peminjam. */
			return sprintf( __( 'Akun %1$s terhubung ke %2$s.', 'pikat-inventaris' ), $isian['akun'], Peminjam\ambil( $id )->nama );
		},
		$halaman,
		$halaman,
		$isian
	);
}

function tangani_sandi_baru(): void {
	pastikan_boleh( 'pikat_sandi_baru' );
	$id      = kiriman_angka( 'id' );
	$halaman = alamat( 'peminjam', array( 'tampil' => 'lihat', 'id' => $id ) );

	selesaikan(
		'pikat_sandi_baru',
		static function () use ( $id ): string {
			$akun = Akun\sandi_baru( $id );
			/* translators: 1: nama pengguna, 2: kata sandi. */
			return sprintf( __( 'Kata sandi baru untuk %1$s: %2$s (catat sekarang, hanya tampil sekali)', 'pikat-inventaris' ), $akun['username'], $akun['sandi'] );
		},
		$halaman,
		$halaman
	);
}

function alamat_menunggu(): string {
	return alamat( 'peminjam', array( 'saring' => 'menunggu' ) );
}

function alamat_periksa_daftar( int $id ): string {
	return alamat( 'peminjam', array( 'tampil' => 'periksa-daftar', 'id' => $id ) );
}

/** @return string|array Pesan berhasil, atau peringatan() kalau emailnya tidak bisa dipasang. */
function pesan_diterima( object $baris, bool $terpasang ): string|array {
	/* translators: %s: nama pendaftar. */
	$pesan = sprintf( __( '%s diterima dan sudah bisa mengajukan.', 'pikat-inventaris' ), $baris->nama );
	return $terpasang || null === $baris->email
		? $pesan
		: peringatan( $pesan . ' ' . __( 'Emailnya dipakai akun lain, jadi tidak dipasang ke akunnya dan Lupa kata sandi tidak bisa dipakai.', 'pikat-inventaris' ) );
}

/** Satu form untuk seluruh daftar: tombol di barisnya, atau tombol untuk semua yang dicentang. */
function tangani_pilih_daftar(): void {
	pastikan_boleh( 'pikat_pilih_daftar' );
	$satu  = kiriman_angka( 'satu' );
	$kerja = kiriman_teks( 'kerja' );
	$pilih = daftar_id( kiriman_daftar( 'pilih' ) );

	if ( $satu ) {
		selesaikan(
			'pikat_pilih_daftar',
			static function () use ( $satu ): string|array {
				$baris = Pendaftaran\ambil( $satu );
				return pesan_diterima( $baris ?? (object) array(), Pendaftaran\terima_bersih( $satu ) );
			},
			alamat_menunggu(),
			alamat_periksa_daftar( $satu )
		);
	}
	if ( 'hapus' === $kerja && $pilih && count( $pilih ) <= Pendaftaran\MAKS_SEKALIGUS ) {
		// Belum ada yang dihapus. Halaman berikutnya bertanya dulu.
		wp_safe_redirect( alamat( 'peminjam', array( 'tampil' => 'hapus-daftar', 'pilih' => $pilih ) ) );
		exit;
	}
	selesaikan(
		'pikat_pilih_daftar',
		static function () use ( $kerja, $pilih ): string|array {
			Pendaftaran\periksa_pilihan( $pilih );
			if ( 'terima' !== $kerja ) {
				Gagal::lempar( __( 'Pilih Terima atau Hapus.', 'pikat-inventaris' ) );
			}
			return pesan_terima_banyak( Pendaftaran\terima_banyak( $pilih ) );
		},
		alamat_menunggu(),
		alamat_menunggu()
	);
}

/** Misalnya "38 diterima, 2 perlu diperiksa." */
function pesan_terima_banyak( array $hasil ): string|array {
	/* translators: %d: jumlah orang. */
	$bagian = array( sprintf( __( '%d diterima', 'pikat-inventaris' ), $hasil['diterima'] ) );
	if ( $hasil['periksa'] ) {
		/* translators: %d: jumlah orang. */
		$bagian[] = sprintf( __( '%d perlu diperiksa', 'pikat-inventaris' ), $hasil['periksa'] );
	}
	if ( $hasil['diurus'] ) {
		/* translators: %d: jumlah orang. */
		$bagian[] = sprintf( __( '%d sudah diurus petugas lain', 'pikat-inventaris' ), $hasil['diurus'] );
	}
	$pesan = implode( ', ', $bagian ) . '.';
	if ( $hasil['tanpa_email'] ) {
		/* translators: %d: jumlah orang. */
		$pesan .= ' ' . sprintf( __( 'Email %d orang dipakai akun lain, jadi tidak dipasang dan Lupa kata sandi tidak bisa mereka pakai.', 'pikat-inventaris' ), $hasil['tanpa_email'] );
	}
	return $hasil['periksa'] || $hasil['diurus'] || $hasil['tanpa_email'] ? peringatan( $pesan ) : $pesan;
}

function tangani_terima_daftar(): void {
	pastikan_boleh( 'pikat_terima_daftar' );
	$id    = kiriman_angka( 'id' );
	$orang = kiriman_teks( 'orang' );

	selesaikan(
		'pikat_terima_daftar',
		static function () use ( $id, $orang ): string|array {
			$baris = Pendaftaran\ambil( $id );
			if ( ! $baris ) {
				Gagal::lempar( Pendaftaran\pesan_sudah_diurus() );
			}
			// 0 berarti orang baru, jadi isian yang kosong tidak boleh diam-diam dianggap 0.
			if ( 'baru' !== $orang && ! angka( $orang ) ) {
				Gagal::lempar( __( 'Pilih dulu: orang baru, atau orang yang sudah tercatat.', 'pikat-inventaris' ) );
			}
			return pesan_diterima( $baris, Pendaftaran\terima( $id, 'baru' === $orang ? 0 : angka( $orang ) ) );
		},
		alamat_menunggu(),
		alamat_periksa_daftar( $id )
	);
}

function tangani_tolak_daftar(): void {
	pastikan_boleh( 'pikat_tolak_daftar' );
	$id    = kiriman_angka( 'id' );
	$isian = array( 'alasan' => kiriman_teks( 'alasan' ) );

	selesaikan(
		'pikat_tolak_daftar',
		static function () use ( $id, $isian ): string {
			Pendaftaran\tolak( $id, $isian['alasan'] );
			return __( 'Pendaftaran ditolak. Orangnya bisa membaca alasannya, lalu memperbaiki dan mengirim lagi.', 'pikat-inventaris' );
		},
		alamat_menunggu(),
		alamat_periksa_daftar( $id ),
		$isian
	);
}

function tangani_hapus_daftar(): void {
	pastikan_boleh( 'pikat_hapus_daftar' );
	$pilih   = daftar_id( kiriman_daftar( 'pilih' ) );
	$dilihat = 'ditolak' === kiriman_teks( 'status' ) ? 'ditolak' : 'menunggu';

	selesaikan(
		'pikat_hapus_daftar',
		static function () use ( $pilih, $dilihat ): string|array {
			$hasil = Pendaftaran\hapus_banyak( $pilih, $dilihat );
			/* translators: %d: jumlah pendaftaran. */
			$pesan = sprintf( __( '%d pendaftaran dihapus beserta akunnya.', 'pikat-inventaris' ), $hasil['dihapus'] );
			if ( ! $hasil['gagal'] ) {
				return $pesan;
			}
			/* translators: 1: jumlah pendaftaran, 2: sebabnya. */
			return peringatan( $pesan . ' ' . sprintf( __( '%1$d tidak dihapus: %2$s', 'pikat-inventaris' ), count( $hasil['gagal'] ), implode( ' ', array_unique( $hasil['gagal'] ) ) ) );
		},
		alamat_menunggu(),
		alamat_menunggu()
	);
}

function tangani_ganti_kode_daftar(): void {
	pastikan_boleh( 'pikat_ganti_kode_daftar' );

	selesaikan(
		'pikat_ganti_kode_daftar',
		static function (): string {
			Pendaftaran\ganti_kode();
			return __( 'Tautan baru dibuat. Tautan yang lama sudah tidak berlaku.', 'pikat-inventaris' );
		},
		alamat_menunggu(),
		alamat_menunggu()
	);
}

function tangani_hubungkan_peminjam(): void {
	pastikan_boleh( 'pikat_hubungkan_peminjam' );
	$id          = kiriman_angka( 'id' );
	$peminjam_id = kiriman_angka( 'peminjam_id' );
	$detail      = alamat( 'meja', array( 'tampil' => 'detail', 'id' => $id ) );

	selesaikan(
		'pikat_hubungkan_peminjam',
		static function () use ( $id, $peminjam_id ): string {
			Pinjaman\hubungkan( $id, $peminjam_id );
			/* translators: %s: nama peminjam. */
			return sprintf( __( 'Pinjaman ini terhubung ke data %s.', 'pikat-inventaris' ), Peminjam\ambil( $peminjam_id )->nama );
		},
		$detail,
		$detail
	);
}

function tangani_tindak_lanjut(): void {
	pastikan_boleh( 'pikat_tindak_lanjut' );
	$id      = kiriman_angka( 'id' );
	$isian   = array(
		'cara'  => sanitize_key( kiriman_teks( 'cara' ) ),
		'hasil' => kiriman_paragraf( 'hasil' ),
		'janji' => kiriman_teks( 'janji' ),
	);
	$halaman = alamat( 'meja', array( 'tampil' => 'tindak-lanjut', 'id' => $id ) );

	selesaikan(
		'pikat_tindak_lanjut',
		static function () use ( $id, $isian ): string {
			TindakLanjut\tambah( $id, $isian['cara'], $isian['hasil'], $isian['janji'] );
			/* translators: %s: nomor unit. */
			return sprintf( __( 'Tindak lanjut %s dicatat.', 'pikat-inventaris' ), Pinjaman\ambil( $id )->nomor );
		},
		$halaman,
		$halaman,
		$isian
	);
}

function tangani_ubah_tenggat(): void {
	pastikan_boleh( 'pikat_ubah_tenggat' );
	$id     = kiriman_angka( 'id' );
	$isian  = array( 'tenggat' => kiriman_teks( 'tenggat' ) );
	$detail = alamat( 'meja', array( 'tampil' => 'detail', 'id' => $id ) );

	selesaikan(
		'pikat_ubah_tenggat',
		static function () use ( $id, $isian ): string {
			Pinjaman\ubah_tenggat( $id, $isian['tenggat'] );
			$pinjaman = Pinjaman\ambil( $id );
			/* translators: 1: nomor unit, 2: tenggat. */
			return sprintf( __( 'Tenggat %1$s diubah menjadi %2$s.', 'pikat-inventaris' ), $pinjaman->nomor, Waktu\tampil_kalimat( $pinjaman->tenggat ) );
		},
		$detail,
		$detail,
		$isian
	);
}

function tangani_nyatakan_hilang(): void {
	pastikan_boleh( 'pikat_nyatakan_hilang' );
	$id    = kiriman_angka( 'id' );
	$isian = array( 'alasan' => kiriman_teks( 'alasan' ) );

	selesaikan(
		'pikat_nyatakan_hilang',
		static function () use ( $id, $isian ): string {
			Pinjaman\nyatakan_hilang( $id, $isian['alasan'] );
			/* translators: %s: nomor unit. */
			return sprintf( __( '%s dinyatakan hilang. Kalau ketemu atau dikembalikan, tekan Terima.', 'pikat-inventaris' ), Pinjaman\ambil( $id )->nomor );
		},
		alamat( 'meja', array( 'tampil' => 'detail', 'id' => $id ) ),
		alamat( 'meja', array( 'tampil' => 'hilang', 'id' => $id ) ),
		$isian
	);
}

function tangani_batalkan(): void {
	pastikan_boleh( 'pikat_batalkan' );
	$id    = kiriman_angka( 'id' );
	$isian = array( 'alasan' => kiriman_teks( 'alasan' ) );

	selesaikan(
		'pikat_batalkan',
		static function () use ( $id, $isian ): string {
			Pinjaman\batalkan( $id, $isian['alasan'] );
			$pinjaman = Pinjaman\ambil( $id );
			return null === $pinjaman->diserahkan_pada
				/* translators: %s: nomor unit. */
				? sprintf( __( '%s dilepas dan tersedia lagi.', 'pikat-inventaris' ), $pinjaman->nomor )
				/* translators: %s: nomor unit. */
				: sprintf( __( 'Pinjaman %s dibatalkan.', 'pikat-inventaris' ), $pinjaman->nomor );
		},
		alamat( 'meja' ),
		alamat( 'meja', array( 'tampil' => 'detail', 'id' => $id ) ),
		$isian
	);
}

function tangani_terima(): void {
	pastikan_boleh( 'pikat_terima' );
	$semua = daftar_id( kiriman_daftar( 'pinjaman' ) );
	$isian = array(
		'tempat_id' => kiriman_angka( 'tempat_id' ),
		'catatan'   => array(),
		'hasil'     => array(),
	);
	foreach ( kiriman_daftar( 'catatan' ) as $pinjaman_id => $satu ) {
		$isian['catatan'][ (int) $pinjaman_id ] = Teks\bersihkan_paragraf( $satu );
	}
	foreach ( kiriman_daftar( 'hasil' ) as $barang_id => $satu ) {
		if ( is_array( $satu ) ) {
			$isian['hasil'][ (int) $barang_id ] = array(
				'hasil'  => sanitize_key( $satu['hasil'] ?? '' ),
				// Kosong berbeda dari 0: kosong berarti petugas belum menghitungnya.
				'jumlah' => is_numeric( $satu['jumlah'] ?? '' ) ? angka( $satu['jumlah'] ) : null,
			);
		}
	}

	selesaikan(
		'pikat_terima',
		static function () use ( $semua, $isian ): string {
			Penerimaan\terima_banyak( $semua, $isian['tempat_id'], $isian['hasil'], $isian['catatan'] );
			$nomor = implode( ', ', array_column( array_map( 'Pikat\\Pinjaman\\ambil', $semua ), 'nomor' ) );
			/* translators: 1: daftar nomor unit, 2: nama tempat. */
			return sprintf( __( '%1$s diterima di %2$s. Unitnya belum tersedia sampai diperiksa.', 'pikat-inventaris' ), $nomor, Tempat\ambil( $isian['tempat_id'] )->nama );
		},
		// Pemeriksaannya satu per satu, jadi kalau unitnya banyak petugas memilih dari Meja.
		1 === count( $semua ) ? alamat( 'meja', array( 'tampil' => 'periksa', 'id' => $semua[0] ) ) : alamat( 'meja' ),
		$semua ? alamat( 'meja', array_filter( array( 'tampil' => 'terima', 'id' => $semua[0], 'dengan' => array_slice( $semua, 1 ) ) ) ) : alamat( 'meja' ),
		$isian
	);
}

function tangani_terima_susulan(): void {
	pastikan_boleh( 'pikat_terima_susulan' );
	$id      = kiriman_angka( 'id' );
	$jumlah  = '' === kiriman_teks( 'jumlah' ) ? null : kiriman_angka( 'jumlah' );
	$periksa = alamat( 'meja', array( 'tampil' => 'periksa', 'id' => kiriman_angka( 'pinjaman_id' ) ) );

	selesaikan(
		'pikat_terima_susulan',
		static function () use ( $id, $jumlah ): string {
			Penerimaan\terima_susulan( $id, $jumlah );
			$barang = Penerimaan\ambil_barang( $id );
			$sisa   = Penerimaan\sisa( $barang );
			return $sisa
				/* translators: 1: nama kelengkapan, 2: jumlah yang belum kembali. */
				? sprintf( __( '%1$s dicatat menyusul. Masih kurang %2$d.', 'pikat-inventaris' ), $barang->nama, $sisa )
				/* translators: %s: nama kelengkapan. */
				: sprintf( __( '%s sudah lengkap.', 'pikat-inventaris' ), $barang->nama );
		},
		$periksa,
		$periksa
	);
}

function tangani_tutup(): void {
	pastikan_boleh( 'pikat_tutup' );
	$id    = kiriman_angka( 'id' );
	$isian = array(
		'alasan' => kiriman_teks( 'alasan' ),
		'ganti'  => sanitize_key( kiriman_teks( 'ganti' ) ),
	);

	selesaikan(
		'pikat_tutup',
		static function () use ( $id, $isian ): string|array {
			$dikurangi = Penerimaan\tutup( $id, $isian['alasan'], $isian['ganti'] );
			$barang    = Penerimaan\ambil_barang( $id );
			if ( 'belum' === $isian['ganti'] && ! $dikurangi ) {
				/* translators: %s: nama kelengkapan. */
				return peringatan( sprintf( __( '%s ditutup, tapi daftar kelengkapan unit tidak berubah karena tidak ada barang dengan nama itu. Cek daftarnya di Ubah unit sebelum memilih Layak.', 'pikat-inventaris' ), $barang->nama ) );
			}
			return 'belum' === $isian['ganti']
				/* translators: %s: nama kelengkapan. */
				? sprintf( __( '%s ditutup dan daftar kelengkapan unit dikurangi.', 'pikat-inventaris' ), $barang->nama )
				/* translators: %s: nama kelengkapan. */
				: sprintf( __( '%s ditutup dengan pengganti.', 'pikat-inventaris' ), $barang->nama );
		},
		alamat( 'meja', array( 'tampil' => 'periksa', 'id' => kiriman_angka( 'pinjaman_id' ) ) ),
		alamat( 'meja', array( 'tampil' => 'tutup', 'id' => $id ) ),
		$isian
	);
}

function tangani_periksa(): void {
	pastikan_boleh_mengunggah( 'pikat_periksa', alamat( 'meja' ) );
	$id    = kiriman_angka( 'id' );
	$isian = array( 'hasil' => sanitize_key( kiriman_teks( 'hasil' ) ) ) + kiriman_kerusakan();
	$kasus = 0;

	selesaikan(
		'pikat_periksa',
		static function () use ( $id, $isian, &$kasus ): string {
			$kasus = Penerimaan\periksa( $id, $isian['hasil'], $isian, 'rusak' === $isian['hasil'] ? kiriman_satu_foto() : null );
			$unit = Unit\ambil( (int) Pinjaman\ambil( $id )->unit_id );
			return match ( Status\hitung( $unit ) ) {
				/* translators: %s: nomor unit. */
				'rusak'        => sprintf( __( 'Pinjaman selesai. %s ditandai rusak sampai laporannya ditutup.', 'pikat-inventaris' ), $unit->nomor ),
				/* translators: 1: nomor unit, 2: tempat sekarang, 3: tempat asal. */
				'salah_tempat' => sprintf( __( 'Pinjaman selesai, tapi %1$s masih di %2$s. Tekan Sudah pulang setelah unitnya tiba di %3$s.', 'pikat-inventaris' ), $unit->nomor, $unit->tempat_sekarang, $unit->tempat_asal ),
				/* translators: %s: nomor unit. */
				default        => sprintf( __( 'Pinjaman selesai. %s tersedia lagi.', 'pikat-inventaris' ), $unit->nomor ),
			};
		},
		// Yang rusak langsung ke laporannya, supaya foto dan pesan bisa ditambah.
		static function () use ( &$kasus ): string {
			return $kasus ? alamat_kasus( $kasus ) : alamat( 'meja' );
		},
		alamat( 'meja', array( 'tampil' => 'periksa', 'id' => $id ) ),
		$isian
	);
}

function tangani_lapor_rusak(): void {
	pastikan_boleh_mengunggah( 'pikat_lapor_rusak', alamat( 'barang' ) );
	$unit_id = kiriman_angka( 'unit_id' );
	$isian   = kiriman_kerusakan();
	$kasus   = 0;

	selesaikan(
		'pikat_lapor_rusak',
		static function () use ( $unit_id, $isian, &$kasus ): string {
			$kasus = Kasus\buka( $unit_id, $isian, kiriman_satu_foto() );
			/* translators: %s: nomor unit. */
			return sprintf( __( 'Laporan disimpan. %s tidak bisa dipinjam sampai laporannya ditutup.', 'pikat-inventaris' ), Unit\ambil( $unit_id )->nomor );
		},
		static function () use ( &$kasus ): string {
			return alamat_kasus( $kasus );
		},
		alamat_kasus( $unit_id, 'lapor' ),
		$isian
	);
}

function tangani_tutup_kasus(): void {
	pastikan_boleh( 'pikat_tutup_kasus' );
	$id     = kiriman_angka( 'id' );
	$status = sanitize_key( kiriman_teks( 'status' ) );
	$isian  = array( 'hasil' => kiriman_paragraf( 'hasil' ) );

	selesaikan(
		'pikat_tutup_kasus',
		static function () use ( $id, $status, $isian ): string {
			Kasus\tutup( $id, $status, $isian['hasil'] );
			$nomor = Kasus\ambil( $id )->nomor;
			return 'diperbaiki' === $status
				/* translators: %s: nomor unit. */
				? sprintf( __( 'Laporan ditutup. %s sudah diperbaiki.', 'pikat-inventaris' ), $nomor )
				/* translators: %s: nomor unit. */
				: sprintf( __( 'Laporan ditutup. %s tidak diperbaiki, jadi sudah diarsipkan.', 'pikat-inventaris' ), $nomor );
		},
		alamat_kasus( $id ),
		alamat_kasus( $id, 'tidak_diperbaiki' === $status ? 'tidak-diperbaiki' : 'diperbaiki' ),
		$isian
	);
}

function tangani_tambah_foto_kasus(): void {
	pastikan_boleh_mengunggah( 'pikat_tambah_foto_kasus', alamat( 'kerusakan' ) );
	$id = kiriman_angka( 'id' );

	selesaikan(
		'pikat_tambah_foto_kasus',
		static function () use ( $id ): string {
			$foto = kiriman_satu_foto();
			if ( null === $foto ) {
				Gagal::lempar( __( 'Pilih fotonya dulu.', 'pikat-inventaris' ) );
			}
			Kasus\tambah_foto( $id, $foto );
			return __( 'Foto disimpan.', 'pikat-inventaris' );
		},
		alamat_kasus( $id ),
		alamat_kasus( $id )
	);
}

function tangani_hapus_foto_kasus(): void {
	pastikan_boleh( 'pikat_hapus_foto_kasus' );
	$id      = kiriman_angka( 'id' );
	$kembali = alamat_kasus( kiriman_angka( 'kasus_id' ) );

	selesaikan(
		'pikat_hapus_foto_kasus',
		static function () use ( $id ): string {
			Kasus\hapus_foto( $id );
			return __( 'Foto dihapus.', 'pikat-inventaris' );
		},
		$kembali,
		$kembali
	);
}

/** Dipakai Periksa dan Laporkan rusak. */
function kiriman_kerusakan(): array {
	return array(
		'kerusakan'    => kiriman_paragraf( 'kerusakan' ),
		'penyebab'     => sanitize_key( kiriman_teks( 'penyebab' ) ),
		'foto_dipilih' => foto_dipilih(),
	);
}

function tangani_sudah_pulang(): void {
	pastikan_boleh( 'pikat_sudah_pulang' );
	$id      = kiriman_angka( 'id' );
	$kembali = 'barang' === kiriman_teks( 'kembali' )
		? alamat( 'barang', array( 'tampil' => 'lihat', 'id' => $id ) )
		: alamat( 'meja' );

	selesaikan(
		'pikat_sudah_pulang',
		static function () use ( $id ): string {
			Unit\sudah_pulang( $id );
			$unit = Unit\ambil( $id );
			/* translators: 1: nomor unit, 2: nama tempat. */
			return sprintf( __( '%1$s sudah pulang ke %2$s.', 'pikat-inventaris' ), $unit->nomor, $unit->tempat_asal );
		},
		$kembali,
		$kembali
	);
}

function tangani_unggah_impor(): void {
	$form = alamat( 'laporan', array( 'tampil' => 'impor' ) );
	pastikan_boleh_mengunggah( 'pikat_unggah_impor', $form, Csv\pesan_besar() );
	$isian = array( 'jenis' => kiriman_teks( 'jenis' ) );
	$id    = 0;
	selesaikan(
		'pikat_unggah_impor',
		static function () use ( $isian, &$id ): string {
			$id = Impor\unggah( $isian['jenis'], kiriman_csv( 'berkas' ) );
			return __( 'Berkasnya terbaca, dan belum ada yang disimpan. Periksa dulu isinya di bawah.', 'pikat-inventaris' );
		},
		static function () use ( &$id ): string {
			return alamat_pratinjau( $id );
		},
		$form,
		$isian
	);
}

function tangani_simpan_impor(): void {
	pastikan_boleh( 'pikat_simpan_impor' );
	$id    = kiriman_angka( 'id' );
	$sidik = kiriman_teks( 'sidik' );
	selesaikan(
		'pikat_simpan_impor',
		static function () use ( $id, $sidik ): string {
			$hasil = Impor\simpan( $id, $sidik );
			/* translators: 1: jenis berkasnya, 2: jumlah baris baru, 3: jumlah baris yang dilewati. */
			return sprintf( __( 'Impor %1$s selesai: %2$s baru tersimpan, %3$s dilewati.', 'pikat-inventaris' ), Impor\nama_jenis( $hasil['jenis'] ), Teks\jumlah( $hasil['baru'] ), Teks\jumlah( $hasil['lewat'] ) );
		},
		alamat( 'laporan', array( 'tampil' => 'impor' ) ),
		alamat_pratinjau( $id )
	);
}

function tangani_batal_impor(): void {
	pastikan_boleh( 'pikat_batal_impor' );
	$id   = kiriman_angka( 'id' );
	$form = alamat( 'laporan', array( 'tampil' => 'impor' ) );
	selesaikan(
		'pikat_batal_impor',
		static function () use ( $id ): string {
			Impor\batal( $id );
			return __( 'Impornya dibatalkan. Tidak ada yang disimpan.', 'pikat-inventaris' );
		},
		$form,
		$form
	);
}
