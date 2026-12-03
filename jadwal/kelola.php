<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_manager();

$refDate    = $_GET['minggu'] ?? date('Y-m-d');
$monday     = get_monday_of_week($refDate);
$sunday     = date('Y-m-d', strtotime('+6 days', strtotime($monday)));
$prevMonday = date('Y-m-d', strtotime('-7 days', strtotime($monday)));
$nextMonday = date('Y-m-d', strtotime('+7 days', strtotime($monday)));

$shifts = $pdo->query("SELECT * FROM shifts ORDER BY urutan ASC")->fetchAll();
$crewsRaw = $pdo->query("SELECT id, nama_lengkap, divisi, status_kerja FROM users WHERE role = 'crew' AND is_active = 1 ORDER BY divisi ASC, status_kerja ASC, nama_lengkap ASC")->fetchAll();
$crewsByDiv = ['bar' => [], 'kitchen' => []];
foreach ($crewsRaw as $c) {
    if (isset($crewsByDiv[$c['divisi']])) {
        $crewsByDiv[$c['divisi']][] = $c;
    }
}

$days = [];
for ($i = 0; $i < 7; $i++) {
    $days[] = date('Y-m-d', strtotime("+{$i} days", strtotime($monday)));
}

// Proses penyimpanan matriks jadwal mingguan (mendukung multi-slot: Morning 2 orang, Middle 1 orang, Evening 2 orang)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['slots'])) {
    $postedSlots = $_POST['slots']; // [tanggal][divisi][shift_id][slot_ke] => user_id
    $conflictErrors = [];

    // Validasi: 1 kru tidak boleh dijadwalkan lebih dari 1 kali pada hari yang sama
    foreach ($days as $d) {
        $assignedToday = [];
        foreach (['bar', 'kitchen'] as $div) {
            foreach ($shifts as $sh) {
                $sid   = (int) $sh['id'];
                $kuota = max(1, (int) $sh['kuota_kru']);
                for ($slotKe = 1; $slotKe <= $kuota; $slotKe++) {
                    $uid = (int) ($postedSlots[$d][$div][$sid][$slotKe] ?? 0);
                    if ($uid > 0) {
                        if (isset($assignedToday[$uid])) {
                            $conflictErrors[] = hari_indo($d) . ' (' . tanggal_indo($d) . '): Terdapat kru yang dipilih lebih dari satu kali pada hari yang sama.';
                            break 3;
                        }
                        $assignedToday[$uid] = true;
                    }
                }
            }
        }
    }

    if (!empty($conflictErrors)) {
        set_flash('danger', implode(' ', $conflictErrors));
    } else {
        $pdo->beginTransaction();
        try {
            $stmtFind = $pdo->prepare("SELECT * FROM schedules WHERE tanggal = :t AND divisi = :d AND shift_id = :s AND slot_ke = :sk LIMIT 1");
            $stmtIns  = $pdo->prepare("
                INSERT INTO schedules (tanggal, divisi, shift_id, slot_ke, original_user_id, current_user_id, status_jadwal, created_by)
                VALUES (:t, :d, :s, :sk, :ou, :cu, 'normal', :cb)
            ");
            $stmtUpd  = $pdo->prepare("
                UPDATE schedules
                SET current_user_id = :cu, status_jadwal = :st, catatan = :cat
                WHERE id = :id
            ");
            $stmtDel  = $pdo->prepare("DELETE FROM schedules WHERE id = :id");
            $stmtLog  = $pdo->prepare("
                INSERT INTO schedule_logs (schedule_id, tanggal_shift, divisi, shift_id, jenis_perubahan, user_awal_id, user_aktual_id, keterangan, created_by)
                VALUES (:sid, :ts, :div, :shid, 'edit_manual', :ua, :uk, :ket, :cb)
            ");

            $managerId = (int) current_user()['id'];

            foreach ($days as $d) {
                foreach (['bar', 'kitchen'] as $div) {
                    foreach ($shifts as $sh) {
                        $sid   = (int) $sh['id'];
                        $kuota = max(1, (int) $sh['kuota_kru']);

                        for ($slotKe = 1; $slotKe <= $kuota; $slotKe++) {
                            $selectedUid = (int) ($postedSlots[$d][$div][$sid][$slotKe] ?? 0);

                            $stmtFind->execute([':t' => $d, ':d' => $div, ':s' => $sid, ':sk' => $slotKe]);
                            $existing = $stmtFind->fetch();

                            if ($selectedUid === 0) {
                                if ($existing && $existing['status_jadwal'] === 'normal') {
                                    $stmtDel->execute([':id' => $existing['id']]);
                                }
                            } else {
                                if (!$existing) {
                                    $stmtIns->execute([
                                        ':t'  => $d,
                                        ':d'  => $div,
                                        ':s'  => $sid,
                                        ':sk' => $slotKe,
                                        ':ou' => $selectedUid,
                                        ':cu' => $selectedUid,
                                        ':cb' => $managerId,
                                    ]);
                                } elseif ((int) $existing['current_user_id'] !== $selectedUid) {
                                    $newStatus = ((int) $existing['original_user_id'] === $selectedUid) ? 'normal' : 'backup_filled';
                                    $stmtUpd->execute([
                                        ':cu'  => $selectedUid,
                                        ':st'  => $newStatus,
                                        ':cat' => 'Diperbarui oleh Manager',
                                        ':id'  => $existing['id'],
                                    ]);
                                    $stmtLog->execute([
                                        ':sid'  => $existing['id'],
                                        ':ts'   => $d,
                                        ':div'  => $div,
                                        ':shid' => $sid,
                                        ':ua'   => $existing['original_user_id'],
                                        ':uk'   => $selectedUid,
                                        ':ket'  => 'Penyesuaian jadwal langsung oleh Manager (Slot #' . $slotKe . ').',
                                        ':cb'   => $managerId,
                                    ]);
                                }
                            }
                        }
                    }
                }
            }

            $pdo->commit();
            set_flash('success', 'Jadwal shift periode ' . tanggal_indo($monday) . ' – ' . tanggal_indo($sunday) . ' berhasil disimpan!');
            redirect('jadwal/index.php?minggu=' . $monday);
        } catch (Throwable $e) {
            $pdo->rollBack();
            set_flash('danger', 'Gagal menyimpan jadwal: ' . $e->getMessage());
        }
    }
}

// Ambil jadwal eksisting minggu ini berdasarkan [tanggal][divisi][shift_id][slot_ke]
$stmtCur = $pdo->prepare("SELECT * FROM schedules WHERE tanggal BETWEEN :m AND :s ORDER BY slot_ke ASC");
$stmtCur->execute([':m' => $monday, ':s' => $sunday]);
$curMap = [];
foreach ($stmtCur->fetchAll() as $row) {
    $curMap[$row['tanggal']][$row['divisi']][(int) $row['shift_id']][(int) $row['slot_ke']] = $row;
}

$pageTitle  = 'Susun Jadwal Shift Mingguan';
$activeMenu = 'kelola_jadwal';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="card-clean p-3 p-md-4 mb-4">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
            <h6 class="fw-bold mb-1">Penyusunan Jadwal Kru: <?= e(tanggal_indo($monday)) ?> &ndash; <?= e(tanggal_indo($sunday)) ?></h6>
            <small class="text-muted">
                <strong>Morning: 2 orang</strong> &bull; <strong>Middle: 1 orang</strong> (opsional di Kitchen) &bull; <strong>Evening: 2 orang</strong>.
            </small>
        </div>
        <div class="btn-group btn-group-sm">
            <a href="<?= e(base_url('jadwal/kelola.php?minggu=' . $prevMonday)) ?>" class="btn btn-outline-secondary">&laquo; Minggu Lalu</a>
            <a href="<?= e(base_url('jadwal/kelola.php?minggu=' . date('Y-m-d'))) ?>" class="btn btn-outline-secondary">Minggu Ini</a>
            <a href="<?= e(base_url('jadwal/kelola.php?minggu=' . $nextMonday)) ?>" class="btn btn-outline-secondary">Minggu Depan &raquo;</a>
        </div>
    </div>
</div>

<form method="POST" action="">
    <?php foreach ($days as $d): ?>
    <div class="card-clean p-3 mb-3">
        <div class="fw-bold mb-2 pb-2 border-bottom text-dark">
            <i class="bi bi-calendar-event me-1 text-warning-emphasis"></i>
            <?= e(hari_indo($d)) ?>, <?= e(tanggal_indo($d)) ?>
        </div>
        <div class="row g-3">
            <?php foreach (['bar' => 'Divisi BAR', 'kitchen' => 'Divisi KITCHEN'] as $divKey => $divLabel): ?>
            <div class="col-12 col-lg-6">
                <div class="p-3 rounded-3 bg-light border h-100">
                    <div class="fw-semibold small text-uppercase mb-2"><?= e($divLabel) ?></div>
                    <div class="row g-2">
                        <?php foreach ($shifts as $sh): ?>
                        <?php
                            $sid   = (int) $sh['id'];
                            $kuota = max(1, (int) $sh['kuota_kru']);
                            $isOptionalKitchen = ($divKey === 'kitchen' && (int) $sh['boleh_kosong_kitchen'] === 1);
                        ?>
                        <div class="col-12 col-md-4">
                            <div class="bg-white border rounded-3 p-2 h-100">
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <span class="small fw-bold"><?= e($sh['nama_shift']) ?></span>
                                    <span class="badge bg-secondary-subtle text-secondary" style="font-size:0.68rem;"><?= $kuota ?> Kru</span>
                                </div>

                                <?php for ($slotKe = 1; $slotKe <= $kuota; $slotKe++): ?>
                                <?php
                                    $cell       = $curMap[$d][$divKey][$sid][$slotKe] ?? null;
                                    $selectedId = $cell ? (int) $cell['current_user_id'] : 0;
                                ?>
                                <div class="<?= $slotKe < $kuota ? 'mb-2' : '' ?>">
                                    <?php if ($kuota > 1): ?>
                                        <label class="form-label text-muted mb-1" style="font-size:0.7rem;">Kru #<?= $slotKe ?></label>
                                    <?php else: ?>
                                        <label class="form-label text-muted mb-1" style="font-size:0.7rem;">Kru Bertugas</label>
                                    <?php endif; ?>

                                    <select name="slots[<?= e($d) ?>][<?= e($divKey) ?>][<?= $sid ?>][<?= $slotKe ?>]" class="form-select form-select-sm">
                                        <option value="0"><?= $isOptionalKitchen ? '-- Tanpa Middle --' : '-- Kosong --' ?></option>
                                        <?php foreach ($crewsByDiv[$divKey] as $c): ?>
                                            <option value="<?= (int) $c['id'] ?>" <?= $selectedId === (int) $c['id'] ? 'selected' : '' ?>>
                                                <?= e($c['nama_lengkap']) ?> (<?= $c['status_kerja'] === 'fulltime' ? 'FT' : 'PT' ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?php if ($cell && $cell['status_jadwal'] === 'open_backup'): ?>
                                        <div class="text-danger mt-1" style="font-size:0.68rem;">Slot #<?= $slotKe ?>: Open Backup!</div>
                                    <?php endif; ?>
                                </div>
                                <?php endfor; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endforeach; ?>

    <div class="card-clean p-3 sticky-bottom bg-white d-flex justify-content-between align-items-center shadow">
        <span class="small text-muted">Sistem otomatis mencegah kru yang sama dipilih ganda di hari yang sama.</span>
        <div class="d-flex gap-2">
            <a href="<?= e(base_url('jadwal/index.php?minggu=' . $monday)) ?>" class="btn btn-outline-secondary">Batal</a>
            <button type="submit" class="btn btn-coffee px-4"><i class="bi bi-save me-1"></i> Simpan Jadwal Mingguan</button>
        </div>
    </div>
</form>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
