<?php
/**
 * Templat lembar cetak. Gayanya terpisah dari halaman biasa, karena ukurannya mengikuti kertas.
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
	<title><?php /* translators: %s: nama tempat. */ echo esc_html( sprintf( __( 'Daftar barang di %s', 'pikat-pinjam-alat' ), tempat_lembar()->nama ) ); ?></title>
	<?php wp_print_styles( array( 'pikat-cetak' ) ); ?>
</head>
<body>
	<?php
	tampilkan_lembar();
	wp_print_scripts( array( 'pikat-cetak' ) );
	?>
</body>
</html>
