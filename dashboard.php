<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/helpers.php';
require_login();

$pageTitle  = 'Dashboard Operasional';
$activeMenu = 'dashboard';
$user       = current_user();
$today      = date('Y-m-d');
$monday     = get_monday_of_week($today);
$sunday     = date('Y-m-d', strtotime('+6 days', strtotime($monday)));
$monthStart = date('Y-m-01');
$monthEnd   = date('Y-m-t');

// Ambil slot Open Backup mendesak mulai hari ini ke depan
$stmtUrgent = $pdo->prepare("
    SELECT s.*, sh.nama_shift, sh.jam_mulai, sh.jam_selesai,
           u_orig.nama_lengkap AS nama_awal,
           sr.alasan, sr.is_mendadak, sr.selisih_menit, sr.id AS request_id
    FROM schedules s
    JOIN shifts sh ON sh.id = s.shift_id
    JOIN users u_orig ON u_orig.id = s.original_user_id
    LEFT JOIN shift_requests sr ON sr.schedule_id = s.id AND sr.tipe_pengajuan = 'izin'
    WHERE s.status_jadwal = 'open_backup' AND s.tanggal >= :today
    ORDER BY s.tanggal ASC, sh.urutan ASC
");
$stmtUrgent->execute([':today' => $today]);
$urgentBackups = $stmtUrgent->fetchAll();

// Statistik ringkasan sesuai role
if (is_manager()) {
    $totalKru = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'crew' AND is_active = 1")->fetchColumn();
    $totalPending = (int) $pdo->query("SELECT COUNT(*) FROM shift_requests WHERE status_pengajuan IN ('pending', 'open_backup')")->fetchColumn();
    $stmtMendadak = $pdo->prepare("SELECT COUNT(*) FROM shift_requests WHERE tipe_pengajuan = 'izin' AND is_mendadak = 1 AND DATE(waktu_pengajuan) BETWEEN :s AND :e");
    $stmtMendadak->execute([':s' => $monthStart, ':e' => $monthEnd]);
    $totalMendadakBulanIni = (int) $stmtMendadak->fetchColumn();
} else {
    $stmtMyWeek = $pdo->prepare("SELECT COUNT(*) FROM schedules WHERE current_user_id = :uid AND tanggal BETWEEN :m AND :s");
    $stmtMyWeek->execute([':uid' => $user['id'], ':m' => $monday, ':s' => $sunday]);
    $myShiftsWeek = (int) $stmtMyWeek->fetchColumn();

    $stmtMyPending = $pdo->prepare("SELECT COUNT(*) FROM shift_requests WHERE requester_id = :uid AND status_pengajuan IN ('pending', 'open_backup')");
    $stmtMyPending->execute([':uid' => $user['id']]);
    $myPendingReq = (int) $stmtMyPending->fetchColumn();

    $stmtMyBackup = $pdo->prepare("SELECT COUNT(*) FROM schedules WHERE current_user_id = :uid AND original_user_id != :uid2 AND status_jadwal = 'backup_filled' AND tanggal BETWEEN :ms AND :me");
    $stmtMyBackup->execute([':uid' => $user['id'], ':uid2' => $user['id'], ':ms' => $monthStart, ':me' => $monthEnd]);
    $myBackupsTaken = (int) $stmtMyBackup->fetchColumn();
}

// Ambil jadwal hari ini untuk Bar & Kitchen
$stmtToday = $pdo->prepare("
    SELECT s.*, sh.nama_shift, sh.jam_mulai, sh.jam_selesai, sh.kuota_kru, sh.urutan,
           u_curr.nama_lengkap AS nama_aktual, u_curr.status_kerja,
           u_orig.nama_lengkap AS nama_awal
    FROM schedules s
    JOIN shifts sh ON sh.id = s.shift_id
    JOIN users u_orig ON u_orig.id = s.original_user_id
    LEFT JOIN users u_curr ON u_curr.id = s.current_user_id
    WHERE s.tanggal = :today
    ORDER BY s.divisi ASC, sh.urutan ASC, s.slot_ke ASC
");
$stmtToday->execute([':today' => $today]);
$todayRows = $stmtToday->fetchAll();

$todaySchedule = ['bar' => [], 'kitchen' => []];
foreach ($todayRows as $r) {
    $todaySchedule[$r['divisi']][] = $r;
}

// Ambil 5 aktivitas pengajuan terbaru
if (is_manager()) {
    $stmtRecent = $pdo->query("
        SELECT sr.*, s.tanggal, s.divisi, sh.nama_shift, sh.jam_mulai,
               u_req.nama_lengkap AS pemohon, u_tgt.nama_lengkap AS target_nama
        FROM shift_requests sr
        JOIN schedules s ON s.id = sr.schedule_id
        JOIN shifts sh ON sh.id = s.shift_id
        JOIN users u_req ON u_req.id = sr.requester_id
        LEFT JOIN users u_tgt ON u_tgt.id = sr.target_user_id
        ORDER BY FIELD(sr.status_pengajuan, 'open_backup', 'pending', 'approved', 'rejected'), sr.waktu_pengajuan DESC
        LIMIT 6
    ");
} else {
    $stmtRecent = $pdo->prepare("
        SELECT sr.*, s.tanggal, s.divisi, sh.nama_shift, sh.jam_mulai,
               u_req.nama_lengkap AS pemohon, u_tgt.nama_lengkap AS target_nama
        FROM shift_requests sr
        JOIN schedules s ON s.id = sr.schedule_id
        JOIN shifts sh ON sh.id = s.shift_id
        JOIN users u_req ON u_req.id = sr.requester_id
        LEFT JOIN users u_tgt ON u_tgt.id = sr.target_user_id
        WHERE sr.requester_id = :uid OR sr.target_user_id = :uid2
        ORDER BY sr.waktu_pengajuan DESC
        LIMIT 6
    ");
    $stmtRecent->execute([':uid' => $user['id'], ':uid2' => $user['id']]);
}
$recentRequests = $stmtRecent->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<?php if (!empty($urgentBackups)): ?>
<div class="alert alert-danger border-danger shadow-sm rounded-3 mb-4">
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2">
        <div>
            <h6 class="fw-bold mb-1">
                <i class="bi bi-exclamation-triangle-fill me-1"></i>
                Perhatian: Terdapat <?= count($urgentBackups) ?> Slot Shift Kosong Membutuhkan Kru Pengganti (Backup)!
            </h6>
            <div class="small">
                <?php foreach ($urgentBackups as $ub): ?>
                    <div class="mt-1">
                        &bull; <strong><?= e(tanggal_indo($ub['tanggal'], true)) ?></strong> —
                        Divisi <strong class="text-uppercase"><?= e($ub['divisi']) ?></strong>
                        Shift <strong><?= e($ub['nama_shift']) ?> (<?= e(format_jam($ub['jam_mulai'])) ?>–<?= e(format_jam($ub['jam_selesai'])) ?>)</strong>
                        ditinggalkan oleh <strong><?= e($ub['nama_awal']) ?></strong>
                        <?php if ((int) $ub['is_mendadak'] === 1): ?>
                            <span class="badge bg-dark">Izin Mendadak (&lt; 3 Jam)</span>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <a href="<?= e(base_url('pengajuan/backup.php')) ?>" class="btn btn-danger btn-sm fw-semibold flex-shrink-0">
            <i class="bi bi-lightning-charge-fill me-1"></i> <?= is_manager() ? 'Tetapkan Kru Pengganti' : 'Cek & Ambil Backup' ?>
        </a>
    </div>
</div>
<?php endif; ?>

<!-- Kartu Statistik -->
<div class="row g-3 mb-4">
    <?php if (is_manager()): ?>
        <div class="col-6 col-xl-3">
            <div class="stat-card h-100">
                <div class="text-muted small mb-1">Kru Aktif (Bar & Kitchen)</div>
                <div class="fs-3 fw-bold"><?= $totalKru ?> <span class="fs-6 fw-normal text-muted">orang</span></div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="stat-card h-100 border-danger-subtle">
                <div class="text-danger small mb-1 fw-semibold">Slot Butuh Backup</div>
                <div class="fs-3 fw-bold text-danger"><?= count($urgentBackups) ?> <span class="fs-6 fw-normal">slot</span></div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="stat-card h-100">
                <div class="text-muted small mb-1">Menunggu Tindakan</div>
                <div class="fs-3 fw-bold text-primary"><?= $totalPending ?> <span class="fs-6 fw-normal text-muted">pengajuan</span></div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="stat-card h-100">
                <div class="text-muted small mb-1">Izin Mendadak (&lt; 3 Jam) Bulan Ini</div>
                <div class="fs-3 fw-bold text-warning-emphasis"><?= $totalMendadakBulanIni ?> <span class="fs-6 fw-normal text-muted">kali</span></div>
            </div>
        </div>
    <?php else: ?>
        <div class="col-6 col-xl-3">
            <div class="stat-card h-100">
                <div class="text-muted small mb-1">Jadwal Saya Minggu Ini</div>
                <div class="fs-3 fw-bold"><?= $myShiftsWeek ?> <span class="fs-6 fw-normal text-muted">shift</span></div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="stat-card h-100">
                <div class="text-muted small mb-1">Slot Open Backup Tersedia</div>
                <div class="fs-3 fw-bold text-danger"><?= count($urgentBackups) ?> <span class="fs-6 fw-normal text-muted">slot</span></div>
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
                <div class="text-muted small mb-1">Shift Backup Diambil Bulan Ini</div>
                <div class="fs-3 fw-bold text-success">+<?= $myBackupsTaken ?> <span class="fs-6 fw-normal text-muted">shift</span></div>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Jadwal Hari Ini: Bar & Kitchen -->
<div class="card-clean p-3 p-md-4 mb-4">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div>
            <h6 class="fw-bold mb-0"><i class="bi bi-calendar-check me-1 text-warning-emphasis"></i> Kru Bertugas Hari Ini — <?= e(tanggal_indo($today, true)) ?></h6>
            <small class="text-muted">Jadwal sah terkini untuk dicocokkan dengan absensi Bot Telegram.</small>
        </div>
        <div class="d-flex gap-2">
            <?php if (!is_manager()): ?>
                <a href="<?= e(base_url('pengajuan/izin.php')) ?>" class="btn btn-outline-danger btn-sm"><i class="bi bi-Send me-1"></i> Ajukan Izin</a>
                <a href="<?= e(base_url('pengajuan/tukar.php')) ?>" class="btn btn-outline-primary btn-sm"><i class="bi bi-arrow-left-right me-1"></i> Tukar Shift</a>
            <?php else: ?>
                <a href="<?= e(base_url('jadwal/kelola.php')) ?>" class="btn btn-coffee btn-sm"><i class="bi bi-pencil-square me-1"></i> Atur Jadwal</a>
            <?php endif; ?>
            <a href="<?= e(base_url('jadwal/index.php')) ?>" class="btn btn-outline-secondary btn-sm">Lihat Minggu Ini</a>
        </div>
    </div>

    <div class="row g-3">
        <?php foreach (['bar' => 'Divisi BAR', 'kitchen' => 'Divisi KITCHEN'] as $divKey => $divLabel): ?>
        <div class="col-12 col-lg-6">
            <div class="border rounded-3 p-3 bg-light bg-opacity-50 h-100">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="fw-bold text-uppercase small">
                        <i class="bi <?= $divKey === 'bar' ? 'bi-cup-straw' : 'bi-fire' ?> me-1"></i> <?= e($divLabel) ?>
                    </span>
                    <?php if ($divKey === 'kitchen'): ?>
                        <span class="badge bg-secondary-subtle text-secondary">Middle Kondisional</span>
                    <?php endif; ?>
                </div>
                <?php if (empty($todaySchedule[$divKey])): ?>
                    <div class="text-muted small py-3 text-center">Belum ada jadwal disusun untuk hari ini.</div>
                <?php else: ?>
                    <div class="d-flex flex-column gap-2">
                        <?php foreach ($todaySchedule[$divKey] as $slot): ?>
                            <?php
                            $isMine = ($user['id'] === (int) $slot['current_user_id']);
                            $isUrgent = ($slot['status_jadwal'] === 'open_backup');
                            ?>
                            <div class="shift-slot <?= $isMine ? 'my-shift' : '' ?> <?= $isUrgent ? 'urgent-slot' : '' ?> d-flex align-items-center justify-content-between gap-2">
                                <div>
                                    <div class="fw-semibold">
                                        <?= e($slot['nama_shift']) ?> <?= (int) $slot['kuota_kru'] > 1 ? '<span class="badge bg-light text-secondary border">Kru #' . (int) $slot['slot_ke'] . '</span>' : '' ?>
                                        <span class="text-muted fw-normal">(<?= e(format_jam($slot['jam_mulai'])) ?> – <?= e(format_jam($slot['jam_selesai'])) ?>)</span>
                                    </div>
                                    <div class="mt-1">
                                        <?php if ($slot['current_user_id']): ?>
                                            <i class="bi bi-person-check-fill text-success me-1"></i>
                                            <strong><?= e($slot['nama_aktual']) ?></strong>
                                            <?php if ((int) $slot['original_user_id'] !== (int) $slot['current_user_id']): ?>
                                                <span class="text-muted small">(Awal: <?= e($slot['nama_awal']) ?>)</span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-danger fw-bold"><i class="bi bi-exclamation-circle me-1"></i>KOSONG — Butuh Pengganti (Awal: <?= e($slot['nama_awal']) ?>)</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="text-end">
                                    <?= badge_status_jadwal($slot['status_jadwal']) ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- Daftar Pengajuan Terbaru -->
<div class="card-clean p-3 p-md-4">
    <div class="d-flex align-items-center justify-content-between mb-3">
        <h6 class="fw-bold mb-0"><i class="bi bi-clock-history me-1"></i> Aktivitas Pertukaran Shift &amp; Pengajuan Izin Terbaru</h6>
        <a href="<?= e(base_url('pengajuan/index.php')) ?>" class="small text-decoration-none">Lihat Semua &rarr;</a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle small mb-0">
            <thead class="table-light">
                <tr>
                    <th>Waktu Pengajuan</th>
                    <th>Kru Pemohon</th>
                    <th>Shift &amp; Divisi</th>
                    <th>Jenis &amp; Indikator</th>
                    <th>Pengganti / Rekan</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($recentRequests)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-3">Belum ada riwayat pengajuan.</td></tr>
                <?php else: ?>
                    <?php foreach ($recentRequests as $req): ?>
                    <tr>
                        <td><?= e(date('d/m H:i', strtotime($req['waktu_pengajuan']))) ?></td>
                        <td class="fw-semibold"><?= e($req['pemohon']) ?></td>
                        <td>
                            <?= e(tanggal_indo($req['tanggal'])) ?><br>
                            <span class="text-uppercase badge bg-light text-dark border"><?= e($req['divisi']) ?></span>
                            <?= e($req['nama_shift']) ?>
                        </td>
                        <td>
                            <?php if ($req['tipe_pengajuan'] === 'tukar'): ?>
                                <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">Tukar Shift</span>
                            <?php elseif ((int) $req['is_mendadak'] === 1): ?>
                                <span class="badge bg-danger">Izin Mendadak (&lt; 3 Jam)</span>
                                <div class="text-danger" style="font-size:0.73rem;">H-<?= (int) $req['selisih_menit'] ?> menit</div>
                            <?php else: ?>
                                <span class="badge bg-secondary-subtle text-dark">Izin Terencana</span>
                            <?php endif; ?>
                        </td>
                        <td><?= $req['target_nama'] ? e($req['target_nama']) : '<span class="text-muted fst-italic">Menunggu Backup</span>' ?></td>
                        <td>
                            <?php if ($req['status_pengajuan'] === 'approved'): ?>
                                <span class="badge bg-success">Disetujui</span>
                            <?php elseif ($req['status_pengajuan'] === 'open_backup'): ?>
                                <span class="badge bg-warning text-dark">Cari Backup</span>
                            <?php elseif ($req['status_pengajuan'] === 'pending'): ?>
                                <span class="badge bg-primary">Menunggu Manager</span>
                            <?php else: ?>
                                <span class="badge bg-secondary">Ditolak</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
