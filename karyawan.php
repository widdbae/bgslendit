<?php
require_once __DIR__ . '/includes/auth_check.php';
$page_title = 'Master Karyawan';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action          = $_POST['action'] ?? '';
    $id              = (int)($_POST['id'] ?? 0);
    $kode_barcode    = strtoupper(trim($_POST['kode_barcode'] ?? ''));
    $nama_lengkap    = trim($_POST['nama_lengkap'] ?? '');
    $departemen_line = trim($_POST['departemen_line'] ?? '');
    $jabatan         = trim($_POST['jabatan'] ?? '');

    try {
        if ($action === 'create') {
            $stmt = mysqli_prepare($conn, 'INSERT INTO master_karyawan (kode_barcode, nama_lengkap, departemen_line, jabatan) VALUES (?, ?, ?, ?)');
            mysqli_stmt_bind_param($stmt, 'ssss', $kode_barcode, $nama_lengkap, $departemen_line, $jabatan);
            mysqli_stmt_execute($stmt);
            $new_kar_id = mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);
            log_activity(
                $conn,
                'Master Karyawan',
                'TAMBAH',
                "Menambahkan karyawan baru [{$kode_barcode}] {$nama_lengkap} ({$departemen_line}).",
                $kode_barcode,
                ['id' => $new_kar_id, 'kode_barcode' => $kode_barcode, 'nama_lengkap' => $nama_lengkap, 'departemen_line' => $departemen_line, 'jabatan' => $jabatan]
            );
            set_flash('success', 'Data karyawan berhasil ditambahkan.');
        } elseif ($action === 'update' && $id > 0) {
            $stmt_old = mysqli_prepare($conn, 'SELECT kode_barcode, nama_lengkap, departemen_line, jabatan FROM master_karyawan WHERE id = ?');
            mysqli_stmt_bind_param($stmt_old, 'i', $id);
            mysqli_stmt_execute($stmt_old);
            $old_kar = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_old));
            mysqli_stmt_close($stmt_old);

            $stmt = mysqli_prepare($conn, 'UPDATE master_karyawan SET kode_barcode = ?, nama_lengkap = ?, departemen_line = ?, jabatan = ? WHERE id = ?');
            mysqli_stmt_bind_param($stmt, 'ssssi', $kode_barcode, $nama_lengkap, $departemen_line, $jabatan, $id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            log_activity(
                $conn,
                'Master Karyawan',
                'UBAH',
                "Memperbarui data karyawan [{$kode_barcode}] {$nama_lengkap}.",
                $kode_barcode,
                [
                    'id'      => $id,
                    'sebelum' => $old_kar,
                    'sesudah' => ['kode_barcode' => $kode_barcode, 'nama_lengkap' => $nama_lengkap, 'departemen_line' => $departemen_line, 'jabatan' => $jabatan],
                ]
            );
            set_flash('success', 'Data karyawan berhasil diperbarui.');
        }
    } catch (mysqli_sql_exception $e) {
        set_flash('danger', 'Gagal menyimpan karyawan (Kode Barcode harus unik): ' . $e->getMessage());
    }
    header('Location: karyawan.php');
    exit;
}

if (isset($_GET['delete'])) {
    $del_id = (int)$_GET['delete'];
    try {
        $stmt_old = mysqli_prepare($conn, 'SELECT kode_barcode, nama_lengkap, departemen_line, jabatan FROM master_karyawan WHERE id = ?');
        mysqli_stmt_bind_param($stmt_old, 'i', $del_id);
        mysqli_stmt_execute($stmt_old);
        $old_kar = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_old));
        mysqli_stmt_close($stmt_old);

        $stmt = mysqli_prepare($conn, 'DELETE FROM master_karyawan WHERE id = ?');
        mysqli_stmt_bind_param($stmt, 'i', $del_id);
        mysqli_stmt_execute($stmt);
        $affected = mysqli_stmt_affected_rows($stmt);
        mysqli_stmt_close($stmt);
        if ($affected > 0 && $old_kar) {
            log_activity(
                $conn,
                'Master Karyawan',
                'HAPUS',
                "Menghapus data karyawan [{$old_kar['kode_barcode']}] {$old_kar['nama_lengkap']}.",
                $old_kar['kode_barcode'],
                ['id' => $del_id, 'data' => $old_kar]
            );
        }
        set_flash('success', 'Data karyawan berhasil dihapus.');
    } catch (mysqli_sql_exception $e) {
        set_flash('danger', 'Karyawan tidak dapat dihapus karena memiliki riwayat peminjaman.');
    }
    header('Location: karyawan.php');
    exit;
}

$edit_data = null;
if (isset($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    $stmt = mysqli_prepare($conn, 'SELECT * FROM master_karyawan WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $edit_id);
    mysqli_stmt_execute($stmt);
    $edit_data = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
}

$list_karyawan = mysqli_query($conn, 'SELECT * FROM master_karyawan ORDER BY nama_lengkap ASC');

require_once __DIR__ . '/includes/header.php';
?>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold">
                <i class="bi bi-person-badge me-1"></i> <?= $edit_data ? 'Edit Data Karyawan' : 'Tambah Karyawan Peminjam' ?>
            </div>
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="action" value="<?= $edit_data ? 'update' : 'create' ?>">
                    <?php if ($edit_data): ?>
                        <input type="hidden" name="id" value="<?= (int)$edit_data['id'] ?>">
                    <?php endif; ?>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Kode Barcode ID Card <span class="text-danger">*</span></label>
                        <input type="text" name="kode_barcode" class="form-control text-uppercase" placeholder="Scan / Ketik Kode Barcode" value="<?= esc($edit_data['kode_barcode'] ?? '') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Nama Lengkap <span class="text-danger">*</span></label>
                        <input type="text" name="nama_lengkap" class="form-control" value="<?= esc($edit_data['nama_lengkap'] ?? '') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Departemen / Line <span class="text-danger">*</span></label>
                        <input type="text" name="departemen_line" class="form-control" placeholder="Misal: Assembling Line 1 / QC / HRGA" value="<?= esc($edit_data['departemen_line'] ?? '') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Jabatan <span class="text-danger">*</span></label>
                        <input type="text" name="jabatan" class="form-control" placeholder="Misal: Supervisor / Operator / Staff" value="<?= esc($edit_data['jabatan'] ?? '') ?>" required>
                    </div>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary"><?= $edit_data ? 'Update Karyawan' : 'Simpan Karyawan' ?></button>
                        <?php if ($edit_data): ?>
                            <a href="karyawan.php" class="btn btn-outline-secondary">Batal</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="fw-bold">Daftar Master Karyawan</span>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm text-nowrap" id="btnCetakLabelKaryawan">
                        <i class="bi bi-qr-code me-1"></i> <span id="lblCetakKaryawan">Cetak Semua Label ID</span>
                    </button>
                    <input type="text" class="form-control form-control-sm w-auto" placeholder="Cari barcode, nama, dept..." data-table-filter="tblKaryawan">
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="tblKaryawan">
                    <thead>
                        <tr>
                            <th style="width: 36px;" class="text-center">
                                <input type="checkbox" class="form-check-input" id="chkAllKaryawan" title="Pilih semua">
                            </th>
                            <th>Kode Barcode</th>
                            <th>Nama Lengkap</th>
                            <th>Departemen / Line</th>
                            <th>Jabatan</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = mysqli_fetch_assoc($list_karyawan)): ?>
                            <tr>
                                <td class="text-center">
                                    <input type="checkbox" class="form-check-input chk-karyawan-label" value="<?= (int)$row['id'] ?>">
                                </td>
                                <td class="fw-bold text-primary"><?= esc($row['kode_barcode']) ?></td>
                                <td class="fw-semibold"><?= esc($row['nama_lengkap']) ?></td>
                                <td><?= esc($row['departemen_line']) ?></td>
                                <td><?= esc($row['jabatan']) ?></td>
                                <td class="text-end text-nowrap">
                                    <a href="cetak_label.php?type=karyawan&ids=<?= (int)$row['id'] ?>" target="_blank" class="btn btn-sm btn-outline-secondary" title="Cetak Label ID"><i class="bi bi-qr-code"></i></a>
                                    <a href="karyawan.php?edit=<?= (int)$row['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i></a>
                                    <a href="karyawan.php?delete=<?= (int)$row['id'] ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Hapus data karyawan ini?')"><i class="bi bi-trash"></i></a>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const chkAll   = document.getElementById('chkAllKaryawan');
    const checks   = document.querySelectorAll('.chk-karyawan-label');
    const btnCetak = document.getElementById('btnCetakLabelKaryawan');
    const lblCetak = document.getElementById('lblCetakKaryawan');

    const updateText = () => {
        const count = document.querySelectorAll('.chk-karyawan-label:checked').length;
        lblCetak.textContent = count > 0 ? `Cetak Label ID (${count})` : 'Cetak Semua Label ID';
    };

    if (chkAll) {
        chkAll.addEventListener('change', () => {
            checks.forEach(c => {
                if (c.closest('tr').style.display !== 'none') {
                    c.checked = chkAll.checked;
                }
            });
            updateText();
        });
    }
    checks.forEach(c => c.addEventListener('change', updateText));

    btnCetak.addEventListener('click', () => {
        const selected = Array.from(document.querySelectorAll('.chk-karyawan-label:checked')).map(c => c.value);
        let url = 'cetak_label.php?type=karyawan';
        if (selected.length > 0) {
            url += '&ids=' + encodeURIComponent(selected.join(','));
        }
        window.open(url, '_blank');
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
