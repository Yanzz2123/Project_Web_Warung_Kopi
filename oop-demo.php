<?php
# Jalankan dari root project setelah database dikonfigurasi: php tests/oop-demo.php
# Memuat bootstrap untuk inisialisasi koneksi PDO dan objek model ($menus, $orders)
require_once __DIR__ . '/classes/bootstrap.php';

# Menguji pembacaan seluruh data menu dari MenuModel::findAll()
echo "Menu count: " . count($menus->findAll()) . PHP_EOL;

# Demonstrasi dynamic overloading (__call): memanggil findByStatus() dengan satu argumen string yang valid
echo "Pesanan status menunggu bayar: " . count($orders->findByStatus('menunggu_bayar')) . PHP_EOL;

# Menguji validasi argumen pada __call(): argumen array kosong harus melempar InvalidArgumentException
try {
    $orders->findByStatus([]);
} catch (InvalidArgumentException $e) {
    echo "Validasi __call(): " . $e->getMessage() . PHP_EOL;
}

# Demonstrasi analogi friend / akses terkendali antarobjek melalui OrderAuditor dan CashierAccessToken
$auditor = new OrderAuditor($orders);
# Menerbitkan token akses khusus peran 'kasir' lewat factory method statis
$token = CashierAccessToken::issueForCashier('kasir');
# Mengekspor data audit pesanan menggunakan token yang sah
echo "Audit rows: " . count($auditor->audit($token)) . PHP_EOL;
