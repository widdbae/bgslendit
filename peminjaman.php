<?php
require_once __DIR__ . '/includes/auth_check.php';
$page_title = 'Data Peminjaman';

$new_id = (int)($_GET['new_id'] ?? 0);

$q_pinjam = mysqli_query($conn, "
    SELECT p.*, k.kode_barcode, k.nama_lengkap, k.departemen_line,
           (SELECT GROUP_CONCAT(CONCAT(b.kode_aset, ' (', b.nama_barang, ') [', pd.status_item, ']') SEPARATOR '||')
            FROM peminjaman_detail pd
            JOIN master_barang b ON pd.barang_id = b.id
            WHERE pd.peminjaman_id = p.id) AS rincian_unit
    FROM peminjaman p
    JOIN master_karyawan k ON p.karyawan_id = k.id
    ORDER BY p.id DESC
");

require_once __DIR__ . '/includes/header.php';
?>

<?php if ($new_id > 0): ?>
    <div class="alert alert-info d-flex justify-content-between align-items-center shadow-sm">
        <span><i class="bi bi-printer me-1"></i> Transaksi baru tersimpan. Ingin mencetak struk bukti peminjaman (opsional)?</span>
        <a href="cetak_bukti.php?type=pinjam&id=<?= $new_id ?>" target="_blank" class="btn btn-sm btn-primary">
            <i class="bi bi-printer me-1"></i> Cetak Bukti Peminjaman
        </a>
    </div>
<?php endif; ?>

<div class="card shadow-sm">
    <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
        <span class="fw-bold"><i class="bi bi-list-ul me-1"></i> Riwayat & Daftar Peminjaman</span>
        <div class="d-flex gap-2">
            <input type="text" class="form-control form-control-sm" placeholder="Cari transaksi, nama, aset..." data-table-filter="tblPeminjaman">
            <a href="peminjaman_tambah.php" class="btn btn-primary btn-sm text-nowrap">
                <i class="bi bi-plus-lg me-1"></i> Peminjaman Baru
            </a>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" id="tblPeminjaman">
            <thead>
                <tr>
                    <th>No. Transaksi</th>
                    <th>Peminjam</th>
                    <th>Jenis & Waktu</th>
                    <th>Daftar Unit Dipinjam</th>
                    <th>Status</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (mysqli_num_rows($q_pinjam) === 0): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">Belum ada data peminjaman.</td></tr>
                <?php else: ?>
                    <?php while ($row = mysqli_fetch_assoc($q_pinjam)): ?>
                        <?php
                        $unit_list = array_filter(explode('||', (string)$row['rincian_unit']));
                        $unit_html = implode('<br>', array_map('esc', $unit_list));
                        ?>
                        <tr>
                            <td class="fw-bold"><?= esc($row['no_transaksi']) ?></td>
                            <td>
                                <div class="fw-semibold"><?= esc($row['nama_lengkap']) ?></div>
                                <small class="text-muted"><?= esc($row['departemen_line']) ?> (<?= esc($row['kode_barcode']) ?>)</small>
                            </td>
                            <td>
                                <?php if ($row['jenis_pinjam'] === 'Tempo'): ?>
                                    <span class="badge bg-info text-dark">Tempo</span>
                                    <div class="small mt-1">Pinjam: <?= format_tgl($row['tanggal_pinjam']) ?></div>
                                    <div class="small text-danger">Tempo: <?= format_tgl($row['tanggal_jatuh_tempo'], false) ?></div>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Inventaris Kerja</span>
                                    <div class="small mt-1">Pinjam: <?= format_tgl($row['tanggal_pinjam']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="small"><?= $unit_html ?></td>
                            <td>
                                <?php if ($row['status_transaksi'] === 'Selesai'): ?>
                                    <span class="badge bg-success">Selesai</span>
                                <?php elseif ($row['status_transaksi'] === 'Sebagian Kembali'): ?>
                                    <span class="badge bg-warning text-dark">Sebagian Kembali</span>
                                <?php else: ?>
                                    <span class="badge bg-primary">Dipinjam</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="cetak_bukti.php?type=pinjam&id=<?= (int)$row['id'] ?>" target="_blank" class="btn btn-sm btn-outline-secondary" title="Cetak Bukti (Opsional)">
                                    <i class="bi bi-printer"></i>
                                </a>
                                <?php if ($row['status_transaksi'] !== 'Selesai'): ?>
                                    <a href="pengembalian.php?peminjaman_id=<?= (int)$row['id'] ?>" class="btn btn-sm btn-success">
                                        Kembalikan
                                    </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
