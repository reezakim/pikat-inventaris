<?php
/**
 * Yang menunggu keputusan petugas.
 */

namespace Pikat\Meja;

use Pikat\Pengajuan;
use Pikat\TambahWaktu;

defined( 'ABSPATH' ) || exit;

/** Angka di menu Meja. */
function jumlah_menunggu(): int {
	return Pengajuan\jumlah_menunggu() + TambahWaktu\jumlah_menunggu();
}
