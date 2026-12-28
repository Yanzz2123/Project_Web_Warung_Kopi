<?php
# Memuat bootstrap aplikasi dan memastikan hanya admin yang sudah login dapat mengakses dashboard
require_once __DIR__ . '/../classes/bootstrap.php';
require_admin();

# Menentukan tab aktif pada dashboard ('pesanan', 'menu', atau 'qr'); default 'pesanan'
$tab = $_GET['tab'] ?? 'pesanan';
$error = '';

# Menangani seluruh aksi perubahan data (POST) seperti logout, CRUD menu, verifikasi bayar, antar, dan hapus pesanan
if ($_SERVER['REQUEST_METHOD'] === 'POST')
  try {
    # Memverifikasi token CSRF pada setiap permintaan POST
    verify_csrf();
    $a = $_POST['action'] ?? '';

    # Aksi keluar (logout): menghapus sesi admin dan mengalihkan ke halaman login
    if ($a === 'logout') {
      logout_admin();
      redirect('login.php?logout=1');
    }

    # Aksi simpan menu (tambah baru jika id_menu=0, atau perbarui jika id_menu ada)
    if ($a === 'menu_save') {
      $id = (int) ($_POST['id_menu'] ?? 0);
      $existing = $id ? $menus->findById($id) : null;
      # Memproses foto baru menjadi Data URI base64; jika tidak ada file baru, pertahankan foto lama
      $foto = $menus->uploadPhoto($_FILES['foto'] ?? null, $existing['foto'] ?? null);
      $d = ['nama_menu' => trim($_POST['nama_menu'] ?? ''), 'kategori' => $_POST['kategori'] ?? '', 'harga' => $_POST['harga'] ?? '', 'deskripsi' => trim($_POST['deskripsi'] ?? ''), 'foto' => $foto, 'tersedia' => isset($_POST['tersedia'])];
      if ($id)
        $menus->update($id, $d);
      else
        $menus->create($d);
      redirect('admin.php?tab=menu&saved=1');
    }

    # Aksi hapus menu berdasarkan id_menu
    if ($a === 'menu_delete') {
      $menus->delete((int) $_POST['id_menu']);
      redirect('admin.php?tab=menu&deleted=1');
    }

    # Aksi verifikasi pembayaran: jika id_pesanan > 0 cocokkan langsung, jika 0 cari otomatis lewat kode QR
    if ($a === 'verify_payment') {
      $id = (int) ($_POST['id_pesanan'] ?? 0);
      $token = trim($_POST['kode_qr'] ?? '');
      $cashPaid = isset($_POST['uang_bayar']) && $_POST['uang_bayar'] !== '' ? (int) $_POST['uang_bayar'] : null;
      if ($id > 0) {
        $orders->confirmPayment($id, $token, $cashPaid);
      } else {
        $id = $orders->confirmPaymentByToken($token, $cashPaid);
      }
      redirect('admin.php?tab=pesanan&id=' . $id . '&verified=1');
    }

    # Aksi menandai pesanan yang sudah lunas menjadi 'diantar'
    if ($a === 'deliver') {
      $id = (int) ($_POST['id_pesanan'] ?? 0);
      $orders->markDelivered($id);
      redirect('admin.php?tab=pesanan&id=' . $id . '&delivered=1');
    }

    # Aksi menghapus pesanan secara permanen dari database
    if ($a === 'order_delete') {
      $orders->deleteOrder((int) ($_POST['id_pesanan'] ?? 0));
      redirect('admin.php?tab=pesanan&deleted_order=1');
    }
  } catch (Throwable $e) {
    # Menangkap error validasi atau database untuk ditampilkan di alert dashboard
    $error = $e->getMessage();
  }

# Mengambil parameter pencarian dan filter status pesanan dari query string URL
$q = trim($_GET['q'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');
# Memuat daftar pesanan sesuai filter dan statistik KPI hari ini
$orderRows = $orders->all($q, $statusFilter);
$stats = $orders->statsToday();

# Menentukan pesanan yang sedang dipilih untuk panel detail kanan (default baris pertama jika ?id= kosong)
$selectedId = (int) ($_GET['id'] ?? 0);
$selectedOrder = null;
if ($selectedId) {
  $selectedOrder = $orders->findById($selectedId);
}
if (!$selectedOrder && $orderRows) {
  $selectedOrder = $orders->findById((int) $orderRows[0]['id_pesanan']);
}
# Mengambil rincian item menu untuk pesanan yang sedang dipilih
$selectedDetails = $selectedOrder ? $orders->details((int) $selectedOrder['id_pesanan']) : [];

# Memuat daftar menu (terfilter kata kunci mq jika ada), data menu yang sedang diedit, dan daftar pesanan menunggu bayar
$menuRows = $menus->search(trim($_GET['mq'] ?? ''));
$edit = isset($_GET['edit']) ? $menus->findById((int) $_GET['edit']) : null;
$pendingOrders = array_values(array_filter($orders->all('', 'menunggu_bayar')));
?>
<!doctype html>
<html lang="id">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Panel Kasir | Warung Kopi Mang Galing</title>
  <link rel="stylesheet" href="../assets/css/style.css?v=2">
</head>

<body>
  <div class="admin-shell">
    <aside class="sidebar">
      <div>
        <div class="eyebrow"></div>
        <div class="brand" style="margin-top:4px;line-height:24px">Warung Kopi Mang<br>Galing</div>
        <nav>
          <a class="<?= $tab === 'pesanan' ? 'active' : '' ?>" href="admin.php?tab=pesanan">▤ Pesanan Masuk</a>
          <a class="<?= $tab === 'menu' ? 'active' : '' ?>" href="admin.php?tab=menu">☕ Kelola Menu</a>
          <a class="<?= $tab === 'qr' ? 'active' : '' ?>" href="admin.php?tab=qr">▦ QR Meja</a>
        </nav>
      </div>
      <div>
        <a class="muted" style="display:block;font-size:13px;margin-bottom:10px" href="../index.php">↗ Lihat website
          pelanggan</a>
        <div class="muted" style="font-size:12px;margin-bottom:10px">Selamat Datang <?= e($_SESSION['admin_name'] ?? 'Pak Galing') ?></div>
        <form method="post">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="logout">
          <button class="btn secondary sm" style="width:100%" type="submit">Keluar</button>
        </form>
      </div>
    </aside>

    <main class="admin-main">
      <?php if ($error): ?>
        <div class="alert error"><?= e($error) ?></div><?php endif; ?>
      <?php if (isset($_GET['verified'])): ?>
        <div class="alert">Pembayaran berhasil diverifikasi.</div><?php endif; ?>
      <?php if (isset($_GET['delivered'])): ?>
        <div class="alert">Status pesanan diperbarui menjadi diantar.</div><?php endif; ?>
      <?php if (isset($_GET['deleted_order'])): ?>
        <div class="alert">Pesanan berhasil dihapus.</div><?php endif; ?>
      <?php if (isset($_GET['saved']) || isset($_GET['deleted'])): ?>
        <div class="alert">Data menu berhasil diperbarui.</div><?php endif; ?>

      <?php if ($tab === 'menu'): ?>
        <div class="row" style="margin-bottom:18px">
          <div>
            <h1 class="headline-lg" style="margin:0 0 4px">Kelola Menu Makanan &amp; Minuman</h1>
            <p class="muted" style="margin:0">Konfirmasi pesanan dan pembayaran pelanggan</p>
          </div>
          <a class="btn" href="admin.php?tab=menu#form-menu">＋ Tambah Menu</a>
        </div>
        <div class="two-col" style="margin-bottom:20px">
          <section class="panel" id="form-menu" style="margin:0">
            <h2 class="headline-sm" style="margin-bottom:14px"><?= $edit ? 'Ubah Menu' : 'Tambah Menu' ?></h2>
            <form method="post" enctype="multipart/form-data">
              <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
              <input type="hidden" name="action" value="menu_save">
              <input type="hidden" name="id_menu" value="<?= e($edit['id_menu'] ?? '') ?>">
              <label class="label" for="nama_menu">Nama menu</label>
              <input class="input" id="nama_menu" name="nama_menu" maxlength="100" required
                value="<?= e($edit['nama_menu'] ?? '') ?>">
              <label class="label" for="kategori">Kategori</label>
              <select class="input" id="kategori" name="kategori"
                required><?php foreach (['Kopi', 'Non-Kopi', 'Makanan'] as $c): ?>
                  <option <?= $c === ($edit['kategori'] ?? 'Kopi') ? 'selected' : '' ?>><?= $c ?></option><?php endforeach; ?>
              </select>
              <label class="label" for="harga">Harga (Rupiah)</label>
              <input class="input tabular" id="harga" type="number" min="1" max="10000000" name="harga" required
                value="<?= e($edit['harga'] ?? '') ?>">
              <label class="label" for="deskripsi">Deskripsi menu (opsional)</label>
              <textarea class="input" id="deskripsi" name="deskripsi" rows="2" maxlength="500"
                placeholder="Contoh: Espresso dengan susu segar dan gula aren..."><?= e($edit['deskripsi'] ?? '') ?></textarea>
              <label class="label" for="foto">Foto menu (JPG, PNG, WebP · maks. 2 MB)</label>
              <?php if (!empty($edit['foto']) && str_starts_with((string) $edit['foto'], 'data:image/')): ?>
                <img class="photo-preview" src="<?= e($edit['foto']) ?>" alt="<?= e($edit['nama_menu']) ?>">
              <?php endif; ?>
              <input class="input" id="foto" type="file" name="foto" accept="image/jpeg,image/png,image/webp">
              <label style="display:flex;align-items:center;gap:8px;margin-bottom:16px;cursor:pointer">
                <input type="checkbox" name="tersedia" <?= !isset($edit) || $edit['tersedia'] ? 'checked' : '' ?>> Tersedia untuk
                dipesan
              </label>
              <div class="actions">
                <button class="btn" type="submit">Simpan Menu</button>
                <a class="btn secondary" href="admin.php?tab=menu">Batal</a>
              </div>
            </form>
          </section>
          <section class="panel" style="margin:0">
            <h2 class="headline-sm" style="margin-bottom:14px">Pencarian Menu</h2>
            <form method="get">
              <input type="hidden" name="tab" value="menu">
              <label class="label" for="mq">Kata kunci</label>
              <input class="input" id="mq" name="mq" value="<?= e($_GET['mq'] ?? '') ?>"
                placeholder="Cari nama atau kategori">
              <button class="btn" type="submit">Cari Menu</button>
            </form>
            <p class="muted" style="margin-top:14px;margin-bottom:0">Pilih <b>Ubah</b> pada tabel di bawah untuk memuat
              data serta mengganti foto menu.</p>
          </section>
        </div>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>Menu</th>
                <th>Kategori</th>
                <th>Harga</th>
                <th>Ketersediaan</th>
                <th>Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($menuRows as $m):
                $hasPhoto = !empty($m['foto']) && str_starts_with((string) $m['foto'], 'data:image/'); ?>
                <tr>
                  <td>
                    <div class="actions" style="flex-wrap:nowrap">
                      <?php if ($hasPhoto): ?>
                        <img class="menu-thumb" src="<?= e($m['foto']) ?>" alt="<?= e($m['nama_menu']) ?>">
                      <?php else: ?>
                        <div class="menu-thumb"><?= $m['kategori'] === 'Kopi' ? '☕' : ($m['kategori'] === 'Makanan' ? '🍞' : '🥤') ?></div>
                      <?php endif; ?>
                      <div>
                        <b><?= e($m['nama_menu']) ?></b>
                        <?php if (!empty($m['deskripsi'])): ?>
                          <div class="muted" style="font-size:12px;max-width:260px"><?= e($m['deskripsi']) ?></div>
                        <?php endif; ?>
                      </div>
                    </div>
                  </td>
                  <td><span class="pill"><?= e($m['kategori']) ?></span></td>
                  <td class="tabular"><?= rupiah($m['harga']) ?></td>
                  <td><span
                      class="status <?= $m['tersedia'] ? 'paid' : 'neutral' ?>"><?= $m['tersedia'] ? 'Tersedia' : 'Habis' ?></span></td>
                  <td>
                    <div class="actions">
                      <a class="btn secondary sm" href="admin.php?tab=menu&edit=<?= $m['id_menu'] ?>#form-menu">Ubah</a>
                      <form method="post" onsubmit="return confirm('Hapus menu ini?')">
                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="menu_delete">
                        <input type="hidden" name="id_menu" value="<?= $m['id_menu'] ?>">
                        <button class="btn danger sm" type="submit">Hapus</button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

      <?php elseif ($tab === 'qr'): ?>
        <h1 class="headline-lg" style="margin:0 0 4px">QR Code Meja Pelanggan</h1>
        <p class="muted" style="margin-bottom:18px">Cetak atau simpan QR berikut dan tempelkan pada meja. QR mengarahkan
          pelanggan ke website dengan nomor meja terisi otomatis.</p>
        <?php $basePath = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost'; ?>
        <div class="grid">
          <?php for ($i = 1; $i <= 12; $i++):
            $no = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            $url = $scheme . '://' . $host . $basePath . '/index.php?meja=' . $no; ?>
            <div class="card" style="text-align:center">
              <h2 class="headline-sm">Meja <span class="mono"><?= $no ?></span></h2>
              <div class="qrbox" id="qr<?= $i ?>"></div>
              <a class="btn secondary sm" href="<?= e($url) ?>" target="_blank">Uji QR Meja</a>
            </div>
          <?php endfor; ?>
        </div>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
        <script><?php for ($i = 1; $i <= 12; $i++):
          $no = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
          $url = $scheme . '://' . $host . $basePath . '/index.php?meja=' . $no; ?>new QRCode(document.getElementById('qr<?= $i ?>'), { text: <?= json_encode($url) ?>, width: 185, height: 185 }); <?php endfor; ?></script>

      <?php else: ?>
        <div class="row no-print" style="align-items:flex-start">
          <div>
            <h1 class="headline-lg" style="margin:0 0 4px">Daftar Pesanan Masuk</h1>
            <p class="muted" style="margin:0">Konfirmasi pembayaran dan antar pesanan pelanggan</p>
          </div>
          <button class="btn" type="button" onclick="document.getElementById('scanModal').classList.add('open')">▦ Scan QR
            Pelanggan</button>
        </div>

        <div class="stats-grid">
          <div class="stat-card">
            <div class="stat-label">Pesanan Hari Ini</div>
            <div class="stat-value"><?= (int) $stats['today_count'] ?></div>
            <div class="stat-sub">Antrian aktif saat ini: <?= (int) $stats['active_count'] ?></div>
          </div>
          <div class="stat-card">
            <div class="stat-label">Menunggu Pembayaran</div>
            <div class="stat-value warning"><?= (int) $stats['pending_count'] ?></div>
            <div class="stat-sub">Perlu scan QR di kasir</div>
          </div>
          <div class="stat-card">
            <div class="stat-label">Pendapatan Hari Ini</div>
            <div class="stat-value"><?= rupiah((int) $stats['revenue_today']) ?></div>
            <div class="stat-sub">QRIS &amp; Tunai terverifikasi</div>
          </div>
        </div>

        <div class="toolbar">
          <div class="chips">
            <?php $baseQ = $q !== '' ? '&q=' . urlencode($q) : ''; ?>
            <a class="chip <?= $statusFilter === '' ? 'active' : '' ?>" href="admin.php?tab=pesanan<?= $baseQ ?>">Semua</a>
            <a class="chip <?= $statusFilter === 'menunggu_bayar' ? 'active' : '' ?>"
              href="admin.php?tab=pesanan&status=menunggu_bayar<?= $baseQ ?>">Menunggu Bayar</a>
            <a class="chip <?= $statusFilter === 'lunas' ? 'active' : '' ?>"
              href="admin.php?tab=pesanan&status=lunas<?= $baseQ ?>">Siap Diantar</a>
          </div>
          <form method="get" class="search-box">
            <input type="hidden" name="tab" value="pesanan">
            <?php if ($statusFilter !== ''): ?><input type="hidden" name="status" value="<?= e($statusFilter) ?>"><?php endif; ?>
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <circle cx="11" cy="11" r="8" />
              <path d="m21 21-4.3-4.3" />
            </svg>
            <input class="input" name="q" value="<?= e($q) ?>" placeholder="Cari nama, meja, atau antrian...">
          </form>
        </div>

        <div class="master-detail">
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>Antrian</th>
                  <th>Pelanggan &amp; Meja</th>
                  <th>Metode</th>
                  <th>Total</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($orderRows as $o):
                  $isSelected = $selectedOrder && (int) $selectedOrder['id_pesanan'] === (int) $o['id_pesanan'];
                  $rowUrl = 'admin.php?tab=pesanan' . ($statusFilter !== '' ? '&status=' . urlencode($statusFilter) : '') . ($q !== '' ? '&q=' . urlencode($q) : '') . '&id=' . $o['id_pesanan'];
                  $st = $o['status_pesanan'];
                  $badgeClass = $st === 'lunas' ? 'paid' : ($st === 'diantar' ? 'neutral' : '');
                  $badgeText = $st === 'menunggu_bayar' ? 'Menunggu Scan' : ($st === 'lunas' ? 'Lunas · Siap Antar' : 'Diantar');
                  ?>
                  <tr class="clickable <?= $isSelected ? 'selected' : '' ?>" onclick="window.location=<?= json_encode($rowUrl) ?>">
                    <td class="mono"><?= e($o['nomor_antrian']) ?></td>
                    <td><?= e($o['nama_pelanggan']) ?> · Meja <?= e($o['nomor_meja']) ?></td>
                    <td><?= e($o['metode_bayar'] ?? '-') ?></td>
                    <td class="tabular"><b><?= rupiah($o['total_harga']) ?></b></td>
                    <td><span class="status <?= $badgeClass ?>"><?= e($badgeText) ?></span></td>
                  </tr>
                <?php endforeach; ?>
                <?php if (!$orderRows): ?>
                  <tr>
                    <td colspan="5" class="muted">Belum ada pesanan ditemukan.</td>
                  </tr><?php endif; ?>
              </tbody>
            </table>
          </div>

          <aside class="detail-card">
            <?php if ($selectedOrder):
              $jam = date('H:i', strtotime((string) $selectedOrder['created_at']));
              ?>
              <div class="mono muted"><?= e($selectedOrder['nomor_antrian']) ?></div>
              <h2 class="headline-sm" style="margin:4px 0"><?= e($selectedOrder['nama_pelanggan']) ?> · Meja
                <?= e($selectedOrder['nomor_meja']) ?></h2>
              <div class="muted" style="font-size:13px;margin-bottom:16px">Masuk pukul <?= e($jam) ?> WIB ·
                <?= e($selectedOrder['metode_bayar'] ?? '-') ?></div>

              <div style="border-top:1px solid var(--outline-variant);padding-top:14px;margin-bottom:14px">
                <div style="font-size:12px;font-weight:600;color:var(--on-surface-variant);margin-bottom:10px">Rincian Menu
                </div>
                <?php foreach ($selectedDetails as $d): ?>
                  <div class="row" style="padding:5px 0">
                    <span><?= e($d['jumlah']) ?>x <?= e($d['nama_menu']) ?></span>
                    <span class="tabular"><?= rupiah($d['subtotal']) ?></span>
                  </div>
                <?php endforeach; ?>
                <?php if (!empty($selectedOrder['catatan'])): ?>
                  <div class="muted" style="margin-top:10px;font-size:13px;padding:8px 10px;border-radius:var(--radius-default);background:var(--surface-container-low)">
                    <b>Catatan:</b> <?= e($selectedOrder['catatan']) ?>
                  </div>
                <?php endif; ?>
              </div>

              <div class="row" style="border-top:1px solid var(--outline-variant);padding-top:14px;margin-bottom:14px">
                <b>Total Tagihan</b>
                <b class="tabular" style="font-size:18px"><?= rupiah($selectedOrder['total_harga']) ?></b>
              </div>

              <?php if (($selectedOrder['metode_bayar'] ?? '') === 'Tunai' && $selectedOrder['uang_bayar'] !== null): ?>
                <div style="padding:10px 12px;border-radius:var(--radius-default);background:var(--surface-container-low);border:1px solid var(--outline-variant);margin-bottom:16px;font-size:13px">
                  <div class="row" style="margin-bottom:4px">
                    <span class="muted">Uang Tunai Diterima</span>
                    <b class="tabular"><?= rupiah($selectedOrder['uang_bayar']) ?></b>
                  </div>
                  <div class="row">
                    <span class="muted">Uang Kembalian</span>
                    <b class="tabular" style="color:var(--success)"><?= rupiah($selectedOrder['uang_kembalian'] ?? 0) ?></b>
                  </div>
                </div>
              <?php endif; ?>

              <div class="no-print" style="display:grid;gap:10px">
                <?php if ($selectedOrder['status_pesanan'] === 'menunggu_bayar'): ?>
                  <form method="post" style="display:grid;gap:10px">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="verify_payment">
                    <input type="hidden" name="id_pesanan" value="<?= $selectedOrder['id_pesanan'] ?>">
                    <input class="input mono" style="margin:0" name="kode_qr" placeholder="Scan / tempel kode QR pelanggan"
                      required>
                    <?php if (($selectedOrder['metode_bayar'] ?? '') === 'Tunai'): ?>
                      <div>
                        <label class="label" for="detailUangBayar">Uang diterima dari pelanggan (Rp)</label>
                        <input class="input tabular" style="margin:0 0 6px" type="number" id="detailUangBayar" name="uang_bayar"
                          min="<?= (int) $selectedOrder['total_harga'] ?>" required
                          placeholder="Minimal <?= (int) $selectedOrder['total_harga'] ?>"
                          oninput="updateChange(this.value, <?= (int) $selectedOrder['total_harga'] ?>, 'detailKembalian')">
                        <div class="row" style="font-size:13px;padding:6px 10px;border-radius:var(--radius-default);background:var(--surface-container-low)">
                          <span class="muted">Kembalian</span>
                          <b class="tabular" id="detailKembalian">Rp 0</b>
                        </div>
                      </div>
                    <?php endif; ?>
                    <button class="btn" style="width:100%" type="submit">✓ Konfirmasi Pembayaran</button>
                  </form>
                <?php elseif ($selectedOrder['status_pesanan'] === 'lunas'): ?>
                  <form method="post">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="deliver">
                    <input type="hidden" name="id_pesanan" value="<?= $selectedOrder['id_pesanan'] ?>">
                    <button class="btn" style="width:100%" type="submit">✓ Tandai Diantar</button>
                  </form>
                <?php endif; ?>
                <button class="btn secondary" style="width:100%" type="button" onclick="window.print()">🖨 Cetak Struk
                  Pembayaran</button>
                <form method="post" id="deleteOrderForm" onsubmit="return openDeleteOrderModal(event)">
                  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="order_delete">
                  <input type="hidden" name="id_pesanan" value="<?= $selectedOrder['id_pesanan'] ?>">
                  <button class="btn danger" style="width:100%" type="submit">🗑 Hapus Pesanan</button>
                </form>
              </div>
            <?php else: ?>
              <p class="muted" style="margin:0">Pilih pesanan di tabel untuk melihat rincian.</p>
            <?php endif; ?>
          </aside>
        </div>

        <div class="modal-backdrop" id="deleteOrderModal" onclick="if(event.target===this)this.classList.remove('open')">
          <div class="modal">
            <div class="row" style="margin-bottom:10px">
              <span class="pill">Konfirmasi Hapus</span>
              <button class="btn secondary sm" type="button" onclick="document.getElementById('deleteOrderModal').classList.remove('open')">✕</button>
            </div>
            <h2 class="headline-sm" style="margin:0 0 6px">Apakah Anda ingin menghapus riwayat pesanan ini?</h2>
            <p class="muted" style="margin-bottom:16px;font-size:13px">Data pesanan beserta rincian menu dan pembayarannya akan dihapus secara permanen.</p>
            <?php if ($selectedOrder): ?>
            <div style="padding:12px 14px;border-radius:var(--radius-default);background:var(--surface-container-low);border:1px solid var(--outline-variant);margin-bottom:18px;font-size:13px">
              <div class="row" style="margin-bottom:6px"><span class="muted">Antrean</span><b class="mono"><?= e($selectedOrder['nomor_antrian']) ?></b></div>
              <div class="row" style="margin-bottom:6px"><span class="muted">Pelanggan &amp; Meja</span><b><?= e($selectedOrder['nama_pelanggan']) ?> · Meja <?= e($selectedOrder['nomor_meja']) ?></b></div>
              <div class="row" style="padding-top:8px;margin-top:6px;border-top:1px solid var(--outline-variant)">
                <b>Total Tagihan</b>
                <b class="price tabular"><?= rupiah($selectedOrder['total_harga']) ?></b>
              </div>
            </div>
            <?php endif; ?>
            <div class="row" style="gap:10px">
              <button class="btn secondary" style="flex:1" type="button" onclick="document.getElementById('deleteOrderModal').classList.remove('open')">Batal</button>
              <button class="btn danger" style="flex:1" type="button" onclick="confirmDeleteOrderSubmit()">Ya, Hapus Pesanan</button>
            </div>
          </div>
        </div>
        <div class="modal-backdrop" id="scanModal" onclick="if(event.target===this)closeScanModal()">
          <div class="modal">
            <div class="row" style="margin-bottom:12px">
              <h2 class="headline-sm" style="margin:0">Scan QR Pelanggan</h2>
              <button class="btn secondary sm" type="button" onclick="closeScanModal()">✕</button>
            </div>
            <?php if ($pendingOrders): ?>
              <div style="margin-bottom:14px;padding:12px;border:1px solid var(--outline-variant);border-radius:var(--radius-default);background:var(--surface-container-low)">
                <label class="label" for="cameraSelect">Kamera (Internal / Eksternal)</label>
                <div class="actions" style="flex-wrap:nowrap;margin-bottom:10px">
                  <select class="input" id="cameraSelect" style="margin:0;flex:1"></select>
                  <button class="btn secondary sm" type="button" id="toggleCamBtn" onclick="toggleCameraScan()">Mulai Kamera</button>
                </div>
                <div id="qrReader" style="width:100%;border-radius:var(--radius-default);overflow:hidden"></div>
                <div id="camStatus" class="muted" style="font-size:12px;margin-top:6px">Pilih kamera lalu tekan Mulai Kamera, atau gunakan scanner QR eksternal (USB) pada kolom di bawah.</div>
              </div>
              <form method="post" id="scanVerifyForm">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="verify_payment">
                <label class="label" for="modal_id_pesanan">Pesanan menunggu bayar (opsional jika scan QR)</label>
                <select class="input" id="modal_id_pesanan" name="id_pesanan" onchange="syncModalOrder()">
                  <option value="0">Otomatis cocokkan dari kode QR</option>
                  <?php foreach ($pendingOrders as $po): ?>
                    <option value="<?= $po['id_pesanan'] ?>"
                      <?= ($selectedOrder && $selectedOrder['id_pesanan'] == $po['id_pesanan']) ? 'selected' : '' ?>>
                      <?= e($po['nomor_antrian']) ?> · <?= e($po['nama_pelanggan']) ?> (Meja <?= e($po['nomor_meja']) ?> · <?= e($po['metode_bayar']) ?>)</option>
                  <?php endforeach; ?>
                </select>
                <label class="label" for="modal_kode_qr">Kode verifikasi QR</label>
                <input class="input mono" id="modal_kode_qr" name="kode_qr" placeholder="Hasil scan kamera / scanner USB" required
                  autofocus oninput="syncModalByToken(this.value)">
                <div id="modalCashBox" style="display:none;margin-bottom:14px;padding:12px;border:1px solid var(--outline-variant);border-radius:var(--radius-default);background:var(--surface-container-low)">
                  <div class="row" style="font-size:13px;margin-bottom:8px">
                    <span class="muted">Total Tagihan Tunai</span>
                    <b class="tabular" id="modalTotalLabel">Rp 0</b>
                  </div>
                  <label class="label" for="modal_uang_bayar">Uang diterima dari pelanggan (Rp)</label>
                  <input class="input tabular" style="margin:0 0 8px" type="number" id="modal_uang_bayar" name="uang_bayar"
                    placeholder="Masukkan nominal uang tunai"
                    oninput="updateChange(this.value, currentModalTotal, 'modalKembalian')">
                  <div class="row" style="font-size:13px">
                    <span class="muted">Kembalian Pelanggan</span>
                    <b class="tabular" id="modalKembalian" style="color:var(--success)">Rp 0</b>
                  </div>
                </div>
                <button class="btn" style="width:100%" type="submit">✓ Konfirmasi Pembayaran</button>
              </form>
            <?php else: ?>
              <p class="muted" style="margin:0">Tidak ada pesanan yang menunggu pembayaran saat ini.</p>
            <?php endif; ?>
          </div>
        </div>
        <script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
        <script>
          let deleteOrderConfirmed = false;
          function openDeleteOrderModal(e) {
            if (deleteOrderConfirmed) return true;
            e.preventDefault();
            document.getElementById('deleteOrderModal')?.classList.add('open');
            return false;
          }
          function confirmDeleteOrderSubmit() {
            deleteOrderConfirmed = true;
            document.getElementById('deleteOrderModal')?.classList.remove('open');
            document.getElementById('deleteOrderForm')?.submit();
          }
          const PENDING_ORDERS = <?= json_encode(array_map(fn($po) => [
            'id' => (int) $po['id_pesanan'],
            'kode_qr' => (string) ($po['kode_qr'] ?? ''),
            'metode' => (string) ($po['metode_bayar'] ?? ''),
            'total' => (int) $po['total_harga'],
          ], $pendingOrders)) ?>;
          let currentModalTotal = 0;

          function formatRupiah(n) {
            return 'Rp ' + Number(n || 0).toLocaleString('id-ID');
          }

          function updateChange(paidVal, total, targetId) {
            const el = document.getElementById(targetId);
            if (!el) return;
            const paid = parseInt(paidVal || '0', 10);
            if (!paidVal || isNaN(paid)) {
              el.textContent = 'Rp 0';
              el.style.color = '';
              return;
            }
            const diff = paid - total;
            if (diff < 0) {
              el.textContent = 'Kurang ' + formatRupiah(Math.abs(diff));
              el.style.color = 'var(--error)';
            } else {
              el.textContent = formatRupiah(diff);
              el.style.color = 'var(--success)';
            }
          }

          function applyModalCashUI(orderMeta) {
            const box = document.getElementById('modalCashBox');
            const input = document.getElementById('modal_uang_bayar');
            const totalLbl = document.getElementById('modalTotalLabel');
            if (!box || !input) return;
            if (orderMeta && orderMeta.metode === 'Tunai') {
              currentModalTotal = orderMeta.total;
              box.style.display = 'block';
              totalLbl.textContent = formatRupiah(orderMeta.total);
              input.required = true;
              input.min = String(orderMeta.total);
              updateChange(input.value, orderMeta.total, 'modalKembalian');
            } else {
              currentModalTotal = 0;
              box.style.display = 'none';
              input.required = false;
              input.value = '';
            }
          }

          function syncModalOrder() {
            const id = parseInt(document.getElementById('modal_id_pesanan')?.value || '0', 10);
            const found = PENDING_ORDERS.find(o => o.id === id) || null;
            applyModalCashUI(found);
          }

          function syncModalByToken(token) {
            const clean = String(token || '').trim().toUpperCase();
            const found = PENDING_ORDERS.find(o => o.kode_qr === clean) || null;
            if (found) {
              const sel = document.getElementById('modal_id_pesanan');
              if (sel) sel.value = String(found.id);
              applyModalCashUI(found);
            }
          }

          let html5Qr = null;
          let camRunning = false;

          async function loadCameras() {
            const sel = document.getElementById('cameraSelect');
            if (!sel || typeof Html5Qrcode === 'undefined') return;
            try {
              const devices = await Html5Qrcode.getCameras();
              sel.innerHTML = '';
              if (!devices.length) {
                sel.innerHTML = '<option value="">Kamera tidak ditemukan</option>';
                return;
              }
              devices.forEach((d, idx) => {
                const opt = document.createElement('option');
                opt.value = d.id;
                opt.textContent = d.label || ('Kamera ' + (idx + 1));
                sel.appendChild(opt);
              });
            } catch {
              sel.innerHTML = '<option value="">Izin kamera diperlukan</option>';
            }
          }

          async function toggleCameraScan() {
            const btn = document.getElementById('toggleCamBtn');
            const statusEl = document.getElementById('camStatus');
            const camId = document.getElementById('cameraSelect')?.value;
            if (typeof Html5Qrcode === 'undefined') {
              statusEl.textContent = 'Pustaka kamera belum termuat (periksa koneksi internet).';
              return;
            }
            if (camRunning && html5Qr) {
              await html5Qr.stop();
              camRunning = false;
              btn.textContent = 'Mulai Kamera';
              statusEl.textContent = 'Kamera dihentikan.';
              return;
            }
            if (!camId) {
              await loadCameras();
            }
            const targetId = document.getElementById('cameraSelect')?.value;
            if (!targetId) {
              statusEl.textContent = 'Kamera tidak tersedia atau izin ditolak.';
              return;
            }
            if (!html5Qr) html5Qr = new Html5Qrcode('qrReader');
            try {
              await html5Qr.start(targetId, { fps: 10, qrbox: { width: 220, height: 220 } }, (decodedText) => {
                const token = decodedText.trim().toUpperCase();
                document.getElementById('modal_kode_qr').value = token;
                const found = PENDING_ORDERS.find(o => o.kode_qr === token) || null;
                document.getElementById('modal_id_pesanan').value = found ? String(found.id) : '0';
                stopCameraQuiet();
                if (found && found.metode === 'Tunai') {
                  applyModalCashUI(found);
                  statusEl.textContent = 'QR Tunai terbaca (' + token + '). Masukkan uang dari pelanggan di bawah.';
                  document.getElementById('modal_uang_bayar')?.focus();
                } else {
                  statusEl.textContent = 'QR terbaca: ' + token + ' — memverifikasi...';
                  document.getElementById('scanVerifyForm').submit();
                }
              });
              camRunning = true;
              btn.textContent = 'Stop Kamera';
              statusEl.textContent = 'Arahkan QR pelanggan ke kamera...';
            } catch {
              statusEl.textContent = 'Gagal mengakses kamera. Pastikan izin kamera aktif.';
            }
          }

          function stopCameraQuiet() {
            if (camRunning && html5Qr) {
              html5Qr.stop().catch(() => {});
              camRunning = false;
              const btn = document.getElementById('toggleCamBtn');
              if (btn) btn.textContent = 'Mulai Kamera';
            }
          }

          function closeScanModal() {
            stopCameraQuiet();
            document.getElementById('scanModal').classList.remove('open');
          }

          document.addEventListener('DOMContentLoaded', () => {
            const modal = document.getElementById('scanModal');
            if (modal) {
              const obs = new MutationObserver(() => {
                if (modal.classList.contains('open')) {
                  loadCameras();
                  syncModalOrder();
                }
              });
              obs.observe(modal, { attributes: true, attributeFilter: ['class'] });
            }
          });
        </script>
      <?php endif; ?>
    </main>
  </div>
</body>

</html>