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

/**
 * Memilih peminjam yang sudah ada, atau membuka isian peminjam baru. Tanpa berkas
 * ini keduanya langsung tampil, dan server menolak kalau dua-duanya diisi.
 */
( function () {
	const pilihan = document.getElementById( 'pikat-peminjam_id' );
	const saring = document.getElementById( 'pikat-saring-peminjam' );
	const tombol = document.getElementById( 'pikat-tombol-baru' );
	const tanggungan = document.getElementById( 'pikat-tanggungan' );
	const petunjuk = document.getElementById( 'pikat-petunjuk-peminjam' );
	const baris = document.getElementById( 'pikat-peminjam-baru' );
	// Tanpa pilihan berarti belum ada satu pun peminjam, jadi isian barunya selalu tampil.
	if ( ! pilihan || ! baris ) {
		return;
	}
	const nama = document.getElementById( 'pikat-peminjam-nama' );
	const isian = baris.querySelector( 'fieldset' );
	const semua = Array.from( pilihan.options );
	const teksBaru = tombol.textContent;

	function perlihatkanTanggungan() {
		const terpilih = pilihan.selectedOptions[ 0 ];
		tanggungan.textContent = ( ! pilihan.disabled && terpilih && terpilih.dataset.tanggungan ) || '';
	}

	function buka( baru ) {
		baris.hidden = ! baru;
		// Yang dinonaktifkan tidak ikut terkirim, jadi tidak mungkin terisi dua-duanya.
		isian.disabled = ! baru;
		nama.required = baru;
		pilihan.hidden = baru;
		pilihan.disabled = baru;
		pilihan.required = ! baru;
		saring.hidden = baru;
		tombol.textContent = baru ? tombol.dataset.pilih : teksBaru;
		perlihatkanTanggungan();
	}

	saring.addEventListener( 'input', function () {
		const kata = saring.value.trim().toLowerCase();
		const terpilih = pilihan.selectedOptions[ 0 ];
		// Yang sedang terpilih tetap ada, supaya pilihannya tidak berganti diam-diam.
		pilihan.replaceChildren( ...semua.filter( function ( satu ) {
			return satu === terpilih || '' === satu.value || satu.textContent.toLowerCase().includes( kata );
		} ) );
		// Saat isinya dibongkar, browser memilih sendiri pilihan lain. Tanpa baris ini alat bisa tercatat ke orang yang salah.
		terpilih.selected = true;
		perlihatkanTanggungan();
	} );
	pilihan.addEventListener( 'change', perlihatkanTanggungan );
	tombol.addEventListener( 'click', function () {
		buka( baris.hidden );
		( baris.hidden ? pilihan : nama ).focus();
	} );
	// Tombol Kembali di browser bisa memulihkan pilihan lama setelah halaman dimuat.
	window.addEventListener( 'pageshow', perlihatkanTanggungan );

	petunjuk.hidden = true;
	tombol.hidden = false;
	buka( '1' === baris.dataset.buka );
} )();
