<?php
/**
 * Laporan kerusakan unit, dari dibuka sampai ditutup.
 *
 * Unit aktif berkondisi rusak selalu punya satu kasus terbuka, dan sebaliknya (M-7).
 * Karena itu unit.kondisi hanya berubah di berkas ini, selalu bersama kasusnya.
 */

namespace Pikat\Kasus;

use Pikat\Database;
use Pikat\Gagal;
use Pikat\Teks;
use Pikat\Unit;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

const PENYEBAB = array( 'pemakaian', 'aus', 'belum_jelas' );

/** Cara menutup kasus (M-3). */
const DITUTUP = array( 'diperbaiki', 'tidak_diperbaiki' );

/** Untuk kerusakan, hasil, catatan, dan pesan. */
const HURUF_MAKSIMAL = 2000;

const PER_HALAMAN = 50;

/** Tanpa pinjaman, misalnya ketahuan rusak saat dirapikan (M-2). @return int ID kasus. */
function buka( int $unit_id, array $isian ): int {
	$data = periksa_isian( $isian );
	return Unit\urus_tanpa_pinjaman( $unit_id, static fn( object $unit ): int => tulis_baru( $unit_id, $unit->nomor, $data ) );
}

/** @return array{kerusakan: string, penyebab: string} */
function periksa_isian( array $isian ): array {
	$kerusakan = Teks\wajib( $isian['kerusakan'] ?? '', __( 'Kerusakan', 'pikat-pinjam-alat' ), HURUF_MAKSIMAL );
	if ( ! in_array( $isian['penyebab'] ?? '', PENYEBAB, true ) ) {
		throw new Gagal( __( 'Pilih dugaan penyebab kerusakannya. Kalau belum tahu, pilih Belum jelas.', 'pikat-pinjam-alat' ) );
	}
	return array( 'kerusakan' => $kerusakan, 'penyebab' => $isian['penyebab'] );
}

/**
 * Kasus dan kondisi unitnya, selalu bersama. Dipanggil di dalam transaksi, setelah
 * unitnya terkunci dan dipastikan tidak sedang dipinjam.
 *
 * @param array $data Hasil periksa_isian().
 */
function tulis_baru( int $unit_id, string $nomor, array $data, ?int $pinjaman_id = null ): int {
	$id = Database\sisip(
		'kasus',
		$data + array(
			'unit_id'       => $unit_id,
			'kunci_unit_id' => $unit_id,
			'pinjaman_id'   => $pinjaman_id,
			'status'        => 'terbuka',
			'dibuka_pada'   => Waktu\sekarang(),
			'dibuka_oleh'   => get_current_user_id(),
		),
		/* translators: %s: nomor unit. */
		sprintf( __( '%s sudah punya laporan kerusakan yang masih terbuka.', 'pikat-pinjam-alat' ), $nomor )
	);
	Database\perbarui( 'unit', array( 'kondisi' => 'rusak' ), array( 'id' => $unit_id ) );
	Database\catat( 'buka_kasus', 'kasus', $id, array( 'unit_id' => $unit_id, 'pinjaman_id' => $pinjaman_id ) );
	return $id;
}

/** @param string $status Salah satu dari DITUTUP. */
function tutup( int $id, string $status, string $hasil ): void {
	if ( ! in_array( $status, DITUTUP, true ) ) {
		throw new Gagal( __( 'Pilih cara menutupnya: Sudah diperbaiki atau Tidak diperbaiki.', 'pikat-pinjam-alat' ) );
	}
	$hasil = Teks\wajib( $hasil, __( 'Hasil', 'pikat-pinjam-alat' ), HURUF_MAKSIMAL );
	$awal  = ambil( $id );
	if ( ! $awal ) {
		throw new Gagal( pesan_tidak_ditemukan() );
	}
	$unit_id = (int) $awal->unit_id;

	Database\transaksi(
		static function () use ( $id, $unit_id, $status, $hasil ): void {
			// Unit dulu, urutannya sama dengan saat membuka.
			Unit\kunci( $unit_id );
			kunci_terbuka( $id );
			Database\perbarui(
				'kasus',
				array(
					'status'        => $status,
					'kunci_unit_id' => null,
					'hasil'         => $hasil,
					'ditutup_pada'  => Waktu\sekarang(),
					'ditutup_oleh'  => get_current_user_id(),
				),
				array( 'id' => $id )
			);
			if ( 'diperbaiki' === $status ) {
				Database\perbarui( 'unit', array( 'kondisi' => 'baik' ), array( 'id' => $unit_id ) );
			} else {
				Unit\tulis_arsip( $unit_id );
			}
			Database\catat( 'tutup_kasus', 'kasus', $id, array( 'status' => $status ) );
		}
	);
}

/** Catatan internal. Peminjam tidak pernah melihatnya (M-4). */
function tambah_catatan( int $id, string $isi ): void {
	tulis_catatan( $id, Teks\wajib( $isi, __( 'Catatan', 'pikat-pinjam-alat' ), HURUF_MAKSIMAL ), false );
}

/** Dibaca peminjamnya di Pinjaman saya (M-4). */
function kirim_pesan( int $id, string $isi ): void {
	tulis_catatan( $id, Teks\wajib( $isi, __( 'Pesan', 'pikat-pinjam-alat' ), HURUF_MAKSIMAL ), true );
}

/** Sengaja tidak ada fungsi ubah atau hapus (M-11). */
function tulis_catatan( int $id, string $isi, bool $untuk_peminjam ): void {
	$data = array(
		'kasus_id'       => $id,
		'isi'            => $isi,
		'untuk_peminjam' => (int) $untuk_peminjam,
		'dibuat_oleh'    => get_current_user_id(),
	);
	Database\transaksi(
		static function () use ( $id, $data, $untuk_peminjam ): void {
			kunci_terbuka( $id );
			if ( $untuk_peminjam && ! ambil( $id )->peminjam_id ) {
				throw new Gagal( __( 'Laporan ini tidak terhubung ke data peminjam, jadi pesannya tidak bisa dikirim.', 'pikat-pinjam-alat' ) );
			}
			pastikan_bukan_kembaran( $data );
			$catatan = Database\sisip( 'kasus_catatan', $data + array( 'dibuat_pada' => Waktu\sekarang() ) );
			Database\catat( $untuk_peminjam ? 'pesan_kasus' : 'catat_kasus', 'kasus', $id, array( 'kasus_catatan_id' => $catatan ) );
		}
	);
}

/** Tombol yang tertekan dua kali akan meninggalkan pesan kembar yang tidak bisa dihapus. */
function pastikan_bukan_kembaran( array $data ): void {
	$sejak = gmdate( 'Y-m-d H:i:s', strtotime( Waktu\sekarang() ) - MINUTE_IN_SECONDS );
	foreach ( catatan( $data['kasus_id'] ) as $satu ) {
		if ( $satu->dibuat_pada >= $sejak && $satu->isi === $data['isi'] && (int) $satu->untuk_peminjam === $data['untuk_peminjam'] && (int) $satu->dibuat_oleh === $data['dibuat_oleh'] ) {
			throw new Gagal( __( 'Tulisan yang sama baru saja disimpan. Lihat di bawah.', 'pikat-pinjam-alat' ) );
		}
	}
}

/** Kasus yang sudah ditutup tidak bisa ditambah atau dibuka lagi (M-11). */
function kunci_terbuka( int $id ): object {
	$kasus = Database\kunci_baris( 'kasus', $id, pesan_tidak_ditemukan() );
	if ( 'terbuka' !== $kasus->status ) {
		throw new Gagal( __( 'Laporan kerusakan ini sudah ditutup, jadi tidak bisa diubah lagi. Kalau unitnya rusak lagi, buat laporan baru.', 'pikat-pinjam-alat' ) );
	}
	return $kasus;
}

/** Beserta nomor unit dan peminjamnya, kalau ada. */
function ambil( int $id ): ?object {
	return baris( 'k.id = %d', array( $id ) )[0] ?? null;
}

/** Semua kasus satu unit, yang terbaru di atas. */
function milik_unit( int $unit_id ): array {
	return baris( 'k.unit_id = %d ORDER BY k.id DESC', array( $unit_id ) );
}

/** Pinjaman hanya diperiksa sekali, jadi kasusnya paling banyak satu. */
function milik_pinjaman( int $pinjaman_id ): ?object {
	return baris( 'k.pinjaman_id = %d', array( $pinjaman_id ) )[0] ?? null;
}

/**
 * @param string $saring terbuka atau selesai.
 * @param string $cari   Sebagian nomor unit atau nama barang.
 */
function daftar( string $saring, string $cari = '', int $halaman = 1 ): array {
	list( $syarat, $nilai ) = syarat_daftar( $saring, $cari );
	// Yang terbuka paling lama menunggu di atas. Yang selesai, yang baru ditutup di atas.
	$urutan = 'terbuka' === $saring ? 'k.dibuka_pada, k.id' : 'k.ditutup_pada DESC, k.id DESC';
	return baris( "$syarat ORDER BY $urutan LIMIT %d OFFSET %d", array( ...$nilai, PER_HALAMAN, ( max( 1, $halaman ) - 1 ) * PER_HALAMAN ) );
}

function jumlah( string $saring, string $cari = '' ): int {
	global $wpdb;
	list( $syarat, $nilai ) = syarat_daftar( $saring, $cari );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $syarat tulisan tetap dari syarat_daftar().
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i k JOIN %i u ON u.id = k.unit_id WHERE $syarat", Database\tabel( 'kasus' ), Database\tabel( 'unit' ), ...$nilai ) );
}

function jumlah_terbuka(): int {
	return jumlah( 'terbuka' );
}

/** @return array{string, array} Syarat SQL dan nilainya. */
function syarat_daftar( string $saring, string $cari ): array {
	global $wpdb;
	$syarat = 'terbuka' === $saring ? "k.status = 'terbuka'" : "k.status <> 'terbuka'";
	if ( '' === $cari ) {
		return array( $syarat, array() );
	}
	$pola = '%' . $wpdb->esc_like( $cari ) . '%';
	return array( $syarat . ' AND ( u.nomor LIKE %s OR u.nama LIKE %s )', array( $pola, $pola ) );
}

/**
 * Isi fotonya tidak pernah ikut dibaca di sini, cukup jumlahnya.
 *
 * @param string $syarat Tulisan tetap dari berkas ini, tidak pernah dari isian.
 */
function baris( string $syarat, array $nilai ): array {
	global $wpdb;
	return $wpdb->get_results(
		$wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- lihat @param.
			"SELECT k.*, u.nomor, u.nama AS nama_unit, p.peminjam_id, p.peminjam_nama,
				( SELECT COUNT(*) FROM %i f WHERE f.kasus_id = k.id ) AS jumlah_foto
			FROM %i k JOIN %i u ON u.id = k.unit_id LEFT JOIN %i p ON p.id = k.pinjaman_id
			WHERE $syarat",
			Database\tabel( 'kasus_foto' ),
			Database\tabel( 'kasus' ),
			Database\tabel( 'unit' ),
			Database\tabel( 'pinjaman' ),
			...$nilai
		)
	);
}

/** Catatan dan pesan satu kasus, yang terlama di atas. */
function catatan( int $kasus_id ): array {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE kasus_id = %d ORDER BY id', Database\tabel( 'kasus_catatan' ), $kasus_id ) );
}

/**
 * Semua pesan untuk satu orang dengan satu kueri. Hanya isi dan waktunya yang diambil,
 * supaya keterangan kasus lainnya tidak mungkin ikut tampil di halaman peminjam (M-4).
 *
 * @return array<int, object[]> ID pinjaman => pesannya, yang terlama di atas.
 */
function pesan_untuk( int $peminjam_id ): array {
	global $wpdb;
	$baris = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT k.pinjaman_id, c.isi, c.dibuat_pada
			FROM %i c JOIN %i k ON k.id = c.kasus_id JOIN %i p ON p.id = k.pinjaman_id
			WHERE c.untuk_peminjam = 1 AND p.peminjam_id = %d ORDER BY c.id',
			Database\tabel( 'kasus_catatan' ),
			Database\tabel( 'kasus' ),
			Database\tabel( 'pinjaman' ),
			$peminjam_id
		)
	);
	$hasil = array();
	foreach ( $baris as $pesan ) {
		$hasil[ (int) $pesan->pinjaman_id ][] = $pesan;
	}
	return $hasil;
}

/**
 * Unit yang sudah rusak sebelum ada tabel kasus (M-7). Tanpa ini unitnya macet, karena
 * kondisinya hanya bisa diubah lewat kasus. Yang sudah punya kasus terbuka dilewati, jadi
 * aman diulang.
 */
function buatkan_untuk_unit_rusak(): void {
	global $wpdb;
	Database\transaksi(
		static function () use ( $wpdb ): void {
			$jumlah = Database\tulis(
				static fn() => $wpdb->query(
					$wpdb->prepare(
						"INSERT INTO %i ( unit_id, kunci_unit_id, pinjaman_id, kerusakan, penyebab, status, dibuka_pada, dibuka_oleh )
						SELECT u.id, u.id, p.id, %s, 'belum_jelas', 'terbuka', COALESCE( p.diperiksa_pada, %s ), COALESCE( p.diperiksa_oleh, 0 )
						FROM %i u LEFT JOIN %i p ON p.id = ( SELECT MAX( q.id ) FROM %i q WHERE q.unit_id = u.id AND q.hasil_periksa = 'rusak' )
						WHERE u.kondisi = 'rusak' AND u.diarsipkan_pada IS NULL
							AND NOT EXISTS ( SELECT 1 FROM %i k WHERE k.kunci_unit_id = u.id )
						ORDER BY u.id",
						Database\tabel( 'kasus' ),
						__( 'Dicatat sebelum ada laporan kerusakan. Lihat catatan pinjamannya.', 'pikat-pinjam-alat' ),
						Waktu\sekarang(),
						Database\tabel( 'unit' ),
						Database\tabel( 'pinjaman' ),
						Database\tabel( 'pinjaman' ),
						Database\tabel( 'kasus' )
					)
				)
			);
			if ( $jumlah ) {
				Database\catat( 'kasus_dari_unit_rusak', 'kasus', 0, compact( 'jumlah' ) );
			}
		}
	);
}

function nama_penyebab( string $kode ): string {
	return array(
		'pemakaian'   => __( 'Karena pemakaian', 'pikat-pinjam-alat' ),
		'aus'         => __( 'Aus sendiri', 'pikat-pinjam-alat' ),
		'belum_jelas' => __( 'Belum jelas', 'pikat-pinjam-alat' ),
	)[ $kode ];
}

function pesan_tidak_ditemukan(): string {
	return __( 'Laporan kerusakan tidak ditemukan.', 'pikat-pinjam-alat' );
}
