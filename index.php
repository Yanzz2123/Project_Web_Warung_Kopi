<?php
# Memuat bootstrap aplikasi (koneksi database, session, cookie riwayat pesanan, helper, dan model)
require_once __DIR__ . '/classes/bootstrap.php';

$error = '';
$notice = '';
# Mendeteksi apakah request berasal dari JavaScript fetch() (AJAX) agar tidak me-reload halaman
$isAjax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';

# Menangani aksi keranjang dan checkout yang dikirim melalui metode POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  try {
    # Memverifikasi token CSRF pada setiap permintaan POST
    verify_csrf();
    $action = $_POST['action'] ?? '';

    # Aksi menambah item ke keranjang ('add_cart') atau mengatur jumlah langsung ('set_cart')
    if ($action === 'add_cart' || $action === 'set_cart') {
      $id = (int) ($_POST['id_menu'] ?? 0);
      $qty = (int) ($_POST['jumlah'] ?? 1);
      $m = $menus->findById($id);
      # Memastikan menu ada, tersedia, dan jumlah berada di rentang 1–50
      if (!$m || !$m['tersedia'] || $qty < 1 || $qty > 50)
        throw new InvalidArgumentException('Menu atau jumlah tidak valid.');
      $_SESSION['cart'] ??= [];
      # Jika 'add_cart' tambahkan ke jumlah lama; jika 'set_cart' timpa dengan jumlah baru
      $newQty = ($action === 'add_cart' ? ($_SESSION['cart'][$id] ?? 0) + $qty : $qty);
      if ($newQty > 50)
        throw new InvalidArgumentException('Jumlah maksimal per item adalah 50.');
      $_SESSION['cart'][$id] = $newQty;
      # Jika bukan request AJAX, lakukan redirect normal
      if (!$isAjax) redirect('index.php' . (trim($_POST['meja'] ?? '') !== '' ? '?meja=' . urlencode($_POST['meja']) : ''));
    }

    # Aksi menghapus satu item menu dari session keranjang
    if ($action === 'remove_cart') {
      unset($_SESSION['cart'][(int) $_POST['id_menu']]);
      if (!$isAjax) redirect('index.php' . (trim($_POST['meja'] ?? '') !== '' ? '?meja=' . urlencode($_POST['meja']) : ''));
    }

    # Aksi checkout: menyimpan pesanan ke database, mengosongkan keranjang, dan mencatat ID ke cookie/session
    if ($action === 'checkout') {
      $method = $_POST['metode_bayar'] ?? '';
      # Membuat secret acak 64 karakter hex untuk pembangkitan kode verifikasi QR yang unik
      $secret = bin2hex(random_bytes(32));
      $id = $orders->createOrder(['nama_pelanggan' => trim($_POST['nama_pelanggan'] ?? ''), 'nomor_meja' => trim($_POST['nomor_meja'] ?? ''), 'catatan' => trim($_POST['catatan'] ?? ''), 'items' => $_SESSION['cart'] ?? []], $method, $secret);
      unset($_SESSION['cart']);
      # Menyimpan ID pesanan baru ke session & cookie wkm_orders agar riwayat tetap ada saat kembali ke halaman menu
      customer_orders_add($id);
      redirect('index.php?pesanan=' . $id);
    }
  } catch (Throwable $e) {
    # Jika request AJAX gagal, kirim respons JSON error dengan kode HTTP 400
    if ($isAjax) {
      http_response_code(400);
      header('Content-Type: application/json; charset=utf-8');
      echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
      exit;
    }
    $error = $e->getMessage();
  }
}

# Menyusun isi keranjang saat ini dari $_SESSION['cart'] sambil membersihkan item yang sudah tidak tersedia
$cart = $_SESSION['cart'] ?? [];
$cartRows = [];
$total = 0;
foreach ($cart as $id => $qty) {
  $m = $menus->findById((int) $id);
  if ($m && $m['tersedia']) {
    $m['jumlah'] = $qty;
    $m['subtotal'] = $m['harga'] * $qty;
    $cartRows[] = $m;
    $total += $m['subtotal'];
  } else {
    # Menghapus item dari session jika menu sudah dihapus atau stok habis
    unset($_SESSION['cart'][$id]);
  }
}
$cartCount = array_sum(array_column($cartRows, 'jumlah'));

# Jika request berasal dari AJAX, kembalikan data keranjang terbaru dalam format JSON lalu hentikan eksekusi
if ($isAjax) {
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode([
    'ok' => true,
    'cartCount' => $cartCount,
    'totalFormatted' => rupiah($total),
    'items' => array_map(fn($r) => [
      'id_menu' => (int) $r['id_menu'],
      'nama_menu' => (string) $r['nama_menu'],
      'hargaFormatted' => rupiah($r['harga']),
      'jumlah' => (int) $r['jumlah'],
      'subtotalFormatted' => rupiah($r['subtotal']),
    ], $cartRows),
  ]);
  exit;
}

# Membaca nomor meja (dari QR meja), filter kategori menu, dan filter status riwayat pesanan dari URL
$meja = trim($_GET['meja'] ?? '');
$selectedCat = trim($_GET['kategori'] ?? 'Semua');
$categories = ['Semua', 'Kopi', 'Non-Kopi', 'Makanan'];
if (!in_array($selectedCat, $categories, true))
  $selectedCat = 'Semua';
$selectedOrderStatus = trim($_GET['status_pesanan'] ?? 'semua');
$menuQuery = trim($_GET['cari'] ?? '');
$orderStatusFilters = ['semua' => 'Semua', 'menunggu_bayar' => 'Menunggu Bayar', 'lunas' => 'Siap Diantar', 'diantar' => 'Diantar'];
if (!isset($orderStatusFilters[$selectedOrderStatus]))
  $selectedOrderStatus = 'semua';

# Jika parameter ?pesanan=ID ada, muat detail pesanan tersebut untuk halaman bukti & QR verifikasi
$order = null;
$orderDetails = [];
if (isset($_GET['pesanan'])) {
  $order = $orders->findById((int) $_GET['pesanan']);
  if ($order)
    $orderDetails = $orders->details((int) $order['id_pesanan']);
}
$recentOrders = [];
$hasActiveOrder = false;
foreach (customer_orders_get() as $oid) {
  $ro = $orders->findById((int) $oid);
  if ($ro) {
    $recentOrders[] = $ro;
    if ($ro['status_pesanan'] !== 'diantar')
      $hasActiveOrder = true;
  }
}
$allMenus = $menus->findAll();
?>
<!doctype html>
<html lang="id">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Pesan Menu | Warung Kopi Mang Galing</title>
  <link rel="stylesheet" href="assets/css/style.css?v=5">
</head>

<body>
  <header class="topbar">
    <div class="container toprow">
      <a class="brand" href="index.php">
        <img class="brand-logo" src="assets/img/logo2.png" width="60" height="60" style="width:60px;height:60px;object-fit:contain"
          alt="Logo Warung Kopi Mang Galing">
        <span>Warkop Mang Galing'</span>
      </a><a class="btn secondary cart-icon-btn" href="#keranjang" aria-label="Keranjang (<?= $cartCount ?>)"
        title="Keranjang"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor"
          stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <circle cx="9" cy="21" r="1" />
          <circle cx="20" cy="21" r="1" />
          <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6" />
        </svg><?php if ($cartCount > 0): ?><span class="cart-badge tabular"><?= $cartCount ?></span><?php endif; ?></a>
    </div>
  </header>
  <main class="container">
    <?php if ($error): ?>
      <div class="alert error"><?= e($error) ?></div><?php endif; ?>
    <?php if ($order): ?>
      <section class="hero">
        <div class="eyebrow">Pesanan berhasil dibuat</div>
        <h1>Terima kasih, <?= e($order['nama_pelanggan']) ?>!</h1>
        <p class="muted">Tunjukkan kode verifikasi di bawah kepada kasir untuk menyelesaikan pembayaran.</p>
      </section>
      <div class="two-col">
        <section class="panel">
          <div class="eyebrow">Nomor antrean</div>
          <div class="queue mono" style="margin:8px 0"><?= e($order['nomor_antrian']) ?></div>
          <p class="muted">Meja <span class="mono" style="color:var(--on-surface)"><?= e($order['nomor_meja']) ?></span> ·
            <?= e($order['metode_bayar']) ?>
          </p>
          <div class="row"
            style="padding:12px 0;border-top:1px solid var(--outline-variant);border-bottom:1px solid var(--outline-variant);margin:14px 0">
            <span>Total pembayaran</span>
            <b class="price tabular"><?= rupiah($order['total_harga']) ?></b>
          </div>
          <?php if (($order['metode_bayar'] ?? '') === 'Tunai' && $order['uang_bayar'] !== null): ?>
            <div class="row" style="margin-bottom:6px;font-size:13px">
              <span class="muted">Uang tunai dibayar</span>
              <b class="tabular"><?= rupiah($order['uang_bayar']) ?></b>
            </div>
            <div class="row" style="margin-bottom:12px;font-size:13px">
              <span class="muted">Kembalian</span>
              <b class="tabular" style="color:var(--success)"><?= rupiah($order['uang_kembalian'] ?? 0) ?></b>
            </div>
          <?php endif; ?>
          <div class="row">
            <span class="muted">Status pesanan</span>
            <span
              class="status <?= $order['status_pesanan'] !== 'menunggu_bayar' ? 'paid' : '' ?>"><?= e(ucfirst(str_replace('_', ' ', $order['status_pesanan']))) ?></span>
          </div>
        </section>
        <section class="panel">
          <h2 class="headline-sm">QR verifikasi kasir</h2>
          <div class="qrbox">
            <div id="qrcode"></div>
          </div>
          <p class="muted" style="text-align:center;margin-bottom:12px">Kasir memindai kode ini untuk memverifikasi
            pembayaran <?= e(strtolower((string) ($order['metode_bayar'] ?? ''))) ?>.</p>
          <textarea class="input mono" readonly rows="2" id="token"><?= e($order['kode_qr']) ?></textarea>
          <button class="btn secondary" style="width:100%" type="button"
            onclick="navigator.clipboard.writeText(document.getElementById('token').value)">Salin kode verifikasi</button>
        </section>
      </div>
      <section class="panel">
        <h2 class="headline-sm" style="margin-bottom:14px">Rincian pesanan</h2>
        <?php foreach ($orderDetails as $d): ?>
          <div class="row" style="padding:8px 0;border-bottom:1px solid var(--surface-container-high)">
            <span><?= e($d['nama_menu']) ?> <span class="muted tabular">× <?= e($d['jumlah']) ?></span></span>
            <b class="tabular"><?= rupiah($d['subtotal']) ?></b>
          </div>
        <?php endforeach; ?>
        <?php if (!empty($order['catatan'])): ?>
          <div class="muted" style="margin-top:12px;font-size:13px"><b>Catatan:</b> <?= e($order['catatan']) ?></div>
        <?php endif; ?>
      </section>
      <?php if ($order['status_pesanan'] === 'diantar'): ?>
        <div class="alert">Pesanan sudah diantarkan. Selamat menikmati!</div>
      <?php elseif ($order['status_pesanan'] === 'lunas'): ?>
        <div class="alert">Pembayaran terverifikasi. Pesanan sedang disiapkan untuk diantar.</div><?php else: ?>
        <div class="alert warning">Menunggu kasir memverifikasi pembayaran. Nomor antrean Anda sudah tercatat.</div>
      <?php endif; ?>
      <div class="actions" style="margin-bottom:24px">
        <a class="btn" href="index.php?meja=<?= urlencode((string) $order['nomor_meja']) ?>">Pesan menu lagi</a>
        <a class="btn secondary" href="index.php?pesanan=<?= $order['id_pesanan'] ?>">↻ Muat ulang status</a>
      </div>
      <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
      <script>new QRCode(document.getElementById('qrcode'), { text: <?= json_encode($order['kode_qr']) ?>, width: 185, height: 185 });</script>
    <?php else: ?>
      <section class="hero">
        <div class="eyebrow">Pesan makanan dan minuman langsung dari meja</div>
        <h1>Pemesanan instan tanpa perlu mengantri.</h1>
        <p class="muted">Pilih menu makanan dan minuman, Kemudian masukkan nomor meja, lalu selesaikan pembayaran.</p>
        <?php if ($meja !== ''): ?><span class="pill" style="margin-top:8px">Meja <span class="mono"
              style="margin-left:4px"><?= e($meja) ?></span></span><?php endif; ?>
      </section>

      <?php if ($recentOrders): ?>
        <section class="panel section-block" id="pesanan-anda" style="margin-top:0">
          <div class="row" style="margin-bottom:10px">
            <div>
              <div class="eyebrow">Riwayat sesi Anda</div>
              <h2 class="section-title">Pesanan Anda sebelumnya</h2>
            </div>
            <a class="btn secondary sm" href="index.php<?= ($meja !== '' ? '?meja=' . urlencode($meja) : '') ?>">↻ Perbarui
              status</a>
          </div>
          <?php if ($hasActiveOrder): ?>
            <div class="alert warning" style="margin:10px 0 14px">Anda masih memiliki pesanan aktif. Periksa status di bawah
              sebelum membuat pesanan baru agar tidak terjadi pesanan ganda.</div>
          <?php endif; ?>
          <?php $filteredRecentOrders = $selectedOrderStatus === 'semua' ? $recentOrders : array_values(array_filter($recentOrders, fn($r) => $r['status_pesanan'] === $selectedOrderStatus)); ?>
          <div class="chips" role="tablist" aria-label="Filter status pesanan">
            <?php foreach ($orderStatusFilters as $sKey => $sLabel):
              $cnt = $sKey === 'semua' ? count($recentOrders) : count(array_filter($recentOrders, fn($r) => $r['status_pesanan'] === $sKey));
              $stUrl = 'index.php?' . ($meja !== '' ? 'meja=' . urlencode($meja) . '&' : '') . ($selectedCat !== 'Semua' ? 'kategori=' . urlencode($selectedCat) . '&' : '') . 'status_pesanan=' . urlencode($sKey) . '#pesanan-anda';
              ?>
              <a class="chip <?= $selectedOrderStatus === $sKey ? 'active' : '' ?>" href="<?= e($stUrl) ?>"><?= e($sLabel) ?>
                (<span class="tabular"><?= $cnt ?></span>)</a>
            <?php endforeach; ?>
          </div>
          <?php if (!$filteredRecentOrders): ?>
            <p class="muted" style="margin:8px 0 0">Tidak ada pesanan dengan status ini.</p>
          <?php else: ?>
            <div class="grid">
              <?php foreach ($filteredRecentOrders as $ro):
                $st = $ro['status_pesanan'];
                $badgeClass = $st === 'lunas' ? 'paid' : ($st === 'diantar' ? 'neutral' : '');
                $badgeText = $st === 'menunggu_bayar' ? 'Menunggu bayar' : ($st === 'lunas' ? 'Lunas · Siap antar' : 'Sudah diantar');
                ?>
                <article class="card">
                  <div>
                    <div class="row" style="margin-bottom:8px">
                      <b class="mono"><?= e($ro['nomor_antrian']) ?></b>
                      <span class="status <?= $badgeClass ?>"><?= e($badgeText) ?></span>
                    </div>
                    <h3 style="margin:0 0 4px"><?= e($ro['nama_pelanggan']) ?></h3>
                    <div class="muted" style="font-size:13px">Meja <span class="mono"><?= e($ro['nomor_meja']) ?></span> ·
                      <?= e($ro['metode_bayar'] ?? '-') ?>
                    </div>
                    <div class="price tabular" style="margin-top:8px"><?= rupiah($ro['total_harga']) ?></div>
                  </div>
                  <a class="btn secondary sm" style="width:100%" href="index.php?pesanan=<?= $ro['id_pesanan'] ?>">Lihat QR
                    &amp;
                    Status</a>
                </article>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </section>
      <?php endif; ?>

      <div class="order-layout">
      <section id="menu" class="section-block">
        <div class="row">
          <h2 class="section-title">Menu kami</h2>
        </div>
        <div class="toolbar" style="margin-top:12px">
          <div class="chips" role="tablist" aria-label="Filter kategori menu">
            <?php foreach ($categories as $cat):
              $catUrl = 'index.php?' . ($meja !== '' ? 'meja=' . urlencode($meja) . '&' : '') . ($menuQuery !== '' ? 'cari=' . urlencode($menuQuery) . '&' : '') . 'kategori=' . urlencode($cat) . '#menu'; ?>
              <a class="chip <?= $selectedCat === $cat ? 'active' : '' ?>" href="<?= e($catUrl) ?>"><?= e($cat) ?></a>
            <?php endforeach; ?>
          </div>
          <form method="get" action="index.php#menu" class="search-box">
            <?php if ($meja !== ''): ?><input type="hidden" name="meja" value="<?= e($meja) ?>"><?php endif; ?>
            <?php if ($selectedCat !== 'Semua'): ?><input type="hidden" name="kategori" value="<?= e($selectedCat) ?>"><?php endif; ?>
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
            <input class="input" name="cari" value="<?= e($menuQuery) ?>" placeholder="Cari menu makanan atau minuman..." aria-label="Cari menu">
          </form>
        </div>
        <?php
          $visibleMenus = array_values(array_filter($allMenus, function ($m) use ($selectedCat, $menuQuery) {
            if (!$m['tersedia']) return false;
            if ($selectedCat !== 'Semua' && $m['kategori'] !== $selectedCat) return false;
            if ($menuQuery !== '') {
              $haystack = $m['nama_menu'] . ' ' . $m['kategori'] . ' ' . ($m['deskripsi'] ?? '');
              if (mb_stripos($haystack, $menuQuery) === false) return false;
            }
            return true;
          }));
        ?>
        <?php if (!$visibleMenus): ?>
          <p class="muted" style="margin:12px 0">Menu yang Anda cari tidak ditemukan.</p>
        <?php else: ?>
        <div class="grid">
          <?php foreach ($visibleMenus as $m):
            $hasPhoto = !empty($m['foto']) && str_starts_with((string) $m['foto'], 'data:image/'); ?>
            <article class="card" style="cursor:pointer"
              onclick="openMenuModal(<?= htmlspecialchars(json_encode([
                'id' => (int) $m['id_menu'],
                'nama' => (string) $m['nama_menu'],
                'kategori' => (string) $m['kategori'],
                'harga' => rupiah($m['harga']),
                'deskripsi' => (string) ($m['deskripsi'] ?? ''),
                'foto' => $hasPhoto ? (string) $m['foto'] : '',
                'ikon' => $m['kategori'] === 'Kopi' ? '☕' : ($m['kategori'] === 'Makanan' ? '🍞' : '🥤')
              ]), ENT_QUOTES, 'UTF-8') ?>)">
              <div>
                <div class="menu-icon"><?php if ($hasPhoto): ?><img src="<?= e($m['foto']) ?>"
                      alt="<?= e($m['nama_menu']) ?>"><?php else: ?><?= $m['kategori'] === 'Kopi' ? '☕' : ($m['kategori'] === 'Makanan' ? '🍞' : '🥤') ?><?php endif; ?>
                </div>
                <div class="row" style="margin-top:12px">
                  <span class="pill"><?= e($m['kategori']) ?></span>
                  <span class="price tabular"><?= rupiah($m['harga']) ?></span>
                </div>
                <h3><?= e($m['nama_menu']) ?></h3>
              </div>
              <form method="post" class="js-cart-form" onclick="event.stopPropagation()">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="add_cart">
                <input type="hidden" name="id_menu" value="<?= $m['id_menu'] ?>">
                <input type="hidden" name="meja" value="<?= e($meja) ?>">
                <button class="btn" style="width:100%" type="submit">＋ Tambah</button>
              </form>
            </article>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </section>

      <aside class="panel cart-sidebar" id="keranjang">
        <h2 class="section-title" style="margin-bottom:14px">Keranjang pesanan</h2>
        <?php if (!$cartRows): ?>
          <p class="muted" style="margin-bottom:0">Pesanan anda masih kosong. Tambahkan menu yang Anda inginkan.</p>
        <?php else: ?>
          <div class="cart-items-wrap">
          <?php foreach ($cartRows as $r): ?>
            <div style="padding:12px 0;border-bottom:1px solid var(--surface-container-high)">
              <div style="font-weight:600;margin-bottom:6px"><?= e($r['nama_menu']) ?></div>
              <div class="row" style="gap:8px">
                <div class="muted tabular" style="font-size:12px"><?= rupiah($r['harga']) ?> × <?= e($r['jumlah']) ?> =
                  <b style="color:var(--on-surface)"><?= rupiah($r['subtotal']) ?></b>
                </div>
                <div class="actions" style="flex-wrap:nowrap;gap:5px">
                  <form method="post" class="js-cart-form"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden"
                      name="action" value="set_cart"><input type="hidden" name="id_menu" value="<?= $r['id_menu'] ?>"><input
                      type="hidden" name="jumlah" value="<?= max(1, $r['jumlah'] - 1) ?>"><input type="hidden" name="meja"
                      value="<?= e($meja) ?>"><button class="btn secondary icon-btn" style="width:28px;height:28px" type="submit"
                      aria-label="Kurangi jumlah">−</button></form>
                  <span class="tabular" style="min-width:18px;text-align:center;font-weight:600;font-size:13px"><?= e($r['jumlah']) ?></span>
                  <form method="post" class="js-cart-form"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden"
                      name="action" value="set_cart"><input type="hidden" name="id_menu" value="<?= $r['id_menu'] ?>"><input
                      type="hidden" name="jumlah" value="<?= $r['jumlah'] + 1 ?>"><input type="hidden" name="meja"
                      value="<?= e($meja) ?>"><button class="btn secondary icon-btn" style="width:28px;height:28px" type="submit"
                      aria-label="Tambah jumlah">＋</button></form>
                  <form method="post" class="js-cart-form"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden"
                      name="action" value="remove_cart"><input type="hidden" name="id_menu" value="<?= $r['id_menu'] ?>"><input
                      type="hidden" name="meja" value="<?= e($meja) ?>"><button class="btn danger sm" style="padding:4px 10px;font-size:12px"
                      type="submit">Hapus</button>
                  </form>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
          </div>
          <div class="row" style="padding:16px 0 8px">
            <span>Total pesanan</span>
            <b class="price tabular cart-total-val" style="font-size:18px"><?= rupiah($total) ?></b>
          </div>
          <form method="post" id="checkoutForm"
            onsubmit="return openCheckoutConfirm(event)"
            style="margin-top:16px;padding-top:16px;border-top:1px solid var(--outline-variant)">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="checkout">
            <label class="label" for="nama_pelanggan">Nama pelanggan</label>
            <input class="input" id="nama_pelanggan" name="nama_pelanggan" maxlength="100" required
              placeholder="Nama Anda">
            <label class="label" for="nomor_meja">Nomor meja</label>
            <input class="input mono" id="nomor_meja" name="nomor_meja" maxlength="10" required pattern="[A-Za-z0-9 -]+"
              value="<?= e($meja) ?>" placeholder="Contoh: 04">
            <label class="label" for="catatan">Catatan pesanan (opsional)</label>
            <textarea class="input" id="catatan" name="catatan" rows="2" maxlength="500"
              placeholder="Contoh: Tidak pedas, es sedikit, gula terpisah..."></textarea>
            <label class="label" for="metode_bayar">Metode pembayaran</label>
            <select class="input" id="metode_bayar" name="metode_bayar" required>
              <option value="QRIS">QRIS (konfirmasi kasir)</option>
              <option value="Tunai">Tunai (konfirmasi kasir)</option>
            </select>
            <p class="muted" style="font-size:12px;margin-bottom:14px;line-height:17px">Setelah checkout, tunjukkan QR
              verifikasi kepada kasir. Untuk QRIS, pembayaran tetap diselesaikan melalui kanal QRIS resmi warung.</p>
            <button class="btn" style="width:100%;padding:12px 18px" type="submit">Lanjut ke Pembayaran · <span
                class="tabular checkout-total-val"><?= rupiah($total) ?></span></button>
          </form>
        <?php endif; ?>
      </aside>
      </div>
    <?php endif; ?>
  <div class="modal-backdrop" id="checkoutConfirmModal" onclick="if(event.target===this)this.classList.remove('open')">
    <div class="modal">
      <div class="row" style="margin-bottom:10px">
        <span class="pill">Konfirmasi Pesanan</span>
        <button class="btn secondary sm" type="button" onclick="document.getElementById('checkoutConfirmModal').classList.remove('open')">✕</button>
      </div>
      <h2 class="headline-sm" style="margin:0 0 6px">Periksa kembali menu yang Anda pilih</h2>
      <p class="muted" style="margin-bottom:16px;font-size:13px">Pastikan daftar menu, jumlah, dan catatan pesanan sudah sesuai sebelum melanjutkan ke pembayaran.</p>
      <div style="padding:12px 14px;border-radius:var(--radius-default);background:var(--surface-container-low);border:1px solid var(--outline-variant);margin-bottom:18px;font-size:13px">
        <div class="row" style="margin-bottom:6px"><span class="muted">Pelanggan &amp; Meja</span><b id="cfCustomer"></b></div>
        <div class="row" style="margin-bottom:6px"><span class="muted">Metode Pembayaran</span><b id="cfMethod"></b></div>
        <div class="row" id="cfNotesRow" style="margin-bottom:6px;display:none"><span class="muted">Catatan</span><span id="cfNotes" style="text-align:right;max-width:60%"></span></div>
        <div class="row" style="padding-top:8px;margin-top:6px;border-top:1px solid var(--outline-variant)">
          <b>Total Pembayaran</b>
          <b class="price tabular" id="cfTotal"></b>
        </div>
      </div>
      <div class="row" style="gap:10px">
        <button class="btn secondary" style="flex:1" type="button" onclick="document.getElementById('checkoutConfirmModal').classList.remove('open')">Periksa Lagi</button>
        <button class="btn" style="flex:1" type="button" onclick="confirmCheckoutSubmit()">Ya, Lanjut Bayar</button>
      </div>
    </div>
  </div>
  <div class="modal-backdrop" id="menuModal" onclick="if(event.target===this)this.classList.remove('open')">
    <div class="modal">
      <div class="row" style="margin-bottom:12px">
        <span class="pill" id="mmKategori"></span>
        <button class="btn secondary sm" type="button" onclick="document.getElementById('menuModal').classList.remove('open')">✕</button>
      </div>
      <div class="menu-icon" id="mmMedia" style="height:200px;margin-bottom:14px"></div>
      <div class="row" style="margin-bottom:6px">
        <h2 class="headline-sm" id="mmNama" style="margin:0"></h2>
        <b class="price tabular" id="mmHarga"></b>
      </div>
      <p class="muted" id="mmDeskripsi" style="margin-bottom:18px;line-height:20px"></p>
      <form method="post" class="js-cart-form">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="add_cart">
        <input type="hidden" name="id_menu" id="mmId" value="">
        <input type="hidden" name="meja" value="<?= e($meja) ?>">
        <div class="row" style="gap:10px">
          <input class="input tabular" type="number" name="jumlah" value="1" min="1" max="50" style="width:84px;margin:0" aria-label="Jumlah">
          <button class="btn" style="flex:1" type="submit">＋ Tambah ke Keranjang</button>
        </div>
      </form>
    </div>
  </div>
  <script>
    const CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;
    const MEJA_VAL = <?= json_encode($meja) ?>;

    function escHtml(s) {
      return String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }

    function renderCart(data) {
      const topBtn = document.querySelector('.cart-icon-btn');
      if (topBtn) {
        topBtn.setAttribute('aria-label', 'Keranjang (' + data.cartCount + ')');
        let badge = topBtn.querySelector('.cart-badge');
        if (data.cartCount > 0) {
          if (!badge) {
            badge = document.createElement('span');
            badge.className = 'cart-badge tabular';
            topBtn.appendChild(badge);
          }
          badge.textContent = data.cartCount;
        } else if (badge) {
          badge.remove();
        }
      }

      const sidebar = document.getElementById('keranjang');
      if (!sidebar) return;
      if (!data.items.length) {
        sidebar.innerHTML = '<h2 class="section-title" style="margin-bottom:14px">Keranjang pesanan</h2><p class="muted" style="margin-bottom:0">Keranjang masih kosong. Tambahkan menu yang Anda inginkan di atas.</p>';
        const bar = document.querySelector('.cartbar');
        if (bar) bar.remove();
        return;
      }

      let itemsHtml = '';
      data.items.forEach(r => {
        const dec = Math.max(1, r.jumlah - 1);
        const inc = r.jumlah + 1;
        itemsHtml += `
          <div style="padding:12px 0;border-bottom:1px solid var(--surface-container-high)">
            <div style="font-weight:600;margin-bottom:6px">${escHtml(r.nama_menu)}</div>
            <div class="row" style="gap:8px">
              <div class="muted tabular" style="font-size:12px">${escHtml(r.hargaFormatted)} × ${r.jumlah} = <b style="color:var(--on-surface)">${escHtml(r.subtotalFormatted)}</b></div>
              <div class="actions" style="flex-wrap:nowrap;gap:5px">
                <form method="post" class="js-cart-form"><input type="hidden" name="csrf" value="${escHtml(CSRF_TOKEN)}"><input type="hidden" name="action" value="set_cart"><input type="hidden" name="id_menu" value="${r.id_menu}"><input type="hidden" name="jumlah" value="${dec}"><input type="hidden" name="meja" value="${escHtml(MEJA_VAL)}"><button class="btn secondary icon-btn" style="width:28px;height:28px" type="submit" aria-label="Kurangi jumlah">−</button></form>
                <span class="tabular" style="min-width:18px;text-align:center;font-weight:600;font-size:13px">${r.jumlah}</span>
                <form method="post" class="js-cart-form"><input type="hidden" name="csrf" value="${escHtml(CSRF_TOKEN)}"><input type="hidden" name="action" value="set_cart"><input type="hidden" name="id_menu" value="${r.id_menu}"><input type="hidden" name="jumlah" value="${inc}"><input type="hidden" name="meja" value="${escHtml(MEJA_VAL)}"><button class="btn secondary icon-btn" style="width:28px;height:28px" type="submit" aria-label="Tambah jumlah">＋</button></form>
                <form method="post" class="js-cart-form"><input type="hidden" name="csrf" value="${escHtml(CSRF_TOKEN)}"><input type="hidden" name="action" value="remove_cart"><input type="hidden" name="id_menu" value="${r.id_menu}"><input type="hidden" name="meja" value="${escHtml(MEJA_VAL)}"><button class="btn danger sm" style="padding:4px 10px;font-size:12px" type="submit">Hapus</button></form>
              </div>
            </div>
          </div>`;
      });

      const existingForm = sidebar.querySelector('form:not(.js-cart-form)');
      if (existingForm) {
        const rowsWrap = sidebar.querySelector('.cart-items-wrap');
        if (rowsWrap) rowsWrap.innerHTML = itemsHtml;
        const totalEl = sidebar.querySelector('.cart-total-val');
        if (totalEl) totalEl.textContent = data.totalFormatted;
        const btnTotal = sidebar.querySelector('.checkout-total-val');
        if (btnTotal) btnTotal.textContent = data.totalFormatted;
      } else {
        location.reload();
      }
    }

    document.addEventListener('submit', async (e) => {
      const form = e.target.closest('.js-cart-form');
      if (!form) return;
      e.preventDefault();
      try {
        const res = await fetch(window.location.href, {
          method: 'POST',
          body: new FormData(form),
          headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
          alert(data.error || 'Gagal memperbarui keranjang.');
          return;
        }
        renderCart(data);
        const modal = document.getElementById('menuModal');
        if (modal && modal.classList.contains('open')) modal.classList.remove('open');
      } catch {
        form.submit();
      }
    });

    let checkoutConfirmed = false;

    function openCheckoutConfirm(e) {
      if (checkoutConfirmed) return true;
      e.preventDefault();
      const form = document.getElementById('checkoutForm');
      if (!form) return false;
      const nama = (form.querySelector('[name="nama_pelanggan"]')?.value || '').trim();
      const meja = (form.querySelector('[name="nomor_meja"]')?.value || '').trim();
      const metode = form.querySelector('[name="metode_bayar"]')?.value || '';
      const catatan = (form.querySelector('[name="catatan"]')?.value || '').trim();
      const totalText = form.querySelector('.checkout-total-val')?.textContent || '';

      document.getElementById('cfCustomer').textContent = nama + ' · Meja ' + meja;
      document.getElementById('cfMethod').textContent = metode;
      document.getElementById('cfTotal').textContent = totalText;
      const notesRow = document.getElementById('cfNotesRow');
      if (catatan) {
        document.getElementById('cfNotes').textContent = catatan;
        notesRow.style.display = 'flex';
      } else {
        notesRow.style.display = 'none';
      }
      document.getElementById('checkoutConfirmModal').classList.add('open');
      return false;
    }

    function confirmCheckoutSubmit() {
      checkoutConfirmed = true;
      document.getElementById('checkoutConfirmModal').classList.remove('open');
      document.getElementById('checkoutForm').submit();
    }

    function openMenuModal(item) {
      document.getElementById('mmId').value = item.id;
      document.getElementById('mmKategori').textContent = item.kategori;
      document.getElementById('mmNama').textContent = item.nama;
      document.getElementById('mmHarga').textContent = item.harga;
      document.getElementById('mmDeskripsi').textContent = item.deskripsi || 'Belum ada deskripsi untuk menu ini.';
      const media = document.getElementById('mmMedia');
      media.innerHTML = '';
      if (item.foto) {
        const img = document.createElement('img');
        img.src = item.foto;
        img.alt = item.nama;
        media.appendChild(img);
      } else {
        media.textContent = item.ikon;
      }
      document.getElementById('menuModal').classList.add('open');
    }
  </script>
  </main>
  <footer class="footer"> <?= date('Y') ?> Warung Kopi Mang Galing · Melayani dengan tulus dan senyuman.</footer>
</body>

</html>