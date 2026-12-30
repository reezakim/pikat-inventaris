/**
 * Di halaman Periksa, isian kerusakan hanya tampil dan wajib kalau yang dipilih Rusak.
 * Tanpa berkas ini semuanya tampil dengan judul "Kalau rusak", dan server yang memeriksa.
 */
( function () {
	const wadah = document.getElementById( 'pikat-kalau-rusak' );
	if ( ! wadah ) {
		return;
	}
	const hasil = Array.from( wadah.form.querySelectorAll( 'input[name="hasil"]' ) );
	const wajib = wadah.querySelectorAll( '[name="kerusakan"], [name="penyebab"]' );

	function sesuaikan() {
		const rusak = hasil.some( function ( satu ) {
			return satu.checked && 'rusak' === satu.value;
		} );
		wadah.hidden = ! rusak;
		// Isian yang tersembunyi dan tidak sah membuat tombol simpannya diam tanpa penjelasan.
		wadah.disabled = ! rusak;
		wajib.forEach( function ( satu ) {
			satu.required = rusak;
		} );
	}

	hasil.forEach( function ( satu ) {
		satu.addEventListener( 'change', sesuaikan );
	} );
	// Browser mengembalikan pilihan lama saat petugas menekan Kembali.
	window.addEventListener( 'pageshow', sesuaikan );
	sesuaikan();
} )();
