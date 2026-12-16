-- =============================================================================
-- GunplaStock IMS - Skema Basis Data & Data Awal
-- Database : gunplastock_db
-- Engine   : InnoDB (MySQL 8+ / MariaDB 10.4+)
-- Catatan  : Impor berkas ini akan MENGHAPUS lalu MEMBUAT ULANG keempat tabel.
--            Jangan impor di atas basis data produksi yang sudah berisi data.
-- =============================================================================

SET NAMES utf8mb4;
SET time_zone = '+07:00';

CREATE DATABASE IF NOT EXISTS gunplastock_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE gunplastock_db;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS audit_logs;
DROP TABLE IF EXISTS stock_mutations;
DROP TABLE IF EXISTS gunpla_kits;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

-- -----------------------------------------------------------------------------
-- 1. users : akun pengguna aplikasi (RBAC: admin, staff, viewer)
-- -----------------------------------------------------------------------------
CREATE TABLE users (
    id_user       INT          NOT NULL AUTO_INCREMENT,
    username      VARCHAR(50)  NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role          ENUM('admin', 'staff', 'viewer') NOT NULL,
    is_active     TINYINT(1)   NOT NULL DEFAULT 1,
    created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_user),
    UNIQUE KEY uq_users_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 2. gunpla_kits : master data model kit Gunpla
-- -----------------------------------------------------------------------------
CREATE TABLE gunpla_kits (
    id_kit        INT          NOT NULL AUTO_INCREMENT,
    sku           VARCHAR(30)  NOT NULL,
    nama_kit      VARCHAR(150) NOT NULL,
    grade         ENUM('EG', 'HG', 'RG', 'MG', 'MGEX', 'PG', 'SD', 'FM') NOT NULL,
    skala         VARCHAR(20)  NOT NULL,
    seri          VARCHAR(100) NOT NULL,
    harga_modal   INT          NOT NULL,
    harga_jual    INT          NOT NULL,
    stok_saat_ini INT          NOT NULL DEFAULT 0,
    stok_minimum  INT          NOT NULL DEFAULT 3,
    box_art_path  VARCHAR(255) NULL DEFAULT NULL,
    updated_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id_kit),
    UNIQUE KEY uq_gunpla_kits_sku (sku),
    KEY idx_gunpla_kits_grade (grade),
    KEY idx_gunpla_kits_skala (skala)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 3. stock_mutations : kartu stok append-only (IN / OUT / ADJUSTMENT)
--    - IN         : jumlah positif, stok_sesudah = stok_sebelum + jumlah
--    - OUT        : jumlah positif, stok_sesudah = stok_sebelum - jumlah
--    - ADJUSTMENT : jumlah bertanda (+/-), stok_sesudah = stok_sebelum + jumlah
-- -----------------------------------------------------------------------------
CREATE TABLE stock_mutations (
    id_mutasi    INT       NOT NULL AUTO_INCREMENT,
    id_kit       INT       NOT NULL,
    id_user      INT       NOT NULL,
    tipe_mutasi  ENUM('IN', 'OUT', 'ADJUSTMENT') NOT NULL,
    jumlah       INT       NOT NULL,
    stok_sebelum INT       NOT NULL,
    stok_sesudah INT       NOT NULL,
    keterangan   TEXT      NOT NULL,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_mutasi),
    KEY idx_mutasi_kit (id_kit),
    KEY idx_mutasi_user (id_user),
    KEY idx_mutasi_created_at (created_at),
    CONSTRAINT fk_mutasi_kit
        FOREIGN KEY (id_kit) REFERENCES gunpla_kits (id_kit)
        ON DELETE RESTRICT,
    CONSTRAINT fk_mutasi_user
        FOREIGN KEY (id_user) REFERENCES users (id_user)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- 4. audit_logs : jejak audit aktivitas penting pengguna dan sistem
-- -----------------------------------------------------------------------------
CREATE TABLE audit_logs (
    id_log     INT          NOT NULL AUTO_INCREMENT,
    id_user    INT          NULL DEFAULT NULL,
    aksi       VARCHAR(100) NOT NULL,
    detail     TEXT         NOT NULL,
    ip_address VARCHAR(45)  NOT NULL,
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_log),
    KEY idx_audit_user (id_user),
    KEY idx_audit_created_at (created_at),
    CONSTRAINT fk_audit_user
        FOREIGN KEY (id_user) REFERENCES users (id_user)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================================================
-- DATA AWAL (SEED)
-- Semua akun bawaan memakai kata sandi: password123
-- Hash dibuat dengan password_hash('password123', PASSWORD_BCRYPT).
-- =============================================================================

INSERT INTO users (id_user, username, password_hash, role, is_active) VALUES
(1, 'admin_gunpla', '$2y$10$HL5kIKW5T2BLmb3lZlzdR.nDLTzIXcxUOM1K8DOpz1H1Xjl5HmxVG', 'admin', 1),
(2, 'staff_gudang', '$2y$10$fzpm9oKwsnmTNEFKPqociOSul6uoYBp9Qe8jP984D4rL/ugqtb3Si', 'staff', 1),
(3, 'viewer_tamu',  '$2y$10$3t7hHcjdNzOLouhNzgYeMehptSLIyu5tk7Ar.vnsEIPDInu93qPQm', 'viewer', 1);

-- 8 sampel kit lintas grade:
--   Ready Stock : EG-001, HG-003, MG-005, SD-007
--   Low Stock   : HG-002 (4 <= 5), PG-006 (2 <= 2)
--   Out of Stock: RG-004 (0), MG-008 (0)
INSERT INTO gunpla_kits
    (id_kit, sku, nama_kit, grade, skala, seri, harga_modal, harga_jual, stok_saat_ini, stok_minimum, box_art_path, updated_at)
VALUES
(1, 'EG-001', 'RX-78-2 Gundam', 'EG', '1/144', 'Universal Century', 85000, 125000, 30, 5, NULL, DATE_SUB(NOW(), INTERVAL 20 DAY)),
(2, 'HG-002', 'RX-0 Unicorn Gundam (Destroy Mode)', 'HG', '1/144', 'Universal Century', 225000, 320000, 4, 5, NULL, DATE_SUB(NOW(), INTERVAL 18 DAY)),
(3, 'HG-003', 'Gundam Aerial', 'HG', '1/144', 'Ad Stella', 175000, 250000, 18, 5, NULL, DATE_SUB(NOW(), INTERVAL 16 DAY)),
(4, 'RG-004', 'ZGMF-X20A Strike Freedom Gundam', 'RG', '1/144', 'Cosmic Era', 310000, 450000, 0, 3, NULL, DATE_SUB(NOW(), INTERVAL 14 DAY)),
(5, 'MG-005', 'XXXG-00W0 Wing Gundam Zero EW (Ver.Ka)', 'MG', '1/100', 'After Colony', 540000, 760000, 7, 3, NULL, DATE_SUB(NOW(), INTERVAL 12 DAY)),
(6, 'PG-006', 'RX-78-2 Gundam (PG Unleashed)', 'PG', '1/60', 'Universal Century', 1850000, 2450000, 2, 2, NULL, DATE_SUB(NOW(), INTERVAL 10 DAY)),
(7, 'SD-007', 'SDEX RX-78-2 Gundam', 'SD', 'Non-Scale', 'Universal Century', 65000, 95000, 40, 8, NULL, DATE_SUB(NOW(), INTERVAL 8 DAY)),
(8, 'MG-008', 'ASW-G-08 Gundam Barbatos', 'MG', '1/100', 'Post Disaster', 480000, 650000, 0, 3, NULL, DATE_SUB(NOW(), INTERVAL 6 DAY));

-- Riwayat mutasi awal yang konsisten dengan stok_saat_ini pada tabel gunpla_kits.
INSERT INTO stock_mutations
    (id_kit, id_user, tipe_mutasi, jumlah, stok_sebelum, stok_sesudah, keterangan, created_at)
VALUES
(1, 1, 'IN', 30, 0, 30, 'Stok awal penerimaan kit EG-001 dari pemasok.', DATE_SUB(NOW(), INTERVAL 20 DAY)),
(2, 1, 'IN', 12, 0, 12, 'Stok awal penerimaan kit HG-002 dari pemasok.', DATE_SUB(NOW(), INTERVAL 18 DAY)),
(2, 2, 'OUT', 8, 12, 4, 'Penjualan ritel mingguan di toko.', DATE_SUB(NOW(), INTERVAL 3 DAY)),
(3, 1, 'IN', 18, 0, 18, 'Stok awal penerimaan kit HG-003 dari pemasok.', DATE_SUB(NOW(), INTERVAL 16 DAY)),
(4, 1, 'IN', 10, 0, 10, 'Stok awal penerimaan kit RG-004 dari pemasok.', DATE_SUB(NOW(), INTERVAL 14 DAY)),
(4, 2, 'OUT', 10, 10, 0, 'Penjualan ritel dan pesanan daring.', DATE_SUB(NOW(), INTERVAL 2 DAY)),
(5, 1, 'IN', 7, 0, 7, 'Stok awal penerimaan kit MG-005 dari pemasok.', DATE_SUB(NOW(), INTERVAL 12 DAY)),
(6, 1, 'IN', 4, 0, 4, 'Stok awal penerimaan kit PG-006 dari pemasok.', DATE_SUB(NOW(), INTERVAL 10 DAY)),
(6, 2, 'OUT', 2, 4, 2, 'Penjualan unit kolektor.', DATE_SUB(NOW(), INTERVAL 1 DAY)),
(7, 1, 'IN', 40, 0, 40, 'Stok awal penerimaan kit SD-007 dari pemasok.', DATE_SUB(NOW(), INTERVAL 8 DAY)),
(8, 1, 'IN', 6, 0, 6, 'Stok awal penerimaan kit MG-008 dari pemasok.', DATE_SUB(NOW(), INTERVAL 6 DAY)),
(8, 2, 'OUT', 6, 6, 0, 'Pesanan komunitas Gunpla luar kota.', DATE_SUB(NOW(), INTERVAL 1 DAY));

-- Jejak audit instalasi awal.
INSERT INTO audit_logs (id_user, aksi, detail, ip_address) VALUES
(1, 'DATABASE_SEED', 'Instalasi awal basis data GunplaStock: 3 akun bawaan, 8 sampel kit, dan 12 mutasi awal dimuat.', '127.0.0.1');
