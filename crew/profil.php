<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_crew();

$user = current_user();
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id LIMIT 1");
$stmt->execute([':id' => $user['id']]);
$profile = $stmt->fetch();

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $noKontak     = trim($_POST['no_kontak'] ?? '');
    $passBaru     = $_POST['password_baru'] ?? '';
    $passKonfirm  = $_POST['password_konfirmasi'] ?? '';

    if ($passBaru !== '') {
        if (strlen($passBaru) < 4) {
            $errors[] = 'Password baru minimal 4 karakter.';
        } elseif ($passBaru !== $passKonfirm) {
            $errors[] = 'Konfirmasi password baru tidak cocok.';
        }
    }

    if (empty($errors)) {
        if ($passBaru !== '') {
            $stmtUpd = $pdo->prepare("UPDATE users SET no_kontak = :nk, password = :pw WHERE id = :id");
            $stmtUpd->execute([
                ':nk' => $noKontak,
                ':pw' => password_hash($passBaru, PASSWORD_BCRYPT),
                ':id' => $user['id'],
            ]);
        } else {
            $stmtUpd = $pdo->prepare("UPDATE users SET no_kontak = :nk WHERE id = :id");
            $stmtUpd->execute([
                ':nk' => $noKontak,
                ':id' => $user['id'],
            ]);
        }
        set_flash('success', 'Profil & kontak kepegawaian Anda berhasil diperbarui.');
        redirect('crew/profil.php');
    }
}

$pageTitle  = 'Profil & Akun Kru Saya';
$activeMenu = 'crew_profil';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="card-clean p-3 p-md-4 mx-auto" style="max-width: 640px;">
    <h6 class="fw-bold mb-3"><i class="bi bi-person-badge me-1 text-warning-emphasis"></i> Informasi Kepegawaian Kru</h6>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger small">
            <ul class="mb-0 ps-3">
                <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="">
        <div class="row g-3">
            <div class="col-12 col-md-7">
                <label class="form-label small text-muted mb-1">Nama Lengkap</label>
                <input type="text" class="form-control bg-light" value="<?= e($profile['nama_lengkap']) ?>" readonly>
            </div>
            <div class="col-12 col-md-5">
                <label class="form-label small text-muted mb-1">Username</label>
                <input type="text" class="form-control bg-light" value="@<?= e($profile['username']) ?>" readonly>
            </div>
            <div class="col-6">
                <label class="form-label small text-muted mb-1">Divisi Penempatan</label>
                <input type="text" class="form-control bg-light text-uppercase fw-semibold" value="Divisi <?= e($profile['divisi']) ?>" readonly>
            </div>
            <div class="col-6">
                <label class="form-label small text-muted mb-1">Ikatan Kerja</label>
                <input type="text" class="form-control bg-light" value="<?= $profile['status_kerja'] === 'fulltime' ? 'Full-time' : 'Part-time' ?>" readonly>
            </div>
            <div class="col-12">
                <label class="form-label small fw-semibold">Nomor WhatsApp / Username Telegram Aktif</label>
                <input type="text" name="no_kontak" class="form-control" value="<?= e($profile['no_kontak']) ?>" placeholder="0812xxxx / @username">
                <div class="form-text">Digunakan Manager untuk menghubungi Anda cepat saat konfirmasi jadwal atau backup darurat.</div>
            </div>
            <div class="col-12 col-md-6">
                <label class="form-label small fw-semibold">Password Baru (Opsional)</label>
                <input type="password" name="password_baru" class="form-control" placeholder="Kosongkan bila tidak ganti">
            </div>
            <div class="col-12 col-md-6">
                <label class="form-label small fw-semibold">Ulangi Password Baru</label>
                <input type="password" name="password_konfirmasi" class="form-control" placeholder="Ketik ulang password baru">
            </div>
        </div>
        <hr class="my-4">
        <div class="text-end">
            <button type="submit" class="btn btn-coffee px-4"><i class="bi bi-check2-circle me-1"></i> Simpan Perubahan Profil</button>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
