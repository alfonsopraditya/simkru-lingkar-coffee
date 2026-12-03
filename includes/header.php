<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';

$pageTitle  = $pageTitle ?? 'SIM-KRU Lingkar Coffee';
$activeMenu = $activeMenu ?? 'dashboard';
$user       = current_user();
$flash      = get_flash();

// Hitung notifikasi badge untuk menu navigasi
$pendingCount    = 0;
$openBackupCount = 0;
if ($user) {
    $stmtBadge1 = $pdo->query("SELECT COUNT(*) FROM shift_requests WHERE status_pengajuan IN ('pending', 'open_backup')");
    $pendingCount = (int) $stmtBadge1->fetchColumn();

    $stmtBadge2 = $pdo->query("SELECT COUNT(*) FROM schedules WHERE status_jadwal = 'open_backup' AND tanggal >= CURDATE()");
    $openBackupCount = (int) $stmtBadge2->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — Lingkar Coffee an Idea</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(base_url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body>
<div class="sidebar-backdrop" id="sidebarBackdrop" onclick="toggleSidebar()"></div>
<div class="app-wrapper">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="main-content">
        <header class="topbar d-flex align-items-center justify-content-between sticky-top">
            <div class="d-flex align-items-center gap-3">
                <button class="btn btn-outline-secondary btn-sm d-lg-none" type="button" onclick="toggleSidebar()">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <div>
                    <h5 class="mb-0 fw-bold"><?= e($pageTitle) ?></h5>
                    <small class="text-muted">Lingkar Coffee an Idea • Jl. Sirojudin, Semarang</small>
                </div>
            </div>
            <?php if ($user): ?>
            <div class="d-flex align-items-center gap-3">
                <div class="text-end d-none d-sm-block">
                    <div class="fw-semibold small"><?= e($user['nama_lengkap']) ?></div>
                    <div>
                        <?php if ($user['role'] === 'manager'): ?>
                            <span class="badge bg-dark">Manager</span>
                        <?php else: ?>
                            <span class="badge bg-warning text-dark text-uppercase">Crew <?= e($user['divisi']) ?></span>
                            <span class="badge bg-light text-secondary border"><?= $user['status_kerja'] === 'fulltime' ? 'Full-time' : 'Part-time' ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <a href="<?= e(base_url('auth/logout.php')) ?>" class="btn btn-outline-danger btn-sm" title="Keluar">
                    <i class="bi bi-box-arrow-right"></i> <span class="d-none d-md-inline">Logout</span>
                </a>
            </div>
            <?php endif; ?>
        </header>

        <main class="p-3 p-md-4 flex-grow-1">
            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show shadow-sm" role="alert">
                    <?= e($flash['message']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
