<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_manager();

$defaultStart = get_monday_of_week(date('Y-m-d'));
$defaultEnd   = date('Y-m-d', strtotime('+6 days', strtotime($defaultStart)));

$tglMulai  = $_GET['mulai'] ?? $defaultStart;
$tglSelesai = $_GET['selesai'] ?? $defaultEnd;
$divFilter = $_GET['divisi'] ?? 'all';

if (!strtotime($tglMulai)) {
    $tglMulai = $defaultStart;
}
if (!strtotime($tglSelesai)) {
    $tglSelesai = $defaultEnd;
}

// Query Rekapitulasi Shift Aktual per Kru pada periode terpilih
$divWhere = '';
$params = [
    ':s1' => $tglMulai, ':e1' => $tglSelesai,
    ':s2' => $tglMulai, ':e2' => $tglSelesai,
    ':s3' => $tglMulai, ':e3' => $tglSelesai,
    ':s4' => $tglMulai, ':e4' => $tglSelesai,
    ':s5' => $tglMulai, ':e5' => $tglSelesai,
    ':s6' => $tglMulai, ':e6' => $tglSelesai,
    ':s7' => $tglMulai, ':e7' => $tglSelesai,
];

if (in_array($divFilter, ['bar', 'kitchen'], true)) {
    $divWhere = 'AND u.divisi = :div';
    $params[':div'] = $divFilter;
}

$sqlRekap = "
    SELECT
        u.id,
        u.nama_lengkap,
        u.divisi,
        u.status_kerja,
        (
            SELECT COUNT(*) FROM schedules sc
            WHERE sc.original_user_id = u.id AND sc.tanggal BETWEEN :s1 AND :e1
        ) AS jadwal_awal,
        (
            SELECT COUNT(*) FROM schedules sc
            WHERE sc.current_user_id = u.id AND sc.status_jadwal = 'normal' AND sc.tanggal BETWEEN :s2 AND :e2
        ) AS shift_normal,
        (
            SELECT COUNT(*) FROM schedules sc
            WHERE sc.current_user_id = u.id AND sc.status_jadwal = 'swapped' AND sc.tanggal BETWEEN :s3 AND :e3
        ) AS shift_tukar,
        (
            SELECT COUNT(*) FROM schedules sc
            WHERE sc.current_user_id = u.id AND sc.original_user_id != u.id AND sc.status_jadwal = 'backup_filled' AND sc.tanggal BETWEEN :s4 AND :e4
        ) AS shift_backup_masuk,
        (
            SELECT COUNT(*) FROM schedules sc
            WHERE sc.current_user_id = u.id AND sc.status_jadwal NOT IN ('open_backup', 'leave_unfilled') AND sc.tanggal BETWEEN :s5 AND :e5
        ) AS total_shift_aktual,
        (
            SELECT COUNT(*) FROM shift_requests sr
            JOIN schedules sc ON sc.id = sr.schedule_id
            WHERE sr.requester_id = u.id AND sr.tipe_pengajuan = 'izin' AND sr.is_mendadak = 0
              AND sr.status_pengajuan != 'rejected' AND sc.tanggal BETWEEN :s6 AND :e6
        ) AS izin_terencana,
        (
            SELECT COUNT(*) FROM shift_requests sr
            JOIN schedules sc ON sc.id = sr.schedule_id
            WHERE sr.requester_id = u.id AND sr.tipe_pengajuan = 'izin' AND sr.is_mendadak = 1
              AND sr.status_pengajuan != 'rejected' AND sc.tanggal BETWEEN :s7 AND :e7
        ) AS izin_mendadak
    FROM users u
    WHERE u.role = 'crew' AND u.is_active = 1 {$divWhere}
    ORDER BY u.divisi ASC, u.status_kerja ASC, u.nama_lengkap ASC
";
$stmtRekap = $pdo->prepare($sqlRekap);
$stmtRekap->execute($params);
$rekapRows = $stmtRekap->fetchAll();

// Ekspor CSV langsung jika diminta
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="rekap_shift_lingkar_' . $tglMulai . '_sd_' . $tglSelesai . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Nama Kru', 'Divisi', 'Status Kerja', 'Jadwal Awal', 'Shift Normal', 'Tukar Shift', 'Backup Diambil', 'Total Shift Aktual Sah', 'Izin Terencana', 'Izin Mendadak (<3 Jam)']);
    foreach ($rekapRows as $rr) {
        fputcsv($out, [
            $rr['nama_lengkap'],
            strtoupper($rr['divisi']),
            $rr['status_kerja'] === 'fulltime' ? 'Full-time' : 'Part-time',
            $rr['jadwal_awal'],
            $rr['shift_normal'],
            $rr['shift_tukar'],
            $rr['shift_backup_masuk'],
            $rr['total_shift_aktual'],
            $rr['izin_terencana'],
            $rr['izin_mendadak'],
        ]);
    }
    fclose($out);
    exit;
}

// Ambil Log Audit Perubahan Jadwal pada periode terpilih
$logParams = [':ls' => $tglMulai, ':le' => $tglSelesai];
$logDivSql = '';
if (in_array($divFilter, ['bar', 'kitchen'], true)) {
    $logDivSql = 'AND sl.divisi = :ldiv';
    $logParams[':ldiv'] = $divFilter;
}

$stmtLogs = $pdo->prepare("
    SELECT sl.*, sh.nama_shift, sh.jam_mulai,
           u_awal.nama_lengkap AS nama_awal,
           u_akt.nama_lengkap AS nama_aktual,
           u_by.nama_lengkap AS dicatat_oleh
    FROM schedule_logs sl
    JOIN shifts sh ON sh.id = sl.shift_id
    JOIN users u_awal ON u_awal.id = sl.user_awal_id
    LEFT JOIN users u_akt ON u_akt.id = sl.user_aktual_id
    JOIN users u_by ON u_by.id = sl.created_by
    WHERE sl.tanggal_shift BETWEEN :ls AND :le {$logDivSql}
    ORDER BY sl.tanggal_shift DESC, sl.id DESC
");
$stmtLogs->execute($logParams);
$auditLogs = $stmtLogs->fetchAll();

// Hitung ringkasan agregat periode untuk kartu statistik laporan
$sumShiftAktual  = 0;
$sumTukarShift   = 0;
$sumBackupMasuk  = 0;
$sumIzinMendadak = 0;
foreach ($rekapRows as $rowSum) {
    $sumShiftAktual  += (int) $rowSum['total_shift_aktual'];
    $sumTukarShift   += (int) $rowSum['shift_tukar'];
    $sumBackupMasuk  += (int) $rowSum['shift_backup_masuk'];
    $sumIzinMendadak += (int) $rowSum['izin_mendadak'];
}

$pageTitle  = 'Rekapitulasi Shift Aktual & Log Audit Perubahan';
$activeMenu = 'rekap';
require_once __DIR__ . '/../includes/header.php';
?>

<!-- Filter Periode & Tombol Cetak / CSV -->
<div class="card-clean p-3 p-md-4 mb-4 no-print">
    <form method="GET" action="" class="row g-2 align-items-end">
        <div class="col-12 col-sm-6 col-md-3">
            <label class="form-label small fw-semibold mb-1">Tanggal Mulai</label>
            <input type="date" name="mulai" class="form-control form-control-sm" value="<?= e($tglMulai) ?>" required>
        </div>
        <div class="col-12 col-sm-6 col-md-3">
            <label class="form-label small fw-semibold mb-1">Tanggal Selesai</label>
            <input type="date" name="selesai" class="form-control form-control-sm" value="<?= e($tglSelesai) ?>" required>
        </div>
        <div class="col-12 col-sm-6 col-md-2">
            <label class="form-label small fw-semibold mb-1">Divisi</label>
            <select name="divisi" class="form-select form-select-sm">
                <option value="all" <?= $divFilter === 'all' ? 'selected' : '' ?>>Semua Divisi</option>
                <option value="bar" <?= $divFilter === 'bar' ? 'selected' : '' ?>>Divisi Bar</option>
                <option value="kitchen" <?= $divFilter === 'kitchen' ? 'selected' : '' ?>>Divisi Kitchen</option>
            </select>
        </div>
        <div class="col-12 col-sm-6 col-md-4 d-flex gap-2">
            <button type="submit" class="btn btn-coffee btn-sm flex-grow-1"><i class="bi bi-funnel-fill me-1"></i> Terapkan</button>
            <a href="<?= e(base_url('rekap/index.php?mulai=' . date('Y-m-01') . '&selesai=' . date('Y-m-t') . '&divisi=' . $divFilter)) ?>" class="btn btn-outline-secondary btn-sm">Bulan Ini</a>
            <a href="<?= e(base_url('rekap/index.php?mulai=' . $tglMulai . '&selesai=' . $tglSelesai . '&divisi=' . $divFilter . '&export=csv')) ?>" class="btn btn-outline-success btn-sm" title="Unduh CSV Excel">
                <i class="bi bi-filetype-csv"></i> CSV
            </a>
            <button type="button" onclick="window.print()" class="btn btn-outline-dark btn-sm" title="Cetak / PDF">
                <i class="bi bi-printer"></i>
            </button>
        </div>
    </form>
</div>

<!-- Kartu Ringkasan Eksekutif Periode -->
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="stat-card h-100">
            <div class="text-muted small mb-1">Total Shift Aktual Dijalani</div>
            <div class="fs-3 fw-bold"><?= $sumShiftAktual ?> <span class="fs-6 fw-normal text-muted">shift</span></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card h-100">
            <div class="text-muted small mb-1">Slot Tukar Shift Tercatat</div>
            <div class="fs-3 fw-bold text-primary"><?= $sumTukarShift ?> <span class="fs-6 fw-normal text-muted">slot</span></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card h-100">
            <div class="text-muted small mb-1">Total Backup Terisi</div>
            <div class="fs-3 fw-bold text-success">+<?= $sumBackupMasuk ?> <span class="fs-6 fw-normal text-muted">shift</span></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="stat-card h-100 border-danger-subtle">
            <div class="text-danger small mb-1 fw-semibold">Frekuensi Izin Mendadak (&lt; 3 Jam)</div>
            <div class="fs-3 fw-bold text-danger"><?= $sumIzinMendadak ?> <span class="fs-6 fw-normal">kali</span></div>
        </div>
    </div>
</div>

<!-- Tabel Rekapitulasi Shift Sah per Kru -->
<div class="card-clean p-3 p-md-4 mb-4">
    <div class="mb-3">
        <h6 class="fw-bold mb-1">
            Laporan Rekapitulasi Shift Sah Kru — Lingkar Coffee an Idea
        </h6>
        <div class="small text-muted">
            Periode: <strong><?= e(tanggal_indo($tglMulai)) ?></strong> s.d. <strong><?= e(tanggal_indo($tglSelesai)) ?></strong>
            &bull; Gunakan kolom <strong>Total Shift Aktual Sah</strong> saat mencocokkan rekap kehadiran dengan <strong>Bot Telegram</strong>.
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-bordered table-hover align-middle small mb-0">
            <thead class="table-light text-center">
                <tr>
                    <th class="text-start">Nama Kru</th>
                    <th>Divisi</th>
                    <th>Status</th>
                    <th>Jadwal Awal</th>
                    <th>Normal</th>
                    <th>Tukar Shift</th>
                    <th>+ Ambil Backup</th>
                    <th class="bg-warning-subtle">Total Shift Aktual Sah</th>
                    <th>Izin Terencana</th>
                    <th class="text-danger">Izin Mendadak (&lt; 3 Jam)</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rekapRows)): ?>
                    <tr><td colspan="10" class="text-center text-muted py-4">Tidak ada data kru untuk filter yang dipilih.</td></tr>
                <?php else: ?>
                    <?php foreach ($rekapRows as $r): ?>
                    <tr class="text-center">
                        <td class="text-start fw-semibold"><?= e($r['nama_lengkap']) ?></td>
                        <td><span class="badge bg-light text-dark border text-uppercase"><?= e($r['divisi']) ?></span></td>
                        <td><?= $r['status_kerja'] === 'fulltime' ? 'Full-time' : 'Part-time' ?></td>
                        <td><?= (int) $r['jadwal_awal'] ?></td>
                        <td><?= (int) $r['shift_normal'] ?></td>
                        <td><?= (int) $r['shift_tukar'] ?></td>
                        <td class="<?= (int) $r['shift_backup_masuk'] > 0 ? 'text-success fw-bold' : 'text-muted' ?>">
                            <?= (int) $r['shift_backup_masuk'] > 0 ? '+' . (int) $r['shift_backup_masuk'] : '0' ?>
                        </td>
                        <td class="bg-warning-subtle fw-bold fs-6"><?= (int) $r['total_shift_aktual'] ?></td>
                        <td><?= (int) $r['izin_terencana'] ?></td>
                        <td class="<?= (int) $r['izin_mendadak'] > 0 ? 'table-danger text-danger fw-bold' : 'text-muted' ?>">
                            <?= (int) $r['izin_mendadak'] ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Tabel Log Audit Perubahan Jadwal (Jadwal Awal vs Pelaksana Aktual) -->
<div class="card-clean p-3 p-md-4">
    <div class="mb-3">
        <h6 class="fw-bold mb-1"><i class="bi bi-journal-check me-1 text-warning-emphasis"></i> Log Audit Perubahan Jadwal (Jadwal Awal vs Pelaksana Aktual)</h6>
        <small class="text-muted">Penjelasan rinci setiap selisih antara jadwal awal mingguan dengan kru yang benar-benar bertugas di lapangan.</small>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle small mb-0">
            <thead class="table-light">
                <tr>
                    <th>Tanggal &amp; Shift</th>
                    <th>Divisi</th>
                    <th>Kategori Perubahan</th>
                    <th>Kru Jadwal Awal</th>
                    <th>Kru Pelaksana Aktual</th>
                    <th>Keterangan Audit</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($auditLogs)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">Tidak ada perubahan jadwal pada periode ini (seluruh kru bertugas sesuai jadwal awal).</td></tr>
                <?php else: ?>
                    <?php foreach ($auditLogs as $log): ?>
                    <tr>
                        <td>
                            <div class="fw-semibold"><?= e(tanggal_indo($log['tanggal_shift'], true)) ?></div>
                            <span class="text-muted"><?= e($log['nama_shift']) ?> (<?= e(format_jam($log['jam_mulai'])) ?>)</span>
                        </td>
                        <td><span class="badge bg-light text-dark border text-uppercase"><?= e($log['divisi']) ?></span></td>
                        <td>
                            <?php
                            echo match ($log['jenis_perubahan']) {
                                'tukar_shift'    => '<span class="badge bg-primary-subtle text-primary border border-primary-subtle">Tukar Shift</span>',
                                'izin_mendadak'  => '<span class="badge bg-danger">Izin Mendadak (&lt;3 Jam)</span>',
                                'izin_terencana' => '<span class="badge bg-secondary">Izin Terencana</span>',
                                'backup_terisi'  => '<span class="badge bg-success">Backup Terisi</span>',
                                default          => '<span class="badge bg-dark">Edit Manager</span>',
                            };
                            ?>
                        </td>
                        <td><?= e($log['nama_awal']) ?></td>
                        <td>
                            <?php if ($log['nama_aktual']): ?>
                                <strong class="text-success"><?= e($log['nama_aktual']) ?></strong>
                            <?php else: ?>
                                <span class="text-danger fst-italic">Kosong / Menunggu Backup</span>
                            <?php endif; ?>
                        </td>
                        <td><?= e($log['keterangan']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
