<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_manager();

// Proses update jam & kuota shift jika Manager menyimpan perubahan master shift
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_shift') {
    $shiftId    = (int) ($_POST['shift_id'] ?? 0);
    $jamMulai   = $_POST['jam_mulai'] ?? '';
    $jamSelesai = $_POST['jam_selesai'] ?? '';
    $kuotaKru   = max(1, min(5, (int) ($_POST['kuota_kru'] ?? 1)));
    $opsiKit    = isset($_POST['boleh_kosong_kitchen']) ? 1 : 0;

    if ($shiftId > 0 && $jamMulai !== '' && $jamSelesai !== '') {
        $stmtUpd = $pdo->prepare("UPDATE shifts SET jam_mulai = :jm, jam_selesai = :js, kuota_kru = :kk, boleh_kosong_kitchen = :bk WHERE id = :id");
        $stmtUpd->execute([
            ':jm' => $jamMulai,
            ':js' => $jamSelesai,
            ':kk' => $kuotaKru,
            ':bk' => $opsiKit,
            ':id' => $shiftId,
        ]);
        set_flash('success', 'Konfigurasi jam dan kuota kru shift berhasil diperbarui.');
    }
    redirect('kru/index.php');
}

// Proses aktif/nonaktifkan kru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_active') {
    $targetId = (int) ($_POST['user_id'] ?? 0);
    if ($targetId > 0 && $targetId !== (int) current_user()['id']) {
        $stmtToggle = $pdo->prepare("UPDATE users SET is_active = IF(is_active = 1, 0, 1) WHERE id = :id");
        $stmtToggle->execute([':id' => $targetId]);
        set_flash('info', 'Status keaktifan kru berhasil diperbarui.');
    }
    redirect('kru/index.php');
}

$filterDivisi = $_GET['divisi'] ?? '';
$params = [];
$whereSql = '';
if (in_array($filterDivisi, ['bar', 'kitchen'], true)) {
    $whereSql = 'WHERE divisi = :divisi';
    $params[':divisi'] = $filterDivisi;
}

$stmtUsers = $pdo->prepare("SELECT * FROM users {$whereSql} ORDER BY role ASC, divisi ASC, status_kerja ASC, nama_lengkap ASC");
$stmtUsers->execute($params);
$usersList = $stmtUsers->fetchAll();

$shiftsList = $pdo->query("SELECT * FROM shifts ORDER BY urutan ASC")->fetchAll();

$pageTitle  = 'Master Data Kru & Konfigurasi Shift';
$activeMenu = 'kru';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="row g-4">
    <!-- Kolom Kiri: Daftar Kru -->
    <div class="col-12 col-xl-8">
        <div class="card-clean p-3 p-md-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div>
                    <h6 class="fw-bold mb-0"><i class="bi bi-people-fill me-1"></i> Daftar Kru &amp; Pengelola</h6>
                    <small class="text-muted">Kelola penempatan Divisi Bar &amp; Kitchen serta status Full-time / Part-time.</small>
                </div>
                <a href="<?= e(base_url('kru/form.php')) ?>" class="btn btn-coffee btn-sm">
                    <i class="bi bi-person-plus-fill me-1"></i> Tambah Kru Baru
                </a>
            </div>

            <div class="d-flex gap-2 mb-3">
                <a href="<?= e(base_url('kru/index.php')) ?>" class="btn btn-sm <?= $filterDivisi === '' ? 'btn-dark' : 'btn-outline-secondary' ?>">Semua</a>
                <a href="<?= e(base_url('kru/index.php?divisi=bar')) ?>" class="btn btn-sm <?= $filterDivisi === 'bar' ? 'btn-dark' : 'btn-outline-secondary' ?>">Divisi Bar</a>
                <a href="<?= e(base_url('kru/index.php?divisi=kitchen')) ?>" class="btn btn-sm <?= $filterDivisi === 'kitchen' ? 'btn-dark' : 'btn-outline-secondary' ?>">Divisi Kitchen</a>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle small mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Nama Lengkap &amp; Username</th>
                            <th>Role &amp; Divisi</th>
                            <th>Ikatan Kerja</th>
                            <th>Kontak WA / Telegram</th>
                            <th>Status</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($usersList as $u): ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= e($u['nama_lengkap']) ?></div>
                                <div class="text-muted">@<?= e($u['username']) ?></div>
                            </td>
                            <td>
                                <?php if ($u['role'] === 'manager'): ?>
                                    <span class="badge bg-dark">Manager</span>
                                <?php else: ?>
                                    <span class="badge <?= $u['divisi'] === 'bar' ? 'bg-warning text-dark' : 'bg-info-subtle text-info-emphasis border border-info-subtle' ?> text-uppercase">
                                        <?= e($u['divisi']) ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($u['status_kerja'] === 'fulltime'): ?>
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Full-time</span>
                                <?php else: ?>
                                    <span class="badge bg-light text-secondary border">Part-time</span>
                                <?php endif; ?>
                            </td>
                            <td><?= $u['no_kontak'] ? e($u['no_kontak']) : '<span class="text-muted">-</span>' ?></td>
                            <td>
                                <?php if ((int) $u['is_active'] === 1): ?>
                                    <span class="badge bg-success-subtle text-success">Aktif</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Nonaktif</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex gap-1">
                                    <a href="<?= e(base_url('kru/form.php?id=' . (int) $u['id'])) ?>" class="btn btn-outline-primary btn-sm" title="Edit">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                    <?php if ((int) $u['id'] !== (int) current_user()['id']): ?>
                                    <form method="POST" action="" class="d-inline" onsubmit="return confirm('Ubah status aktif kru ini?');">
                                        <input type="hidden" name="action" value="toggle_active">
                                        <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                        <button type="submit" class="btn btn-outline-secondary btn-sm" title="Aktif/Nonaktifkan">
                                            <i class="bi <?= (int) $u['is_active'] === 1 ? 'bi-person-slash' : 'bi-person-check' ?>"></i>
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Kolom Kanan: Master Jam Shift -->
    <div class="col-12 col-xl-4">
        <div class="card-clean p-3 p-md-4">
            <h6 class="fw-bold mb-1"><i class="bi bi-clock-fill me-1 text-warning-emphasis"></i> Konfigurasi Jam Shift</h6>
            <p class="text-muted small mb-3">Jam mulai shift menjadi acuan otomatis penentuan status <strong>Izin Mendadak (&lt; 3 jam)</strong>.</p>

            <div class="d-flex flex-column gap-3">
                <?php foreach ($shiftsList as $sh): ?>
                <form method="POST" action="" class="border rounded-3 p-3 bg-light bg-opacity-50">
                    <input type="hidden" name="action" value="update_shift">
                    <input type="hidden" name="shift_id" value="<?= (int) $sh['id'] ?>">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="fw-bold"><?= e($sh['nama_shift']) ?></span>
                        <span class="badge bg-warning-subtle text-dark border border-warning"><?= (int) $sh['kuota_kru'] ?> Kru / Shift</span>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-4">
                            <label class="form-label small mb-1">Jam Mulai</label>
                            <input type="time" name="jam_mulai" class="form-control form-control-sm" value="<?= e(substr($sh['jam_mulai'], 0, 5)) ?>" required>
                        </div>
                        <div class="col-4">
                            <label class="form-label small mb-1">Jam Selesai</label>
                            <input type="time" name="jam_selesai" class="form-control form-control-sm" value="<?= e(substr($sh['jam_selesai'], 0, 5)) ?>" required>
                        </div>
                        <div class="col-4">
                            <label class="form-label small mb-1">Kuota Kru</label>
                            <input type="number" name="kuota_kru" min="1" max="5" class="form-control form-control-sm" value="<?= (int) $sh['kuota_kru'] ?>" required>
                        </div>
                    </div>
                    <div class="form-check small mb-2">
                        <input class="form-check-input" type="checkbox" name="boleh_kosong_kitchen" id="chkKit<?= (int) $sh['id'] ?>" <?= (int) $sh['boleh_kosong_kitchen'] === 1 ? 'checked' : '' ?>>
                        <label class="form-check-label text-muted" for="chkKit<?= (int) $sh['id'] ?>">
                            Opsional / boleh dikosongkan pada Kitchen
                        </label>
                    </div>
                    <button type="submit" class="btn btn-outline-dark btn-sm w-100">Simpan Jam <?= e($sh['nama_shift']) ?></button>
                </form>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
