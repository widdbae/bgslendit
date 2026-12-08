<?php
require_once __DIR__ . '/includes/auth_check.php';

$type = $_GET['type'] ?? 'pinjam';
$id   = (int)($_GET['id'] ?? 0);

$header = null;
$items  = [];

if ($type === 'kembali') {
    $stmt = mysqli_prepare($conn, '
        SELECT pg.*, p.no_transaksi, p.jenis_pinjam, p.tanggal_pinjam,
               k.kode_barcode, k.nama_lengkap, k.departemen_line, k.jabatan
        FROM pengembalian pg
        JOIN peminjaman p ON pg.peminjaman_id = p.id
        JOIN master_karyawan k ON p.karyawan_id = k.id
        WHERE pg.id = ?
    ');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $header = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if ($header) {
        $stmt_i = mysqli_prepare($conn, '
            SELECT kd.kondisi_kembali, kd.catatan_kerusakan, b.kode_aset, b.nama_barang, b.merk_tipe, b.serial_number
            FROM pengembalian_detail kd
            JOIN master_barang b ON kd.barang_id = b.id
            WHERE kd.pengembalian_id = ?
        ');
        mysqli_stmt_bind_param($stmt_i, 'i', $id);
        mysqli_stmt_execute($stmt_i);
        $res_i = mysqli_stmt_get_result($stmt_i);
        while ($r = mysqli_fetch_assoc($res_i)) $items[] = $r;
        mysqli_stmt_close($stmt_i);
    }
} else {
    $stmt = mysqli_prepare($conn, '
        SELECT p.*, k.kode_barcode, k.nama_lengkap, k.departemen_line, k.jabatan
        FROM peminjaman p
        JOIN master_karyawan k ON p.karyawan_id = k.id
        WHERE p.id = ?
    ');
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $header = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if ($header) {
        $stmt_i = mysqli_prepare($conn, '
            SELECT b.kode_aset, b.nama_barang, b.merk_tipe, b.serial_number
            FROM peminjaman_detail pd
            JOIN master_barang b ON pd.barang_id = b.id
            WHERE pd.peminjaman_id = ?
        ');
        mysqli_stmt_bind_param($stmt_i, 'i', $id);
        mysqli_stmt_execute($stmt_i);
        $res_i = mysqli_stmt_get_result($stmt_i);
        while ($r = mysqli_fetch_assoc($res_i)) $items[] = $r;
        mysqli_stmt_close($stmt_i);
    }
}

if (!$header) {
    die('Data transaksi tidak ditemukan.');
}

$no_dokumen = ($type === 'kembali') ? $header['no_pengembalian'] : $header['no_transaksi'];
log_activity(
    $conn,
    $type === 'kembali' ? 'Pengembalian' : 'Peminjaman',
    'CETAK',
    "Membuka halaman cetak bukti " . ($type === 'kembali' ? 'pengembalian' : 'peminjaman') . " {$no_dokumen}.",
    $no_dokumen,
    ['type' => $type, 'id' => $id, 'jumlah_item' => count($items)]
);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Bukti <?= $type === 'kembali' ? 'Pengembalian' : 'Peminjaman' ?> - BGS-LendIT</title>
    <link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="bg-white p-4">

<div class="container" style="max-width: 720px;">
    <div class="d-flex justify-content-between align-items-center border-bottom pb-3 mb-3">
        <div>
            <h5 class="fw-bold mb-0">PT. BERKAT GANDA SENTOSA</h5>
            <div class="text-muted small">BGS-LendIT &mdash; Bukti Pencatatan <?= $type === 'kembali' ? 'Pengembalian' : 'Peminjaman' ?> Alat Elektronik IT</div>
        </div>
        <button onclick="window.print()" class="btn btn-primary btn-sm no-print">Cetak Sekarang</button>
    </div>

    <table class="table table-borderless table-sm mb-3">
        <tr>
            <td style="width: 170px;"><strong>No. Dokumen</strong></td>
            <td>: <?= esc($type === 'kembali' ? $header['no_pengembalian'] : $header['no_transaksi']) ?></td>
            <td style="width: 150px;"><strong>Waktu Catat</strong></td>
            <td>: <?= format_tgl($type === 'kembali' ? $header['tanggal_kembali'] : $header['tanggal_pinjam']) ?></td>
        </tr>
        <tr>
            <td><strong>Nama Peminjam</strong></td>
            <td>: <?= esc($header['nama_lengkap']) ?> (<?= esc($header['kode_barcode']) ?>)</td>
            <td><strong>Jenis Pinjam</strong></td>
            <td>: <?= esc($header['jenis_pinjam']) ?></td>
        </tr>
        <tr>
            <td><strong>Departemen / Line</strong></td>
            <td>: <?= esc($header['departemen_line']) ?> / <?= esc($header['jabatan']) ?></td>
            <td><strong>Admin IT</strong></td>
            <td>: <?= esc($type === 'kembali' ? $header['diterima_oleh'] : $header['created_by']) ?></td>
        </tr>
        <?php if ($type === 'pinjam' && $header['jenis_pinjam'] === 'Tempo'): ?>
        <tr>
            <td><strong>Jatuh Tempo</strong></td>
            <td colspan="3">: <strong class="text-danger"><?= format_tgl($header['tanggal_jatuh_tempo'], false) ?></strong></td>
        </tr>
        <?php endif; ?>
        <?php if ($type === 'kembali'): ?>
        <tr>
            <td><strong>Ref. Peminjaman</strong></td>
            <td colspan="3">: <?= esc($header['no_transaksi']) ?> (Dipinjam: <?= format_tgl($header['tanggal_pinjam']) ?>)</td>
        </tr>
        <?php endif; ?>
    </table>

    <table class="table table-bordered table-sm align-middle">
        <thead>
            <tr>
                <th>No</th>
                <th>Kode Aset</th>
                <th>Nama Barang & Merk/Tipe</th>
                <th>Serial Number</th>
                <?php if ($type === 'kembali'): ?>
                    <th>Kondisi</th>
                <?php endif; ?>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $idx => $it): ?>
                <tr>
                    <td><?= $idx + 1 ?></td>
                    <td class="fw-bold"><?= esc($it['kode_aset']) ?></td>
                    <td><?= esc($it['nama_barang']) ?> (<?= esc($it['merk_tipe']) ?>)</td>
                    <td><?= esc($it['serial_number'] ?: '-') ?></td>
                    <?php if ($type === 'kembali'): ?>
                        <td>
                            <strong><?= esc($it['kondisi_kembali']) ?></strong>
                            <?php if (!empty($it['catatan_kerusakan'])): ?>
                                <div class="small text-muted"><?= esc($it['catatan_kerusakan']) ?></div>
                            <?php endif; ?>
                        </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <?php
    $catatan = ($type === 'kembali') ? $header['catatan_umum'] : $header['catatan_peminjaman'];
    if (!empty($catatan)):
    ?>
        <div class="small text-muted mt-2"><strong>Catatan:</strong> <?= esc($catatan) ?></div>
    <?php endif; ?>
</div>

</body>
</html>
