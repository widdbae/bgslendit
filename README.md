# BGS-LendIT — Sistem Pencatatan Peminjaman Alat Elektronik IT

Aplikasi pencatatan peminjaman, pengembalian, dan monitoring aset elektronik IT & peripheral untuk **PT. Berkat Ganda Sentosa**. Berjalan **100% offline** (aset Bootstrap 5 & Bootstrap Icons sudah dibundel secara lokal di `assets/vendor/`).

---

## Fitur Utama

1. **Single Admin Authentication**
   - Login berbasis session PHP dengan password ter-hash (`password_hash`) serta menu ubah nama tampilan & password admin (`profil.php`).
2. **Master Data Terpisah**
   - **Master Kategori Barang** (`kategori.php`): Pengelompokan `Unit Utama` dan `Peripheral` dengan kode kategori unik (`LTP`, `PRJ`, `SCN`, `KBL`, `CHG`, `AKS`, dll.).
   - **Master Data Barang** (`barang.php`):
     - 1 baris = 1 unit fisik unik dengan status (`Tersedia`, `Dipinjam`, `Rusak`).
     - Generate **Kode Aset** otomatis berformat `<KODE_KATEGORI>-BGS-<3_DIGIT_ID>` (misal: `LTP-BGS-001`, default `001` bila kategori belum memiliki unit).
     - Kategori & Kode Aset terkunci pada mode edit (untuk ganti kategori: hapus unit lalu input ulang).
     - Pembeda visual warna abu-abu untuk unit berstatus `Dipinjam`, pencarian, filter multi-opsi (Kategori, Status), sortir (terbaru/terlama, kategori, kode aset, status), pagination maksimal 10 data/halaman, dan form modal.
   - **Master Karyawan** (`karyawan.php`): Kode Barcode ID Card, Nama Lengkap, Departemen / Line, dan Jabatan.
3. **Peminjaman Multi-Barang** (`peminjaman_tambah.php`, `peminjaman.php`)
   - Mendukung peminjaman beberapa unit sekaligus dalam 1 transaksi (Unit Utama + Peripheral).
   - Scan barcode maupun pencarian cepat HTML5 `<datalist>`.
   - Jenis peminjaman: **Tempo** (dengan indikator *OVERDUE* di dashboard) dan **Inventaris Kerja**.
4. **Pengembalian & Audit Kondisi Fisik** (`pengembalian.php`)
   - Pengembalian penuh maupun bertahap per unit.
   - Audit kondisi fisik (`Baik` / `Rusak`); unit `Rusak` otomatis terkunci hingga ditandai selesai perbaikan di Master Data Barang.
5. **Laporan, Rekap & Cetak Bukti** (`laporan.php`, `cetak_bukti.php`)
   - Filter berdasarkan tanggal, jenis pinjam, status (`Dipinjam`, `Sebagian Kembali`, `Selesai`, `Overdue`), dan departemen/line.
   - Export ke **CSV (Excel)** berformat UTF-8 BOM serta cetak bukti transaksi siap print.
6. **Log Aktivitas Sistem** (`log_aktivitas.php`)
   - Mencatat seluruh aktivitas autentikasi, perubahan master data, transaksi peminjaman/pengembalian, ekspor laporan, dan cetak bukti lengkap dengan detail payload JSON, filter, pagination, dan export CSV.

---

## Kebutuhan Sistem

- **PHP** 8.1+ (direkomendasikan PHP 8.3) dengan ekstensi `mysqli`
- **MySQL** 5.7+ / 8.0+ atau **MariaDB** 10.4+
- Web server lokal seperti **Laragon** atau **XAMPP**

---

## Cara Instalasi (Laragon / XAMPP)

1. **Clone Repository**
   ```bash
   git clone <URL_REPOSITORY_GITHUB_ANDA> bgslendit
   ```
   Letakkan folder project di direktori web server (misal: `C:\laragon\www\bgslendit\` atau `C:\xampp\htdocs\bgslendit\`).

2. **Import Database MySQL**
   - Buka **HeidiSQL** atau **phpMyAdmin**.
   - Import file `database.sql` (otomatis membuat database `bgs_lendit` beserta seluruh tabel dan data contoh awal).

3. **Konfigurasi Database (Opsional)**
   - Pengaturan default menggunakan `host: 127.0.0.1`, `user: root`, `password: ""`, `database: bgs_lendit` di `config/database.php`.
   - Jika konfigurasi lokal berbeda, salin `config/database.local.example.php` menjadi `config/database.local.php` lalu sesuaikan kredensialnya (`database.local.php` otomatis diabaikan oleh Git).

4. **Jalankan Aplikasi**
   - Nyalakan **Apache/Nginx** dan **MySQL**.
   - Akses `http://localhost/bgslendit/` melalui browser.
   - Akun login bawaan dari `database.sql`:
     - **Username:** `admin`
     - **Password:** `password`
   - *Segera ubah password melalui menu profil admin setelah login pertama kali.*

---

## Struktur Direktori

```text
bgslendit/
├── assets/
│   ├── css/app.css
│   ├── js/app.js
│   └── vendor/              # Bootstrap 5 & Bootstrap Icons (offline)
├── config/
│   ├── database.php
│   └── database.local.example.php
├── includes/
│   ├── auth_check.php
│   ├── footer.php
│   └── header.php
├── barang.php
├── cetak_bukti.php
├── database.sql
├── index.php
├── karyawan.php
├── kategori.php
├── laporan.php
├── log_aktivitas.php
├── login.php
├── logout.php
├── peminjaman.php
├── peminjaman_tambah.php
├── pengembalian.php
├── profil.php
├── .gitignore
└── README.md
```
