<?php
/**
 * Yang menunggu keputusan petugas.
 */

namespace Pikat\Meja;

use Pikat\Pendaftaran;
use Pikat\Pengajuan;
use Pikat\TambahWaktu;

defined( 'ABSPATH' ) || exit;

/** Angka di menu Meja. */
function jumlah_menunggu(): int {
	return Pengajuan\jumlah_menunggu() + TambahWaktu\jumlah_menunggu();
}

/**
 * Heartbeat adalah permintaan berkala bawaan WordPress. Siapa pun yang login bisa
 * mengirimnya, jadi hak aksesnya dicek lagi di sini dan yang dijawab hanya jumlahnya.
 */
function jawab_detak( array $jawaban, array $kiriman ): array {
	if ( ! current_user_can( 'pikat_kelola' ) ) {
		return $jawaban;
	}
	if ( isset( $kiriman['pikat_meja'] ) ) {
		$jawaban['pikat_meja'] = jumlah_menunggu();
	}
	if ( isset( $kiriman['pikat_peminjam'] ) ) {
		$jawaban['pikat_peminjam'] = Pendaftaran\jumlah_menunggu();
	}
	return $jawaban;
}
