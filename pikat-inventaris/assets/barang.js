/**
 * Tambah dan hapus baris kelengkapan, dan memperlihatkan nomor yang akan jadi.
 * Tanpa berkas ini form tetap bisa dipakai: baris kosongnya sudah tersedia.
 */
( function () {
	const daftar = document.getElementById( 'pikat-daftar-keping' );
	const tambah = document.getElementById( 'pikat-tambah-keping' );
	if ( ! daftar || ! tambah ) {
		return;
	}
	const contoh = daftar.lastElementChild.cloneNode( true );
	let berikut = daftar.children.length;

	function kosong( baris ) {
		return '' === baris.querySelector( 'input' ).value.trim();
	}

	function hidupkan( baris ) {
		const hapus = baris.querySelector( 'button' );
		hapus.hidden = false;
		hapus.addEventListener( 'click', function () {
			const tujuan = baris.nextElementSibling || baris.previousElementSibling;
			baris.remove();
			// Fokusnya dipindah, supaya pengguna keyboard tidak terlempar ke awal halaman.
			( tujuan ? tujuan.querySelector( 'input' ) : tambah ).focus();
		} );
	}

	tambah.addEventListener( 'click', function () {
		const baris = contoh.cloneNode( true );
		baris.querySelectorAll( 'input' ).forEach( function ( isian ) {
			isian.name = isian.name.replace( /\[\d+\]/, '[' + berikut + ']' );
		} );
		baris.querySelectorAll( '[aria-label]' ).forEach( function ( satu ) {
			satu.setAttribute( 'aria-label', satu.getAttribute( 'aria-label' ).replace( /\d+$/, berikut + 1 ) );
		} );
		berikut++;
		hidupkan( baris );
		daftar.append( baris );
		baris.querySelector( 'input' ).focus();
	} );

	// Cukup satu baris kosong, karena sekarang ada tombol untuk menambahnya.
	Array.from( daftar.children ).filter( kosong ).slice( 1 ).forEach( function ( baris ) {
		baris.remove();
	} );
	Array.from( daftar.children ).forEach( hidupkan );
	tambah.hidden = false;
	document.getElementById( 'pikat-petunjuk-keping' ).hidden = true;
} )();

( function () {
	const jumlah = document.getElementById( 'pikat-jumlah_unit' );
	const nomor = document.getElementById( 'pikat-nomor' );
	const petunjuk = document.getElementById( 'pikat-nomor-jadi' );
	if ( ! jumlah || ! nomor || ! petunjuk ) {
		return;
	}
	const tempat = document.getElementById( 'pikat-tempat_asal_id' );
	const simpan = document.getElementById( 'pikat-simpan' );
	const teksPetunjuk = petunjuk.textContent;
	const teksSimpan = simpan && simpan.textContent;

	function perbarui() {
		const banyak = Number( jumlah.value ) || 0;
		const cocok = nomor.value.trim().match( /^(.*?)(\d{1,15})$/ );
		// Aturan sebenarnya ada di Unit\nomor_berurutan(). Ini hanya memperlihatkannya lebih awal.
		petunjuk.textContent = banyak > 1 && cocok
			? petunjuk.dataset.jadi
				.replace( '%1$s', () => cocok[ 0 ] )
				.replace( '%2$s', () => cocok[ 1 ] + String( Number( cocok[ 2 ] ) + banyak - 1 ).padStart( cocok[ 2 ].length, '0' ) )
			: teksPetunjuk;
		if ( simpan ) {
			nomor.required = banyak > 0;
			tempat.required = banyak > 0;
			simpan.textContent = banyak > 0 ? simpan.dataset.banyak.replace( '%d', banyak ) : teksSimpan;
		}
	}

	jumlah.addEventListener( 'input', perbarui );
	nomor.addEventListener( 'input', perbarui );
	// Tombol Kembali di browser bisa memulihkan isian lama setelah halaman dimuat.
	window.addEventListener( 'pageshow', perbarui );
	perbarui();
} )();

/**
 * Hanya menampilkan isian milik cara catat yang dipilih. Yang lain dinonaktifkan supaya
 * tidak terkirim, dan isian wajib yang tersembunyi tidak menghalangi tombol simpan.
 */
( function () {
	const cara = document.getElementById( 'pikat-cara-catat' );
	if ( ! cara ) {
		return;
	}
	const satuan = document.getElementById( 'pikat-satuan' );
	const jumlah = document.getElementById( 'pikat-jumlah_unit' );
	const simpan = document.getElementById( 'pikat-simpan' );

	function perbarui() {
		const terpilih = cara.querySelector( 'input:checked' ).value;
		document.querySelectorAll( '[data-cara]' ).forEach( function ( bagian ) {
			const cocok = bagian.dataset.cara === terpilih;
			bagian.hidden = ! cocok;
			bagian.querySelectorAll( 'input, select, textarea' ).forEach( function ( isian ) {
				isian.disabled = ! cocok;
			} );
		} );
		satuan.required = 'jumlah' === terpilih;
		if ( 'jumlah' === terpilih ) {
			simpan.textContent = simpan.dataset.satu;
		} else if ( jumlah ) {
			// Tulisan tombolnya mengikuti jumlah unit, dan yang mengurusnya bagian di atas.
			jumlah.dispatchEvent( new Event( 'input' ) );
		}
	}

	cara.addEventListener( 'change', perbarui );
	window.addEventListener( 'pageshow', perbarui );
	perbarui();
} )();
