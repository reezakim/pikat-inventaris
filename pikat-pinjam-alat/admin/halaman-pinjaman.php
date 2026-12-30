<?php
/**
 * Meja: halaman utama petugas, beserta detail dan penyerahan pinjaman.
 */

namespace Pikat\Admin;

use Pikat\Jenis;
use Pikat\Kasus;
use Pikat\Penahanan;
use Pikat\Peminjam;
use Pikat\Penerimaan;
use Pikat\Pengajuan;
use Pikat\Pinjaman;
use Pikat\Status;
use Pikat\TambahWaktu;
use Pikat\Tempat;
use Pikat\TindakLanjut;
use Pikat\Unit;
use Pikat\Waktu;

use function Pikat\Publik\gambar_jenis;

defined( 'ABSPATH' ) || exit;

/** Status yang peminjamnya perlu dihubungi. */
const PERLU_DIHUBUNGI = array( 'terlambat', 'hilang' );

function halaman_pinjaman(): void {
	switch ( kata_alamat( 'tampil' ) ) {
		case 'serahkan':
			tampilkan_form_serahkan();
			break;
		case 'pengajuan':
			tampilkan_pengajuan( angka_alamat( 'id' ) );
			break;
		case 'tambah-waktu':
			tampilkan_tambah_waktu( angka_alamat( 'id' ) );
			break;
		case 'detail':
			tampilkan_detail_pinjaman( angka_alamat( 'id' ) );
			break;
		case 'terima':
			tampilkan_form_terima( angka_alamat( 'id' ) );
			break;
		case 'periksa':
			tampilkan_periksa( angka_alamat( 'id' ) );
			break;
		case 'tindak-lanjut':
			tampilkan_tindak_lanjut( angka_alamat( 'id' ) );
			break;
		case 'hilang':
			tampilkan_form_hilang( angka_alamat( 'id' ) );
			break;
		case 'tutup':
			tampilkan_form_tutup( angka_alamat( 'id' ) );
			break;
		default:
			tampilkan_daftar_pinjaman();
	}
}

/** Jawaban untuk "siapa membawa apa". */
function tampilkan_daftar_pinjaman(): void {
	$semua    = Pinjaman\yang_diurus();
	$menunggu = Pengajuan\menunggu();
	$minta    = TambahWaktu\menunggu();
	$habis    = array_column( Pengajuan\menunggu_diambil(), null, 'id' );
	$unit     = Pinjaman\hitungan( $semua );
	// Yang hanya berisi habis pakai tidak punya unit, jadi dihitung satu untuk tiap pengajuan.
	$tanpa_unit         = count( array_diff_key( $habis, array_flip( array_filter( array_column( Pinjaman\saring( $semua, 'disiapkan' ), 'pengajuan_id' ) ) ) ) );
	$unit['disiapkan'] += $tanpa_unit;
	$hitungan = array_filter( array( 'menunggu' => count( $menunggu ), 'tambah_waktu' => count( $minta ) ) + $unit );
	$saring   = kata_alamat( 'saring' );
	$saring   = isset( $hitungan[ $saring ] ) ? $saring : '';
	$cari     = teks_alamat( 'cari' );
	$daftar   = Pinjaman\saring( $semua, $saring, $cari );
	$diminta  = in_array( $saring, array( '', 'menunggu' ), true ) ? Pengajuan\cari( $menunggu, $cari ) : array();
	$minta    = in_array( $saring, array( '', 'tambah_waktu' ), true ) ? TambahWaktu\cari( $minta, $cari ) : array();
	$siap     = in_array( $saring, array( '', 'disiapkan' ), true ) ? pengajuan_siap( $semua, $daftar, $habis, $cari ) : array();
	?>
	<div class="pikat-judul">
		<h1><?php esc_html_e( 'Meja petugas', 'pikat-pinjam-alat' ); ?></h1>
		<?php tombol( alamat( 'meja', array( 'tampil' => 'serahkan' ) ), __( 'Serahkan alat', 'pikat-pinjam-alat' ), true ); ?>
	</div>
	<?php
	tampilkan_pesan();
	if ( ! $semua && ! $menunggu && ! $habis ) {
		daftar_kosong( __( 'Tidak ada alat yang sedang dibawa atau perlu dirapikan.', 'pikat-pinjam-alat' ), alamat( 'meja', array( 'tampil' => 'serahkan' ) ), __( 'Serahkan alat', 'pikat-pinjam-alat' ) );
		return;
	}

	// Pinjaman yang minta tambah waktu sudah terhitung di Sedang dibawa.
	/* translators: %d: jumlah unit. */
	$pilihan = array( '' => sprintf( __( 'Semua (%d)', 'pikat-pinjam-alat' ), count( $semua ) + count( $menunggu ) + $tanpa_unit ) );
	foreach ( $hitungan as $kode => $jumlah ) {
		$nama             = match ( $kode ) {
			'menunggu'     => Pengajuan\nama_status( $kode ),
			'tambah_waktu' => __( 'Minta tambah waktu', 'pikat-pinjam-alat' ),
			default        => Status\nama( $kode ),
		};
		$pilihan[ $kode ] = "$nama ($jumlah)";
	}
	echo '<div class="pikat-alat">';
	tampilkan_saringan( 'meja', $pilihan, $saring );
	kotak_cari( 'meja', $saring, $cari, __( 'Unit atau peminjam', 'pikat-pinjam-alat' ) );
	echo '</div>';
	if ( ! $daftar && ! $diminta && ! $minta && ! $siap ) {
		daftar_kosong( __( 'Tidak ada yang cocok.', 'pikat-pinjam-alat' ), alamat( 'meja' ), __( 'Tampilkan semua', 'pikat-pinjam-alat' ) );
		return;
	}
	tampilkan_meja( $daftar, $diminta, $minta, $siap );
}

/**
 * Satu baris untuk tiap pengajuan yang siap diambil, supaya alat dan habis pakainya tidak terpisah.
 *
 * @param object[] $semua  Hasil Pinjaman\yang_diurus().
 * @param object[] $daftar Yang lolos saringan dan pencarian.
 * @param object[] $habis  ID pengajuan => hasil Pengajuan\menunggu_diambil().
 * @return array<int, array{unit: object[], pengajuan: ?object}>
 */
function pengajuan_siap( array $semua, array $daftar, array $habis, string $cari ): array {
	$kelompok = static function ( array $unit ): array {
		$hasil = array();
		foreach ( Pinjaman\saring( $unit, 'disiapkan' ) as $satu ) {
			$hasil[ (int) $satu->pengajuan_id ][] = $satu;
		}
		return $hasil;
	};
	$lengkap  = $kelompok( $semua );
	$cocok    = $kelompok( $daftar );
	$hasil    = array();
	foreach ( $cocok as $id => $unit ) {
		// Yang tercampur ditampilkan utuh, walaupun yang cocok dengan pencarian hanya sebagian.
		$hasil[ $id ] = array( 'unit' => isset( $habis[ $id ] ) ? $lengkap[ $id ] : $unit, 'pengajuan' => $habis[ $id ] ?? null );
	}
	foreach ( Pengajuan\cari( $habis, $cari ) as $id => $pengajuan ) {
		$hasil[ $id ] ??= array( 'unit' => $lengkap[ $id ] ?? array(), 'pengajuan' => $pengajuan );
	}
	return $hasil;
}

/**
 * Orang yang menunggu atau membawa alat di kiri, unit yang perlu dirapikan di kanan.
 *
 * @param object[] $diminta Pengajuan yang menunggu keputusan.
 * @param object[] $minta   Permintaan tambah waktu yang menunggu keputusan.
 * @param array    $siap    Hasil pengajuan_siap().
 */
function tampilkan_meja( array $daftar, array $diminta, array $minta, array $siap ): void {
	$kelompok = array();
	foreach ( $daftar as $unit ) {
		$kelompok[ $unit->kode ][] = $unit;
	}
	$bahan   = bahan_meja( $kelompok );
	$bagian  = array_intersect_key(
		array(
			'terlambat' => __( 'Terlambat', 'pikat-pinjam-alat' ),
			'dipinjam'  => __( 'Sedang dibawa', 'pikat-pinjam-alat' ),
			'hilang'    => __( 'Dinyatakan hilang', 'pikat-pinjam-alat' ),
		),
		$kelompok
	);
	$rapikan = array_merge( $kelompok['perlu_dicek'] ?? array(), $kelompok['salah_tempat'] ?? array() );
	?>
	<div class="pikat-meja">
		<div>
			<?php if ( $diminta ) : ?>
			<section>
				<h2><?php echo esc_html( sprintf( '%s (%d)', Pengajuan\nama_status( 'menunggu' ), count( $diminta ) ) ); ?></h2>
				<?php
				foreach ( $diminta as $pengajuan ) {
					baris_menunggu( $pengajuan, $bahan );
				}
				?>
			</section>
			<?php endif; ?>
			<?php if ( $minta ) : ?>
			<section>
				<h2><?php echo esc_html( sprintf( '%s (%d)', __( 'Minta tambah waktu', 'pikat-pinjam-alat' ), count( $minta ) ) ); ?></h2>
				<?php
				foreach ( $minta as $satu ) {
					baris_tambah_waktu( $satu, $bahan );
				}
				?>
			</section>
			<?php endif; ?>
			<?php if ( $siap ) : ?>
			<section>
				<h2><?php echo esc_html( sprintf( '%s (%d)', Pengajuan\nama_status( 'siap' ), count( $siap ) ) ); ?></h2>
				<?php
				foreach ( $siap as $milik ) {
					baris_siap( $milik['unit'], $milik['pengajuan'], $bahan );
				}
				?>
			</section>
			<?php endif; ?>
			<?php if ( ! $bagian && ! $diminta && ! $minta && ! $siap ) : ?>
			<p class="pikat-redup"><?php esc_html_e( 'Tidak ada alat yang sedang dibawa.', 'pikat-pinjam-alat' ); ?></p>
			<?php endif; ?>
			<?php foreach ( $bagian as $kode => $judul ) : ?>
			<section>
				<h2><?php echo esc_html( sprintf( '%s (%d)', $judul, count( $kelompok[ $kode ] ) ) ); ?></h2>
				<?php
				foreach ( $kelompok[ $kode ] as $unit ) {
					baris_dibawa( $unit, $bahan );
				}
				?>
			</section>
			<?php endforeach; ?>
		</div>
		<?php if ( $rapikan ) : ?>
		<aside>
			<h2><?php echo esc_html( sprintf( '%s (%d)', __( 'Perlu dirapikan', 'pikat-pinjam-alat' ), count( $rapikan ) ) ); ?></h2>
			<?php
			foreach ( $rapikan as $unit ) {
				baris_dirapikan( $unit, $bahan );
			}
			?>
		</aside>
		<?php endif; ?>
	</div>
	<?php
}

/** Semuanya sekali ambil, supaya Meja yang ramai tidak menjalankan satu kueri per baris. */
function bahan_meja( array $kelompok ): array {
	$dihubungi = array_merge( ...array_map( static fn( $kode ) => $kelompok[ $kode ] ?? array(), PERLU_DIHUBUNGI ) );
	$jenis     = array_column( Jenis\daftar(), null, 'id' );
	_prime_post_caches( array_map( 'intval', array_filter( array_column( $jenis, 'foto_id' ) ) ), false );
	return array(
		'jenis'  => $jenis,
		'kontak' => TindakLanjut\terakhir( array_map( 'intval', array_column( $dihubungi, 'pinjaman_id' ) ) ),
		'belum'  => isset( $kelompok['perlu_dicek'] ) ? Penerimaan\semua_belum_beres() : array(),
	);
}

function gambar_unit( object $unit, array $jenis ): void {
	gambar_jenis( $jenis[ $unit->jenis_id ] ?? (object) array( 'nama' => $unit->nama, 'foto_id' => null ) );
}

/** Gambarnya milik jenis pertama yang diminta. */
function baris_menunggu( object $pengajuan, array $bahan ): void {
	$pertama = $pengajuan->isi[0];
	?>
	<div class="pikat-baris">
		<?php gambar_jenis( $bahan['jenis'][ $pertama->jenis_id ] ?? (object) array( 'nama' => $pertama->nama_jenis, 'foto_id' => null ) ); ?>
		<div>
			<p><strong><?php echo esc_html( $pengajuan->peminjam_nama ); ?></strong> <span class="pikat-redup"><?php echo esc_html( (string) $pengajuan->peminjam_kelompok ); ?></span></p>
			<p><?php echo esc_html( Pengajuan\ringkas_isi( $pengajuan->isi ) ); ?></p>
			<p class="pikat-redup"><?php echo esc_html( kalimat_keperluan( $pengajuan ) ); ?></p>
		</div>
		<?php tombol( alamat( 'meja', array( 'tampil' => 'pengajuan', 'id' => $pengajuan->id ) ), __( 'Tinjau', 'pikat-pinjam-alat' ), true ); ?>
	</div>
	<?php
}

function kalimat_keperluan( object $pengajuan ): string {
	return null === $pengajuan->tenggat_diminta
		/* translators: %s: keperluan. */
		? sprintf( __( 'Untuk %s', 'pikat-pinjam-alat' ), $pengajuan->keperluan )
		/* translators: 1: keperluan, 2: tenggat. */
		: sprintf( __( 'Untuk %1$s, kembali %2$s', 'pikat-pinjam-alat' ), $pengajuan->keperluan, Waktu\tampil_kalimat( $pengajuan->tenggat_diminta ) );
}

function baris_tambah_waktu( object $waktu, array $bahan ): void {
	?>
	<div class="pikat-baris">
		<?php gambar_unit( (object) array( 'jenis_id' => $waktu->jenis_id, 'nama' => $waktu->nama_unit ), $bahan['jenis'] ); ?>
		<div>
			<p><strong><?php echo esc_html( $waktu->peminjam_nama ); ?></strong> <span class="pikat-redup"><?php echo esc_html( (string) $waktu->peminjam_kelompok ); ?></span></p>
			<p><?php /* translators: 1: unit, 2: tenggat yang diminta. */ echo esc_html( sprintf( __( '%1$s, minta sampai %2$s', 'pikat-pinjam-alat' ), $waktu->nama_unit . ' ' . $waktu->nomor, Waktu\tampil_kalimat( $waktu->tenggat_diminta ) ) ); ?></p>
			<p class="pikat-redup"><?php echo esc_html( $waktu->alasan ); ?></p>
		</div>
		<?php tombol( alamat( 'meja', array( 'tampil' => 'tambah-waktu', 'id' => $waktu->id ) ), __( 'Tinjau', 'pikat-pinjam-alat' ), true ); ?>
	</div>
	<?php
}

/**
 * @param object[]    $milik     Unit yang disiapkan untuk satu pengajuan, diserahkan bersama. Kosong kalau hanya habis pakai.
 * @param object|null $pengajuan Terisi kalau ada habis pakai yang belum diambil.
 */
function baris_siap( array $milik, ?object $pengajuan, array $bahan ): void {
	$unit  = $milik[0] ?? null;
	$orang = $unit ?? $pengajuan;
	$habis = $pengajuan ? array_values( array_filter( $pengajuan->isi, 'Pikat\\Pengajuan\\belum_diambil' ) ) : array();
	$nomor = array();
	foreach ( $milik as $satu ) {
		$nomor[ $satu->nama ][] = $satu->nomor;
	}
	$barang = array_map( static fn( $nama, $daftar ) => $nama . ' ' . implode( ', ', $daftar ), array_keys( $nomor ), $nomor );
	if ( $habis ) {
		$barang[] = Pengajuan\ringkas_isi( $habis, 'jumlah_disetujui' );
	}
	?>
	<div class="pikat-baris">
		<?php gambar_unit( $unit ?? (object) array( 'jenis_id' => $habis[0]->jenis_id, 'nama' => $habis[0]->nama_jenis ), $bahan['jenis'] ); ?>
		<div>
			<p><strong><?php echo esc_html( $orang->peminjam_nama ); ?></strong> <span class="pikat-redup"><?php echo esc_html( (string) $orang->peminjam_kelompok ); ?></span></p>
			<p><?php echo esc_html( implode( '; ', $barang ) ); ?></p>
			<?php if ( $unit ) : ?>
			<p class="pikat-redup"><?php /* translators: %s: tenggat. */ echo esc_html( sprintf( $unit->tenggat <= Waktu\sekarang() ? __( 'Tenggat %s sudah lewat, isi yang baru saat diserahkan', 'pikat-pinjam-alat' ) : __( 'Kembali %s', 'pikat-pinjam-alat' ), Waktu\tampil_kalimat( $unit->tenggat ) ) ); ?></p>
			<?php else : ?>
			<p class="pikat-redup"><?php echo esc_html( kalimat_keperluan( $pengajuan ) ); ?></p>
			<?php endif; ?>
		</div>
		<?php tombol( alamat( 'meja', array( 'tampil' => 'pengajuan', 'id' => $unit->pengajuan_id ?? $pengajuan->id ) ), __( 'Serahkan', 'pikat-pinjam-alat' ), true ); ?>
	</div>
	<?php
}

/** Aksi selain Terima ada di detail, yang dibuka dari nama barangnya. */
function baris_dibawa( object $unit, array $bahan ): void {
	?>
	<div class="pikat-baris">
		<?php gambar_unit( $unit, $bahan['jenis'] ); ?>
		<div>
			<p><strong><?php echo esc_html( $unit->peminjam_nama ); ?></strong> <span class="pikat-redup"><?php echo esc_html( (string) $unit->peminjam_kelompok ); ?></span></p>
			<p><a href="<?php echo esc_url( alamat( 'meja', array( 'tampil' => 'detail', 'id' => $unit->pinjaman_id ) ) ); ?>"><?php echo esc_html( $unit->nama . ' ' . $unit->nomor ); ?></a></p>
			<p class="pikat-redup">
				<?php
				if ( in_array( $unit->kode, PERLU_DIHUBUNGI, true ) ) {
					label_status( $unit->kode );
					echo esc_html( ( 'terlambat' === $unit->kode ? ' ' . Waktu\lama_sejak( $unit->tenggat ) : '' ) . '. ' . kalimat_kontak( $bahan['kontak'][ (int) $unit->pinjaman_id ] ?? null ) );
				} else {
					/* translators: %s: tenggat. */
					echo esc_html( sprintf( __( 'Kembali %s', 'pikat-pinjam-alat' ), Waktu\tampil_kalimat( $unit->tenggat ) ) );
				}
				?>
			</p>
		</div>
		<?php tombol( alamat( 'meja', array( 'tampil' => 'terima', 'id' => $unit->pinjaman_id ) ), __( 'Terima', 'pikat-pinjam-alat' ), 'terlambat' === $unit->kode ); ?>
	</div>
	<?php
}

function baris_dirapikan( object $unit, array $bahan ): void {
	$dicek = 'perlu_dicek' === $unit->kode;
	$buka  = $dicek
		? alamat( 'meja', array( 'tampil' => 'detail', 'id' => $unit->pinjaman_id ) )
		: alamat( 'barang', array( 'tampil' => 'lihat', 'id' => $unit->id ) );
	?>
	<div class="pikat-baris">
		<?php gambar_unit( $unit, $bahan['jenis'] ); ?>
		<div>
			<p><strong><a href="<?php echo esc_url( $buka ); ?>"><?php echo esc_html( $unit->nomor ); ?></a></strong></p>
			<?php if ( $dicek ) : ?>
				<?php $belum = array_map( 'Pikat\\Penerimaan\\sebab', $bahan['belum'][ (int) $unit->pinjaman_id ] ?? array() ); ?>
			<p><?php echo esc_html( $belum ? implode( ', ', $belum ) : Status\nama( 'perlu_dicek' ) ); ?></p>
			<p class="pikat-redup"><?php /* translators: %s: nama peminjam. */ echo esc_html( sprintf( __( 'Dari %s', 'pikat-pinjam-alat' ), $unit->peminjam_nama ) ); ?></p>
			<?php else : ?>
			<p><?php /* translators: %s: nama tempat. */ echo esc_html( sprintf( __( 'Masih di %s', 'pikat-pinjam-alat' ), $unit->tempat_sekarang ) ); ?></p>
			<p class="pikat-redup"><?php /* translators: %s: nama tempat. */ echo esc_html( sprintf( __( 'Asalnya %s', 'pikat-pinjam-alat' ), $unit->tempat_asal ) ); ?></p>
			<?php endif; ?>
		</div>
		<?php
		if ( $dicek ) {
			tombol( alamat( 'meja', array( 'tampil' => 'periksa', 'id' => $unit->pinjaman_id ) ), __( 'Periksa', 'pikat-pinjam-alat' ) );
		} else {
			form_sudah_pulang( $unit, 'meja' );
		}
		?>
	</div>
	<?php
}

/** Langkah berikutnya menurut status pinjaman. Yang sudah selesai tidak punya langkah lagi. */
function tombol_lanjut( int $id, string $status, int $pengajuan_id ): void {
	if ( 'disiapkan' === $status ) {
		tombol( alamat( 'meja', array( 'tampil' => 'pengajuan', 'id' => $pengajuan_id ) ), __( 'Serahkan', 'pikat-pinjam-alat' ), true );
	} elseif ( in_array( $status, Penerimaan\BISA_DITERIMA, true ) ) {
		tombol( alamat( 'meja', array( 'tampil' => 'terima', 'id' => $id ) ), __( 'Terima', 'pikat-pinjam-alat' ), true );
	} elseif ( 'diterima' === $status ) {
		tombol( alamat( 'meja', array( 'tampil' => 'periksa', 'id' => $id ) ), __( 'Periksa', 'pikat-pinjam-alat' ), true );
	}
}

/** @param string $kembali Bagian yang dibuka setelahnya: meja atau barang. */
function form_sudah_pulang( object $unit, string $kembali ): void {
	buka_form( 'pikat_sudah_pulang', array( 'id' => $unit->id, 'kembali' => $kembali ) );
	printf( '<button type="submit" class="pikat-tombol">%s</button>', esc_html__( 'Sudah pulang', 'pikat-pinjam-alat' ) );
	tutup_form();
}

function tampilkan_form_serahkan(): void {
	$tersedia    = array_filter( Unit\daftar(), static fn( $u ) => 'tersedia' === Status\hitung( $u ) );
	$kelengkapan = Unit\semua_kelengkapan();
	$lama        = isian_lama( 'pikat_serahkan' );
	$peminjam    = Peminjam\daftar();
	$orang_baru  = $lama['peminjam'] ?? array();
	$terpilih    = (int) ( $lama['unit_id'] ?? 0 );
	?>
	<div class="pikat-halaman">
		<h1><?php esc_html_e( 'Serahkan alat', 'pikat-pinjam-alat' ); ?></h1>
		<?php tampilkan_pesan(); ?>

		<?php if ( ! $tersedia ) : ?>
			<p><?php esc_html_e( 'Belum ada unit yang tersedia. Tambahkan unit, atau selesaikan dulu pinjaman yang berjalan.', 'pikat-pinjam-alat' ); ?></p>
			<div class="pikat-deret">
				<?php
				tombol( alamat( 'barang' ), __( 'Buka daftar barang', 'pikat-pinjam-alat' ) );
				tombol( alamat( 'meja' ), __( 'Kembali ke Meja', 'pikat-pinjam-alat' ) );
				?>
			</div>
	</div>
			<?php
			return;
		endif;

		buka_form( 'pikat_serahkan' );
		?>
			<div class="pikat-isi">
				<label for="pikat-unit_id"><?php esc_html_e( 'Unit', 'pikat-pinjam-alat' ); ?></label>
				<select name="unit_id" id="pikat-unit_id" required>
					<option value=""><?php esc_html_e( 'Pilih unit', 'pikat-pinjam-alat' ); ?></option>
					<?php foreach ( $tersedia as $unit ) : ?>
					<option value="<?php echo (int) $unit->id; ?>" <?php selected( (int) $unit->id, $terpilih ); ?>><?php echo esc_html( $unit->nomor . ' - ' . $unit->nama ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="pikat-redup"><?php esc_html_e( 'Hanya unit yang Tersedia yang muncul di sini.', 'pikat-pinjam-alat' ); ?></p>
			</div>
			<?php if ( $peminjam ) : ?>
			<div class="pikat-isi">
				<label for="pikat-peminjam_id"><?php esc_html_e( 'Peminjam', 'pikat-pinjam-alat' ); ?></label>
				<?php // Kotak cari dan tombolnya butuh JavaScript, jadi baru ditampilkan oleh serahkan.js. ?>
				<input type="search" id="pikat-saring-peminjam" hidden autocomplete="off" placeholder="<?php esc_attr_e( 'Cari nama atau identitas', 'pikat-pinjam-alat' ); ?>" aria-label="<?php esc_attr_e( 'Cari nama atau identitas', 'pikat-pinjam-alat' ); ?>">
				<?php pilihan_peminjam( $peminjam, (int) ( $lama['peminjam_id'] ?? 0 ) ); ?>
				<button type="button" class="pikat-tombol" id="pikat-tombol-baru" hidden data-pilih="<?php esc_attr_e( 'Pilih yang sudah ada', 'pikat-pinjam-alat' ); ?>"><?php esc_html_e( '+ Peminjam baru', 'pikat-pinjam-alat' ); ?></button>
				<p id="pikat-tanggungan" role="status"></p>
				<p class="pikat-redup" id="pikat-petunjuk-peminjam"><?php esc_html_e( 'Kalau orangnya belum ada di daftar, biarkan kosong dan isi Peminjam baru di bawah.', 'pikat-pinjam-alat' ); ?></p>
			</div>
			<?php endif; ?>
			<div class="pikat-isi" id="pikat-peminjam-baru" data-buka="<?php echo ( $orang_baru['nama'] ?? '' ) !== '' ? '1' : ''; ?>">
				<fieldset>
					<legend><?php echo $peminjam ? esc_html__( 'Peminjam baru', 'pikat-pinjam-alat' ) : esc_html__( 'Peminjam', 'pikat-pinjam-alat' ); ?></legend>
					<?php foreach ( isian_data_peminjam() as $kunci => $satu ) : ?>
					<div class="pikat-isi">
						<label for="pikat-peminjam-<?php echo esc_attr( $kunci ); ?>"><?php echo esc_html( $satu['label'] ); ?></label>
						<?php
						// Wajib hanya kalau tidak ada pilihan lain. Selebihnya diatur serahkan.js dan diperiksa server.
						kotak_peminjam( $kunci, $satu, $orang_baru, 'nama' === $kunci && ! $peminjam );
						if ( 'nama' === $kunci ) {
							pilihan_nama_kembar( $orang_baru['nama'] ?? '', 0, true );
						}
						if ( 'identitas' === $kunci ) {
							tautan_pemilik_identitas( $orang_baru['identitas'] ?? '', 0 );
						}
						?>
					</div>
					<?php endforeach; ?>
				</fieldset>
			</div>
			<div class="pikat-isi">
				<label for="pikat-keperluan"><?php esc_html_e( 'Keperluan (opsional)', 'pikat-pinjam-alat' ); ?></label>
				<input type="text" id="pikat-keperluan" name="keperluan" maxlength="255" value="<?php echo esc_attr( $lama['keperluan'] ?? '' ); ?>">
			</div>
			<div class="pikat-isi">
				<label for="pikat-tenggat"><?php esc_html_e( 'Tenggat', 'pikat-pinjam-alat' ); ?></label>
				<input type="datetime-local" id="pikat-tenggat" name="tenggat" required value="<?php echo esc_attr( $lama['tenggat'] ?? '' ); ?>">
				<?php keterangan_zona(); ?>
			</div>
			<div class="pikat-isi">
				<span class="pikat-label"><?php esc_html_e( 'Kelengkapan yang dibawa', 'pikat-pinjam-alat' ); ?></span>
				<p id="pikat-pilih-dulu" hidden><?php esc_html_e( 'Pilih unit dulu untuk melihat kelengkapannya.', 'pikat-pinjam-alat' ); ?></p>
				<?php
				// Tanpa JavaScript semua unit tampil berjudul. Yang dipakai tetap hanya milik unit terpilih.
				foreach ( $tersedia as $unit ) {
					pilihan_kelengkapan( $unit, $kelengkapan[ (int) $unit->id ] ?? array(), (int) $unit->id === $terpilih ? $lama['kelengkapan'] : array() );
				}
				?>
				<p class="pikat-redup"><?php esc_html_e( 'Kurangi jumlahnya, atau isi 0, kalau ada yang tidak ikut dibawa. Hanya yang dibawa yang ditagih.', 'pikat-pinjam-alat' ); ?></p>
			</div>
			<div class="pikat-deret">
				<button type="submit" class="pikat-tombol pikat-utama"><?php esc_html_e( 'Serahkan', 'pikat-pinjam-alat' ); ?></button>
				<a class="pikat-tombol" href="<?php echo esc_url( alamat( 'meja' ) ); ?>"><?php esc_html_e( 'Batal', 'pikat-pinjam-alat' ); ?></a>
			</div>
		<?php tutup_form(); ?>
	</div>
	<?php
}

/**
 * @param array $lama     Jumlah yang tadi diisi petugas, kalau form gagal disimpan.
 * @param bool  $berjudul false kalau nomor unitnya sudah tertulis di atasnya.
 */
function pilihan_kelengkapan( object $unit, array $daftar, array $lama, bool $berjudul = true ): void {
	?>
	<fieldset class="pikat-kelengkapan" data-unit="<?php echo (int) $unit->id; ?>">
		<legend<?php echo $berjudul ? '' : ' class="pikat-sembunyi"'; ?>><?php echo esc_html( $unit->nomor ); ?></legend>
		<?php if ( ! $daftar ) : ?>
			<p><?php esc_html_e( 'Unit ini tanpa kelengkapan.', 'pikat-pinjam-alat' ); ?></p>
		<?php endif; ?>
		<?php foreach ( $daftar as $barang ) : ?>
		<label class="pikat-jumlah">
			<input type="number" required min="0" max="<?php echo (int) $barang->jumlah; ?>"
				name="kelengkapan[<?php echo (int) $unit->id; ?>][<?php echo (int) $barang->id; ?>]"
				value="<?php echo (int) ( $lama[ (int) $barang->id ] ?? $barang->jumlah ); ?>">
			<span><?php /* translators: 1: nama kelengkapan, 2: jumlah milik unit. */ echo esc_html( sprintf( __( '%1$s dari %2$d', 'pikat-pinjam-alat' ), $barang->nama, $barang->jumlah ) ); ?></span>
		</label>
		<?php endforeach; ?>
	</fieldset>
	<?php
}

function tampilkan_detail_pinjaman( int $id ): void {
	$pinjaman = Pinjaman\ambil( $id );
	if ( ! $pinjaman ) {
		tampilkan_tidak_ditemukan( __( 'Pinjaman tidak ditemukan.', 'pikat-pinjam-alat' ), alamat( 'meja' ) );
		return;
	}
	$barang = Pinjaman\kelengkapan( $id );
	$orang  = $pinjaman->peminjam_id ? Peminjam\ambil( (int) $pinjaman->peminjam_id ) : null;
	?>
	<div class="pikat-halaman">
		<h1><?php /* translators: %s: nomor unit. */ echo esc_html( sprintf( __( 'Pinjaman %s', 'pikat-pinjam-alat' ), $pinjaman->nomor ) ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<p class="pikat-kembali"><a href="<?php echo esc_url( alamat( 'meja' ) ); ?>"><?php esc_html_e( 'Kembali ke Meja', 'pikat-pinjam-alat' ); ?></a></p>

		<dl class="pikat-rincian">
			<?php
			baris_rincian( __( 'Status', 'pikat-pinjam-alat' ), static fn() => label_status( Status\hitung_pinjaman( $pinjaman ) ) );
			baris_rincian( __( 'Unit', 'pikat-pinjam-alat' ), $pinjaman->nomor . ' - ' . $pinjaman->nama_unit );
			// Nama yang tersalin saat diserahkan, walaupun data orangnya sudah diubah (O-4).
			baris_rincian( __( 'Peminjam', 'pikat-pinjam-alat' ), $pinjaman->peminjam_nama );
			baris_rincian( __( 'Identitas', 'pikat-pinjam-alat' ), $pinjaman->peminjam_identitas );
			if ( $orang ) {
				baris_rincian(
					__( 'Data peminjam', 'pikat-pinjam-alat' ),
					static fn() => printf( '<a href="%s">%s</a>', esc_url( alamat( 'peminjam', array( 'tampil' => 'lihat', 'id' => $orang->id ) ) ), esc_html( Peminjam\sebutan( $orang->nama, $orang->kelompok ) ) )
				);
			}
			baris_rincian( __( 'Keperluan', 'pikat-pinjam-alat' ), $pinjaman->keperluan );
			if ( $pinjaman->pengajuan_id ) {
				baris_rincian(
					__( 'Pengajuan', 'pikat-pinjam-alat' ),
					static fn() => printf( '<a href="%s">%s</a>', esc_url( alamat( 'meja', array( 'tampil' => 'pengajuan', 'id' => $pinjaman->pengajuan_id ) ) ), esc_html__( 'Buka pengajuannya', 'pikat-pinjam-alat' ) )
				);
				baris_rincian( __( 'Disiapkan', 'pikat-pinjam-alat' ), oleh( $pinjaman->disiapkan_pada, $pinjaman->disiapkan_oleh ) );
			}
			if ( $pinjaman->diserahkan_pada ) {
				baris_rincian( __( 'Diserahkan', 'pikat-pinjam-alat' ), oleh( $pinjaman->diserahkan_pada, $pinjaman->diserahkan_oleh ) );
			}
			baris_rincian( __( 'Tenggat', 'pikat-pinjam-alat' ), Waktu\tampil_lengkap( $pinjaman->tenggat ) );
			$minta = TambahWaktu\menunggu_untuk( $id );
			if ( $minta ) {
				baris_rincian(
					__( 'Minta tambah waktu', 'pikat-pinjam-alat' ),
					static fn() => printf( '<a href="%s">%s</a>', esc_url( alamat( 'meja', array( 'tampil' => 'tambah-waktu', 'id' => $minta->id ) ) ), /* translators: %s: tenggat. */ esc_html( sprintf( __( 'Sampai %s. Tinjau', 'pikat-pinjam-alat' ), Waktu\tampil_kalimat( $minta->tenggat_diminta ) ) ) )
				);
			}
			if ( $pinjaman->hilang_pada ) {
				// Tetap tampil setelah unitnya ditemukan (A-28).
				baris_rincian( __( 'Dinyatakan hilang', 'pikat-pinjam-alat' ), oleh( $pinjaman->hilang_pada, $pinjaman->hilang_oleh ) );
				baris_rincian( __( 'Alasan hilang', 'pikat-pinjam-alat' ), $pinjaman->hilang_alasan );
			}
			if ( $pinjaman->dilepas_pada ) {
				baris_rincian( __( 'Penahanan dilepas', 'pikat-pinjam-alat' ), oleh( $pinjaman->dilepas_pada, $pinjaman->dilepas_oleh ) . "\n" . $pinjaman->alasan_dilepas );
			}
			if ( $pinjaman->diterima_pada ) {
				baris_rincian( __( 'Diterima', 'pikat-pinjam-alat' ), oleh( $pinjaman->diterima_pada, $pinjaman->diterima_oleh ) );
				baris_rincian( __( 'Diterima di', 'pikat-pinjam-alat' ), Tempat\ambil( (int) $pinjaman->diterima_di )->nama ?? null );
				// Dinilai dari waktu diterima, bukan waktu diperiksa (A-17).
				baris_rincian( __( 'Ketepatan', 'pikat-pinjam-alat' ), Status\terlambat( $pinjaman->tenggat, $pinjaman->diterima_pada ) ? __( 'Terlambat', 'pikat-pinjam-alat' ) : __( 'Tepat waktu', 'pikat-pinjam-alat' ) );
			}
			$sanksi = $pinjaman->diterima_pada ? Penahanan\sanksi_pinjaman( $id ) : null;
			if ( $sanksi ) {
				/* translators: %s: waktu. */
				baris_rincian( __( 'Sanksi', 'pikat-pinjam-alat' ), sprintf( __( 'Belum bisa mengajukan sampai %s', 'pikat-pinjam-alat' ), Waktu\tampil_lengkap( $sanksi->sampai ) ) );
				if ( $sanksi->dicabut_pada ) {
					baris_rincian( __( 'Sanksi dicabut', 'pikat-pinjam-alat' ), oleh( $sanksi->dicabut_pada, $sanksi->dicabut_oleh ) . "\n" . $sanksi->alasan_cabut );
				}
			}
			if ( $pinjaman->diperiksa_pada ) {
				baris_rincian( __( 'Diperiksa', 'pikat-pinjam-alat' ), oleh( $pinjaman->diperiksa_pada, $pinjaman->diperiksa_oleh ) );
				baris_rincian( __( 'Hasil periksa', 'pikat-pinjam-alat' ), 'layak' === $pinjaman->hasil_periksa ? __( 'Layak', 'pikat-pinjam-alat' ) : __( 'Rusak', 'pikat-pinjam-alat' ) );
				$kasus = Kasus\milik_pinjaman( $id );
				if ( $kasus ) {
					baris_rincian(
						__( 'Kerusakan', 'pikat-pinjam-alat' ),
						static fn() => printf( '<a href="%s">%s</a>', esc_url( alamat_kasus( (int) $kasus->id ) ), esc_html__( 'Buka laporan kerusakan', 'pikat-pinjam-alat' ) )
					);
				}
			}
			baris_rincian( 'dibatalkan' === $pinjaman->status ? __( 'Alasan batal', 'pikat-pinjam-alat' ) : __( 'Catatan', 'pikat-pinjam-alat' ), $pinjaman->catatan );
			?>
		</dl>
		<div class="pikat-deret"><?php tombol_lanjut( $id, $pinjaman->status, (int) $pinjaman->pengajuan_id ); ?></div>

		<h2><?php esc_html_e( 'Kelengkapan yang dibawa', 'pikat-pinjam-alat' ); ?></h2>
		<?php if ( null === $pinjaman->diserahkan_pada ) : ?>
			<p><?php esc_html_e( 'Unitnya belum pernah diserahkan. Kelengkapan baru dicatat saat diserahkan.', 'pikat-pinjam-alat' ); ?></p>
		<?php elseif ( ! $barang ) : ?>
			<p><?php esc_html_e( 'Tidak ada kelengkapan yang dibawa.', 'pikat-pinjam-alat' ); ?></p>
		<?php else : ?>
		<ul class="pikat-poin">
			<?php foreach ( $barang as $satu ) : ?>
			<li>
				<?php
				// Pinjaman yang dibatalkan tidak pernah diterima, jadi keadaan barangnya tidak berarti.
				$keadaan = 'dibatalkan' === $pinjaman->status ? '' : ': ' . keadaan_barang( $satu );
				echo esc_html( sprintf( '%s (%d)%s', $satu->nama, $satu->jumlah_diserahkan, $keadaan ) );
				if ( $satu->catatan ) {
					echo '<br><span class="pikat-redup">' . nl2br( esc_html( $satu->catatan ) ) . '</span>';
				}
				?>
			</li>
			<?php endforeach; ?>
		</ul>
		<?php endif; ?>

		<?php
		if ( in_array( $pinjaman->status, TindakLanjut\BISA_DITINDAKLANJUTI, true ) ) {
			echo '<h2>' . esc_html__( 'Tindak lanjut', 'pikat-pinjam-alat' ) . '</h2>';
			tampilkan_riwayat_tindak_lanjut( $id );
			echo '<p>';
			tombol( alamat( 'meja', array( 'tampil' => 'tindak-lanjut', 'id' => $id ) ), __( 'Tindak lanjut', 'pikat-pinjam-alat' ) );
			echo '</p>';
		}
		if ( ! $orang ) {
			tampilkan_form_hubungkan( $id );
		}
		if ( 'dipinjam' === $pinjaman->status ) {
			tampilkan_form_tenggat( $pinjaman );
			?>
			<h2><?php esc_html_e( 'Unit tidak kembali', 'pikat-pinjam-alat' ); ?></h2>
			<p><?php esc_html_e( 'Kalau peminjamnya sudah dihubungi dan unitnya memang tidak ketemu.', 'pikat-pinjam-alat' ); ?></p>
			<p><?php tombol( alamat( 'meja', array( 'tampil' => 'hilang', 'id' => $id ) ), __( 'Nyatakan hilang', 'pikat-pinjam-alat' ) ); ?></p>
			<?php
			tampilkan_form_alasan( 'pikat_batalkan', $id, __( 'Batalkan pinjaman', 'pikat-pinjam-alat' ), __( 'Hanya untuk salah catat, misalnya salah memilih unit. Kalau alatnya sudah kembali, jangan dibatalkan. Pinjaman yang dibatalkan tidak bisa dibuka lagi.', 'pikat-pinjam-alat' ), __( 'Batalkan pinjaman', 'pikat-pinjam-alat' ) );
		}
		if ( 'disiapkan' === $pinjaman->status ) {
			tampilkan_form_alasan( 'pikat_batalkan', $id, __( 'Tidak jadi diambil', 'pikat-pinjam-alat' ), __( 'Unit ini dilepas dan bisa dipinjam orang lain. Unit lain di pengajuan yang sama tidak ikut.', 'pikat-pinjam-alat' ), __( 'Lepas unit', 'pikat-pinjam-alat' ) );
		}
		?>
	</div>
	<?php
}

/** Hanya untuk pinjaman dari sebelum ada data peminjam (O-5). */
function tampilkan_form_hubungkan( int $id ): void {
	$daftar = Peminjam\daftar();
	?>
	<h2><?php esc_html_e( 'Hubungkan ke data peminjam', 'pikat-pinjam-alat' ); ?></h2>
	<p><?php esc_html_e( 'Pinjaman ini dibuat sebelum ada data peminjam. Pastikan orangnya benar, karena hubungannya tidak bisa diganti. Nama di pinjaman ini tidak ikut berubah.', 'pikat-pinjam-alat' ); ?></p>
	<?php
	buka_form( 'pikat_hubungkan_peminjam', array( 'id' => $id ) );
	if ( $daftar ) {
		echo '<div class="pikat-isi"><label for="pikat-peminjam_id">' . esc_html__( 'Peminjam', 'pikat-pinjam-alat' ) . '</label>';
		pilihan_peminjam( $daftar, 0 );
		echo '</div>';
		printf( '<p><button type="submit" class="pikat-tombol">%s</button></p>', esc_html__( 'Hubungkan', 'pikat-pinjam-alat' ) );
	} else {
		echo '<p>';
		tombol( alamat( 'peminjam', array( 'tampil' => 'tambah' ) ), __( 'Tambah peminjam dulu', 'pikat-pinjam-alat' ) );
		echo '</p>';
	}
	tutup_form();
}

/** Halaman tersendiri yang menampilkan peminjamnya, supaya petugas menghubunginya dulu. */
function tampilkan_form_hilang( int $id ): void {
	$pinjaman = pinjaman_berstatus( $id, 'dipinjam' );
	if ( ! $pinjaman ) {
		return;
	}
	$lama = isian_lama( 'pikat_nyatakan_hilang' );
	?>
	<div class="pikat-halaman">
		<h1><?php /* translators: %s: nomor unit. */ echo esc_html( sprintf( __( 'Nyatakan %s hilang?', 'pikat-pinjam-alat' ), $pinjaman->nomor ) ); ?></h1>
		<?php tampilkan_pesan(); ?>
		<p><?php esc_html_e( 'Hubungi dulu peminjamnya. Setelah dinyatakan hilang, pinjaman ini tidak bisa dibatalkan dan tenggatnya tidak bisa diubah. Kalau unitnya ketemu, tekan Terima seperti biasa.', 'pikat-pinjam-alat' ); ?></p>

		<dl class="pikat-rincian">
			<?php
			baris_rincian( __( 'Status', 'pikat-pinjam-alat' ), static fn() => label_status( Status\hitung_pinjaman( $pinjaman ) ) );
			baris_rincian( __( 'Peminjam', 'pikat-pinjam-alat' ), $pinjaman->peminjam_nama );
			baris_rincian( __( 'Identitas', 'pikat-pinjam-alat' ), $pinjaman->peminjam_identitas );
			baris_rincian( __( 'Keperluan', 'pikat-pinjam-alat' ), $pinjaman->keperluan );
			baris_rincian( __( 'Tenggat', 'pikat-pinjam-alat' ), Waktu\tampil_lengkap( $pinjaman->tenggat ) );
			?>
		</dl>

		<h2><?php esc_html_e( 'Usaha menghubungi', 'pikat-pinjam-alat' ); ?></h2>
		<?php tampilkan_riwayat_tindak_lanjut( $id ); ?>
		<p><?php tombol( alamat( 'meja', array( 'tampil' => 'tindak-lanjut', 'id' => $id ) ), __( 'Tindak lanjut', 'pikat-pinjam-alat' ) ); ?></p>

		<?php buka_form( 'pikat_nyatakan_hilang', array( 'id' => $id ) ); ?>
			<div class="pikat-isi">
				<label for="pikat-alasan"><?php esc_html_e( 'Alasan', 'pikat-pinjam-alat' ); ?></label>
				<input type="text" id="pikat-alasan" name="alasan" maxlength="500" required value="<?php echo esc_attr( $lama['alasan'] ?? '' ); ?>">
			</div>
			<div class="pikat-deret">
				<button type="submit" class="pikat-tombol pikat-bahaya"><?php esc_html_e( 'Ya, nyatakan hilang', 'pikat-pinjam-alat' ); ?></button>
				<?php tombol( alamat( 'meja', array( 'tampil' => 'detail', 'id' => $id ) ), __( 'Tidak jadi', 'pikat-pinjam-alat' ) ); ?>
			</div>
		<?php tutup_form(); ?>
	</div>
	<?php
}

function tampilkan_form_tenggat( object $pinjaman ): void {
	$lama = isian_lama( 'pikat_ubah_tenggat' );
	?>
	<h2><?php esc_html_e( 'Ubah tenggat', 'pikat-pinjam-alat' ); ?></h2>
	<?php buka_form( 'pikat_ubah_tenggat', array( 'id' => $pinjaman->id ) ); ?>
		<div class="pikat-isi">
			<label for="pikat-tenggat"><?php esc_html_e( 'Tenggat baru', 'pikat-pinjam-alat' ); ?></label>
			<input type="datetime-local" id="pikat-tenggat" name="tenggat" required value="<?php echo esc_attr( $lama['tenggat'] ?? Waktu\untuk_form( $pinjaman->tenggat ) ); ?>">
		</div>
		<?php keterangan_zona(); ?>
		<p><button type="submit" class="pikat-tombol"><?php esc_html_e( 'Simpan tenggat', 'pikat-pinjam-alat' ); ?></button></p>
	<?php
	tutup_form();
}
