<?php
# Mengaktifkan pemeriksaan tipe data ketat (strict typing)
declare(strict_types=1);

# Kelas token akses terkendali (analogi friend class) untuk membatasi siapa yang boleh mengekspor data audit pesanan
final class CashierAccessToken
{
    # Constructor privat agar token tidak bisa dibuat sembarangan dengan 'new', harus lewat factory issueForCashier()
    private function __construct(private string $role)
    {
    }

    # Factory method statis: hanya menerbitkan token jika peran yang diberikan adalah 'kasir'
    public static function issueForCashier(string $role): self
    {
        if ($role !== 'kasir')
            throw new RuntimeException('Token hanya dapat diterbitkan untuk kasir.');
        return new self($role);
    }

    # Memeriksa apakah token ini sah dimiliki oleh kasir
    public function isTrusted(): bool
    {
        return $this->role === 'kasir';
    }
}

# Kelas OrderAuditor yang bertugas melakukan audit daftar pesanan menggunakan CashierAccessToken
final class OrderAuditor
{
    # Menyimpan referensi OrderModel melalui constructor
    public function __construct(private OrderModel $orders)
    {
    }

    # Menjalankan ekspor data audit dari OrderModel dengan menyerahkan token kasir yang terverifikasi
    public function audit(CashierAccessToken $token): array
    {
        return $this->orders->exportForAuditor($token);
    }
}
