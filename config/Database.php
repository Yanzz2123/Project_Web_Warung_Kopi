<?php
# Mengaktifkan pemeriksaan tipe data ketat (strict typing) di PHP 8
declare(strict_types=1);

# Kelas final Database untuk mengelola koneksi tunggal ke MySQL/MariaDB via PDO
final class Database
{
    # Properti privat untuk menyimpan instance koneksi PDO (null jika belum/sudah ditutup)
    private ?PDO $pdo = null;

    # Constructor: otomatis dijalankan saat objek Database dibuat untuk membuka koneksi database
    public function __construct()
    {
        # Mengambil konfigurasi host, port, nama database, user, dan password dari environment atau nilai bawaan
        $host = getenv('DB_HOST') ?: '127.0.0.1';
        $port = getenv('DB_PORT') ?: '3306';
        $name = getenv('DB_NAME') ?: 'warung_kopi_mang_galing';
        $user = getenv('DB_USER') ?: 'root';
        $pass = getenv('DB_PASS') ?: 'Raden1904';

        try {
            # Membuat koneksi PDO dengan charset utf8mb4, mode error exception, fetch array asosiatif, dan prepared statement asli
            $this->pdo = new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4", $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false
            ]);
        } catch (PDOException $e) {
            # Mencatat detail error asli ke log server tanpa membocorkan kredensial ke pengguna
            error_log($e->getMessage());
            # Melempar RuntimeException dengan pesan ramah pengguna jika koneksi gagal
            throw new RuntimeException('Koneksi database gagal. Periksa konfigurasi database dan jalankan SQL.');
        }
    }

    # Mengembalikan objek PDO yang aktif agar bisa dipakai oleh kelas-kelas Model
    public function connection(): PDO
    {
        # Memastikan koneksi masih tersedia sebelum dikembalikan
        if (!$this->pdo)
            throw new RuntimeException('Koneksi database tidak tersedia.');
        return $this->pdo;
    }

    # Destructor: membersihkan referensi PDO saat objek dihancurkan agar koneksi tertutup rapi
    public function __destruct()
    {
        $this->pdo = null;
    }
}
