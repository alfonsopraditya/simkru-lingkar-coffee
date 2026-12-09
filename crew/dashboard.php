<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_crew();

$pageTitle  = 'Dashboard Kru';
$activeMenu = 'crew_dashboard';
$user       = current_user();
$today      = date('Y-m-d');
$monday     = get_monday_of_week($today);
$sunday     = date('Y-m-d', strtotime('+6 days', strtotime($monday)));
$monthStart = date('Y-m-01');
$monthEnd   = date('Y-m-t');

// Statistik pribadi kru
$stmtMyWeek = $pdo->prepare("SELECT COUNT(*) FROM schedules WHERE current_user_id = :uid AND tanggal BETWEEN :m AND :s");
$stmtMyWeek->execute([':uid' => $user['id'], ':m' => $monday, ':s' => $sunday]);
$myShiftsWeek = (int) $stmtMyWeek->fetchColumn();

$stmtMyPending = $pdo->prepare("SELECT COUNT(*) FROM shift_requests WHERE requester_id = :uid AND status_pengajuan IN ('pending', 'open_backup')");
$stmtMyPending->execute([':uid' => $user['id']]);
$myPendingReq = (int) $stmtMyPending->fetchColumn();

$stmtMyBackup = $pdo->prepare("SELECT COUNT(*) FROM schedules WHERE current_user_id = :uid AND original_user_id != :uid2 AND status_jadwal = 'backup_filled' AND tanggal BETWEEN :ms AND :me");
$stmtMyBackup->execute([':uid' => $user['id'], ':uid2' => $user['id'], ':ms' => $monthStart, ':me' => $monthEnd]);
$myBackupsTaken = (int) $stmtMyBackup->fetchColumn();

// Slot Open Backup pada divisi kru ini
$stmtOpenDiv = $pdo->prepare("
    SELECT s.*, sh.nama_shift, sh.jam_mulai, sh.jam_selesai, u_orig.nama_lengkap AS nama_awal, sr.is_mendadak
    FROM schedules s
    JOIN shifts sh ON sh.id = s.shift_id
    JOIN users u_orig ON u_orig.id = s.original_user_id
    LEFT JOIN shift_requests sr ON sr.schedule_id = s.id AND sr.tipe_pengajuan = 'izin'
    WHERE s.status_jadwal = 'open_backup' AND s.divisi = :div AND s.tanggal >= :today
    ORDER BY s.tanggal ASC, sh.urutan ASC
");
$stmtOpenDiv->execute([':div' => $user['divisi'], ':today' => $today]);
$divBackups = $stmtOpenDiv->fetchAll();

// Jadwal shift mendatang milik kru yang login
$stmtUpcoming = $pdo->prepare("
    SELECT s.*, sh.nama_shift, sh.jam_mulai, sh.jam_selesai, sh.kuota_kru, u_orig.nama_lengkap AS nama_awal
    FROM schedules s
    JOIN shifts sh ON sh.id = s.shift_id
    JOIN users u_orig ON u_orig.id = s.original_user_id
    WHERE s.current_user_id = :uid AND s.tanggal >= :today
    ORDER BY s.tanggal ASC, sh.urutan ASC
    LIMIT 7
");
$stmtUpcoming->execute([':uid' => $user['id'], ':today' => $today]);
$myUpcomingShifts = $stmtUpcoming->fetchAll();

// Rekan satu tim yang bertugas hari ini pada divisi kru
$stmtTeamToday = $pdo->prepare("
    SELECT s.*, sh.nama_shift, sh.jam_mulai, sh.jam_selesai, sh.kuota_kru,
           u_curr.nama_lengkap AS nama_aktual
    FROM schedules s
    JOIN shifts sh ON sh.id = s.shift_id
    LEFT JOIN users u_curr ON u_curr.id = s.current_user_id
    WHERE s.tanggal = :today AND s.divisi = :div
    ORDER BY sh.urutan ASC, s.slot_ke ASC
");
$stmtTeamToday->execute([':today' => $today, ':div' => $user['divisi']]);
$teamToday = $stmtTeamToday->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<?php if (!empty($divBackups)): ?>
<div class="alert alert-warning border-warning shadow-sm rounded-3 mb-4">
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2">
        <div>
            <h6 class="fw-bold mb-1">
                <i class="bi bi-lightning-charge-fill text-danger me-1"></i>
                Tersedia <?= count($divBackups) ?> Slot Shift Backup di Divisi <?= strtoupper(e($user['divisi'])) ?>!
            </h6>
            <div class="small">
                <?php foreach ($divBackups as $db): ?>
                    <div>
                        &bull; <strong><?= e(tanggal_indo($db['tanggal'], true)) ?></strong> —
                        Shift <strong><?= e($db['nama_shift']) ?> (<?= e(format_jam($db['jam_mulai'])) ?>–<?= e(format_jam($db['jam_selesai'])) ?>)</strong>
                        menggantikan <?= e($db['nama_awal']) ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <a href="<?= e(base_url('crew/backup.php')) ?>" class="btn btn-coffee btn-sm flex-shrink-0">
            Cek &amp; Ambil Backup &rarr;
        </a>
    </div>
</div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="stat-card h-100">
            <div class="text-muted small mb-1">Shift Saya Minggu Ini</div>
            <div class="fs-3 fw-bold"><?= $myShiftsWeek ?> <span class="fs-6 fw-normal text-muted">shift</span></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card h-100">
            <div class="text-muted small mb-1">Bursa Backup Divisi <?= strtoupper(e($user['divisi'])) ?></div>
            <div class="fs-3 fw-bold text-danger"><?= count($divBackups) ?> <span class="fs-6 fw-normal text-muted">slot</span></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card h-100">
            <div class="text-muted small mb-1">Pengajuan Saya (Proses)</div>
            <div class="fs-3 fw-bold text-primary"><?= $myPendingReq ?></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card h-100">
            <div class="text-muted small mb-1">Backup Diambil Bulan Ini</div>
            <div class="fs-3 fw-bold text-success">+<?= $myBackupsTaken ?> <span class="fs-6 fw-normal text-muted">shift</span></div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Jadwal Mendatang Milik Kru -->
    <div class="col-12 col-lg-7">
        <div class="card-clean p-3 p-md-4 h-100">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div>
                    <h6 class="fw-bold mb-0"><i class="bi bi-calendar-check me-1 text-warning-emphasis"></i> Jadwal Shift Mendatang Saya</h6>
                    <small class="text-muted">Akses cepat untuk mengajukan izin atau tukar shift dengan rekan satu divisi.</small>
                </div>
                <a href="<?= e(base_url('crew/jadwal.php?mine=1')) ?>" class="btn btn-outline-secondary btn-sm">Kalender Minggu Ini</a>
            </div>

            <?php if (empty($myUpcomingShifts)): ?>
                <div class="text-center text-muted py-4 small">Belum ada jadwal shift mendatang untuk akun Anda.</div>
            <?php else: ?>
                <div class="d-flex flex-column gap-2">
                    <?php foreach ($myUpcomingShifts as $ms): ?>
                    <div class="shift-slot my-shift d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div>
                            <div class="fw-bold">
                                <?= e(tanggal_indo($ms['tanggal'], true)) ?>
                                <?php if ($ms['tanggal'] === $today): ?>
                                    <span class="badge bg-warning text-dark ms-1">HARI INI</span>
                                <?php endif; ?>
                            </div>
                            <div class="text-muted small">
                                Shift <strong><?= e($ms['nama_shift']) ?></strong>
                                (<?= e(format_jam($ms['jam_mulai'])) ?> – <?= e(format_jam($ms['jam_selesai'])) ?>)
                                <?= (int) $ms['kuota_kru'] > 1 ? '&bull; Kru #' . (int) $ms['slot_ke'] : '' ?>
                            </div>
                        </div>
                        <div class="d-flex align-items-center gap-1">
                            <?= badge_status_jadwal($ms['status_jadwal']) ?>
                            <a href="<?= e(base_url('crew/izin.php?schedule_id=' . (int) $ms['id'])) ?>" class="btn btn-outline-danger btn-sm py-0 px-2">Izin</a>
                            <a href="<?= e(base_url('crew/tukar.php?schedule_id=' . (int) $ms['id'])) ?>" class="btn btn-outline-primary btn-sm py-0 px-2">Tukar</a>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Tim Divisi Hari Ini -->
    <div class="col-12 col-lg-5">
        <div class="card-clean p-3 p-md-4 h-100">
            <h6 class="fw-bold mb-1"><i class="bi bi-people me-1 text-warning-emphasis"></i> Rekan Divisi <?= strtoupper(e($user['divisi'])) ?> Hari Ini</h6>
            <p class="text-muted small mb-3"><?= e(tanggal_indo($today, true)) ?></p>

            <?php if (empty($teamToday)): ?>
                <div class="text-muted small py-3 text-center">Belum ada jadwal divisi hari ini.</div>
            <?php else: ?>
                <div class="d-flex flex-column gap-2">
                    <?php foreach ($teamToday as $tt): ?>
                    <div class="shift-slot <?= (int) $tt['current_user_id'] === (int) $user['id'] ? 'my-shift' : '' ?> d-flex justify-content-between align-items-center">
                        <div>
                            <div class="small fw-semibold">
                                <?= e($tt['nama_shift']) ?>
                                <?= (int) $tt['kuota_kru'] > 1 ? '(Kru #' . (int) $tt['slot_ke'] . ')' : '' ?>
                            </div>
                            <div class="fw-bold">
                                <?= $tt['nama_aktual'] ? e($tt['nama_aktual']) : '<span class="text-danger">KOSONG (Cari Backup)</span>' ?>
                            </div>
                        </div>
                        <span class="text-muted small"><?= e(format_jam($tt['jam_mulai'])) ?>–<?= e(format_jam($tt['jam_selesai'])) ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
