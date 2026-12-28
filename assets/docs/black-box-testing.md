# Rencana dan hasil uji Black Box

Status di bawah adalah hasil pemeriksaan statis atas implementasi dan alur yang disediakan; pengujian runtime harus dilakukan pada mesin dengan PHP 8 dan MySQL/MariaDB.

| No | Skenario | Input / Langkah | Hasil yang diharapkan | Status |
|---:|---|---|---|---|
| 1 | Tambah menu | Nama, kategori valid, harga positif | Menu tersimpan dan tampil di daftar | Siap diuji |
| 2 | Validasi menu | Nama kosong atau harga <= 0 | Sistem menolak input | Siap diuji |
| 3 | Ubah menu | Ubah nama/harga menu | Data menu berubah | Siap diuji |
| 4 | Hapus menu | Hapus menu yang belum dipakai pesanan | Menu terhapus; menu yang sudah direferensikan ditolak FK | Siap diuji |
| 5 | Pencarian menu | Kata kunci nama/kategori | Daftar difilter sesuai kata kunci | Siap diuji |
| 6 | Tambah keranjang | Klik Tambah pada menu tersedia | Item masuk keranjang dan jumlah tampil | Siap diuji |
| 7 | Ubah/hapus keranjang | Klik +, −, Hapus | Jumlah berubah atau item hilang; total dihitung ulang | Siap diuji |
| 8 | Checkout QRIS | Nama, meja, item, metode QRIS | Pesanan + detail + pembayaran pending tersimpan; nomor antrean dan token QR tampil | Siap diuji |
| 9 | Checkout tunai | Nama, meja, item, metode Tunai | Pesanan tersimpan dan token verifikasi kasir tampil | Siap diuji |
| 10 | Validasi checkout | Nama/meja kosong, keranjang kosong, metode tidak valid | Permintaan ditolak dan transaksi tidak tersimpan sebagian | Siap diuji |
| 11 | Verifikasi salah | Masukkan token yang tidak cocok | Status pembayaran tidak berubah | Siap diuji |
| 12 | Verifikasi benar | Kasir masukkan token hasil scan | Pembayaran terverifikasi dan pesanan menjadi lunas | Siap diuji |
| 13 | Tandai diantar | Klik Tandai diantar untuk pesanan lunas | Status menjadi diantar | Siap diuji |
| 14 | CSRF | Kirim POST tanpa token / token salah | HTTP 403 | Siap diuji |
| 15 | XSS | Masukkan teks HTML pada nama pelanggan/menu | Output ditampilkan sebagai teks, bukan dieksekusi | Siap diuji |

## Pengujian tambahan sebelum deployment
- Uji pada PHP 8.x dengan `pdo_mysql` dan `mbstring` aktif.
- Uji concurrency checkout, antrean unik, dan transaksi rollback.
- Tambahkan login dan hak akses admin/kasir.
- Uji tampilan mobile, cetak QR meja, dan pemindaian token dari perangkat kasir.
- Integrasikan QRIS resmi dan uji callback/webhook yang tervalidasi tanda tangannya.
