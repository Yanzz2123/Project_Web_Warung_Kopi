<?php
# Mengaktifkan pemeriksaan tipe data ketat (strict typing)
declare(strict_types=1);

# Kelas final OrderModel turunan BaseModel untuk mengelola transaksi pesanan, pembayaran, dan status pengiriman
final class OrderModel extends BaseModel
{
    # Memvalidasi data checkout: nama pelanggan (maks 100), format nomor meja (1-10 karakter), dan keranjang tidak kosong
    protected function validate(array $d): bool
    {
        return trim((string) ($d['nama_pelanggan'] ?? '')) !== '' && mb_strlen((string) $d['nama_pelanggan']) <= 100 && preg_match('/^[A-Za-z0-9 -]{1,10}$/', (string) ($d['nomor_meja'] ?? '')) === 1 && !empty($d['items']) && is_array($d['items']);
    }

    # Memastikan kolom catatan sudah tersedia di tabel pesanan
    private function ensureOrderNotesColumn(): void
    {
        if (!$this->pdo->query("SHOW COLUMNS FROM pesanan LIKE 'catatan'")->fetch()) {
            $this->pdo->exec('ALTER TABLE pesanan ADD COLUMN catatan TEXT NULL DEFAULT NULL AFTER total_harga');
        }
    }

    # Membuat pesanan baru beserta detail item dan catatan pembayaran dalam satu transaksi database atomik
    public function createOrder(array $d, string $method, string $secret): int
    {
        $this->ensureOrderNotesColumn();
        # Memastikan data pelanggan, keranjang, dan metode pembayaran ('QRIS' atau 'Tunai') valid
        if (!$this->validate($d))
            throw new InvalidArgumentException('Nama, nomor meja, atau keranjang tidak valid.');
        if (!in_array($method, ['QRIS', 'Tunai'], true))
            throw new InvalidArgumentException('Metode pembayaran tidak dikenal.');

        # Memulai transaksi database agar jika salah satu INSERT gagal, semua perubahan dibatalkan (rollback)
        $this->pdo->beginTransaction();
        try {
            $total = 0;
            $rows = [];
            # Mengambil daftar ID menu dari keranjang dan memastikannya bertipe integer
            $ids = array_map('intval', array_keys($d['items']));
            if (!$ids)
                throw new InvalidArgumentException('Keranjang kosong.');

            # Mengambil harga resmi menu dari database (hanya menu yang tersedia=1) agar harga tidak bisa dimanipulasi dari client
            $in = implode(',', array_fill(0, count($ids), '?'));
            $st = $this->pdo->prepare("SELECT id_menu,nama_menu,harga FROM menu WHERE tersedia=1 AND id_menu IN ($in)");
            $st->execute($ids);
            $menus = [];
            foreach ($st->fetchAll() as $m)
                $menus[(int) $m['id_menu']] = $m;

            # Menghitung subtotal tiap item dan total harga pesanan berdasarkan harga database
            foreach ($d['items'] as $id => $qty) {
                $id = (int) $id;
                $qty = filter_var($qty, FILTER_VALIDATE_INT);
                if (!$qty || $qty < 1 || $qty > 50 || !isset($menus[$id]))
                    throw new InvalidArgumentException('Item keranjang tidak valid atau menu tidak tersedia.');
                $sub = $menus[$id]['harga'] * $qty;
                $total += $sub;
                $rows[] = [$id, $qty, $sub];
            }

            # Membuat nomor antrean unik berformat A-YYMMDD-XXX
            $queue = 'A-' . date('ymd') . '-' . str_pad((string) (random_int(1, 999)), 3, '0', STR_PAD_LEFT);
            $notes = mb_substr(trim((string) ($d['catatan'] ?? '')), 0, 500);
            # Menyimpan data utama pesanan dengan status awal 'menunggu_bayar'
            $s = $this->pdo->prepare("INSERT INTO pesanan(nama_pelanggan,nomor_meja,nomor_antrian,total_harga,catatan,status_pesanan) VALUES(?,?,?,?,?,'menunggu_bayar')");
            $s->execute([trim($d['nama_pelanggan']), trim($d['nomor_meja']), $queue, $total, $notes !== '' ? $notes : null]);
            $orderId = (int) $this->pdo->lastInsertId();

            # Menyimpan setiap baris item pesanan ke tabel detail_pesanan
            $detail = $this->pdo->prepare('INSERT INTO detail_pesanan(id_pesanan,id_menu,jumlah,subtotal) VALUES(?,?,?,?)');
            foreach ($rows as $r)
                $detail->execute([$orderId, ...$r]);

            # Memilih strategi pembayaran (QRIS/Tunai) lalu membuat kode verifikasi QR 8 karakter
            $strategy = $method === 'QRIS' ? new QrisPayment() : new CashPayment();
            $qrToken = $strategy->generateQrPayload($orderId, $secret);

            # Menyimpan catatan pembayaran dengan status awal 'pending'
            $pay = $this->pdo->prepare("INSERT INTO pembayaran(id_pesanan,metode_bayar,kode_qr,status_bayar) VALUES(?,?,?,'pending')");
            $pay->execute([$orderId, $method, $qrToken]);

            # Menyelesaikan transaksi secara permanen
            $this->pdo->commit();
            return $orderId;
        } catch (Throwable $e) {
            # Membatalkan seluruh perubahan jika terjadi kesalahan di tengah proses
            $this->pdo->rollBack();
            throw $e;
        }
    }

    # Mengambil satu data pesanan beserta informasi pembayarannya (LEFT JOIN pembayaran) berdasarkan id_pesanan
    public function findById(int $id): ?array
    {
        $this->ensureCashColumns();
        $s = $this->pdo->prepare('SELECT p.*,b.metode_bayar,b.kode_qr,b.status_bayar,b.waktu_bayar,b.uang_bayar,b.uang_kembalian FROM pesanan p LEFT JOIN pembayaran b ON b.id_pesanan=p.id_pesanan WHERE p.id_pesanan=?');
        $s->execute([$id]);
        return $s->fetch() ?: null;
    }

    # Mengambil daftar item menu yang dipesan pada satu pesanan tertentu
    public function details(int $id): array
    {
        $s = $this->pdo->prepare('SELECT d.*,m.nama_menu FROM detail_pesanan d JOIN menu m ON m.id_menu=d.id_menu WHERE d.id_pesanan=?');
        $s->execute([$id]);
        return $s->fetchAll();
    }

    # Mengambil daftar semua pesanan dengan filter pencarian (nama/meja/antrean) dan filter status opsional
    public function all(string $q = '', string $status = ''): array
    {
        $sql = 'SELECT p.*,b.metode_bayar,b.status_bayar,b.kode_qr FROM pesanan p LEFT JOIN pembayaran b ON b.id_pesanan=p.id_pesanan WHERE (p.nama_pelanggan LIKE ? OR p.nomor_meja LIKE ? OR p.nomor_antrian LIKE ?)';
        $v = '%' . $q . '%';
        $params = [$v, $v, $v];
        # Menambahkan filter status jika nilai status termasuk daftar yang diizinkan
        if (in_array($status, ['menunggu_bayar', 'lunas', 'diantar'], true)) {
            $sql .= ' AND p.status_pesanan = ?';
            $params[] = $status;
        }
        $sql .= ' ORDER BY p.created_at DESC';
        $s = $this->pdo->prepare($sql);
        $s->execute($params);
        return $s->fetchAll();
    }

    # Menghitung ringkasan statistik hari ini (total pesanan, antrean aktif, menunggu bayar, dan pendapatan terverifikasi)
    public function statsToday(): array
    {
        $row = $this->pdo->query("SELECT COUNT(CASE WHEN DATE(created_at)=CURDATE() THEN 1 END) AS today_count, COUNT(CASE WHEN status_pesanan IN ('menunggu_bayar','lunas') THEN 1 END) AS active_count, COUNT(CASE WHEN status_pesanan='menunggu_bayar' THEN 1 END) AS pending_count, COALESCE(SUM(CASE WHEN DATE(created_at)=CURDATE() AND status_pesanan IN ('lunas','diantar') THEN total_harga ELSE 0 END),0) AS revenue_today FROM pesanan")->fetch();
        return $row ?: ['today_count' => 0, 'active_count' => 0, 'pending_count' => 0, 'revenue_today' => 0];
    }

    # Memastikan kolom uang_bayar dan uang_kembalian sudah tersedia di tabel pembayaran
    private function ensureCashColumns(): void
    {
        if (!$this->pdo->query("SHOW COLUMNS FROM pembayaran LIKE 'uang_bayar'")->fetch()) {
            $this->pdo->exec('ALTER TABLE pembayaran ADD COLUMN uang_bayar INT UNSIGNED NULL DEFAULT NULL AFTER status_bayar');
        }
        if (!$this->pdo->query("SHOW COLUMNS FROM pembayaran LIKE 'uang_kembalian'")->fetch()) {
            $this->pdo->exec('ALTER TABLE pembayaran ADD COLUMN uang_kembalian INT UNSIGNED NULL DEFAULT NULL AFTER uang_bayar');
        }
    }

    # Memverifikasi pembayaran pesanan berdasarkan id_pesanan, mencocokkan kode QR, dan menghitung kembalian untuk Tunai
    public function confirmPayment(int $id, string $token, ?int $cashPaid = null): void
    {
        $this->ensureCashColumns();
        $this->pdo->beginTransaction();
        try {
            # Mengunci baris pembayaran dan mengambil total_harga serta metode_bayar selama transaksi
            $s = $this->pdo->prepare("SELECT b.kode_qr,b.status_bayar,b.metode_bayar,p.total_harga FROM pembayaran b JOIN pesanan p ON p.id_pesanan=b.id_pesanan WHERE b.id_pesanan=? FOR UPDATE");
            $s->execute([$id]);
            $p = $s->fetch();
            # Membandingkan kode QR secara timing-safe setelah menormalkan huruf besar dan spasi
            if (!$p || !hash_equals($p['kode_qr'], strtoupper(trim($token))))
                throw new RuntimeException('Kode verifikasi tidak cocok.');
            # Jika belum terverifikasi, proses pembayaran (validasi uang tunai jika metode 'Tunai')
            if ($p['status_bayar'] !== 'terverifikasi') {
                $total = (int) $p['total_harga'];
                $uangBayar = null;
                $uangKembalian = null;
                if ($p['metode_bayar'] === 'Tunai') {
                    if ($cashPaid === null || $cashPaid < $total) {
                        throw new InvalidArgumentException('Uang tunai yang diberikan kurang dari total tagihan.');
                    }
                    $uangBayar = $cashPaid;
                    $uangKembalian = $cashPaid - $total;
                }
                $u = $this->pdo->prepare("UPDATE pembayaran SET status_bayar='terverifikasi',uang_bayar=?,uang_kembalian=?,waktu_bayar=NOW() WHERE id_pesanan=?");
                $u->execute([$uangBayar, $uangKembalian, $id]);
                $o = $this->pdo->prepare("UPDATE pesanan SET status_pesanan='lunas' WHERE id_pesanan=?");
                $o->execute([$id]);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    # Memverifikasi pembayaran cukup dari kode QR saja (mencari id_pesanan otomatis dari tabel pembayaran)
    public function confirmPaymentByToken(string $token, ?int $cashPaid = null): int
    {
        $clean = strtoupper(trim($token));
        if ($clean === '') throw new InvalidArgumentException('Kode verifikasi QR tidak boleh kosong.');
        $s = $this->pdo->prepare('SELECT id_pesanan FROM pembayaran WHERE kode_qr = ? LIMIT 1');
        $s->execute([$clean]);
        $id = (int) ($s->fetchColumn() ?: 0);
        if (!$id) throw new RuntimeException('Kode verifikasi QR tidak ditemukan.');
        $this->confirmPayment($id, $clean, $cashPaid);
        return $id;
    }

    # Mengubah status pesanan dari 'lunas' menjadi 'diantar' setelah makanan/minuman disajikan ke meja
    public function markDelivered(int $id): void
    {
        $s = $this->pdo->prepare("UPDATE pesanan SET status_pesanan='diantar' WHERE id_pesanan=? AND status_pesanan='lunas'");
        $s->execute([$id]);
    }

    # Menghapus pesanan secara permanen (detail_pesanan dan pembayaran ikut terhapus lewat ON DELETE CASCADE)
    public function deleteOrder(int $id): void
    {
        $s = $this->pdo->prepare('DELETE FROM pesanan WHERE id_pesanan=?');
        $s->execute([$id]);
    }

    # Magic method __call() untuk dynamic overloading pencarian: findByStatus($status) dan findByMeja($meja)
    public function __call(string $name, array $arguments): mixed
    {
        $allowed = ['findByStatus' => 'status_pesanan', 'findByMeja' => 'nomor_meja'];
        if (!isset($allowed[$name]))
            throw new BadMethodCallException("Metode {$name} tidak tersedia.");
        if (count($arguments) !== 1 || !is_string($arguments[0]) || trim($arguments[0]) === '')
            throw new InvalidArgumentException('Filter harus memiliki tepat satu argumen string yang tidak kosong.');
        $sql = 'SELECT * FROM pesanan WHERE ' . $allowed[$name] . ' = ? ORDER BY created_at DESC';
        $s = $this->pdo->prepare($sql);
        $s->execute([$arguments[0]]);
        return $s->fetchAll();
    }

    # Mengekspor ringkasan pesanan untuk keperluan audit jika token kasir terpercaya (CashierAccessToken)
    public function exportForAuditor(CashierAccessToken $token): array
    {
        if (!$token->isTrusted())
            throw new RuntimeException('Akses auditor ditolak.');
        return $this->pdo->query('SELECT id_pesanan,nama_pelanggan,nomor_meja,total_harga,status_pesanan,created_at FROM pesanan ORDER BY created_at DESC')->fetchAll();
    }
}
