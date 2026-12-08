<?php
require_once __DIR__ . '/includes/auth_check.php';
$page_title = 'Dashboard';

// Statistik Barang
$stat_barang = mysqli_fetch_assoc(mysqli_query($conn, "
    SELECT
        COUNT(*) AS total_unit,
        SUM(CASE WHEN status = 'Tersedia' THEN 1 ELSE 0 END) AS tersedia,
        SUM(CASE WHEN status = 'Dipinjam' THEN 1 ELSE 0 END) AS dipinjam,
        SUM(CASE WHEN status = 'Rusak' THEN 1 ELSE 0 END) AS rusak
    FROM master_barang
"));

// Statistik Overdue (Tempo lewat dari hari ini dan belum selesai)
$stat_overdue = mysqli_fetch_assoc(mysqli_query($conn, "
    SELECT COUNT(*) AS total_overdue
    FROM peminjaman
    WHERE jenis_pinjam = 'Tempo'
      AND status_transaksi != 'Selesai'
      AND tanggal_jatuh_tempo < CURDATE()
"));

// Daftar Peminjaman Aktif (Dipinjam / Sebagian Kembali)
$q_aktif = mysqli_query($conn, "
    SELECT p.*, k.kode_barcode, k.nama_lengkap, k.departemen_line,
           (SELECT COUNT(*) FROM peminjaman_detail pd WHERE pd.peminjaman_id = p.id AND pd.status_item = 'Dipinjam') AS sisa_item,
           (SELECT GROUP_CONCAT(CONCAT(b.kode_aset, ' - ', b.nama_barang) SEPARATOR ', ')
            FROM peminjaman_detail pd
            JOIN master_barang b ON pd.barang_id = b.id
            WHERE pd.peminjaman_id = p.id AND pd.status_item = 'Dipinjam') AS daftar_barang
    FROM peminjaman p
    JOIN master_karyawan k ON p.karyawan_id = k.id
    WHERE p.status_transaksi != 'Selesai'
    ORDER BY
        CASE WHEN p.jenis_pinjam = 'Tempo' AND p.tanggal_jatuh_tempo < CURDATE() THEN 0 ELSE 1 END,
        p.tanggal_pinjam DESC
    LIMIT 15
");

require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h4 class="fw-bold mb-0">Dashboard Monitoring Aset IT</h4>
        <small class="text-muted">Ringkasan sirkulasi perangkat elektronik & peripheral PT. Berkat Ganda Sentosa</small>
    </div>
    <div class="d-flex gap-2">
        <a href="peminjaman_tambah.php" class="btn btn-primary">
            <i class="bi bi-plus-circle me-1"></i> Catat Peminjaman
        </a>
        <a href="pengembalian.php" class="btn btn-success">
            <i class="bi bi-arrow-return-left me-1"></i> Proses Pengembalian
        </a>
    </div>
</div>

<!-- KPI Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
        <div class="card shadow-sm h-100 border-start border-4 border-success">
            <div class="card-body">
                <div class="text-muted small fw-semibold">UNIT TERSEDIA</div>
                <div class="fs-2 fw-bold text-success"><?= (int)$stat_barang['tersedia'] ?></div>
                <small class="text-muted">Dari total <?= (int)$stat_barang['total_unit'] ?> unit terdaftar</small>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card shadow-sm h-100 border-start border-4 border-primary">
            <div class="card-body">
                <div class="text-muted small fw-semibold">SEDANG DIPINJAM</div>
                <div class="fs-2 fw-bold text-primary"><?= (int)$stat_barang['dipinjam'] ?></div>
                <small class="text-muted">Unit berada di karyawan/line</small>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card shadow-sm h-100 border-start border-4 border-danger">
            <div class="card-body">
                <div class="text-muted small fw-semibold">TERLAMBAT (OVERDUE)</div>
                <div class="fs-2 fw-bold text-danger"><?= (int)$stat_overdue['total_overdue'] ?></div>
                <small class="text-muted">Transaksi Tempo lewat jatuh tempo</small>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card shadow-sm h-100 border-start border-4 border-warning">
            <div class="card-body">
                <div class="text-muted small fw-semibold">RUSAK / MAINTENANCE</div>
                <div class="fs-2 fw-bold text-warning"><?= (int)$stat_barang['rusak'] ?></div>
                <small class="text-muted">Terkunci dari peminjaman</small>
            </div>
        </div>
    </div>
</div>

<!-- Tabel Peminjaman Aktif -->
<div class="card shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
        <span class="fw-bold"><i class="bi bi-clock-history me-1 text-primary"></i> Peminjaman Aktif & Jatuh Tempo</span>
        <a href="peminjaman.php" class="btn btn-sm btn-outline-secondary">Lihat Semua Riwayat</a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>No. Transaksi</th>
                    <th>Peminjam</th>
                    <th>Jenis Pinjam</th>
                    <th>Tgl Pinjam</th>
                    <th>Jatuh Tempo</th>
                    <th>Barang Belum Kembali</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (mysqli_num_rows($q_aktif) === 0): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">Tidak ada peminjaman aktif saat ini.</td></tr>
                <?php else: ?>
                    <?php while ($row = mysqli_fetch_assoc($q_aktif)): ?>
                        <?php
                        $is_overdue = ($row['jenis_pinjam'] === 'Tempo' && !empty($row['tanggal_jatuh_tempo']) && $row['tanggal_jatuh_tempo'] < date('Y-m-d'));
                        ?>
                        <tr class="<?= $is_overdue ? 'table-danger' : '' ?>">
                            <td class="fw-semibold"><?= esc($row['no_transaksi']) ?></td>
                            <td>
                                <div class="fw-semibold"><?= esc($row['nama_lengkap']) ?></div>
                                <small class="text-muted"><?= esc($row['departemen_line']) ?> (<?= esc($row['kode_barcode']) ?>)</small>
                            </td>
                            <td>
                                <?php if ($row['jenis_pinjam'] === 'Tempo'): ?>
                                    <span class="badge bg-info text-dark">Tempo</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Inventaris Kerja</span>
                                <?php endif; ?>
                            </td>
                            <td><?= format_tgl($row['tanggal_pinjam']) ?></td>
                            <td>
                                <?php if ($row['jenis_pinjam'] === 'Tempo'): ?>
                                    <?= format_tgl($row['tanggal_jatuh_tempo'], false) ?>
                                    <?php if ($is_overdue): ?>
                                        <span class="badge bg-danger ms-1">OVERDUE</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted small">Non-Tempo</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge bg-primary mb-1"><?= (int)$row['sisa_item'] ?> Unit</span>
                                <div class="small text-muted"><?= esc($row['daftar_barang']) ?></div>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="pengembalian.php?peminjaman_id=<?= (int)$row['id'] ?>" class="btn btn-sm btn-success">
                                    <i class="bi bi-check2-square me-1"></i> Kembalikan
                                </a>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
