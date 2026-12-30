<?php
/**
 * Data peminjam: siapa orangnya, cara menghubunginya, dan apa tanggungannya.
 */

namespace Pikat\Peminjam;

use Pikat\Database;
use Pikat\Gagal;
use Pikat\Pengajuan;
use Pikat\Penerimaan;
use Pikat\Teks;

defined( 'ABSPATH' ) || exit;

/** Menentukan jenis apa yang boleh diajukan. Yang pertama adalah bawaannya. */
const GOLONGAN = array( 'anggota', 'khusus' );

/** Status pinjaman yang tidak akan berubah lagi. */
const SUDAH_BERAKHIR = array( 'selesai', 'dibatalkan' );

function ambil( int $id ): ?object {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Database\tabel( 'peminjam' ), $id ) );
}

function daftar( bool $arsip = false, string $cari = '' ): array {
	global $wpdb;
	$pola = '%' . $wpdb->esc_like( $cari ) . '%';
	return $wpdb->get_results(
		$wpdb->prepare(
			'SELECT * FROM %i
			WHERE ( diarsipkan_pada IS NOT NULL ) = %d
				AND ( nama LIKE %s OR identitas LIKE %s OR kelompok LIKE %s )
			ORDER BY nama, id',
			Database\tabel( 'peminjam' ),
			(int) $arsip,
			$pola,
			$pola,
			$pola
		)
	);
}

/** Orang lain yang namanya sama. Hanya untuk memperingatkan, tidak pernah untuk menggabungkan (O-3). */
function bernama( string $nama, int $kecuali = 0 ): array {
	global $wpdb;
	return $wpdb->get_results(
		$wpdb->prepare(
			'SELECT * FROM %i WHERE nama = %s AND id <> %d AND diarsipkan_pada IS NULL ORDER BY id',
			Database\tabel( 'peminjam' ),
			$nama,
			$kecuali
		)
	);
}

function riwayat( int $id ): array {
	global $wpdb;
	return $wpdb->get_results(
		$wpdb->prepare(
			'SELECT p.*, u.nomor, u.nama AS nama_unit, t.nama AS tempat_asal
			FROM %i p JOIN %i u ON u.id = p.unit_id LEFT JOIN %i t ON t.id = u.tempat_asal_id
			WHERE p.peminjam_id = %d ORDER BY p.id DESC',
			Database\tabel( 'pinjaman' ),
			Database\tabel( 'unit' ),
			Database\tabel( 'tempat' ),
			$id
		)
	);
}

/** Yang belum berakhir, termasuk yang tinggal menunggu diperiksa petugas. */
function jumlah_berjalan( int $id ): int {
	global $wpdb;
	// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- SUDAH_BERAKHIR berisi dua status.
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE peminjam_id = %d AND status NOT IN ( %s, %s )', Database\tabel( 'pinjaman' ), $id, ...SUDAH_BERAKHIR ) );
}

/** Pinjaman yang masih menjadi urusan orang ini (O-6). */
function tanggungan( int $id ): array {
	return semua_tanggungan( $id )[ $id ] ?? array();
}

/**
 * Sekali ambil untuk semua orang, supaya daftar panjang tidak menjalankan satu
 * kueri per baris. Alat yang sudah diterima lengkap dan tinggal diperiksa tidak
 * ikut, karena menunggu petugas, bukan peminjamnya.
 *
 * @param int $id 0 untuk semua peminjam.
 * @return array<int, object[]> ID peminjam => pinjamannya.
 */
function semua_tanggungan( int $id = 0 ): array {
	global $wpdb;
	$beres = implode( ', ', array_fill( 0, count( Penerimaan\SUDAH_BERES ), '%s' ) );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $beres hanya berisi %s, sebanyak SUDAH_BERES.
	$baris = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT p.*, u.nomor, u.nama AS nama_unit, t.nama AS tempat_asal
			FROM %i p JOIN %i u ON u.id = p.unit_id LEFT JOIN %i t ON t.id = u.tempat_asal_id
			WHERE p.peminjam_id IS NOT NULL AND ( 0 = %d OR p.peminjam_id = %d )
				AND ( p.status IN ( 'disiapkan', 'dipinjam', 'hilang' )
					OR ( p.status = 'diterima' AND EXISTS (
						SELECT 1 FROM %i k WHERE k.pinjaman_id = p.id AND k.status NOT IN ( {$beres} )
					) ) )
			ORDER BY p.tenggat, p.id",
			Database\tabel( 'pinjaman' ),
			Database\tabel( 'unit' ),
			Database\tabel( 'tempat' ),
			$id,
			$id,
			Database\tabel( 'kelengkapan_pinjaman' ),
			...Penerimaan\SUDAH_BERES
		)
	);
	// phpcs:enable
	$hasil = array();
	foreach ( $baris as $pinjaman ) {
		$hasil[ (int) $pinjaman->peminjam_id ][] = $pinjaman;
	}
	return $hasil;
}

/** Misalnya "sedang membawa 2 unit, 1 terlambat". Kosong kalau tidak punya tanggungan. */
function ringkas_tanggungan( array $tanggungan ): string {
	$jumlah = array_count_values( array_map( 'Pikat\\Status\\hitung_pinjaman', $tanggungan ) );
	$telat  = $jumlah['terlambat'] ?? 0;
	$dibawa = $telat + ( $jumlah['dipinjam'] ?? 0 );
	$bagian = array();
	if ( $dibawa ) {
		/* translators: %d: jumlah unit. */
		$bagian[] = sprintf( __( 'sedang membawa %d unit', 'pikat-inventaris' ), $dibawa );
	}
	if ( $telat ) {
		/* translators: %d: jumlah unit. */
		$bagian[] = sprintf( __( '%d terlambat', 'pikat-inventaris' ), $telat );
	}
	if ( isset( $jumlah['disiapkan'] ) ) {
		/* translators: %d: jumlah unit. */
		$bagian[] = sprintf( __( '%d unit disiapkan untuknya', 'pikat-inventaris' ), $jumlah['disiapkan'] );
	}
	if ( isset( $jumlah['hilang'] ) ) {
		/* translators: %d: jumlah unit. */
		$bagian[] = sprintf( __( '%d unit dinyatakan hilang', 'pikat-inventaris' ), $jumlah['hilang'] );
	}
	if ( isset( $jumlah['perlu_dicek'] ) ) {
		/* translators: %d: jumlah unit. */
		$bagian[] = sprintf( __( 'kelengkapan %d unit belum beres', 'pikat-inventaris' ), $jumlah['perlu_dicek'] );
	}
	return implode( ', ', $bagian );
}

/** Nama beserta kelompoknya, misalnya "Andi (TI-1A)", supaya nama kembar bisa dibedakan. */
function sebutan( string $nama, ?string $kelompok ): string {
	return $kelompok ? $nama . ' (' . $kelompok . ')' : $nama;
}

/**
 * @param array  $isian             nama, identitas, kelompok, whatsapp, email, catatan.
 * @param string $nama_dikonfirmasi Nama kembar yang sudah dipastikan petugas sebagai orang lain.
 * @return int ID peminjam.
 */
function tambah( array $isian, string $nama_dikonfirmasi = '' ): int {
	$data = periksa_isian( $isian );
	pastikan_bukan_kembar( $data['nama'], $nama_dikonfirmasi );
	return Database\transaksi( static fn(): int => (int) simpan_baru( $data )->id );
}

/**
 * Tanpa transaksi sendiri, supaya bisa menjadi bagian dari Serahkan (O-2).
 *
 * @param array $data Hasil periksa_isian().
 */
function simpan_baru( array $data ): object {
	$id = Database\sisip( 'peminjam', $data + array( 'dibuat_pada' => current_time( 'mysql', true ) ), pesan_identitas_ganda( $data['identitas'] ) );
	Database\catat( 'tambah', 'peminjam', $id );
	return (object) ( array( 'id' => $id ) + $data );
}

/** Pinjaman lama sengaja tidak ikut diubah, karena namanya sudah disalin (O-4). */
function ubah( int $id, array $isian, string $nama_dikonfirmasi = '' ): void {
	$data = periksa_isian( $isian );
	$awal = ambil( $id );
	// Nama yang tidak diubah tidak perlu diperingatkan lagi.
	if ( $awal && $awal->nama !== $data['nama'] ) {
		pastikan_bukan_kembar( $data['nama'], $nama_dikonfirmasi, $id );
	}
	Database\transaksi(
		static function () use ( $id, $data ): void {
			kunci_aktif( $id );
			Database\perbarui( 'peminjam', $data, array( 'id' => $id ), pesan_identitas_ganda( $data['identitas'] ) );
			Database\catat( 'ubah', 'peminjam', $id );
		}
	);
}

/** Tidak dihapus, supaya riwayat pinjamannya tetap bisa dibaca (O-6). */
function arsipkan( int $id ): void {
	Database\transaksi(
		static function () use ( $id ): void {
			$orang      = kunci_aktif( $id );
			$tanggungan = tanggungan( $id );
			if ( $tanggungan ) {
				/* translators: 1: nama peminjam, 2: daftar nomor unit. */
				Gagal::lempar( sprintf( __( '%1$s masih punya tanggungan: %2$s. Selesaikan dulu sebelum diarsipkan.', 'pikat-inventaris' ), $orang->nama, implode( ', ', array_column( $tanggungan, 'nomor' ) ) ) );
			}
			$siap = Pengajuan\habis_pakai_siap( $id );
			if ( $siap ) {
				/* translators: 1: nama peminjam, 2: misalnya 20 meter Kabel UTP. */
				Gagal::lempar( sprintf( __( '%1$s masih ditunggu untuk mengambil %2$s. Serahkan atau lepas dulu sebelum diarsipkan.', 'pikat-inventaris' ), $orang->nama, Pengajuan\ringkas_isi( $siap, 'jumlah_disetujui' ) ) );
			}
			if ( Pengajuan\jumlah_menunggu( $id ) ) {
				/* translators: %s: nama peminjam. */
				Gagal::lempar( sprintf( __( '%s masih punya pengajuan yang menunggu. Putuskan dulu sebelum diarsipkan.', 'pikat-inventaris' ), $orang->nama ) );
			}
			Database\perbarui( 'peminjam', array( 'diarsipkan_pada' => current_time( 'mysql', true ) ), array( 'id' => $id ) );
			Database\catat( 'arsipkan', 'peminjam', $id );
		}
	);
}

/** Data, riwayat, dan akunnya kembali seperti sebelum diarsipkan (O-10). */
function pulihkan( int $id ): void {
	Database\transaksi(
		static function () use ( $id ): void {
			$orang = Database\kunci_baris( 'peminjam', $id, __( 'Peminjam tidak ditemukan.', 'pikat-inventaris' ) );
			if ( null === $orang->diarsipkan_pada ) {
				/* translators: %s: nama peminjam. */
				Gagal::lempar( sprintf( __( '%s tidak sedang diarsipkan.', 'pikat-inventaris' ), $orang->nama ) );
			}
			Database\perbarui( 'peminjam', array( 'diarsipkan_pada' => null ), array( 'id' => $id ) );
			Database\catat( 'pulihkan', 'peminjam', $id );
		}
	);
}

/** Dipanggil di dalam transaksi, dan selalu sebelum mengunci unit atau pinjaman. */
function kunci_aktif( int $id ): object {
	$orang = Database\kunci_baris( 'peminjam', $id, __( 'Peminjam tidak ditemukan.', 'pikat-inventaris' ) );
	if ( null !== $orang->diarsipkan_pada ) {
		/* translators: %s: nama peminjam. */
		Gagal::lempar( sprintf( __( 'Data %s sudah diarsipkan. Kembalikan dulu dari arsip di menu Peminjam.', 'pikat-inventaris' ), $orang->nama ) );
	}
	return $orang;
}

function periksa_isian( array $isian ): array {
	$email = Teks\opsional( $isian['email'] ?? '', __( 'Email', 'pikat-inventaris' ), 191 );
	if ( null !== $email && ! is_email( $email ) ) {
		Gagal::lempar( __( 'Email tidak dikenali. Contoh yang benar: nama@contoh.com.', 'pikat-inventaris' ) );
	}
	// Yang tidak disebut tidak ikut disimpan. Tanpa ini, mengubah nomor WhatsApp bisa mengembalikan golongannya diam-diam.
	$golongan = isset( $isian['golongan'] ) ? array( 'golongan' => $isian['golongan'] ) : array();
	if ( $golongan && ! in_array( $golongan['golongan'], GOLONGAN, true ) ) {
		Gagal::lempar( __( 'Pilih golongan dari daftar.', 'pikat-inventaris' ) );
	}
	return $golongan + array(
		'nama'      => Teks\wajib( $isian['nama'] ?? '', __( 'Nama peminjam', 'pikat-inventaris' ), 191 ),
		'identitas' => Teks\opsional( $isian['identitas'] ?? '', __( 'Identitas', 'pikat-inventaris' ), 100 ),
		'kelompok'  => Teks\opsional( $isian['kelompok'] ?? '', __( 'Kelompok', 'pikat-inventaris' ), 100 ),
		'whatsapp'  => nomor_whatsapp( $isian['whatsapp'] ?? '' ),
		'email'     => $email,
		'catatan'   => Teks\opsional( $isian['catatan'] ?? '', __( 'Catatan', 'pikat-inventaris' ), 5000 ),
	);
}

/** Disimpan sebagai angka dengan kode negara, karena itu yang diminta tautan wa.me. */
function nomor_whatsapp( string $isian ): ?string {
	$nomor = (string) preg_replace( '/[\s\p{Pd}.()+]+/u', '', $isian );
	if ( '' === $nomor ) {
		return null;
	}
	$nomor = (string) preg_replace( '/^0/', '62', $nomor );
	if ( ! preg_match( '/^[0-9]{9,15}$/', $nomor ) ) {
		Gagal::lempar( __( 'Nomor WhatsApp tidak dikenali. Isi angkanya saja, misalnya 0812 3456 7890.', 'pikat-inventaris' ) );
	}
	return $nomor;
}

/**
 * Dijalankan sebelum transaksi. Kalau dua petugas menambah nama yang sama di
 * saat yang sama, peringatannya terlewat, dan itu tidak merusak data apa pun.
 */
function pastikan_bukan_kembar( string $nama, string $dikonfirmasi, int $kecuali = 0 ): void {
	// Persetujuannya terikat ke nama, supaya tidak terbawa ke nama lain yang diketik kemudian.
	if ( mb_strtolower( trim( $dikonfirmasi ) ) === mb_strtolower( $nama ) ) {
		return;
	}
	$kembar = bernama( $nama, $kecuali );
	if ( $kembar ) {
		$sebutan = implode( ', ', array_map( static fn( $o ) => sebutan( $o->nama, $o->kelompok ), $kembar ) );
		/* translators: %s: nama peminjam yang sudah ada. */
		Gagal::lempar( sprintf( __( 'Sudah ada %s. Pakai yang itu, atau simpan sebagai orang lain?', 'pikat-inventaris' ), $sebutan ) );
	}
}

function pemilik_identitas( string $identitas ): ?object {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE identitas = %s', Database\tabel( 'peminjam' ), $identitas ) );
}

/** Menyebut orangnya, supaya petugas memakai data yang sudah ada (O-10). */
function pesan_identitas_ganda( ?string $identitas ): string {
	$pemilik = null === $identitas ? null : pemilik_identitas( $identitas );
	if ( ! $pemilik ) {
		/* translators: %s: identitas. */
		return sprintf( __( 'Identitas "%s" sudah dipakai peminjam lain. Cari dulu orangnya di menu Peminjam.', 'pikat-inventaris' ), $identitas );
	}
	$sebutan = sebutan( $pemilik->nama, $pemilik->kelompok );
	return null === $pemilik->diarsipkan_pada
		/* translators: 1: identitas, 2: nama peminjam. */
		? sprintf( __( 'Identitas "%1$s" sudah dipakai %2$s. Pakai data yang itu.', 'pikat-inventaris' ), $identitas, $sebutan )
		/* translators: 1: identitas, 2: nama peminjam. */
		: sprintf( __( 'Identitas "%1$s" milik %2$s di Arsip. Kembalikan datanya dari arsip, tidak perlu membuat yang baru.', 'pikat-inventaris' ), $identitas, $sebutan );
}

function nama_golongan( string $kode ): string {
	return 'khusus' === $kode ? __( 'Khusus', 'pikat-inventaris' ) : __( 'Anggota', 'pikat-inventaris' );
}
