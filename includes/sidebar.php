<aside class="sidebar" id="appSidebar">
    <div class="sidebar-brand d-flex align-items-center gap-3">
        <div class="brand-icon">
            <i class="bi bi-cup-hot-fill"></i>
        </div>
        <div>
            <div class="fw-bold text-white lh-sm">SIM-KRU Lingkar</div>
            <small class="text-white-50" style="font-size: 0.75rem;">Workforce &amp; Shift System</small>
        </div>
    </div>

    <div class="py-3 flex-grow-1">
        <?php if (is_manager()): ?>
            <!-- MENU SISI ADMIN / MANAGER (Modul Ignatius Yogyawan) -->
            <div class="px-4 pb-1 text-uppercase text-white-50 fw-semibold" style="font-size: 0.7rem; letter-spacing: 0.06em;">Panel Admin / Manager</div>
            <nav class="nav flex-column">
                <a class="nav-link <?= $activeMenu === 'mgr_dashboard' ? 'active' : '' ?>" href="<?= e(base_url('manager/dashboard.php')) ?>">
                    <i class="bi bi-grid-1x2-fill"></i>
                    <span>Dashboard Manager</span>
                </a>
                <a class="nav-link <?= $activeMenu === 'mgr_kru' ? 'active' : '' ?>" href="<?= e(base_url('manager/kru.php')) ?>">
                    <i class="bi bi-people-fill"></i>
                    <span>Master Kru &amp; Shift</span>
                </a>
                <a class="nav-link <?= $activeMenu === 'mgr_jadwal' ? 'active' : '' ?>" href="<?= e(base_url('manager/jadwal.php')) ?>">
                    <i class="bi bi-calendar-week-fill"></i>
                    <span>Monitoring Jadwal</span>
                </a>
                <a class="nav-link <?= $activeMenu === 'mgr_susun' ? 'active' : '' ?>" href="<?= e(base_url('manager/jadwal_kelola.php')) ?>">
                    <i class="bi bi-calendar-plus-fill"></i>
                    <span>Susun Jadwal Mingguan</span>
                </a>
                <a class="nav-link <?= $activeMenu === 'mgr_approval' ? 'active' : '' ?>" href="<?= e(base_url('manager/approval.php')) ?>">
                    <i class="bi bi-check2-square"></i>
                    <span class="flex-grow-1">Approval &amp; Backup</span>
                    <?php if ($pendingCount > 0 || $openBackupCount > 0): ?>
                        <span class="badge rounded-pill bg-danger"><?= max($pendingCount, $openBackupCount) ?></span>
                    <?php endif; ?>
                </a>
                <a class="nav-link <?= $activeMenu === 'mgr_rekap' ? 'active' : '' ?>" href="<?= e(base_url('manager/rekap.php')) ?>">
                    <i class="bi bi-file-earmark-bar-graph-fill"></i>
                    <span>Rekapitulasi &amp; Audit</span>
                </a>
            </nav>
        <?php else: ?>
            <!-- MENU SISI USER / KRU (Modul Alfonso Praditya) -->
            <div class="px-4 pb-1 text-uppercase text-white-50 fw-semibold" style="font-size: 0.7rem; letter-spacing: 0.06em;">Portal User / Kru</div>
            <nav class="nav flex-column">
                <a class="nav-link <?= $activeMenu === 'crew_dashboard' ? 'active' : '' ?>" href="<?= e(base_url('crew/dashboard.php')) ?>">
                    <i class="bi bi-house-door-fill"></i>
                    <span>Dashboard Kru</span>
                </a>
                <a class="nav-link <?= $activeMenu === 'crew_jadwal' ? 'active' : '' ?>" href="<?= e(base_url('crew/jadwal.php')) ?>">
                    <i class="bi bi-calendar-week-fill"></i>
                    <span>Jadwal Shift Saya</span>
                </a>
                <a class="nav-link <?= $activeMenu === 'crew_izin' ? 'active' : '' ?>" href="<?= e(base_url('crew/izin.php')) ?>">
                    <i class="bi bi-exclamation-octagon-fill"></i>
                    <span>Ajukan Izin Shift</span>
                </a>
                <a class="nav-link <?= $activeMenu === 'crew_tukar' ? 'active' : '' ?>" href="<?= e(base_url('crew/tukar.php')) ?>">
                    <i class="bi bi-arrow-left-right"></i>
                    <span>Tukar Shift &amp; Riwayat</span>
                </a>
                <a class="nav-link <?= $activeMenu === 'crew_backup' ? 'active' : '' ?>" href="<?= e(base_url('crew/backup.php')) ?>">
                    <i class="bi bi-lightning-charge-fill"></i>
                    <span class="flex-grow-1">Bursa Shift Backup</span>
                    <?php if ($openBackupCount > 0): ?>
                        <span class="badge rounded-pill bg-warning text-dark"><?= $openBackupCount ?></span>
                    <?php endif; ?>
                </a>
                <a class="nav-link <?= $activeMenu === 'crew_profil' ? 'active' : '' ?>" href="<?= e(base_url('crew/profil.php')) ?>">
                    <i class="bi bi-person-circle"></i>
                    <span>Profil &amp; Akun Saya</span>
                </a>
            </nav>
        <?php endif; ?>
    </div>

    <div class="p-3 border-top border-secondary border-opacity-25 small text-white-50">
        <div class="d-flex align-items-center gap-2 mb-1">
            <i class="bi bi-telegram text-info"></i>
            <span>Komplementer Bot Absensi</span>
        </div>
        <div style="font-size: 0.73rem;">Batas Izin Mendadak: <strong>&lt; 3 Jam</strong> sebelum shift dimulai.</div>
    </div>
</aside>
