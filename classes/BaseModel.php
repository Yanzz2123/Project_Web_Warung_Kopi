<?php
# Mengaktifkan pemeriksaan tipe data ketat (strict typing)
declare(strict_types=1);

# Kelas abstrak induk (BaseModel) sebagai kerangka dasar bagi semua model (AdminModel, MenuModel, OrderModel)
abstract class BaseModel {
    # Properti protected agar koneksi PDO dapat diwarisi dan dipakai oleh kelas turunan
    protected PDO $pdo;

    # Constructor: menerima objek PDO melalui dependency injection dan menyimpannya ke properti $pdo
    public function __construct(PDO $pdo) { $this->pdo = $pdo; }

    # Metode dasar untuk mengambil seluruh data (dapat di-override oleh kelas turunan)
    public function findAll(): array { return []; }

    # Metode dasar untuk mencari satu baris data berdasarkan ID (dapat di-override oleh kelas turunan)
    public function findById(int $id): ?array { return null; }

    # Metode dasar validasi input (protected agar hanya dipanggil di dalam model/turunannya)
    protected function validate(array $data): bool { return true; }
}
