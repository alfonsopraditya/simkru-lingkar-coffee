<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';

if (is_logged_in()) {
    redirect(dashboard_path_by_role());
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } else {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE username = :username LIMIT 1');
        $stmt->execute([':username' => $username]);
        $account = $stmt->fetch();

        if (!$account || !password_verify($password, $account['password'])) {
            $error = 'Username atau password tidak sesuai.';
        } elseif ((int) $account['is_active'] !== 1) {
            $error = 'Akun kru ini sedang berstatus nonaktif. Hubungi Manager.';
        } else {
            $_SESSION['user'] = [
                'id'           => (int) $account['id'],
                'nama_lengkap' => $account['nama_lengkap'],
                'username'     => $account['username'],
                'role'         => $account['role'],
                'divisi'       => $account['divisi'],
                'status_kerja' => $account['status_kerja'],
            ];
            set_flash('success', 'Selamat datang kembali, ' . $account['nama_lengkap'] . '!');
            redirect($account['role'] === 'manager' ? 'manager/dashboard.php' : 'crew/dashboard.php');
        }
    }
}

$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — SIM-KRU Lingkar Coffee an Idea</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(base_url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body class="login-bg">
    <div class="container" style="max-width: 450px;">
        <div class="card border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="p-4 p-sm-5 bg-white">
                <div class="text-center mb-4">
                    <div class="d-inline-flex align-items-center justify-content-center rounded-3 mb-3 text-white"
                         style="width: 56px; height: 56px; background-color: #b45309; font-size: 1.6rem;">
                        <i class="bi bi-cup-hot-fill"></i>
                    </div>
                    <h4 class="fw-bold mb-1">SIM-KRU Lingkar Coffee</h4>
                    <p class="text-muted small mb-0">Sistem Manajemen Jadwal, Pertukaran Shift &amp; Rekapitulasi Kru<br>Jl. Sirojudin, Tembalang, Semarang</p>
                </div>

                <?php if ($flash): ?>
                    <div class="alert alert-<?= e($flash['type']) ?> small py-2"><?= e($flash['message']) ?></div>
                <?php endif; ?>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger small py-2"><i class="bi bi-exclamation-circle me-1"></i><?= e($error) ?></div>
                <?php endif; ?>

                <form method="POST" action="">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Username</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light"><i class="bi bi-person"></i></span>
                            <input type="text" name="username" id="username" class="form-control" placeholder="Masukkan username" value="<?= e($_POST['username'] ?? '') ?>" required autofocus>
                        </div>
                    </div>
                    <div class="mb-4">
                        <label class="form-label small fw-semibold">Password</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light"><i class="bi bi-lock"></i></span>
                            <input type="password" name="password" id="password" class="form-control" placeholder="Masukkan password" required>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-coffee w-100 py-2 rounded-3">
                        <i class="bi bi-box-arrow-in-right me-1"></i> Masuk ke Sistem
                    </button>
                </form>

                <hr class="my-4">
                <div class="bg-light rounded-3 p-3 border small">
                    <div class="fw-semibold text-secondary mb-2"><i class="bi bi-lightning-charge me-1"></i>Akun Demo Cepat (Klik untuk isi otomatis):</div>
                    <div class="d-flex flex-wrap gap-1">
                        <button type="button" class="btn btn-sm btn-outline-dark" onclick="fillDemo('manager')">Manager</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="fillDemo('alfonso')">Alfonso (Bar)</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="fillDemo('yogyawan')">Yogyawan (Bar)</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="fillDemo('bagas')">Bagas (Kitchen)</button>
                    </div>
                    <div class="text-muted mt-2" style="font-size: 0.75rem;">Password default seluruh akun: <code>123456</code></div>
                </div>
            </div>
        </div>
    </div>

    <script>
    function fillDemo(user) {
        document.getElementById('username').value = user;
        document.getElementById('password').value = '123456';
    }
    </script>
</body>
</html>
