<?php
require_once __DIR__ . '/includes/auth_check.php';
$page_title = 'Log Aktivitas Sistem';

ensure_activity_logs_table($conn);

function build_log_query(array $overrides = []): string
{
    $base = [
        'q'         => trim((string)($_GET['q'] ?? '')),
        'modul'     => (string)($_GET['modul'] ?? ''),
        'aksi'      => (string)($_GET['aksi'] ?? ''),
        'tgl_awal'  => (string)($_GET['tgl_awal'] ?? ''),
        'tgl_akhir' => (string)($_GET['tgl_akhir'] ?? ''),
        'page'      => (int)($_GET['page'] ?? 1),
    ];

    $merged = array_merge($base, $overrides);
    $params = [];

    foreach (['q', 'modul', 'aksi', 'tgl_awal', 'tgl_akhir'] as $k) {
        if ($merged[$k] !== '') {
            $params[$k] = $merged[$k];
        }
    }
    if ((int)$merged['page'] > 1) {
        $params['page'] = (int)$merged['page'];
    }

    return http_build_query($params);
}

$q_search  = trim($_GET['q'] ?? '');
$modul     = trim($_GET['modul'] ?? '');
$aksi      = trim($_GET['aksi'] ?? '');
$tgl_awal  = trim($_GET['tgl_awal'] ?? '');
$tgl_akhir = trim($_GET['tgl_akhir'] ?? '');

$modul_list = [];
$q_mod = mysqli_query($conn, 'SELECT DISTINCT modul FROM activity_logs ORDER BY modul ASC');
while ($r = mysqli_fetch_assoc($q_mod)) {
    $modul_list[] = $r['modul'];
}

$aksi_list = [];
$q_aks = mysqli_query($conn, 'SELECT DISTINCT aksi FROM activity_logs ORDER BY aksi ASC');
while ($r = mysqli_fetch_assoc($q_aks)) {
    $aksi_list[] = $r['aksi'];
}

$where  = [];
$params = [];
$types  = '';

if ($q_search !== '') {
    $where[] = '(deskripsi LIKE ? OR target_label LIKE ? OR nama_aktor LIKE ? OR username LIKE ? OR ip_address LIKE ?)';
    $like = '%' . $q_search . '%';
    for ($i = 0; $i < 5; $i++) {
        $params[] = $like;
        $types .= 's';
    }
}

if ($modul !== '') {
    $where[]  = 'modul = ?';
    $params[] = $modul;
    $types   .= 's';
}

if ($aksi !== '') {
    $where[]  = 'aksi = ?';
    $params[] = $aksi;
    $types   .= 's';
}

if ($tgl_awal !== '') {
    $where[]  = 'DATE(created_at) >= ?';
    $params[] = $tgl_awal;
    $types   .= 's';
}

if ($tgl_akhir !== '') {
    $where[]  = 'DATE(created_at) <= ?';
    $params[] = $tgl_akhir;
    $types   .= 's';
}

$where_sql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

// Export CSV sesuai filter aktif
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $sql_export = "SELECT * FROM activity_logs $where_sql ORDER BY id DESC";
    $stmt_exp = mysqli_prepare($conn, $sql_export);
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt_exp, $types, ...$params);
    }
    mysqli_stmt_execute($stmt_exp);
    $res_exp = mysqli_stmt_get_result($stmt_exp);

    $export_rows = [];
    while ($r = mysqli_fetch_assoc($res_exp)) {
        $export_rows[] = $r;
    }
    mysqli_stmt_close($stmt_exp);

    log_activity(
        $conn,
        'Log Aktivitas',
        'EXPORT',
        'Mengekspor log aktivitas sistem ke CSV (' . count($export_rows) . ' baris).',
        'Log_Aktivitas.csv',
        ['jumlah_baris' => count($export_rows), 'modul' => $modul, 'aksi' => $aksi]
    );

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Log_Aktivitas_BGS_LendIT_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

    fputcsv($out, ['ID', 'Waktu', 'Nama Aktor', 'Username', 'Modul', 'Aksi', 'Target', 'Deskripsi', 'IP Address', 'Detail JSON'], ';');
    foreach ($export_rows as $r) {
        fputcsv($out, [
            $r['id'],
            date('d/m/Y H:i:s', strtotime($r['created_at'])),
            $r['nama_aktor'],
            $r['username'] ?? '-',
            $r['modul'],
            $r['aksi'],
            $r['target_label'] ?? '-',
            $r['deskripsi'],
            $r['ip_address'] ?? '-',
            $r['detail_json'] ?? '-',
        ], ';');
    }
    fclose($out);
    exit;
}

// Hitung Total Data untuk Pagination
$sql_count = "SELECT COUNT(*) AS total FROM activity_logs $where_sql";
$stmt_count = mysqli_prepare($conn, $sql_count);
if ($types !== '') {
    mysqli_stmt_bind_param($stmt_count, $types, ...$params);
}
mysqli_stmt_execute($stmt_count);
$total_rows = (int)mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_count))['total'];
mysqli_stmt_close($stmt_count);

$per_page    = 15;
$total_pages = max(1, (int)ceil($total_rows / $per_page));
$page        = max(1, min((int)($_GET['page'] ?? 1), $total_pages));
$offset      = ($page - 1) * $per_page;

$sql_data = "SELECT * FROM activity_logs $where_sql ORDER BY id DESC LIMIT ? OFFSET ?";
$stmt_data = mysqli_prepare($conn, $sql_data);
$data_types  = $types . 'ii';
$data_params = array_merge($params, [$per_page, $offset]);
mysqli_stmt_bind_param($stmt_data, $data_types, ...$data_params);
mysqli_stmt_execute($stmt_data);
$res_logs = mysqli_stmt_get_result($stmt_data);

$logs = [];
while ($r = mysqli_fetch_assoc($res_logs)) {
    $logs[] = $r;
}
mysqli_stmt_close($stmt_data);

$is_filtered = ($q_search !== '' || $modul !== '' || $aksi !== '' || $tgl_awal !== '' || $tgl_akhir !== '');
$start_item  = $total_rows > 0 ? ($offset + 1) : 0;
$end_item    = min($offset + $per_page, $total_rows);

function badge_aksi_class(string $aksi): string
{
    return match ($aksi) {
        'LOGIN', 'TAMBAH', 'PINJAM' => 'bg-success',
        'UBAH', 'PERBAIKAN'         => 'bg-primary',
        'KEMBALI'                   => 'bg-info text-dark',
        'HAPUS', 'LOGIN_GAGAL'      => 'bg-danger',
        'LOGOUT', 'EXPORT', 'CETAK' => 'bg-secondary',
        default                     => 'bg-dark',
    };
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
    <div>
        <h4 class="fw-bold mb-0"><i class="bi bi-journal-text me-2 text-primary"></i>Log Aktivitas Sistem</h4>
        <small class="text-muted">Rekam jejak seluruh aktivitas login, perubahan master data, transaksi, dan ekspor laporan</small>
    </div>
    <?php $export_qs = build_log_query(['page' => 1]); ?>
    <a href="log_aktivitas.php?<?= esc($export_qs !== '' ? $export_qs . '&export=csv' : 'export=csv') ?>" class="btn btn-success btn-sm fw-semibold">
        <i class="bi bi-file-earmark-excel me-1"></i> Export CSV
    </a>
</div>

<div class="card shadow-sm">
    <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="fw-bold"><i class="bi bi-clock-history me-1"></i> Riwayat Aktivitas</span>
        <span class="badge bg-light text-dark border">
            <?= $total_rows ?> aktivitas tercatat<?= $is_filtered ? ' (terfilter)' : '' ?>
        </span>
    </div>

    <div class="bg-light bg-opacity-75 border-bottom p-3">
        <form method="GET" action="log_aktivitas.php" id="formFilterLog" class="row g-2 align-items-end">
            <div class="col-md-6 col-lg-3">
                <label class="form-label small fw-semibold mb-1">Cari Aktivitas</label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                    <input type="text" name="q" class="form-control" placeholder="Deskripsi, target, admin, IP..." value="<?= esc($q_search) ?>">
                </div>
            </div>
            <div class="col-sm-6 col-md-3 col-lg-2">
                <label class="form-label small fw-semibold mb-1">Modul</label>
                <select name="modul" class="form-select form-select-sm auto-submit-log">
                    <option value="">Semua Modul</option>
                    <?php foreach ($modul_list as $m): ?>
                        <option value="<?= esc($m) ?>" <?= $modul === $m ? 'selected' : '' ?>><?= esc($m) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-6 col-md-3 col-lg-2">
                <label class="form-label small fw-semibold mb-1">Aksi</label>
                <select name="aksi" class="form-select form-select-sm auto-submit-log">
                    <option value="">Semua Aksi</option>
                    <?php foreach ($aksi_list as $a): ?>
                        <option value="<?= esc($a) ?>" <?= $aksi === $a ? 'selected' : '' ?>><?= esc($a) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-6 col-md-4 col-lg-2">
                <label class="form-label small fw-semibold mb-1">Dari Tanggal</label>
                <input type="date" name="tgl_awal" class="form-control form-control-sm" value="<?= esc($tgl_awal) ?>">
            </div>
            <div class="col-sm-6 col-md-4 col-lg-2">
                <label class="form-label small fw-semibold mb-1">Sampai Tanggal</label>
                <input type="date" name="tgl_akhir" class="form-control form-control-sm" value="<?= esc($tgl_akhir) ?>">
            </div>
            <div class="col-md-4 col-lg-1 d-flex gap-1">
                <button type="submit" class="btn btn-primary btn-sm flex-fill" title="Terapkan Filter">
                    <i class="bi bi-funnel"></i>
                </button>
                <?php if ($is_filtered): ?>
                    <a href="log_aktivitas.php" class="btn btn-outline-secondary btn-sm" title="Reset Filter">
                        <i class="bi bi-arrow-counterclockwise"></i>
                    </a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th style="width: 155px;">Waktu</th>
                    <th style="width: 185px;">Aktor &amp; IP</th>
                    <th style="width: 145px;">Modul</th>
                    <th style="width: 120px;">Aksi</th>
                    <th style="width: 155px;">Target</th>
                    <th>Deskripsi</th>
                    <th style="width: 85px;" class="text-end">Detail</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted py-5">
                            <i class="bi bi-journal-x fs-3 d-block mb-2"></i>
                            Belum ada log aktivitas yang tercatat<?= $is_filtered ? ' sesuai filter' : '' ?>.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $row): ?>
                        <?php
                        $has_detail = !empty($row['detail_json']) || !empty($row['user_agent']);
                        ?>
                        <tr>
                            <td class="small text-nowrap">
                                <div class="fw-semibold"><?= date('d/m/Y', strtotime($row['created_at'])) ?></div>
                                <small class="text-muted"><?= date('H:i:s', strtotime($row['created_at'])) ?></small>
                            </td>
                            <td>
                                <div class="fw-semibold small"><?= esc($row['nama_aktor']) ?></div>
                                <small class="text-muted d-block">
                                    <?= $row['username'] ? '@' . esc($row['username']) : '-' ?>
                                    <?= $row['ip_address'] ? ' &bull; ' . esc($row['ip_address']) : '' ?>
                                </small>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border"><?= esc($row['modul']) ?></span>
                            </td>
                            <td>
                                <span class="badge <?= badge_aksi_class($row['aksi']) ?>"><?= esc($row['aksi']) ?></span>
                            </td>
                            <td class="small fw-semibold text-primary">
                                <?= $row['target_label'] ? esc($row['target_label']) : '<span class="text-muted fw-normal">-</span>' ?>
                            </td>
                            <td class="small"><?= esc($row['deskripsi']) ?></td>
                            <td class="text-end">
                                <?php if ($has_detail): ?>
                                    <button type="button"
                                            class="btn btn-sm btn-outline-secondary btn-log-detail"
                                            data-waktu="<?= esc(date('d/m/Y H:i:s', strtotime($row['created_at']))) ?>"
                                            data-aktor="<?= esc($row['nama_aktor'] . ($row['username'] ? ' (@' . $row['username'] . ')' : '')) ?>"
                                            data-modul="<?= esc($row['modul']) ?>"
                                            data-aksi="<?= esc($row['aksi']) ?>"
                                            data-target="<?= esc($row['target_label'] ?? '-') ?>"
                                            data-deskripsi="<?= esc($row['deskripsi']) ?>"
                                            data-ip="<?= esc($row['ip_address'] ?? '-') ?>"
                                            data-ua="<?= esc($row['user_agent'] ?? '-') ?>"
                                            data-json="<?= esc($row['detail_json'] ?? '') ?>">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                <?php else: ?>
                                    <span class="text-muted small">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="card-footer bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="small text-muted">
            <?php if ($total_rows > 0): ?>
                Menampilkan <strong><?= $start_item ?>&ndash;<?= $end_item ?></strong> dari <strong><?= $total_rows ?></strong> log
                (Halaman <?= $page ?> dari <?= $total_pages ?>)
            <?php else: ?>
                Menampilkan 0 log
            <?php endif; ?>
        </div>

        <?php if ($total_pages > 1): ?>
            <nav aria-label="Pagination Log Aktivitas">
                <ul class="pagination pagination-sm mb-0">
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="log_aktivitas.php?<?= esc(build_log_query(['page' => max(1, $page - 1)])) ?>">&laquo;</a>
                    </li>
                    <?php
                    $window  = 2;
                    $start_p = max(1, $page - $window);
                    $end_p   = min($total_pages, $page + $window);

                    if ($start_p > 1):
                    ?>
                        <li class="page-item"><a class="page-link" href="log_aktivitas.php?<?= esc(build_log_query(['page' => 1])) ?>">1</a></li>
                        <?php if ($start_p > 2): ?>
                            <li class="page-item disabled"><span class="page-link">...</span></li>
                        <?php endif; ?>
                    <?php endif; ?>

                    <?php for ($p = $start_p; $p <= $end_p; $p++): ?>
                        <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                            <a class="page-link" href="log_aktivitas.php?<?= esc(build_log_query(['page' => $p])) ?>"><?= $p ?></a>
                        </li>
                    <?php endfor; ?>

                    <?php if ($end_p < $total_pages): ?>
                        <?php if ($end_p < $total_pages - 1): ?>
                            <li class="page-item disabled"><span class="page-link">...</span></li>
                        <?php endif; ?>
                        <li class="page-item"><a class="page-link" href="log_aktivitas.php?<?= esc(build_log_query(['page' => $total_pages])) ?>"><?= $total_pages ?></a></li>
                    <?php endif; ?>

                    <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                        <a class="page-link" href="log_aktivitas.php?<?= esc(build_log_query(['page' => min($total_pages, $page + 1)])) ?>">&raquo;</a>
                    </li>
                </ul>
            </nav>
        <?php endif; ?>
    </div>
</div>

<!-- Modal Detail Log -->
<div class="modal fade" id="modalDetailLog" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-journal-code me-1 text-primary"></i> Detail Log Aktivitas</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2 small mb-3 bg-light p-3 rounded border">
                    <div class="col-md-6"><strong>Waktu:</strong> <span id="logDetWaktu">-</span></div>
                    <div class="col-md-6"><strong>Aktor:</strong> <span id="logDetAktor">-</span></div>
                    <div class="col-md-6"><strong>Modul / Aksi:</strong> <span id="logDetModulAksi">-</span></div>
                    <div class="col-md-6"><strong>Target:</strong> <span id="logDetTarget">-</span></div>
                    <div class="col-md-6"><strong>IP Address:</strong> <span id="logDetIp">-</span></div>
                    <div class="col-md-6"><strong>User Agent:</strong> <span id="logDetUa" class="text-break">-</span></div>
                    <div class="col-12 mt-2"><strong>Deskripsi:</strong> <div id="logDetDeskripsi" class="mt-1">-</div></div>
                </div>
                <div>
                    <label class="form-label small fw-semibold">Data Perubahan / Payload Detail</label>
                    <pre id="logDetJson" class="bg-dark text-light p-3 rounded small mb-0" style="max-height: 280px; overflow: auto;"></pre>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const filterForm = document.getElementById('formFilterLog');
    document.querySelectorAll('.auto-submit-log').forEach(el => {
        el.addEventListener('change', () => filterForm.submit());
    });

    const modal = new bootstrap.Modal(document.getElementById('modalDetailLog'));
    document.querySelectorAll('.btn-log-detail').forEach(btn => {
        btn.addEventListener('click', () => {
            document.getElementById('logDetWaktu').textContent     = btn.dataset.waktu;
            document.getElementById('logDetAktor').textContent     = btn.dataset.aktor;
            document.getElementById('logDetModulAksi').textContent = btn.dataset.modul + ' / ' + btn.dataset.aksi;
            document.getElementById('logDetTarget').textContent    = btn.dataset.target;
            document.getElementById('logDetIp').textContent        = btn.dataset.ip;
            document.getElementById('logDetUa').textContent        = btn.dataset.ua;
            document.getElementById('logDetDeskripsi').textContent = btn.dataset.deskripsi;

            const rawJson = btn.dataset.json;
            const jsonEl  = document.getElementById('logDetJson');
            if (rawJson) {
                try {
                    jsonEl.textContent = JSON.stringify(JSON.parse(rawJson), null, 2);
                } catch (e) {
                    jsonEl.textContent = rawJson;
                }
            } else {
                jsonEl.textContent = '(Tidak ada data JSON tambahan)';
            }
            modal.show();
        });
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
