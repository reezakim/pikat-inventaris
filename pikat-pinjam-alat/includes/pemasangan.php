<?php
/**
 * Hal yang disiapkan saat plugin dipasang.
 */

namespace Pikat\Pemasangan;

use Pikat\Database;

defined( 'ABSPATH' ) || exit;

function aktifkan(): void {
	pasang_role();
	Database\perbarui_struktur();
}

/**
 * Role tersimpan di database, jadi cukup dibuat sekali saat aktivasi (H-1).
 * Penonaktifan sengaja tidak menghapusnya, supaya petugas tidak kehilangan
 * akses hanya karena plugin dimatikan sebentar.
 */
function pasang_role(): void {
	add_role(
		'pikat_petugas',
		__( 'Petugas PIKAT', 'pikat-pinjam-alat' ),
		array(
			'read'         => true, // Tanpa ini, petugas tidak bisa masuk ke dashboard.
			'pikat_kelola' => true,
		)
	);

	$admin = get_role( 'administrator' );
	if ( $admin ) {
		$admin->add_cap( 'pikat_kelola' );
	}
}
