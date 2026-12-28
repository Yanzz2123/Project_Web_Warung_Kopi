<?php
# Mengaktifkan pemeriksaan tipe data ketat (strict typing)
declare(strict_types=1);

# Kelas final AdminModel turunan BaseModel untuk mengelola data dan autentikasi akun kasir/admin
final class AdminModel extends BaseModel {
    # Mengambil data admin berdasarkan id_admin tanpa menyertakan hash kata sandi
    public function findById(int $id): ?array {
        # Menyiapkan prepared statement untuk mencegah SQL injection
        $s = $this->pdo->prepare('SELECT id_admin, username, nama_lengkap, created_at FROM admin WHERE id_admin = ?');
        $s->execute([$id]);
        # Mengembalikan array data admin atau null jika tidak ditemukan
        return $s->fetch() ?: null;
    }

    # Memverifikasi username dan kata sandi saat login admin
    public function authenticate(string $username, string $password): ?array {
        # Menghapus spasi berlebih di awal/akhir username
        $username = trim($username);
        # Menolak langsung jika username atau password kosong
        if ($username === '' || $password === '') return null;
        # Memastikan tabel admin dan akun bawaan sudah tersedia sebelum query
        $this->ensureDefaultAdmin();
        # Mencari akun admin berdasarkan username
        $s = $this->pdo->prepare('SELECT id_admin, username, password_hash, nama_lengkap FROM admin WHERE username = ? LIMIT 1');
        $s->execute([$username]);
        $row = $s->fetch();
        # Memeriksa apakah akun ada dan kata sandi cocok (plain text atau hash lama jika masih ada)
        $stored = (string) ($row['password_hash'] ?? '');
        $valid = str_starts_with($stored, '$2y$') ? password_verify($password, $stored) : hash_equals($stored, $password);
        if (!$row || !$valid) return null;
        # Menghapus password_hash dari hasil agar tidak tersimpan ke session
        unset($row['password_hash']);
        return $row;
    }

    # Membuat tabel admin dan akun bawaan secara otomatis jika belum ada di database
    private function ensureDefaultAdmin(): void {
        # Membuat tabel admin jika belum pernah dibuat
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS admin (id_admin INT AUTO_INCREMENT PRIMARY KEY, username VARCHAR(50) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL, nama_lengkap VARCHAR(100) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
        # Menghitung jumlah baris di tabel admin
        $count = (int)$this->pdo->query('SELECT COUNT(*) FROM admin')->fetchColumn();
        # Jika tabel admin masih kosong, sisipkan satu akun kasir bawaan tanpa hash
        if ($count === 0) {
            $s = $this->pdo->prepare('INSERT INTO admin(username, password_hash, nama_lengkap) VALUES(?, ?, ?)');
            $s->execute(['manggaling123', 'galing123', 'Pak Galing']);
        }
    }
}
