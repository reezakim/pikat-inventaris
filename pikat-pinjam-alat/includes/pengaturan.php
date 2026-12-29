<?php
/**
 * Pengaturan PIKAT yang boleh diubah admin.
 */

namespace Pikat\Pengaturan;

use Pikat\Database;
use Pikat\Gagal;
use Pikat\Jenis;
use Pikat\Pendaftaran;

defined( 'ABSPATH' ) || exit;

const OPSI_BATAS = 'pikat_batas_per_jenis';

/** Nama opsi => nilainya selama belum pernah diatur. */
const BAWAAN = array(
	OPSI_BATAS               => 5,
	// 1 berarti peminjam yang punya tanggungan belum bisa mengajukan (W-4).
	'pikat_tahan_tanggungan' => 1,
	// Dalam jam. 0 berarti tidak ada sanksi (W-6).
	'pikat_sanksi_jam'       => 0,
	'pikat_kirim_email'      => 1,
	// Dalam jam sebelum tenggat. 0 berarti tidak ada pengingat (N-1).
	'pikat_ingatkan_jam'     => 24,
	// Mati, supaya memperbarui plugin tidak diam-diam membuka form untuk umum (P-1).
	'pikat_pendaftaran'      => 0,
);

const MAKS_SANKSI   = 720;
const MAKS_INGATKAN = 168;

function nilai( string $opsi ): int {
	return (int) get_option( $opsi, BAWAAN[ $opsi ] );
}

/** Paling banyak unit per jenis untuk golongan Anggota, kalau jenisnya tidak punya batas sendiri (J-5). */
function batas_per_jenis(): int {
	return max( 1, nilai( OPSI_BATAS ) );
}

/**
 * Semuanya diperiksa dulu, supaya satu isian yang salah tidak menyimpan sebagian.
 *
 * @param array $isian batas_per_jenis, sanksi_jam, dan ingatkan_jam sebagai teks, tahan_tanggungan, kirim_email, dan pendaftaran sebagai bool.
 */
function simpan( array $isian ): void {
	$baru = array(
		OPSI_BATAS               => angka( $isian['batas_per_jenis'], __( 'Batas unit per jenis', 'pikat-pinjam-alat' ), 1, Jenis\MAKS_PER_ORANG ),
		'pikat_tahan_tanggungan' => (int) $isian['tahan_tanggungan'],
		'pikat_sanksi_jam'       => angka( $isian['sanksi_jam'], __( 'Lama sanksi', 'pikat-pinjam-alat' ), 0, MAKS_SANKSI ),
		'pikat_kirim_email'      => (int) $isian['kirim_email'],
		'pikat_ingatkan_jam'     => angka( $isian['ingatkan_jam'], __( 'Jarak pengingat', 'pikat-pinjam-alat' ), 0, MAKS_INGATKAN ),
		Pendaftaran\OPSI_NYALA   => (int) $isian['pendaftaran'],
	);
	$beda = array_filter( $baru, static fn( int $n, string $opsi ) => nilai( $opsi ) !== $n, ARRAY_FILTER_USE_BOTH );
	foreach ( $beda as $opsi => $n ) {
		update_option( $opsi, $n );
	}
	if ( $beda ) {
		Database\catat( 'ubah_pengaturan', 'pengaturan', 0, $beda );
	}
	if ( Pendaftaran\menyala() && '' === Pendaftaran\kode() ) {
		Pendaftaran\ganti_kode();
	}
}

function angka( string $isian, string $label, int $dari, int $sampai ): int {
	if ( ! preg_match( '/^[0-9]{1,5}$/', $isian ) || (int) $isian < $dari || (int) $isian > $sampai ) {
		/* translators: 1: nama isian, 2: angka terkecil, 3: angka terbesar. */
		throw new Gagal( sprintf( __( '%1$s diisi angka %2$d sampai %3$d.', 'pikat-pinjam-alat' ), $label, $dari, $sampai ) );
	}
	return (int) $isian;
}
