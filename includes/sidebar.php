<aside class="sidebar" id="appSidebar">
    <div class="sidebar-brand d-flex align-items-center gap-3">
        <div class="brand-icon">
            <i class="bi bi-cup-hot-fill"></i>
        </div>
        <div>
            <div class="fw-bold text-white lh-sm">SIM-KRU Lingkar</div>
            <small class="text-white-50" style="font-size: 0.75rem;">Workforce & Shift System</small>
        </div>
    </div>

    <div class="py-3 flex-grow-1">
        <div class="px-4 pb-1 text-uppercase text-white-50 fw-semibold" style="font-size: 0.7rem; letter-spacing: 0.06em;">Menu Utama</div>
        <nav class="nav flex-column">
            <a class="nav-link <?= $activeMenu === 'dashboard' ? 'active' : '' ?>" href="<?= e(base_url('dashboard.php')) ?>">
                <i class="bi bi-grid-1x2-fill"></i>
                <span>Dashboard</span>
            </a>

            <a class="nav-link <?= $activeMenu === 'jadwal' ? 'active' : '' ?>" href="<?= e(base_url('jadwal/index.php')) ?>">
                <i class="bi bi-calendar-week-fill"></i>
                <span>Jadwal Shift Mingguan</span>
            </a>

            <?php if (is_manager()): ?>
            <a class="nav-link <?= $activeMenu === 'kelola_jadwal' ? 'active' : '' ?>" href="<?= e(base_url('jadwal/kelola.php')) ?>">
                <i class="bi bi-calendar-plus-fill"></i>
                <span>Susun Jadwal Kru</span>
            </a>

            <a class="nav-link <?= $activeMenu === 'kru' ? 'active' : '' ?>" href="<?= e(base_url('kru/index.php')) ?>">
                <i class="bi bi-people-fill"></i>
                <span>Master Kru & Shift</span>
            </a>
            <?php endif; ?>
        </nav>

        <div class="px-4 pt-3 pb-1 text-uppercase text-white-50 fw-semibold" style="font-size: 0.7rem; letter-spacing: 0.06em;">Operasional Shift</div>
        <nav class="nav flex-column">
            <a class="nav-link <?= $activeMenu === 'pengajuan' ? 'active' : '' ?>" href="<?= e(base_url('pengajuan/index.php')) ?>">
                <i class="bi bi-arrow-left-right"></i>
                <span class="flex-grow-1"><?= is_manager() ? 'Approval Izin & Tukar' : 'Tukar Shift & Izin' ?></span>
                <?php if (is_manager() && $pendingCount > 0): ?>
                    <span class="badge rounded-pill bg-danger"><?= $pendingCount ?></span>
                <?php endif; ?>
            </a>

            <a class="nav-link <?= $activeMenu === 'backup' ? 'active' : '' ?>" href="<?= e(base_url('pengajuan/backup.php')) ?>">
                <i class="bi bi-lightning-charge-fill"></i>
                <span class="flex-grow-1">Bursa Shift Backup</span>
                <?php if ($openBackupCount > 0): ?>
                    <span class="badge rounded-pill bg-warning text-dark"><?= $openBackupCount ?></span>
                <?php endif; ?>
            </a>

            <?php if (is_manager()): ?>
            <a class="nav-link <?= $activeMenu === 'rekap' ? 'active' : '' ?>" href="<?= e(base_url('rekap/index.php')) ?>">
                <i class="bi bi-file-earmark-bar-graph-fill"></i>
                <span>Rekapitulasi & Log</span>
            </a>
            <?php endif; ?>
        </nav>
    </div>

    <div class="p-3 border-top border-secondary border-opacity-25 small text-white-50">
        <div class="d-flex align-items-center gap-2 mb-1">
            <i class="bi bi-telegram text-info"></i>
            <span>Komplementer Bot Absensi</span>
        </div>
        <div style="font-size: 0.73rem;">Batas Izin Mendadak: <strong>&lt; 3 Jam</strong> sebelum shift dimulai.</div>
    </div>
</aside>
