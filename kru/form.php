<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_manager();

$id     = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$isEdit = $id > 0;
$data   = [
    'nama_lengkap' => '',
    'username'     => '',
    'role'         => 'crew',
    'divisi'       => 'bar',
    'status_kerja' => 'parttime',
    'no_kontak'    => '',
    'is_active'    => 1,
];

if ($isEdit) {
    $stmt = $pdo->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $found = $stmt->fetch();
    if (!$found) {
        set_flash('danger', 'Data kru tidak ditemukan.');
        redirect('kru/index.php');
    }
    $data = $found;
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $namaLengkap = trim($_POST['nama_lengkap'] ?? '');
    $username    = strtolower(trim($_POST['username'] ?? ''));
    $password    = $_POST['password'] ?? '';
    $role        = ($_POST['role'] ?? 'crew') === 'manager' ? 'manager' : 'crew';
    $divisi      = in_array($_POST['divisi'] ?? 'bar', ['bar', 'kitchen'], true) ? $_POST['divisi'] : 'bar';
    $statusKerja = ($_POST['status_kerja'] ?? 'parttime') === 'fulltime' ? 'fulltime' : 'parttime';
    $noKontak    = trim($_POST['no_kontak'] ?? '');
    $isActive    = isset($_POST['is_active']) ? 1 : 0;

    if ($namaLengkap === '') {
        $errors[] = 'Nama lengkap wajib diisi.';
    }
    if ($username === '' || !preg_match('/^[a-z0-9_]+$/', $username)) {
        $errors[] = 'Username hanya boleh berisi huruf kecil, angka, atau garis bawah (_).';
    }
    if (!$isEdit && strlen($password) < 4) {
        $errors[] = 'Password awal minimal 4 karakter.';
    }

    // Cek duplikasi username
    $stmtCheck = $pdo->prepare('SELECT id FROM users WHERE username = :u AND id != :id LIMIT 1');
    $stmtCheck->execute([':u' => $username, ':id' => $id]);
    if ($stmtCheck->fetch()) {
        $errors[] = 'Username tersebut sudah digunakan oleh kru lain.';
    }

    if (empty($errors)) {
        if ($isEdit) {
            if ($password !== '') {
                $stmtSave = $pdo->prepare("
                    UPDATE users
                    SET nama_lengkap = :nl, username = :u, password = :p, role = :r,
                        divisi = :d, status_kerja = :sk, no_kontak = :nk, is_active = :ia
                    WHERE id = :id
                ");
                $stmtSave->execute([
                    ':nl' => $namaLengkap,
                    ':u'  => $username,
                    ':p'  => password_hash($password, PASSWORD_BCRYPT),
                    ':r'  => $role,
                    ':d'  => $divisi,
                    ':sk' => $statusKerja,
                    ':nk' => $noKontak,
                    ':ia' => $isActive,
                    ':id' => $id,
                ]);
            } else {
                $stmtSave = $pdo->prepare("
                    UPDATE users
                    SET nama_lengkap = :nl, username = :u, role = :r,
                        divisi = :d, status_kerja = :sk, no_kontak = :nk, is_active = :ia
                    WHERE id = :id
                ");
                $stmtSave->execute([
                    ':nl' => $namaLengkap,
                    ':u'  => $username,
                    ':r'  => $role,
                    ':d'  => $divisi,
                    ':sk' => $statusKerja,
                    ':nk' => $noKontak,
                    ':ia' => $isActive,
                    ':id' => $id,
                ]);
            }
            set_flash('success', 'Data kru ' . $namaLengkap . ' berhasil diperbarui.');
        } else {
            $stmtSave = $pdo->prepare("
                INSERT INTO users (nama_lengkap, username, password, role, divisi, status_kerja, no_kontak, is_active)
                VALUES (:nl, :u, :p, :r, :d, :sk, :nk, :ia)
            ");
            $stmtSave->execute([
                ':nl' => $namaLengkap,
                ':u'  => $username,
                ':p'  => password_hash($password, PASSWORD_BCRYPT),
                ':r'  => $role,
                ':d'  => $divisi,
                ':sk' => $statusKerja,
                ':nk' => $noKontak,
                ':ia' => $isActive,
            ]);
            set_flash('success', 'Kru baru ' . $namaLengkap . ' berhasil ditambahkan.');
        }
        redirect('kru/index.php');
    }

    $data = [
        'nama_lengkap' => $namaLengkap,
        'username'     => $username,
        'role'         => $role,
        'divisi'       => $divisi,
        'status_kerja' => $statusKerja,
        'no_kontak'    => $noKontak,
        'is_active'    => $isActive,
    ];
}

$pageTitle  = $isEdit ? 'Edit Data Kru' : 'Tambah Kru Baru';
$activeMenu = 'kru';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="card-clean p-3 p-md-4 mx-auto" style="max-width: 680px;">
    <div class="d-flex align-items-center justify-content-between mb-3">
        <h6 class="fw-bold mb-0"><?= e($pageTitle) ?></h6>
        <a href="<?= e(base_url('kru/index.php')) ?>" class="btn btn-outline-secondary btn-sm">&larr; Kembali</a>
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

    <form method="POST" action="">
        <div class="row g-3">
            <div class="col-12 col-md-7">
                <label class="form-label small fw-semibold">Nama Lengkap Kru</label>
                <input type="text" name="nama_lengkap" class="form-control" value="<?= e($data['nama_lengkap']) ?>" required>
            </div>
            <div class="col-12 col-md-5">
                <label class="form-label small fw-semibold">Username Login</label>
                <input type="text" name="username" class="form-control" value="<?= e($data['username']) ?>" placeholder="contoh: andibar" required>
            </div>

            <div class="col-12 col-md-4">
                <label class="form-label small fw-semibold">Role Akses</label>
                <select name="role" class="form-select">
                    <option value="crew" <?= $data['role'] === 'crew' ? 'selected' : '' ?>>Crew (Bar / Kitchen)</option>
                    <option value="manager" <?= $data['role'] === 'manager' ? 'selected' : '' ?>>Manager</option>
                </select>
            </div>

            <div class="col-12 col-md-4">
                <label class="form-label small fw-semibold">Divisi Kerja</label>
                <select name="divisi" class="form-select">
                    <option value="bar" <?= $data['divisi'] === 'bar' ? 'selected' : '' ?>>Divisi Bar</option>
                    <option value="kitchen" <?= $data['divisi'] === 'kitchen' ? 'selected' : '' ?>>Divisi Kitchen</option>
                </select>
            </div>

            <div class="col-12 col-md-4">
                <label class="form-label small fw-semibold">Status Ikatan Kerja</label>
                <select name="status_kerja" class="form-select">
                    <option value="parttime" <?= $data['status_kerja'] === 'parttime' ? 'selected' : '' ?>>Part-time</option>
                    <option value="fulltime" <?= $data['status_kerja'] === 'fulltime' ? 'selected' : '' ?>>Full-time</option>
                </select>
            </div>

            <div class="col-12 col-md-6">
                <label class="form-label small fw-semibold">No. WhatsApp / Username Telegram</label>
                <input type="text" name="no_kontak" class="form-control" value="<?= e($data['no_kontak']) ?>" placeholder="0812xxxx / @username">
            </div>

            <div class="col-12 col-md-6">
                <label class="form-label small fw-semibold">
                    <?= $isEdit ? 'Password Baru (Kosongkan jika tetap)' : 'Password Awal' ?>
                </label>
                <input type="password" name="password" class="form-control" placeholder="<?= $isEdit ? 'Biarkan kosong bila tidak diubah' : 'Minimal 4 karakter' ?>" <?= $isEdit ? '' : 'required' ?>>
            </div>

            <div class="col-12">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="is_active" id="isActive" <?= (int) $data['is_active'] === 1 ? 'checked' : '' ?>>
                    <label class="form-check-label small" for="isActive">Akun kru berstatus Aktif (dapat dijadwalkan &amp; login)</label>
                </div>
            </div>
        </div>

        <hr class="my-4">
        <div class="d-flex justify-content-end gap-2">
            <a href="<?= e(base_url('kru/index.php')) ?>" class="btn btn-light border">Batal</a>
            <button type="submit" class="btn btn-coffee px-4"><i class="bi bi-check2-circle me-1"></i> Simpan Data Kru</button>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
