<?php
/**
 * Pengaturan PIKAT yang boleh diubah admin.
 */

namespace Pikat\Pengaturan;

use Pikat\Gagal;
use Pikat\Jenis;

defined( 'ABSPATH' ) || exit;

const OPSI_BATAS = 'pikat_batas_per_jenis';

/** Paling banyak unit per jenis untuk golongan Anggota, kalau jenisnya tidak punya batas sendiri (J-5). */
function batas_per_jenis(): int {
	return max( 1, (int) get_option( OPSI_BATAS, 5 ) );
}

function simpan_batas( string $isian ): void {
	if ( ! preg_match( '/^[0-9]{1,4}$/', $isian ) || 0 === (int) $isian ) {
		/* translators: %d: angka terbesar. */
		throw new Gagal( sprintf( __( 'Batas unit per jenis diisi angka 1 sampai %d.', 'pikat-pinjam-alat' ), Jenis\MAKS_PER_ORANG ) );
	}
	update_option( OPSI_BATAS, (int) $isian );
}
