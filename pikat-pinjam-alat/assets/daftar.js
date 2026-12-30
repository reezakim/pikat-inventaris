/**
 * Satu kotak untuk mencentang pendaftar yang tidak perlu diperiksa. Tanpa berkas ini
 * kotaknya tersembunyi, dan pendaftar dicentang satu per satu.
 */
( function () {
	const semua = document.getElementById( 'pikat-centang-semua' );
	if ( ! semua ) {
		return;
	}
	const induk = semua.querySelector( 'input' );
	const pilihan = Array.from( document.querySelectorAll( 'input[name="pilih[]"]' ) );
	// Server menolak kalau lebih dari ini, jadi yang diambil hanya yang paling atas.
	const bersih = pilihan.filter( ( satu ) => ! satu.dataset.periksa ).slice( 0, Number( semua.dataset.paling ) );
	if ( ! bersih.length ) {
		return;
	}

	function sesuaikan() {
		const tercentang = bersih.filter( ( satu ) => satu.checked ).length;
		induk.checked = tercentang === bersih.length;
		induk.indeterminate = tercentang > 0 && ! induk.checked;
	}

	induk.addEventListener( 'change', function () {
		// Yang lain dilepas, supaya jumlahnya tidak lewat batas dan tidak ada yang ikut diam-diam.
		pilihan.forEach( function ( satu ) {
			satu.checked = induk.checked && bersih.includes( satu );
		} );
	} );
	pilihan.forEach( ( satu ) => satu.addEventListener( 'change', sesuaikan ) );
	// Tombol Kembali di browser bisa memulihkan centang lama setelah halaman dimuat.
	window.addEventListener( 'pageshow', sesuaikan );
	semua.hidden = false;
	sesuaikan();
} )();
