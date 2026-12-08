<?php
require_once __DIR__ . '/includes/auth_check.php';
$page_title = 'Pengembalian Barang';

// Proses Simpan Pengembalian
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $peminjaman_id = (int)($_POST['peminjaman_id'] ?? 0);
    $catatan_umum  = trim($_POST['catatan_umum'] ?? '');
    $detail_ids    = array_map('intval', $_POST['detail_ids'] ?? []);
    $kondisi_arr   = $_POST['kondisi'] ?? [];
    $kerusakan_arr = $_POST['catatan_kerusakan'] ?? [];

    if ($peminjaman_id <= 0 || empty($detail_ids)) {
        set_flash('danger', 'Pilih minimal 1 unit barang yang akan dikembalikan.');
    } else {
        mysqli_begin_transaction($conn);
        try {
            $no_pengembalian = generate_kode_transaksi($conn, 'KMB', 'pengembalian', 'no_pengembalian');
            $tanggal_kembali = date('Y-m-d H:i:s');
            $admin_name      = $_SESSION['nama_admin'];

            $stmt_hdr = mysqli_prepare($conn, '
                INSERT INTO pengembalian (no_pengembalian, peminjaman_id, tanggal_kembali, catatan_umum, diterima_oleh)
                VALUES (?, ?, ?, ?, ?)
            ');
            mysqli_stmt_bind_param($stmt_hdr, 'sisss', $no_pengembalian, $peminjaman_id, $tanggal_kembali, $catatan_umum, $admin_name);
            mysqli_stmt_execute($stmt_hdr);
            $pengembalian_id = mysqli_insert_id($conn);
            mysqli_stmt_close($stmt_hdr);

            $stmt_get_det = mysqli_prepare($conn, '
                SELECT pd.id, pd.barang_id, pd.status_item, b.kode_aset, b.nama_barang
                FROM peminjaman_detail pd
                JOIN master_barang b ON pd.barang_id = b.id
                WHERE pd.id = ? AND pd.peminjaman_id = ?
                FOR UPDATE
            ');
            $stmt_ins_kdt = mysqli_prepare($conn, 'INSERT INTO pengembalian_detail (pengembalian_id, peminjaman_detail_id, barang_id, kondisi_kembali, catatan_kerusakan) VALUES (?, ?, ?, ?, ?)');
            $stmt_upd_pdt = mysqli_prepare($conn, 'UPDATE peminjaman_detail SET status_item = "Dikembalikan" WHERE id = ?');
            $stmt_upd_brg = mysqli_prepare($conn, 'UPDATE master_barang SET status = ?, catatan_kondisi = ? WHERE id = ?');

            $logged_kembali = [];
            foreach ($detail_ids as $pd_id) {
                mysqli_stmt_bind_param($stmt_get_det, 'ii', $pd_id, $peminjaman_id);
                mysqli_stmt_execute($stmt_get_det);
                $det_row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_get_det));

                if (!$det_row || $det_row['status_item'] !== 'Dipinjam') {
                    continue;
                }

                $barang_id = (int)$det_row['barang_id'];
                $kondisi   = ($kondisi_arr[$pd_id] ?? 'Baik') === 'Rusak' ? 'Rusak' : 'Baik';
                $ket_rusak = trim($kerusakan_arr[$pd_id] ?? '');

                mysqli_stmt_bind_param($stmt_ins_kdt, 'iiiss', $pengembalian_id, $pd_id, $barang_id, $kondisi, $ket_rusak);
                mysqli_stmt_execute($stmt_ins_kdt);

                mysqli_stmt_bind_param($stmt_upd_pdt, 'i', $pd_id);
                mysqli_stmt_execute($stmt_upd_pdt);

                $status_baru  = ($kondisi === 'Rusak') ? 'Rusak' : 'Tersedia';
                $catatan_brg  = ($kondisi === 'Rusak') ? ($ket_rusak !== '' ? $ket_rusak : 'Dikembalikan dalam kondisi rusak') : null;
                mysqli_stmt_bind_param($stmt_upd_brg, 'ssi', $status_baru, $catatan_brg, $barang_id);
                mysqli_stmt_execute($stmt_upd_brg);

                $logged_kembali[] = [
                    'barang_id'   => $barang_id,
                    'kode_aset'   => $det_row['kode_aset'],
                    'nama_barang' => $det_row['nama_barang'],
                    'kondisi'     => $kondisi,
                    'catatan'     => $ket_rusak,
                ];
            }

            mysqli_stmt_close($stmt_get_det);
            mysqli_stmt_close($stmt_ins_kdt);
            mysqli_stmt_close($stmt_upd_pdt);
            mysqli_stmt_close($stmt_upd_brg);

            // Cek sisa item pada transaksi peminjaman
            $stmt_sisa = mysqli_prepare($conn, 'SELECT COUNT(*) AS sisa FROM peminjaman_detail WHERE peminjaman_id = ? AND status_item = "Dipinjam"');
            mysqli_stmt_bind_param($stmt_sisa, 'i', $peminjaman_id);
            mysqli_stmt_execute($stmt_sisa);
            $sisa = (int)mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_sisa))['sisa'];
            mysqli_stmt_close($stmt_sisa);

            $status_trx = ($sisa === 0) ? 'Selesai' : 'Sebagian Kembali';
            $stmt_upd_trx = mysqli_prepare($conn, 'UPDATE peminjaman SET status_transaksi = ? WHERE id = ?');
            mysqli_stmt_bind_param($stmt_upd_trx, 'si', $status_trx, $peminjaman_id);
            mysqli_stmt_execute($stmt_upd_trx);
            mysqli_stmt_close($stmt_upd_trx);

            mysqli_commit($conn);

            $stmt_ref = mysqli_prepare($conn, 'SELECT p.no_transaksi, k.nama_lengkap, k.kode_barcode FROM peminjaman p JOIN master_karyawan k ON p.karyawan_id = k.id WHERE p.id = ?');
            mysqli_stmt_bind_param($stmt_ref, 'i', $peminjaman_id);
            mysqli_stmt_execute($stmt_ref);
            $ref_info = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_ref));
            mysqli_stmt_close($stmt_ref);

            $unit_summary = implode(', ', array_map(static fn($u) => "{$u['kode_aset']} ({$u['kondisi']})", $logged_kembali));
            $ref_no = $ref_info['no_transaksi'] ?? ("ID {$peminjaman_id}");
            log_activity(
                $conn,
                'Pengembalian',
                'KEMBALI',
                "Memproses pengembalian {$no_pengembalian} untuk transaksi {$ref_no} (Status: {$status_trx}). Unit: [{$unit_summary}].",
                $no_pengembalian,
                [
                    'pengembalian_id'  => $pengembalian_id,
                    'no_pengembalian'  => $no_pengembalian,
                    'no_transaksi'     => $ref_no,
                    'status_transaksi' => $status_trx,
                    'peminjam'         => $ref_info,
                    'unit'             => $logged_kembali,
                ]
            );

            set_flash('success', "Pengembalian $no_pengembalian berhasil diproses.");
            header('Location: pengembalian.php?kembali_id=' . $pengembalian_id);
            exit;
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            set_flash('danger', 'Gagal memproses pengembalian: ' . $e->getMessage());
        }
    }
}

$selected_peminjaman_id = (int)($_GET['peminjaman_id'] ?? 0);
$kembali_id             = (int)($_GET['kembali_id'] ?? 0);

// Scan cepat via kode aset yang sedang dipinjam
if (isset($_GET['scan_aset']) && trim($_GET['scan_aset']) !== '') {
    $kode_scan = strtoupper(trim($_GET['scan_aset']));
    $stmt_scan = mysqli_prepare($conn, '
        SELECT pd.peminjaman_id
        FROM peminjaman_detail pd
        JOIN master_barang b ON pd.barang_id = b.id
        WHERE b.kode_aset = ? AND pd.status_item = "Dipinjam"
        LIMIT 1
    ');
    mysqli_stmt_bind_param($stmt_scan, 's', $kode_scan);
    mysqli_stmt_execute($stmt_scan);
    $res_scan = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_scan));
    mysqli_stmt_close($stmt_scan);

    if ($res_scan) {
        $selected_peminjaman_id = (int)$res_scan['peminjaman_id'];
    } else {
        set_flash('warning', "Kode aset $kode_scan tidak ditemukan dalam status sedang dipinjam.");
    }
}

// Daftar peminjaman yang masih aktif
$q_aktif = mysqli_query($conn, "
    SELECT p.id, p.no_transaksi, p.jenis_pinjam, k.nama_lengkap, k.departemen_line
    FROM peminjaman p
    JOIN master_karyawan k ON p.karyawan_id = k.id
    WHERE p.status_transaksi != 'Selesai'
    ORDER BY p.tanggal_pinjam DESC
");

// Detail transaksi terpilih
$trx_detail = null;
$items_dipinjam = [];
if ($selected_peminjaman_id > 0) {
    $stmt_t = mysqli_prepare($conn, '
        SELECT p.*, k.kode_barcode, k.nama_lengkap, k.departemen_line, k.jabatan
        FROM peminjaman p
        JOIN master_karyawan k ON p.karyawan_id = k.id
        WHERE p.id = ?
    ');
    mysqli_stmt_bind_param($stmt_t, 'i', $selected_peminjaman_id);
    mysqli_stmt_execute($stmt_t);
    $trx_detail = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_t));
    mysqli_stmt_close($stmt_t);

    if ($trx_detail) {
        $stmt_i = mysqli_prepare($conn, '
            SELECT pd.id AS pd_id, b.kode_aset, b.nama_barang, b.merk_tipe, kat.jenis_kelompok
            FROM peminjaman_detail pd
            JOIN master_barang b ON pd.barang_id = b.id
            JOIN master_kategori kat ON b.kategori_id = kat.id
            WHERE pd.peminjaman_id = ? AND pd.status_item = "Dipinjam"
        ');
        mysqli_stmt_bind_param($stmt_i, 'i', $selected_peminjaman_id);
        mysqli_stmt_execute($stmt_i);
        $res_i = mysqli_stmt_get_result($stmt_i);
        while ($r = mysqli_fetch_assoc($res_i)) {
            $items_dipinjam[] = $r;
        }
        mysqli_stmt_close($stmt_i);
    }
}

// Riwayat Pengembalian Terbaru
$q_riwayat_kembali = mysqli_query($conn, "
    SELECT pg.*, p.no_transaksi, k.nama_lengkap, k.departemen_line,
           (SELECT GROUP_CONCAT(CONCAT(b.kode_aset, ' [', kd.kondisi_kembali, ']') SEPARATOR ', ')
            FROM pengembalian_detail kd
            JOIN master_barang b ON kd.barang_id = b.id
            WHERE kd.pengembalian_id = pg.id) AS unit_kembali
    FROM pengembalian pg
    JOIN peminjaman p ON pg.peminjaman_id = p.id
    JOIN master_karyawan k ON p.karyawan_id = k.id
    ORDER BY pg.id DESC
    LIMIT 20
");

require_once __DIR__ . '/includes/header.php';
?>

<?php if ($kembali_id > 0): ?>
    <div class="alert alert-success d-flex justify-content-between align-items-center shadow-sm">
        <span><i class="bi bi-printer me-1"></i> Pengembalian selesai dicatat. Cetak bukti serah terima kembali (opsional)?</span>
        <a href="cetak_bukti.php?type=kembali&id=<?= $kembali_id ?>" target="_blank" class="btn btn-sm btn-success">
            <i class="bi bi-printer me-1"></i> Cetak Bukti Pengembalian
        </a>
    </div>
<?php endif; ?>

<div class="row g-4 mb-4">
    <!-- Pilih Transaksi / Scan Barcode -->
    <div class="col-lg-5">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white fw-bold"><i class="bi bi-search me-1"></i> 1. Cari Transaksi Peminjaman</div>
            <div class="card-body">
                <form method="GET" class="mb-3">
                    <label class="form-label small fw-semibold">Scan Barcode Unit Barang yang Dikembalikan</label>
                    <div class="input-group">
                        <input type="text" name="scan_aset" class="form-control text-uppercase" placeholder="Scan Kode Aset (misal: LTP-BGS-001)">
                        <button type="submit" class="btn btn-outline-primary">Cari</button>
                    </div>
                </form>

                <div class="text-center text-muted small my-2">&mdash; ATAU PILIH DARI DAFTAR AKTIF &mdash;</div>

                <form method="GET">
                    <label class="form-label small fw-semibold">Transaksi Aktif</label>
                    <select name="peminjaman_id" class="form-select" onchange="this.form.submit()">
                        <option value="">-- Pilih No. Transaksi / Peminjam --</option>
                        <?php while ($act = mysqli_fetch_assoc($q_aktif)): ?>
                            <option value="<?= (int)$act['id'] ?>" <?= $selected_peminjaman_id == $act['id'] ? 'selected' : '' ?>>
                                <?= esc($act['no_transaksi'] . ' - ' . $act['nama_lengkap'] . ' (' . $act['departemen_line'] . ')') ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </form>
            </div>
        </div>
    </div>

    <!-- Form Cek Kondisi & ACC Pengembalian -->
    <div class="col-lg-7">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white fw-bold"><i class="bi bi-clipboard-check me-1 text-success"></i> 2. Pemeriksaan Kondisi & ACC Pengembalian</div>
            <div class="card-body">
                <?php if (!$trx_detail): ?>
                    <div class="text-center text-muted py-5">
                        <i class="bi bi-arrow-left-circle fs-3 d-block mb-2"></i>
                        Pilih transaksi peminjaman atau scan barcode unit di sebelah kiri untuk memproses pengembalian.
                    </div>
                <?php elseif (empty($items_dipinjam)): ?>
                    <div class="alert alert-success mb-0">Seluruh barang pada transaksi <strong><?= esc($trx_detail['no_transaksi']) ?></strong> sudah dikembalikan.</div>
                <?php else: ?>
                    <div class="bg-light p-3 rounded mb-3 border small">
                        <div class="row">
                            <div class="col-sm-6">
                                <div><strong>No. Transaksi:</strong> <?= esc($trx_detail['no_transaksi']) ?></div>
                                <div><strong>Peminjam:</strong> <?= esc($trx_detail['nama_lengkap']) ?> (<?= esc($trx_detail['departemen_line']) ?>)</div>
                            </div>
                            <div class="col-sm-6">
                                <div><strong>Jenis Pinjam:</strong> <?= esc($trx_detail['jenis_pinjam']) ?></div>
                                <div><strong>Tgl Pinjam:</strong> <?= format_tgl($trx_detail['tanggal_pinjam']) ?></div>
                            </div>
                        </div>
                    </div>

                    <form method="POST">
                        <input type="hidden" name="peminjaman_id" value="<?= (int)$trx_detail['id'] ?>">

                        <div class="table-responsive border rounded mb-3">
                            <table class="table table-sm align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th style="width: 36px;">Pilih</th>
                                        <th>Unit Barang</th>
                                        <th style="width: 140px;">Kondisi Fisik</th>
                                        <th>Catatan Kondisi / Kerusakan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($items_dipinjam as $item): ?>
                                        <tr>
                                            <td class="text-center">
                                                <input type="checkbox" class="form-check-input" name="detail_ids[]" value="<?= (int)$item['pd_id'] ?>" checked>
                                            </td>
                                            <td>
                                                <div class="fw-bold text-primary"><?= esc($item['kode_aset']) ?></div>
                                                <div class="small fw-semibold"><?= esc($item['nama_barang']) ?></div>
                                                <small class="text-muted"><?= esc($item['merk_tipe']) ?></small>
                                            </td>
                                            <td>
                                                <select name="kondisi[<?= (int)$item['pd_id'] ?>]" class="form-select form-select-sm">
                                                    <option value="Baik">Baik (Normal)</option>
                                                    <option value="Rusak">Rusak</option>
                                                </select>
                                            </td>
                                            <td>
                                                <input type="text" name="catatan_kerusakan[<?= (int)$item['pd_id'] ?>]" class="form-control form-control-sm" placeholder="Isi jika rusak / catatan fisik">
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Catatan Umum Pengembalian</label>
                            <input type="text" name="catatan_umum" class="form-control form-control-sm" placeholder="Opsional">
                        </div>

                        <button type="submit" class="btn btn-success fw-semibold">
                            <i class="bi bi-check2-circle me-1"></i> ACC Barang Sudah Dikembalikan
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Riwayat Pengembalian -->
<div class="card shadow-sm">
    <div class="card-header bg-white fw-bold">Riwayat Pengembalian Terbaru</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>No. Pengembalian</th>
                    <th>Ref. Peminjaman</th>
                    <th>Peminjam</th>
                    <th>Waktu Kembali</th>
                    <th>Unit & Kondisi</th>
                    <th class="text-end">Cetak</th>
                </tr>
            </thead>
            <tbody>
                <?php if (mysqli_num_rows($q_riwayat_kembali) === 0): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">Belum ada riwayat pengembalian.</td></tr>
                <?php else: ?>
                    <?php while ($rk = mysqli_fetch_assoc($q_riwayat_kembali)): ?>
                        <tr>
                            <td class="fw-bold text-success"><?= esc($rk['no_pengembalian']) ?></td>
                            <td><?= esc($rk['no_transaksi']) ?></td>
                            <td>
                                <div class="fw-semibold"><?= esc($rk['nama_lengkap']) ?></div>
                                <small class="text-muted"><?= esc($rk['departemen_line']) ?></small>
                            </td>
                            <td><?= format_tgl($rk['tanggal_kembali']) ?></td>
                            <td class="small"><?= esc($rk['unit_kembali']) ?></td>
                            <td class="text-end">
                                <a href="cetak_bukti.php?type=kembali&id=<?= (int)$rk['id'] ?>" target="_blank" class="btn btn-sm btn-outline-secondary">
                                    <i class="bi bi-printer"></i>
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
