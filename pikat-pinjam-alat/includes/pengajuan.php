<?php
/**
 * Pengajuan dari peminjam: meminta beberapa jenis barang, lalu menunggu keputusan petugas.
 */

namespace Pikat\Pengajuan;

use Pikat\Database;
use Pikat\Email;
use Pikat\Gagal;
use Pikat\Jenis;
use Pikat\Penahanan;
use Pikat\Pemeriksa;
use Pikat\Peminjam;
use Pikat\Pinjaman;
use Pikat\Teks;
use Pikat\Unit;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

/** Untuk semua golongan (J-5). */
const UNIT_SEKALIGUS = 20;

/** Pinjaman yang masih memakai jatah peminjamnya (J-5). Yang sudah diterima tidak lagi dipegang. */
const MASIH_DIPEGANG = array( 'disiapkan', 'dipinjam', 'hilang' );

const PILIH = 'SELECT a.*, orang.nama AS peminjam_nama, orang.kelompok AS peminjam_kelompok
	FROM %i a LEFT JOIN %i orang ON orang.id = a.peminjam_id ';

/**
 * @param int   $peminjam_id Selalu dari akun yang login, tidak pernah dari form.
 * @param array $isian       jumlah (ID jenis => jumlah), keperluan, tenggat.
 * @return int ID pengajuan.
 */
function ajukan( int $peminjam_id, array $isian ): int {
	$jumlah = array_filter( $isian['jumlah'], static fn( int $n ) => $n > 0 );
	if ( ! $jumlah ) {
		throw new Gagal( __( 'Pilih barangnya dulu, minimal satu.', 'pikat-pinjam-alat' ) );
	}
	if ( array_sum( $jumlah ) > UNIT_SEKALIGUS ) {
		/* translators: %d: jumlah unit terbanyak. */
		throw new Gagal( sprintf( __( 'Satu pengajuan paling banyak %d unit.', 'pikat-pinjam-alat' ), UNIT_SEKALIGUS ) );
	}
	$data = array(
		'keperluan'       => Teks\wajib( $isian['keperluan'], __( 'Keperluan', 'pikat-pinjam-alat' ), 255 ),
		'tenggat_diminta' => Pinjaman\tenggat_sah( $isian['tenggat'] ),
	);

	$id = Database\transaksi(
		static function () use ( $peminjam_id, $jumlah, $data ): int {
			// Dikunci dulu baru dihitung, supaya dua pengajuan bersamaan tidak sama-sama lolos batas (J-5).
			$orang = Peminjam\kunci_aktif( $peminjam_id );
			Penahanan\pastikan_bebas( $orang );
			$dipegang = dipegang( $peminjam_id );
			$id       = Database\sisip( 'pengajuan', $data + array( 'peminjam_id' => $peminjam_id, 'dibuat_pada' => Waktu\sekarang() ) );
			foreach ( $jumlah as $jenis_id => $diminta ) {
				$jenis = Jenis\ambil( $jenis_id );
				// Yang tidak ada dan yang ditutup dijawab sama, supaya daftar barang tertutup tidak bocor.
				if ( ! $jenis || ! Jenis\boleh_diajukan( $jenis, $orang->golongan ) ) {
					throw new Gagal( __( 'Ada barang yang tidak bisa diajukan. Pilih lagi dari daftar Barang.', 'pikat-pinjam-alat' ) );
				}
				if ( 'khusus' !== $orang->golongan ) {
					periksa_batas( $jenis, $diminta, $dipegang[ $jenis_id ] ?? 0 );
				}
				Database\sisip(
					'pengajuan_isi',
					array(
						'pengajuan_id'   => $id,
						'jenis_id'       => $jenis_id,
						'nama_jenis'     => $jenis->nama,
						'jumlah_diminta' => $diminta,
					)
				);
			}
			Database\catat( 'ajukan', 'pengajuan', $id );
			return $id;
		}
	);
	Email\pengajuan_baru( $id );
	return $id;
}

function periksa_batas( object $jenis, int $diminta, int $dipegang ): void {
	$batas = Jenis\batas_orang( $jenis );
	if ( $diminta + $dipegang <= $batas ) {
		return;
	}
	if ( 0 === $dipegang ) {
		/* translators: 1: nama jenis, 2: jumlah unit. */
		throw new Gagal( sprintf( __( '%1$s paling banyak %2$d per orang.', 'pikat-pinjam-alat' ), $jenis->nama, $batas ) );
	}
	$sisa = max( 0, $batas - $dipegang );
	throw new Gagal(
		$sisa
			/* translators: 1: nama jenis, 2: batas, 3: jumlah yang dipegang, 4: sisa. */
			? sprintf( __( '%1$s paling banyak %2$d per orang. Kamu sudah mengajukan atau membawa %3$d, jadi paling banyak %4$d lagi.', 'pikat-pinjam-alat' ), $jenis->nama, $batas, $dipegang, $sisa )
			/* translators: 1: nama jenis, 2: batas, 3: jumlah yang dipegang. */
			: sprintf( __( '%1$s paling banyak %2$d per orang, dan kamu sudah mengajukan atau membawa %3$d.', 'pikat-pinjam-alat' ), $jenis->nama, $batas, $dipegang )
	);
}

/** @return array<int, int> ID jenis => jumlah yang sedang diminta atau dipegang orang ini. */
function dipegang( int $peminjam_id ): array {
	global $wpdb;
	$status = implode( ', ', array_fill( 0, count( MASIH_DIPEGANG ), '%s' ) );
	$baris  = $wpdb->get_results(
		$wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $status hanya berisi %s.
			"SELECT jenis_id, SUM( jumlah ) AS jumlah FROM (
				SELECT i.jenis_id, i.jumlah_diminta AS jumlah FROM %i i JOIN %i a ON a.id = i.pengajuan_id
					WHERE a.peminjam_id = %d AND a.status = 'menunggu'
				UNION ALL
				SELECT u.jenis_id, 1 FROM %i p JOIN %i u ON u.id = p.unit_id
					WHERE p.peminjam_id = %d AND p.status IN ( {$status} )
			) semua GROUP BY jenis_id",
			Database\tabel( 'pengajuan_isi' ),
			Database\tabel( 'pengajuan' ),
			$peminjam_id,
			Database\tabel( 'pinjaman' ),
			Database\tabel( 'unit' ),
			$peminjam_id,
			...MASIH_DIPEGANG
		)
	);
	return array_map( 'intval', array_column( $baris, 'jumlah', 'jenis_id' ) );
}

/** Selama belum diputuskan (J-6). */
function batalkan( int $id, int $peminjam_id ): void {
	Database\transaksi(
		static function () use ( $id, $peminjam_id ): void {
			$pengajuan = Database\kunci_baris( 'pengajuan', $id, pesan_tidak_ditemukan() );
			// Jawabannya sama dengan ID yang tidak ada, supaya keberadaan pengajuan orang lain tidak bocor (J-3).
			if ( (int) $pengajuan->peminjam_id !== $peminjam_id ) {
				throw new Gagal( pesan_tidak_ditemukan() );
			}
			putuskan( $pengajuan, 'dibatalkan' );
			Database\catat( 'batalkan', 'pengajuan', $id );
		}
	);
}

/** Dipanggil di dalam transaksi, setelah barisnya dikunci. */
function putuskan( object $pengajuan, string $ke, array $data = array() ): void {
	if ( 'menunggu' !== $pengajuan->status ) {
		throw new Gagal( __( 'Pengajuan ini sudah diputuskan atau dibatalkan. Lihat keadaan terbarunya di bawah.', 'pikat-pinjam-alat' ) );
	}
	Database\perbarui(
		'pengajuan',
		array(
			'status'       => $ke,
			'diputus_pada' => Waktu\sekarang(),
			'diputus_oleh' => get_current_user_id(),
		) + $data,
		array( 'id' => $pengajuan->id )
	);
}

/**
 * Menyetujui belum berarti menyerahkan. Unitnya disiapkan dan terkunci untuk orang ini (J-9).
 *
 * @param int[]  $unit_id Unit yang diberikan, untuk semua jenis sekaligus. Boleh kurang dari yang diminta (J-7).
 * @param string $tenggat Isian datetime-local.
 */
function setujui( int $id, array $unit_id, string $tenggat ): void {
	$unit_id = array_unique( $unit_id );
	if ( ! $unit_id ) {
		throw new Gagal( __( 'Pilih minimal satu unit. Kalau tidak ada yang bisa diberikan, pakai Tolak dan tulis alasannya.', 'pikat-pinjam-alat' ) );
	}
	sort( $unit_id );
	$tenggat = Pinjaman\tenggat_sah( $tenggat );
	// Isi pengajuan tidak berubah setelah dikirim, jadi aman dibaca sebelum transaksi.
	$awal = ambil( $id );
	if ( ! $awal ) {
		throw new Gagal( pesan_tidak_ditemukan() );
	}

	Database\transaksi(
		static function () use ( $awal, $id, $unit_id, $tenggat ): void {
			$orang     = Peminjam\kunci_aktif( (int) $awal->peminjam_id );
			$pengajuan = Database\kunci_baris( 'pengajuan', $id, pesan_tidak_ditemukan() );
			putuskan( $pengajuan, 'disetujui' );
			$jenis_id = array_map( 'intval', array_column( $awal->isi, 'jenis_id' ) );
			sort( $jenis_id );
			$jenis = array();
			foreach ( $jenis_id as $satu ) {
				$jenis[ $satu ] = Jenis\kunci( $satu );
			}
			array_walk( $unit_id, static fn( int $satu ) => Unit\kunci( $satu ) );

			$diberikan = array();
			$semua_isi = array_column( $awal->isi, null, 'jenis_id' );
			foreach ( $unit_id as $satu ) {
				$unit = Unit\ambil( $satu );
				$isi  = $semua_isi[ $unit->jenis_id ] ?? null;
				if ( ! $isi ) {
					/* translators: %s: nomor unit. */
					throw new Gagal( sprintf( __( '%s tidak termasuk barang yang diajukan.', 'pikat-pinjam-alat' ), $unit->nomor ) );
				}
				if ( ! Jenis\boleh_diajukan( $jenis[ (int) $unit->jenis_id ], $orang->golongan ) ) {
					/* translators: %s: nama jenis. */
					throw new Gagal( sprintf( __( '%s tidak lagi boleh diajukan peminjam ini. Lepas centang unitnya, atau tolak pengajuannya.', 'pikat-pinjam-alat' ), $isi->nama_jenis ) );
				}
				Pinjaman\pastikan_tersedia( $unit );
				$diberikan[ (int) $isi->id ] = ( $diberikan[ (int) $isi->id ] ?? 0 ) + 1;
				if ( $diberikan[ (int) $isi->id ] > (int) $isi->jumlah_diminta ) {
					/* translators: 1: nama jenis, 2: jumlah. */
					throw new Gagal( sprintf( __( '%1$s hanya diminta %2$d. Lepas centang yang lebih.', 'pikat-pinjam-alat' ), $isi->nama_jenis, $isi->jumlah_diminta ) );
				}
				Database\sisip(
					'pinjaman',
					array(
						'unit_id'            => $satu,
						'kunci_unit_id'      => $satu,
						'peminjam_id'        => $orang->id,
						'peminjam_nama'      => $orang->nama,
						'peminjam_identitas' => $orang->identitas,
						'pengajuan_isi_id'   => $isi->id,
						'keperluan'          => $pengajuan->keperluan,
						'status'             => 'disiapkan',
						'disiapkan_pada'     => Waktu\sekarang(),
						'disiapkan_oleh'     => get_current_user_id(),
						'tenggat'            => $tenggat,
					),
					Pinjaman\pesan_keduluan( $unit->nomor )
				);
			}
			foreach ( $awal->isi as $isi ) {
				Database\perbarui( 'pengajuan_isi', array( 'jumlah_disetujui' => $diberikan[ (int) $isi->id ] ?? 0 ), array( 'id' => $isi->id ) );
			}
			Database\catat( 'setujui', 'pengajuan', $id, array( 'unit_id' => $unit_id ) );
		}
	);
	Email\pengajuan_diputuskan( $id );
}

function tolak( int $id, string $alasan ): void {
	$alasan = Teks\wajib( $alasan, __( 'Alasan', 'pikat-pinjam-alat' ), 500 );
	Database\transaksi(
		static function () use ( $id, $alasan ): void {
			putuskan( Database\kunci_baris( 'pengajuan', $id, pesan_tidak_ditemukan() ), 'ditolak', array( 'alasan' => $alasan ) );
			Database\catat( 'tolak', 'pengajuan', $id );
		}
	);
	Email\pengajuan_diputuskan( $id );
}

/**
 * Satu-satunya jalan keluar untuk unit yang disiapkan. Tersimpan semua atau tidak sama sekali (J-11).
 *
 * @param array<int, array<int, int>> $dibawa  ID pinjaman => ( ID kelengkapan unit => jumlah ).
 * @param string                      $tenggat Selalu diisi, jadi tenggat yang sudah lewat pasti diganti (J-10).
 */
function serahkan( int $id, array $dibawa, string $tenggat ): void {
	if ( ! $dibawa ) {
		throw new Gagal( __( 'Pilih unit yang diambil, minimal satu.', 'pikat-pinjam-alat' ) );
	}
	$tenggat = Pinjaman\tenggat_sah( $tenggat );
	Pinjaman\urus_banyak(
		array_keys( $dibawa ),
		'disiapkan',
		static function ( object $pinjaman ) use ( $id, $dibawa, $tenggat ): void {
			if ( (int) $pinjaman->pengajuan_id !== $id ) {
				/* translators: %s: nomor unit. */
				throw new Gagal( sprintf( __( '%s tidak termasuk pengajuan ini.', 'pikat-pinjam-alat' ), $pinjaman->nomor ) );
			}
			$barang = Pinjaman\barang_dibawa( Unit\kelengkapan( (int) $pinjaman->unit_id ), $dibawa[ (int) $pinjaman->id ] );
			Pinjaman\pindah_status(
				$pinjaman,
				'dipinjam',
				array(
					'tenggat'         => $tenggat,
					'diserahkan_pada' => Waktu\sekarang(),
					'diserahkan_oleh' => get_current_user_id(),
				) + Pemeriksa\tandai_pendek( $tenggat )
			);
			Pinjaman\catat_dibawa( (int) $pinjaman->id, (int) $pinjaman->unit_id, $barang );
			tambah_diserahkan( (int) $pinjaman->pengajuan_isi_id, 1 );
		}
	);
}

/** Dihitung oleh database, supaya dua petugas yang menyerahkan bersamaan tidak saling menimpa angkanya. */
function tambah_diserahkan( int $isi_id, int $jumlah ): void {
	global $wpdb;
	Database\tulis( static fn() => $wpdb->query( $wpdb->prepare( 'UPDATE %i SET jumlah_diserahkan = jumlah_diserahkan + %d WHERE id = %d', Database\tabel( 'pengajuan_isi' ), $jumlah, $isi_id ) ) );
}

/** Semua unit pengajuan ini yang belum diambil (J-10). */
function lepas( int $id, string $alasan ): void {
	$siap = array_filter( pinjaman( $id ), static fn( $p ) => 'disiapkan' === $p->status );
	if ( ! $siap ) {
		throw new Gagal( __( 'Tidak ada unit yang masih disiapkan di pengajuan ini.', 'pikat-pinjam-alat' ) );
	}
	Pinjaman\batalkan_banyak( array_map( 'intval', array_column( $siap, 'id' ) ), 'disiapkan', $alasan );
}

/** Beserta isi dan nama peminjamnya. */
function ambil( int $id ): ?object {
	global $wpdb;
	return dengan_isi( $wpdb->get_results( $wpdb->prepare( PILIH . 'WHERE a.id = %d', Database\tabel( 'pengajuan' ), Database\tabel( 'peminjam' ), $id ) ) )[0] ?? null;
}

/** Semua yang menunggu keputusan, terlama lebih dulu. */
function menunggu(): array {
	global $wpdb;
	return dengan_isi( $wpdb->get_results( $wpdb->prepare( PILIH . "WHERE a.status = 'menunggu' ORDER BY a.dibuat_pada, a.id", Database\tabel( 'pengajuan' ), Database\tabel( 'peminjam' ) ) ) );
}

/** @param object[] $daftar Hasil menunggu(). */
function cari( array $daftar, string $kata ): array {
	return '' === $kata ? $daftar : array_filter( $daftar, static fn( $p ) => false !== mb_stripos( $p->peminjam_nama . "\n" . ringkas_isi( $p->isi ), $kata ) );
}

/** Unit yang diberikan untuk pengajuan ini, termasuk yang sudah dilepas atau selesai. */
function pinjaman( int $id ): array {
	global $wpdb;
	return $wpdb->get_results(
		$wpdb->prepare(
			'SELECT p.*, u.nomor, u.nama AS nama_unit
			FROM %i p JOIN %i i ON i.id = p.pengajuan_isi_id JOIN %i u ON u.id = p.unit_id
			WHERE i.pengajuan_id = %d ORDER BY i.id, p.id',
			Database\tabel( 'pinjaman' ),
			Database\tabel( 'pengajuan_isi' ),
			Database\tabel( 'unit' ),
			$id
		)
	);
}

/**
 * Yang disetujui dihitung dari pinjamannya (J-12), supaya tidak mungkin berbeda dari keadaan unitnya.
 *
 * @param object[]|null $pinjaman Hasil pinjaman(), kalau sudah diambil.
 */
function hitung_status( object $pengajuan, ?array $pinjaman = null ): string {
	if ( 'disetujui' !== $pengajuan->status ) {
		return $pengajuan->status;
	}
	$status = array_column( $pinjaman ?? pinjaman( (int) $pengajuan->id ), 'status' );
	if ( in_array( 'disiapkan', $status, true ) ) {
		return 'siap';
	}
	if ( array_diff( $status, Peminjam\SUDAH_BERAKHIR ) ) {
		return 'berjalan';
	}
	return in_array( 'selesai', $status, true ) ? 'selesai' : 'tidak_diambil';
}

function nama_status( string $kode ): string {
	return array(
		'menunggu'      => __( 'Menunggu persetujuan', 'pikat-pinjam-alat' ),
		'siap'          => __( 'Siap diambil', 'pikat-pinjam-alat' ),
		'berjalan'      => __( 'Sedang dipinjam', 'pikat-pinjam-alat' ),
		'selesai'       => __( 'Selesai', 'pikat-pinjam-alat' ),
		'tidak_diambil' => __( 'Tidak jadi dipinjam', 'pikat-pinjam-alat' ),
		'ditolak'       => __( 'Ditolak', 'pikat-pinjam-alat' ),
		'dibatalkan'    => __( 'Dibatalkan peminjam', 'pikat-pinjam-alat' ),
	)[ $kode ] ?? $kode;
}

/** Milik satu orang, yang terbaru di atas, beserta isinya. */
function milik( int $peminjam_id ): array {
	global $wpdb;
	return dengan_isi(
		$wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE peminjam_id = %d ORDER BY id DESC', Database\tabel( 'pengajuan' ), $peminjam_id ) )
	);
}

/** Isinya diambil dengan satu kueri untuk semua pengajuan. */
function dengan_isi( array $daftar ): array {
	global $wpdb;
	if ( ! $daftar ) {
		return array();
	}
	$id    = array_map( 'intval', array_column( $daftar, 'id' ) );
	$tanda = implode( ', ', array_fill( 0, count( $id ), '%d' ) );
	$isi   = array();
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $tanda hanya berisi %d.
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE pengajuan_id IN ( {$tanda} ) ORDER BY id", Database\tabel( 'pengajuan_isi' ), ...$id ) ) as $baris ) {
		$isi[ (int) $baris->pengajuan_id ][] = $baris;
	}
	foreach ( $daftar as $pengajuan ) {
		$pengajuan->isi = $isi[ (int) $pengajuan->id ] ?? array();
	}
	return $daftar;
}

/** @param int $peminjam_id 0 untuk semua orang. */
function jumlah_menunggu( int $peminjam_id = 0 ): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'menunggu' AND ( 0 = %d OR peminjam_id = %d )", Database\tabel( 'pengajuan' ), $peminjam_id, $peminjam_id ) );
}

/** Misalnya "2 Router, 1 Laptop". */
function ringkas_isi( array $isi, string $kolom = 'jumlah_diminta' ): string {
	return implode( ', ', array_map( static fn( $b ) => $b->$kolom . ' ' . $b->nama_jenis, $isi ) );
}

function pesan_tidak_ditemukan(): string {
	return __( 'Pengajuan tidak ditemukan.', 'pikat-pinjam-alat' );
}
