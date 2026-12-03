<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_login();

$user          = current_user();
$preselectedId = isset($_GET['schedule_id']) ? (int) $_GET['schedule_id'] : 0;

if (is_manager()) {
    set_flash('info', 'Sebagai Manager, Anda dapat menyetujui pertukaran shift kru atau mengubah jadwal langsung pada menu Susun Jadwal.');
    redirect('pengajuan/index.php');
}

// Ambil jadwal aktif milik kru yang sedang login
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

// Ambil jadwal aktif milik rekan kru lain pada DIVISI YANG SAMA (Bar <-> Bar, Kitchen <-> Kitchen)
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
$stmtPeers->execute([
    ':divisi' => $user['divisi'],
    ':uid'    => $user['id'],
]);
$peerSchedules = $stmtPeers->fetchAll();

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mySchedId     = (int) ($_POST['schedule_id'] ?? 0);
    $targetSchedId = (int) ($_POST['target_schedule_id'] ?? 0);
    $alasan        = trim($_POST['alasan'] ?? '');

    if ($mySchedId <= 0 || $targetSchedId <= 0) {
        $errors[] = 'Pilih jadwal Anda dan jadwal rekan satu divisi yang ingin ditukar.';
    }
    if ($alasan === '') {
        $errors[] = 'Alasan pertukaran shift wajib diisi.';
    }

    $stmtGet = $pdo->prepare("
        SELECT s.*, sh.jam_mulai
        FROM schedules s
        JOIN shifts sh ON sh.id = s.shift_id
        WHERE s.id = :id LIMIT 1
    ");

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
        $errors[] = 'Pertukaran shift hanya diizinkan antarkru pada divisi yang sama.';
    }
    if ($mine && $peer && $mine['tanggal'] === $peer['tanggal'] && (int) $mine['shift_id'] === (int) $peer['shift_id']) {
        $errors[] = 'Tidak dapat menukar jadwal dengan rekan pada tanggal dan shift yang sama.';
    }

    // Pastikan jika beda tanggal, tidak menimbulkan jadwal ganda di tanggal tujuan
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
        redirect('pengajuan/index.php');
    }
}

$pageTitle  = 'Form Pertukaran Shift (Shift Swap)';
$activeMenu = 'pengajuan';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="card-clean p-3 p-md-4 mx-auto" style="max-width: 720px;">
    <div class="d-flex align-items-center justify-content-between mb-3">
        <div>
            <h6 class="fw-bold mb-0"><i class="bi bi-arrow-left-right text-primary me-1"></i> Pengajuan Tukar Shift Sesama Divisi <?= strtoupper(e($user['divisi'])) ?></h6>
            <small class="text-muted">Setelah disetujui Manager, jadwal kedua kru otomatis diperbarui &amp; tercatat pada log rekapitulasi.</small>
        </div>
        <a href="<?= e(base_url('pengajuan/index.php')) ?>" class="btn btn-outline-secondary btn-sm">&larr; Kembali</a>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger small">
            <ul class="mb-0 ps-3">
                <?php foreach ($errors as $err): ?>
                    <li><?= e($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if (empty($mySchedules) || empty($peerSchedules)): ?>
        <div class="alert alert-info small mb-0">
            Belum ada jadwal aktif yang cukup pada Divisi <?= strtoupper(e($user['divisi'])) ?> untuk melakukan pertukaran shift.
        </div>
    <?php else: ?>
        <form method="POST" action="">
            <div class="mb-3">
                <label class="form-label small fw-semibold">1. Pilih Jadwal Shift Milik Anda</label>
                <select name="schedule_id" class="form-select" required>
                    <option value="">-- Pilih Jadwal Anda --</option>
                    <?php foreach ($mySchedules as $ms): ?>
                        <option value="<?= (int) $ms['id'] ?>" <?= $preselectedId === (int) $ms['id'] ? 'selected' : '' ?>>
                            <?= e(tanggal_indo($ms['tanggal'], true)) ?> — Shift <?= e($ms['nama_shift']) ?> (<?= e(format_jam($ms['jam_mulai'])) ?>–<?= e(format_jam($ms['jam_selesai'])) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="mb-3">
                <label class="form-label small fw-semibold">2. Pilih Jadwal Rekan Satu Divisi (<?= strtoupper(e($user['divisi'])) ?>) yang Ingin Ditukar</label>
                <select name="target_schedule_id" class="form-select" required>
                    <option value="">-- Pilih Jadwal Rekan Tujuan --</option>
                    <?php foreach ($peerSchedules as $ps): ?>
                        <option value="<?= (int) $ps['id'] ?>">
                            <?= e($ps['nama_rekan']) ?> &bull; <?= e(tanggal_indo($ps['tanggal'], true)) ?> — Shift <?= e($ps['nama_shift']) ?> (<?= e(format_jam($ps['jam_mulai'])) ?>–<?= e(format_jam($ps['jam_selesai'])) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="mb-4">
                <label class="form-label small fw-semibold">3. Alasan Pertukaran Shift</label>
                <textarea name="alasan" rows="3" class="form-control" placeholder="Contoh: Ada jadwal praktikum/bimbingan kampus, sudah sepakat bertukar dengan rekan terkait..." required><?= e($_POST['alasan'] ?? '') ?></textarea>
            </div>

            <div class="d-flex justify-content-end gap-2">
                <a href="<?= e(base_url('pengajuan/index.php')) ?>" class="btn btn-light border">Batal</a>
                <button type="submit" class="btn btn-coffee px-4"><i class="bi bi-check2-circle me-1"></i> Ajukan Tukar Shift</button>
            </div>
        </form>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
