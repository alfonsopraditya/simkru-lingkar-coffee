<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_crew();

$user = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'claim_backup') {
    $scheduleId = (int) ($_POST['schedule_id'] ?? 0);

    $stmtSlot = $pdo->prepare("
        SELECT s.*, sr.id AS request_id
        FROM schedules s
        LEFT JOIN shift_requests sr ON sr.schedule_id = s.id AND sr.tipe_pengajuan = 'izin'
        WHERE s.id = :id AND s.status_jadwal = 'open_backup'
        ORDER BY sr.id DESC LIMIT 1
    ");
    $stmtSlot->execute([':id' => $scheduleId]);
    $slot = $stmtSlot->fetch();

    if (!$slot || $slot['divisi'] !== $user['divisi']) {
        set_flash('danger', 'Slot backup tidak tersedia untuk divisi Anda.');
        redirect('crew/backup.php');
    }

    $offCrews = get_available_backup_crews($pdo, $slot['tanggal'], $slot['divisi'], (int) $slot['original_user_id']);
    $offIds   = array_map(fn($c) => (int) $c['id'], $offCrews);

    if (!in_array((int) $user['id'], $offIds, true)) {
        set_flash('danger', 'Anda sudah memiliki jadwal kerja pada tanggal tersebut sehingga tidak dapat mengambil backup.');
        redirect('crew/backup.php');
    }

    if ($slot['request_id']) {
        $stmtClaim = $pdo->prepare("UPDATE shift_requests SET target_user_id = :uid, status_pengajuan = 'pending' WHERE id = :rid");
        $stmtClaim->execute([':uid' => $user['id'], ':rid' => $slot['request_id']]);
    }
    set_flash('success', 'Kesediaan Anda mengambil shift backup telah dikirim! Menunggu pengesahan Manager.');
    redirect('crew/backup.php');
}

$stmtOpen = $pdo->prepare("
    SELECT s.*, sh.nama_shift, sh.jam_mulai, sh.jam_selesai,
           u_orig.nama_lengkap AS nama_awal,
           sr.alasan, sr.selisih_menit, sr.is_mendadak,
           sr.target_user_id AS kandidat_id, u_kand.nama_lengkap AS nama_kandidat
    FROM schedules s
    JOIN shifts sh ON sh.id = s.shift_id
    JOIN users u_orig ON u_orig.id = s.original_user_id
    LEFT JOIN shift_requests sr ON sr.schedule_id = s.id AND sr.tipe_pengajuan = 'izin'
    LEFT JOIN users u_kand ON u_kand.id = sr.target_user_id
    WHERE s.status_jadwal = 'open_backup' AND s.divisi = :div
    ORDER BY s.tanggal ASC, sh.urutan ASC
");
$stmtOpen->execute([':div' => $user['divisi']]);
$openSlots = $stmtOpen->fetchAll();

$pageTitle  = 'Bursa Shift Backup Divisi ' . strtoupper($user['divisi']);
$activeMenu = 'crew_backup';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="card-clean p-3 p-md-4 mb-4">
    <h6 class="fw-bold mb-1"><i class="bi bi-lightning-charge-fill text-warning-emphasis me-1"></i> Bursa Pengambilan Shift Kosong (Open Backup)</h6>
    <p class="text-muted small mb-0">Apabila Anda sedang berstatus <strong>OFF (libur)</strong> pada tanggal terkait, Anda dapat mengajukan diri mengambil tambahan shift backup rekan satu divisi.</p>
</div>

<?php if (empty($openSlots)): ?>
    <div class="card-clean p-5 text-center">
        <i class="bi bi-check-circle-fill text-success fs-1"></i>
        <h6 class="fw-bold mt-3 mb-1">Tidak Ada Slot Kosong di Divisi <?= strtoupper(e($user['divisi'])) ?></h6>
        <p class="text-muted small mb-0">Seluruh jadwal shift divisi Anda saat ini sudah terisi penuh.</p>
    </div>
<?php else: ?>
    <div class="row g-3">
        <?php foreach ($openSlots as $os): ?>
        <?php
            $availableCrews = get_available_backup_crews($pdo, $os['tanggal'], $os['divisi'], (int) $os['original_user_id']);
            $availableIds   = array_map(fn($c) => (int) $c['id'], $availableCrews);
            $isOffToday     = in_array((int) $user['id'], $availableIds, true);
        ?>
        <div class="col-12">
            <div class="card-clean p-3 p-md-4 border-warning">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <div>
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                            <span class="fw-bold fs-6"><?= e(tanggal_indo($os['tanggal'], true)) ?> — Shift <?= e($os['nama_shift']) ?> (<?= e(format_jam($os['jam_mulai'])) ?>–<?= e(format_jam($os['jam_selesai'])) ?>)</span>
                            <?php if ((int) $os['is_mendadak'] === 1): ?>
                                <span class="badge bg-danger">Izin Mendadak (&lt; 3 Jam)</span>
                            <?php endif; ?>
                        </div>
                        <div class="small text-muted">
                            Menggantikan: <strong><?= e($os['nama_awal']) ?></strong>
                            <?= $os['alasan'] ? ' &bull; Alasan: <em>"' . e($os['alasan']) . '"</em>' : '' ?>
                        </div>
                    </div>

                    <div>
                        <?php if ((int) $os['kandidat_id'] === (int) $user['id']): ?>
                            <span class="btn btn-outline-success btn-sm disabled"><i class="bi bi-hourglass-split me-1"></i> Menunggu Konfirmasi Manager</span>
                        <?php elseif ($os['kandidat_id']): ?>
                            <span class="badge bg-info text-dark p-2">Diajukan oleh: <?= e($os['nama_kandidat']) ?></span>
                        <?php elseif ($isOffToday): ?>
                            <form method="POST" action="">
                                <input type="hidden" name="action" value="claim_backup">
                                <input type="hidden" name="schedule_id" value="<?= (int) $os['id'] ?>">
                                <button type="submit" class="btn btn-success fw-semibold">
                                    <i class="bi bi-hand-index-thumb-fill me-1"></i> Saya OFF — Siap Ambil Backup Ini
                                </button>
                            </form>
                        <?php else: ?>
                            <span class="badge bg-secondary-subtle text-secondary p-2">Anda sudah terjadwal kerja di hari ini</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
