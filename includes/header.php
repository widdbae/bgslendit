<?php
$current_page = basename($_SERVER['PHP_SELF']);
$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($page_title) ? esc($page_title) . ' - ' : '' ?>BGS-LendIT | PT. Berkat Ganda Sentosa</title>
    <link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="assets/vendor/bootstrap-icons/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-dark bg-dark sticky-top shadow-sm no-print">
    <div class="container-fluid px-3 px-lg-4">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="index.php">
            <span class="badge bg-primary">BGS</span>
            <span>LendIT</span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavbar">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNavbar">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item">
                    <a class="nav-link <?= $current_page === 'index.php' ? 'active fw-semibold' : '' ?>" href="index.php">
                        <i class="bi bi-speedometer2 me-1"></i> Dashboard
                    </a>
                </li>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle <?= in_array($current_page, ['barang.php', 'kategori.php', 'karyawan.php']) ? 'active fw-semibold' : '' ?>" href="#" role="button" data-bs-toggle="dropdown">
                        <i class="bi bi-database me-1"></i> Master Data
                    </a>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item <?= $current_page === 'barang.php' ? 'active' : '' ?>" href="barang.php"><i class="bi bi-laptop me-2"></i>Master Data Barang</a></li>
                        <li><a class="dropdown-item <?= $current_page === 'kategori.php' ? 'active' : '' ?>" href="kategori.php"><i class="bi bi-tags me-2"></i>Master Kategori Barang</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item <?= $current_page === 'karyawan.php' ? 'active' : '' ?>" href="karyawan.php"><i class="bi bi-people me-2"></i>Master Karyawan</a></li>
                    </ul>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= in_array($current_page, ['peminjaman.php', 'peminjaman_tambah.php']) ? 'active fw-semibold' : '' ?>" href="peminjaman.php">
                        <i class="bi bi-box-arrow-up-right me-1"></i> Peminjaman
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $current_page === 'pengembalian.php' ? 'active fw-semibold' : '' ?>" href="pengembalian.php">
                        <i class="bi bi-box-arrow-in-down-left me-1"></i> Pengembalian
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $current_page === 'laporan.php' ? 'active fw-semibold' : '' ?>" href="laporan.php">
                        <i class="bi bi-file-earmark-bar-graph me-1"></i> Laporan & Rekap
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $current_page === 'log_aktivitas.php' ? 'active fw-semibold' : '' ?>" href="log_aktivitas.php">
                        <i class="bi bi-journal-text me-1"></i> Log Aktivitas
                    </a>
                </li>
            </ul>
            <div class="d-flex align-items-center gap-2">
                <a href="peminjaman_tambah.php" class="btn btn-primary btn-sm">
                    <i class="bi bi-plus-lg me-1"></i> Pinjam Baru
                </a>
                <div class="dropdown">
                    <button class="btn btn-outline-light btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown">
                        <i class="bi bi-person-circle me-1"></i> <?= esc($_SESSION['nama_admin'] ?? 'Admin') ?>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item" href="profil.php"><i class="bi bi-key me-2"></i>Ubah Password</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item text-danger" href="logout.php"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</nav>

<main class="container-fluid px-3 px-lg-4 py-4">
    <?php if ($flash): ?>
        <div class="alert alert-<?= esc($flash['type']) ?> alert-dismissible fade show shadow-sm no-print" role="alert">
            <?= esc($flash['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
