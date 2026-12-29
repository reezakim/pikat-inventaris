<?php
/**
 * Data peminjam: siapa orangnya, cara menghubunginya, dan apa tanggungannya.
 */

namespace Pikat\Peminjam;

use Pikat\Database;
use Pikat\Gagal;
use Pikat\Penerimaan;
use Pikat\Teks;

defined( 'ABSPATH' ) || exit;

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
			'SELECT p.*, u.nomor FROM %i p JOIN %i u ON u.id = p.unit_id WHERE p.peminjam_id = %d ORDER BY p.id DESC',
			Database\tabel( 'pinjaman' ),
			Database\tabel( 'unit' ),
			$id
		)
	);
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
	$baris = $wpdb->get_results(
		$wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $beres hanya berisi %s.
			"SELECT p.*, u.nomor FROM %i p JOIN %i u ON u.id = p.unit_id
			WHERE p.peminjam_id IS NOT NULL AND ( 0 = %d OR p.peminjam_id = %d )
				AND ( p.status IN ( 'dipinjam', 'hilang' )
					OR ( p.status = 'diterima' AND EXISTS (
						SELECT 1 FROM %i k WHERE k.pinjaman_id = p.id AND k.status NOT IN ( {$beres} )
					) ) )
			ORDER BY p.tenggat, p.id",
			Database\tabel( 'pinjaman' ),
			Database\tabel( 'unit' ),
			$id,
			$id,
			Database\tabel( 'kelengkapan_pinjaman' ),
			...Penerimaan\SUDAH_BERES
		)
	);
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
		$bagian[] = sprintf( __( 'sedang membawa %d unit', 'pikat-pinjam-alat' ), $dibawa );
	}
	if ( $telat ) {
		/* translators: %d: jumlah unit. */
		$bagian[] = sprintf( __( '%d terlambat', 'pikat-pinjam-alat' ), $telat );
	}
	if ( isset( $jumlah['hilang'] ) ) {
		/* translators: %d: jumlah unit. */
		$bagian[] = sprintf( __( '%d unit dinyatakan hilang', 'pikat-pinjam-alat' ), $jumlah['hilang'] );
	}
	if ( isset( $jumlah['perlu_dicek'] ) ) {
		/* translators: %d: jumlah unit. */
		$bagian[] = sprintf( __( 'kelengkapan %d unit belum beres', 'pikat-pinjam-alat' ), $jumlah['perlu_dicek'] );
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
				throw new Gagal( sprintf( __( '%1$s masih punya tanggungan: %2$s. Selesaikan dulu sebelum diarsipkan.', 'pikat-pinjam-alat' ), $orang->nama, implode( ', ', array_column( $tanggungan, 'nomor' ) ) ) );
			}
			Database\perbarui( 'peminjam', array( 'diarsipkan_pada' => current_time( 'mysql', true ) ), array( 'id' => $id ) );
			Database\catat( 'arsipkan', 'peminjam', $id );
		}
	);
}

/** Dipanggil di dalam transaksi, dan selalu sebelum mengunci unit atau pinjaman. */
function kunci_aktif( int $id ): object {
	$orang = Database\kunci_baris( 'peminjam', $id, __( 'Peminjam tidak ditemukan.', 'pikat-pinjam-alat' ) );
	if ( null !== $orang->diarsipkan_pada ) {
		/* translators: %s: nama peminjam. */
		throw new Gagal( sprintf( __( 'Data %s sudah diarsipkan, jadi tidak bisa dipakai atau diubah lagi.', 'pikat-pinjam-alat' ), $orang->nama ) );
	}
	return $orang;
}

function periksa_isian( array $isian ): array {
	$email = Teks\opsional( $isian['email'] ?? '', __( 'Email', 'pikat-pinjam-alat' ), 191 );
	if ( null !== $email && ! is_email( $email ) ) {
		throw new Gagal( __( 'Email tidak dikenali. Contoh yang benar: nama@contoh.com.', 'pikat-pinjam-alat' ) );
	}
	return array(
		'nama'      => Teks\wajib( $isian['nama'] ?? '', __( 'Nama peminjam', 'pikat-pinjam-alat' ), 191 ),
		'identitas' => Teks\opsional( $isian['identitas'] ?? '', __( 'Identitas', 'pikat-pinjam-alat' ), 100 ),
		'kelompok'  => Teks\opsional( $isian['kelompok'] ?? '', __( 'Kelompok', 'pikat-pinjam-alat' ), 100 ),
		'whatsapp'  => nomor_whatsapp( $isian['whatsapp'] ?? '' ),
		'email'     => $email,
		'catatan'   => Teks\opsional( $isian['catatan'] ?? '', __( 'Catatan', 'pikat-pinjam-alat' ), 5000 ),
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
		throw new Gagal( __( 'Nomor WhatsApp tidak dikenali. Isi angkanya saja, misalnya 0812 3456 7890.', 'pikat-pinjam-alat' ) );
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
		throw new Gagal( sprintf( __( 'Sudah ada %s. Pakai yang itu, atau simpan sebagai orang lain?', 'pikat-pinjam-alat' ), $sebutan ) );
	}
}

function pesan_identitas_ganda( ?string $identitas ): string {
	/* translators: %s: identitas. */
	return sprintf( __( 'Identitas "%s" sudah dipakai peminjam lain, mungkin yang sudah diarsipkan. Cari dulu orangnya di menu Peminjam.', 'pikat-pinjam-alat' ), $identitas );
}
