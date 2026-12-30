<?php
/**
 * Saran teks untuk kebijakan privasi situs, di Pengaturan > Privasi.
 */

namespace Pikat\Privasi;

defined( 'ABSPATH' ) || exit;

/** WordPress hanya menampilkannya sebagai saran. Admin yang memutuskan memakainya atau tidak. */
function sarankan(): void {
	wp_add_privacy_policy_content( 'PIKAT Inventaris', wp_kses_post( teks() ) );
}

function teks(): string {
	$paragraf = array(
		__( 'Saat kamu meminjam barang, kami menyimpan nama, nomor identitas, kelompok atau kelas, nomor WhatsApp, email, dan keperluanmu. Kami juga menyimpan barang yang kamu bawa, waktu pinjam dan kembalinya, serta catatan petugas tentang peminjaman itu.', 'pikat-inventaris' ),
		__( 'Data ini dipakai untuk mengetahui siapa yang membawa barang dan menghubungimu soal pengembaliannya. Yang bisa melihatnya hanya petugas dan penanggung jawab. Datanya disimpan di database situs ini dan tidak dipakai untuk iklan atau pelacakan.', 'pikat-inventaris' ),
		__( 'Kalau barangnya kembali dalam keadaan rusak, petugas bisa menyimpan foto kerusakannya. Foto itu hanya bisa dibuka petugas dan penanggung jawab.', 'pikat-inventaris' ),
		__( 'Kami bisa mengirim email tentang pengajuan, tenggat, dan keterlambatan. Petugas juga bisa menghubungimu lewat WhatsApp. Saat itu, nomormu dan isi pesannya dikirim ke WhatsApp dan mengikuti kebijakan privasi mereka.', 'pikat-inventaris' ),
		__( 'Riwayat peminjaman tetap tersimpan setelah barang kembali, juga setelah akunmu dihapus. Hubungi kami kalau kamu ingin melihat atau membetulkan datamu.', 'pikat-inventaris' ),
	);
	return '<p class="privacy-policy-tutorial">' . esc_html__( 'Sesuaikan dengan aturan di tempatmu, terutama berapa lama datanya disimpan dan siapa yang bisa dihubungi.', 'pikat-inventaris' ) . '</p>'
		. '<p>' . implode( '</p><p>', array_map( 'esc_html', $paragraf ) ) . '</p>';
}
