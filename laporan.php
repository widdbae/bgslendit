<?php
require_once __DIR__ . '/includes/auth_check.php';
$page_title = 'Laporan & Rekap Sirkulasi';

$tgl_awal   = $_GET['tgl_awal'] ?? date('Y-m-01');
$tgl_akhir  = $_GET['tgl_akhir'] ?? date('Y-m-d');
$jenis      = $_GET['jenis'] ?? '';
$status     = $_GET['status'] ?? '';
$departemen = trim($_GET['departemen'] ?? '');

$where  = ['DATE(p.tanggal_pinjam) BETWEEN ? AND ?'];
$params = [$tgl_awal, $tgl_akhir];
$types  = 'ss';

if ($jenis !== '') {
    $where[]  = 'p.jenis_pinjam = ?';
    $params[] = $jenis;
    $types   .= 's';
}

if ($status === 'Overdue') {
    $where[] = 'p.jenis_pinjam = "Tempo" AND p.status_transaksi != "Selesai" AND p.tanggal_jatuh_tempo < CURDATE()';
} elseif ($status !== '') {
    $where[]  = 'p.status_transaksi = ?';
    $params[] = $status;
    $types   .= 's';
}

if ($departemen !== '') {
    $where[]  = 'k.departemen_line LIKE ?';
    $params[] = '%' . $departemen . '%';
    $types   .= 's';
}

$sql = "
    SELECT p.no_transaksi, p.tanggal_pinjam, p.jenis_pinjam, p.tanggal_jatuh_tempo, p.status_transaksi,
           k.kode_barcode, k.nama_lengkap, k.departemen_line, k.jabatan,
           b.kode_aset, b.nama_barang, b.merk_tipe, kat.jenis_kelompok,
           pd.status_item,
           pg.tanggal_kembali, kd.kondisi_kembali, kd.catatan_kerusakan
    FROM peminjaman p
    JOIN master_karyawan k ON p.karyawan_id = k.id
    JOIN peminjaman_detail pd ON pd.peminjaman_id = p.id
    JOIN master_barang b ON pd.barang_id = b.id
    JOIN master_kategori kat ON b.kategori_id = kat.id
    LEFT JOIN pengembalian_detail kd ON kd.peminjaman_detail_id = pd.id
    LEFT JOIN pengembalian pg ON kd.pengembalian_id = pg.id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY p.tanggal_pinjam DESC, p.id DESC
";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, $types, ...$params);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);

$rows = [];
while ($r = mysqli_fetch_assoc($res)) {
    $rows[] = $r;
}
mysqli_stmt_close($stmt);

// Export CSV jika diminta
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    log_activity(
        $conn,
        'Laporan',
        'EXPORT',
        "Mengekspor laporan sirkulasi ke CSV ({$tgl_awal} s.d. {$tgl_akhir}, " . count($rows) . ' baris).',
        "Laporan_{$tgl_awal}_{$tgl_akhir}.csv",
        [
            'tgl_awal'   => $tgl_awal,
            'tgl_akhir'  => $tgl_akhir,
            'jenis'      => $jenis,
            'status'     => $status,
            'departemen' => $departemen,
            'jumlah_baris' => count($rows),
        ]
    );
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Laporan_BGS_LendIT_' . $tgl_awal . '_sd_' . $tgl_akhir . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF)); // UTF-8 BOM untuk Excel

    fputcsv($out, [
        'No Transaksi', 'Tanggal Pinjam', 'Jenis Pinjam', 'Jatuh Tempo', 'Status Transaksi',
        'Barcode Karyawan', 'Nama Peminjam', 'Departemen / Line', 'Jabatan',
        'Kode Aset', 'Kelompok', 'Nama Barang', 'Merk / Tipe',
        'Status Unit', 'Tanggal Kembali', 'Kondisi Kembali', 'Catatan Kerusakan'
    ], ';');

    foreach ($rows as $r) {
        fputcsv($out, [
            $r['no_transaksi'],
            format_tgl($r['tanggal_pinjam']),
            $r['jenis_pinjam'],
            $r['tanggal_jatuh_tempo'] ? format_tgl($r['tanggal_jatuh_tempo'], false) : '-',
            $r['status_transaksi'],
            $r['kode_barcode'],
            $r['nama_lengkap'],
            $r['departemen_line'],
            $r['jabatan'],
            $r['kode_aset'],
            $r['jenis_kelompok'],
            $r['nama_barang'],
            $r['merk_tipe'],
            $r['status_item'],
            $r['tanggal_kembali'] ? format_tgl($r['tanggal_kembali']) : '-',
            $r['kondisi_kembali'] ?? '-',
            $r['catatan_kerusakan'] ?? '-'
        ], ';');
    }
    fclose($out);
    exit;
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-white fw-bold"><i class="bi bi-funnel me-1"></i> Filter Laporan Sirkulasi Barang</div>
    <div class="card-body">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Dari Tanggal</label>
                <input type="date" name="tgl_awal" class="form-control form-control-sm" value="<?= esc($tgl_awal) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Sampai Tanggal</label>
                <input type="date" name="tgl_akhir" class="form-control form-control-sm" value="<?= esc($tgl_akhir) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Jenis Pinjam</label>
                <select name="jenis" class="form-select form-select-sm">
                    <option value="">Semua Jenis</option>
                    <option value="Tempo" <?= $jenis === 'Tempo' ? 'selected' : '' ?>>Tempo</option>
                    <option value="Inventaris Kerja" <?= $jenis === 'Inventaris Kerja' ? 'selected' : '' ?>>Inventaris Kerja</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">Semua Status</option>
                    <option value="Dipinjam" <?= $status === 'Dipinjam' ? 'selected' : '' ?>>Dipinjam</option>
                    <option value="Sebagian Kembali" <?= $status === 'Sebagian Kembali' ? 'selected' : '' ?>>Sebagian Kembali</option>
                    <option value="Selesai" <?= $status === 'Selesai' ? 'selected' : '' ?>>Selesai</option>
                    <option value="Overdue" <?= $status === 'Overdue' ? 'selected' : '' ?>>Terlambat (Overdue)</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Departemen / Line</label>
                <input type="text" name="departemen" class="form-control form-control-sm" placeholder="Semua dept..." value="<?= esc($departemen) ?>">
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-primary btn-sm flex-fill"><i class="bi bi-search"></i> Filter</button>
                <a href="laporan.php?<?= http_build_query(array_merge($_GET, ['export' => 'csv'])) ?>" class="btn btn-success btn-sm" title="Export CSV Excel">
                    <i class="bi bi-file-earmark-excel"></i> CSV
                </a>
            </div>
        </form>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span class="fw-bold">Hasil Rekapitulasi (<?= count($rows) ?> baris item)</span>
        <button type="button" class="btn btn-sm btn-outline-secondary no-print" onclick="window.print()">
            <i class="bi bi-printer me-1"></i> Cetak Halaman
        </button>
    </div>
    <div class="table-responsive">
        <table class="table table-bordered table-sm align-middle mb-0">
            <thead>
                <tr>
                    <th>No. Transaksi</th>
                    <th>Tgl Pinjam</th>
                    <th>Peminjam & Dept</th>
                    <th>Jenis / Tempo</th>
                    <th>Kode Aset & Barang</th>
                    <th>Status Item</th>
                    <th>Tgl Kembali & Kondisi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">Tidak ada data pada rentang filter ini.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td class="fw-semibold"><?= esc($r['no_transaksi']) ?></td>
                            <td><?= format_tgl($r['tanggal_pinjam']) ?></td>
                            <td>
                                <div class="fw-semibold"><?= esc($r['nama_lengkap']) ?></div>
                                <small class="text-muted"><?= esc($r['departemen_line']) ?></small>
                            </td>
                            <td>
                                <div><?= esc($r['jenis_pinjam']) ?></div>
                                <?php if ($r['tanggal_jatuh_tempo']): ?>
                                    <small class="text-danger">Tempo: <?= format_tgl($r['tanggal_jatuh_tempo'], false) ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="fw-bold text-primary"><?= esc($r['kode_aset']) ?></span> - <?= esc($r['nama_barang']) ?>
                                <small class="d-block text-muted"><?= esc($r['merk_tipe']) ?></small>
                            </td>
                            <td>
                                <?php if ($r['status_item'] === 'Dikembalikan'): ?>
                                    <span class="badge bg-success">Dikembalikan</span>
                                <?php else: ?>
                                    <span class="badge bg-primary">Dipinjam</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($r['tanggal_kembali']): ?>
                                    <div><?= format_tgl($r['tanggal_kembali']) ?></div>
                                    <span class="badge <?= $r['kondisi_kembali'] === 'Rusak' ? 'bg-danger' : 'bg-success' ?>">
                                        <?= esc($r['kondisi_kembali']) ?>
                                    </span>
                                    <?php if (!empty($r['catatan_kerusakan'])): ?>
                                        <small class="d-block text-danger"><?= esc($r['catatan_kerusakan']) ?></small>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
