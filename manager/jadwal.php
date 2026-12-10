<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_manager();

$refDate    = $_GET['minggu'] ?? date('Y-m-d');
$monday     = get_monday_of_week($refDate);
$sunday     = date('Y-m-d', strtotime('+6 days', strtotime($monday)));
$prevMonday = date('Y-m-d', strtotime('-7 days', strtotime($monday)));
$nextMonday = date('Y-m-d', strtotime('+7 days', strtotime($monday)));
$divFilter  = $_GET['divisi'] ?? 'all';

$shifts = $pdo->query("SELECT * FROM shifts ORDER BY urutan ASC")->fetchAll();

$stmt = $pdo->prepare("
    SELECT s.*, sh.nama_shift, sh.jam_mulai, sh.jam_selesai, sh.kuota_kru, sh.urutan,
           u_orig.nama_lengkap AS nama_awal,
           u_curr.nama_lengkap AS nama_aktual
    FROM schedules s
    JOIN shifts sh ON sh.id = s.shift_id
    JOIN users u_orig ON u_orig.id = s.original_user_id
    LEFT JOIN users u_curr ON u_curr.id = s.current_user_id
    WHERE s.tanggal BETWEEN :m AND :s
    ORDER BY s.tanggal ASC, s.divisi ASC, sh.urutan ASC, s.slot_ke ASC
");
$stmt->execute([':m' => $monday, ':s' => $sunday]);

$grid = [];
foreach ($stmt->fetchAll() as $r) {
    $grid[$r['tanggal']][$r['divisi']][(int) $r['shift_id']][] = $r;
}

$days = [];
for ($i = 0; $i < 7; $i++) {
    $days[] = date('Y-m-d', strtotime("+{$i} days", strtotime($monday)));
}

$pageTitle  = 'Monitoring Jadwal Induk Seluruh Divisi';
$activeMenu = 'mgr_jadwal';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="card-clean p-3 p-md-4 mb-4">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div>
            <h6 class="fw-bold mb-1">
                <i class="bi bi-calendar-range me-1 text-warning-emphasis"></i>
                Jadwal Induk: <?= e(tanggal_indo($monday)) ?> &ndash; <?= e(tanggal_indo($sunday)) ?>
            </h6>
            <small class="text-muted">Morning: 2 Kru (07.00–16.00) &bull; Middle: 1 Kru (12.00–21.00, Kondisional Kitchen) &bull; Evening: 2 Kru (15.00–00.00)</small>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
            <div class="btn-group btn-group-sm">
                <a href="<?= e(base_url('manager/jadwal.php?minggu=' . $prevMonday . '&divisi=' . $divFilter)) ?>" class="btn btn-outline-secondary">&laquo; Minggu Lalu</a>
                <a href="<?= e(base_url('manager/jadwal.php?minggu=' . date('Y-m-d') . '&divisi=' . $divFilter)) ?>" class="btn btn-outline-secondary">Minggu Ini</a>
                <a href="<?= e(base_url('manager/jadwal.php?minggu=' . $nextMonday . '&divisi=' . $divFilter)) ?>" class="btn btn-outline-secondary">Minggu Depan &raquo;</a>
            </div>
            <a href="<?= e(base_url('manager/jadwal_kelola.php?minggu=' . $monday)) ?>" class="btn btn-coffee btn-sm">
                <i class="bi bi-pencil-square me-1"></i> Edit Jadwal Minggu Ini
            </a>
        </div>
    </div>

    <hr class="my-3">
    <div class="d-flex gap-2">
        <a href="<?= e(base_url('manager/jadwal.php?minggu=' . $monday . '&divisi=all')) ?>" class="btn btn-sm <?= $divFilter === 'all' ? 'btn-dark' : 'btn-outline-secondary' ?>">Semua Divisi</a>
        <a href="<?= e(base_url('manager/jadwal.php?minggu=' . $monday . '&divisi=bar')) ?>" class="btn btn-sm <?= $divFilter === 'bar' ? 'btn-dark' : 'btn-outline-secondary' ?>">Divisi Bar</a>
        <a href="<?= e(base_url('manager/jadwal.php?minggu=' . $monday . '&divisi=kitchen')) ?>" class="btn btn-sm <?= $divFilter === 'kitchen' ? 'btn-dark' : 'btn-outline-secondary' ?>">Divisi Kitchen</a>
    </div>
</div>

<div class="row g-3">
    <?php foreach ($days as $d): ?>
    <?php $isToday = ($d === date('Y-m-d')); ?>
    <div class="col-12">
        <div class="card-clean p-3 <?= $isToday ? 'border-warning border-2' : '' ?>">
            <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom">
                <div class="d-flex align-items-center gap-2">
                    <span class="fw-bold fs-6"><?= e(hari_indo($d)) ?>, <?= e(tanggal_indo($d)) ?></span>
                    <?php if ($isToday): ?><span class="badge bg-warning text-dark">HARI INI</span><?php endif; ?>
                </div>
            </div>

            <div class="row g-3">
                <?php
                $divisionsToShow = ['bar' => 'Divisi BAR', 'kitchen' => 'Divisi KITCHEN'];
                if ($divFilter === 'bar') {
                    unset($divisionsToShow['kitchen']);
                } elseif ($divFilter === 'kitchen') {
                    unset($divisionsToShow['bar']);
                }
                ?>
                <?php foreach ($divisionsToShow as $divKey => $divTitle): ?>
                <div class="col-12 <?= count($divisionsToShow) === 2 ? 'col-lg-6' : '' ?>">
                    <div class="p-2 px-3 rounded-3 bg-light border h-100">
                        <div class="fw-bold small text-uppercase text-secondary mb-2">
                            <i class="bi <?= $divKey === 'bar' ? 'bi-cup-straw' : 'bi-fire' ?> me-1"></i> <?= e($divTitle) ?>
                        </div>
                        <div class="row g-2">
                            <?php foreach ($shifts as $sh): ?>
                            <?php
                                $sid   = (int) $sh['id'];
                                $slots = $grid[$d][$divKey][$sid] ?? [];
                            ?>
                            <div class="col-12 col-md-4">
                                <div class="bg-white rounded-3 p-2 border h-100">
                                    <div class="d-flex align-items-center justify-content-between mb-1">
                                        <span class="fw-semibold small"><?= e($sh['nama_shift']) ?></span>
                                        <span class="text-muted" style="font-size:0.72rem;"><?= e(format_jam($sh['jam_mulai'])) ?>–<?= e(format_jam($sh['jam_selesai'])) ?></span>
                                    </div>
                                    <?php if (empty($slots)): ?>
                                        <div class="text-muted fst-italic py-2" style="font-size:0.78rem;">
                                            <?= ($divKey === 'kitchen' && (int) $sh['boleh_kosong_kitchen'] === 1) ? 'Tanpa Middle' : 'Belum dijadwalkan' ?>
                                        </div>
                                    <?php else: ?>
                                        <?php foreach ($slots as $sl): ?>
                                        <div class="shift-slot <?= $sl['status_jadwal'] === 'open_backup' ? 'urgent-slot' : '' ?> mb-1">
                                            <?php if ($sl['current_user_id']): ?>
                                                <div class="fw-bold"><?= e($sl['nama_aktual']) ?></div>
                                                <?php if ((int) $sl['original_user_id'] !== (int) $sl['current_user_id']): ?>
                                                    <div class="text-muted" style="font-size:0.72rem;">Awal: <?= e($sl['nama_awal']) ?></div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <div class="text-danger fw-bold">BUTUH BACKUP!</div>
                                                <div class="text-muted" style="font-size:0.72rem;">Izin: <?= e($sl['nama_awal']) ?></div>
                                                <a href="<?= e(base_url('manager/approval.php')) ?>" class="btn btn-danger btn-sm py-0 px-2 w-100 mt-1" style="font-size:0.72rem;">Tetapkan Pengganti</a>
                                            <?php endif; ?>
                                            <div class="mt-1"><?= badge_status_jadwal($sl['status_jadwal']) ?></div>
                                        </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
