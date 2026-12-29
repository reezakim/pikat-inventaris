<?php
/**
 * Siapa yang belum bisa mengajukan, dan kenapa.
 *
 * Dihitung dari pinjamannya setiap kali dibutuhkan (W-5), jadi lepas sendiri begitu
 * beres. Yang disimpan hanya pelepasan untuk unit hilang, dan sanksi.
 */

namespace Pikat\Penahanan;

use Pikat\Database;
use Pikat\Gagal;
use Pikat\Peminjam;
use Pikat\Penerimaan;
use Pikat\Pengaturan;
use Pikat\Pinjaman;
use Pikat\Status;
use Pikat\Teks;
use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

/**
 * @param object $orang Baris peminjam.
 * @return array<array{kode: string, id: int, teks: string}> Kosong berarti boleh mengajukan.
 *         id-nya ID pinjaman, atau ID sanksi kalau kodenya sanksi. Teksnya dibaca peminjam,
 *         jadi tidak pernah memuat catatan atau alasan dari petugas.
 */
function sebab( object $orang ): array {
	if ( 'khusus' === $orang->golongan ) {
		return array();
	}
	$hasil = array();
	if ( Pengaturan\nilai( 'pikat_tahan_tanggungan' ) ) {
		foreach ( Peminjam\tanggungan( (int) $orang->id ) as $pinjaman ) {
			$hasil[] = sebab_pinjaman( $pinjaman );
		}
	}
	return array( ...array_filter( $hasil ), ...array_map( __NAMESPACE__ . '\\sebab_sanksi', sanksi_berlaku( (int) $orang->id ) ) );
}

/** Tanggungan juga berisi unit yang disiapkan atau belum terlambat, dan yang itu tidak menahan (W-4). */
function sebab_pinjaman( object $pinjaman ): ?array {
	$unit = $pinjaman->nama_unit . ' ' . $pinjaman->nomor;
	$teks = match ( Status\hitung_pinjaman( $pinjaman ) ) {
		/* translators: 1: unit, 2: lama terlambat, 3: nama tempat. */
		'terlambat'   => sprintf( __( '%1$s terlambat %2$s. Kembalikan dulu ke %3$s.', 'pikat-pinjam-alat' ), $unit, Waktu\lama_sejak( $pinjaman->tenggat ), $pinjaman->tempat_asal ),
		'hilang'      => null !== $pinjaman->dilepas_pada ? '' :
			/* translators: 1: unit, 2: nama tempat. */
			sprintf( __( '%1$s dinyatakan hilang. Kembalikan ke %2$s kalau ketemu, atau hubungi petugas.', 'pikat-pinjam-alat' ), $unit, $pinjaman->tempat_asal ),
		/* translators: 1: unit, 2: daftar nama kelengkapan. */
		'perlu_dicek' => sprintf( __( 'Kelengkapan %1$s belum beres: %2$s. Kembalikan yang kurang, atau hubungi petugas.', 'pikat-pinjam-alat' ), $unit, implode( ', ', array_column( Penerimaan\belum_beres( Pinjaman\kelengkapan( (int) $pinjaman->id ) ), 'nama' ) ) ),
		default       => '',
	};
	return '' === $teks ? null : array(
		'kode' => array( 'hilang' => 'hilang', 'diterima' => 'kelengkapan' )[ $pinjaman->status ] ?? 'terlambat',
		'id'   => (int) $pinjaman->id,
		'teks' => $teks,
	);
}

function sebab_sanksi( object $sanksi ): array {
	return array(
		'kode' => 'sanksi',
		'id'   => (int) $sanksi->id,
		/* translators: 1: unit, 2: waktu. */
		'teks' => sprintf( __( '%1$s terlambat dikembalikan. Bisa mengajukan lagi setelah %2$s.', 'pikat-pinjam-alat' ), $sanksi->nama_unit . ' ' . $sanksi->nomor, Waktu\tampil_kalimat( $sanksi->sampai ) ),
	);
}

/** Dipanggil setelah baris peminjamnya dikunci. Tombol yang disembunyikan di halaman saja tidak cukup. */
function pastikan_bebas( object $orang ): void {
	$sebab = sebab( $orang );
	if ( $sebab ) {
		throw new Gagal( __( 'Kamu belum bisa mengajukan.', 'pikat-pinjam-alat' ) . ' ' . implode( ' ', array_column( $sebab, 'teks' ) ) );
	}
}

/** Untuk unit yang memang tidak akan kembali. Pinjamannya tetap tercatat hilang (W-4). */
function lepas_hilang( int $pinjaman_id, string $alasan ): void {
	$alasan = Teks\wajib( $alasan, __( 'Alasan', 'pikat-pinjam-alat' ), 255 );
	Pinjaman\urus(
		$pinjaman_id,
		'hilang',
		static function ( object $pinjaman ) use ( $alasan ): void {
			if ( null !== $pinjaman->dilepas_pada ) {
				throw new Gagal( __( 'Penahanan untuk unit ini sudah dilepas.', 'pikat-pinjam-alat' ) );
			}
			Database\perbarui(
				'pinjaman',
				array(
					'dilepas_pada'   => Waktu\sekarang(),
					'dilepas_oleh'   => get_current_user_id(),
					'alasan_dilepas' => $alasan,
				),
				array( 'id' => $pinjaman->id )
			);
			Database\catat( 'lepas_penahanan', 'pinjaman', (int) $pinjaman->id );
		}
	);
}

/**
 * Dipanggil saat menerima, di dalam transaksinya. Batas waktunya disimpan sekarang, supaya
 * mengubah pengaturan tidak berlaku mundur (W-7).
 */
function beri_sanksi( object $pinjaman, string $diterima_pada ): void {
	$jam = Pengaturan\nilai( 'pikat_sanksi_jam' );
	if ( $jam < 1 || null === $pinjaman->peminjam_id || ! Status\terlambat( $pinjaman->tenggat, $diterima_pada ) ) {
		return;
	}
	$orang = Peminjam\ambil( (int) $pinjaman->peminjam_id );
	if ( ! $orang || 'khusus' === $orang->golongan ) {
		return;
	}
	$id = Database\sisip(
		'sanksi',
		array(
			'peminjam_id' => $pinjaman->peminjam_id,
			'pinjaman_id' => $pinjaman->id,
			'mulai'       => $diterima_pada,
			'sampai'      => Waktu\geser( $diterima_pada, $jam ),
		)
	);
	Database\catat( 'beri_sanksi', 'sanksi', $id, array( 'pinjaman_id' => (int) $pinjaman->id ) );
}

function cabut_sanksi( int $id, string $alasan ): void {
	$alasan = Teks\wajib( $alasan, __( 'Alasan', 'pikat-pinjam-alat' ), 255 );
	Database\transaksi(
		static function () use ( $id, $alasan ): void {
			$sanksi = Database\kunci_baris( 'sanksi', $id, __( 'Sanksi tidak ditemukan.', 'pikat-pinjam-alat' ) );
			if ( null !== $sanksi->dicabut_pada ) {
				throw new Gagal( __( 'Sanksi ini sudah dicabut.', 'pikat-pinjam-alat' ) );
			}
			Database\perbarui(
				'sanksi',
				array(
					'dicabut_pada' => Waktu\sekarang(),
					'dicabut_oleh' => get_current_user_id(),
					'alasan_cabut' => $alasan,
				),
				array( 'id' => $id )
			);
			Database\catat( 'cabut_sanksi', 'sanksi', $id );
		}
	);
}

/** Beserta nama unitnya. */
function sanksi_berlaku( int $peminjam_id ): array {
	global $wpdb;
	return $wpdb->get_results(
		$wpdb->prepare(
			'SELECT s.*, u.nomor, u.nama AS nama_unit
			FROM %i s JOIN %i p ON p.id = s.pinjaman_id JOIN %i u ON u.id = p.unit_id
			WHERE s.peminjam_id = %d AND s.sampai > %s AND s.dicabut_pada IS NULL ORDER BY s.sampai, s.id',
			Database\tabel( 'sanksi' ),
			Database\tabel( 'pinjaman' ),
			Database\tabel( 'unit' ),
			$peminjam_id,
			Waktu\sekarang()
		)
	);
}

function ambil_sanksi( int $id ): ?object {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Database\tabel( 'sanksi' ), $id ) );
}

function sanksi_pinjaman( int $pinjaman_id ): ?object {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE pinjaman_id = %d', Database\tabel( 'sanksi' ), $pinjaman_id ) );
}
