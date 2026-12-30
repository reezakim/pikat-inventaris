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
use Pikat\Stok;
use Pikat\Teks;
use Pikat\Unit;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

/** Hanya untuk alat, dan untuk semua golongan (J-5, S-7). */
const UNIT_SEKALIGUS = 20;

/** Sepanjang kolom alasan_ditutup. */
const MAKS_ALASAN_LEPAS = 255;

/** Pinjaman yang masih memakai jatah peminjamnya (J-5). Yang sudah diterima tidak lagi dipegang. */
const MASIH_DIPEGANG = array( 'disiapkan', 'dipinjam', 'hilang' );

const PILIH = 'SELECT a.*, orang.nama AS peminjam_nama, orang.kelompok AS peminjam_kelompok
	FROM %i a LEFT JOIN %i orang ON orang.id = a.peminjam_id ';

/**
 * @param int   $peminjam_id Selalu dari akun yang login, tidak pernah dari form.
 * @param array $isian       jumlah (ID jenis => jumlah), keperluan, tenggat. Tenggatnya hanya
 *                           dibaca kalau ada alat, karena habis pakai tidak ditagih (S-5).
 * @return int ID pengajuan.
 */
function ajukan( int $peminjam_id, array $isian ): int {
	$jumlah = array_filter( $isian['jumlah'], static fn( int $n ) => $n > 0 );
	if ( ! $jumlah ) {
		Gagal::lempar( __( 'Pilih barangnya dulu, minimal satu.', 'pikat-inventaris' ) );
	}
	array_walk( $jumlah, static fn( int $n ) => Stok\pastikan_jumlah( $n ) );
	// Urut ID, supaya dua pengajuan yang mengunci jenis yang sama tidak saling menunggu tanpa akhir.
	ksort( $jumlah );
	$keperluan = Teks\wajib( $isian['keperluan'], __( 'Keperluan', 'pikat-inventaris' ), 255 );

	$id = Database\transaksi(
		static function () use ( $peminjam_id, $jumlah, $keperluan, $isian ): int {
			// Dikunci dulu baru dihitung, supaya dua pengajuan bersamaan tidak sama-sama lolos batas (J-5).
			$orang = Peminjam\kunci_aktif( $peminjam_id );
			Penahanan\pastikan_bebas( $orang );
			$dipegang = dipegang( $peminjam_id );
			$semua    = jenis_diminta( array_keys( $jumlah ), $orang->golongan );
			$alat     = array_filter( $jumlah, static fn( int $jenis_id ) => ! Jenis\habis_pakai( $semua[ $jenis_id ] ), ARRAY_FILTER_USE_KEY );
			if ( array_sum( $alat ) > UNIT_SEKALIGUS ) {
				/* translators: %d: jumlah unit terbanyak. */
				Gagal::lempar( sprintf( __( 'Satu pengajuan paling banyak %d unit.', 'pikat-inventaris' ), UNIT_SEKALIGUS ) );
			}
			$id = Database\sisip(
				'pengajuan',
				array(
					'peminjam_id'     => $peminjam_id,
					'keperluan'       => $keperluan,
					'tenggat_diminta' => $alat ? Pinjaman\tenggat_sah( $isian['tenggat'] ) : null,
					'dibuat_pada'     => Waktu\sekarang(),
				)
			);
			foreach ( $jumlah as $jenis_id => $diminta ) {
				$jenis = $semua[ $jenis_id ];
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
						// Disalin seperti namanya. Terisi berarti barang habis pakai.
						'satuan'         => Jenis\habis_pakai( $jenis ) ? $jenis->satuan : null,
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

/**
 * Barisnya dikunci, supaya cara catatnya tidak bisa diganti tepat saat pengajuannya disimpan (S-13).
 *
 * @param int[] $id Sudah urut.
 * @return array<int, object>
 */
function jenis_diminta( array $id, string $golongan ): array {
	// Yang tidak ada dan yang ditutup dijawab sama, supaya daftar barang tertutup tidak bocor.
	$pesan = __( 'Ada barang yang tidak bisa diajukan. Pilih lagi dari daftar Barang.', 'pikat-inventaris' );
	$semua = array();
	foreach ( $id as $satu ) {
		$semua[ $satu ] = Database\kunci_baris( 'jenis', $satu, $pesan );
		if ( ! Jenis\boleh_diajukan( $semua[ $satu ], $golongan ) ) {
			Gagal::lempar( $pesan );
		}
	}
	return $semua;
}

function periksa_batas( object $jenis, int $diminta, int $dipegang ): void {
	$batas = Jenis\batas_orang( $jenis );
	if ( null === $batas || $diminta + $dipegang <= $batas ) {
		return;
	}
	$tulis = static fn( int $n ) => Teks\jumlah( $n, $jenis->satuan );
	if ( 0 === $dipegang ) {
		/* translators: 1: nama jenis, 2: jumlah. */
		Gagal::lempar( sprintf( __( '%1$s paling banyak %2$s per orang.', 'pikat-inventaris' ), $jenis->nama, $tulis( $batas ) ) );
	}
	$sisa = max( 0, $batas - $dipegang );
	Gagal::lempar(
		$sisa
			/* translators: 1: nama jenis, 2: batas, 3: jumlah yang dipegang, 4: sisa. */
			? sprintf( __( '%1$s paling banyak %2$s per orang. Kamu sudah mengajukan atau membawa %3$s, jadi paling banyak %4$s lagi.', 'pikat-inventaris' ), $jenis->nama, $tulis( $batas ), $tulis( $dipegang ), $tulis( $sisa ) )
			/* translators: 1: nama jenis, 2: batas, 3: jumlah yang dipegang. */
			: sprintf( __( '%1$s paling banyak %2$s per orang, dan kamu sudah mengajukan atau membawa %3$s.', 'pikat-inventaris' ), $jenis->nama, $tulis( $batas ), $tulis( $dipegang ) )
	);
}

/**
 * Habis pakai dihitung sampai diambil. Yang sudah dipakai tidak lagi dipegang (S-7).
 *
 * @return array<int, int> ID jenis => jumlah yang sedang diminta atau dipegang orang ini.
 */
function dipegang( int $peminjam_id ): array {
	global $wpdb;
	$status = implode( ', ', array_fill( 0, count( MASIH_DIPEGANG ), '%s' ) );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $status hanya berisi %s, sebanyak MASIH_DIPEGANG.
	$baris  = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT jenis_id, SUM( jumlah ) AS jumlah FROM (
				SELECT i.jenis_id, i.jumlah_diminta AS jumlah FROM %i i JOIN %i a ON a.id = i.pengajuan_id
					WHERE a.peminjam_id = %d AND a.status = 'menunggu'
				UNION ALL
				SELECT i.jenis_id, i.jumlah_disetujui FROM %i i JOIN %i a ON a.id = i.pengajuan_id
					WHERE a.peminjam_id = %d AND a.status = 'disetujui' AND i.satuan IS NOT NULL AND i.ditutup_pada IS NULL
				UNION ALL
				SELECT u.jenis_id, 1 FROM %i p JOIN %i u ON u.id = p.unit_id
					WHERE p.peminjam_id = %d AND p.status IN ( {$status} )
			) semua GROUP BY jenis_id",
			Database\tabel( 'pengajuan_isi' ),
			Database\tabel( 'pengajuan' ),
			$peminjam_id,
			Database\tabel( 'pengajuan_isi' ),
			Database\tabel( 'pengajuan' ),
			$peminjam_id,
			Database\tabel( 'pinjaman' ),
			Database\tabel( 'unit' ),
			$peminjam_id,
			...MASIH_DIPEGANG
		)
	);
	// phpcs:enable
	return array_map( 'intval', array_column( $baris, 'jumlah', 'jenis_id' ) );
}

/** Selama belum diputuskan (J-6). */
function batalkan( int $id, int $peminjam_id ): void {
	Database\transaksi(
		static function () use ( $id, $peminjam_id ): void {
			$pengajuan = Database\kunci_baris( 'pengajuan', $id, pesan_tidak_ditemukan() );
			// Jawabannya sama dengan ID yang tidak ada, supaya keberadaan pengajuan orang lain tidak bocor (J-3).
			if ( (int) $pengajuan->peminjam_id !== $peminjam_id ) {
				Gagal::lempar( pesan_tidak_ditemukan() );
			}
			putuskan( $pengajuan, 'dibatalkan' );
			Database\catat( 'batalkan', 'pengajuan', $id );
		}
	);
}

/** Dipanggil di dalam transaksi, setelah barisnya dikunci. */
function putuskan( object $pengajuan, string $ke, array $data = array() ): void {
	if ( 'menunggu' !== $pengajuan->status ) {
		Gagal::lempar( __( 'Pengajuan ini sudah diputuskan atau dibatalkan. Lihat keadaan terbarunya di bawah.', 'pikat-inventaris' ) );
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
 * Menyetujui belum berarti menyerahkan. Unitnya disiapkan dan terkunci untuk orang ini (J-9),
 * dan barang habis pakainya dijanjikan tanpa mengurangi saldo (S-8).
 *
 * @param int[]           $unit_id Unit yang diberikan, untuk semua jenis sekaligus. Boleh kurang dari yang diminta (J-7).
 * @param string          $tenggat Isian datetime-local. Hanya dibaca kalau ada unit yang diberikan.
 * @param array<int, int> $jumlah  ID isi pengajuan => jumlah habis pakai. Yang tidak disebut dianggap 0.
 */
function setujui( int $id, array $unit_id, string $tenggat, array $jumlah = array() ): void {
	$unit_id = array_unique( $unit_id );
	array_walk( $jumlah, static fn( int $n ) => Stok\pastikan_jumlah( $n, '', 0 ) );
	if ( ! $unit_id && ! array_filter( $jumlah ) ) {
		Gagal::lempar( __( 'Berikan minimal satu barang. Kalau tidak ada yang bisa diberikan, pakai Tolak dan tulis alasannya.', 'pikat-inventaris' ) );
	}
	sort( $unit_id );
	$tenggat = $unit_id ? Pinjaman\tenggat_sah( $tenggat ) : null;
	// Isi pengajuan tidak berubah setelah dikirim, jadi aman dibaca sebelum transaksi.
	$awal = ambil( $id );
	if ( ! $awal ) {
		Gagal::lempar( pesan_tidak_ditemukan() );
	}
	$habis = array_filter( array_column( $awal->isi, null, 'id' ), __NAMESPACE__ . '\\habis_pakai' );
	if ( array_diff_key( $jumlah, $habis ) ) {
		Gagal::lempar( pesan_bukan_isi() );
	}

	Database\transaksi(
		static function () use ( $awal, $id, $unit_id, $tenggat, $jumlah, $habis ): void {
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
					Gagal::lempar( sprintf( __( '%s tidak termasuk barang yang diajukan.', 'pikat-inventaris' ), $unit->nomor ) );
				}
				pastikan_masih_boleh( $jenis[ (int) $unit->jenis_id ], $orang->golongan );
				Pinjaman\pastikan_tersedia( $unit );
				$diberikan[ (int) $isi->id ] = ( $diberikan[ (int) $isi->id ] ?? 0 ) + 1;
				if ( $diberikan[ (int) $isi->id ] > (int) $isi->jumlah_diminta ) {
					/* translators: 1: nama jenis, 2: jumlah. */
					Gagal::lempar( sprintf( __( '%1$s hanya diminta %2$d. Lepas centang yang lebih.', 'pikat-inventaris' ), $isi->nama_jenis, $isi->jumlah_diminta ) );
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
			$diminta = array_filter( $jumlah );
			foreach ( array_keys( $diminta ) as $isi_id ) {
				pastikan_masih_boleh( $jenis[ (int) $habis[ $isi_id ]->jenis_id ], $orang->golongan );
			}
			periksa_janji( $diminta, $habis );
			foreach ( $awal->isi as $isi ) {
				$banyak = $diberikan[ (int) $isi->id ] ?? $jumlah[ (int) $isi->id ] ?? 0;
				// Habis pakai yang tidak diberikan tidak menunggu apa pun lagi.
				$tutup  = habis_pakai( $isi ) && ! $banyak ? array( 'ditutup_pada' => Waktu\sekarang() ) : array();
				Database\perbarui( 'pengajuan_isi', array( 'jumlah_disetujui' => $banyak ) + $tutup, array( 'id' => $isi->id ) );
			}
			Database\catat( 'setujui', 'pengajuan', $id, array( 'unit_id' => $unit_id ) + ( $diminta ? array( 'jumlah' => $diminta ) : array() ) );
		}
	);
	Email\pengajuan_diputuskan( $id );
}

function pastikan_masih_boleh( object $jenis, string $golongan ): void {
	if ( ! Jenis\boleh_diajukan( $jenis, $golongan ) ) {
		/* translators: %s: nama jenis. */
		Gagal::lempar( sprintf( __( '%s tidak lagi boleh diajukan peminjam ini. Jangan berikan barangnya, atau tolak pengajuannya.', 'pikat-inventaris' ), $jenis->nama ) );
	}
}

/**
 * Dipanggil setelah semua jenisnya terkunci, supaya dua petugas tidak menjanjikan sisa yang sama (S-8).
 *
 * @param array<int, int>    $jumlah ID isi => jumlah yang akan disetujui.
 * @param array<int, object> $habis  ID isi => barisnya.
 */
function periksa_janji( array $jumlah, array $habis ): void {
	if ( ! $jumlah ) {
		return;
	}
	// Sekali ambil untuk semua jenis. Kalau satu per satu, urutan kuncinya bisa berselang-seling dengan serahkan().
	$stok = Stok\hitungan( array_map( static fn( int $isi_id ) => (int) $habis[ $isi_id ]->jenis_id, array_keys( $jumlah ) ), true );
	foreach ( $jumlah as $isi_id => $banyak ) {
		$isi      = $habis[ $isi_id ];
		$tersedia = $stok[ (int) $isi->jenis_id ]['tersedia'];
		if ( $banyak > (int) $isi->jumlah_diminta ) {
			/* translators: 1: nama jenis, 2: jumlah beserta satuannya. */
			Gagal::lempar( sprintf( __( '%1$s hanya diminta %2$s.', 'pikat-inventaris' ), $isi->nama_jenis, Teks\jumlah( (int) $isi->jumlah_diminta, $isi->satuan ) ) );
		}
		if ( $banyak > $tersedia ) {
			/* translators: 1: nama jenis, 2: jumlah beserta satuannya. */
			Gagal::lempar( sprintf( __( '%1$s yang tersedia %2$s, karena sisanya sudah keluar atau dijanjikan ke orang lain. Kurangi jumlahnya.', 'pikat-inventaris' ), $isi->nama_jenis, Teks\jumlah( $tersedia, $isi->satuan ) ) );
		}
	}
}

function tolak( int $id, string $alasan ): void {
	$alasan = Teks\wajib( $alasan, __( 'Alasan', 'pikat-inventaris' ), 500 );
	Database\transaksi(
		static function () use ( $id, $alasan ): void {
			putuskan( Database\kunci_baris( 'pengajuan', $id, pesan_tidak_ditemukan() ), 'ditolak', array( 'alasan' => $alasan ) );
			Database\catat( 'tolak', 'pengajuan', $id );
		}
	);
	Email\pengajuan_diputuskan( $id );
}

/**
 * Satu-satunya jalan keluar untuk yang sudah disiapkan. Alat dan barang habis pakainya
 * tersimpan semua atau tidak sama sekali (J-11).
 *
 * @param array<int, array<int, int>> $dibawa  ID pinjaman => ( ID kelengkapan unit => jumlah ).
 * @param string                      $tenggat Selalu diisi kalau ada alat, jadi tenggat yang sudah lewat pasti diganti (J-10).
 * @param array<int, array<int, int>> $diambil ID isi pengajuan => ( ID stok => jumlah ). Yang semua
 *                                             tempatnya 0 berarti belum diambil dan tetap menunggu.
 */
function serahkan( int $id, array $dibawa, string $tenggat, array $diambil = array() ): void {
	foreach ( $diambil as $isi_id => $per_stok ) {
		array_walk( $per_stok, static fn( int $n ) => Stok\pastikan_jumlah( $n, '', 0 ) );
		$diambil[ $isi_id ] = array_filter( $per_stok );
	}
	$diambil = array_filter( $diambil );
	if ( ! $dibawa && ! $diambil ) {
		Gagal::lempar( __( 'Pilih unit atau isi jumlah yang diambil, minimal satu.', 'pikat-inventaris' ) );
	}
	$tenggat = $dibawa ? Pinjaman\tenggat_sah( $tenggat ) : null;
	$awal    = Pinjaman\baca_awal( array_keys( $dibawa ) );
	Database\transaksi(
		static function () use ( $id, $dibawa, $tenggat, $awal, $diambil ): void {
			// Paling awal, supaya dua petugas tidak menyerahkan barang yang sama dua kali.
			$pengajuan = Database\kunci_baris( 'pengajuan', $id, pesan_tidak_ditemukan() );
			Pinjaman\urus_terkunci( $awal, 'disiapkan', static fn( object $pinjaman ) => serahkan_unit( $id, $pinjaman, $dibawa[ (int) $pinjaman->id ], $tenggat ) );
			serahkan_stok( $pengajuan, $diambil );
		}
	);
}

/** Dipanggil di dalam transaksi, setelah pinjamannya terkunci. */
function serahkan_unit( int $id, object $pinjaman, array $dibawa, string $tenggat ): void {
	if ( (int) $pinjaman->pengajuan_id !== $id ) {
		/* translators: %s: nomor unit. */
		Gagal::lempar( sprintf( __( '%s tidak termasuk pengajuan ini.', 'pikat-inventaris' ), $pinjaman->nomor ) );
	}
	$barang = Pinjaman\barang_dibawa( Unit\kelengkapan( (int) $pinjaman->unit_id ), $dibawa );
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

/**
 * Satu kali untuk tiap barang (S-9). Yang kurang dari disetujui, sisanya tidak lagi dijanjikan.
 *
 * @param array<int, array<int, int>> $diambil Lihat serahkan().
 */
function serahkan_stok( object $pengajuan, array $diambil ): void {
	if ( ! $diambil ) {
		return;
	}
	$semua  = kunci_isi( (int) $pengajuan->id );
	$keluar = array();
	foreach ( $diambil as $isi_id => $per_stok ) {
		$isi = $semua[ $isi_id ] ?? null;
		if ( ! $isi || ! habis_pakai( $isi ) ) {
			Gagal::lempar( pesan_bukan_isi() );
		}
		if ( ! belum_diambil( $isi ) ) {
			/* translators: %s: nama barang. */
			Gagal::lempar( sprintf( __( '%s sudah diserahkan atau dilepas, mungkin oleh petugas lain. Lihat keadaan terbarunya di bawah.', 'pikat-inventaris' ), $isi->nama_jenis ), Gagal::MUAT_ULANG );
		}
		if ( array_sum( $per_stok ) > (int) $isi->jumlah_disetujui ) {
			/* translators: 1: nama barang, 2: jumlah beserta satuannya. */
			Gagal::lempar( sprintf( __( '%1$s hanya disetujui %2$s. Kurangi jumlahnya.', 'pikat-inventaris' ), $isi->nama_jenis, Teks\jumlah( (int) $isi->jumlah_disetujui, $isi->satuan ) ) );
		}
		foreach ( $per_stok as $stok_id => $banyak ) {
			if ( (int) ( Stok\ambil( $stok_id )->jenis_id ?? 0 ) !== (int) $isi->jenis_id ) {
				Gagal::lempar( Stok\pesan_tidak_ada() );
			}
			$keluar[ $stok_id ] = array( $isi, $banyak );
		}
	}
	// Selalu dari ID stok terkecil, dari barang mana pun asalnya.
	ksort( $keluar );
	foreach ( $keluar as $stok_id => list( $isi, $banyak ) ) {
		try {
			Stok\ubah_saldo( $stok_id, 'keluar', -$banyak, $pengajuan->keperluan, array( 'peminjam_id' => $pengajuan->peminjam_id, 'pengajuan_isi_id' => $isi->id ) );
		} catch ( Gagal $e ) {
			Gagal::lempar( $isi->nama_jenis . ': ' . $e->getMessage(), $e->getCode() );
		}
	}
	foreach ( $diambil as $isi_id => $per_stok ) {
		Database\perbarui( 'pengajuan_isi', array( 'jumlah_diserahkan' => array_sum( $per_stok ), 'ditutup_pada' => Waktu\sekarang() ), array( 'id' => $isi_id ) );
	}
}

/** @return array<int, object> ID isi => barisnya yang terbaru, bukan dari potret awal transaksi. */
function kunci_isi( int $id ): array {
	global $wpdb;
	return array_column( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE pengajuan_id = %d ORDER BY id FOR UPDATE', Database\tabel( 'pengajuan_isi' ), $id ) ), null, 'id' );
}

/** Dihitung oleh database, supaya dua petugas yang menyerahkan bersamaan tidak saling menimpa angkanya. */
function tambah_diserahkan( int $isi_id, int $jumlah ): void {
	global $wpdb;
	Database\tulis( static fn() => $wpdb->query( $wpdb->prepare( 'UPDATE %i SET jumlah_diserahkan = jumlah_diserahkan + %d WHERE id = %d', Database\tabel( 'pengajuan_isi' ), $jumlah, $isi_id ) ) );
}

/** Semua yang disiapkan untuk pengajuan ini dan belum diambil, unit maupun habis pakai (J-10). */
function lepas( int $id, string $alasan ): void {
	$alasan = Teks\wajib( $alasan, __( 'Alasan', 'pikat-inventaris' ), MAKS_ALASAN_LEPAS );
	$siap   = array_filter( pinjaman( $id ), static fn( $p ) => 'disiapkan' === $p->status );
	$awal   = Pinjaman\baca_awal( array_map( 'intval', array_column( $siap, 'id' ) ) );
	Database\transaksi(
		static function () use ( $id, $awal, $alasan ): void {
			Database\kunci_baris( 'pengajuan', $id, pesan_tidak_ditemukan() );
			Pinjaman\urus_terkunci( $awal, 'disiapkan', static fn( object $pinjaman ) => Pinjaman\tulis_batal( $pinjaman, $alasan ) );
			$habis = array_filter( kunci_isi( $id ), __NAMESPACE__ . '\\belum_diambil' );
			if ( ! $awal && ! $habis ) {
				Gagal::lempar( __( 'Tidak ada unit atau barang yang masih disiapkan di pengajuan ini.', 'pikat-inventaris' ) );
			}
			foreach ( $habis as $isi ) {
				Database\perbarui( 'pengajuan_isi', array( 'ditutup_pada' => Waktu\sekarang(), 'alasan_ditutup' => $alasan ), array( 'id' => $isi->id ) );
			}
			if ( $habis ) {
				Database\catat( 'lepas', 'pengajuan', $id, array( 'isi_id' => array_keys( $habis ) ) );
			}
		}
	);
}

/** Satuan di isi pengajuan hanya terisi untuk barang habis pakai. */
function habis_pakai( object $isi ): bool {
	return null !== $isi->satuan;
}

/** Habis pakai yang sudah dijanjikan dan masih menunggu orangnya. */
function belum_diambil( object $isi ): bool {
	return habis_pakai( $isi ) && null === $isi->ditutup_pada && (int) $isi->jumlah_disetujui > 0;
}

/** Isi yang belum diambil orang ini. */
function habis_pakai_siap( int $peminjam_id ): array {
	return array_filter( array_merge( array(), ...array_column( milik( $peminjam_id ), 'isi' ) ), __NAMESPACE__ . '\\belum_diambil' );
}

/** Beserta isi dan nama peminjamnya. */
function ambil( int $id ): ?object {
	global $wpdb;
	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- PILIH teks tetap dari berkas ini, isiannya lewat placeholder.
	return dengan_isi( $wpdb->get_results( $wpdb->prepare( PILIH . 'WHERE a.id = %d', Database\tabel( 'pengajuan' ), Database\tabel( 'peminjam' ), $id ) ) )[0] ?? null;
}

/** Semua yang menunggu keputusan, terlama lebih dulu. */
function menunggu(): array {
	global $wpdb;
	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- PILIH teks tetap dari berkas ini, dan placeholdernya ada di sana.
	return dengan_isi( $wpdb->get_results( $wpdb->prepare( PILIH . "WHERE a.status = 'menunggu' ORDER BY a.dibuat_pada, a.id", Database\tabel( 'pengajuan' ), Database\tabel( 'peminjam' ) ) ) );
}

/** Pengajuan yang masih punya habis pakai untuk diambil, yang diputuskan lebih dulu di atas. */
function menunggu_diambil(): array {
	global $wpdb;
	return dengan_isi(
		$wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- dua placeholder lagi ada di PILIH.
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- PILIH teks tetap dari berkas ini, isiannya lewat placeholder.
				PILIH . "WHERE a.status = 'disetujui' AND EXISTS (
					SELECT 1 FROM %i i WHERE i.pengajuan_id = a.id AND i.satuan IS NOT NULL AND i.ditutup_pada IS NULL AND i.jumlah_disetujui > 0
				) ORDER BY a.diputus_pada, a.id",
				Database\tabel( 'pengajuan' ),
				Database\tabel( 'peminjam' ),
				Database\tabel( 'pengajuan_isi' )
			)
		)
	);
}

/** @param object[] $daftar Hasil menunggu() atau menunggu_diambil(). */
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
 * Yang disetujui dihitung dari pinjaman dan isinya (J-12), supaya tidak mungkin berbeda dari
 * keadaan barangnya. Yang isinya hanya habis pakai tidak punya pinjaman.
 *
 * @param object[]|null $pinjaman Hasil pinjaman(), kalau sudah diambil.
 */
function hitung_status( object $pengajuan, ?array $pinjaman = null ): string {
	if ( 'disetujui' !== $pengajuan->status ) {
		return $pengajuan->status;
	}
	$status = array_column( $pinjaman ?? pinjaman( (int) $pengajuan->id ), 'status' );
	if ( in_array( 'disiapkan', $status, true ) || array_filter( $pengajuan->isi, __NAMESPACE__ . '\\belum_diambil' ) ) {
		return 'siap';
	}
	if ( array_diff( $status, Peminjam\SUDAH_BERAKHIR ) ) {
		return 'berjalan';
	}
	$diterima = array_filter( $pengajuan->isi, static fn( $b ) => habis_pakai( $b ) && (int) $b->jumlah_diserahkan > 0 );
	return $diterima || in_array( 'selesai', $status, true ) ? 'selesai' : 'tidak_diambil';
}

function nama_status( string $kode ): string {
	return array(
		'menunggu'      => __( 'Menunggu persetujuan', 'pikat-inventaris' ),
		'siap'          => __( 'Siap diambil', 'pikat-inventaris' ),
		'berjalan'      => __( 'Sedang dipinjam', 'pikat-inventaris' ),
		'selesai'       => __( 'Selesai', 'pikat-inventaris' ),
		'tidak_diambil' => __( 'Tidak jadi diambil', 'pikat-inventaris' ),
		'ditolak'       => __( 'Ditolak', 'pikat-inventaris' ),
		'dibatalkan'    => __( 'Dibatalkan peminjam', 'pikat-inventaris' ),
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
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $tanda hanya berisi %d, sebanyak $id.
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

/** Misalnya "2 Router, 20 meter Kabel UTP". */
function ringkas_isi( array $isi, string $kolom = 'jumlah_diminta' ): string {
	return implode( ', ', array_map( static fn( $b ) => Teks\jumlah( (int) $b->$kolom, $b->satuan, $b->nama_jenis ), $isi ) );
}

/** Misalnya "2 dari 3 Router" atau "15 dari 20 meter Kabel UTP". */
function kalimat_diberikan( object $isi ): string {
	/* translators: 1: jumlah disetujui, 2: jumlah diminta beserta nama barangnya. */
	return sprintf( __( '%1$s dari %2$s', 'pikat-inventaris' ), Teks\jumlah( (int) $isi->jumlah_disetujui ), Teks\jumlah( (int) $isi->jumlah_diminta, $isi->satuan, $isi->nama_jenis ) );
}

/** Satu jenis habis pakai dihitung satu barang, karena 20 meter kabel bukan 20 barang. */
function jumlah_barang( array $isi ): int {
	return array_sum( array_map( static fn( $b ) => habis_pakai( $b ) ? 1 : (int) $b->jumlah_diminta, $isi ) );
}

function pesan_bukan_isi(): string {
	return __( 'Ada barang yang tidak termasuk pengajuan ini. Muat ulang halamannya.', 'pikat-inventaris' );
}

function pesan_tidak_ditemukan(): string {
	return __( 'Pengajuan tidak ditemukan.', 'pikat-inventaris' );
}
