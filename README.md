# Warung Kopi Mang Galing — PHP Native 8

Aplikasi pemesanan menu berbasis QR meja dengan PHP Native 8, PDO, MySQL/MariaDB, dan OOP.

## 1. Persyaratan
- PHP 8.0+ dengan ekstensi `pdo_mysql` dan `mbstring`.
- MySQL/MariaDB (Laragon disarankan untuk Windows).
- Browser modern dan koneksi internet untuk memuat pustaka QRCode.js serta Google Fonts. Tanpa internet, fitur aplikasi utama tetap berjalan, tetapi gambar QR tidak dirender.

## 2. Instalasi di Laragon
1. Ekstrak folder `warung-kopi-mang-galing` ke `C:\laragon\www\`.
2. Jalankan Laragon dan aktifkan Apache serta MySQL.
3. Buka phpMyAdmin, lalu import `sql/database.sql`.
4. Periksa kredensial di `app/Database.php`. Default Laragon: host `127.0.0.1`, database `warung_kopi_mang_galing`, user `root`, password kosong. Bisa diubah melalui environment `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`.
5. Buka `http://localhost/warung-kopi-mang-galing/public/`.
6. Dashboard kasir: `http://localhost/warung-kopi-mang-galing/public/admin.php`.

## 3. Alur penggunaan
- Pelanggan scan QR meja (contoh `.../public/index.php?meja=04`), pilih menu, atur jumlah, masukkan nama dan meja, lalu checkout.
- Sistem menyimpan pesanan, detail item, dan pembayaran pending dalam transaksi database.
- Halaman hasil checkout menampilkan nomor antrean serta QR verifikasi yang memuat token transaksi.
- Kasir membuka Pesanan Masuk, memindai QR verifikasi dengan pemindai QR biasa, memasukkan hasil teks token ke kolom verifikasi, lalu menekan Verifikasi.
- Setelah pembayaran diverifikasi, kasir dapat menandai pesanan sebagai Diantar.
- Menu CRUD tersedia di Kelola Menu. QR meja 01–12 tersedia pada tab QR Meja.

## 4. Catatan pembayaran penting
Implementasi ini **belum terhubung ke payment gateway atau acquiring QRIS**. QR yang dibuat aplikasi adalah QR token verifikasi internal untuk menghubungkan pesanan dengan tindakan kasir, bukan QRIS dinamis untuk menerima dana. Pada operasional nyata, QRIS harus dibuat/diterbitkan oleh penyedia QRIS resmi dan status pembayaran harus diverifikasi melalui callback/API penyedia. Pembayaran tunai diverifikasi kasir setelah uang diterima. Jangan gunakan sistem demo ini untuk menerima pembayaran sungguhan sebelum integrasi tersebut dibuat.

## 5. Struktur kode
- `app/Database.php`: kelas final koneksi PDO, constructor/destructor.
- `app/BaseModel.php`: kelas abstrak induk.
- `app/MenuModel.php`: CRUD menu dan pencarian.
- `app/OrderModel.php`: transaksi pesanan, detail, verifikasi, status, magic `__call()`.
- `app/PaymentStrategy.php`: strategi pembayaran, inheritance, overriding, polymorphism, final method.
- `app/OrderAuditor.php`: token akses terkendali sebagai analogi friend.
- `public/index.php`: UI pelanggan, keranjang, checkout, detail pesanan.
- `public/admin.php`: dashboard kasir, CRUD menu, pencarian, QR meja.
- `public/admin-detail.php`: detail pesanan.

## 6. Pengujian
Lihat `docs/black-box-testing.md` dan `tests/oop-demo.php`.

## 7. Batasan demo
- Dashboard admin belum memakai autentikasi. Batasi akses hanya pada lingkungan lokal/demo; sebelum hosting, wajib tambahkan login, password hash, session regeneration, role authorization, HTTPS, rate limiting, dan audit log.
- Nomor antrean dibuat dengan sufiks acak sehingga cocok untuk demo, tetapi perlu mekanisme sequence/locking jika digunakan pada trafik tinggi.
- Data menu awal adalah data fiktif.
