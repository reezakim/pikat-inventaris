/**
 * Menampilkan kelengkapan milik unit yang dipilih saja. Yang lain dinonaktifkan
 * supaya tidak ikut terkirim. Tanpa berkas ini form tetap bisa dipakai.
 */
( function () {
	const pilihan = document.getElementById( 'pikat-unit_id' );
	const ajakan = document.getElementById( 'pikat-pilih-dulu' );
	const kelompok = document.querySelectorAll( '.pikat-kelengkapan' );
	if ( ! pilihan || ! ajakan ) {
		return;
	}

	function perbarui() {
		kelompok.forEach( function ( satu ) {
			const cocok = satu.dataset.unit === pilihan.value;
			satu.hidden = ! cocok;
			satu.disabled = ! cocok;
		} );
		ajakan.hidden = '' !== pilihan.value;
	}

	pilihan.addEventListener( 'change', perbarui );
	// Tombol Kembali di browser bisa memulihkan pilihan lama setelah halaman dimuat.
	window.addEventListener( 'pageshow', perbarui );
	perbarui();
} )();
