CREATE DATABASE IF NOT EXISTS warung_kopi_mang_galing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE warung_kopi_mang_galing;
CREATE TABLE IF NOT EXISTS menu (
    id_menu INT AUTO_INCREMENT PRIMARY KEY, nama_menu VARCHAR(100) NOT NULL,
    kategori ENUM('Kopi','Non-Kopi','Makanan') NOT NULL, harga INT UNSIGNED NOT NULL,
    deskripsi TEXT NULL DEFAULT NULL,
    foto MEDIUMTEXT NULL DEFAULT NULL,
    tersedia TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_menu_nama (nama_menu)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS pesanan (
    id_pesanan INT AUTO_INCREMENT PRIMARY KEY, nama_pelanggan VARCHAR(100) NOT NULL,
    nomor_meja VARCHAR(10) NOT NULL, nomor_antrian VARCHAR(30) NOT NULL UNIQUE,
    total_harga INT UNSIGNED NOT NULL, catatan TEXT NULL DEFAULT NULL, status_pesanan ENUM('menunggu_bayar','lunas','diantar') NOT NULL DEFAULT 'menunggu_bayar',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX idx_order_status(status_pesanan), INDEX idx_order_meja(nomor_meja)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS detail_pesanan (
    id_detail INT AUTO_INCREMENT PRIMARY KEY, id_pesanan INT NOT NULL, id_menu INT NOT NULL,
    jumlah INT UNSIGNED NOT NULL, subtotal INT UNSIGNED NOT NULL,
    CONSTRAINT fk_detail_pesanan FOREIGN KEY(id_pesanan) REFERENCES pesanan(id_pesanan) ON DELETE CASCADE,
    CONSTRAINT fk_detail_menu FOREIGN KEY(id_menu) REFERENCES menu(id_menu) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS pembayaran (
    id_pembayaran INT AUTO_INCREMENT PRIMARY KEY, id_pesanan INT NOT NULL UNIQUE,
    metode_bayar ENUM('QRIS','Tunai') NOT NULL, kode_qr CHAR(64) NOT NULL,
    status_bayar ENUM('pending','terverifikasi') NOT NULL DEFAULT 'pending',
    uang_bayar INT UNSIGNED NULL DEFAULT NULL,
    uang_kembalian INT UNSIGNED NULL DEFAULT NULL,
    waktu_bayar DATETIME NULL,
    CONSTRAINT fk_bayar_pesanan FOREIGN KEY(id_pesanan) REFERENCES pesanan(id_pesanan) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS admin (
    id_admin INT AUTO_INCREMENT PRIMARY KEY, username VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL, nama_lengkap VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO admin(username,password_hash,nama_lengkap) VALUES
('manggaling123','galing123','Pak Galing')
ON DUPLICATE KEY UPDATE username=username;

INSERT INTO menu(nama_menu,kategori,harga,tersedia) VALUES
('Kopi Susu Mang Galing','Kopi',15000,1),('Kopi Hitam','Kopi',10000,1),('Cappuccino','Kopi',18000,1),
('Es Teh Manis','Non-Kopi',7000,1),('Matcha Latte','Non-Kopi',18000,1),('Cokelat Dingin','Non-Kopi',16000,1),
('Roti Bakar Cokelat','Makanan',14000,1),('Mie Goreng','Makanan',16000,1),('Pisang Goreng','Makanan',12000,1)
ON DUPLICATE KEY UPDATE nama_menu=nama_menu;
