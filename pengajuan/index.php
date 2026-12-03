<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_login();

$user = current_user();

// Proses persetujuan / penolakan oleh Manager
if ($_SERVER['REQUEST_METHOD'] === 'POST' && is_manager()) {
    $reqId    = (int) ($_POST['request_id'] ?? 0);
    $decision = $_POST['decision'] ?? '';
    $catMgr   = trim($_POST['catatan_manager'] ?? '');

    $stmtReq = $pdo->prepare("
        SELECT sr.*,
               s1.tanggal AS tgl1, s1.divisi AS div1, s1.shift_id AS sh1, s1.current_user_id AS cur1, s1.original_user_id AS orig1,
               sh_a.nama_shift AS nama_sh1,
               s2.tanggal AS tgl2, s2.divisi AS div2, s2.shift_id AS sh2, s2.current_user_id AS cur2, s2.original_user_id AS orig2,
               sh_b.nama_shift AS nama_sh2,
               u_req.nama_lengkap AS nama_pemohon,
               u_tgt.nama_lengkap AS nama_target
        FROM shift_requests sr
        JOIN schedules s1 ON s1.id = sr.schedule_id
        JOIN shifts sh_a ON sh_a.id = s1.shift_id
        JOIN users u_req ON u_req.id = sr.requester_id
        LEFT JOIN schedules s2 ON s2.id = sr.target_schedule_id
        LEFT JOIN shifts sh_b ON sh_b.id = s2.shift_id
        LEFT JOIN users u_tgt ON u_tgt.id = sr.target_user_id
        WHERE sr.id = :id LIMIT 1
    ");
    $stmtReq->execute([':id' => $reqId]);
    $req = $stmtReq->fetch();

    if ($req && in_array($req['status_pengajuan'], ['pending', 'open_backup'], true)) {
        $pdo->beginTransaction();
        try {
            if ($decision === 'approve' && $req['tipe_pengajuan'] === 'tukar' && $req['target_schedule_id']) {
                // Tukarkan current_user_id pada kedua jadwal
                $stmtSwap = $pdo->prepare("UPDATE schedules SET current_user_id = :cu, status_jadwal = 'swapped', catatan = :cat WHERE id = :id");
                $stmtSwap->execute([
                    ':cu'  => $req['target_user_id'],
                    ':cat' => 'Tukar shift resmi: ' . $req['nama_pemohon'] . ' <-> ' . $req['nama_target'],
                    ':id'  => $req['schedule_id'],
                ]);
                $stmtSwap->execute([
                    ':cu'  => $req['requester_id'],
                    ':cat' => 'Tukar shift resmi: ' . $req['nama_target'] . ' <-> ' . $req['nama_pemohon'],
                    ':id'  => $req['target_schedule_id'],
                ]);

                $stmtUpdR = $pdo->prepare("
                    UPDATE shift_requests
                    SET status_pengajuan = 'approved', approved_by = :mgr, approved_at = NOW(), catatan_manager = :cm
                    WHERE id = :id
                ");
                $stmtUpdR->execute([
                    ':mgr' => $user['id'],
                    ':cm'  => $catMgr !== '' ? $catMgr : 'Pertukaran shift disetujui Manager.',
                    ':id'  => $reqId,
                ]);

                // Rekam kedua perubahan ke schedule_logs
                $stmtLog = $pdo->prepare("
                    INSERT INTO schedule_logs
                    (schedule_id, request_id, tanggal_shift, divisi, shift_id, jenis_perubahan, user_awal_id, user_aktual_id, keterangan, created_by)
                    VALUES
                    (:sid, :rid, :ts, :div, :shid, 'tukar_shift', :ua, :uk, :ket, :cb)
                ");
                $stmtLog->execute([
                    ':sid'  => $req['schedule_id'],
                    ':rid'  => $reqId,
                    ':ts'   => $req['tgl1'],
                    ':div'  => $req['div1'],
                    ':shid' => $req['sh1'],
                    ':ua'   => $req['orig1'],
                    ':uk'   => $req['target_user_id'],
                    ':ket'  => 'Tukar shift resmi: ' . $req['nama_pemohon'] . ' digantikan ' . $req['nama_target'] . '.',
                    ':cb'   => $user['id'],
                ]);
                $stmtLog->execute([
                    ':sid'  => $req['target_schedule_id'],
                    ':rid'  => $reqId,
                    ':ts'   => $req['tgl2'],
                    ':div'  => $req['div2'],
                    ':shid' => $req['sh2'],
                    ':ua'   => $req['orig2'],
                    ':uk'   => $req['requester_id'],
                    ':ket'  => 'Tukar shift resmi: ' . $req['nama_target'] . ' digantikan ' . $req['nama_pemohon'] . '.',
                    ':cb'   => $user['id'],
                ]);

                set_flash('success', 'Pertukaran shift antara ' . $req['nama_pemohon'] . ' dan ' . $req['nama_target'] . ' resmi disetujui!');
            } elseif ($decision === 'approve' && $req['tipe_pengajuan'] === 'izin' && $req['target_user_id']) {
                // Setujui kandidat kru yang sudah klik ambil backup
                $stmtFill = $pdo->prepare("UPDATE schedules SET current_user_id = :cu, status_jadwal = 'backup_filled', catatan = :cat WHERE id = :id");
                $stmtFill->execute([
                    ':cu'  => $req['target_user_id'],
                    ':cat' => 'Backup oleh ' . $req['nama_target'] . ' (Menggantikan ' . $req['nama_pemohon'] . ')',
                    ':id'  => $req['schedule_id'],
                ]);

                $stmtUpdR = $pdo->prepare("
                    UPDATE shift_requests
                    SET status_pengajuan = 'approved', approved_by = :mgr, approved_at = NOW(), catatan_manager = :cm
                    WHERE id = :id
                ");
                $stmtUpdR->execute([
                    ':mgr' => $user['id'],
                    ':cm'  => $catMgr !== '' ? $catMgr : 'Backup disetujui Manager.',
                    ':id'  => $reqId,
                ]);

                $stmtLog = $pdo->prepare("
                    INSERT INTO schedule_logs
                    (schedule_id, request_id, tanggal_shift, divisi, shift_id, jenis_perubahan, user_awal_id, user_aktual_id, keterangan, created_by)
                    VALUES
                    (:sid, :rid, :ts, :div, :shid, 'backup_terisi', :ua, :uk, :ket, :cb)
                ");
                $stmtLog->execute([
                    ':sid'  => $req['schedule_id'],
                    ':rid'  => $reqId,
                    ':ts'   => $req['tgl1'],
                    ':div'  => $req['div1'],
                    ':shid' => $req['sh1'],
                    ':ua'   => $req['orig1'],
                    ':uk'   => $req['target_user_id'],
                    ':ket'  => 'Backup Terisi: ' . $req['nama_target'] . ' disetujui menggantikan ' . $req['nama_pemohon'] . '.',
                    ':cb'   => $user['id'],
                ]);

                set_flash('success', 'Kru pengganti (' . $req['nama_target'] . ') berhasil disahkan!');
            } elseif ($decision === 'reject') {
                // Jika izin dibatalkan/ditolak, kembalikan kru asal ke jadwalnya
                if ($req['tipe_pengajuan'] === 'izin') {
                    $stmtRestore = $pdo->prepare("UPDATE schedules SET current_user_id = original_user_id, status_jadwal = 'normal', catatan = NULL WHERE id = :id");
                    $stmtRestore->execute([':id' => $req['schedule_id']]);
                }
                $stmtRej = $pdo->prepare("
                    UPDATE shift_requests
                    SET status_pengajuan = 'rejected', approved_by = :mgr, approved_at = NOW(), catatan_manager = :cm
                    WHERE id = :id
                ");
                $stmtRej->execute([
                    ':mgr' => $user['id'],
                    ':cm'  => $catMgr !== '' ? $catMgr : 'Pengajuan ditolak oleh Manager.',
                    ':id'  => $reqId,
                ]);
                set_flash('info', 'Pengajuan telah ditolak.');
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            set_flash('danger', 'Terjadi kesalahan: ' . $e->getMessage());
        }
    }
    redirect('pengajuan/index.php');
}

// Ambil seluruh daftar pengajuan
$whereCrew = '';
$params = [];
if (!is_manager()) {
    $whereCrew = 'WHERE sr.requester_id = :uid OR sr.target_user_id = :uid2';
    $params = [':uid' => $user['id'], ':uid2' => $user['id']];
}

$stmtList = $pdo->prepare("
    SELECT sr.*,
           s1.tanggal AS tgl_asal, s1.divisi, sh1.nama_shift AS shift_asal, sh1.jam_mulai AS jam_asal,
           s2.tanggal AS tgl_target, sh2.nama_shift AS shift_target,
           u_req.nama_lengkap AS nama_pemohon,
           u_tgt.nama_lengkap AS nama_target,
           u_app.nama_lengkap AS nama_approver
    FROM shift_requests sr
    JOIN schedules s1 ON s1.id = sr.schedule_id
    JOIN shifts sh1 ON sh1.id = s1.shift_id
    JOIN users u_req ON u_req.id = sr.requester_id
    LEFT JOIN schedules s2 ON s2.id = sr.target_schedule_id
    LEFT JOIN shifts sh2 ON sh2.id = s2.shift_id
    LEFT JOIN users u_tgt ON u_tgt.id = sr.target_user_id
    LEFT JOIN users u_app ON u_app.id = sr.approved_by
    {$whereCrew}
    ORDER BY FIELD(sr.status_pengajuan, 'pending', 'open_backup', 'approved', 'rejected'), sr.waktu_pengajuan DESC
");
$stmtList->execute($params);
$requests = $stmtList->fetchAll();

$pageTitle  = is_manager() ? 'Persetujuan Tukar Shift & Pengajuan Izin' : 'Riwayat Tukar Shift & Izin Saya';
$activeMenu = 'pengajuan';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <div>
        <h6 class="fw-bold mb-0"><?= e($pageTitle) ?></h6>
        <small class="text-muted">Seluruh pengajuan perubahan shift tercatat otomatis ke jadwal induk &amp; log audit.</small>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(base_url('pengajuan/izin.php')) ?>" class="btn btn-danger btn-sm">
            <i class="bi bi-exclamation-circle me-1"></i> Form Pengajuan Izin
        </a>
        <?php if (!is_manager()): ?>
        <a href="<?= e(base_url('pengajuan/tukar.php')) ?>" class="btn btn-coffee btn-sm">
            <i class="bi bi-arrow-left-right me-1"></i> Form Tukar Shift
        </a>
        <?php endif; ?>
    </div>
</div>

<div class="card-clean p-3 p-md-4">
    <div class="table-responsive">
        <table class="table table-hover align-middle small mb-0">
            <thead class="table-light">
                <tr>
                    <th>Waktu Pengajuan</th>
                    <th>Pemohon</th>
                    <th>Jenis &amp; Indikator</th>
                    <th>Detail Jadwal Shift</th>
                    <th>Rekan Tukar / Backup</th>
                    <th>Alasan</th>
                    <th>Status / Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($requests)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">Belum ada data pengajuan tukar shift maupun izin.</td></tr>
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
                                <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">Tukar Shift</span>
                            <?php elseif ((int) $r['is_mendadak'] === 1): ?>
                                <span class="badge bg-danger">Izin Mendadak (&lt; 3 Jam)</span>
                                <div class="text-danger mt-1" style="font-size:0.72rem;">Selisih: <?= (int) $r['selisih_menit'] ?> menit</div>
                            <?php else: ?>
                                <span class="badge bg-secondary-subtle text-dark">Izin Terencana</span>
                                <div class="text-muted mt-1" style="font-size:0.72rem;">H-<?= intdiv((int) $r['selisih_menit'], 60) ?> jam</div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div><strong><?= e(tanggal_indo($r['tgl_asal'])) ?></strong> &bull; <?= e($r['shift_asal']) ?></div>
                            <?php if ($r['tipe_pengajuan'] === 'tukar' && $r['tgl_target']): ?>
                                <div class="text-primary mt-1">
                                    &harr; Tukar dgn: <strong><?= e(tanggal_indo($r['tgl_target'])) ?></strong> &bull; <?= e($r['shift_target']) ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($r['nama_target']): ?>
                                <span class="fw-semibold text-success"><?= e($r['nama_target']) ?></span>
                            <?php else: ?>
                                <a href="<?= e(base_url('pengajuan/backup.php')) ?>" class="badge bg-warning text-dark text-decoration-none">
                                    Pilih di Bursa Backup &rarr;
                                </a>
                            <?php endif; ?>
                        </td>
                        <td style="max-width: 220px;"><?= e($r['alasan']) ?></td>
                        <td>
                            <?php if ($r['status_pengajuan'] === 'approved'): ?>
                                <span class="badge bg-success">Disetujui</span>
                                <?php if ($r['catatan_manager']): ?>
                                    <div class="text-muted mt-1" style="font-size:0.72rem;"><?= e($r['catatan_manager']) ?></div>
                                <?php endif; ?>
                            <?php elseif ($r['status_pengajuan'] === 'rejected'): ?>
                                <span class="badge bg-secondary">Ditolak</span>
                            <?php elseif (is_manager()): ?>
                                <?php if ($r['tipe_pengajuan'] === 'izin' && !$r['target_user_id']): ?>
                                    <div class="d-flex flex-column gap-1">
                                        <a href="<?= e(base_url('pengajuan/backup.php')) ?>" class="btn btn-warning btn-sm py-1">Tetapkan Backup</a>
                                        <form method="POST" action="" onsubmit="return confirm('Batalkan izin dan kembalikan kru ke jadwal semula?');">
                                            <input type="hidden" name="request_id" value="<?= (int) $r['id'] ?>">
                                            <input type="hidden" name="decision" value="reject">
                                            <button type="submit" class="btn btn-outline-secondary btn-sm py-0 w-100">Tolak Izin</button>
                                        </form>
                                    </div>
                                <?php else: ?>
                                    <form method="POST" action="" class="d-flex flex-column gap-1">
                                        <input type="hidden" name="request_id" value="<?= (int) $r['id'] ?>">
                                        <input type="text" name="catatan_manager" class="form-control form-control-sm" placeholder="Catatan (opsional)">
                                        <div class="d-flex gap-1">
                                            <button type="submit" name="decision" value="approve" class="btn btn-success btn-sm flex-grow-1">Setujui</button>
                                            <button type="submit" name="decision" value="reject" class="btn btn-outline-danger btn-sm">Tolak</button>
                                        </div>
                                    </form>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="badge bg-primary">Menunggu Manager</span>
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
