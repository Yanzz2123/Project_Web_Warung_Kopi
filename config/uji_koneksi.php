<?php
# Memuat kelas Database dari folder class/ menggunakan path relatif terhadap file ini
require_once __DIR__ . '/../config/Database.php';

try {
    # Membuat objek Database dan memastikan koneksi PDO aktif
    $db = new Database();
    $pdo = $db->connection();
    # Menjalankan query ringan untuk memverifikasi koneksi ke server MySQL/MariaDB
    $pdo->query('SELECT 1');
    echo "Koneksi database berhasil";
} catch (Throwable $e) {
    echo "Koneksi database gagal: " . $e->getMessage();
}
