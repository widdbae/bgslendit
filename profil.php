<?php
require_once __DIR__ . '/includes/auth_check.php';
$page_title = 'Profil & Ubah Password';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama_admin = trim($_POST['nama_admin'] ?? '');
    $pass_lama  = $_POST['pass_lama'] ?? '';
    $pass_baru  = $_POST['pass_baru'] ?? '';
    $pass_konf  = $_POST['pass_konf'] ?? '';

    $stmt = mysqli_prepare($conn, 'SELECT password_hash FROM users WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $_SESSION['admin_id']);
    mysqli_stmt_execute($stmt);
    $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if ($nama_admin === '') {
        set_flash('danger', 'Nama Admin tidak boleh kosong.');
    } elseif ($pass_baru !== '' && !password_verify($pass_lama, $user['password_hash'])) {
        set_flash('danger', 'Password lama tidak sesuai.');
    } elseif ($pass_baru !== '' && $pass_baru !== $pass_konf) {
        set_flash('danger', 'Konfirmasi password baru tidak cocok.');
    } else {
        if ($pass_baru !== '') {
            $new_hash = password_hash($pass_baru, PASSWORD_DEFAULT);
            $upd = mysqli_prepare($conn, 'UPDATE users SET nama_admin = ?, password_hash = ? WHERE id = ?');
            mysqli_stmt_bind_param($upd, 'ssi', $nama_admin, $new_hash, $_SESSION['admin_id']);
        } else {
            $upd = mysqli_prepare($conn, 'UPDATE users SET nama_admin = ? WHERE id = ?');
            mysqli_stmt_bind_param($upd, 'si', $nama_admin, $_SESSION['admin_id']);
        }
        mysqli_stmt_execute($upd);
        mysqli_stmt_close($upd);

        $old_nama = $_SESSION['nama_admin'] ?? '';
        $_SESSION['nama_admin'] = $nama_admin;
        $ubah_pass = ($pass_baru !== '');
        log_activity(
            $conn,
            'Profil',
            'UBAH',
            'Memperbarui profil admin' . ($ubah_pass ? ' dan mengubah password login.' : '.'),
            $_SESSION['username'] ?? null,
            [
                'nama_sebelum'    => $old_nama,
                'nama_sesudah'    => $nama_admin,
                'password_diubah' => $ubah_pass,
            ]
        );
        set_flash('success', 'Profil admin berhasil diperbarui.');
        header('Location: profil.php');
        exit;
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-6">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-bold">
                <i class="bi bi-person-gear me-1"></i> Pengaturan Akun Admin
            </div>
            <div class="card-body">
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Username Login</label>
                        <input type="text" class="form-control bg-light" value="<?= esc($_SESSION['username']) ?>" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Nama Tampilan Admin</label>
                        <input type="text" name="nama_admin" class="form-control" value="<?= esc($_SESSION['nama_admin']) ?>" required>
                    </div>
                    <hr>
                    <p class="text-muted small mb-2">Kosongkan kolom di bawah jika tidak ingin mengubah password:</p>
                    <div class="mb-3">
                        <label class="form-label">Password Lama</label>
                        <input type="password" name="pass_lama" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Password Baru</label>
                        <input type="password" name="pass_baru" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Konfirmasi Password Baru</label>
                        <input type="password" name="pass_konf" class="form-control">
                    </div>
                    <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
