<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helpers.php';
require_login();

$user          = current_user();
$preselectedId = isset($_GET['schedule_id']) ? (int) $_GET['schedule_id'] : 0;

// Ambil jadwal aktif milik kru yang login (atau semua kru jika Manager menginputkan izin darurat)
if (is_manager()) {
    $stmtMySched = $pdo->prepare("
        SELECT s.*, sh.nama_shift, sh.jam_mulai, sh.jam_selesai, u.nama_lengkap
        FROM schedules s
        JOIN shifts sh ON sh.id = s.shift_id
        JOIN users u ON u.id = s.current_user_id
        WHERE s.tanggal >= CURDATE()
          AND s.current_user_id IS NOT NULL
          AND s.status_jadwal NOT IN ('open_backup', 'leave_unfilled')
        ORDER BY s.tanggal ASC, sh.urutan ASC
    ");
    $stmtMySched->execute();
} else {
    $stmtMySched = $pdo->prepare("
        SELECT s.*, sh.nama_shift, sh.jam_mulai, sh.jam_selesai, u.nama_lengkap
        FROM schedules s
        JOIN shifts sh ON sh.id = s.shift_id
        JOIN users u ON u.id = s.current_user_id
        WHERE s.current_user_id = :uid
          AND s.tanggal >= CURDATE()
          AND s.status_jadwal NOT IN ('open_backup', 'leave_unfilled')
        ORDER BY s.tanggal ASC, sh.urutan ASC
    ");
    $stmtMySched->execute([':uid' => $user['id']]);
}
$availableSchedules = $stmtMySched->fetchAll();

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $scheduleId    = (int) ($_POST['schedule_id'] ?? 0);
    $alasan        = trim($_POST['alasan'] ?? '');
    $simulasiWaktu = trim($_POST['simulasi_waktu'] ?? '');

    if ($scheduleId <= 0) {
        $errors[] = 'Pilih jadwal shift yang akan diajukan izin.';
    }
    if ($alasan === '') {
        $errors[] = 'Alasan izin wajib diisi secara jelas.';
    }

    // Validasi kepemilikan jadwal
    $stmtTarget = $pdo->prepare("
        SELECT s.*, sh.nama_shift, sh.jam_mulai, u.nama_lengkap AS nama_kru
        FROM schedules s
        JOIN shifts sh ON sh.id = s.shift_id
        JOIN users u ON u.id = s.current_user_id
        WHERE s.id = :id AND s.current_user_id IS NOT NULL
        LIMIT 1
    ");
    $stmtTarget->execute([':id' => $scheduleId]);
    $sched = $stmtTarget->fetch();

    if (!$sched) {
        $errors[] = 'Jadwal shift tidak valid atau sudah berstatus mencari pengganti.';
    } elseif (!is_manager() && (int) $sched['current_user_id'] !== (int) $user['id']) {
        $errors[] = 'Anda hanya dapat mengajukan izin untuk jadwal shift milik Anda sendiri.';
    }

    if (empty($errors) && $sched) {
        $waktuPakai = null;
        if ($simulasiWaktu !== '') {
            $tsSim = strtotime($simulasiWaktu);
            if ($tsSim !== false) {
                $waktuPakai = date('Y-m-d H:i:s', $tsSim);
            }
        }

        $calc = hitung_selisih_shift($sched['tanggal'], $sched['jam_mulai'], $waktuPakai);
        $requesterId = (int) $sched['current_user_id'];

        $pdo->beginTransaction();
        try {
            $stmtIns = $pdo->prepare("
                INSERT INTO shift_requests
                (tipe_pengajuan, schedule_id, requester_id, alasan, waktu_pengajuan, waktu_mulai_shift, selisih_menit, is_mendadak, status_pengajuan)
                VALUES
                ('izin', :sid, :rid, :alasan, :wp, :wms, :sm, :im, 'open_backup')
            ");
            $stmtIns->execute([
                ':sid'    => $scheduleId,
                ':rid'    => $requesterId,
                ':alasan' => $alasan,
                ':wp'     => $calc['waktu_pengajuan'],
                ':wms'    => $calc['waktu_mulai_shift'],
                ':sm'     => $calc['selisih_menit'],
                ':im'     => $calc['is_mendadak'],
            ]);
            $reqId = (int) $pdo->lastInsertId();

            // Tandai jadwal menjadi open_backup agar kru satu divisi yang sedang OFF dapat mengambil backup
            $catatanSlot = ($calc['is_mendadak'] === 1 ? 'URGENT Izin Mendadak (<3 Jam): ' : 'Izin Terencana: ') . $sched['nama_kru'];
            $stmtUpdSched = $pdo->prepare("
                UPDATE schedules
                SET current_user_id = NULL, status_jadwal = 'open_backup', catatan = :cat
                WHERE id = :id
            ");
            $stmtUpdSched->execute([
                ':cat' => $catatanSlot,
                ':id'  => $scheduleId,
            ]);

            // Rekam ke schedule_logs
            $jenisLog = $calc['is_mendadak'] === 1 ? 'izin_mendadak' : 'izin_terencana';
            $ketLog   = ($calc['is_mendadak'] === 1 ? 'Izin Mendadak (< 3 jam): ' : 'Izin Terencana: ')
                      . $sched['nama_kru'] . ' mengajukan izin (' . $calc['label_selisih'] . '). Alasan: ' . $alasan;

            $stmtLog = $pdo->prepare("
                INSERT INTO schedule_logs
                (schedule_id, request_id, tanggal_shift, divisi, shift_id, jenis_perubahan, user_awal_id, user_aktual_id, keterangan, created_by)
                VALUES
                (:sid, :rid, :ts, :div, :shid, :jp, :ua, NULL, :ket, :cb)
            ");
            $stmtLog->execute([
                ':sid'  => $scheduleId,
                ':rid'  => $reqId,
                ':ts'   => $sched['tanggal'],
                ':div'  => $sched['divisi'],
                ':shid' => $sched['shift_id'],
                ':jp'   => $jenisLog,
                ':ua'   => $requesterId,
                ':ket'  => mb_substr($ketLog, 0, 250),
                ':cb'   => (int) $user['id'],
            ]);

            $pdo->commit();

            $statusTxt = $calc['is_mendadak'] === 1
                ? 'Pengajuan tercatat sebagai IZIN MENDADAK (< 3 jam sebelum shift)! Slot otomatis dibuka pada Bursa Shift Backup.'
                : 'Pengajuan Izin Terencana berhasil dikirim. Slot otomatis dibuka pada Bursa Shift Backup untuk kru pengganti.';
            set_flash($calc['is_mendadak'] === 1 ? 'warning' : 'success', $statusTxt);
            redirect('pengajuan/backup.php');
        } catch (Throwable $e) {
            $pdo->rollBack();
            $errors[] = 'Gagal memproses pengajuan izin: ' . $e->getMessage();
        }
    }
}

$pageTitle  = 'Form Pengajuan Izin Tidak Masuk Shift';
$activeMenu = 'pengajuan';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="card-clean p-3 p-md-4 mx-auto" style="max-width: 720px;">
    <div class="d-flex align-items-center justify-content-between mb-3">
        <div>
            <h6 class="fw-bold mb-0"><i class="bi bi-exclamation-octagon text-danger me-1"></i> Pengajuan Izin &amp; Deteksi Otomatis &lt; 3 Jam</h6>
            <small class="text-muted">Waktu server saat ini: <strong><?= e(date('d M Y, H:i')) ?> WIB</strong></small>
        </div>
        <a href="<?= e(base_url('pengajuan/index.php')) ?>" class="btn btn-outline-secondary btn-sm">&larr; Kembali</a>
    </div>

    <div class="alert alert-warning small border-warning">
        <strong>Aturan Operasional Lingkar Coffee:</strong> Apabila izin diajukan <strong>kurang dari 3 jam (180 menit)</strong> sebelum jam mulai shift, sistem otomatis menandai pengajuan sebagai <span class="badge bg-danger">Izin Mendadak</span> dan membuka slot ke <strong>Bursa Shift Backup</strong> bagi kru satu divisi yang sedang OFF.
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

    <?php if (empty($availableSchedules)): ?>
        <div class="text-center py-4 text-muted">
            Tidak ada jadwal shift aktif mendatang yang dapat diajukan izin.
        </div>
    <?php else: ?>
        <form method="POST" action="">
            <div class="mb-3">
                <label class="form-label small fw-semibold">Pilih Jadwal Shift yang Akan Ditinggalkan</label>
                <select name="schedule_id" class="form-select" required>
                    <option value="">-- Pilih Jadwal Shift --</option>
                    <?php foreach ($availableSchedules as $as): ?>
                        <?php
                        $preview = hitung_selisih_shift($as['tanggal'], $as['jam_mulai']);
                        $tag = $preview['is_mendadak'] === 1
                            ? '[IZIN MENDADAK < 3 JAM — ' . $preview['label_selisih'] . ']'
                            : '[Izin Terencana — ' . $preview['label_selisih'] . ']';
                        ?>
                        <option value="<?= (int) $as['id'] ?>" <?= $preselectedId === (int) $as['id'] ? 'selected' : '' ?>>
                            <?= e(tanggal_indo($as['tanggal'], true)) ?> | <?= strtoupper(e($as['divisi'])) ?> - <?= e($as['nama_shift']) ?> (<?= e(format_jam($as['jam_mulai'])) ?>)
                            <?= is_manager() ? ' — ' . e($as['nama_lengkap']) : '' ?>
                            <?= e($tag) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="mb-3">
                <label class="form-label small fw-semibold">Alasan Ketidakhadiran</label>
                <textarea name="alasan" rows="3" class="form-control" placeholder="Tuliskan alasan izin secara jelas (misal: sakit demam, kendala darurat, jadwal ujian kampus)..." required><?= e($_POST['alasan'] ?? '') ?></textarea>
            </div>

            <!-- Fitur bantu pengujian Black Box Testing Boundary Value Analysis 3 jam saat demo UAS -->
            <div class="accordion mb-4" id="accSimulasi">
                <div class="accordion-item border rounded-3">
                    <h2 class="accordion-header">
                        <button class="accordion-button collapsed py-2 small text-secondary bg-light" type="button" data-bs-toggle="collapse" data-bs-target="#collapseSim">
                            <i class="bi bi-sliders me-2"></i> Opsi Simulasi Waktu Pengajuan (Khusus Pengujian Black Box UAS)
                        </button>
                    </h2>
                    <div id="collapseSim" class="accordion-collapse collapse" data-bs-parent="#accSimulasi">
                        <div class="accordion-body small">
                            <label class="form-label small mb-1">Override Jam Pengajuan (Kosongkan untuk memakai waktu real-time server)</label>
                            <input type="datetime-local" name="simulasi_waktu" class="form-control form-control-sm" value="<?= e($_POST['simulasi_waktu'] ?? '') ?>">
                            <div class="text-muted mt-1" style="font-size:0.75rem;">
                                Gunakan field ini saat mendemonstrasikan <em>Boundary Value Analysis</em> ke dosen (misal menguji pengajuan pukul 11:55 vs 12:05 untuk shift Evening pukul 15:00).
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-end gap-2">
                <a href="<?= e(base_url('pengajuan/index.php')) ?>" class="btn btn-light border">Batal</a>
                <button type="submit" class="btn btn-danger px-4">
                    <i class="bi bi-send-fill me-1"></i> Kirim Pengajuan Izin &amp; Cari Pengganti
                </button>
            </div>
        </form>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
