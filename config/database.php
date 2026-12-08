<?php
date_default_timezone_set('Asia/Jakarta');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$db_host = '127.0.0.1';
$db_user = 'root';
$db_pass = '';
$db_name = 'bgs_lendit';

if (file_exists(__DIR__ . '/database.local.php')) {
    require __DIR__ . '/database.local.php';
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = mysqli_connect($db_host, $db_user, $db_pass, $db_name);
    mysqli_set_charset($conn, 'utf8mb4');
} catch (mysqli_sql_exception $e) {
    die('Koneksi database BGS-LendIT gagal: ' . $e->getMessage());
}

function esc($str): string
{
    return htmlspecialchars((string)($str ?? ''), ENT_QUOTES, 'UTF-8');
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type'    => $type,
        'message' => $message
    ];
}

function get_flash(): ?array
{
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

function generate_kode_transaksi(mysqli $conn, string $prefix, string $table, string $column): string
{
    $today = date('Ymd');
    $pattern = $prefix . '-' . $today . '-%';
    $sql = "SELECT $column FROM $table WHERE $column LIKE ? ORDER BY id DESC LIMIT 1";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 's', $pattern);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($res);
    mysqli_stmt_close($stmt);

    $nextNum = 1;
    if ($row) {
        $parts = explode('-', $row[$column]);
        $lastNum = (int)end($parts);
        $nextNum = $lastNum + 1;
    }

    return sprintf('%s-%s-%03d', $prefix, $today, $nextNum);
}

function format_tgl(?string $datetime, bool $withTime = true): string
{
    if (empty($datetime)) return '-';
    $ts = strtotime($datetime);
    return $withTime ? date('d/m/Y H:i', $ts) : date('d/m/Y', $ts);
}

function ensure_activity_logs_table(mysqli $conn): void
{
    mysqli_query($conn, "
        CREATE TABLE IF NOT EXISTS `activity_logs` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `user_id` INT NULL,
            `username` VARCHAR(50) NULL,
            `nama_aktor` VARCHAR(100) NOT NULL,
            `modul` VARCHAR(50) NOT NULL,
            `aksi` VARCHAR(50) NOT NULL,
            `target_label` VARCHAR(150) NULL,
            `deskripsi` TEXT NOT NULL,
            `detail_json` LONGTEXT NULL,
            `ip_address` VARCHAR(45) NULL,
            `user_agent` VARCHAR(255) NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_log_created_at` (`created_at`),
            INDEX `idx_log_modul` (`modul`),
            INDEX `idx_log_aksi` (`aksi`)
        ) ENGINE=InnoDB
    ");
}

function get_client_ip(): ?string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $parts = explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR']);
        $candidate = trim($parts[0]);
        if ($candidate !== '') {
            $ip = $candidate;
        }
    }
    return $ip !== null ? substr((string)$ip, 0, 45) : null;
}

function log_activity(
    mysqli $conn,
    string $modul,
    string $aksi,
    string $deskripsi,
    ?string $target_label = null,
    ?array $detail = null,
    ?array $actor_override = null
): void {
    $user_id     = $actor_override['user_id'] ?? ($_SESSION['admin_id'] ?? null);
    $user_id     = $user_id !== null ? (int)$user_id : null;
    $username    = $actor_override['username'] ?? ($_SESSION['username'] ?? null);
    $nama_aktor  = (string)($actor_override['nama_aktor'] ?? ($_SESSION['nama_admin'] ?? 'System / Guest'));
    $target      = $target_label !== null ? substr($target_label, 0, 150) : null;
    $detail_json = $detail !== null ? json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
    $ip_address  = get_client_ip();
    $user_agent  = isset($_SERVER['HTTP_USER_AGENT']) ? substr((string)$_SERVER['HTTP_USER_AGENT'], 0, 255) : null;

    $insert = static function () use ($conn, $user_id, $username, $nama_aktor, $modul, $aksi, $target, $deskripsi, $detail_json, $ip_address, $user_agent): void {
        $stmt = mysqli_prepare($conn, '
            INSERT INTO activity_logs (user_id, username, nama_aktor, modul, aksi, target_label, deskripsi, detail_json, ip_address, user_agent)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ');
        mysqli_stmt_bind_param(
            $stmt,
            'isssssssss',
            $user_id,
            $username,
            $nama_aktor,
            $modul,
            $aksi,
            $target,
            $deskripsi,
            $detail_json,
            $ip_address,
            $user_agent
        );
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    };

    try {
        $insert();
    } catch (mysqli_sql_exception $e) {
        if ((int)$e->getCode() === 1146) {
            try {
                ensure_activity_logs_table($conn);
                $insert();
            } catch (Throwable $ignored) {
                error_log('Activity log retry failed: ' . $ignored->getMessage());
            }
        } else {
            error_log('Activity log failed: ' . $e->getMessage());
        }
    } catch (Throwable $e) {
        error_log('Activity log failed: ' . $e->getMessage());
    }
}
