<?php
/**
 * Dari alat kembali sampai unitnya boleh dipinjam lagi.
 *
 * Inilah pembeda utama PIKAT: kunci_unit_id baru dilepas di periksa(), dan
 * periksa() menolak selama ada kelengkapan yang belum beres.
 */

namespace Pikat\Penerimaan;

use Pikat\Database;
use Pikat\Email;
use Pikat\Gagal;
use Pikat\Kasus;
use Pikat\Penahanan;
use Pikat\Pinjaman;
use Pikat\TambahWaktu;
use Pikat\Tempat;
use Pikat\Teks;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

/** Unit yang dinyatakan hilang tetap diterima seperti biasa kalau ketemu (A-28). */
const BISA_DITERIMA = array( 'dipinjam', 'hilang' );

/** Hasil yang boleh dipilih saat menerima (A-14). */
const HASIL_TERIMA = array( 'lengkap', 'belum_kembali', 'rusak' );

/** Kelengkapan yang tidak lagi menahan pemeriksaan (A-21). */
const SUDAH_BERES = array( 'lengkap', 'ditutup' );

/**
 * @param array $hasil ID kelengkapan pinjaman => array( 'hasil' => ..., 'jumlah' => yang kembali baik ).
 */
function terima( int $pinjaman_id, int $tempat_id, array $hasil, string $catatan ): void {
	terima_banyak( array( $pinjaman_id ), $tempat_id, $hasil, array( $pinjaman_id => $catatan ) );
}

/**
 * Beberapa unit yang kembali bersamaan, tersimpan semua atau tidak sama sekali (J-11).
 *
 * @param int[]              $pinjaman_id
 * @param array              $hasil   Sama seperti terima(), untuk kelengkapan semua unit.
 * @param array<int, string> $catatan ID pinjaman => catatannya.
 */
function terima_banyak( array $pinjaman_id, int $tempat_id, array $hasil, array $catatan ): void {
	if ( ! $pinjaman_id ) {
		throw new Gagal( __( 'Pilih unit yang diterima, minimal satu.', 'pikat-pinjam-alat' ) );
	}
	Pinjaman\urus_banyak(
		$pinjaman_id,
		BISA_DITERIMA,
		static function ( object $pinjaman ) use ( $tempat_id, $hasil, $catatan ): void {
			$catatan = Teks\opsional( $catatan[ (int) $pinjaman->id ] ?? '', __( 'Catatan', 'pikat-pinjam-alat' ), 5000 );
			Tempat\pastikan_aktif( $tempat_id, __( 'Pilih tempat alat ini diterima.', 'pikat-pinjam-alat' ) );
			$sekarang = Waktu\sekarang();
			TambahWaktu\gugurkan( (int) $pinjaman->id );
			// Yang dinyatakan hilang sudah diurus petugas sendiri (W-6).
			if ( 'dipinjam' === $pinjaman->status ) {
				Penahanan\beri_sanksi( $pinjaman, $sekarang );
			}

			foreach ( Pinjaman\kelengkapan( (int) $pinjaman->id ) as $barang ) {
				$data = nilai_barang( $barang, $hasil[ (int) $barang->id ] ?? array(), $catatan );
				if ( 'lengkap' === $data['status'] ) {
					$data += penyelesai( $sekarang );
				}
				Database\perbarui( 'kelengkapan_pinjaman', $data, array( 'id' => $barang->id ) );
			}

			Pinjaman\pindah_status(
				$pinjaman,
				'diterima',
				array(
					'diterima_pada' => $sekarang,
					'diterima_oleh' => get_current_user_id(),
					'diterima_di'   => $tempat_id,
					'catatan'       => $catatan,
				)
			);
			Database\perbarui( 'unit', array( 'tempat_sekarang_id' => $tempat_id ), array( 'id' => $pinjaman->unit_id ) );
			Database\catat( 'terima', 'pinjaman', (int) $pinjaman->id, array( 'tempat_id' => $tempat_id ) );
		}
	);
}

/** Memeriksa hasil satu kelengkapan. Yang belum diisi tidak pernah dianggap lengkap (A-14). */
function nilai_barang( object $barang, array $isian, ?string $catatan ): array {
	$hasil      = $isian['hasil'] ?? '';
	$diserahkan = (int) $barang->jumlah_diserahkan;

	if ( ! in_array( $hasil, HASIL_TERIMA, true ) ) {
		/* translators: %s: nama kelengkapan. */
		throw new Gagal( sprintf( __( 'Pilih dulu hasil untuk %s: lengkap, belum kembali, atau rusak.', 'pikat-pinjam-alat' ), $barang->nama ) );
	}
	if ( 'lengkap' === $hasil ) {
		// Dua isian yang bertentangan tidak ditebak mana yang benar. Jumlah kosong tetap sah.
		if ( isset( $isian['jumlah'] ) && $diserahkan !== $isian['jumlah'] ) {
			/* translators: 1: nama kelengkapan, 2: jumlah yang diisi, 3: jumlah yang diserahkan. */
			throw new Gagal( sprintf( __( '%1$s dipilih Lengkap, tapi jumlahnya diisi %2$d dari %3$d. Betulkan jumlahnya, atau ganti hasilnya.', 'pikat-pinjam-alat' ), $barang->nama, $isian['jumlah'], $diserahkan ) );
		}
		return array(
			'status'         => 'lengkap',
			'jumlah_kembali' => $diserahkan,
		);
	}
	if ( 'rusak' === $hasil && null === $catatan ) {
		throw new Gagal( __( 'Catatan wajib diisi kalau ada kelengkapan yang rusak. Tulis kerusakannya.', 'pikat-pinjam-alat' ) );
	}

	// Kalau hanya satu barang dan tidak lengkap, pasti tidak ada yang kembali dalam keadaan baik.
	$jumlah = 1 === $diserahkan ? 0 : ( $isian['jumlah'] ?? null );
	if ( null === $jumlah ) {
		/* translators: %s: nama kelengkapan. */
		throw new Gagal( sprintf( __( 'Isi jumlah %s yang kembali dalam keadaan baik. Kalau tidak ada, isi 0.', 'pikat-pinjam-alat' ), $barang->nama ) );
	}
	if ( $jumlah < 0 || $jumlah >= $diserahkan ) {
		/* translators: 1: nama kelengkapan, 2: jumlah terbanyak. */
		throw new Gagal( sprintf( __( 'Jumlah %1$s yang kembali paling banyak %2$d. Kalau semuanya kembali, pilih Lengkap.', 'pikat-pinjam-alat' ), $barang->nama, $diserahkan - 1 ) );
	}
	return array(
		'status'         => $hasil,
		'jumlah_kembali' => $jumlah,
		'catatan'        => 'rusak' === $hasil ? $catatan : null,
	);
}

/** @param int|null $jumlah null berarti semua sisanya sudah kembali. */
function terima_susulan( int $barang_id, ?int $jumlah = null ): void {
	urus_barang(
		$barang_id,
		array( 'belum_kembali' ),
		static function ( object $barang ) use ( $jumlah ): void {
			$sisa   = sisa( $barang );
			$jumlah = $jumlah ?? $sisa;
			if ( $jumlah < 1 || $jumlah > $sisa ) {
				/* translators: 1: nama kelengkapan, 2: jumlah yang belum kembali. */
				throw new Gagal( sprintf( __( 'Jumlah %1$s yang menyusul minimal 1 dan paling banyak %2$d.', 'pikat-pinjam-alat' ), $barang->nama, $sisa ) );
			}
			$data = array( 'jumlah_kembali' => (int) $barang->jumlah_kembali + $jumlah );
			if ( $jumlah === $sisa ) {
				$data += array( 'status' => 'lengkap' ) + penyelesai( Waktu\sekarang() );
			}
			simpan_barang( $barang, $data );
			Database\catat(
				'terima_susulan',
				'pinjaman',
				(int) $barang->pinjaman_id,
				array(
					'kelengkapan' => $barang->nama,
					'jumlah'      => $jumlah,
				)
			);
		}
	);
}

/**
 * @param string $ganti 'ada' kalau penggantinya sudah tersedia, 'belum' kalau tidak (A-20).
 * @return bool Apakah daftar kelengkapan unit benar-benar dikurangi.
 */
function tutup( int $barang_id, string $alasan, string $ganti ): bool {
	$alasan = Teks\wajib( $alasan, __( 'Alasan', 'pikat-pinjam-alat' ), 500 );
	if ( ! in_array( $ganti, array( 'ada', 'belum' ), true ) ) {
		throw new Gagal( __( 'Pilih apakah barang ini sudah ada gantinya atau belum.', 'pikat-pinjam-alat' ) );
	}

	return urus_barang(
		$barang_id,
		array( 'belum_kembali', 'rusak' ),
		static function ( object $barang, object $pinjaman ) use ( $alasan, $ganti ): bool {
			simpan_barang(
				$barang,
				array(
					'status'  => 'ditutup',
					// Catatan kerusakan dari saat diterima tetap disimpan.
					'catatan' => trim( $barang->catatan . "\n" . $alasan ),
				) + penyelesai( Waktu\sekarang() )
			);
			$dikurangi = 'belum' === $ganti && kurangi_milik_unit( (int) $pinjaman->unit_id, $barang->nama, sisa( $barang ) );
			Database\catat(
				'tutup_kelengkapan',
				'pinjaman',
				(int) $barang->pinjaman_id,
				array(
					'kelengkapan' => $barang->nama,
					'jumlah'      => sisa( $barang ),
					'ganti'       => $ganti,
					'dikurangi'   => $dikurangi,
				)
			);
			return $dikurangi;
		}
	);
}

/**
 * Supaya peminjam berikutnya tidak menanggung barang yang memang sudah tidak ada (A-20).
 *
 * @return bool false kalau tidak ada yang cocok, misalnya karena namanya diganti
 *              selagi unit dipinjam. Itu boleh (A-9), jadi petugas yang harus mengecek.
 */
function kurangi_milik_unit( int $unit_id, string $nama, int $jumlah ): bool {
	foreach ( \Pikat\Unit\kelengkapan( $unit_id ) as $milik ) {
		if ( strtolower( $milik->nama ) !== strtolower( $nama ) ) {
			continue;
		}
		$tersisa = (int) $milik->jumlah - $jumlah;
		if ( $tersisa > 0 ) {
			Database\perbarui( 'kelengkapan_unit', array( 'jumlah' => $tersisa ), array( 'id' => $milik->id ) );
		} else {
			Database\hapus( 'kelengkapan_unit', array( 'id' => $milik->id ) );
		}
		return true;
	}
	return false;
}

/**
 * Hanya di sini unit bisa menjadi tersedia lagi setelah dipinjam.
 *
 * @param array       $isian Kerusakan dan penyebabnya, wajib kalau hasilnya rusak (M-1).
 * @param string|null $foto  Letak foto yang baru diunggah.
 * @return int ID kasus yang dibuka, atau 0 kalau layak.
 */
function periksa( int $pinjaman_id, string $hasil, array $isian = array(), ?string $foto = null ): int {
	if ( ! in_array( $hasil, array( 'layak', 'rusak' ), true ) ) {
		throw new Gagal( __( 'Pilih hasil pemeriksaan: Layak atau Rusak.', 'pikat-pinjam-alat' ) );
	}

	// Isian dan foto yang tertinggal saat petugas berganti ke Layak tidak dipakai.
	$kerusakan = 'rusak' === $hasil ? Kasus\siapkan( $isian, $foto ) : null;

	$kasus = Pinjaman\urus(
		$pinjaman_id,
		'diterima',
		static function ( object $pinjaman ) use ( $hasil, $kerusakan ): int {
			$belum = belum_beres( Pinjaman\kelengkapan( (int) $pinjaman->id ) );
			if ( $belum ) {
				/* translators: 1: nomor unit, 2: daftar kelengkapan yang belum beres. */
				throw new Gagal( sprintf( __( '%1$s belum bisa diperiksa: %2$s.', 'pikat-pinjam-alat' ), $pinjaman->nomor, implode( ', ', array_map( __NAMESPACE__ . '\\sebab', $belum ) ) ) );
			}

			Pinjaman\pindah_status(
				$pinjaman,
				'selesai',
				array(
					'kunci_unit_id'  => null,
					'diperiksa_pada' => Waktu\sekarang(),
					'diperiksa_oleh' => get_current_user_id(),
					'hasil_periksa'  => $hasil,
				)
			);
			Database\catat( 'periksa', 'pinjaman', (int) $pinjaman->id, array( 'hasil' => $hasil ) );
			return null === $kerusakan ? 0 : Kasus\tulis_baru( (int) $pinjaman->unit_id, $pinjaman->nomor, $kerusakan, (int) $pinjaman->id );
		}
	);
	if ( $kasus ) {
		Email\kasus_baru( $kasus );
	}
	return $kasus;
}

/** Apa pun yang tidak dikenal dianggap belum beres, supaya kesalahan tidak meloloskan unit. */
function belum_beres( array $barang ): array {
	return array_values( array_filter( $barang, static fn( $b ) => ! in_array( $b->status, SUDAH_BERES, true ) ) );
}

/**
 * Sekali ambil untuk semua pinjaman yang menunggu diperiksa.
 *
 * @return array<int, object[]> ID pinjaman => kelengkapannya yang belum beres.
 */
function semua_belum_beres(): array {
	global $wpdb;
	$baris = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT k.* FROM %i k JOIN %i p ON p.id = k.pinjaman_id WHERE p.status = 'diterima' ORDER BY k.id",
			Database\tabel( 'kelengkapan_pinjaman' ),
			Database\tabel( 'pinjaman' )
		)
	);
	$hasil = array();
	foreach ( belum_beres( $baris ) as $barang ) {
		$hasil[ (int) $barang->pinjaman_id ][] = $barang;
	}
	return $hasil;
}

function sebab( object $barang ): string {
	return 'rusak' === $barang->status
		/* translators: %s: nama kelengkapan. */
		? sprintf( __( '%s rusak dan belum ditutup', 'pikat-pinjam-alat' ), $barang->nama )
		/* translators: %s: nama kelengkapan. */
		: sprintf( __( '%s belum kembali', 'pikat-pinjam-alat' ), $barang->nama );
}

function ambil_barang( int $id ): ?object {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Database\tabel( 'kelengkapan_pinjaman' ), $id ) );
}

/** Yang belum kembali dalam keadaan baik. */
function sisa( object $barang ): int {
	return (int) $barang->jumlah_diserahkan - (int) $barang->jumlah_kembali;
}

/**
 * Mengunci unit, pinjaman, lalu kelengkapannya. Urutannya selalu sama, supaya
 * dua petugas tidak saling menunggu tanpa akhir.
 *
 * @param callable $kerja Menerima baris kelengkapan dan pinjamannya.
 */
function urus_barang( int $id, array $status, callable $kerja ): mixed {
	$awal = ambil_barang( $id );
	if ( ! $awal ) {
		throw new Gagal( __( 'Kelengkapan tidak ditemukan.', 'pikat-pinjam-alat' ) );
	}
	return Pinjaman\urus(
		(int) $awal->pinjaman_id,
		'diterima',
		static function ( object $pinjaman ) use ( $id, $status, $kerja ): mixed {
			$barang = Database\kunci_baris( 'kelengkapan_pinjaman', $id, __( 'Kelengkapan tidak ditemukan.', 'pikat-pinjam-alat' ) );
			if ( ! in_array( $barang->status, $status, true ) ) {
				throw new Gagal( pesan_barang_diproses( $barang->nama ) );
			}
			return $kerja( $barang, $pinjaman );
		}
	);
}

/** Menyebut status asalnya, supaya tombol yang tertekan dua kali tidak berefek dua kali. */
function simpan_barang( object $barang, array $data ): void {
	$berubah = Database\perbarui(
		'kelengkapan_pinjaman',
		$data,
		array(
			'id'     => $barang->id,
			'status' => $barang->status,
		)
	);
	if ( 0 === $berubah ) {
		throw new Gagal( pesan_barang_diproses( $barang->nama ) );
	}
}

function penyelesai( string $sekarang ): array {
	return array(
		'diselesaikan_pada' => $sekarang,
		'diselesaikan_oleh' => get_current_user_id(),
	);
}

function pesan_barang_diproses( string $nama ): string {
	/* translators: %s: nama kelengkapan. */
	return sprintf( __( '%s sudah diproses, mungkin oleh petugas lain. Lihat keadaan terbarunya di bawah.', 'pikat-pinjam-alat' ), $nama );
}
