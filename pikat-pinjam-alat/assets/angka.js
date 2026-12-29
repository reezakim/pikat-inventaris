/**
 * Memperbarui angka di menu Meja lewat Heartbeat, tanpa memuat ulang halaman dan tanpa
 * menyentuh form. Tanpa berkas ini angkanya tetap benar setiap kali halaman dibuka.
 */
( function ( $ ) {
	const menu = document.querySelector( '.pikat-menu a[href*="bagian=meja"]' );
	if ( ! menu ) {
		return;
	}

	$( document ).on( 'heartbeat-send', function ( kejadian, kiriman ) {
		kiriman.pikat_meja = 1;
	} );

	$( document ).on( 'heartbeat-tick', function ( kejadian, jawaban ) {
		const jumlah = parseInt( jawaban.pikat_meja, 10 );
		// Tidak ada jawaban kalau loginnya sudah habis.
		if ( isNaN( jumlah ) ) {
			return;
		}
		let angka = menu.querySelector( '.pikat-angka' );
		if ( ! jumlah ) {
			if ( angka ) {
				angka.remove();
			}
			return;
		}
		if ( ! angka ) {
			angka = document.createElement( 'span' );
			angka.className = 'pikat-angka';
			menu.append( ' ', angka );
		}
		angka.textContent = String( jumlah );
	} );
}( jQuery ) );
