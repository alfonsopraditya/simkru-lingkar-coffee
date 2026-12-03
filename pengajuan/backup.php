<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_login();

$user = current_user();

// Proses klaim backup oleh Kru yang sedang OFF atau penunjukan langsung oleh Manager
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action     = $_POST['action'] ?? '';
    $scheduleId = (int) ($_POST['schedule_id'] ?? 0);

    $stmtSlot = $pdo->prepare("
        SELECT s.*, sh.nama_shift, u_orig.nama_lengkap AS nama_awal,
               sr.id AS request_id, sr.target_user_id AS kandidat_id
        FROM schedules s
        JOIN shifts sh ON sh.id = s.shift_id
        JOIN users u_orig ON u_orig.id = s.original_user_id
        LEFT JOIN shift_requests sr ON sr.schedule_id = s.id AND sr.tipe_pengajuan = 'izin'
        WHERE s.id = :id AND s.status_jadwal = 'open_backup'
        ORDER BY sr.id DESC
        LIMIT 1
    ");
    $stmtSlot->execute([':id' => $scheduleId]);
    $slot = $stmtSlot->fetch();

    if (!$slot) {
        set_flash('danger', 'Slot backup tidak ditemukan atau sudah terisi.');
        redirect('pengajuan/backup.php');
    }

    // Aksi 1: Kru satu divisi yang sedang OFF mengajukan diri mengambil backup
    if ($action === 'claim_backup' && !is_manager()) {
        if ($user['divisi'] !== $slot['divisi']) {
            set_flash('danger', 'Anda hanya dapat mengambil shift backup sesuai divisi Anda.');
            redirect('pengajuan/backup.php');
        }
        $offCrews = get_available_backup_crews($pdo, $slot['tanggal'], $slot['divisi'], (int) $slot['original_user_id']);
        $offIds   = array_map(fn($c) => (int) $c['id'], $offCrews);

        if (!in_array((int) $user['id'], $offIds, true)) {
            set_flash('danger', 'Anda sudah memiliki jadwal aktif pada tanggal tersebut sehingga tidak dapat mengambil backup.');
            redirect('pengajuan/backup.php');
        }

        if ($slot['request_id']) {
            $stmtClaim = $pdo->prepare("UPDATE shift_requests SET target_user_id = :uid, status_pengajuan = 'pending' WHERE id = :rid");
            $stmtClaim->execute([':uid' => $user['id'], ':rid' => $slot['request_id']]);
        }
        set_flash('success', 'Kesediaan Anda mengambil shift backup telah tercatat! Menunggu konfirmasi akhir Manager.');
        redirect('pengajuan/backup.php');
    }

    // Aksi 2: Manager menetapkan langsung kru pengganti (baik yang mengajukan diri maupun pilihan dari kru OFF)
    if ($action === 'assign_backup' && is_manager()) {
        $backupUid = (int) ($_POST['backup_user_id'] ?? 0);
        if ($backupUid <= 0) {
            set_flash('warning', 'Pilih kru pengganti terlebih dahulu.');
            redirect('pengajuan/backup.php');
        }

        $stmtCrew = $pdo->prepare("SELECT id, nama_lengkap, divisi FROM users WHERE id = :id AND is_active = 1 LIMIT 1");
        $stmtCrew->execute([':id' => $backupUid]);
        $chosenCrew = $stmtCrew->fetch();

        if (!$chosenCrew || $chosenCrew['divisi'] !== $slot['divisi']) {
            set_flash('danger', 'Kru pengganti harus berasal dari divisi yang sama.');
            redirect('pengajuan/backup.php');
        }

        $pdo->beginTransaction();
        try {
            $catatanBaru = 'Backup oleh ' . $chosenCrew['nama_lengkap'] . ' (Menggantikan ' . $slot['nama_awal'] . ')';
            $stmtUpdS = $pdo->prepare("
                UPDATE schedules
                SET current_user_id = :cuid, status_jadwal = 'backup_filled', catatan = :cat
                WHERE id = :sid
            ");
            $stmtUpdS->execute([
                ':cuid' => $backupUid,
                ':cat'  => $catatanBaru,
                ':sid'  => $scheduleId,
            ]);

            if ($slot['request_id']) {
                $stmtUpdR = $pdo->prepare("
                    UPDATE shift_requests
                    SET target_user_id = :cuid, status_pengajuan = 'approved', approved_by = :mgr,
                        approved_at = NOW(), catatan_manager = :cm
                    WHERE id = :rid
                ");
                $stmtUpdR->execute([
                    ':cuid' => $backupUid,
                    ':mgr'  => $user['id'],
                    ':cm'   => 'Disetujui & digantikan oleh ' . $chosenCrew['nama_lengkap'],
                    ':rid'  => $slot['request_id'],
                ]);
            }

            $stmtLog = $pdo->prepare("
                INSERT INTO schedule_logs
                (schedule_id, request_id, tanggal_shift, divisi, shift_id, jenis_perubahan, user_awal_id, user_aktual_id, keterangan, created_by)
                VALUES
                (:sid, :rid, :ts, :div, :shid, 'backup_terisi', :ua, :uk, :ket, :cb)
            ");
            $stmtLog->execute([
                ':sid'  => $scheduleId,
                ':rid'  => $slot['request_id'] ?: null,
                ':ts'   => $slot['tanggal'],
                ':div'  => $slot['divisi'],
                ':shid' => $slot['shift_id'],
                ':ua'   => $slot['original_user_id'],
                ':uk'   => $backupUid,
                ':ket'  => 'Backup Terisi: ' . $chosenCrew['nama_lengkap'] . ' resmi menggantikan ' . $slot['nama_awal'] . ' pada shift ' . $slot['nama_shift'] . '.',
                ':cb'   => $user['id'],
            ]);

            $pdo->commit();
            set_flash('success', 'Kru pengganti (' . $chosenCrew['nama_lengkap'] . ') berhasil ditetapkan ke jadwal resmi!');
        } catch (Throwable $e) {
            $pdo->rollBack();
            set_flash('danger', 'Gagal menetapkan kru pengganti: ' . $e->getMessage());
        }
        redirect('pengajuan/backup.php');
    }
}

// Ambil seluruh slot yang sedang open_backup
$stmtOpen = $pdo->query("
    SELECT s.*, sh.nama_shift, sh.jam_mulai, sh.jam_selesai,
           u_orig.nama_lengkap AS nama_awal,
           sr.id AS request_id, sr.alasan, sr.waktu_pengajuan, sr.selisih_menit, sr.is_mendadak,
           sr.target_user_id AS kandidat_id, u_kand.nama_lengkap AS nama_kandidat
    FROM schedules s
    JOIN shifts sh ON sh.id = s.shift_id
    JOIN users u_orig ON u_orig.id = s.original_user_id
    LEFT JOIN shift_requests sr ON sr.schedule_id = s.id AND sr.tipe_pengajuan = 'izin'
    LEFT JOIN users u_kand ON u_kand.id = sr.target_user_id
    WHERE s.status_jadwal = 'open_backup'
    ORDER BY s.tanggal ASC, sh.urutan ASC
");
$openSlots = $stmtOpen->fetchAll();

$pageTitle  = 'Bursa Shift Kosong & Rekomendasi Kru OFF (Open Backup)';
$activeMenu = 'backup';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="card-clean p-3 p-md-4 mb-4">
    <h6 class="fw-bold mb-1"><i class="bi bi-lightning-charge-fill text-danger me-1"></i> Bursa Pencarian Kru Pengganti (Open Backup)</h6>
    <p class="text-muted small mb-0">
        Halaman ini menampilkan slot shift yang ditinggalkan kru karena izin, lengkap dengan <strong>daftar kru aktif satu divisi yang sedang OFF (libur)</strong> pada hari tersebut agar pencarian pengganti tidak lagi membingungkan di grup WhatsApp.
    </p>
</div>

<?php if (empty($openSlots)): ?>
    <div class="card-clean p-5 text-center">
        <i class="bi bi-check-circle-fill text-success fs-1"></i>
        <h6 class="fw-bold mt-3 mb-1">Seluruh Slot Shift Terisi Penuh!</h6>
        <p class="text-muted small mb-0">Tidak ada slot shift kosong yang sedang menunggu kru pengganti saat ini.</p>
    </div>
<?php else: ?>
    <div class="row g-3">
        <?php foreach ($openSlots as $os): ?>
        <?php
            $availableCrews = get_available_backup_crews($pdo, $os['tanggal'], $os['divisi'], (int) $os['original_user_id']);
            $availableIds   = array_map(fn($c) => (int) $c['id'], $availableCrews);
            $canClaim       = !is_manager() && $user['divisi'] === $os['divisi'] && in_array((int) $user['id'], $availableIds, true);
        ?>
        <div class="col-12">
            <div class="card-clean p-3 p-md-4 border-danger border-opacity-50">
                <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3 pb-2 border-bottom">
                    <div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="badge bg-dark text-uppercase">Divisi <?= e($os['divisi']) ?></span>
                            <span class="fw-bold fs-6"><?= e(tanggal_indo($os['tanggal'], true)) ?> — Shift <?= e($os['nama_shift']) ?> (<?= e(format_jam($os['jam_mulai'])) ?>–<?= e(format_jam($os['jam_selesai'])) ?>)</span>
                            <?php if ((int) $os['is_mendadak'] === 1): ?>
                                <span class="badge bg-danger"><i class="bi bi-alarm me-1"></i>IZIN MENDADAK (&lt; 3 Jam / H-<?= (int) $os['selisih_menit'] ?> mnt)</span>
                            <?php else: ?>
                                <span class="badge bg-secondary">Izin Terencana</span>
                            <?php endif; ?>
                        </div>
                        <div class="small text-muted mt-1">
                            Kru Asal: <strong><?= e($os['nama_awal']) ?></strong>
                            <?php if ($os['alasan']): ?>
                                &bull; Alasan: <em>"<?= e($os['alasan']) ?>"</em>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ($os['kandidat_id']): ?>
                        <span class="badge bg-info text-dark p-2">
                            <i class="bi bi-hand-thumbs-up-fill me-1"></i> <?= e($os['nama_kandidat']) ?> bersedia mem-backup!
                        </span>
                    <?php endif; ?>
                </div>

                <div class="row g-3 align-items-center">
                    <div class="col-12 col-lg-7">
                        <div class="small fw-semibold mb-2 text-secondary">
                            <i class="bi bi-person-check me-1"></i> Rekomendasi Kru Divisi <?= strtoupper(e($os['divisi'])) ?> yang Sedang OFF pada <?= e(tanggal_indo($os['tanggal'])) ?>:
                        </div>
                        <?php if (empty($availableCrews)): ?>
                            <div class="small text-danger">Seluruh kru divisi <?= e($os['divisi']) ?> sudah memiliki jadwal pada hari ini.</div>
                        <?php else: ?>
                            <div class="d-flex flex-wrap gap-2">
                                <?php foreach ($availableCrews as $ac): ?>
                                    <div class="border rounded-3 px-3 py-2 bg-light small">
                                        <div class="fw-semibold">
                                            <?= e($ac['nama_lengkap']) ?>
                                            <span class="badge bg-white text-secondary border ms-1"><?= $ac['status_kerja'] === 'fulltime' ? 'FT' : 'PT' ?></span>
                                        </div>
                                        <?php if ($ac['no_kontak']): ?>
                                            <div class="text-muted" style="font-size:0.74rem;"><i class="bi bi-telephone me-1"></i><?= e($ac['no_kontak']) ?></div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="col-12 col-lg-5">
                        <?php if (is_manager()): ?>
                            <form method="POST" action="" class="bg-light border rounded-3 p-3">
                                <input type="hidden" name="action" value="assign_backup">
                                <input type="hidden" name="schedule_id" value="<?= (int) $os['id'] ?>">
                                <label class="form-label small fw-semibold mb-1">Tetapkan Kru Pengganti Resmi:</label>
                                <div class="d-flex gap-2">
                                    <select name="backup_user_id" class="form-select form-select-sm" required>
                                        <option value="">-- Pilih Kru OFF --</option>
                                        <?php foreach ($availableCrews as $ac): ?>
                                            <option value="<?= (int) $ac['id'] ?>" <?= (int) $os['kandidat_id'] === (int) $ac['id'] ? 'selected' : '' ?>>
                                                <?= e($ac['nama_lengkap']) ?> <?= (int) $os['kandidat_id'] === (int) $ac['id'] ? '(Mengajukan Diri)' : '' ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="btn btn-success btn-sm flex-shrink-0 fw-semibold">
                                        <i class="bi bi-check-lg me-1"></i> Simpan
                                    </button>
                                </div>
                            </form>
                        <?php elseif ($canClaim): ?>
                            <form method="POST" action="" class="text-lg-end">
                                <input type="hidden" name="action" value="claim_backup">
                                <input type="hidden" name="schedule_id" value="<?= (int) $os['id'] ?>">
                                <?php if ((int) $os['kandidat_id'] === (int) $user['id']): ?>
                                    <span class="btn btn-outline-success btn-sm disabled"><i class="bi bi-hourglass-split me-1"></i> Menunggu Konfirmasi Manager</span>
                                <?php else: ?>
                                    <button type="submit" class="btn btn-success fw-semibold">
                                        <i class="bi bi-hand-index-thumb-fill me-1"></i> Saya OFF — Siap Ambil Shift Backup Ini
                                    </button>
                                <?php endif; ?>
                            </form>
                        <?php else: ?>
                            <div class="small text-muted text-lg-end">
                                <?php if ($user['divisi'] !== $os['divisi']): ?>
                                    Khusus kru Divisi <?= strtoupper(e($os['divisi'])) ?>.
                                <?php else: ?>
                                    Anda sudah memiliki jadwal kerja pada tanggal ini.
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
