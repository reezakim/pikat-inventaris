<?php
/**
 * Status unit dan pinjaman. Selalu dihitung, tidak pernah disimpan (A-4),
 * supaya tidak mungkin berbeda dari data yang sebenarnya.
 */

namespace Pikat\Status;

use Pikat\Waktu;

defined( 'ABSPATH' ) || exit;

/**
 * Urutan pemeriksaannya mengikuti tabel A-4. Yang pertama cocok dipakai.
 *
 * @param object      $unit     Hasil Unit\ambil() atau Unit\daftar().
 * @param string|null $sekarang Waktu UTC, untuk tes.
 */
function hitung( object $unit, ?string $sekarang = null ): string {
	if ( null !== $unit->diarsipkan_pada ) {
		return 'diarsipkan';
	}
	if ( null !== $unit->status_pinjaman ) {
		return match ( $unit->status_pinjaman ) {
			'hilang'    => 'hilang',
			'disiapkan' => 'disiapkan',
			'dipinjam'  => terlambat( $unit->tenggat, null, $sekarang ) ? 'terlambat' : 'dipinjam',
			'diterima'  => 'perlu_dicek',
			// Unitnya masih terkunci, jadi jangan pernah jatuh ke Tersedia di bawah.
			default     => 'tidak_dikenal',
		};
	}
	if ( 'rusak' === $unit->kondisi ) {
		return 'rusak';
	}
	if ( (int) $unit->tempat_sekarang_id !== (int) $unit->tempat_asal_id ) {
		return 'salah_tempat';
	}
	return 'tersedia';
}

/** Status satu pinjaman, termasuk yang sudah menjadi riwayat. */
function hitung_pinjaman( object $pinjaman ): string {
	return match ( $pinjaman->status ) {
		'dipinjam' => terlambat( $pinjaman->tenggat ) ? 'terlambat' : 'dipinjam',
		'diterima' => 'perlu_dicek',
		'disiapkan', 'hilang', 'selesai', 'dibatalkan' => $pinjaman->status,
		default    => 'tidak_dikenal',
	};
}

/**
 * Yang dinilai waktu alat kembali. Kalau belum kembali, dinilai dari waktu sekarang.
 */
function terlambat( string $tenggat, ?string $diterima_pada = null, ?string $sekarang = null ): bool {
	return ( $diterima_pada ?? $sekarang ?? Waktu\sekarang() ) > $tenggat;
}

function nama( string $kode ): string {
	return array(
		'diarsipkan'    => __( 'Diarsipkan', 'pikat-pinjam-alat' ),
		'hilang'        => __( 'Hilang', 'pikat-pinjam-alat' ),
		'disiapkan'     => __( 'Disiapkan', 'pikat-pinjam-alat' ),
		'dipinjam'      => __( 'Dipinjam', 'pikat-pinjam-alat' ),
		'terlambat'     => __( 'Terlambat', 'pikat-pinjam-alat' ),
		'perlu_dicek'   => __( 'Perlu dicek', 'pikat-pinjam-alat' ),
		'rusak'         => __( 'Rusak', 'pikat-pinjam-alat' ),
		'salah_tempat'  => __( 'Salah tempat', 'pikat-pinjam-alat' ),
		'tersedia'      => __( 'Tersedia', 'pikat-pinjam-alat' ),
		'selesai'       => __( 'Selesai', 'pikat-pinjam-alat' ),
		'dibatalkan'    => __( 'Dibatalkan', 'pikat-pinjam-alat' ),
		'tidak_dikenal' => __( 'Status tidak dikenal', 'pikat-pinjam-alat' ),
	)[ $kode ];
}

function nama_kelengkapan( string $kode ): string {
	return array(
		'menunggu'      => __( 'Dibawa peminjam', 'pikat-pinjam-alat' ),
		'lengkap'       => __( 'Lengkap', 'pikat-pinjam-alat' ),
		'belum_kembali' => __( 'Belum kembali', 'pikat-pinjam-alat' ),
		'rusak'         => __( 'Rusak', 'pikat-pinjam-alat' ),
		'ditutup'       => __( 'Ditutup', 'pikat-pinjam-alat' ),
	)[ $kode ];
}
