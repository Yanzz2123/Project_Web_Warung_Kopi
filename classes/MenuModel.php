<?php
# Mengaktifkan pemeriksaan tipe data ketat (strict typing)
declare(strict_types=1);

# Kelas final MenuModel turunan BaseModel untuk mengelola CRUD menu, pencarian, deskripsi, dan foto
final class MenuModel extends BaseModel {
    # Daftar tipe MIME gambar yang diizinkan untuk diunggah sebagai foto menu
    private const ALLOWED_MIME = ['image/jpeg', 'image/png', 'image/webp'];

    # Mengambil seluruh daftar menu, diurutkan dari yang tersedia, kategori, lalu nama menu
    public function findAll(): array { return $this->pdo->query('SELECT * FROM menu ORDER BY tersedia DESC, kategori, nama_menu')->fetchAll(); }

    # Mencari satu data menu berdasarkan id_menu
    public function findById(int $id): ?array { $s=$this->pdo->prepare('SELECT * FROM menu WHERE id_menu=?'); $s->execute([$id]); return $s->fetch() ?: null; }

    # Mencari menu berdasarkan kata kunci pada nama_menu atau kategori menggunakan LIKE
    public function search(string $q): array { $s=$this->pdo->prepare('SELECT * FROM menu WHERE nama_menu LIKE ? OR kategori LIKE ? ORDER BY nama_menu'); $like='%'.$q.'%'; $s->execute([$like,$like]); return $s->fetchAll(); }

    # Memvalidasi input menu: nama tidak kosong (maks 100 karakter), kategori valid, dan harga bilangan bulat > 0
    protected function validate(array $d): bool { return trim((string)($d['nama_menu']??''))!=='' && mb_strlen(trim((string)$d['nama_menu']))<=100 && in_array($d['kategori']??'', ['Kopi','Non-Kopi','Makanan'], true) && filter_var($d['harga']??null,FILTER_VALIDATE_INT)!==false && (int)$d['harga']>0; }

    # Memproses file foto yang diunggah dan mengubahnya menjadi string Data URI base64 untuk disimpan di database
    public function uploadPhoto(?array $file, ?string $oldPhoto = null): ?string {
        # Jika tidak ada file baru yang diunggah, pertahankan foto lama
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return $oldPhoto;
        # Memastikan proses upload PHP tidak mengalami error
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new RuntimeException('Gagal mengunggah foto menu.');
        # Membatasi ukuran file maksimal 2 MB
        if (($file['size'] ?? 0) > 2 * 1024 * 1024) throw new InvalidArgumentException('Ukuran foto maksimal 2 MB.');
        $tmp = (string)($file['tmp_name'] ?? '');
        # Memastikan file sementara benar-benar berasal dari HTTP POST upload yang sah
        if ($tmp === '' || !is_uploaded_file($tmp)) throw new RuntimeException('File foto tidak valid.');
        # Mendeteksi tipe MIME asli file (bukan dari ekstensi) untuk keamanan
        $mime = class_exists('finfo') ? (new finfo(FILEINFO_MIME_TYPE))->file($tmp) : (getimagesize($tmp)['mime'] ?? '');
        if (!in_array($mime, self::ALLOWED_MIME, true)) throw new InvalidArgumentException('Format foto harus JPG, PNG, atau WebP.');
        # Membaca isi byte gambar lalu mengkodekannya ke base64 agar tersimpan di kolom MEDIUMTEXT database
        $bytes = file_get_contents($tmp);
        if ($bytes === false) throw new RuntimeException('Gagal membaca file foto menu.');
        return 'data:' . $mime . ';base64,' . base64_encode($bytes);
    }

    # Memastikan kolom deskripsi dan foto (MEDIUMTEXT) sudah tersedia di tabel menu
    private function ensureMenuColumns(): void {
        if (!$this->pdo->query("SHOW COLUMNS FROM menu LIKE 'deskripsi'")->fetch()) {
            $this->pdo->exec('ALTER TABLE menu ADD COLUMN deskripsi TEXT NULL DEFAULT NULL AFTER harga');
        }
        $fotoCol = $this->pdo->query("SHOW COLUMNS FROM menu LIKE 'foto'")->fetch();
        if (!$fotoCol) {
            $this->pdo->exec('ALTER TABLE menu ADD COLUMN foto MEDIUMTEXT NULL DEFAULT NULL AFTER deskripsi');
        } elseif (stripos((string)($fotoCol['Type'] ?? ''), 'varchar') !== false) {
            $this->pdo->exec('ALTER TABLE menu MODIFY COLUMN foto MEDIUMTEXT NULL DEFAULT NULL');
        }
    }

    # Menambahkan data menu baru ke database dan mengembalikan ID menu yang baru dibuat
    public function create(array $d): int {
        if(!$this->validate($d)) throw new InvalidArgumentException('Data menu tidak valid.');
        $this->ensureMenuColumns();
        $desc = trim((string)($d['deskripsi']??''));
        $s=$this->pdo->prepare('INSERT INTO menu(nama_menu,kategori,harga,deskripsi,foto,tersedia) VALUES(?,?,?,?,?,?)');
        $s->execute([trim($d['nama_menu']),$d['kategori'],(int)$d['harga'],$desc!==''?$desc:null,$d['foto']??null,!empty($d['tersedia'])?1:0]);
        return (int)$this->pdo->lastInsertId();
    }

    # Memperbarui data menu yang sudah ada berdasarkan id_menu
    public function update(int $id,array $d): void {
        if(!$this->validate($d)) throw new InvalidArgumentException('Data menu tidak valid.');
        $this->ensureMenuColumns();
        $desc = trim((string)($d['deskripsi']??''));
        $s=$this->pdo->prepare('UPDATE menu SET nama_menu=?,kategori=?,harga=?,deskripsi=?,foto=?,tersedia=? WHERE id_menu=?');
        $s->execute([trim($d['nama_menu']),$d['kategori'],(int)$d['harga'],$desc!==''?$desc:null,$d['foto']??null,!empty($d['tersedia'])?1:0,$id]);
    }

    # Menghapus menu berdasarkan id_menu; menolak dengan pesan jelas jika menu sudah pernah dipesan (FK constraint)
    public function delete(int $id): void {
        try {
            $s=$this->pdo->prepare('DELETE FROM menu WHERE id_menu=?');
            $s->execute([$id]);
        } catch (PDOException $e) {
            # Kode SQLSTATE 23000 menandakan pelanggaran integritas foreign key karena menu masih tercatat di detail_pesanan
            if ($e->getCode() === '23000') throw new RuntimeException('Menu tidak dapat dihapus karena sudah pernah dipesan. Nonaktifkan ketersediaannya saja.');
            throw $e;
        }
    }
}
