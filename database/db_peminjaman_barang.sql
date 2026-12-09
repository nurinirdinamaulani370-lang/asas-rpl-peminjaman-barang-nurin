
CREATE DATABASE IF NOT EXISTS db_peminjaman_barang
CHARACTER SET utf8mb4
COLLATE utf8mb4_general_ci;

USE db_peminjaman_barang;

-- =====================================
-- 1. TABEL USERS
-- =====================================

CREATE TABLE users (
    id_user INT AUTO_INCREMENT PRIMARY KEY,
    nama_lengkap VARCHAR(100) NOT NULL,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin','petugas','peminjam')
        NOT NULL DEFAULT 'peminjam',
    no_telp VARCHAR(15) NULL,
    status ENUM('aktif','nonaktif')
        NOT NULL DEFAULT 'aktif',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- =====================================
-- 2. TABEL KATEGORI
-- =====================================

CREATE TABLE kategori (
    id_kategori INT AUTO_INCREMENT PRIMARY KEY,
    nama_kategori VARCHAR(50) NOT NULL UNIQUE,
    deskripsi VARCHAR(255) NULL
) ENGINE=InnoDB;

-- =====================================
-- 3. TABEL BARANG
-- Menyimpan jenis/model barang
-- =====================================

CREATE TABLE barang (
    id_barang INT AUTO_INCREMENT PRIMARY KEY,
    id_kategori INT NOT NULL,
    kode_barang VARCHAR(20) NOT NULL UNIQUE,
    barcode VARCHAR(30) NULL,
    nama_barang VARCHAR(100) NOT NULL,
    stok INT NOT NULL DEFAULT 0,
    kondisi ENUM('baik','rusak ringan','rusak berat')
        NOT NULL DEFAULT 'baik',
    keterangan VARCHAR(255) NULL,
    foto VARCHAR(255) NULL,

    CONSTRAINT uq_barang_barcode UNIQUE (barcode),
    CONSTRAINT fk_barang_kategori
        FOREIGN KEY (id_kategori)
        REFERENCES kategori(id_kategori)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT chk_barang_stok CHECK (stok >= 0)
) ENGINE=InnoDB;

-- =====================================
-- 4. TABEL UNIT BARANG
-- Identitas unik setiap perangkat
-- =====================================

CREATE TABLE unit_barang (
    id_unit INT AUTO_INCREMENT PRIMARY KEY,
    id_barang INT NOT NULL,
    kode_aset VARCHAR(30) NOT NULL UNIQUE,
    nomor_seri VARCHAR(100) NULL UNIQUE,
    lokasi VARCHAR(100) NOT NULL,
    kode_meja VARCHAR(30) NULL,
    tahun_perolehan YEAR NULL,
    kondisi ENUM('baik','rusak ringan','rusak berat')
        NOT NULL DEFAULT 'baik',
    status ENUM(
        'tersedia',
        'dipinjam',
        'perbaikan',
        'hilang'
    ) NOT NULL DEFAULT 'tersedia',
    foto VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_unit_barang
        FOREIGN KEY (id_barang)
        REFERENCES barang(id_barang)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;

-- =====================================
-- 5. TABEL PEMINJAMAN
-- =====================================

CREATE TABLE peminjaman (
    id_peminjaman INT AUTO_INCREMENT PRIMARY KEY,
    id_user INT NOT NULL,
    id_petugas INT NULL,
    tgl_pengajuan DATETIME DEFAULT CURRENT_TIMESTAMP,
    tgl_pinjam DATE NOT NULL,
    tgl_kembali_rencana DATE NOT NULL,
    status ENUM(
        'menunggu',
        'disetujui',
        'ditolak',
        'dikembalikan'
    ) NOT NULL DEFAULT 'menunggu',
    catatan VARCHAR(255) NULL,

    CONSTRAINT fk_pinjam_user
        FOREIGN KEY (id_user)
        REFERENCES users(id_user)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT fk_pinjam_petugas
        FOREIGN KEY (id_petugas)
        REFERENCES users(id_user)
        ON UPDATE CASCADE
        ON DELETE SET NULL,

    CONSTRAINT chk_tanggal_pinjam
        CHECK (tgl_kembali_rencana >= tgl_pinjam)
) ENGINE=InnoDB;

-- =====================================
-- 6. TABEL DETAIL PEMINJAMAN
-- =====================================

CREATE TABLE detail_peminjaman (
    id_detail INT AUTO_INCREMENT PRIMARY KEY,
    id_peminjaman INT NOT NULL,
    id_unit INT NOT NULL,

    CONSTRAINT fk_detail_peminjaman
        FOREIGN KEY (id_peminjaman)
        REFERENCES peminjaman(id_peminjaman)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT fk_detail_unit
        FOREIGN KEY (id_unit)
        REFERENCES unit_barang(id_unit)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT uq_detail_unit UNIQUE (id_peminjaman, id_unit)
) ENGINE=InnoDB;

-- =====================================
-- 7. TABEL PENGEMBALIAN
-- =====================================

CREATE TABLE pengembalian (
    id_pengembalian INT AUTO_INCREMENT PRIMARY KEY,
    id_detail INT NOT NULL UNIQUE,
    id_petugas INT NOT NULL,
    tgl_kembali DATE NOT NULL,
    kondisi_kembali ENUM(
        'baik',
        'rusak ringan',
        'rusak berat'
    ) NOT NULL DEFAULT 'baik',
    hari_terlambat INT NOT NULL DEFAULT 0,
    denda DECIMAL(10,2) NOT NULL DEFAULT 0,
    catatan VARCHAR(255) NULL,

    CONSTRAINT fk_kembali_detail
        FOREIGN KEY (id_detail)
        REFERENCES detail_peminjaman(id_detail)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT fk_kembali_petugas
        FOREIGN KEY (id_petugas)
        REFERENCES users(id_user)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT chk_denda CHECK (denda >= 0)
) ENGINE=InnoDB;

-- =====================================
-- 8. TABEL LOG AKTIVITAS
-- =====================================

CREATE TABLE log_aktivitas (
    id_log INT AUTO_INCREMENT PRIMARY KEY,
    id_user INT NULL,
    aktivitas VARCHAR(100) NOT NULL,
    keterangan TEXT NULL,
    waktu TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_log_user
        FOREIGN KEY (id_user)
        REFERENCES users(id_user)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB;

-- =====================================
-- INDEX DATABASE
-- =====================================

CREATE INDEX idx_barang_nama
ON barang(nama_barang);

CREATE INDEX idx_unit_status
ON unit_barang(status);

CREATE INDEX idx_peminjaman_status
ON peminjaman(status);

CREATE INDEX idx_peminjaman_user
ON peminjaman(id_user);

CREATE INDEX idx_log_waktu
ON log_aktivitas(waktu);

-- =====================================
-- DATA KATEGORI
-- =====================================

INSERT INTO kategori (nama_kategori, deskripsi) VALUES
('Komputer', 'Komputer dan perangkat pendukung'),
('Jaringan', 'Peralatan jaringan komputer'),
('Elektronika', 'Peralatan elektronika laboratorium'),
('Presentasi', 'Peralatan presentasi');

-- =====================================
-- DATA JENIS BARANG
-- =====================================

INSERT INTO barang
(id_kategori, kode_barang, barcode, nama_barang, stok, kondisi)
VALUES
(1, 'PC', '899100100001', 'Komputer Desktop', 0, 'baik'),
(1, 'MON', '899100100002', 'Monitor 24 Inch', 0, 'baik'),
(1, 'KBD', '899100100003', 'Keyboard USB', 0, 'baik'),
(1, 'MSE', '899100100004', 'Mouse USB', 0, 'baik'),
(1, 'LPT', '899100100005', 'Laptop Praktik', 0, 'baik'),
(2, 'RTR', '899100100006', 'Router MikroTik', 0, 'baik'),
(2, 'SWT', '899100100007', 'Switch 8 Port', 0, 'baik'),
(3, 'MTR', '899100100008', 'Multimeter Digital', 0, 'baik'),
(3, 'TLS', '899100100009', 'Solder Set', 0, 'baik'),
(4, 'PRJ', '899100100010', 'Proyektor', 0, 'baik');

-- =====================================
-- CONTOH UNIT ASET
-- =====================================

INSERT INTO unit_barang
(id_barang, kode_aset, nomor_seri, lokasi, kode_meja, tahun_perolehan)
VALUES
(1, 'PC-0001', 'SN-PC-0001', 'Lab RPL 1', 'RPL1-M01', 2025),
(1, 'PC-0002', 'SN-PC-0002', 'Lab RPL 1', 'RPL1-M02', 2025),
(1, 'PC-0003', 'SN-PC-0003', 'Lab RPL 1', 'RPL1-M03', 2025),
(2, 'MON-0001', 'SN-MON-0001', 'Lab RPL 1', 'RPL1-M01', 2025),
(2, 'MON-0002', 'SN-MON-0002', 'Lab RPL 1', 'RPL1-M02', 2025),
(3, 'KBD-0001', 'SN-KBD-0001', 'Lab RPL 1', 'RPL1-M01', 2025),
(3, 'KBD-0002', 'SN-KBD-0002', 'Lab RPL 1', 'RPL1-M02', 2025),
(4, 'MSE-0001', 'SN-MSE-0001', 'Lab RPL 1', 'RPL1-M01', 2025),
(6, 'RTR-0001', 'SN-RTR-0001', 'Lab RPL 2', NULL, 2025),
(10, 'PRJ-0001', 'SN-PRJ-0001', 'Lab RPL 1', NULL, 2025);

-- Hitung stok dari jumlah unit tersedia
UPDATE barang b
SET stok = (
    SELECT COUNT(*)
    FROM unit_barang u
    WHERE u.id_barang = b.id_barang
      AND u.status = 'tersedia'
);

-- =====================================
-- SELESAI
-- =====================================
