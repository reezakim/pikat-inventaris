# PIKAT Inventaris

Plugin WordPress untuk mencatat siapa membawa alat apa, kembali di mana, dan kelengkapannya masih utuh atau tidak. Dibuat untuk lab, himpunan, UKM kampus, dan bengkel sekolah. Bukan untuk rental atau usaha sewa.

Unit yang kembali tidak bisa dipinjam lagi sebelum kelengkapannya, misalnya adaptor dan kabel, beres dan unitnya diperiksa petugas.

Butuh WordPress 6.4 dan PHP 8.1, atau yang lebih baru. Tampilannya berbahasa Indonesia.

## Memasang dari zip

1. Buat zip-nya dengan `bin/buat-zip.sh`. Hasilnya ada di folder `rilis/`.
2. Di dashboard WordPress, buka Plugin > Tambah Plugin > Unggah Plugin, pilih zip-nya, lalu aktifkan.
3. Buka menu PIKAT dan tekan **Buka PIKAT**.

Zip dibuat dari commit terakhir, jadi semua perubahan harus di-commit dulu.

## Menjalankan tes

Butuh Docker. Sesuaikan dulu alamat IP di `docker-compose.yml` dengan komputermu, lalu nyalakan situsnya, selesaikan pemasangan WordPress di browser, dan aktifkan pluginnya.

```bash
docker compose up -d
docker compose run --rm cli wp eval-file wp-content/plugins/pikat-inventaris/tests/jalankan.php
docker compose run --rm cli wp eval-file wp-content/plugins/pikat-inventaris/tests/balapan.php
```

`jalankan.php` berisi semua tes. `balapan.php` menguji enam orang yang menekan tombol yang sama bersamaan. Keduanya memakai tabel sendiri, jadi data situsnya tidak tersentuh. `multisite.php` hanya untuk multisite percobaan.

**Jangan menekan Hapus untuk plugin ini di situs Docker tersebut.** Folder pluginnya adalah folder repo ini sendiri, jadi yang terhapus adalah kodenya.

## Lisensi

GPLv2 atau lebih baru, lihat [LICENSE](LICENSE). Huruf Plus Jakarta Sans memakai SIL Open Font License, lihat [OFL.txt](pikat-inventaris/assets/font/OFL.txt).
