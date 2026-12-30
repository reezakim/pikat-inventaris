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
 * Role tersimpan di database, jadi cukup dipasang sekali. Dipanggil juga dari langkah
 * migrasi, karena hook aktivasi tidak berjalan saat plugin diperbarui.
 *
 * Penonaktifan sengaja tidak menghapusnya, supaya orang tidak kehilangan akses hanya
 * karena plugin dimatikan sebentar.
 */
function pasang_role(): void {
	// Namanya sengaja tidak lewat __(). Migrasi berjalan sebelum bahasa dimuat, dan namanya
	// tersimpan di database, jadi terjemahannya tidak akan ikut berganti.
	// Tanpa 'read', petugas tidak bisa masuk ke dashboard.
	$semua = array(
		'pikat_petugas'          => array( 'Petugas PIKAT', array( 'read', 'pikat_kelola', 'pikat_pantau' ) ),
		'pikat_penanggung_jawab' => array( 'Penanggung jawab PIKAT', array( 'read', 'pikat_pantau' ) ),
		'pikat_peminjam'         => array( 'Peminjam PIKAT', array( 'read', 'pikat_ajukan' ) ),
	);
	foreach ( $semua as $role => list( $nama, $kemampuan ) ) {
		add_role( $role, $nama, array_fill_keys( $kemampuan, true ) );
		// add_role() tidak menyentuh role yang sudah ada, jadi kemampuan barunya ditambah sendiri.
		tambah_kemampuan( $role, $kemampuan );
	}
	tambah_kemampuan( 'administrator', array( 'pikat_kelola', 'pikat_pantau' ) );
}

function tambah_kemampuan( string $role, array $kemampuan ): void {
	$tujuan = get_role( $role );
	foreach ( $tujuan ? $kemampuan : array() as $satu ) {
		if ( ! $tujuan->has_cap( $satu ) ) {
			$tujuan->add_cap( $satu );
		}
	}
}
