<?php
require_once __DIR__ . '/includes/auth_check.php';
$page_title = 'Master Data Barang';

/**
 * Menghasilkan kode aset otomatis berformat <KODE_KATEGORI>-BGS-<3_DIGIT_ID>
 * berdasarkan angka urut terbesar pada kategori terpilih (default 001 jika kosong).
 */
function generate_kode_aset(mysqli $conn, int $kategori_id): ?string
{
    $stmt_kat = mysqli_prepare($conn, 'SELECT kode_kategori FROM master_kategori WHERE id = ?');
    mysqli_stmt_bind_param($stmt_kat, 'i', $kategori_id);
    mysqli_stmt_execute($stmt_kat);
    $kat_row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_kat));
    mysqli_stmt_close($stmt_kat);

    if (!$kat_row) {
        return null;
    }

    $kode_kategori = strtoupper(trim($kat_row['kode_kategori']));

    $stmt_brg = mysqli_prepare($conn, 'SELECT kode_aset FROM master_barang WHERE kategori_id = ?');
    mysqli_stmt_bind_param($stmt_brg, 'i', $kategori_id);
    mysqli_stmt_execute($stmt_brg);
    $res_brg = mysqli_stmt_get_result($stmt_brg);

    $max_num = 0;
    while ($row = mysqli_fetch_assoc($res_brg)) {
        if (preg_match('/-(\d+)$/', trim((string)$row['kode_aset']), $matches)) {
            $num = (int)$matches[1];
            if ($num > $max_num) {
                $max_num = $num;
            }
        }
    }
    mysqli_stmt_close($stmt_brg);

    $next_num = $max_num + 1;
    return sprintf('%s-BGS-%03d', $kode_kategori, $next_num);
}

/**
 * Membangun query string untuk mempertahankan filter/sortir/halaman saat redirect atau pagination.
 */
function build_barang_query(array $overrides = []): string
{
    $base = [
        'q'           => trim((string)($_GET['q'] ?? '')),
        'kategori_id' => (int)($_GET['kategori_id'] ?? 0),
        'status'      => (string)($_GET['status'] ?? ''),
        'sort'        => (string)($_GET['sort'] ?? 'terbaru'),
        'page'        => (int)($_GET['page'] ?? 1),
    ];

    $merged = array_merge($base, $overrides);
    $params = [];

    if ($merged['q'] !== '') {
        $params['q'] = $merged['q'];
    }
    if ((int)$merged['kategori_id'] > 0) {
        $params['kategori_id'] = (int)$merged['kategori_id'];
    }
    if ($merged['status'] !== '') {
        $params['status'] = $merged['status'];
    }
    if ($merged['sort'] !== '' && $merged['sort'] !== 'terbaru') {
        $params['sort'] = $merged['sort'];
    }
    if ((int)$merged['page'] > 1) {
        $params['page'] = (int)$merged['page'];
    }

    return http_build_query($params);
}

// Handle Simpan / Update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action        = $_POST['action'] ?? '';
    $id            = (int)($_POST['id'] ?? 0);
    $kategori_id   = (int)($_POST['kategori_id'] ?? 0);
    $nama_barang   = trim($_POST['nama_barang'] ?? '');
    $merk_tipe     = trim($_POST['merk_tipe'] ?? '');
    $serial_number = trim($_POST['serial_number'] ?? '');
    $spesifikasi   = trim($_POST['spesifikasi'] ?? '');
    $return_query  = trim($_POST['return_query'] ?? '');

    $in_tx = false;
    try {
        if ($action === 'create') {
            if ($kategori_id <= 0 || $nama_barang === '' || $merk_tipe === '') {
                set_flash('danger', 'Kategori, Nama Barang, dan Merk/Tipe wajib diisi.');
                header('Location: barang.php');
                exit;
            }

            mysqli_begin_transaction($conn);
            $in_tx = true;
            // Lock baris kategori agar nomor urut aman dari input bersamaan
            $stmt_lock = mysqli_prepare($conn, 'SELECT id FROM master_kategori WHERE id = ? FOR UPDATE');
            mysqli_stmt_bind_param($stmt_lock, 'i', $kategori_id);
            mysqli_stmt_execute($stmt_lock);
            mysqli_stmt_close($stmt_lock);

            $kode_aset = generate_kode_aset($conn, $kategori_id);
            if ($kode_aset === null) {
                mysqli_rollback($conn);
                $in_tx = false;
                set_flash('danger', 'Kategori barang tidak ditemukan.');
                header('Location: barang.php');
                exit;
            }

            $stmt = mysqli_prepare($conn, 'INSERT INTO master_barang (kode_aset, kategori_id, nama_barang, merk_tipe, serial_number, spesifikasi, status) VALUES (?, ?, ?, ?, ?, ?, "Tersedia")');
            mysqli_stmt_bind_param($stmt, 'sissss', $kode_aset, $kategori_id, $nama_barang, $merk_tipe, $serial_number, $spesifikasi);
            mysqli_stmt_execute($stmt);
            $new_brg_id = mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);
            mysqli_commit($conn);
            $in_tx = false;

            log_activity(
                $conn,
                'Master Barang',
                'TAMBAH',
                "Menambahkan unit barang baru [{$kode_aset}] {$nama_barang} ({$merk_tipe}).",
                $kode_aset,
                [
                    'id'            => $new_brg_id,
                    'kode_aset'     => $kode_aset,
                    'kategori_id'   => $kategori_id,
                    'nama_barang'   => $nama_barang,
                    'merk_tipe'     => $merk_tipe,
                    'serial_number' => $serial_number,
                ]
            );

            set_flash('success', "Unit barang baru ($kode_aset) berhasil ditambahkan.");
            header('Location: barang.php');
            exit;
        } elseif ($action === 'update' && $id > 0) {
            if ($nama_barang === '' || $merk_tipe === '') {
                set_flash('danger', 'Nama Barang dan Merk/Tipe wajib diisi.');
            } else {
                $stmt_old = mysqli_prepare($conn, 'SELECT kode_aset, nama_barang, merk_tipe, serial_number, spesifikasi FROM master_barang WHERE id = ?');
                mysqli_stmt_bind_param($stmt_old, 'i', $id);
                mysqli_stmt_execute($stmt_old);
                $old_brg = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_old));
                mysqli_stmt_close($stmt_old);

                // Kategori & Kode Aset sengaja tidak diubah pada mode edit
                $stmt = mysqli_prepare($conn, 'UPDATE master_barang SET nama_barang = ?, merk_tipe = ?, serial_number = ?, spesifikasi = ? WHERE id = ?');
                mysqli_stmt_bind_param($stmt, 'ssssi', $nama_barang, $merk_tipe, $serial_number, $spesifikasi, $id);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);

                $kode_target = $old_brg['kode_aset'] ?? ('ID ' . $id);
                log_activity(
                    $conn,
                    'Master Barang',
                    'UBAH',
                    "Memperbarui data unit barang [{$kode_target}] {$nama_barang}.",
                    $kode_target,
                    [
                        'id'      => $id,
                        'sebelum' => $old_brg,
                        'sesudah' => [
                            'nama_barang'   => $nama_barang,
                            'merk_tipe'     => $merk_tipe,
                            'serial_number' => $serial_number,
                            'spesifikasi'   => $spesifikasi,
                        ],
                    ]
                );
                set_flash('success', 'Data unit barang berhasil diperbarui.');
            }
            $redirect_url = 'barang.php' . ($return_query !== '' ? '?' . $return_query : '');
            header('Location: ' . $redirect_url);
            exit;
        }
    } catch (Throwable $e) {
        if ($in_tx) {
            @mysqli_rollback($conn);
        }
        set_flash('danger', 'Gagal menyimpan data barang: ' . $e->getMessage());
    }

    header('Location: barang.php');
    exit;
}

// Handle Tandai Selesai Perbaikan (Rusak -> Tersedia)
if (isset($_GET['set_tersedia'])) {
    $unit_id = (int)$_GET['set_tersedia'];
    $stmt_info = mysqli_prepare($conn, 'SELECT kode_aset, nama_barang, catatan_kondisi FROM master_barang WHERE id = ? AND status = "Rusak"');
    mysqli_stmt_bind_param($stmt_info, 'i', $unit_id);
    mysqli_stmt_execute($stmt_info);
    $unit_info = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_info));
    mysqli_stmt_close($stmt_info);

    $stmt = mysqli_prepare($conn, 'UPDATE master_barang SET status = "Tersedia", catatan_kondisi = NULL WHERE id = ? AND status = "Rusak"');
    mysqli_stmt_bind_param($stmt, 'i', $unit_id);
    mysqli_stmt_execute($stmt);
    $affected = mysqli_stmt_affected_rows($stmt);
    mysqli_stmt_close($stmt);

    if ($affected > 0 && $unit_info) {
        log_activity(
            $conn,
            'Master Barang',
            'PERBAIKAN',
            "Menandai unit [{$unit_info['kode_aset']}] {$unit_info['nama_barang']} selesai perbaikan (Status: Rusak -> Tersedia).",
            $unit_info['kode_aset'],
            ['id' => $unit_id, 'catatan_kondisi_sebelumnya' => $unit_info['catatan_kondisi']]
        );
    }
    set_flash('success', 'Status unit diubah menjadi Tersedia dan siap dipinjam kembali.');

    $qs = build_barang_query();
    header('Location: barang.php' . ($qs !== '' ? '?' . $qs : ''));
    exit;
}

// Handle Delete
if (isset($_GET['delete'])) {
    $del_id = (int)$_GET['delete'];
    try {
        $stmt_old = mysqli_prepare($conn, 'SELECT kode_aset, nama_barang, merk_tipe, status FROM master_barang WHERE id = ?');
        mysqli_stmt_bind_param($stmt_old, 'i', $del_id);
        mysqli_stmt_execute($stmt_old);
        $old_brg = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_old));
        mysqli_stmt_close($stmt_old);

        $stmt = mysqli_prepare($conn, 'DELETE FROM master_barang WHERE id = ? AND status != "Dipinjam"');
        mysqli_stmt_bind_param($stmt, 'i', $del_id);
        mysqli_stmt_execute($stmt);
        $affected = mysqli_stmt_affected_rows($stmt);
        mysqli_stmt_close($stmt);
        if ($affected > 0) {
            if ($old_brg) {
                log_activity(
                    $conn,
                    'Master Barang',
                    'HAPUS',
                    "Menghapus unit barang [{$old_brg['kode_aset']}] {$old_brg['nama_barang']}.",
                    $old_brg['kode_aset'],
                    ['id' => $del_id, 'data' => $old_brg]
                );
            }
            set_flash('success', 'Unit barang berhasil dihapus.');
        } else {
            set_flash('warning', 'Barang yang sedang dipinjam tidak dapat dihapus.');
        }
    } catch (mysqli_sql_exception $e) {
        set_flash('danger', 'Barang tidak dapat dihapus karena memiliki riwayat transaksi.');
    }

    $qs = build_barang_query();
    header('Location: barang.php' . ($qs !== '' ? '?' . $qs : ''));
    exit;
}

// Ambil Data Kategori & Peta Kode Aset Berikutnya per Kategori
$kategori_list = [];
$next_kode_map = [];
$q_kat = mysqli_query($conn, 'SELECT * FROM master_kategori ORDER BY jenis_kelompok ASC, nama_kategori ASC');
while ($kat = mysqli_fetch_assoc($q_kat)) {
    $kategori_list[] = $kat;
    $next_kode_map[(int)$kat['id']] = generate_kode_aset($conn, (int)$kat['id']);
}

// Parameter Edit via URL (opsional fallback jika dibuka langsung dengan ?edit=ID)
$edit_data = null;
if (isset($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    $stmt = mysqli_prepare($conn, 'SELECT * FROM master_barang WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $edit_id);
    mysqli_stmt_execute($stmt);
    $edit_data = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
}

// Statistik Ringkas Master Barang
$stat_barang = mysqli_fetch_assoc(mysqli_query($conn, "
    SELECT
        COUNT(*) AS total_unit,
        COALESCE(SUM(CASE WHEN status = 'Tersedia' THEN 1 ELSE 0 END), 0) AS tersedia,
        COALESCE(SUM(CASE WHEN status = 'Dipinjam' THEN 1 ELSE 0 END), 0) AS dipinjam,
        COALESCE(SUM(CASE WHEN status = 'Rusak' THEN 1 ELSE 0 END), 0) AS rusak
    FROM master_barang
"));

// Parameter Filter, Sortir & Pagination
$q_search    = trim($_GET['q'] ?? '');
$filter_kat  = (int)($_GET['kategori_id'] ?? 0);
$filter_stat = $_GET['status'] ?? '';
$allowed_status = ['Tersedia', 'Dipinjam', 'Rusak'];
if (!in_array($filter_stat, $allowed_status, true)) {
    $filter_stat = '';
}

$sort_options = [
    'terbaru'         => ['label' => 'Inputan Terakhir (Terbaru)', 'sql' => 'b.id DESC'],
    'terlama'         => ['label' => 'Inputan Pertama (Terlama)', 'sql' => 'b.id ASC'],
    'kategori_asc'    => ['label' => 'Kategori & Kode (Terkecil ke Terbesar)', 'sql' => 'k.nama_kategori ASC, b.kode_aset ASC'],
    'kategori_desc'   => ['label' => 'Kategori & Kode (Terbesar ke Terkecil)', 'sql' => 'k.nama_kategori DESC, b.kode_aset DESC'],
    'kode_asc'        => ['label' => 'Kode Aset (Terkecil ke Terbesar)', 'sql' => 'b.kode_aset ASC'],
    'kode_desc'       => ['label' => 'Kode Aset (Terbesar ke Terkecil)', 'sql' => 'b.kode_aset DESC'],
    'status_tersedia' => ['label' => 'Status (Tersedia Dulu)', 'sql' => "FIELD(b.status, 'Tersedia', 'Dipinjam', 'Rusak'), b.kode_aset ASC"],
    'status_dipinjam' => ['label' => 'Status (Dipinjam Dulu)', 'sql' => "FIELD(b.status, 'Dipinjam', 'Tersedia', 'Rusak'), b.kode_aset ASC"],
];
$sort = $_GET['sort'] ?? 'terbaru';
if (!isset($sort_options[$sort])) {
    $sort = 'terbaru';
}
$order_sql = $sort_options[$sort]['sql'];

$where  = [];
$params = [];
$types  = '';

if ($q_search !== '') {
    $where[] = '(b.kode_aset LIKE ? OR b.nama_barang LIKE ? OR b.merk_tipe LIKE ? OR b.serial_number LIKE ? OR b.spesifikasi LIKE ? OR k.nama_kategori LIKE ?)';
    $like = '%' . $q_search . '%';
    for ($i = 0; $i < 6; $i++) {
        $params[] = $like;
        $types .= 's';
    }
}

if ($filter_kat > 0) {
    $where[]  = 'b.kategori_id = ?';
    $params[] = $filter_kat;
    $types   .= 'i';
}

if ($filter_stat !== '') {
    $where[]  = 'b.status = ?';
    $params[] = $filter_stat;
    $types   .= 's';
}

$where_sql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

// Hitung Total Data Terfilter untuk Pagination
$sql_count = "
    SELECT COUNT(*) AS total
    FROM master_barang b
    JOIN master_kategori k ON b.kategori_id = k.id
    $where_sql
";
$stmt_count = mysqli_prepare($conn, $sql_count);
if ($types !== '') {
    mysqli_stmt_bind_param($stmt_count, $types, ...$params);
}
mysqli_stmt_execute($stmt_count);
$total_rows = (int)mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_count))['total'];
mysqli_stmt_close($stmt_count);

$per_page    = 10;
$total_pages = max(1, (int)ceil($total_rows / $per_page));
$page        = max(1, min((int)($_GET['page'] ?? 1), $total_pages));
$offset      = ($page - 1) * $per_page;

// Ambil Data Barang Halaman Aktif
$sql_data = "
    SELECT b.*, k.kode_kategori, k.nama_kategori, k.jenis_kelompok
    FROM master_barang b
    JOIN master_kategori k ON b.kategori_id = k.id
    $where_sql
    ORDER BY $order_sql
    LIMIT ? OFFSET ?
";
$stmt_data = mysqli_prepare($conn, $sql_data);
$data_types  = $types . 'ii';
$data_params = array_merge($params, [$per_page, $offset]);
mysqli_stmt_bind_param($stmt_data, $data_types, ...$data_params);
mysqli_stmt_execute($stmt_data);
$res_barang = mysqli_stmt_get_result($stmt_data);

$barang_rows = [];
while ($r = mysqli_fetch_assoc($res_barang)) {
    $barang_rows[] = $r;
}
mysqli_stmt_close($stmt_data);

$current_query = build_barang_query(['page' => $page]);
$is_filtered   = ($q_search !== '' || $filter_kat > 0 || $filter_stat !== '' || $sort !== 'terbaru');
$start_item    = $total_rows > 0 ? ($offset + 1) : 0;
$end_item      = min($offset + $per_page, $total_rows);

require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
    <div>
        <h4 class="fw-bold mb-0"><i class="bi bi-laptop me-2 text-primary"></i>Master Data Barang</h4>
        <small class="text-muted">Kelola unit perangkat elektronik IT &amp; peripheral PT. Berkat Ganda Sentosa</small>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-outline-secondary fw-semibold" id="btnCetakLabelBarang">
            <i class="bi bi-qr-code me-1"></i> <span id="lblCetakBarang">Cetak Label (Semua Terfilter)</span>
        </button>
        <button type="button" class="btn btn-primary fw-semibold" id="btnTambahBarang">
            <i class="bi bi-plus-lg me-1"></i> Tambah Unit Barang
        </button>
    </div>
</div>

<!-- Ringkasan Status Unit -->
<div class="row g-2 mb-3">
    <div class="col-6 col-md-3">
        <div class="card shadow-sm border-start border-4 border-primary">
            <div class="card-body py-2 px-3 d-flex justify-content-between align-items-center">
                <span class="small text-muted fw-semibold">Total Unit</span>
                <span class="fs-5 fw-bold text-dark"><?= (int)$stat_barang['total_unit'] ?></span>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm border-start border-4 border-success">
            <div class="card-body py-2 px-3 d-flex justify-content-between align-items-center">
                <span class="small text-muted fw-semibold">Tersedia</span>
                <span class="fs-5 fw-bold text-success"><?= (int)$stat_barang['tersedia'] ?></span>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm border-start border-4 border-secondary">
            <div class="card-body py-2 px-3 d-flex justify-content-between align-items-center">
                <span class="small text-muted fw-semibold">Dipinjam</span>
                <span class="fs-5 fw-bold text-secondary"><?= (int)$stat_barang['dipinjam'] ?></span>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm border-start border-4 border-danger">
            <div class="card-body py-2 px-3 d-flex justify-content-between align-items-center">
                <span class="small text-muted fw-semibold">Rusak</span>
                <span class="fs-5 fw-bold text-danger"><?= (int)$stat_barang['rusak'] ?></span>
            </div>
        </div>
    </div>
</div>

<!-- Tabel Full-Width + Multi-Filter & Sortir -->
<div class="card shadow-sm">
    <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="fw-bold">
            <i class="bi bi-table me-1"></i> Daftar Unit Barang &amp; Peripheral
        </div>
        <span class="badge bg-light text-dark border">
            <?= $total_rows ?> unit ditemukan<?= $is_filtered ? ' (terfilter)' : '' ?>
        </span>
    </div>

    <!-- Bar Filter & Sortir -->
    <div class="bg-light bg-opacity-75 border-bottom p-3">
        <form method="GET" action="barang.php" id="formFilterBarang" class="row g-2 align-items-end">
            <div class="col-md-6 col-lg-3">
                <label class="form-label small fw-semibold mb-1">Cari Barang</label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                    <input type="text" name="q" class="form-control" placeholder="Kode aset, nama, SN, merk..." value="<?= esc($q_search) ?>">
                </div>
            </div>
            <div class="col-sm-6 col-md-6 col-lg-3">
                <label class="form-label small fw-semibold mb-1">Filter Kategori</label>
                <select name="kategori_id" class="form-select form-select-sm auto-submit-filter">
                    <option value="0">Semua Kategori</option>
                    <?php foreach ($kategori_list as $kat): ?>
                        <option value="<?= (int)$kat['id'] ?>" <?= $filter_kat === (int)$kat['id'] ? 'selected' : '' ?>>
                            [<?= esc($kat['kode_kategori']) ?>] <?= esc($kat['nama_kategori']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-6 col-md-4 col-lg-2">
                <label class="form-label small fw-semibold mb-1">Filter Status</label>
                <select name="status" class="form-select form-select-sm auto-submit-filter">
                    <option value="">Semua Status</option>
                    <option value="Tersedia" <?= $filter_stat === 'Tersedia' ? 'selected' : '' ?>>Tersedia</option>
                    <option value="Dipinjam" <?= $filter_stat === 'Dipinjam' ? 'selected' : '' ?>>Dipinjam</option>
                    <option value="Rusak" <?= $filter_stat === 'Rusak' ? 'selected' : '' ?>>Rusak</option>
                </select>
            </div>
            <div class="col-sm-8 col-md-5 col-lg-3">
                <label class="form-label small fw-semibold mb-1">Urutkan</label>
                <select name="sort" class="form-select form-select-sm auto-submit-filter">
                    <?php foreach ($sort_options as $key => $opt): ?>
                        <option value="<?= esc($key) ?>" <?= $sort === $key ? 'selected' : '' ?>>
                            <?= esc($opt['label']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-4 col-md-3 col-lg-1 d-flex gap-1">
                <button type="submit" class="btn btn-primary btn-sm flex-fill" title="Terapkan Filter">
                    <i class="bi bi-funnel"></i>
                </button>
                <?php if ($is_filtered): ?>
                    <a href="barang.php" class="btn btn-outline-secondary btn-sm" title="Reset Filter">
                        <i class="bi bi-arrow-counterclockwise"></i>
                    </a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" id="tblBarang">
            <thead>
                <tr>
                    <th style="width: 38px;" class="text-center">
                        <input type="checkbox" class="form-check-input" id="chkAllBarang" title="Pilih semua di halaman ini">
                    </th>
                    <th style="width: 48px;" class="text-center">No</th>
                    <th style="width: 175px;">Kode Aset</th>
                    <th>Barang &amp; Merk/Tipe</th>
                    <th style="width: 210px;">Kategori</th>
                    <th style="width: 140px;">Status</th>
                    <th style="width: 165px;" class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($barang_rows)): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted py-5">
                            <i class="bi bi-inbox fs-3 d-block mb-2"></i>
                            Tidak ada data barang yang sesuai dengan filter saat ini.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($barang_rows as $idx => $row): ?>
                        <?php $is_dipinjam = ($row['status'] === 'Dipinjam'); ?>
                        <tr>
                            <td class="text-center">
                                <input type="checkbox" class="form-check-input chk-barang-label" value="<?= (int)$row['id'] ?>">
                            </td>
                            <td class="text-center text-muted small"><?= $offset + $idx + 1 ?></td>
                            <td>
                                <span class="fw-bold <?= $is_dipinjam ? 'text-secondary' : 'text-primary' ?>">
                                    <?= esc($row['kode_aset']) ?>
                                </span>
                                <?php if (!empty($row['serial_number'])): ?>
                                    <div class="small text-muted">SN: <?= esc($row['serial_number']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="fw-semibold"><?= esc($row['nama_barang']) ?></div>
                                <div class="small text-dark"><?= esc($row['merk_tipe']) ?></div>
                                <?php if (!empty($row['spesifikasi'])): ?>
                                    <small class="text-muted d-block"><?= esc($row['spesifikasi']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="small fw-semibold"><?= esc($row['nama_kategori']) ?></div>
                                <?php if ($row['jenis_kelompok'] === 'Unit Utama'): ?>
                                    <span class="badge badge-kelompok-utama">Unit Utama</span>
                                <?php else: ?>
                                    <span class="badge badge-kelompok-peripheral">Peripheral</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($row['status'] === 'Tersedia'): ?>
                                    <span class="badge bg-success">Tersedia</span>
                                <?php elseif ($is_dipinjam): ?>
                                    <span class="badge bg-secondary">Dipinjam</span>
                                <?php else: ?>
                                    <span class="badge bg-danger">Rusak</span>
                                    <?php if (!empty($row['catatan_kondisi'])): ?>
                                        <small class="d-block text-danger mt-1"><?= esc($row['catatan_kondisi']) ?></small>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <?php if ($row['status'] === 'Rusak'): ?>
                                    <a href="barang.php?<?= esc(build_barang_query(['set_tersedia' => (int)$row['id'], 'page' => $page])) ?>"
                                       class="btn btn-sm btn-success"
                                       title="Tandai Sudah Diperbaiki"
                                       onclick="return confirm('Tandai unit ini sudah diperbaiki dan siap dipinjam?')">
                                        <i class="bi bi-wrench-adjustable"></i>
                                    </a>
                                <?php endif; ?>
                                <a href="cetak_label.php?type=barang&ids=<?= (int)$row['id'] ?>"
                                   target="_blank"
                                   class="btn btn-sm btn-outline-secondary"
                                   title="Cetak Label Barcode/QR">
                                    <i class="bi bi-qr-code"></i>
                                </a>
                                <button type="button"
                                        class="btn btn-sm btn-outline-primary btn-edit-barang"
                                        title="Edit Data Barang"
                                        data-id="<?= (int)$row['id'] ?>"
                                        data-kode="<?= esc($row['kode_aset']) ?>"
                                        data-kategori="<?= (int)$row['kategori_id'] ?>"
                                        data-nama="<?= esc($row['nama_barang']) ?>"
                                        data-merk="<?= esc($row['merk_tipe']) ?>"
                                        data-sn="<?= esc($row['serial_number']) ?>"
                                        data-spek="<?= esc($row['spesifikasi']) ?>">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <?php if (!$is_dipinjam): ?>
                                    <a href="barang.php?<?= esc(build_barang_query(['delete' => (int)$row['id'], 'page' => $page])) ?>"
                                       class="btn btn-sm btn-outline-danger"
                                       title="Hapus Unit Barang"
                                       onclick="return confirm('Hapus unit barang <?= esc($row['kode_aset']) ?>?')">
                                        <i class="bi bi-trash"></i>
                                    </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Footer Pagination -->
    <div class="card-footer bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="small text-muted">
            <?php if ($total_rows > 0): ?>
                Menampilkan <strong><?= $start_item ?>&ndash;<?= $end_item ?></strong> dari <strong><?= $total_rows ?></strong> data
                (Halaman <?= $page ?> dari <?= $total_pages ?>)
            <?php else: ?>
                Menampilkan 0 data
            <?php endif; ?>
        </div>

        <?php if ($total_pages > 1): ?>
            <nav aria-label="Pagination Master Data Barang">
                <ul class="pagination pagination-sm mb-0">
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="barang.php?<?= esc(build_barang_query(['page' => max(1, $page - 1)])) ?>" aria-label="Sebelumnya">
                            &laquo;
                        </a>
                    </li>
                    <?php
                    $window = 2;
                    $start_p = max(1, $page - $window);
                    $end_p   = min($total_pages, $page + $window);

                    if ($start_p > 1):
                    ?>
                        <li class="page-item">
                            <a class="page-link" href="barang.php?<?= esc(build_barang_query(['page' => 1])) ?>">1</a>
                        </li>
                        <?php if ($start_p > 2): ?>
                            <li class="page-item disabled"><span class="page-link">...</span></li>
                        <?php endif; ?>
                    <?php endif; ?>

                    <?php for ($p = $start_p; $p <= $end_p; $p++): ?>
                        <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                            <a class="page-link" href="barang.php?<?= esc(build_barang_query(['page' => $p])) ?>"><?= $p ?></a>
                        </li>
                    <?php endfor; ?>

                    <?php if ($end_p < $total_pages): ?>
                        <?php if ($end_p < $total_pages - 1): ?>
                            <li class="page-item disabled"><span class="page-link">...</span></li>
                        <?php endif; ?>
                        <li class="page-item">
                            <a class="page-link" href="barang.php?<?= esc(build_barang_query(['page' => $total_pages])) ?>"><?= $total_pages ?></a>
                        </li>
                    <?php endif; ?>

                    <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                        <a class="page-link" href="barang.php?<?= esc(build_barang_query(['page' => min($total_pages, $page + 1)])) ?>" aria-label="Berikutnya">
                            &raquo;
                        </a>
                    </li>
                </ul>
            </nav>
        <?php endif; ?>
    </div>
</div>

<!-- Modal Tambah / Edit Unit Barang -->
<div class="modal fade" id="modalBarang" tabindex="-1" aria-labelledby="modalBarangLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <form method="POST" action="barang.php" id="formBarang">
                <input type="hidden" name="action" id="barangAction" value="create">
                <input type="hidden" name="id" id="barangId" value="">
                <input type="hidden" name="return_query" value="<?= esc($current_query) ?>">

                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="modalBarangLabel">
                        <i class="bi bi-laptop me-1 text-primary"></i> Registrasi Unit Barang Baru
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Kategori Barang <span class="text-danger">*</span></label>
                            <select name="kategori_id" id="selectKategori" class="form-select" required>
                                <option value="">-- Pilih Kategori --</option>
                                <?php foreach ($kategori_list as $kat): ?>
                                    <option value="<?= (int)$kat['id'] ?>">
                                        [<?= esc($kat['kode_kategori']) ?> - <?= esc($kat['jenis_kelompok']) ?>] <?= esc($kat['nama_kategori']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div id="noteKategoriEdit" class="form-text text-warning-emphasis d-none">
                                <i class="bi bi-info-circle me-1"></i>Kategori tidak dapat diubah. Jika salah kategori, hapus unit lalu input ulang.
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Kode Aset BGS (Otomatis)</label>
                            <input type="text" name="kode_aset" id="inputKodeAset" class="form-control bg-light fw-bold text-uppercase" placeholder="Otomatis saat kategori dipilih" readonly>
                            <div class="form-text">Format otomatis: &lt;KODE KATEGORI&gt;-BGS-&lt;3 DIGIT ID&gt;</div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Nama Barang <span class="text-danger">*</span></label>
                            <input type="text" name="nama_barang" id="inputNamaBarang" class="form-control" placeholder="Misal: Laptop Produksi 03 / Kabel HDMI 3M" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Merk / Tipe <span class="text-danger">*</span></label>
                            <input type="text" name="merk_tipe" id="inputMerkTipe" class="form-control" placeholder="Misal: Lenovo ThinkPad T14 / UGREEN" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Serial Number (SN)</label>
                            <input type="text" name="serial_number" id="inputSerialNumber" class="form-control" placeholder="Opsional untuk kabel/aksesoris">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Spesifikasi Singkat</label>
                            <textarea name="spesifikasi" id="inputSpesifikasi" class="form-control" rows="2" placeholder="CPU, RAM, Storage, Panjang kabel, dll."></textarea>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary fw-semibold" id="btnSubmitBarang">
                        <i class="bi bi-check-lg me-1"></i> Simpan Unit
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
const NEXT_KODE_MAP = <?= json_encode($next_kode_map, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const INITIAL_EDIT_DATA = <?= json_encode($edit_data, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

document.addEventListener('DOMContentLoaded', () => {
    // Auto-submit filter dropdown saat berubah
    const filterForm = document.getElementById('formFilterBarang');
    document.querySelectorAll('.auto-submit-filter').forEach(el => {
        el.addEventListener('change', () => filterForm.submit());
    });

    // Manajemen Modal Tambah / Edit Barang
    const modalEl         = document.getElementById('modalBarang');
    const modal           = new bootstrap.Modal(modalEl);
    const modalLabel      = document.getElementById('modalBarangLabel');
    const inputAction     = document.getElementById('barangAction');
    const inputId         = document.getElementById('barangId');
    const selectKategori  = document.getElementById('selectKategori');
    const inputKodeAset   = document.getElementById('inputKodeAset');
    const inputNama       = document.getElementById('inputNamaBarang');
    const inputMerk       = document.getElementById('inputMerkTipe');
    const inputSN         = document.getElementById('inputSerialNumber');
    const inputSpek       = document.getElementById('inputSpesifikasi');
    const noteKatEdit     = document.getElementById('noteKategoriEdit');
    const btnSubmit       = document.getElementById('btnSubmitBarang');

    const updateKodeOtomatis = () => {
        if (inputAction.value !== 'create') return;
        const katId = selectKategori.value;
        inputKodeAset.value = katId && NEXT_KODE_MAP[katId] ? NEXT_KODE_MAP[katId] : '';
    };

    selectKategori.addEventListener('change', updateKodeOtomatis);

    const openCreateModal = () => {
        inputAction.value       = 'create';
        inputId.value           = '';
        modalLabel.innerHTML    = '<i class="bi bi-laptop me-1 text-primary"></i> Registrasi Unit Barang Baru';
        btnSubmit.innerHTML     = '<i class="bi bi-check-lg me-1"></i> Simpan Unit';
        selectKategori.disabled = false;
        selectKategori.required = true;
        selectKategori.value    = '';
        inputKodeAset.value     = '';
        inputNama.value         = '';
        inputMerk.value         = '';
        inputSN.value           = '';
        inputSpek.value         = '';
        noteKatEdit.classList.add('d-none');
        modal.show();
    };

    const openEditModal = (data) => {
        inputAction.value       = 'update';
        inputId.value           = data.id;
        modalLabel.innerHTML    = '<i class="bi bi-pencil-square me-1 text-primary"></i> Edit Unit Barang';
        btnSubmit.innerHTML     = '<i class="bi bi-check-lg me-1"></i> Update Unit';
        selectKategori.value    = String(data.kategori_id);
        selectKategori.disabled = true;
        selectKategori.required = false;
        inputKodeAset.value     = data.kode_aset || '';
        inputNama.value         = data.nama_barang || '';
        inputMerk.value         = data.merk_tipe || '';
        inputSN.value           = data.serial_number || '';
        inputSpek.value         = data.spesifikasi || '';
        noteKatEdit.classList.remove('d-none');
        modal.show();
    };

    document.getElementById('btnTambahBarang').addEventListener('click', openCreateModal);

    document.querySelectorAll('.btn-edit-barang').forEach(btn => {
        btn.addEventListener('click', () => {
            openEditModal({
                id: btn.dataset.id,
                kode_aset: btn.dataset.kode,
                kategori_id: btn.dataset.kategori,
                nama_barang: btn.dataset.nama,
                merk_tipe: btn.dataset.merk,
                serial_number: btn.dataset.sn,
                spesifikasi: btn.dataset.spek
            });
        });
    });

    if (INITIAL_EDIT_DATA) {
        openEditModal(INITIAL_EDIT_DATA);
    }

    // Seleksi & Cetak Label Barcode/QR Barang
    const chkAllBarang   = document.getElementById('chkAllBarang');
    const rowChecks      = document.querySelectorAll('.chk-barang-label');
    const btnCetakLabel  = document.getElementById('btnCetakLabelBarang');
    const lblCetakBarang = document.getElementById('lblCetakBarang');
    const filterPassQs   = <?= json_encode(http_build_query(array_filter([
        'q'           => $q_search,
        'kategori_id' => $filter_kat > 0 ? $filter_kat : '',
        'status'      => $filter_stat,
    ], static fn($v) => $v !== '')), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

    const updateCetakLabelText = () => {
        const count = document.querySelectorAll('.chk-barang-label:checked').length;
        lblCetakBarang.textContent = count > 0
            ? `Cetak Label (${count} dipilih)`
            : 'Cetak Label (Semua Terfilter)';
    };

    if (chkAllBarang) {
        chkAllBarang.addEventListener('change', () => {
            rowChecks.forEach(c => { c.checked = chkAllBarang.checked; });
            updateCetakLabelText();
        });
    }

    rowChecks.forEach(c => c.addEventListener('change', updateCetakLabelText));

    btnCetakLabel.addEventListener('click', () => {
        const selected = Array.from(document.querySelectorAll('.chk-barang-label:checked')).map(c => c.value);
        let url = 'cetak_label.php?type=barang';
        if (selected.length > 0) {
            url += '&ids=' + encodeURIComponent(selected.join(','));
        } else if (filterPassQs) {
            url += '&' + filterPassQs;
        }
        window.open(url, '_blank');
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
