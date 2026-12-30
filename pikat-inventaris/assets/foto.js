/**
 * Mengecilkan foto di browser sebelum dikirim, karena foto HP biasanya melebihi
 * batas unggah server. Lokasi GPS juga sudah hilang sebelum meninggalkan HP.
 * Pratinjaunya juga ditampilkan di sini. Tanpa berkas ini form tetap bisa dipakai untuk foto yang cukup kecil.
 */
( function () {
	const wadah = document.getElementById( 'pikat-pilih-foto' );
	const status = document.getElementById( 'pikat-foto-status' );
	const pratinjau = document.getElementById( 'pikat-pratinjau' );
	if ( ! wadah || ! status || ! pratinjau || ! window.createImageBitmap || ! window.DataTransfer ) {
		return;
	}
	const semua = Array.from( wadah.querySelectorAll( 'input[type="file"]' ) );
	const tombol = semua[ 0 ].form.querySelector( '[type="submit"]' );
	const teks = wadah.dataset;
	const batas = Number( teks.batas );
	const sisi = Number( teks.sisi );
	const semula = Array.from( pratinjau.childNodes );
	const tersembunyi = pratinjau.hidden;
	let alamat = '';
	let urutan = 0;

	function ukuran( byte ) {
		return byte < 1048576 ? Math.ceil( byte / 1024 ) + ' KB' : ( byte / 1048576 ).toFixed( 1 ) + ' MB';
	}

	async function kecilkan( berkas ) {
		const gambar = await createImageBitmap( berkas, { imageOrientation: 'from-image' } );
		const skala = Math.min( 1, sisi / Math.max( gambar.width, gambar.height ) );
		const kanvas = document.createElement( 'canvas' );
		kanvas.width = Math.max( 1, Math.round( gambar.width * skala ) );
		kanvas.height = Math.max( 1, Math.round( gambar.height * skala ) );
		const gambarkan = kanvas.getContext( '2d' );
		// JPEG tidak punya bagian tembus pandang, tanpa ini hasilnya hitam.
		gambarkan.fillStyle = '#fff';
		gambarkan.fillRect( 0, 0, kanvas.width, kanvas.height );
		gambarkan.drawImage( gambar, 0, 0, kanvas.width, kanvas.height );
		gambar.close();
		const hasil = await new Promise( function ( selesai ) {
			kanvas.toBlob( selesai, 'image/jpeg', 0.85 );
		} );
		return hasil ? new File( [ hasil ], 'foto.jpg', { type: 'image/jpeg' } ) : berkas;
	}

	/** Kosong berarti kembali ke gambar yang tersimpan. */
	function perlihatkan( berkas ) {
		URL.revokeObjectURL( alamat );
		if ( ! berkas ) {
			pratinjau.replaceChildren( ...semula );
			pratinjau.hidden = tersembunyi;
			return;
		}
		alamat = URL.createObjectURL( berkas );
		const bingkai = document.createElement( 'span' );
		const gambar = document.createElement( 'img' );
		bingkai.className = 'pikat-gambar';
		gambar.alt = '';
		// Browser tidak bisa membukanya, misalnya HEIC di Chrome.
		gambar.onerror = function () {
			perlihatkan( null );
		};
		gambar.src = alamat;
		bingkai.append( gambar );
		pratinjau.replaceChildren( bingkai );
		pratinjau.hidden = false;
	}

	async function pilih( pilihan ) {
		// Kamera dan galeri bergantian, karena sekali kirim hanya satu foto.
		semua.forEach( function ( satu ) {
			satu.setCustomValidity( '' );
			if ( satu !== pilihan ) {
				satu.value = '';
			}
		} );
		const berkas = pilihan.files[ 0 ];
		const giliran = ++urutan;
		status.textContent = '';
		tombol.disabled = false;
		if ( ! berkas ) {
			perlihatkan( null );
			return;
		}
		// Selama diolah belum boleh dikirim, supaya yang terkirim bukan foto aslinya.
		tombol.disabled = true;
		status.textContent = teks.proses;
		let hasil = berkas;
		try {
			hasil = await kecilkan( berkas );
		} catch ( e ) {
			// Browser tidak bisa membukanya. Server yang memeriksa dan menjelaskan.
		}
		// Petugas sudah memilih foto lain selagi yang ini diolah.
		if ( giliran !== urutan ) {
			return;
		}
		if ( hasil !== berkas ) {
			const kiriman = new DataTransfer();
			kiriman.items.add( hasil );
			pilihan.files = kiriman.files;
		}
		perlihatkan( hasil );
		tombol.disabled = false;
		if ( hasil.size > batas ) {
			pilihan.setCustomValidity( teks.besar );
			status.textContent = teks.besar;
		} else {
			status.textContent = teks.siap.replace( '%s', ukuran( hasil.size ) );
		}
	}

	semua.forEach( function ( satu ) {
		satu.addEventListener( 'change', function () {
			pilih( satu );
		} );
	} );
	wadah.classList.add( 'pikat-hidup' );
} )();
