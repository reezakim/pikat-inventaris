<?php
/**
 * Menyerahkan alat dan mengurus pinjaman yang sedang berjalan.
 */

namespace Pikat\Pinjaman;

use Pikat\Database;
use Pikat\Gagal;
use Pikat\Pemeriksa;
use Pikat\Pengajuan;
use Pikat\Peminjam;
use Pikat\Status;
use Pikat\TambahWaktu;
use Pikat\Teks;
use Pikat\Unit;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

function ambil( int $id ): ?object {
	global $wpdb;
	return $wpdb->get_row(
		$wpdb->prepare(
			'SELECT p.*, u.nomor, u.nama AS nama_unit, u.tempat_asal_id, i.pengajuan_id
			FROM %i p JOIN %i u ON u.id = p.unit_id LEFT JOIN %i i ON i.id = p.pengajuan_isi_id
			WHERE p.id = %d',
			Database\tabel( 'pinjaman' ),
			Database\tabel( 'unit' ),
			Database\tabel( 'pengajuan_isi' ),
			$id
		)
	);
}

function kelengkapan( int $pinjaman_id ): array {
	global $wpdb;
	return $wpdb->get_results(
		$wpdb->prepare( 'SELECT * FROM %i WHERE pinjaman_id = %d ORDER BY id', Database\tabel( 'kelengkapan_pinjaman' ), $pinjaman_id )
	);
}

function riwayat( int $unit_id ): array {
	global $wpdb;
	return $wpdb->get_results(
		$wpdb->prepare( 'SELECT * FROM %i WHERE unit_id = %d ORDER BY id DESC', Database\tabel( 'pinjaman' ), $unit_id )
	);
}

/**
 * @param array $isian unit_id, keperluan, tenggat (isian datetime-local),
 *                     kelengkapan (ID => jumlah dibawa), dan orangnya: peminjam_id,
 *                     atau peminjam (lihat Peminjam\tambah()) dengan nama_dikonfirmasi.
 * @return int ID pinjaman.
 */
function serahkan( array $isian ): int {
	$unit_id = (int) $isian['unit_id'];
	$lama_id = (int) $isian['peminjam_id'];
	$baru    = peminjam_dari_isian( $lama_id, $isian['peminjam'], $isian['nama_dikonfirmasi'] );
	$data    = array(
		'keperluan' => Teks\opsional( $isian['keperluan'], __( 'Keperluan', 'pikat-pinjam-alat' ), 255 ),
		'tenggat'   => tenggat_sah( $isian['tenggat'] ),
	);

	return Database\transaksi(
		static function () use ( $unit_id, $lama_id, $baru, $data, $isian ): int {
			// Peminjam selalu lebih dulu dari unit, supaya dua petugas tidak saling menunggu tanpa akhir.
			$orang = $baru ? Peminjam\simpan_baru( $baru ) : Peminjam\kunci_aktif( $lama_id );
			// Dikunci dulu baru dicek. Petugas kedua menunggu, lalu melihat unitnya sudah dipinjam.
			Unit\kunci( $unit_id );
			$unit = Unit\ambil( $unit_id );
			pastikan_tersedia( $unit );
			$barang = barang_dibawa( Unit\kelengkapan( $unit_id ), $isian['kelengkapan'] );

			$id = Database\sisip(
				'pinjaman',
				$data + Pemeriksa\tandai_pendek( $data['tenggat'] ) + array(
					'unit_id'            => $unit_id,
					// Kunci unik: selama terisi, database menolak pinjaman kedua untuk unit ini (A-10).
					'kunci_unit_id'      => $unit_id,
					'peminjam_id'        => $orang->id,
					// Disalin, supaya riwayat tidak berubah saat data orangnya diubah (O-4).
					'peminjam_nama'      => $orang->nama,
					'peminjam_identitas' => $orang->identitas,
					'status'             => 'dipinjam',
					'diserahkan_pada'    => Waktu\sekarang(),
					'diserahkan_oleh'    => get_current_user_id(),
				),
				pesan_keduluan( $unit->nomor )
			);
			catat_dibawa( $id, $unit_id, $barang );
			return $id;
		}
	);
}

/**
 * Disalin, bukan dirujuk, supaya perubahan di unit tidak mengubah tanggungan peminjam (A-8, A-9).
 *
 * @param array $barang Hasil barang_dibawa().
 */
function catat_dibawa( int $id, int $unit_id, array $barang ): void {
	foreach ( $barang as $satu ) {
		Database\sisip( 'kelengkapan_pinjaman', array( 'pinjaman_id' => $id ) + $satu );
	}
	Database\catat( 'serahkan', 'pinjaman', $id, array( 'unit_id' => $unit_id ) );
}

/**
 * @return array|null Data peminjam baru yang siap disimpan, atau null kalau memilih yang sudah ada.
 */
function peminjam_dari_isian( int $lama_id, array $isian, string $nama_dikonfirmasi ): ?array {
	$ada_nama = '' !== trim( $isian['nama'] ?? '' );
	if ( $lama_id && $ada_nama ) {
		throw new Gagal( __( 'Peminjamnya terisi dua kali. Pilih yang sudah ada atau isi peminjam baru, salah satu saja.', 'pikat-pinjam-alat' ) );
	}
	if ( $lama_id ) {
		return null;
	}
	if ( ! $ada_nama ) {
		throw new Gagal( __( 'Nama peminjam wajib diisi. Pilih orangnya, atau isi peminjam baru.', 'pikat-pinjam-alat' ) );
	}
	$data = Peminjam\periksa_isian( $isian );
	Peminjam\pastikan_bukan_kembar( $data['nama'], $nama_dikonfirmasi );
	return $data;
}

/**
 * Untuk pinjaman dari sebelum ada data peminjam. Orangnya dipilih petugas, tidak
 * ditebak dari nama, dan nama yang tersalin tidak ikut berubah (O-5).
 */
function hubungkan( int $id, int $peminjam_id ): void {
	Database\transaksi(
		static function () use ( $id, $peminjam_id ): void {
			Peminjam\kunci_aktif( $peminjam_id );
			$pinjaman = Database\kunci_baris( 'pinjaman', $id, __( 'Pinjaman tidak ditemukan.', 'pikat-pinjam-alat' ) );
			if ( null !== $pinjaman->peminjam_id ) {
				throw new Gagal( __( 'Pinjaman ini sudah terhubung ke data peminjam.', 'pikat-pinjam-alat' ) );
			}
			Database\perbarui( 'pinjaman', array( 'peminjam_id' => $peminjam_id ), array( 'id' => $id ) );
			Database\catat( 'hubungkan_peminjam', 'pinjaman', $id, array( 'peminjam_id' => $peminjam_id ) );
		}
	);
}

function ubah_tenggat( int $id, string $isian ): void {
	$tenggat = tenggat_sah( $isian );
	urus(
		$id,
		'dipinjam',
		static function ( object $pinjaman ) use ( $tenggat ): void {
			Database\perbarui( 'pinjaman', array( 'tenggat' => $tenggat ) + Pemeriksa\tandai_pendek( $tenggat ), array( 'id' => $pinjaman->id ) );
			TambahWaktu\gugurkan( (int) $pinjaman->id );
			Database\catat(
				'ubah_tenggat',
				'pinjaman',
				(int) $pinjaman->id,
				array(
					'dari' => $pinjaman->tenggat,
					'ke'   => $tenggat,
				)
			);
		}
	);
}

/**
 * Selalu keputusan petugas, tidak pernah otomatis (A-25). Kuncinya tidak dilepas,
 * jadi database tetap menolak unit ini dipinjam sampai ditemukan dan diperiksa (A-27).
 */
function nyatakan_hilang( int $id, string $alasan ): void {
	$alasan = Teks\wajib( $alasan, __( 'Alasan', 'pikat-pinjam-alat' ), 500 );
	urus(
		$id,
		'dipinjam',
		static function ( object $pinjaman ) use ( $alasan ): void {
			pindah_status(
				$pinjaman,
				'hilang',
				array(
					'hilang_pada'   => Waktu\sekarang(),
					'hilang_oleh'   => get_current_user_id(),
					// Kolom sendiri, karena terima() menimpa catatan.
					'hilang_alasan' => $alasan,
				)
			);
			TambahWaktu\gugurkan( (int) $pinjaman->id );
			// Alasannya tidak ikut, karena bisa menyebut nama orang.
			Database\catat( 'nyatakan_hilang', 'pinjaman', (int) $pinjaman->id );
		}
	);
}

/** Untuk salah catat (A-12), atau unit disiapkan yang tidak diambil (J-10). Barisnya tetap ada sebagai riwayat. */
function batalkan( int $id, string $alasan ): void {
	batalkan_banyak( array( $id ), array( 'dipinjam', 'disiapkan' ), $alasan );
}

/** @param int[] $id */
function batalkan_banyak( array $id, string|array $status, string $alasan ): void {
	$alasan = Teks\wajib( $alasan, __( 'Alasan', 'pikat-pinjam-alat' ), 5000 );
	urus_banyak( $id, $status, static fn( object $pinjaman ) => tulis_batal( $pinjaman, $alasan ) );
}

/** Dipanggil di dalam transaksi, setelah pinjamannya terkunci. */
function tulis_batal( object $pinjaman, string $alasan ): void {
	pindah_status(
		$pinjaman,
		'dibatalkan',
		array(
			'kunci_unit_id' => null,
			'catatan'       => $alasan,
		)
	);
	if ( 'disiapkan' === $pinjaman->status ) {
		Database\catat( 'lepas', 'pinjaman', (int) $pinjaman->id );
		return;
	}
	TambahWaktu\gugurkan( (int) $pinjaman->id );
	if ( null !== $pinjaman->pengajuan_isi_id ) {
		Pengajuan\tambah_diserahkan( (int) $pinjaman->pengajuan_isi_id, -1 );
	}
	Database\catat( 'batalkan', 'pinjaman', (int) $pinjaman->id );
}

/**
 * Pembuka semua aksi pada pinjaman: kunci unitnya, kunci pinjamannya, lalu
 * pastikan statusnya masih seperti yang dilihat petugas.
 *
 * @param string|string[] $status Status asal yang diterima.
 * @param callable        $kerja  Menerima baris pinjaman terbaru.
 */
function urus( int $id, string|array $status, callable $kerja ): mixed {
	return urus_banyak( array( $id ), $status, $kerja )[ $id ];
}

/**
 * Sama seperti urus() untuk beberapa pinjaman, tersimpan semua atau tidak sama sekali (J-11).
 *
 * @param int[] $id
 * @return array<int, mixed> ID pinjaman => hasil $kerja.
 */
function urus_banyak( array $id, string|array $status, callable $kerja ): array {
	$awal = baca_awal( $id );
	return Database\transaksi( static fn(): array => urus_terkunci( $awal, $status, $kerja ) );
}

/**
 * Dipanggil sebelum transaksi, karena pembacaan pertama di dalamnya membekukan apa yang
 * terlihat, padahal di sana kita butuh data sesudah kuncinya didapat.
 *
 * @param int[] $id
 * @return array<int, object> Untuk urus_terkunci().
 */
function baca_awal( array $id ): array {
	$id = array_unique( $id );
	// Selalu dari ID terkecil, supaya dua petugas tidak saling menunggu tanpa akhir.
	sort( $id );
	$awal = array_combine( $id, array_map( __NAMESPACE__ . '\\ambil', $id ) );
	if ( in_array( null, $awal, true ) ) {
		throw new Gagal( __( 'Pinjaman tidak ditemukan.', 'pikat-pinjam-alat' ) );
	}
	return $awal;
}

/**
 * Isi urus_banyak() tanpa transaksinya. Transaksi tidak bisa bersarang, sedangkan alat dan
 * barang habis pakai harus tersimpan bersama.
 *
 * @param array<int, object> $awal Hasil baca_awal().
 */
function urus_terkunci( array $awal, string|array $status, callable $kerja ): array {
	$unit = array_map( 'intval', array_column( $awal, 'unit_id' ) );
	sort( $unit );
	array_walk( $unit, static fn( int $satu ) => Unit\kunci( $satu ) );
	// Semuanya dikunci dulu, baru ada yang dikerjakan.
	$terkunci = array();
	foreach ( $awal as $satu => $semula ) {
		$terkunci[ $satu ]               = Database\kunci_baris( 'pinjaman', $satu, __( 'Pinjaman tidak ditemukan.', 'pikat-pinjam-alat' ) );
		$terkunci[ $satu ]->nomor        = $semula->nomor;
		$terkunci[ $satu ]->pengajuan_id = $semula->pengajuan_id;
	}
	$hasil = array();
	foreach ( $terkunci as $satu => $pinjaman ) {
		try {
			if ( ! in_array( $pinjaman->status, (array) $status, true ) ) {
				throw new Gagal( pesan_sudah_diproses() );
			}
			$hasil[ $satu ] = $kerja( $pinjaman );
		} catch ( Gagal $e ) {
			// Kalau unitnya banyak, petugas perlu tahu yang mana.
			throw 1 === count( $terkunci ) ? $e : new Gagal( $pinjaman->nomor . ': ' . $e->getMessage(), $e->getCode() );
		}
	}
	return $hasil;
}

/** Menyebut status asalnya, supaya tombol yang tertekan dua kali tidak berefek dua kali. */
function pindah_status( object $pinjaman, string $ke, array $data = array() ): void {
	$berubah = Database\perbarui(
		'pinjaman',
		array( 'status' => $ke ) + $data,
		array(
			'id'     => $pinjaman->id,
			'status' => $pinjaman->status,
		)
	);
	if ( 0 === $berubah ) {
		throw new Gagal( pesan_sudah_diproses() );
	}
}

function tenggat_sah( string $isian ): string {
	$tenggat = Waktu\dari_form( $isian, __( 'Tenggat', 'pikat-pinjam-alat' ) );
	if ( $tenggat <= Waktu\sekarang() ) {
		throw new Gagal( __( 'Tenggat harus setelah waktu sekarang.', 'pikat-pinjam-alat' ) );
	}
	return $tenggat;
}

/** Hanya unit Tersedia yang boleh keluar (A-5). Pesannya menyebut langkah berikutnya. */
function pastikan_tersedia( object $unit ): void {
	$pesan = match ( Status\hitung( $unit ) ) {
		'tersedia'              => '',
		'dipinjam', 'terlambat' => pesan_keduluan( $unit->nomor ),
		/* translators: %s: nomor unit. */
		'disiapkan'             => sprintf( __( '%s sudah disiapkan untuk pengajuan lain. Pilih unit lain.', 'pikat-pinjam-alat' ), $unit->nomor ),
		/* translators: %s: nomor unit. */
		'hilang'                => sprintf( __( '%s tidak bisa diserahkan: unitnya dinyatakan hilang. Kalau sudah ketemu, terima dan periksa dulu.', 'pikat-pinjam-alat' ), $unit->nomor ),
		/* translators: %s: nomor unit. */
		'perlu_dicek'           => sprintf( __( '%s belum bisa diserahkan: pinjaman sebelumnya belum selesai diperiksa. Periksa dulu unitnya.', 'pikat-pinjam-alat' ), $unit->nomor ),
		/* translators: %s: nomor unit. */
		'rusak'                 => sprintf( __( '%s belum bisa diserahkan: kondisinya rusak. Pilih unit lain.', 'pikat-pinjam-alat' ), $unit->nomor ),
		/* translators: 1: nomor unit, 2: nama tempat. */
		'salah_tempat'          => sprintf( __( '%1$s belum bisa diserahkan: unitnya masih di %2$s, belum kembali ke tempat asal.', 'pikat-pinjam-alat' ), $unit->nomor, $unit->tempat_sekarang ),
		/* translators: %s: nomor unit. */
		'diarsipkan'            => sprintf( __( '%s tidak bisa diserahkan: unitnya sudah diarsipkan.', 'pikat-pinjam-alat' ), $unit->nomor ),
		/* translators: %s: nomor unit. */
		default                 => sprintf( __( '%s belum bisa diserahkan: status pinjamannya tidak dikenal. Hubungi admin situs.', 'pikat-pinjam-alat' ), $unit->nomor ),
	};
	if ( '' !== $pesan ) {
		throw new Gagal( $pesan );
	}
}

/**
 * Mencocokkan jumlah dari form dengan daftar unit yang terbaru.
 *
 * @param array $dibawa ID kelengkapan unit => jumlah. 0 berarti tidak ikut dibawa.
 */
function barang_dibawa( array $milik_unit, array $dibawa ): array {
	$id_unit = array_map( 'intval', array_column( $milik_unit, 'id' ) );
	$id_form = array_keys( $dibawa );
	sort( $id_unit );
	sort( $id_form );
	// Barang yang tidak disebut form tidak boleh diam-diam dianggap tidak dibawa.
	if ( $id_unit !== $id_form ) {
		throw new Gagal( __( 'Daftar kelengkapan unit ini baru saja berubah. Cek lagi jumlahnya, lalu simpan ulang.', 'pikat-pinjam-alat' ) );
	}

	$hasil = array();
	foreach ( $milik_unit as $barang ) {
		$jumlah = (int) $dibawa[ (int) $barang->id ];
		if ( $jumlah < 0 || $jumlah > (int) $barang->jumlah ) {
			/* translators: 1: nama kelengkapan, 2: jumlah milik unit. */
			throw new Gagal( sprintf( __( 'Jumlah %1$s yang dibawa paling banyak %2$d.', 'pikat-pinjam-alat' ), $barang->nama, $barang->jumlah ) );
		}
		if ( $jumlah > 0 ) {
			$hasil[] = array(
				'nama'              => $barang->nama,
				'jumlah_diserahkan' => $jumlah,
			);
		}
	}
	return $hasil;
}

/**
 * Unit yang masih butuh diurus petugas, yang paling mendesak di atas.
 */
function yang_diurus(): array {
	$urutan = array_flip( array( 'terlambat', 'disiapkan', 'perlu_dicek', 'salah_tempat', 'dipinjam', 'hilang' ) );
	$hasil  = array();
	foreach ( Unit\daftar() as $unit ) {
		$unit->kode = Status\hitung( $unit );
		if ( isset( $urutan[ $unit->kode ] ) ) {
			$hasil[] = $unit;
		}
	}
	$kunci = static fn( $u ) => array( $urutan[ $u->kode ], (string) ( 'perlu_dicek' === $u->kode ? $u->diterima_pada : $u->tenggat ) );
	usort( $hasil, static fn( $a, $b ) => $kunci( $a ) <=> $kunci( $b ) );
	return $hasil;
}

/** @return array<string, int> */
function hitungan( array $daftar ): array {
	$hasil = array();
	foreach ( array( 'dipinjam', 'terlambat', 'disiapkan', 'perlu_dicek', 'salah_tempat', 'hilang' ) as $kode ) {
		$hasil[ $kode ] = count( saring( $daftar, $kode ) );
	}
	return $hasil;
}

/** Yang terlambat juga masih dipinjam, jadi ikut muncul di saringan Dipinjam. */
function saring( array $daftar, string $kode, string $cari = '' ): array {
	$cari = strtolower( $cari );
	return array_values(
		array_filter(
			$daftar,
			static fn( $u ) =>
				( '' === $kode || $kode === $u->kode || ( 'dipinjam' === $kode && 'terlambat' === $u->kode ) )
				&& ( '' === $cari || str_contains( strtolower( $u->nomor . "\n" . $u->nama . "\n" . $u->peminjam_nama ), $cari ) )
		)
	);
}

function pesan_keduluan( string $nomor ): string {
	/* translators: %s: nomor unit. */
	return sprintf( __( '%s baru saja dipinjam orang lain. Pilih unit lain.', 'pikat-pinjam-alat' ), $nomor );
}

function pesan_sudah_diproses(): string {
	return __( 'Pinjaman ini sudah diproses, mungkin oleh petugas lain. Lihat keadaan terbarunya di bawah.', 'pikat-pinjam-alat' );
}
