<?php
/**
 * Gambar barang: foto, lalu siluet menurut namanya, lalu namanya saja.
 */

namespace Pikat\Publik;

defined( 'ABSPATH' ) || exit;

/**
 * Kata di nama barang => berkas di assets/siluet/. Yang pertama cocok dipakai, jadi
 * yang lebih khusus ditulis lebih dulu: "lan tester" sebelum "lan".
 */
const SILUET = array(
	'lan tester'    => 'tester',
	'kabel tester'  => 'tester',
	'cable tester'  => 'tester',
	'multitester'   => 'multitester',
	'multimeter'    => 'multitester',
	'tester'        => 'tester',
	'tang crimping' => 'crimping',
	'crimping'      => 'crimping',
	'stripper'      => 'stripper',
	'usb lan'       => 'usb-lan',
	'usb to lan'    => 'usb-lan',
	'ip camera'     => 'ip-camera',
	'ip cam'        => 'ip-camera',
	'cctv'          => 'cctv',
	'ip phone'      => 'ip-phone',
	'rak'           => 'rak-server',
	'power supply'  => 'psu',
	'psu'           => 'psu',
	// Benda utamanya disebut di depan: meja komputer tetap meja, kabel printer tetap kabel.
	'meja'          => 'meja',
	'kursi'         => 'kursi',
	'konektor'      => 'konektor',
	'connector'     => 'konektor',
	'rj45'          => 'konektor',
	'kabel'         => 'kabel',
	'access point'  => 'ap',
	'ap'            => 'ap',
	'switch'        => 'switch',
	'router'        => 'router',
	'mikrotik'      => 'router',
	'laptop'        => 'laptop',
	'monitor'       => 'monitor',
	'keyboard'      => 'keyboard',
	'mouse'         => 'mouse',
	'printer'       => 'printer',
	'tablet'        => 'tablet',
	'obeng'         => 'obeng',
	'tang'          => 'tang',
	'pc'            => 'pc',
	'komputer'      => 'pc',
	'lan'           => 'kabel',
);

/** @return string Kosong kalau tidak ada yang cocok. Lebih baik namanya daripada gambar yang salah. */
function siluet( string $nama ): string {
	$kalimat = ' ' . trim( (string) preg_replace( '/[^a-z0-9]+/', ' ', strtolower( $nama ) ) ) . ' ';
	foreach ( SILUET as $kata => $berkas ) {
		// Dicocokkan per kata, supaya "kapal" tidak dianggap "ap".
		if ( str_contains( $kalimat, " $kata " ) ) {
			return $berkas;
		}
	}
	return '';
}

/**
 * Fotonya bisa saja sudah dihapus admin dari Media Library. Teks alt-nya kosong,
 * karena nama barangnya selalu tertulis di sebelah gambar ini.
 *
 * @param object $jenis Butuh nama dan foto_id.
 */
function gambar_jenis( object $jenis, string $ukuran = 'thumbnail' ): void {
	$foto   = $jenis->foto_id ? wp_get_attachment_image( (int) $jenis->foto_id, $ukuran, false, array( 'alt' => '', 'class' => 'pikat-foto' ) ) : '';
	$siluet = siluet( $jenis->nama );
	echo '<span class="pikat-gambar">';
	if ( $foto ) {
		echo $foto; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sudah di-escape WordPress.
	} elseif ( '' !== $siluet ) {
		printf( '<img src="%s" alt="" loading="lazy">', esc_url( plugins_url( "assets/siluet/$siluet.svg", PIKAT_FILE ) ) );
	} else {
		printf( '<span aria-hidden="true">%s</span>', esc_html( $jenis->nama ) );
	}
	echo '</span>';
}
