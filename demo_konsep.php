<?php
# File demonstrasi konsep OOP PHP 8 yang tidak digunakan langsung pada alur UI inti (index.php / admin.php)
# Dapat dijalankan melalui browser (http://localhost/warung-kopi-mang-galing/demo_konsep.php) maupun CLI (php demo_konsep.php)
require_once __DIR__ . '/classes/bootstrap.php';

$isCli = PHP_SAPI === 'cli';
$results = [];

# ------------------------------------------------------------------
# 1. Demonstrasi Dynamic Overloading: OrderModel::__call()
# ------------------------------------------------------------------
$callValidStatus = count($orders->findByStatus('menunggu_bayar'));
$callValidMeja = count($orders->findByMeja('04'));

try {
    $orders->findByStatus([]);
    $callInvalidArg = 'Tidak melempar exception';
} catch (InvalidArgumentException $e) {
    $callInvalidArg = 'InvalidArgumentException: ' . $e->getMessage();
}

try {
    $orders->findByUnknown('x');
    $callInvalidMethod = 'Tidak melempar exception';
} catch (BadMethodCallException $e) {
    $callInvalidMethod = 'BadMethodCallException: ' . $e->getMessage();
}

$results[] = [
    'konsep' => 'Dynamic Overloading (__call)',
    'lokasi' => 'classes/OrderModel.php',
    'kelas' => 'OrderModel',
    'method' => '__call(string $name, array $arguments) -> findByStatus(), findByMeja()',
    'alasan' => 'Menyediakan pencarian dinamis berdasarkan kolom yang diizinkan (status_pesanan, nomor_meja) dengan validasi ketat jumlah & tipe argumen tanpa menduplikasi method query.',
    'hasil' => [
        "findByStatus('menunggu_bayar') => {$callValidStatus} baris",
        "findByMeja('04') => {$callValidMeja} baris",
        "findByStatus([]) => {$callInvalidArg}",
        "findByUnknown('x') => {$callInvalidMethod}",
    ],
];

# ------------------------------------------------------------------
# 2. Demonstrasi Analogi Friend / Akses Terkendali: CashierAccessToken & OrderAuditor
# ------------------------------------------------------------------
try {
    CashierAccessToken::issueForCashier('pelanggan');
    $friendDenied = 'Tidak melempar exception';
} catch (RuntimeException $e) {
    $friendDenied = 'RuntimeException: ' . $e->getMessage();
}

$token = CashierAccessToken::issueForCashier('kasir');
$auditor = new OrderAuditor($orders);
$auditRows = $auditor->audit($token);

$results[] = [
    'konsep' => 'Analogi Friend / Akses Terkendali Antarobjek',
    'lokasi' => 'classes/OrderAuditor.php & classes/OrderModel.php',
    'kelas' => 'CashierAccessToken, OrderAuditor, OrderModel',
    'method' => 'CashierAccessToken::issueForCashier(), OrderAuditor::audit(), OrderModel::exportForAuditor()',
    'alasan' => 'Membatasi akses ekspor data audit pesanan agar hanya dapat dipanggil dengan token resmi yang diterbitkan khusus untuk peran kasir (constructor private + factory method).',
    'hasil' => [
        "issueForCashier('pelanggan') => {$friendDenied}",
        "issueForCashier('kasir') + audit(\$token) => " . count($auditRows) . ' baris pesanan diekspor',
    ],
];

# ------------------------------------------------------------------
# 3. Demonstrasi Polimorfisme & Final Method: PaymentStrategy
# ------------------------------------------------------------------
$qris = new QrisPayment();
$cash = new CashPayment();
$results[] = [
    'konsep' => 'Polimorfisme, Inheritance & Final Method',
    'lokasi' => 'classes/PaymentStrategy.php',
    'kelas' => 'PaymentStrategy (abstract), QrisPayment (final), CashPayment (final)',
    'method' => 'label() [override], generateQrPayload() [final]',
    'alasan' => 'Memisahkan variasi label metode pembayaran di subclass sekaligus mengunci algoritma HMAC pembangkitan kode verifikasi QR dengan keyword final agar tidak bisa diubah turunannya.',
    'hasil' => [
        'QrisPayment::label() => ' . $qris->label() . ' | Payload contoh => ' . $qris->generateQrPayload(1, 'demo-secret'),
        'CashPayment::label() => ' . $cash->label() . ' | Payload contoh => ' . $cash->generateQrPayload(1, 'demo-secret'),
    ],
];

if ($isCli) {
    foreach ($results as $r) {
        echo "=== {$r['konsep']} ===" . PHP_EOL;
        echo "Lokasi : {$r['lokasi']}" . PHP_EOL;
        echo "Kelas  : {$r['kelas']}" . PHP_EOL;
        echo "Method : {$r['method']}" . PHP_EOL;
        echo "Alasan : {$r['alasan']}" . PHP_EOL;
        echo "Hasil  :" . PHP_EOL;
        foreach ($r['hasil'] as $h) {
            echo "  - {$h}" . PHP_EOL;
        }
        echo PHP_EOL;
    }
    exit;
}
?><!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Demo Konsep OOP | Warung Kopi Mang Galing</title>
  <link rel="stylesheet" href="assets/css/style.css?v=5">
</head>
<body>
  <main class="container" style="padding:32px 0">
    <div class="row" style="margin-bottom:18px">
      <div>
        <div class="eyebrow">Dokumentasi &amp; Pengujian</div>
        <h1 class="headline-lg" style="margin:4px 0">Demo Konsep OOP PHP 8</h1>
        <p class="muted" style="margin:0">Pembuktian fitur/konsep pada kode yang tidak dipanggil langsung di alur UI utama.</p>
      </div>
      <a class="btn secondary sm" href="index.php">← Kembali ke Menu</a>
    </div>
    <?php foreach ($results as $r): ?>
      <section class="panel">
        <h2 class="headline-sm" style="margin-bottom:10px"><?= e($r['konsep']) ?></h2>
        <p style="margin-bottom:6px"><b>Lokasi File:</b> <span class="mono"><?= e($r['lokasi']) ?></span></p>
        <p style="margin-bottom:6px"><b>Kelas:</b> <span class="mono"><?= e($r['kelas']) ?></span></p>
        <p style="margin-bottom:6px"><b>Method:</b> <span class="mono"><?= e($r['method']) ?></span></p>
        <p style="margin-bottom:10px"><b>Alasan Penggunaan:</b> <?= e($r['alasan']) ?></p>
        <div style="padding:12px;border-radius:var(--radius-default);background:var(--surface-container-low);border:1px solid var(--outline-variant)">
          <b style="display:block;margin-bottom:6px;font-size:13px">Hasil Demonstrasi:</b>
          <ul style="margin:0;padding-left:18px;font-size:13px">
            <?php foreach ($r['hasil'] as $h): ?>
              <li class="mono" style="margin-bottom:4px"><?= e($h) ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
      </section>
    <?php endforeach; ?>
  </main>
</body>
</html>
