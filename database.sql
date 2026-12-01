CREATE DATABASE IF NOT EXISTS db_uang_mahasiswa;
USE db_uang_mahasiswa;

CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    target_bulanan DECIMAL(12,2) DEFAULT 1500000,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE transaksi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    tipe ENUM('pemasukan', 'pengeluaran') NOT NULL,
    kategori VARCHAR(50) NOT NULL,
    nominal DECIMAL(12,2) NOT NULL,
    keterangan VARCHAR(255),
    tanggal DATE NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);