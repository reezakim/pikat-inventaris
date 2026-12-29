<?php
/**
 * Akun WordPress milik peminjam.
 */

namespace Pikat\Akun;

use Pikat\Database;
use Pikat\Email;
use Pikat\Gagal;
use Pikat\Halaman;
use Pikat\Peminjam;
use Pikat\Pendaftaran;
use Pikat\Teks;

defined( 'ABSPATH' ) || exit;

/** Ditulis di sini dan tidak pernah dibaca dari form, supaya petugas tidak bisa membuat administrator (O-7). */
const ROLE = 'pikat_peminjam';

/** Data peminjam milik orang yang sedang login. Semua halaman dan aksi peminjam berangkat dari sini. */
function peminjam_sekarang(): ?object {
	global $wpdb;
	$user_id = get_current_user_id();
	return $user_id ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d', Database\tabel( 'peminjam' ), $user_id ) ) : null;
}

/**
 * Akun lain yang sudah ada tidak pernah dihubungkan atau diubah dari sini.
 *
 * @return array{user_id: int, username: string, email: string, sandi: ?string} Sandinya hanya
 *         ada kalau tautan lewat email tidak bisa dikirim.
 */
function buat( int $peminjam_id, string $username ): array {
	$username = username_sah( $username );
	$sandi    = wp_generate_password( 12, false );
	$orang    = transaksi_akun(
		$username,
		static function ( int &$user_id ) use ( $peminjam_id, $username, $sandi ): object {
			$orang = kunci_tanpa_akun( $peminjam_id );
			$email = (string) $orang->email;
			if ( '' !== $email && email_exists( $email ) ) {
				/* translators: %s: email. */
				throw new Gagal( sprintf( __( 'Email %s sudah dipakai akun lain. Betulkan emailnya di data peminjam, atau kosongkan.', 'pikat-pinjam-alat' ), $email ) );
			}
			$user_id        = sisip_akun( $username, $sandi, $orang->nama, $email );
			$orang->user_id = $user_id;
			Database\perbarui( 'peminjam', array( 'user_id' => $user_id ), array( 'id' => $peminjam_id ) );
			Database\catat( 'buat_akun', 'peminjam', $peminjam_id, array( 'user_id' => $user_id ) );
			return $orang;
		}
	);
	$user_id  = $orang->user_id;
	$email    = (string) $orang->email;
	return array(
		'user_id'  => $user_id,
		'username' => $username,
		'email'    => $email,
		'sandi'    => '' !== $email && kirim_tautan( $user_id ) ? null : $sandi,
	);
}

/**
 * Kolom user_login di WordPress tidak unik, jadi dua orang yang memakai nama yang sama di
 * saat yang sama bisa sama-sama lolos. Karena itu namanya dikunci sampai akunnya tersimpan.
 *
 * @param callable $kerja Menerima $user_id lewat acuan, dan mengisinya begitu akunnya dibuat.
 */
function transaksi_akun( string $username, callable $kerja ): mixed {
	return Database\dengan_kunci(
		'akun_' . $username,
		static function () use ( $kerja ): mixed {
			$user_id = 0;
			try {
				return Database\transaksi(
					static function () use ( $kerja, &$user_id ): mixed {
						return $kerja( $user_id );
					}
				);
			} catch ( \Throwable $e ) {
				// ROLLBACK hanya berlaku untuk database. Tanpa ini, akun yang batal masih terbaca dari ingatan WordPress.
				if ( $user_id ) {
					clean_user_cache( $user_id );
				}
				throw $e;
			}
		}
	);
}

/** Selalu dipanggil di dalam transaksi_akun(). @return int ID akun. */
function sisip_akun( string $username, string $sandi, string $nama, string $email ): int {
	if ( username_exists( $username ) ) {
		/* translators: %s: nama pengguna. */
		throw new Gagal( sprintf( __( 'Nama pengguna "%s" sudah dipakai akun lain. Pakai yang lain.', 'pikat-pinjam-alat' ), $username ) );
	}
	$hasil = wp_insert_user(
		array(
			'user_login'   => $username,
			'user_pass'    => $sandi,
			'user_email'   => $email,
			// wp_insert_user() membuang slash dari kolom ini, tapi tidak dari sandinya.
			'display_name' => wp_slash( $nama ),
			'role'         => ROLE,
		)
	);
	if ( is_wp_error( $hasil ) ) {
		throw new Gagal( __( 'Akunnya belum bisa dibuat. Coba nama pengguna lain.', 'pikat-pinjam-alat' ) );
	}
	return $hasil;
}

/** Tepat satu role dan tanpa kemampuan tambahan. Hanya akun seperti ini yang boleh diurus petugas (P-8, P-10). */
function murni_peminjam( \WP_User $user ): bool {
	return array( ROLE ) === array_keys( array_filter( $user->caps ) ) && ! is_super_admin( $user->ID );
}

function pesan_izin_lain(): string {
	return __( 'Akun ini punya izin lain. Minta admin situs yang mengganti kata sandinya.', 'pikat-pinjam-alat' );
}

/**
 * Untuk yang lupa kata sandi dan tidak punya email (P-10). Semua login lamanya ikut keluar,
 * karena kuki WordPress terikat ke kata sandinya.
 *
 * @return array{username: string, sandi: string} Sandinya tidak disimpan di mana pun, jadi
 *         harus langsung ditampilkan.
 */
function sandi_baru( int $peminjam_id ): array {
	$sandi = wp_generate_password( 12, false );
	$hasil = Database\transaksi(
		static function () use ( $peminjam_id, $sandi ): array {
			$orang = Peminjam\kunci_aktif( $peminjam_id );
			if ( null === $orang->user_id ) {
				/* translators: %s: nama peminjam. */
				throw new Gagal( sprintf( __( '%s belum punya akun.', 'pikat-pinjam-alat' ), $orang->nama ) );
			}
			$user = get_userdata( (int) $orang->user_id );
			if ( ! $user ) {
				throw new Gagal( __( 'Akunnya tidak ditemukan. Hubungi admin situs.', 'pikat-pinjam-alat' ) );
			}
			// Tanpa ini, petugas bisa mengambil alih akun administrator yang terhubung ke data peminjam.
			if ( ! murni_peminjam( $user ) ) {
				throw new Gagal( pesan_izin_lain() );
			}
			Database\catat( 'sandi_baru', 'peminjam', $peminjam_id, array( 'user_id' => $user->ID ) );
			wp_set_password( $sandi, $user->ID );
			return array( $orang, $user->user_login );
		}
	);
	Email\sandi_diganti( $hasil[0] );
	return array(
		'username' => $hasil[1],
		'sandi'    => $sandi,
	);
}

/** @return bool false kalau emailnya dipakai akun lain. Lupa kata sandi baru berjalan setelah ini terpasang. */
function pasang_email( int $user_id, string $email ): bool {
	// Akunnya belum pernah punya email, jadi tidak ada yang perlu diberi tahu bahwa emailnya berubah.
	add_filter( 'send_email_change_email', '__return_false' );
	try {
		return ! is_wp_error(
			wp_update_user(
				array(
					'ID'         => $user_id,
					'user_email' => wp_slash( $email ),
				)
			)
		);
	} finally {
		remove_filter( 'send_email_change_email', '__return_false' );
	}
}

/** Email bawaan WordPress berisi tautan untuk membuat kata sandi sendiri. */
function kirim_tautan( int $user_id ): bool {
	$terkirim = true;
	$gagal    = static function () use ( &$terkirim ): void {
		$terkirim = false;
	};
	add_action( 'wp_mail_failed', $gagal );
	try {
		wp_new_user_notification( $user_id, null, 'user' );
	} catch ( \Throwable $e ) {
		// Sebagian plugin SMTP melempar exception, padahal akunnya sudah tersimpan.
		$terkirim = false;
	} finally {
		remove_action( 'wp_mail_failed', $gagal );
	}
	if ( ! $terkirim ) {
		Email\catat_gagal( 'akun', $user_id );
	}
	return $terkirim;
}

/** Hanya untuk yang punya edit_users, dan itu dicek penangan form-nya (O-7). */
function hubungkan( int $peminjam_id, string $akun ): void {
	$akun = Teks\wajib( $akun, __( 'Nama pengguna atau email', 'pikat-pinjam-alat' ), 100 );
	$user = get_user_by( is_email( $akun ) ? 'email' : 'login', $akun );
	if ( ! $user ) {
		/* translators: %s: nama pengguna atau email. */
		throw new Gagal( sprintf( __( 'Akun "%s" tidak ditemukan.', 'pikat-pinjam-alat' ), $akun ) );
	}
	Database\transaksi(
		static function () use ( $peminjam_id, $user, $akun ): void {
			// Orangnya jadi peminjam lewat jalan ini. Dikerjakan dulu, karena pendaftaran selalu dikunci sebelum peminjam.
			Pendaftaran\buang_milik( $user->ID );
			kunci_tanpa_akun( $peminjam_id );
			/* translators: %s: nama pengguna atau email. */
			$ganda = sprintf( __( 'Akun "%s" sudah dipakai peminjam lain.', 'pikat-pinjam-alat' ), $akun );
			Database\perbarui( 'peminjam', array( 'user_id' => $user->ID ), array( 'id' => $peminjam_id ), $ganda );
			Database\catat( 'hubungkan_akun', 'peminjam', $peminjam_id, array( 'user_id' => $user->ID ) );
		}
	);
	// Ditambahkan, bukan menggantikan role lamanya.
	$user->add_role( ROLE );
}

function kunci_tanpa_akun( int $peminjam_id ): object {
	$orang = Peminjam\kunci_aktif( $peminjam_id );
	if ( null !== $orang->user_id ) {
		/* translators: %s: nama peminjam. */
		throw new Gagal( sprintf( __( '%s sudah punya akun.', 'pikat-pinjam-alat' ), $orang->nama ) );
	}
	return $orang;
}

function username_sah( string $isian ): string {
	$username = strtolower( Teks\wajib( $isian, __( 'Nama pengguna', 'pikat-pinjam-alat' ), 60 ) );
	if ( ! preg_match( '/^[a-z0-9._-]{3,60}$/', $username ) || ! validate_username( $username ) ) {
		throw new Gagal( __( 'Nama pengguna minimal 3 karakter, hanya huruf kecil, angka, titik, garis bawah, dan tanda hubung.', 'pikat-pinjam-alat' ) );
	}
	return $username;
}

/** Hanya usulan isi form. Petugas masih bisa menggantinya. */
function usulan_username( object $orang ): string {
	foreach ( array( (string) $orang->identitas, remove_accents( $orang->nama ) ) as $bahan ) {
		$usulan = trim( (string) preg_replace( '/[^a-z0-9]+/', '.', strtolower( $bahan ) ), '.' );
		if ( strlen( $usulan ) >= 3 ) {
			return substr( $usulan, 0, 60 );
		}
	}
	return '';
}

/** Data dan riwayat orangnya tetap ada (O-8). Pendaftarannya tidak, karena tanpa akun tidak ada yang bisa diterima. */
function lepas( int $user_id ): void {
	try {
		Pendaftaran\buang_milik( $user_id );
		Database\perbarui( 'peminjam', array( 'user_id' => null ), array( 'user_id' => $user_id ) );
	} catch ( Gagal $e ) {
		// Akunnya sudah terlanjur terhapus dan sebabnya sudah dicatat tulis(). Jangan menggagalkan halaman admin.
		return;
	}
}

/** Bukan untuk penulis atau petugas yang kebetulan juga peminjam, karena mereka memang bekerja di dashboard. */
function hanya_peminjam(): bool {
	return current_user_can( 'pikat_ajukan' )
		&& ! current_user_can( 'pikat_kelola' ) && ! current_user_can( 'pikat_pantau' ) && ! current_user_can( 'edit_posts' );
}

/** admin-post.php dan admin-ajax.php juga memicu admin_init, dan form peminjam dikirim ke sana. */
function harus_dialihkan( bool $ajax ): bool {
	return hanya_peminjam() && ! $ajax && ! in_array( $GLOBALS['pagenow'] ?? '', array( 'admin-post.php', 'admin-ajax.php' ), true );
}

/** Semua halaman peminjam ada di situs, bukan di dashboard (H-5). */
function alihkan_dari_dashboard(): void {
	if ( harus_dialihkan( wp_doing_ajax() ) ) {
		// Tanpa halamannya, alamat PIKAT menunjuk ke dashboard lagi dan pengalihannya tidak akan berhenti.
		wp_safe_redirect( Halaman\id() ? Halaman\alamat( '' ) : home_url( '/' ) );
		exit;
	}
}

function bilah_admin( bool $tampil ): bool {
	return $tampil && ! hanya_peminjam();
}

/** Akun yang ada hanya untuk memakai PIKAT, bukan untuk menulis di situs. */
function hanya_pikat( \WP_User $user ): bool {
	$milik = array_filter( array( 'pikat_kelola', 'pikat_pantau', 'pikat_ajukan' ), static fn( $izin ) => $user->has_cap( $izin ) );
	return $milik && ! $user->has_cap( 'edit_posts' );
}

/**
 * WordPress menampilkan nama lengkap siapa pun di /author/<nama pengguna>/, walaupun
 * orangnya tidak pernah menulis, dan nama pengguna peminjam sering diambil dari NIM.
 *
 * Penulis yang tidak ada ikut dijawab di sini. Di feed dan pencarian, WordPress
 * menjawabnya 200, dan bedanya akan memberi tahu bahwa akun yang 404 itu ada.
 */
function sembunyikan_arsip( bool $sudah, \WP_Query $kueri ): bool {
	if ( ! $kueri->is_author() ) {
		return $sudah;
	}
	$penulis = $kueri->get_queried_object();
	if ( $penulis instanceof \WP_User && ! hanya_pikat( $penulis ) ) {
		return $sudah;
	}
	$kueri->set_404();
	status_header( 404 );
	nocache_headers();
	return true;
}
