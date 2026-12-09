<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_crew();

$user          = current_user();
$preselectedId = isset($_GET['schedule_id']) ? (int) $_GET['schedule_id'] : 0;

// Batalkan permohonan tukar shift yang masih pending milik kru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel_swap') {
    $cancelId = (int) ($_POST['request_id'] ?? 0);
    $stmtDel  = $pdo->prepare("DELETE FROM shift_requests WHERE id = :id AND requester_id = :uid AND tipe_pengajuan = 'tukar' AND status_pengajuan = 'pending'");
    $stmtDel->execute([':id' => $cancelId, ':uid' => $user['id']]);
    set_flash('info', 'Permohonan tukar shift berhasil dibatalkan.');
    redirect('crew/tukar.php');
}

$stmtMine = $pdo->prepare("
    SELECT s.*, sh.nama_shift, sh.jam_mulai, sh.jam_selesai
    FROM schedules s
    JOIN shifts sh ON sh.id = s.shift_id
    WHERE s.current_user_id = :uid
      AND s.tanggal >= CURDATE()
      AND s.status_jadwal NOT IN ('open_backup', 'leave_unfilled')
    ORDER BY s.tanggal ASC, sh.urutan ASC
");
$stmtMine->execute([':uid' => $user['id']]);
$mySchedules = $stmtMine->fetchAll();

$stmtPeers = $pdo->prepare("
    SELECT s.*, sh.nama_shift, sh.jam_mulai, sh.jam_selesai, u.nama_lengkap AS nama_rekan
    FROM schedules s
    JOIN shifts sh ON sh.id = s.shift_id
    JOIN users u ON u.id = s.current_user_id
    WHERE s.divisi = :divisi
      AND s.current_user_id IS NOT NULL
      AND s.current_user_id != :uid
      AND s.tanggal >= CURDATE()
      AND s.status_jadwal NOT IN ('open_backup', 'leave_unfilled')
    ORDER BY s.tanggal ASC, sh.urutan ASC
");
$stmtPeers->execute([':divisi' => $user['divisi'], ':uid' => $user['id']]);
$peerSchedules = $stmtPeers->fetchAll();

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? 'create_swap') === 'create_swap') {
    $mySchedId     = (int) ($_POST['schedule_id'] ?? 0);
    $targetSchedId = (int) ($_POST['target_schedule_id'] ?? 0);
    $alasan        = trim($_POST['alasan'] ?? '');

    if ($mySchedId <= 0 || $targetSchedId <= 0) {
        $errors[] = 'Pilih jadwal Anda dan jadwal rekan satu divisi yang ingin ditukar.';
    }
    if ($alasan === '') {
        $errors[] = 'Alasan pertukaran shift wajib diisi.';
    }

    $stmtGet = $pdo->prepare("SELECT s.*, sh.jam_mulai FROM schedules s JOIN shifts sh ON sh.id = s.shift_id WHERE s.id = :id LIMIT 1");
    $stmtGet->execute([':id' => $mySchedId]);
    $mine = $stmtGet->fetch();

    $stmtGet->execute([':id' => $targetSchedId]);
    $peer = $stmtGet->fetch();

    if (!$mine || (int) $mine['current_user_id'] !== (int) $user['id']) {
        $errors[] = 'Jadwal asal Anda tidak valid.';
    }
    if (!$peer || !$peer['current_user_id'] || (int) $peer['current_user_id'] === (int) $user['id']) {
        $errors[] = 'Jadwal rekan tujuan tidak valid.';
    }
    if ($mine && $peer && $mine['divisi'] !== $peer['divisi']) {
        $errors[] = 'Pertukaran shift hanya diizinkan sesama kru Divisi ' . strtoupper($user['divisi']) . '.';
    }
    if ($mine && $peer && $mine['tanggal'] === $peer['tanggal'] && (int) $mine['shift_id'] === (int) $peer['shift_id']) {
        $errors[] = 'Tidak dapat menukar jadwal dengan rekan pada tanggal dan shift yang sama.';
    }

    if (empty($errors) && $mine['tanggal'] !== $peer['tanggal']) {
        $stmtDup = $pdo->prepare("SELECT COUNT(*) FROM schedules WHERE tanggal = :t AND current_user_id = :uid AND status_jadwal NOT IN ('open_backup', 'leave_unfilled')");
        $stmtDup->execute([':t' => $peer['tanggal'], ':uid' => $user['id']]);
        if ((int) $stmtDup->fetchColumn() > 0) {
            $errors[] = 'Anda sudah memiliki jadwal lain pada tanggal ' . tanggal_indo($peer['tanggal']) . '.';
        }
        $stmtDup->execute([':t' => $mine['tanggal'], ':uid' => $peer['current_user_id']]);
        if ((int) $stmtDup->fetchColumn() > 0) {
            $errors[] = 'Rekan tujuan sudah memiliki jadwal lain pada tanggal ' . tanggal_indo($mine['tanggal']) . '.';
        }
    }

    if (empty($errors)) {
        $calc = hitung_selisih_shift($mine['tanggal'], $mine['jam_mulai']);
        $stmtIns = $pdo->prepare("
            INSERT INTO shift_requests
            (tipe_pengajuan, schedule_id, requester_id, target_user_id, target_schedule_id, alasan, waktu_pengajuan, waktu_mulai_shift, selisih_menit, is_mendadak, status_pengajuan)
            VALUES
            ('tukar', :sid, :rid, :tuid, :tsid, :alasan, :wp, :wms, :sm, 0, 'pending')
        ");
        $stmtIns->execute([
            ':sid'    => $mySchedId,
            ':rid'    => (int) $user['id'],
            ':tuid'   => (int) $peer['current_user_id'],
            ':tsid'   => $targetSchedId,
            ':alasan' => $alasan,
            ':wp'     => $calc['waktu_pengajuan'],
            ':wms'    => $calc['waktu_mulai_shift'],
            ':sm'     => $calc['selisih_menit'],
        ]);
        set_flash('success', 'Permohonan Tukar Shift berhasil dikirim dan menunggu persetujuan Manager.');
        redirect('crew/tukar.php');
    }
}

// Ambil seluruh riwayat izin & tukar shift yang melibatkan kru ini
$stmtHistory = $pdo->prepare("
    SELECT sr.*,
           s1.tanggal AS tgl_asal, sh1.nama_shift AS shift_asal,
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
    WHERE sr.requester_id = :uid OR sr.target_user_id = :uid2
    ORDER BY sr.waktu_pengajuan DESC
");
$stmtHistory->execute([':uid' => $user['id'], ':uid2' => $user['id']]);
$myRequests = $stmtHistory->fetchAll();

$pageTitle  = 'Tukar Shift & Riwayat Pengajuan Saya';
$activeMenu = 'crew_tukar';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="row g-4">
    <div class="col-12 col-xl-5">
        <div class="card-clean p-3 p-md-4">
            <h6 class="fw-bold mb-1"><i class="bi bi-arrow-left-right text-primary me-1"></i> Form Pengajuan Tukar Shift</h6>
            <p class="text-muted small mb-3">Khusus sesama kru Divisi <strong><?= strtoupper(e($user['divisi'])) ?></strong>.</p>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger small">
                    <ul class="mb-0 ps-3">
                        <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <?php if (empty($mySchedules) || empty($peerSchedules)): ?>
                <div class="alert alert-info small mb-0">Belum ada jadwal aktif yang cukup untuk ditukar saat ini.</div>
            <?php else: ?>
                <form method="POST" action="">
                    <input type="hidden" name="action" value="create_swap">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">1. Pilih Jadwal Shift Anda</label>
                        <select name="schedule_id" class="form-select form-select-sm" required>
                            <option value="">-- Pilih Jadwal Anda --</option>
                            <?php foreach ($mySchedules as $ms): ?>
                                <option value="<?= (int) $ms['id'] ?>" <?= $preselectedId === (int) $ms['id'] ? 'selected' : '' ?>>
                                    <?= e(tanggal_indo($ms['tanggal'], true)) ?> — <?= e($ms['nama_shift']) ?> (<?= e(format_jam($ms['jam_mulai'])) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">2. Pilih Jadwal Rekan Divisi <?= strtoupper(e($user['divisi'])) ?></label>
                        <select name="target_schedule_id" class="form-select form-select-sm" required>
                            <option value="">-- Pilih Jadwal Rekan --</option>
                            <?php foreach ($peerSchedules as $ps): ?>
                                <option value="<?= (int) $ps['id'] ?>">
                                    <?= e($ps['nama_rekan']) ?> &bull; <?= e(tanggal_indo($ps['tanggal'], true)) ?> — <?= e($ps['nama_shift']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">3. Alasan Pertukaran</label>
                        <textarea name="alasan" rows="3" class="form-control form-control-sm" placeholder="Contoh: Ada jadwal kuliah pengganti, sudah sepakat dengan rekan..." required></textarea>
                    </div>
                    <button type="submit" class="btn btn-coffee w-100"><i class="bi bi-send me-1"></i> Ajukan Tukar Shift</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-12 col-xl-7">
        <div class="card-clean p-3 p-md-4">
            <h6 class="fw-bold mb-3"><i class="bi bi-clock-history me-1"></i> Riwayat Pengajuan Izin, Tukar Shift &amp; Backup Saya</h6>
            <div class="table-responsive">
                <table class="table table-hover align-middle small mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Tanggal</th>
                            <th>Jenis</th>
                            <th>Detail Shift</th>
                            <th>Rekan / Pengganti</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($myRequests)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">Belum ada riwayat pengajuan.</td></tr>
                        <?php else: ?>
                            <?php foreach ($myRequests as $r): ?>
                            <tr>
                                <td><?= e(date('d/m H:i', strtotime($r['waktu_pengajuan']))) ?></td>
                                <td>
                                    <?php if ($r['tipe_pengajuan'] === 'tukar'): ?>
                                        <span class="badge bg-info-subtle text-info-emphasis border">Tukar Shift</span>
                                    <?php elseif ((int) $r['is_mendadak'] === 1): ?>
                                        <span class="badge bg-danger">Izin Mendadak (&lt;3j)</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary-subtle text-dark">Izin Terencana</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?= e(tanggal_indo($r['tgl_asal'])) ?></strong> (<?= e($r['shift_asal']) ?>)
                                    <?php if ($r['tgl_target']): ?>
                                        <div class="text-primary">&harr; <?= e(tanggal_indo($r['tgl_target'])) ?> (<?= e($r['shift_target']) ?>)</div>
                                    <?php endif; ?>
                                </td>
                                <td><?= $r['nama_target'] ? e($r['nama_target']) : '<span class="text-muted">Menunggu</span>' ?></td>
                                <td>
                                    <?php if ($r['status_pengajuan'] === 'approved'): ?>
                                        <span class="badge bg-success">Disetujui</span>
                                    <?php elseif ($r['status_pengajuan'] === 'rejected'): ?>
                                        <span class="badge bg-secondary">Ditolak</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning text-dark">Menunggu</span>
                                        <?php if ($r['tipe_pengajuan'] === 'tukar' && (int) $r['requester_id'] === (int) $user['id'] && $r['status_pengajuan'] === 'pending'): ?>
                                            <form method="POST" action="" class="mt-1">
                                                <input type="hidden" name="action" value="cancel_swap">
                                                <input type="hidden" name="request_id" value="<?= (int) $r['id'] ?>">
                                                <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2" style="font-size:0.7rem;">Batal</button>
                                            </form>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
