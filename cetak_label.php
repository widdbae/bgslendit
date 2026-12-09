<?php
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/barcode_qr.php';

$type = ($_GET['type'] ?? 'barang') === 'karyawan' ? 'karyawan' : 'barang';
$mode = $_GET['mode'] ?? 'both';
if (!in_array($mode, ['both', 'barcode', 'qr'], true)) {
    $mode = 'both';
}

$size = $_GET['size'] ?? 'medium';
if (!in_array($size, ['small', 'medium', 'large'], true)) {
    $size = 'medium';
}

$copies    = max(1, min((int)($_GET['copies'] ?? 1), 10));
$show_info = ($_GET['show_info'] ?? '1') === '1';

// Parse daftar ID terpilih jika ada
$raw_ids = trim((string)($_GET['ids'] ?? ''));
$ids_arr = [];
if ($raw_ids !== '') {
    foreach (explode(',', $raw_ids) as $part) {
        $v = (int)trim($part);
        if ($v > 0) {
            $ids_arr[$v] = $v;
        }
    }
    $ids_arr = array_values($ids_arr);
}

$items = [];
if ($type === 'karyawan') {
    if (!empty($ids_arr)) {
        $placeholders = implode(',', array_fill(0, count($ids_arr), '?'));
        $sql = "SELECT id, kode_barcode AS kode, nama_lengkap AS judul, departemen_line AS subjudul, jabatan AS ekstra FROM master_karyawan WHERE id IN ($placeholders) ORDER BY nama_lengkap ASC";
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, str_repeat('i', count($ids_arr)), ...$ids_arr);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($r = mysqli_fetch_assoc($res)) {
            $items[] = $r;
        }
        mysqli_stmt_close($stmt);
    } else {
        $res = mysqli_query($conn, 'SELECT id, kode_barcode AS kode, nama_lengkap AS judul, departemen_line AS subjudul, jabatan AS ekstra FROM master_karyawan ORDER BY nama_lengkap ASC');
        while ($r = mysqli_fetch_assoc($res)) {
            $items[] = $r;
        }
    }
} else {
    $where  = [];
    $params = [];
    $types  = '';

    if (!empty($ids_arr)) {
        $placeholders = implode(',', array_fill(0, count($ids_arr), '?'));
        $where[] = "b.id IN ($placeholders)";
        foreach ($ids_arr as $id_val) {
            $params[] = $id_val;
            $types .= 'i';
        }
    } else {
        $q_search    = trim((string)($_GET['q'] ?? ''));
        $filter_kat  = (int)($_GET['kategori_id'] ?? 0);
        $filter_stat = (string)($_GET['status'] ?? '');

        if ($q_search !== '') {
            $where[] = '(b.kode_aset LIKE ? OR b.nama_barang LIKE ? OR b.merk_tipe LIKE ? OR b.serial_number LIKE ?)';
            $like = '%' . $q_search . '%';
            for ($i = 0; $i < 4; $i++) {
                $params[] = $like;
                $types .= 's';
            }
        }
        if ($filter_kat > 0) {
            $where[] = 'b.kategori_id = ?';
            $params[] = $filter_kat;
            $types .= 'i';
        }
        if (in_array($filter_stat, ['Tersedia', 'Dipinjam', 'Rusak'], true)) {
            $where[] = 'b.status = ?';
            $params[] = $filter_stat;
            $types .= 's';
        }
    }

    $where_sql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';
    $sql = "
        SELECT b.id, b.kode_aset AS kode, b.nama_barang AS judul, b.merk_tipe AS subjudul, k.kode_kategori AS ekstra
        FROM master_barang b
        JOIN master_kategori k ON b.kategori_id = k.id
        $where_sql
        ORDER BY b.kode_aset ASC
    ";
    $stmt = mysqli_prepare($conn, $sql);
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($res)) {
        $items[] = $r;
    }
    mysqli_stmt_close($stmt);
}

// Catat log aktivitas hanya pada pembukaan awal (bukan saat ubah preview pengaturan)
if (!empty($items) && !isset($_GET['reconfig'])) {
    $kode_preview = implode(', ', array_slice(array_column($items, 'kode'), 0, 5));
    if (count($items) > 5) {
        $kode_preview .= ' (+' . (count($items) - 5) . ' lainnya)';
    }
    log_activity(
        $conn,
        $type === 'karyawan' ? 'Master Karyawan' : 'Master Barang',
        'CETAK',
        "Membuka cetak label Barcode/QR (" . count($items) . " {$type}, mode: {$mode}, {$copies}x salinan): [{$kode_preview}].",
        count($items) === 1 ? $items[0]['kode'] : count($items) . ' Label',
        [
            'type'   => $type,
            'mode'   => $mode,
            'size'   => $size,
            'copies' => $copies,
            'jumlah' => count($items),
            'kode'   => array_column($items, 'kode'),
        ]
    );
}

$size_config = [
    'small'  => ['cols' => 4, 'bar_h' => 30, 'bar_w' => 1.25, 'qr' => 54, 'min_h' => '28mm', 'font' => '10px'],
    'medium' => ['cols' => 3, 'bar_h' => 40, 'bar_w' => 1.5,  'qr' => 72, 'min_h' => '38mm', 'font' => '11px'],
    'large'  => ['cols' => 2, 'bar_h' => 50, 'bar_w' => 1.85, 'qr' => 92, 'min_h' => '50mm', 'font' => '12px'],
];
$cfg = $size_config[$size];
$back_url = $type === 'karyawan' ? 'karyawan.php' : 'barang.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cetak Label <?= $type === 'karyawan' ? 'ID Karyawan' : 'Aset Barang' ?> - BGS-LendIT</title>
    <link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="assets/vendor/bootstrap-icons/bootstrap-icons.min.css">
    <style>
        body {
            background-color: #f1f3f5;
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
        }
        .label-sheet {
            max-width: 210mm;
            margin: 0 auto;
            background: #fff;
            padding: 8mm;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
        }
        .label-grid {
            display: grid;
            grid-template-columns: repeat(<?= (int)$cfg['cols'] ?>, minmax(0, 1fr));
            gap: 4mm;
        }
        .label-card {
            border: 1px dashed #adb5bd;
            border-radius: 4px;
            padding: 3mm;
            min-height: <?= $cfg['min_h'] ?>;
            background: #fff;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            page-break-inside: avoid;
            break-inside: avoid;
            overflow: hidden;
        }
        .label-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 9px;
            font-weight: 700;
            letter-spacing: 0.04em;
            color: #495057;
            border-bottom: 1px solid #dee2e6;
            padding-bottom: 1.5mm;
            margin-bottom: 2mm;
        }
        .label-body-both {
            display: flex;
            align-items: center;
            gap: 2.5mm;
        }
        .label-qr-wrap {
            flex-shrink: 0;
        }
        .label-bar-wrap {
            flex: 1;
            min-width: 0;
        }
        .label-code {
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-weight: 800;
            font-size: <?= $size === 'small' ? '11px' : ($size === 'large' ? '15px' : '13px') ?>;
            letter-spacing: 0.04em;
            color: #000;
            text-align: center;
            margin-top: 1.5mm;
            word-break: break-all;
        }
        .label-meta {
            font-size: <?= $cfg['font'] ?>;
            line-height: 1.25;
            margin-top: 1.5mm;
            border-top: 1px solid #f1f3f5;
            padding-top: 1.5mm;
            color: #212529;
        }
        .label-meta .title {
            font-weight: 600;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .label-meta .sub {
            font-size: 0.88em;
            color: #6c757d;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        @media print {
            @page {
                size: A4 portrait;
                margin: 6mm;
            }
            body {
                background: #fff !important;
                margin: 0 !important;
                padding: 0 !important;
            }
            .no-print {
                display: none !important;
            }
            .label-sheet {
                max-width: none;
                padding: 0;
                margin: 0;
                box-shadow: none !important;
            }
            .label-card {
                border: 1px dashed #ced4da;
            }
        }
    </style>
</head>
<body class="py-3">

<div class="container-fluid no-print mb-3" style="max-width: 210mm;">
    <div class="card shadow-sm">
        <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h6 class="fw-bold mb-0">
                    <i class="bi bi-qr-code me-1 text-primary"></i>
                    Pengaturan Cetak Label <?= $type === 'karyawan' ? 'Barcode ID Karyawan' : 'Barcode & QR Aset' ?>
                </h6>
                <small class="text-muted">Total: <?= count($items) ?> item &times; <?= $copies ?> salinan = <?= count($items) * $copies ?> stiker</small>
            </div>
            <div class="d-flex gap-2">
                <a href="<?= esc($back_url) ?>" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-arrow-left me-1"></i> Kembali
                </a>
                <button type="button" onclick="window.print()" class="btn btn-primary btn-sm fw-semibold" <?= empty($items) ? 'disabled' : '' ?>>
                    <i class="bi bi-printer me-1"></i> Cetak Sekarang
                </button>
            </div>
        </div>
        <div class="card-body py-2">
            <form method="GET" action="cetak_label.php" class="row g-2 align-items-end">
                <input type="hidden" name="type" value="<?= esc($type) ?>">
                <input type="hidden" name="reconfig" value="1">
                <?php if ($raw_ids !== ''): ?>
                    <input type="hidden" name="ids" value="<?= esc($raw_ids) ?>">
                <?php endif; ?>
                <?php foreach (['q', 'kategori_id', 'status'] as $pass_key): ?>
                    <?php if (isset($_GET[$pass_key]) && $_GET[$pass_key] !== ''): ?>
                        <input type="hidden" name="<?= esc($pass_key) ?>" value="<?= esc($_GET[$pass_key]) ?>">
                    <?php endif; ?>
                <?php endforeach; ?>

                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold mb-1">Jenis Kode</label>
                    <select name="mode" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="both" <?= $mode === 'both' ? 'selected' : '' ?>>Barcode + QR Code</option>
                        <option value="barcode" <?= $mode === 'barcode' ? 'selected' : '' ?>>Barcode (Code 128)</option>
                        <option value="qr" <?= $mode === 'qr' ? 'selected' : '' ?>>QR Code Saja</option>
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold mb-1">Ukuran Stiker</label>
                    <select name="size" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="small" <?= $size === 'small' ? 'selected' : '' ?>>Kecil (4 kolom / baris)</option>
                        <option value="medium" <?= $size === 'medium' ? 'selected' : '' ?>>Sedang (3 kolom / baris)</option>
                        <option value="large" <?= $size === 'large' ? 'selected' : '' ?>>Besar (2 kolom / baris)</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold mb-1">Salinan / Item</label>
                    <input type="number" name="copies" class="form-control form-control-sm" min="1" max="10" value="<?= $copies ?>" onchange="this.form.submit()">
                </div>
                <div class="col-6 col-md-4 d-flex align-items-center justify-content-between gap-2 pb-1">
                    <div class="form-check mb-0">
                        <input type="hidden" name="show_info" value="0">
                        <input class="form-check-input" type="checkbox" id="chkShowInfo" name="show_info" value="1" <?= $show_info ? 'checked' : '' ?> onchange="this.form.submit()">
                        <label class="form-check-label small fw-semibold" for="chkShowInfo">Tampilkan Nama &amp; Info</label>
                    </div>
                    <button type="submit" class="btn btn-outline-primary btn-sm">Terapkan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="label-sheet">
    <?php if (empty($items)): ?>
        <div class="text-center text-muted py-5">
            <i class="bi bi-qr-code fs-2 d-block mb-2"></i>
            Tidak ada data untuk dicetak. Silakan pilih barang atau karyawan terlebih dahulu.
        </div>
    <?php else: ?>
        <div class="label-grid">
            <?php foreach ($items as $item): ?>
                <?php
                $svg_barcode = ($mode === 'barcode' || $mode === 'both') ? render_code128_svg($item['kode'], $cfg['bar_h'], $cfg['bar_w']) : '';
                $svg_qr      = ($mode === 'qr' || $mode === 'both') ? render_qrcode_svg($item['kode'], $cfg['qr']) : '';
                ?>
                <?php for ($c = 0; $c < $copies; $c++): ?>
                    <div class="label-card">
                        <div class="label-header">
                            <span>PT. BGS &bull; LENDIT</span>
                            <span><?= esc($type === 'karyawan' ? 'ID KARYAWAN' : $item['ekstra']) ?></span>
                        </div>

                        <?php if ($mode === 'both'): ?>
                            <div class="label-body-both">
                                <div class="label-qr-wrap"><?= $svg_qr ?></div>
                                <div class="label-bar-wrap">
                                    <?= $svg_barcode ?>
                                    <div class="label-code"><?= esc($item['kode']) ?></div>
                                </div>
                            </div>
                        <?php elseif ($mode === 'qr'): ?>
                            <div class="d-flex flex-column align-items-center justify-content-center my-1">
                                <?= $svg_qr ?>
                                <div class="label-code"><?= esc($item['kode']) ?></div>
                            </div>
                        <?php else: ?>
                            <div class="my-1">
                                <?= $svg_barcode ?>
                                <div class="label-code"><?= esc($item['kode']) ?></div>
                            </div>
                        <?php endif; ?>

                        <?php if ($show_info): ?>
                            <div class="label-meta">
                                <div class="title" title="<?= esc($item['judul']) ?>"><?= esc($item['judul']) ?></div>
                                <div class="sub" title="<?= esc($item['subjudul']) ?>"><?= esc($item['subjudul']) ?></div>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endfor; ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

</body>
</html>
