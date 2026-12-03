<?php
/**
 * Fungsi Helper Terpusat SIM-KRU Lingkar Coffee an Idea
 */

date_default_timezone_set('Asia/Jakarta');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Hitung BASE_URL secara dinamis (mendukung subfolder Laragon maupun virtual host .test)
$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
$scriptDir  = rtrim(dirname($scriptName), '/');
if (preg_match('#/(auth|kru|jadwal|pengajuan|rekap)$#', $scriptDir)) {
    $scriptDir = rtrim(dirname($scriptDir), '/');
}
if ($scriptDir === '\\' || $scriptDir === '.') {
    $scriptDir = '';
}
define('BASE_URL', $scriptDir);

// Batas ambang izin mendadak: 3 jam (180 menit) sebelum jam mulai shift
define('BATAS_MENIT_MENDADAK', 180);

function base_url(string $path = ''): string
{
    $path = ltrim($path, '/');
    if ($path === '') {
        return BASE_URL === '' ? '/' : BASE_URL . '/';
    }
    return BASE_URL . '/' . $path;
}

function redirect(string $path): void
{
    header('Location: ' . base_url($path));
    exit;
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

function get_flash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool
{
    return isset($_SESSION['user']['id']);
}

function is_manager(): bool
{
    return (current_user()['role'] ?? '') === 'manager';
}

function require_login(): void
{
    if (!is_logged_in()) {
        set_flash('warning', 'Silakan login terlebih dahulu untuk mengakses SIM-KRU Lingkar Coffee.');
        redirect('auth/login.php');
    }
}

function require_manager(): void
{
    require_login();
    if (!is_manager()) {
        set_flash('danger', 'Akses ditolak. Halaman tersebut hanya dapat diakses oleh Manager.');
        redirect('dashboard.php');
    }
}

function hari_indo(string $date): string
{
    $map = [
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
        7 => 'Minggu',
    ];
    $num = (int) date('N', strtotime($date));
    return $map[$num] ?? '';
}

function tanggal_indo(string $date, bool $withDay = false): string
{
    $bulan = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];
    $ts = strtotime($date);
    if (!$ts) {
        return $date;
    }
    $formatted = date('d', $ts) . ' ' . ($bulan[(int) date('n', $ts)] ?? '') . ' ' . date('Y', $ts);
    return $withDay ? hari_indo($date) . ', ' . $formatted : $formatted;
}

function format_jam(string $time): string
{
    return substr(str_replace(':', '.', $time), 0, 5);
}

function get_monday_of_week(?string $date = null): string
{
    $ts = $date ? strtotime($date) : time();
    if (!$ts) {
        $ts = time();
    }
    $dayOfWeek = (int) date('N', $ts); // 1 (Senin) .. 7 (Minggu)
    return date('Y-m-d', strtotime('-' . ($dayOfWeek - 1) . ' days', $ts));
}

/**
 * Menghitung selisih waktu pengajuan terhadap waktu mulai shift
 * Aturan Lingkar Coffee: selisih < 180 menit (< 3 jam) otomatis berstatus IZIN MENDADAK
 */
function hitung_selisih_shift(string $tanggalShift, string $jamMulaiShift, ?string $waktuPengajuan = null): array
{
    $nowStr   = $waktuPengajuan ?: date('Y-m-d H:i:s');
    $startStr = $tanggalShift . ' ' . $jamMulaiShift;

    $nowTs   = strtotime($nowStr);
    $startTs = strtotime($startStr);

    $selisihMenit = (int) floor(($startTs - $nowTs) / 60);
    $isMendadak   = ($selisihMenit < BATAS_MENIT_MENDADAK) ? 1 : 0;

    if ($selisihMenit < 0) {
        $abs = abs($selisihMenit);
        $jam = intdiv($abs, 60);
        $mnt = $abs % 60;
        $label = "Lewat {$jam} jam {$mnt} menit setelah shift dimulai";
    } else {
        $hari = intdiv($selisihMenit, 1440);
        $sisa = $selisihMenit % 1440;
        $jam  = intdiv($sisa, 60);
        $mnt  = $sisa % 60;
        if ($hari > 0) {
            $label = "{$hari} hari {$jam} jam sebelum shift";
        } elseif ($jam > 0) {
            $label = "{$jam} jam {$mnt} menit sebelum shift";
        } else {
            $label = "{$mnt} menit sebelum shift";
        }
    }

    return [
        'waktu_pengajuan'   => date('Y-m-d H:i:s', $nowTs),
        'waktu_mulai_shift' => date('Y-m-d H:i:s', $startTs),
        'selisih_menit'     => $selisihMenit,
        'is_mendadak'       => $isMendadak,
        'label_selisih'     => $label,
    ];
}

/**
 * Mencari kru aktif dari divisi yang sama yang sedang OFF pada tanggal tertentu
 */
function get_available_backup_crews(PDO $pdo, string $tanggal, string $divisi, int $excludeUserId = 0): array
{
    $sql = "
        SELECT u.id, u.nama_lengkap, u.divisi, u.status_kerja, u.no_kontak
        FROM users u
        WHERE u.role = 'crew'
          AND u.is_active = 1
          AND u.divisi = :divisi
          AND u.id != :exclude_id
          AND u.id NOT IN (
              SELECT s.current_user_id
              FROM schedules s
              WHERE s.tanggal = :tanggal
                AND s.current_user_id IS NOT NULL
                AND s.status_jadwal NOT IN ('open_backup', 'leave_unfilled')
          )
        ORDER BY u.status_kerja DESC, u.nama_lengkap ASC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':divisi'     => $divisi,
        ':exclude_id' => $excludeUserId,
        ':tanggal'    => $tanggal,
    ]);
    return $stmt->fetchAll();
}

function badge_status_jadwal(string $status): string
{
    return match ($status) {
        'normal'         => '<span class="badge bg-success-subtle text-success border border-success-subtle">Normal</span>',
        'swapped'        => '<span class="badge bg-primary-subtle text-primary border border-primary-subtle">Tukar Shift</span>',
        'open_backup'    => '<span class="badge bg-danger text-white">URGENT: Cari Backup</span>',
        'backup_filled'  => '<span class="badge bg-warning-subtle text-dark border border-warning">Terisi Backup</span>',
        'leave_unfilled' => '<span class="badge bg-secondary-subtle text-secondary">Izin (Kosong)</span>',
        default          => '<span class="badge bg-light text-dark">' . e($status) . '</span>',
    };
}
