<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_manager();

$user = current_user();

// Aksi 1: Penetapan langsung kru pengganti pada slot Open Backup
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'assign_backup') {
    $scheduleId = (int) ($_POST['schedule_id'] ?? 0);
    $backupUid  = (int) ($_POST['backup_user_id'] ?? 0);

    $stmtSlot = $pdo->prepare("
        SELECT s.*, sh.nama_shift, u_orig.nama_lengkap AS nama_awal, sr.id AS request_id
        FROM schedules s
        JOIN shifts sh ON sh.id = s.shift_id
        JOIN users u_orig ON u_orig.id = s.original_user_id
        LEFT JOIN shift_requests sr ON sr.schedule_id = s.id AND sr.tipe_pengajuan = 'izin'
        WHERE s.id = :id AND s.status_jadwal = 'open_backup'
        ORDER BY sr.id DESC LIMIT 1
    ");
    $stmtSlot->execute([':id' => $scheduleId]);
    $slot = $stmtSlot->fetch();

    $stmtCrew = $pdo->prepare("SELECT id, nama_lengkap, divisi FROM users WHERE id = :id AND is_active = 1 LIMIT 1");
    $stmtCrew->execute([':id' => $backupUid]);
    $chosenCrew = $stmtCrew->fetch();

    if ($slot && $chosenCrew && $chosenCrew['divisi'] === $slot['divisi']) {
        $pdo->beginTransaction();
        try {
            $catatanBaru = 'Backup oleh ' . $chosenCrew['nama_lengkap'] . ' (Menggantikan ' . $slot['nama_awal'] . ')';
            $pdo->prepare("UPDATE schedules SET current_user_id = :cuid, status_jadwal = 'backup_filled', catatan = :cat WHERE id = :sid")
                ->execute([':cuid' => $backupUid, ':cat' => $catatanBaru, ':sid' => $scheduleId]);

            if ($slot['request_id']) {
                $pdo->prepare("UPDATE shift_requests SET target_user_id = :cuid, status_pengajuan = 'approved', approved_by = :mgr, approved_at = NOW(), catatan_manager = :cm WHERE id = :rid")
                    ->execute([':cuid' => $backupUid, ':mgr' => $user['id'], ':cm' => 'Disetujui & digantikan oleh ' . $chosenCrew['nama_lengkap'], ':rid' => $slot['request_id']]);
            }

            $pdo->prepare("
                INSERT INTO schedule_logs (schedule_id, request_id, tanggal_shift, divisi, shift_id, jenis_perubahan, user_awal_id, user_aktual_id, keterangan, created_by)
                VALUES (:sid, :rid, :ts, :div, :shid, 'backup_terisi', :ua, :uk, :ket, :cb)
            ")->execute([
                ':sid' => $scheduleId, ':rid' => $slot['request_id'] ?: null, ':ts' => $slot['tanggal'],
                ':div' => $slot['divisi'], ':shid' => $slot['shift_id'], ':ua' => $slot['original_user_id'], ':uk' => $backupUid,
                ':ket' => 'Backup Terisi: ' . $chosenCrew['nama_lengkap'] . ' resmi menggantikan ' . $slot['nama_awal'] . ' pada shift ' . $slot['nama_shift'] . '.',
                ':cb'  => $user['id'],
            ]);

            $pdo->commit();
            set_flash('success', 'Kru pengganti (' . $chosenCrew['nama_lengkap'] . ') resmi ditetapkan ke jadwal!');
        } catch (Throwable $e) {
            $pdo->rollBack();
            set_flash('danger', 'Gagal menetapkan kru pengganti: ' . $e->getMessage());
        }
    }
    redirect('manager/approval.php');
}

// Aksi 2: Persetujuan / Penolakan permohonan Tukar Shift atau Izin
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'decide_request') {
    $reqId    = (int) ($_POST['request_id'] ?? 0);
    $decision = $_POST['decision'] ?? '';
    $catMgr   = trim($_POST['catatan_manager'] ?? '');

    $stmtReq = $pdo->prepare("
        SELECT sr.*,
               s1.tanggal AS tgl1, s1.divisi AS div1, s1.shift_id AS sh1, s1.original_user_id AS orig1,
               s2.tanggal AS tgl2, s2.divisi AS div2, s2.shift_id AS sh2, s2.original_user_id AS orig2,
               u_req.nama_lengkap AS nama_pemohon,
               u_tgt.nama_lengkap AS nama_target
        FROM shift_requests sr
        JOIN schedules s1 ON s1.id = sr.schedule_id
        JOIN users u_req ON u_req.id = sr.requester_id
        LEFT JOIN schedules s2 ON s2.id = sr.target_schedule_id
        LEFT JOIN users u_tgt ON u_tgt.id = sr.target_user_id
        WHERE sr.id = :id LIMIT 1
    ");
    $stmtReq->execute([':id' => $reqId]);
    $req = $stmtReq->fetch();

    if ($req && in_array($req['status_pengajuan'], ['pending', 'open_backup'], true)) {
        $pdo->beginTransaction();
        try {
            if ($decision === 'approve' && $req['tipe_pengajuan'] === 'tukar' && $req['target_schedule_id']) {
                $stmtSwap = $pdo->prepare("UPDATE schedules SET current_user_id = :cu, status_jadwal = 'swapped', catatan = :cat WHERE id = :id");
                $stmtSwap->execute([':cu' => $req['target_user_id'], ':cat' => 'Tukar shift: ' . $req['nama_pemohon'] . ' <-> ' . $req['nama_target'], ':id' => $req['schedule_id']]);
                $stmtSwap->execute([':cu' => $req['requester_id'], ':cat' => 'Tukar shift: ' . $req['nama_target'] . ' <-> ' . $req['nama_pemohon'], ':id' => $req['target_schedule_id']]);

                $pdo->prepare("UPDATE shift_requests SET status_pengajuan = 'approved', approved_by = :mgr, approved_at = NOW(), catatan_manager = :cm WHERE id = :id")
                    ->execute([':mgr' => $user['id'], ':cm' => $catMgr ?: 'Pertukaran shift disetujui Manager.', ':id' => $reqId]);

                $stmtLog = $pdo->prepare("
                    INSERT INTO schedule_logs (schedule_id, request_id, tanggal_shift, divisi, shift_id, jenis_perubahan, user_awal_id, user_aktual_id, keterangan, created_by)
                    VALUES (:sid, :rid, :ts, :div, :shid, 'tukar_shift', :ua, :uk, :ket, :cb)
                ");
                $stmtLog->execute([':sid' => $req['schedule_id'], ':rid' => $reqId, ':ts' => $req['tgl1'], ':div' => $req['div1'], ':shid' => $req['sh1'], ':ua' => $req['orig1'], ':uk' => $req['target_user_id'], ':ket' => 'Tukar shift resmi: ' . $req['nama_pemohon'] . ' digantikan ' . $req['nama_target'] . '.', ':cb' => $user['id']]);
                $stmtLog->execute([':sid' => $req['target_schedule_id'], ':rid' => $reqId, ':ts' => $req['tgl2'], ':div' => $req['div2'], ':shid' => $req['sh2'], ':ua' => $req['orig2'], ':uk' => $req['requester_id'], ':ket' => 'Tukar shift resmi: ' . $req['nama_target'] . ' digantikan ' . $req['nama_pemohon'] . '.', ':cb' => $user['id']]);

                set_flash('success', 'Pertukaran shift berhasil disetujui!');
            } elseif ($decision === 'approve' && $req['tipe_pengajuan'] === 'izin' && $req['target_user_id']) {
                $pdo->prepare("UPDATE schedules SET current_user_id = :cu, status_jadwal = 'backup_filled', catatan = :cat WHERE id = :id")
                    ->execute([':cu' => $req['target_user_id'], ':cat' => 'Backup oleh ' . $req['nama_target'], ':id' => $req['schedule_id']]);
                $pdo->prepare("UPDATE shift_requests SET status_pengajuan = 'approved', approved_by = :mgr, approved_at = NOW(), catatan_manager = :cm WHERE id = :id")
                    ->execute([':mgr' => $user['id'], ':cm' => $catMgr ?: 'Backup disetujui Manager.', ':id' => $reqId]);
                $pdo->prepare("
                    INSERT INTO schedule_logs (schedule_id, request_id, tanggal_shift, divisi, shift_id, jenis_perubahan, user_awal_id, user_aktual_id, keterangan, created_by)
                    VALUES (:sid, :rid, :ts, :div, :shid, 'backup_terisi', :ua, :uk, :ket, :cb)
                ")->execute([':sid' => $req['schedule_id'], ':rid' => $reqId, ':ts' => $req['tgl1'], ':div' => $req['div1'], ':shid' => $req['sh1'], ':ua' => $req['orig1'], ':uk' => $req['target_user_id'], ':ket' => 'Backup Terisi: ' . $req['nama_target'] . ' menggantikan ' . $req['nama_pemohon'] . '.', ':cb' => $user['id']]);

                set_flash('success', 'Kru pengganti (' . $req['nama_target'] . ') resmi disahkan!');
            } elseif ($decision === 'reject') {
                if ($req['tipe_pengajuan'] === 'izin') {
                    $pdo->prepare("UPDATE schedules SET current_user_id = original_user_id, status_jadwal = 'normal', catatan = NULL WHERE id = :id")
                        ->execute([':id' => $req['schedule_id']]);
                }
                $pdo->prepare("UPDATE shift_requests SET status_pengajuan = 'rejected', approved_by = :mgr, approved_at = NOW(), catatan_manager = :cm WHERE id = :id")
                    ->execute([':mgr' => $user['id'], ':cm' => $catMgr ?: 'Pengajuan ditolak oleh Manager.', ':id' => $reqId]);
                set_flash('info', 'Pengajuan telah ditolak.');
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            set_flash('danger', 'Terjadi kesalahan: ' . $e->getMessage());
        }
    }
    redirect('manager/approval.php');
}

// Ambil seluruh slot Open Backup
$openSlots = $pdo->query("
    SELECT s.*, sh.nama_shift, sh.jam_mulai, sh.jam_selesai,
           u_orig.nama_lengkap AS nama_awal,
           sr.alasan, sr.selisih_menit, sr.is_mendadak,
           sr.target_user_id AS kandidat_id, u_kand.nama_lengkap AS nama_kandidat
    FROM schedules s
    JOIN shifts sh ON sh.id = s.shift_id
    JOIN users u_orig ON u_orig.id = s.original_user_id
    LEFT JOIN shift_requests sr ON sr.schedule_id = s.id AND sr.tipe_pengajuan = 'izin'
    LEFT JOIN users u_kand ON u_kand.id = sr.target_user_id
    WHERE s.status_jadwal = 'open_backup'
    ORDER BY s.tanggal ASC, sh.urutan ASC
")->fetchAll();

// Ambil seluruh permohonan izin & tukar shift
$requests = $pdo->query("
    SELECT sr.*,
           s1.tanggal AS tgl_asal, s1.divisi, sh1.nama_shift AS shift_asal,
           s2.tanggal AS tgl_target, sh2.nama_shift AS shift_target,
           u_req.nama_lengkap AS nama_pemohon,
           u_tgt.nama_lengkap AS nama_target
    FROM shift_requests sr
    JOIN schedules s1 ON s1.id = sr.schedule_id
    JOIN shifts sh1 ON sh1.id = s1.shift_id
    JOIN users u_req ON u_req.id = sr.requester_id
    LEFT JOIN schedules s2 ON s2.id = sr.target_schedule_id
    LEFT JOIN shifts sh2 ON sh2.id = s2.shift_id
    LEFT JOIN users u_tgt ON u_tgt.id = sr.target_user_id
    ORDER BY FIELD(sr.status_pengajuan, 'pending', 'open_backup', 'approved', 'rejected'), sr.waktu_pengajuan DESC
")->fetchAll();

$pageTitle  = 'Pusat Persetujuan (Approval) & Penetapan Kru Backup';
$activeMenu = 'mgr_approval';
require_once __DIR__ . '/../includes/header.php';
?>

<!-- Bagian 1: Penetapan Pengganti untuk Slot Open Backup (Rekomendasi Kru OFF) -->
<?php if (!empty($openSlots)): ?>
<div class="card-clean p-3 p-md-4 mb-4 border-danger">
    <h6 class="fw-bold text-danger mb-3"><i class="bi bi-lightning-charge-fill me-1"></i> Slot Shift Kosong — Pilih Kru Pengganti yang Sedang OFF</h6>
    <div class="d-flex flex-column gap-3">
        <?php foreach ($openSlots as $os): ?>
        <?php $availableCrews = get_available_backup_crews($pdo, $os['tanggal'], $os['divisi'], (int) $os['original_user_id']); ?>
        <div class="border rounded-3 p-3 bg-light">
            <div class="row g-3 align-items-center">
                <div class="col-12 col-lg-7">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <span class="badge bg-dark text-uppercase">Divisi <?= e($os['divisi']) ?></span>
                        <strong><?= e(tanggal_indo($os['tanggal'], true)) ?> — Shift <?= e($os['nama_shift']) ?> (<?= e(format_jam($os['jam_mulai'])) ?>–<?= e(format_jam($os['jam_selesai'])) ?>)</strong>
                        <?php if ((int) $os['is_mendadak'] === 1): ?>
                            <span class="badge bg-danger">Izin Mendadak (&lt; 3 Jam / H-<?= (int) $os['selisih_menit'] ?> mnt)</span>
                        <?php endif; ?>
                    </div>
                    <div class="small text-muted mb-2">Kru Izin: <strong><?= e($os['nama_awal']) ?></strong> <?= $os['alasan'] ? '&bull; <em>"' . e($os['alasan']) . '"</em>' : '' ?></div>
                    <div class="small">
                        <span class="fw-semibold text-secondary">Kru <?= strtoupper(e($os['divisi'])) ?> yang OFF hari itu:</span>
                        <?php foreach ($availableCrews as $ac): ?>
                            <span class="badge bg-white text-dark border me-1"><?= e($ac['nama_lengkap']) ?> (<?= e($ac['no_kontak'] ?: '-') ?>)</span>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="col-12 col-lg-5">
                    <form method="POST" action="" class="d-flex gap-2">
                        <input type="hidden" name="action" value="assign_backup">
                        <input type="hidden" name="schedule_id" value="<?= (int) $os['id'] ?>">
                        <select name="backup_user_id" class="form-select form-select-sm" required>
                            <option value="">-- Pilih Kru OFF Pengganti --</option>
                            <?php foreach ($availableCrews as $ac): ?>
                                <option value="<?= (int) $ac['id'] ?>" <?= (int) $os['kandidat_id'] === (int) $ac['id'] ? 'selected' : '' ?>>
                                    <?= e($ac['nama_lengkap']) ?> <?= (int) $os['kandidat_id'] === (int) $ac['id'] ? '(Bersedia Backup)' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-success btn-sm flex-shrink-0 fw-semibold">Tetapkan</button>
                    </form>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- Bagian 2: Daftar Seluruh Permohonan Tukar Shift & Izin -->
<div class="card-clean p-3 p-md-4">
    <h6 class="fw-bold mb-3"><i class="bi bi-check2-square me-1"></i> Daftar Seluruh Permohonan Tukar Shift &amp; Izin Kru</h6>
    <div class="table-responsive">
        <table class="table table-hover align-middle small mb-0">
            <thead class="table-light">
                <tr>
                    <th>Waktu Pengajuan</th>
                    <th>Kru Pemohon</th>
                    <th>Jenis &amp; Indikator</th>
                    <th>Detail Jadwal Shift</th>
                    <th>Rekan / Pengganti</th>
                    <th>Alasan</th>
                    <th>Keputusan Manager</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($requests)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">Belum ada data pengajuan.</td></tr>
                <?php else: ?>
                    <?php foreach ($requests as $r): ?>
                    <tr>
                        <td><?= e(date('d M Y H:i', strtotime($r['waktu_pengajuan']))) ?></td>
                        <td>
                            <div class="fw-semibold"><?= e($r['nama_pemohon']) ?></div>
                            <span class="badge bg-light text-dark border text-uppercase"><?= e($r['divisi']) ?></span>
                        </td>
                        <td>
                            <?php if ($r['tipe_pengajuan'] === 'tukar'): ?>
                                <span class="badge bg-info-subtle text-info-emphasis border">Tukar Shift</span>
                            <?php elseif ((int) $r['is_mendadak'] === 1): ?>
                                <span class="badge bg-danger">Izin Mendadak (&lt; 3 Jam)</span>
                                <div class="text-danger mt-1" style="font-size:0.72rem;">Selisih: <?= (int) $r['selisih_menit'] ?> menit</div>
                            <?php else: ?>
                                <span class="badge bg-secondary-subtle text-dark">Izin Terencana</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <strong><?= e(tanggal_indo($r['tgl_asal'])) ?></strong> &bull; <?= e($r['shift_asal']) ?>
                            <?php if ($r['tgl_target']): ?>
                                <div class="text-primary mt-1">&harr; Tukar dgn: <strong><?= e(tanggal_indo($r['tgl_target'])) ?></strong> &bull; <?= e($r['shift_target']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?= $r['nama_target'] ? '<strong class="text-success">' . e($r['nama_target']) . '</strong>' : '<span class="text-danger">Pilih di panel atas</span>' ?></td>
                        <td style="max-width: 210px;"><?= e($r['alasan']) ?></td>
                        <td>
                            <?php if ($r['status_pengajuan'] === 'approved'): ?>
                                <span class="badge bg-success">Disetujui</span>
                                <?php if ($r['catatan_manager']): ?><div class="text-muted mt-1" style="font-size:0.72rem;"><?= e($r['catatan_manager']) ?></div><?php endif; ?>
                            <?php elseif ($r['status_pengajuan'] === 'rejected'): ?>
                                <span class="badge bg-secondary">Ditolak</span>
                            <?php else: ?>
                                <form method="POST" action="" class="d-flex flex-column gap-1">
                                    <input type="hidden" name="action" value="decide_request">
                                    <input type="hidden" name="request_id" value="<?= (int) $r['id'] ?>">
                                    <input type="text" name="catatan_manager" class="form-control form-control-sm" placeholder="Catatan (opsional)">
                                    <div class="d-flex gap-1">
                                        <?php if ($r['target_user_id']): ?>
                                            <button type="submit" name="decision" value="approve" class="btn btn-success btn-sm flex-grow-1">Setujui</button>
                                        <?php endif; ?>
                                        <button type="submit" name="decision" value="reject" class="btn btn-outline-danger btn-sm flex-grow-1">Tolak / Batal</button>
                                    </div>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
