/**
 * Mengecilkan foto di browser sebelum dikirim, karena foto HP biasanya melebihi
 * batas unggah server. Lokasi GPS juga sudah hilang sebelum meninggalkan HP.
 * Tanpa berkas ini form tetap bisa dipakai untuk foto yang cukup kecil.
 */
( function () {
	const pilihan = document.getElementById( 'pikat-foto' );
	const status = document.getElementById( 'pikat-foto-status' );
	if ( ! pilihan || ! status || ! window.createImageBitmap || ! window.DataTransfer ) {
		return;
	}
	const tombol = pilihan.form.querySelector( '[type="submit"]' );
	const batas = Number( pilihan.dataset.batas );
	const sisi = Number( pilihan.dataset.sisi );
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

	pilihan.addEventListener( 'change', async function () {
		const berkas = pilihan.files[ 0 ];
		const giliran = ++urutan;
		pilihan.setCustomValidity( '' );
		status.textContent = '';
		tombol.disabled = false;
		if ( ! berkas ) {
			return;
		}
		// Selama diolah belum boleh dikirim, supaya yang terkirim bukan foto aslinya.
		tombol.disabled = true;
		status.textContent = pilihan.dataset.proses;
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
			const wadah = new DataTransfer();
			wadah.items.add( hasil );
			pilihan.files = wadah.files;
		}
		tombol.disabled = false;
		if ( hasil.size > batas ) {
			pilihan.setCustomValidity( pilihan.dataset.besar );
			status.textContent = pilihan.dataset.besar;
		} else {
			status.textContent = pilihan.dataset.siap.replace( '%s', ukuran( hasil.size ) );
		}
	} );
} )();
