<?php
# Mengaktifkan pemeriksaan tipe data ketat (strict typing)
declare(strict_types=1);

# Kelas abstrak PaymentStrategy sebagai pola Strategy untuk variasi metode pembayaran
abstract class PaymentStrategy {
    # Metode abstrak label() yang wajib di-override oleh setiap kelas turunan metode pembayaran
    abstract public function label(): string;

    # Metode final agar algoritma pembuatan kode verifikasi QR tidak bisa diubah oleh kelas turunan
    final public function generateQrPayload(int $orderId, string $secret): string {
        # Menghitung HMAC-SHA256 dari label metode, ID pesanan, dan secret acak lalu mengambil 8 karakter huruf besar
        return strtoupper(substr(hash_hmac('sha256', $this->label().':'.$orderId.':'.$secret, 'WKM-CASHIER-VERIFY'), 0, 8));
    }
}

# Strategi pembayaran QRIS yang mengembalikan label 'QRIS'
final class QrisPayment extends PaymentStrategy {
    public function label(): string { return 'QRIS'; }
}

# Strategi pembayaran Tunai yang mengembalikan label 'Tunai'
final class CashPayment extends PaymentStrategy {
    public function label(): string { return 'Tunai'; }
}
