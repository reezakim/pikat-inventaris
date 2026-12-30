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

	/** Satu tempat melempar, supaya alasan pesannya tidak di-escape di sini cukup ditulis sekali. */
	public static function lempar( string $pesan, int $kode = 0 ): never {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- pesannya di-escape saat ditampilkan. Kalau di sini juga, "&" terlihat sebagai "&amp;".
		throw new self( $pesan, $kode );
	}
}
