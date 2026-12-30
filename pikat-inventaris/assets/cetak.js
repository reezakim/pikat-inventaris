// Tombolnya baru tampil kalau bisa dipakai. Tanpa JavaScript, caranya sudah ditulis di sebelahnya.
( function () {
	const tombol = document.getElementById( 'pikat-cetak' );
	if ( tombol ) {
		tombol.hidden = false;
		tombol.addEventListener( 'click', () => window.print() );
	}
}() );
