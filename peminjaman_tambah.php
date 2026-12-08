<?php
require_once __DIR__ . '/includes/auth_check.php';
$page_title = 'Catat Peminjaman Baru';

// Proses Simpan Transaksi Peminjaman
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $karyawan_id         = (int)($_POST['karyawan_id'] ?? 0);
    $jenis_pinjam        = $_POST['jenis_pinjam'] ?? 'Tempo';
    $tanggal_jatuh_tempo = ($jenis_pinjam === 'Tempo' && !empty($_POST['tanggal_jatuh_tempo'])) ? $_POST['tanggal_jatuh_tempo'] : null;
    $catatan_peminjaman  = trim($_POST['catatan_peminjaman'] ?? '');
    $barang_ids          = array_unique(array_map('intval', $_POST['barang_ids'] ?? []));

    if ($karyawan_id <= 0) {
        set_flash('danger', 'Pilih karyawan peminjam yang valid.');
    } elseif (empty($barang_ids)) {
        set_flash('danger', 'Minimal harus memilih 1 unit barang / peripheral.');
    } elseif ($jenis_pinjam === 'Tempo' && empty($tanggal_jatuh_tempo)) {
        set_flash('danger', 'Tanggal jatuh tempo wajib diisi untuk peminjaman Tempo.');
    } else {
        mysqli_begin_transaction($conn);
        try {
            $no_transaksi   = generate_kode_transaksi($conn, 'PJM', 'peminjaman', 'no_transaksi');
            $tanggal_pinjam = date('Y-m-d H:i:s');
            $admin_name     = $_SESSION['nama_admin'];

            $stmt = mysqli_prepare($conn, '
                INSERT INTO peminjaman (no_transaksi, karyawan_id, jenis_pinjam, tanggal_pinjam, tanggal_jatuh_tempo, catatan_peminjaman, status_transaksi, created_by)
                VALUES (?, ?, ?, ?, ?, ?, "Dipinjam", ?)
            ');
            mysqli_stmt_bind_param($stmt, 'sisssss', $no_transaksi, $karyawan_id, $jenis_pinjam, $tanggal_pinjam, $tanggal_jatuh_tempo, $catatan_peminjaman, $admin_name);
            mysqli_stmt_execute($stmt);
            $peminjaman_id = mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);

            $stmt_cek = mysqli_prepare($conn, 'SELECT kode_aset, nama_barang, status FROM master_barang WHERE id = ? FOR UPDATE');
            $stmt_det = mysqli_prepare($conn, 'INSERT INTO peminjaman_detail (peminjaman_id, barang_id, status_item) VALUES (?, ?, "Dipinjam")');
            $stmt_upd = mysqli_prepare($conn, 'UPDATE master_barang SET status = "Dipinjam" WHERE id = ?');

            $logged_items = [];
            foreach ($barang_ids as $bid) {
                mysqli_stmt_bind_param($stmt_cek, 'i', $bid);
                mysqli_stmt_execute($stmt_cek);
                $b_row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_cek));

                if (!$b_row || $b_row['status'] !== 'Tersedia') {
                    throw new Exception('Unit ' . ($b_row['kode_aset'] ?? 'ID ' . $bid) . ' sudah tidak tersedia.');
                }

                mysqli_stmt_bind_param($stmt_det, 'ii', $peminjaman_id, $bid);
                mysqli_stmt_execute($stmt_det);

                mysqli_stmt_bind_param($stmt_upd, 'i', $bid);
                mysqli_stmt_execute($stmt_upd);

                $logged_items[] = [
                    'barang_id'   => $bid,
                    'kode_aset'   => $b_row['kode_aset'],
                    'nama_barang' => $b_row['nama_barang'],
                ];
            }

            mysqli_stmt_close($stmt_cek);
            mysqli_stmt_close($stmt_det);
            mysqli_stmt_close($stmt_upd);

            mysqli_commit($conn);

            $stmt_kar = mysqli_prepare($conn, 'SELECT kode_barcode, nama_lengkap, departemen_line FROM master_karyawan WHERE id = ?');
            mysqli_stmt_bind_param($stmt_kar, 'i', $karyawan_id);
            mysqli_stmt_execute($stmt_kar);
            $kar_info = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_kar));
            mysqli_stmt_close($stmt_kar);

            $kode_list_txt = implode(', ', array_column($logged_items, 'kode_aset'));
            $peminjam_txt  = $kar_info ? "{$kar_info['nama_lengkap']} ({$kar_info['kode_barcode']})" : "Karyawan ID {$karyawan_id}";
            log_activity(
                $conn,
                'Peminjaman',
                'PINJAM',
                "Mencatat peminjaman {$no_transaksi} ({$jenis_pinjam}) untuk {$peminjam_txt} sebanyak " . count($logged_items) . " unit [{$kode_list_txt}].",
                $no_transaksi,
                [
                    'peminjaman_id'       => $peminjaman_id,
                    'no_transaksi'        => $no_transaksi,
                    'jenis_pinjam'        => $jenis_pinjam,
                    'tanggal_jatuh_tempo' => $tanggal_jatuh_tempo,
                    'peminjam'            => $kar_info,
                    'unit'                => $logged_items,
                ]
            );

            set_flash('success', "Transaksi peminjaman $no_transaksi berhasil dicatat.");
            header('Location: peminjaman.php?new_id=' . $peminjaman_id);
            exit;
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            set_flash('danger', 'Transaksi gagal: ' . $e->getMessage());
        }
    }
}

// Ambil Data Karyawan & Barang Tersedia untuk Datalist & JS Lookup
$karyawan_arr = [];
$q_kar = mysqli_query($conn, 'SELECT * FROM master_karyawan ORDER BY nama_lengkap ASC');
while ($r = mysqli_fetch_assoc($q_kar)) {
    $karyawan_arr[] = $r;
}

$barang_arr = [];
$q_bar = mysqli_query($conn, '
    SELECT b.*, k.nama_kategori, k.jenis_kelompok
    FROM master_barang b
    JOIN master_kategori k ON b.kategori_id = k.id
    WHERE b.status = "Tersedia"
    ORDER BY k.jenis_kelompok ASC, b.kode_aset ASC
');
while ($r = mysqli_fetch_assoc($q_bar)) {
    $barang_arr[] = $r;
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="fw-bold mb-0"><i class="bi bi-box-arrow-up-right me-1 text-primary"></i> Form Peminjaman Barang Elektronik</h4>
    <a href="peminjaman.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i> Kembali ke Daftar</a>
</div>

<form method="POST" id="formPeminjaman">
    <div class="row g-4">
        <!-- Kolom Kiri: Data Peminjam & Jenis Pinjam -->
        <div class="col-lg-5">
            <div class="card shadow-sm">
                <div class="card-header bg-white fw-bold">1. Data Peminjam & Ketentuan</div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Cari / Scan Barcode Karyawan <span class="text-danger">*</span></label>
                        <input type="text" id="inputKaryawan" list="listKaryawan" class="form-control" placeholder="Scan barcode ID card atau ketik nama..." autocomplete="off" required>
                        <input type="hidden" name="karyawan_id" id="karyawan_id" required>
                        <datalist id="listKaryawan">
                            <?php foreach ($karyawan_arr as $k): ?>
                                <option value="<?= esc($k['kode_barcode'] . ' - ' . $k['nama_lengkap']) ?>">
                                    <?= esc($k['departemen_line'] . ' | ' . $k['jabatan']) ?>
                                </option>
                            <?php endforeach; ?>
                        </datalist>
                    </div>

                    <div id="infoKaryawan" class="alert alert-secondary py-2 px-3 small d-none">
                        <div><strong>Nama:</strong> <span id="lblNamaKar">-</span></div>
                        <div><strong>Dept / Line:</strong> <span id="lblDeptKar">-</span></div>
                        <div><strong>Jabatan:</strong> <span id="lblJabKar">-</span></div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Jenis Peminjaman <span class="text-danger">*</span></label>
                        <div class="d-flex gap-3">
                            <div class="form-check border rounded p-2 px-3 flex-fill">
                                <input class="form-check-input" type="radio" name="jenis_pinjam" id="jenisTempo" value="Tempo" checked>
                                <label class="form-check-label fw-semibold" for="jenisTempo">
                                    Tempo
                                    <small class="d-block text-muted fw-normal">Ada batas tanggal kembali</small>
                                </label>
                            </div>
                            <div class="form-check border rounded p-2 px-3 flex-fill">
                                <input class="form-check-input" type="radio" name="jenis_pinjam" id="jenisInventaris" value="Inventaris Kerja">
                                <label class="form-check-label fw-semibold" for="jenisInventaris">
                                    Inventaris Kerja
                                    <small class="d-block text-muted fw-normal">Operasional tanpa batas waktu</small>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3" id="wrapper_jatuh_tempo">
                        <label class="form-label fw-semibold">Tanggal Rencana Kembali (Jatuh Tempo) <span class="text-danger">*</span></label>
                        <input type="date" name="tanggal_jatuh_tempo" id="tanggal_jatuh_tempo" class="form-control" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>">
                    </div>

                    <div class="mb-0">
                        <label class="form-label fw-semibold">Catatan Tambahan / Kelengkapan Non-Aset</label>
                        <textarea name="catatan_peminjaman" class="form-control" rows="2" placeholder="Misal: Keperluan meeting line 2, disertakan tas laptop standar"></textarea>
                    </div>
                </div>
            </div>
        </div>

        <!-- Kolom Kanan: Keranjang Multi-Barang (Unit Utama & Peripheral) -->
        <div class="col-lg-7">
            <div class="card shadow-sm">
                <div class="card-header bg-white fw-bold">2. Pilih Unit Barang & Peripheral (Bisa Lebih dari 1)</div>
                <div class="card-body">
                    <div class="input-group mb-3">
                        <span class="input-group-text"><i class="bi bi-upc-scan"></i></span>
                        <input type="text" id="inputBarang" list="listBarang" class="form-control" placeholder="Scan Kode Aset (misal: LTP-BGS-001) atau ketik nama barang/kabel..." autocomplete="off">
                        <button type="button" id="btnTambahBarang" class="btn btn-primary">
                            <i class="bi bi-plus-lg me-1"></i> Tambah
                        </button>
                    </div>
                    <datalist id="listBarang">
                        <?php foreach ($barang_arr as $b): ?>
                            <option value="<?= esc($b['kode_aset'] . ' - ' . $b['nama_barang']) ?>">
                                [<?= esc($b['jenis_kelompok']) ?>] <?= esc($b['merk_tipe']) ?>
                            </option>
                        <?php endforeach; ?>
                    </datalist>

                    <div class="table-responsive border rounded">
                        <table class="table table-sm align-middle mb-0" id="tblKeranjang">
                            <thead>
                                <tr>
                                    <th>Kode Aset</th>
                                    <th>Nama Barang & Merk</th>
                                    <th>Kelompok</th>
                                    <th class="text-end">Hapus</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr id="rowKeranjangKosong">
                                    <td colspan="4" class="text-center text-muted py-4">Belum ada barang ditambahkan ke daftar pinjam.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mt-4 pt-2 border-top">
                        <div class="text-muted small">Total dipilih: <strong id="totalItemDipilih">0</strong> unit</div>
                        <button type="submit" class="btn btn-success px-4 fw-semibold">
                            <i class="bi bi-check-circle me-1"></i> Simpan Transaksi Peminjaman
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>

<script>
const DATA_KARYAWAN = <?= json_encode($karyawan_arr, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const DATA_BARANG   = <?= json_encode($barang_arr, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

document.addEventListener('DOMContentLoaded', () => {
    // Resolusi Karyawan dari Barcode atau Teks Datalist
    const inputKar  = document.getElementById('inputKaryawan');
    const hiddenKar = document.getElementById('karyawan_id');
    const infoKar   = document.getElementById('infoKaryawan');

    const resolveKaryawan = () => {
        const val = inputKar.value.trim().toLowerCase();
        const found = DATA_KARYAWAN.find(k =>
            k.kode_barcode.toLowerCase() === val ||
            (k.kode_barcode + ' - ' + k.nama_lengkap).toLowerCase() === val
        );
        if (found) {
            hiddenKar.value = found.id;
            document.getElementById('lblNamaKar').textContent = found.nama_lengkap;
            document.getElementById('lblDeptKar').textContent = found.departemen_line;
            document.getElementById('lblJabKar').textContent  = found.jabatan;
            infoKar.classList.remove('d-none');
        } else {
            hiddenKar.value = '';
            infoKar.classList.add('d-none');
        }
    };
    inputKar.addEventListener('input', resolveKaryawan);
    inputKar.addEventListener('change', resolveKaryawan);

    // Manajemen Keranjang Multi-Barang
    const inputBar   = document.getElementById('inputBarang');
    const btnTambah  = document.getElementById('btnTambahBarang');
    const tbody      = document.querySelector('#tblKeranjang tbody');
    const rowKosong  = document.getElementById('rowKeranjangKosong');
    const lblTotal   = document.getElementById('totalItemDipilih');
    const selectedIds = new Set();

    const updateCounter = () => {
        lblTotal.textContent = selectedIds.size;
        rowKosong.style.display = selectedIds.size === 0 ? '' : 'none';
    };

    const addBarangToCart = () => {
        const val = inputBar.value.trim().toLowerCase();
        if (!val) return;

        const found = DATA_BARANG.find(b =>
            b.kode_aset.toLowerCase() === val ||
            (b.kode_aset + ' - ' + b.nama_barang).toLowerCase() === val
        );

        if (!found) {
            alert('Barang tidak ditemukan atau sedang tidak tersedia.');
            return;
        }
        if (selectedIds.has(String(found.id))) {
            alert('Unit ' + found.kode_aset + ' sudah ada dalam daftar pinjam.');
            inputBar.value = '';
            return;
        }

        selectedIds.add(String(found.id));
        const badgeClass = found.jenis_kelompok === 'Unit Utama' ? 'badge-kelompok-utama' : 'badge-kelompok-peripheral';

        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td class="fw-bold text-primary">
                ${found.kode_aset}
                <input type="hidden" name="barang_ids[]" value="${found.id}">
            </td>
            <td>
                <div class="fw-semibold">${found.nama_barang}</div>
                <small class="text-muted">${found.merk_tipe}</small>
            </td>
            <td><span class="badge ${badgeClass}">${found.jenis_kelompok}</span></td>
            <td class="text-end">
                <button type="button" class="btn btn-sm btn-outline-danger btn-hapus-item"><i class="bi bi-x-lg"></i></button>
            </td>
        `;

        tr.querySelector('.btn-hapus-item').addEventListener('click', () => {
            selectedIds.delete(String(found.id));
            tr.remove();
            updateCounter();
        });

        tbody.appendChild(tr);
        inputBar.value = '';
        inputBar.focus();
        updateCounter();
    };

    btnTambah.addEventListener('click', addBarangToCart);
    inputBar.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            addBarangToCart();
        }
    });

    document.getElementById('formPeminjaman').addEventListener('submit', (e) => {
        if (!hiddenKar.value) {
            e.preventDefault();
            alert('Silakan pilih karyawan dari daftar yang tersedia.');
            inputKar.focus();
            return;
        }
        if (selectedIds.size === 0) {
            e.preventDefault();
            alert('Tambahkan minimal 1 unit barang sebelum menyimpan transaksi.');
            inputBar.focus();
        }
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
