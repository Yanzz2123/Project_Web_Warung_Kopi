# Analisis kesesuaian terhadap kebutuhan tugas

| Kebutuhan | Implementasi | Penilaian |
|---|---|---|
| 4 tampilan fungsional: daftar, tambah, ubah, detail/pencarian | Daftar menu, form tambah/ubah, pencarian menu, detail pesanan; daftar pesanan dan pencarian kasir | Terpenuhi |
| Navigasi berfungsi | Navigasi pelanggan, panel kasir, tab menu/pesanan/QR meja | Terpenuhi |
| CRUD satu entitas utama | CRUD menu dengan prepared statement dan POST | Terpenuhi |
| Minimal 3 tabel relasional | 4 tabel: menu, pesanan, detail_pesanan, pembayaran; PK/FK | Terpenuhi |
| Minimal 5 kelas termasuk Database | Database, BaseModel, MenuModel, OrderModel, PaymentStrategy, QrisPayment, CashPayment, OrderAuditor, CashierAccessToken | Terpenuhi |
| Constructor/destructor | Database dan BaseModel memiliki constructor; Database memiliki destructor | Terpenuhi |
| Enkapsulasi | Properti PDO private/protected dan token role private | Terpenuhi |
| Inheritance/overriding/polimorfisme | MenuModel dan OrderModel mewarisi BaseModel; PaymentStrategy diturunkan QrisPayment/CashPayment dengan label() override | Terpenuhi |
| final | Database, MenuModel, OrderModel, strategi konkret, token/auditor final; generateQrPayload() final | Terpenuhi |
| __call() + validasi argumen | OrderModel mendukung findByStatus(string) dan findByMeja(string); nama metode dan jumlah/tipe argumen divalidasi | Terpenuhi |
| Analogi friend / akses terkendali | OrderModel hanya mengekspor ringkasan audit jika menerima CashierAccessToken terpercaya yang dibuat melalui factory kasir | Terpenuhi sebagai pola akses terkendali, bukan akses private ala C++ |
| PDO/prepared statement | Semua input dinamis ke query menggunakan prepare/execute | Terpenuhi |
| Validasi server-side | Validasi menu, jumlah item, nama, meja, metode bayar | Terpenuhi |
| htmlspecialchars | Helper e() digunakan untuk output dinamis HTML | Terpenuhi |
| try-catch | Penanganan kesalahan pada request, koneksi, dan transaksi | Terpenuhi |
| POST + CSRF | Semua operasi perubahan menggunakan POST dan token session; pemeriksaan hash_equals | Terpenuhi |
| Black Box | Matriks skenario disediakan; perlu eksekusi runtime di komputer pengguna | Dokumen tersedia, hasil runtime belum diverifikasi |

## Temuan dan rekomendasi
1. QR pada versi ini adalah **QR verifikasi internal**, bukan QRIS untuk transfer dana. Integrasi QRIS sungguhan memerlukan penyedia resmi, pembuatan QR pembayaran, callback/webhook, verifikasi signature, dan rekonsiliasi.
2. Dashboard kasir saat ini belum dilindungi login. Ini dapat diterima hanya untuk demo lokal; untuk deployment wajib ditambahkan autentikasi, password hashing, otorisasi peran, HTTPS, dan pengamanan sesi.
3. Nomor antrean menggunakan nilai acak untuk demo. Untuk operasional ramai, buat sequence harian yang dijamin unik melalui transaksi/locking.
4. QR meja 01–12 dibangkitkan dari URL aplikasi yang sedang dibuka. Saat dipasang di server, pastikan URL publik benar dan HTTPS aktif.
5. Pustaka QRCode.js dimuat dari CDN. Untuk lingkungan tanpa internet, bundel pustaka secara lokal.
6. Pelanggan dapat mengubah nilai nomor meja secara manual. Untuk produksi, token QR meja sebaiknya ditandatangani/diikat ke meja terdaftar agar pelanggan tidak salah memasukkan nomor meja.

## Kesimpulan
Secara struktur, aplikasi sudah mencakup kebutuhan utama tugas: pemesanan berbasis QR meja, keranjang, checkout, nomor antrean, pengelolaan menu, dashboard kasir, relasi database, OOP PHP, keamanan dasar, dan dokumen uji. Aplikasi belum layak menerima pembayaran nyata atau dipublikasikan tanpa penguatan autentikasi dan integrasi payment gateway QRIS resmi.
