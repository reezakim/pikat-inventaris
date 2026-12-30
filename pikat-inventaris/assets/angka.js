/**
 * Memperbarui angka di menu Meja dan Peminjam lewat Heartbeat, tanpa memuat ulang halaman
 * dan tanpa menyentuh form. Tanpa berkas ini angkanya tetap benar setiap kali halaman dibuka.
 */
( function ( $ ) {
	// Kunci di kiriman Heartbeat => menunya.
	const menu = {
		pikat_meja: document.querySelector( '.pikat-menu a[href*="bagian=meja"]' ),
		pikat_peminjam: document.querySelector( '.pikat-menu a[href*="bagian=peminjam"]' ),
	};

	function tulis( tautan, jumlah ) {
		let angka = tautan.querySelector( '.pikat-angka' );
		if ( ! jumlah ) {
			if ( angka ) {
				angka.remove();
			}
			return;
		}
		if ( ! angka ) {
			angka = document.createElement( 'span' );
			angka.className = 'pikat-angka';
			tautan.append( ' ', angka );
		}
		angka.textContent = String( jumlah );
	}

	$( document ).on( 'heartbeat-send', function ( kejadian, kiriman ) {
		for ( const kunci in menu ) {
			if ( menu[ kunci ] ) {
				kiriman[ kunci ] = 1;
			}
		}
	} );

	$( document ).on( 'heartbeat-tick', function ( kejadian, jawaban ) {
		for ( const kunci in menu ) {
			const jumlah = parseInt( jawaban[ kunci ], 10 );
			// Tidak ada jawaban kalau loginnya sudah habis.
			if ( menu[ kunci ] && ! isNaN( jumlah ) ) {
				tulis( menu[ kunci ], jumlah );
			}
		}
	} );
}( jQuery ) );
