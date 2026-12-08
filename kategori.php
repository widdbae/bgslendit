<?php
require_once __DIR__ . '/includes/auth_check.php';
$page_title = 'Master Kategori Barang';

// Handle Simpan / Update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action         = $_POST['action'] ?? '';
    $id             = (int)($_POST['id'] ?? 0);
    $kode_kategori  = strtoupper(trim($_POST['kode_kategori'] ?? ''));
    $nama_kategori  = trim($_POST['nama_kategori'] ?? '');
    $jenis_kelompok = $_POST['jenis_kelompok'] ?? 'Unit Utama';
    $keterangan     = trim($_POST['keterangan'] ?? '');

    try {
        if ($action === 'create') {
            $stmt = mysqli_prepare($conn, 'INSERT INTO master_kategori (kode_kategori, nama_kategori, jenis_kelompok, keterangan) VALUES (?, ?, ?, ?)');
            mysqli_stmt_bind_param($stmt, 'ssss', $kode_kategori, $nama_kategori, $jenis_kelompok, $keterangan);
            mysqli_stmt_execute($stmt);
            $new_kat_id = mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);
            log_activity(
                $conn,
                'Master Kategori',
                'TAMBAH',
                "Menambahkan kategori baru [{$kode_kategori}] {$nama_kategori} ({$jenis_kelompok}).",
                $kode_kategori,
                ['id' => $new_kat_id, 'kode_kategori' => $kode_kategori, 'nama_kategori' => $nama_kategori, 'jenis_kelompok' => $jenis_kelompok]
            );
            set_flash('success', 'Kategori barang berhasil ditambahkan.');
        } elseif ($action === 'update' && $id > 0) {
            $stmt_old = mysqli_prepare($conn, 'SELECT kode_kategori, nama_kategori, jenis_kelompok FROM master_kategori WHERE id = ?');
            mysqli_stmt_bind_param($stmt_old, 'i', $id);
            mysqli_stmt_execute($stmt_old);
            $old_kat = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_old));
            mysqli_stmt_close($stmt_old);

            $stmt = mysqli_prepare($conn, 'UPDATE master_kategori SET kode_kategori = ?, nama_kategori = ?, jenis_kelompok = ?, keterangan = ? WHERE id = ?');
            mysqli_stmt_bind_param($stmt, 'ssssi', $kode_kategori, $nama_kategori, $jenis_kelompok, $keterangan, $id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            log_activity(
                $conn,
                'Master Kategori',
                'UBAH',
                "Memperbarui kategori [{$kode_kategori}] {$nama_kategori}.",
                $kode_kategori,
                [
                    'id'      => $id,
                    'sebelum' => $old_kat,
                    'sesudah' => ['kode_kategori' => $kode_kategori, 'nama_kategori' => $nama_kategori, 'jenis_kelompok' => $jenis_kelompok, 'keterangan' => $keterangan],
                ]
            );
            set_flash('success', 'Kategori barang berhasil diperbarui.');
        }
    } catch (mysqli_sql_exception $e) {
        set_flash('danger', 'Gagal menyimpan kategori (Kode kategori mungkin sudah digunakan): ' . $e->getMessage());
    }
    header('Location: kategori.php');
    exit;
}

// Handle Delete
if (isset($_GET['delete'])) {
    $del_id = (int)$_GET['delete'];
    try {
        $stmt_old = mysqli_prepare($conn, 'SELECT kode_kategori, nama_kategori, jenis_kelompok FROM master_kategori WHERE id = ?');
        mysqli_stmt_bind_param($stmt_old, 'i', $del_id);
        mysqli_stmt_execute($stmt_old);
        $old_kat = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_old));
        mysqli_stmt_close($stmt_old);

        $stmt = mysqli_prepare($conn, 'DELETE FROM master_kategori WHERE id = ?');
        mysqli_stmt_bind_param($stmt, 'i', $del_id);
        mysqli_stmt_execute($stmt);
        $affected = mysqli_stmt_affected_rows($stmt);
        mysqli_stmt_close($stmt);
        if ($affected > 0 && $old_kat) {
            log_activity(
                $conn,
                'Master Kategori',
                'HAPUS',
                "Menghapus kategori [{$old_kat['kode_kategori']}] {$old_kat['nama_kategori']}.",
                $old_kat['kode_kategori'],
                ['id' => $del_id, 'data' => $old_kat]
            );
        }
        set_flash('success', 'Kategori berhasil dihapus.');
    } catch (mysqli_sql_exception $e) {
        set_flash('danger', 'Kategori tidak dapat dihapus karena masih digunakan pada Master Barang.');
    }
    header('Location: kategori.php');
    exit;
}

$edit_data = null;
if (isset($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    $stmt = mysqli_prepare($conn, 'SELECT * FROM master_kategori WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $edit_id);
    mysqli_stmt_execute($stmt);
    $edit_data = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
}

$list_kategori = mysqli_query($conn, 'SELECT k.*, (SELECT COUNT(*) FROM master_barang b WHERE b.kategori_id = k.id) AS jml_unit FROM master_kategori k ORDER BY k.jenis_kelompok ASC, k.nama_kategori ASC');

require_once __DIR__ . '/includes/header.php';
?>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold">
                <i class="bi bi-tag me-1"></i> <?= $edit_data ? 'Edit Kategori Barang' : 'Tambah Kategori Barang' ?>
            </div>
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="action" value="<?= $edit_data ? 'update' : 'create' ?>">
                    <?php if ($edit_data): ?>
                        <input type="hidden" name="id" value="<?= (int)$edit_data['id'] ?>">
                    <?php endif; ?>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Kode Kategori <span class="text-danger">*</span></label>
                        <input type="text" name="kode_kategori" class="form-control text-uppercase" placeholder="Misal: LTP, KBL, CHG" value="<?= esc($edit_data['kode_kategori'] ?? '') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Nama Kategori <span class="text-danger">*</span></label>
                        <input type="text" name="nama_kategori" class="form-control" placeholder="Misal: Laptop & Notebook" value="<?= esc($edit_data['nama_kategori'] ?? '') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Kelompok Aset <span class="text-danger">*</span></label>
                        <select name="jenis_kelompok" class="form-select" required>
                            <option value="Unit Utama" <?= ($edit_data['jenis_kelompok'] ?? '') === 'Unit Utama' ? 'selected' : '' ?>>Unit Utama (Laptop, Projector, Scanner)</option>
                            <option value="Peripheral" <?= ($edit_data['jenis_kelompok'] ?? '') === 'Peripheral' ? 'selected' : '' ?>>Peripheral Pendukung (Kabel, Charger, Mouse)</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Keterangan</label>
                        <textarea name="keterangan" class="form-control" rows="2"><?= esc($edit_data['keterangan'] ?? '') ?></textarea>
                    </div>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary"><?= $edit_data ? 'Update Kategori' : 'Simpan Kategori' ?></button>
                        <?php if ($edit_data): ?>
                            <a href="kategori.php" class="btn btn-outline-secondary">Batal</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-bold">Daftar Kategori Barang</span>
                <input type="text" class="form-control form-control-sm w-auto" placeholder="Cari kategori..." data-table-filter="tblKategori">
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="tblKategori">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Nama Kategori</th>
                            <th>Kelompok</th>
                            <th>Jumlah Unit</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = mysqli_fetch_assoc($list_kategori)): ?>
                            <tr>
                                <td class="fw-bold"><?= esc($row['kode_kategori']) ?></td>
                                <td>
                                    <div class="fw-semibold"><?= esc($row['nama_kategori']) ?></div>
                                    <small class="text-muted"><?= esc($row['keterangan']) ?></small>
                                </td>
                                <td>
                                    <?php if ($row['jenis_kelompok'] === 'Unit Utama'): ?>
                                        <span class="badge badge-kelompok-utama">Unit Utama</span>
                                    <?php else: ?>
                                        <span class="badge badge-kelompok-peripheral">Peripheral</span>
                                    <?php endif; ?>
                                </td>
                                <td><span class="badge bg-secondary"><?= (int)$row['jml_unit'] ?> Unit</span></td>
                                <td class="text-end text-nowrap">
                                    <a href="kategori.php?edit=<?= (int)$row['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i></a>
                                    <a href="kategori.php?delete=<?= (int)$row['id'] ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Hapus kategori ini?')"><i class="bi bi-trash"></i></a>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
