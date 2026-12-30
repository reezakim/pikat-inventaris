<?php
/**
 * Penolakan yang pesannya boleh dibaca petugas.
 */

namespace Pikat;

defined( 'ABSPATH' ) || exit;

/**
 * Dipisah dari error PHP biasa, supaya hanya pesan yang memang ditulis untuk
 * petugas yang sampai ke layar.
 */
final class Gagal extends \RuntimeException {

	/** Isian lama sudah tidak cocok dengan data, jadi form harus dimuat ulang. */
	public const MUAT_ULANG = 1;
}
