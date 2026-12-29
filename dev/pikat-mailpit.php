<?php
/**
 * Plugin Name: PIKAT pengembangan: semua email masuk Mailpit
 * Description: Hanya untuk mesin pengembangan. Tidak pernah ikut plugin yang dirilis.
 *
 * Situs pengembangan bisa berisi peminjam asli, jadi tidak boleh ada email yang sampai ke
 * orangnya. Kalau Mailpit mati, pengirimannya gagal dan tidak mencari jalan lain.
 */

defined( 'ABSPATH' ) || exit;

// Paling akhir, supaya pengaturan SMTP dari plugin lain tidak menang.
add_action(
	'phpmailer_init',
	static function ( $surat ): void {
		$surat->isSMTP();
		$surat->Host        = 'mailpit';
		$surat->Port        = 1025;
		$surat->SMTPAuth    = false;
		$surat->SMTPSecure  = '';
		$surat->SMTPAutoTLS = false;
		$surat->Timeout     = 5;
	},
	PHP_INT_MAX
);

// Bawaannya wordpress@<alamat situs>, dan itu ditolak sebagai alamat email kalau situsnya dibuka lewat IP.
add_filter( 'wp_mail_from', static fn(): string => 'pikat@contoh.test', PHP_INT_MAX );
