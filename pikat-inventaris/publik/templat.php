<?php
/**
 * Templat halaman PIKAT. Tidak memanggil wp_head() dan wp_footer(), supaya gaya dan
 * skrip dari tema atau plugin lain tidak ikut masuk.
 */

namespace Pikat\Publik;

defined( 'ABSPATH' ) || exit;
?>
<!doctype html>
<html lang="id">
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<title><?php echo esc_html( daftar_bagian()[ bagian_sekarang() ]['judul'] . ' - PIKAT' ); ?></title>
	<link rel="icon" href="<?php echo esc_url( plugins_url( 'assets/pikat-logo.svg', PIKAT_FILE ) ); ?>" type="image/svg+xml">
	<?php wp_print_styles( array( 'pikat' ) ); ?>
</head>
<body class="pikat-situs">
	<?php
	tampilkan_situs();
	wp_print_scripts( skrip_sekarang() );
	?>
</body>
</html>
