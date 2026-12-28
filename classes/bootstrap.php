<?php
# Mengaktifkan pemeriksaan tipe data ketat (strict typing)
declare(strict_types=1);

# Memulai sesi PHP untuk menyimpan keranjang pelanggan, token CSRF, dan status login admin
session_start();

# Memuat kelas Database dari folder config/ (atau class/ jika ada)
require_once file_exists(__DIR__ . '/../config/Database.php') ? __DIR__ . '/../config/Database.php' : __DIR__ . '/Database.php';

# Memuat seluruh file kelas model dan strategi aplikasi secara berurutan
foreach(['BaseModel','AdminModel','MenuModel','PaymentStrategy','OrderAuditor','OrderModel'] as $f) require_once __DIR__."/$f.php";

# Helper untuk mengamankan output HTML dari serangan XSS menggunakan htmlspecialchars()
function e(mixed $v): string { return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8'); }

# Menghasilkan atau mengambil token CSRF acak 64 karakter hex yang disimpan di session
function csrf_token(): string { if(empty($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));return $_SESSION['csrf']; }

# Memvalidasi bahwa request POST membawa token CSRF yang cocok dengan session (timing-safe)
function verify_csrf(): void { if($_SERVER['REQUEST_METHOD']!=='POST'||!isset($_POST['csrf'])||!hash_equals($_SESSION['csrf']??'',(string)$_POST['csrf'])){http_response_code(403);exit('Permintaan ditolak (CSRF). Silakan muat ulang halaman.');} }

# Mengalihkan browser ke URL tujuan dan menghentikan eksekusi skrip
function redirect(string $to): never { header('Location: '.$to);exit; }

# Memformat angka menjadi format mata uang Rupiah tanpa desimal (contoh: Rp 15.000)
function rupiah(int|float $n): string { return 'Rp '.number_format((float)$n,0,',','.'); }

# Mengecek apakah admin sudah login berdasarkan keberadaan admin_id di session
function admin_logged_in(): bool { return !empty($_SESSION['admin_id']); }

# Melindungi halaman admin: mengarahkan ke login.php jika belum terautentikasi
function require_admin(): void { if(!admin_logged_in()) redirect('login.php'); }

# Menghapus data sesi admin saat logout dan meregenerasi ID session demi keamanan
function logout_admin(): void { unset($_SESSION['admin_id'],$_SESSION['admin_name'],$_SESSION['admin_username']); session_regenerate_id(true); }

# Mengambil daftar ID pesanan pelanggan terbaru dari session dan cookie wkm_orders yang terverifikasi HMAC
function customer_orders_get(): array {
    # Mengambil daftar ID pesanan dari session jika ada
    $ids = is_array($_SESSION['customer_orders'] ?? null) ? $_SESSION['customer_orders'] : [];
    # Membaca nilai cookie wkm_orders jika tersedia
    $raw = (string)($_COOKIE['wkm_orders'] ?? '');
    # Memisahkan payload ID dan tanda tangan HMAC jika formatnya valid
    if ($raw !== '' && str_contains($raw, '.')) {
        [$payload, $sig] = explode('.', $raw, 2);
        # Memverifikasi tanda tangan HMAC agar isi cookie tidak bisa dipalsukan oleh pengguna
        if (hash_equals(hash_hmac('sha256', $payload, 'WKM-CUSTOMER-ORDERS'), $sig)) {
            $cookieIds = array_filter(array_map('intval', explode(',', $payload)), fn(int $v): bool => $v > 0);
            $ids = array_merge($cookieIds, $ids);
        }
    }
    # Menghapus duplikat, memastikan ID bernilai positif, mengurutkan dari terbaru, dan membatasi 10 pesanan
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn(int $v): bool => $v > 0)));
    rsort($ids);
    return array_slice($ids, 0, 10);
}

# Menyimpan ID pesanan baru ke session dan cookie wkm_orders (berlaku 24 jam) setelah checkout
function customer_orders_add(int $orderId): void {
    if ($orderId <= 0) return;
    # Menggabungkan ID pesanan baru di posisi terdepan lalu membatasi maksimal 10 riwayat
    $ids = customer_orders_get();
    array_unshift($ids, $orderId);
    $ids = array_slice(array_values(array_unique($ids)), 0, 10);
    $_SESSION['customer_orders'] = $ids;
    $_SESSION['last_order'] = $orderId;
    # Membentuk payload dan tanda tangan HMAC-SHA256 sebelum disimpan ke cookie HttpOnly
    $payload = implode(',', $ids);
    $cookieVal = $payload . '.' . hash_hmac('sha256', $payload, 'WKM-CUSTOMER-ORDERS');
    setcookie('wkm_orders', $cookieVal, [
        'expires' => time() + 86400,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $_COOKIE['wkm_orders'] = $cookieVal;
}

# Inisialisasi koneksi database dan objek model global untuk dipakai di seluruh halaman
$db=new Database();$pdo=$db->connection();$admins=new AdminModel($pdo);$menus=new MenuModel($pdo);$orders=new OrderModel($pdo);
