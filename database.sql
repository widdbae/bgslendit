CREATE DATABASE IF NOT EXISTS `bgs_lendit` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `bgs_lendit`;

-- 1. Tabel Admin (Single Admin)
CREATE TABLE `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `nama_admin` VARCHAR(100) NOT NULL,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Default login: admin / password
INSERT INTO `users` (`username`, `password_hash`, `nama_admin`) VALUES
('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Administrator IT BGS');

-- 2. Master Kategori Barang
CREATE TABLE `master_kategori` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `kode_kategori` VARCHAR(20) NOT NULL UNIQUE,
    `nama_kategori` VARCHAR(100) NOT NULL,
    `jenis_kelompok` ENUM('Unit Utama', 'Peripheral') NOT NULL DEFAULT 'Unit Utama',
    `keterangan` VARCHAR(255) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO `master_kategori` (`kode_kategori`, `nama_kategori`, `jenis_kelompok`, `keterangan`) VALUES
('LPT', 'Laptop & Notebook', 'Unit Utama', 'Perangkat laptop operasional kantor dan produksi'),
('PRJ', 'Projector & Display', 'Unit Utama', 'LCD Proyektor presentasi & monitor portable'),
('SCN', 'Barcode Scanner', 'Unit Utama', 'Scanner wireless / USB untuk line produksi & gudang'),
('KBL', 'Kabel & Konektor', 'Peripheral', 'Kabel HDMI, VGA, LAN, Type-C Hub'),
('CHG', 'Charger & Adaptor', 'Peripheral', 'Adaptor daya laptop dan perangkat elektronik'),
('AKS', 'Aksesoris Input & Audio', 'Peripheral', 'Mouse wireless, keyboard, pointer presentasi, headset');

-- 3. Master Data Barang (1 Baris = 1 Unit Fisik Unik)
CREATE TABLE `master_barang` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `kode_aset` VARCHAR(50) NOT NULL UNIQUE,
    `kategori_id` INT NOT NULL,
    `nama_barang` VARCHAR(150) NOT NULL,
    `merk_tipe` VARCHAR(150) NOT NULL,
    `serial_number` VARCHAR(100) NULL,
    `spesifikasi` TEXT NULL,
    `status` ENUM('Tersedia', 'Dipinjam', 'Rusak') NOT NULL DEFAULT 'Tersedia',
    `catatan_kondisi` TEXT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_barang_kategori` FOREIGN KEY (`kategori_id`) REFERENCES `master_kategori`(`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

INSERT INTO `master_barang` (`kode_aset`, `kategori_id`, `nama_barang`, `merk_tipe`, `serial_number`, `spesifikasi`, `status`) VALUES
('LPT-BGS-001', 1, 'Laptop Operasional 01', 'Lenovo ThinkPad T14 Gen 2', 'PF38X91A', 'Core i5-1135G7, RAM 16GB, SSD 512GB, Win 11 Pro', 'Tersedia'),
('LPT-BGS-002', 1, 'Laptop Operasional 02', 'Dell Latitude 5420', '8H29KL3', 'Core i5-1145G7, RAM 8GB, SSD 256GB, Win 11 Pro', 'Tersedia'),
('PRJ-BGS-001', 2, 'Proyektor Ruang Meeting', 'Epson EB-X51', 'X89K210045', '3800 Lumens, XGA, HDMI/VGA', 'Tersedia'),
('KBL-BGS-001', 4, 'Kabel HDMI 5 Meter', 'UGREEN Braided HDMI 2.0', 'UG-HDM-01', 'Panjang 5 Meter, Gold Plated', 'Tersedia'),
('CHG-BGS-001', 5, 'Charger Type-C 65W', 'Lenovo Original 65W USB-C', 'LN-65W-001', 'Output 20V 3.25A Type-C', 'Tersedia'),
('AKS-BGS-001', 6, 'Wireless Presenter', 'Logitech R400', 'LG-R400-11', 'Laser Pointer Merah, USB Receiver', 'Tersedia');

-- 4. Master Karyawan (Peminjam)
CREATE TABLE `master_karyawan` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `kode_barcode` VARCHAR(50) NOT NULL UNIQUE,
    `nama_lengkap` VARCHAR(150) NOT NULL,
    `departemen_line` VARCHAR(100) NOT NULL,
    `jabatan` VARCHAR(100) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO `master_karyawan` (`kode_barcode`, `nama_lengkap`, `departemen_line`, `jabatan`) VALUES
('EMP-BGS-1001', 'Ahmad Fauzi', 'Assembling - Line 1', 'Supervisor Produksi'),
('EMP-BGS-1002', 'Siti Rahmawati', 'Quality Control (QC)', 'Staff QC Incoming'),
('EMP-BGS-1003', 'Budi Santoso', 'PPIC & Warehouse', 'Admin Gudang Material');

-- 5. Transaksi Peminjaman (Header)
CREATE TABLE `peminjaman` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `no_transaksi` VARCHAR(40) NOT NULL UNIQUE,
    `karyawan_id` INT NOT NULL,
    `jenis_pinjam` ENUM('Tempo', 'Inventaris Kerja') NOT NULL,
    `tanggal_pinjam` DATETIME NOT NULL,
    `tanggal_jatuh_tempo` DATE NULL,
    `catatan_peminjaman` TEXT NULL,
    `status_transaksi` ENUM('Dipinjam', 'Sebagian Kembali', 'Selesai') NOT NULL DEFAULT 'Dipinjam',
    `created_by` VARCHAR(100) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_peminjaman_karyawan` FOREIGN KEY (`karyawan_id`) REFERENCES `master_karyawan`(`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 6. Detail Item Peminjaman (Mendukung Multi-Barang per Transaksi)
CREATE TABLE `peminjaman_detail` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `peminjaman_id` INT NOT NULL,
    `barang_id` INT NOT NULL,
    `status_item` ENUM('Dipinjam', 'Dikembalikan') NOT NULL DEFAULT 'Dipinjam',
    CONSTRAINT `fk_detail_peminjaman` FOREIGN KEY (`peminjaman_id`) REFERENCES `peminjaman`(`id`) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `fk_detail_barang` FOREIGN KEY (`barang_id`) REFERENCES `master_barang`(`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 7. Transaksi Pengembalian (Header)
CREATE TABLE `pengembalian` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `no_pengembalian` VARCHAR(40) NOT NULL UNIQUE,
    `peminjaman_id` INT NOT NULL,
    `tanggal_kembali` DATETIME NOT NULL,
    `catatan_umum` TEXT NULL,
    `diterima_oleh` VARCHAR(100) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_kembali_peminjaman` FOREIGN KEY (`peminjaman_id`) REFERENCES `peminjaman`(`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 8. Detail Item Pengembalian (Audit Kondisi Baik / Rusak per Unit)
CREATE TABLE `pengembalian_detail` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `pengembalian_id` INT NOT NULL,
    `peminjaman_detail_id` INT NOT NULL,
    `barang_id` INT NOT NULL,
    `kondisi_kembali` ENUM('Baik', 'Rusak') NOT NULL,
    `catatan_kerusakan` TEXT NULL,
    CONSTRAINT `fk_kdetail_pengembalian` FOREIGN KEY (`pengembalian_id`) REFERENCES `pengembalian`(`id`) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `fk_kdetail_pdetail` FOREIGN KEY (`peminjaman_detail_id`) REFERENCES `peminjaman_detail`(`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_kdetail_barang` FOREIGN KEY (`barang_id`) REFERENCES `master_barang`(`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 9. Log Aktivitas Sistem
CREATE TABLE `activity_logs` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NULL,
    `username` VARCHAR(50) NULL,
    `nama_aktor` VARCHAR(100) NOT NULL,
    `modul` VARCHAR(50) NOT NULL,
    `aksi` VARCHAR(50) NOT NULL,
    `target_label` VARCHAR(150) NULL,
    `deskripsi` TEXT NOT NULL,
    `detail_json` LONGTEXT NULL,
    `ip_address` VARCHAR(45) NULL,
    `user_agent` VARCHAR(255) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_log_created_at` (`created_at`),
    INDEX `idx_log_modul` (`modul`),
    INDEX `idx_log_aksi` (`aksi`)
) ENGINE=InnoDB;
