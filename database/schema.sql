-- ============================================================================
-- SIM-KRU Lingkar Coffee an Idea, Sirojudin, Semarang
-- Skema Database & Seed Data Awal (MySQL 8.x / MariaDB - Laragon)
-- Kuota Shift: Morning (2 orang), Middle (1 orang), Evening (2 orang)
-- Password default seluruh akun demo: 123456
-- ============================================================================

CREATE DATABASE IF NOT EXISTS db_simkru_lingkar
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE db_simkru_lingkar;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS schedule_logs;
DROP TABLE IF EXISTS shift_requests;
DROP TABLE IF EXISTS schedules;
DROP TABLE IF EXISTS shifts;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

-- ----------------------------------------------------------------------------
-- 1. Tabel users (Akun Manager & Kru Divisi Bar / Kitchen)
-- ----------------------------------------------------------------------------
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama_lengkap VARCHAR(100) NOT NULL,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('manager', 'crew') NOT NULL DEFAULT 'crew',
    divisi ENUM('bar', 'kitchen') NULL DEFAULT NULL,
    status_kerja ENUM('fulltime', 'parttime') NOT NULL DEFAULT 'parttime',
    no_kontak VARCHAR(35) NULL DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Tabel shifts (Master Jam & Kuota Kru per Shift Lingkar Coffee)
-- ----------------------------------------------------------------------------
CREATE TABLE shifts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama_shift VARCHAR(30) NOT NULL,
    kode_shift VARCHAR(20) NOT NULL UNIQUE,
    jam_mulai TIME NOT NULL,
    jam_selesai TIME NOT NULL,
    kuota_kru TINYINT NOT NULL DEFAULT 1,
    boleh_kosong_kitchen TINYINT(1) NOT NULL DEFAULT 0,
    urutan INT NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Tabel schedules (Jadwal Harian Kru per Slot Shift)
-- ----------------------------------------------------------------------------
CREATE TABLE schedules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tanggal DATE NOT NULL,
    divisi ENUM('bar', 'kitchen') NOT NULL,
    shift_id INT NOT NULL,
    slot_ke TINYINT NOT NULL DEFAULT 1,
    original_user_id INT NOT NULL,
    current_user_id INT NULL DEFAULT NULL,
    status_jadwal ENUM('normal', 'swapped', 'open_backup', 'backup_filled', 'leave_unfilled') NOT NULL DEFAULT 'normal',
    catatan VARCHAR(255) NULL DEFAULT NULL,
    created_by INT NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_jadwal_slot (tanggal, divisi, shift_id, slot_ke),
    INDEX idx_schedules_current_user (current_user_id, tanggal),
    CONSTRAINT fk_schedules_shift FOREIGN KEY (shift_id) REFERENCES shifts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_schedules_orig_user FOREIGN KEY (original_user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_schedules_curr_user FOREIGN KEY (current_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_schedules_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Tabel shift_requests (Pengajuan Tukar Shift & Izin + Deteksi < 3 Jam)
-- ----------------------------------------------------------------------------
CREATE TABLE shift_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tipe_pengajuan ENUM('izin', 'tukar') NOT NULL,
    schedule_id INT NOT NULL,
    requester_id INT NOT NULL,
    target_user_id INT NULL DEFAULT NULL,
    target_schedule_id INT NULL DEFAULT NULL,
    alasan TEXT NOT NULL,
    waktu_pengajuan DATETIME NOT NULL,
    waktu_mulai_shift DATETIME NOT NULL,
    selisih_menit INT NOT NULL,
    is_mendadak TINYINT(1) NOT NULL DEFAULT 0,
    status_pengajuan ENUM('pending', 'open_backup', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    approved_by INT NULL DEFAULT NULL,
    approved_at DATETIME NULL DEFAULT NULL,
    catatan_manager VARCHAR(255) NULL DEFAULT NULL,
    INDEX idx_requests_status (status_pengajuan, tipe_pengajuan),
    CONSTRAINT fk_req_schedule FOREIGN KEY (schedule_id) REFERENCES schedules(id) ON DELETE CASCADE,
    CONSTRAINT fk_req_requester FOREIGN KEY (requester_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_req_target_user FOREIGN KEY (target_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_req_target_sched FOREIGN KEY (target_schedule_id) REFERENCES schedules(id) ON DELETE SET NULL,
    CONSTRAINT fk_req_approver FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Tabel schedule_logs (Log Audit Perubahan Jadwal Pendamping Bot Telegram)
-- ----------------------------------------------------------------------------
CREATE TABLE schedule_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    schedule_id INT NOT NULL,
    request_id INT NULL DEFAULT NULL,
    tanggal_shift DATE NOT NULL,
    divisi ENUM('bar', 'kitchen') NOT NULL,
    shift_id INT NOT NULL,
    jenis_perubahan ENUM('tukar_shift', 'izin_terencana', 'izin_mendadak', 'backup_terisi', 'edit_manual') NOT NULL,
    user_awal_id INT NOT NULL,
    user_aktual_id INT NULL DEFAULT NULL,
    keterangan VARCHAR(255) NOT NULL,
    created_by INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_logs_tanggal (tanggal_shift, divisi),
    CONSTRAINT fk_logs_schedule FOREIGN KEY (schedule_id) REFERENCES schedules(id) ON DELETE CASCADE,
    CONSTRAINT fk_logs_request FOREIGN KEY (request_id) REFERENCES shift_requests(id) ON DELETE SET NULL,
    CONSTRAINT fk_logs_shift FOREIGN KEY (shift_id) REFERENCES shifts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_logs_user_awal FOREIGN KEY (user_awal_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_logs_user_aktual FOREIGN KEY (user_aktual_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_logs_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SEED DATA AWAL (Semua akun menggunakan password: 123456)
-- 1 Manager + 7 Kru Bar + 6 Kru Kitchen (agar 2 Morning, 1 Middle, 2 Evening
-- terpenuhi setiap hari dan tetap ada kru OFF untuk fitur Rekomendasi Backup)
-- ============================================================================

INSERT INTO users (id, nama_lengkap, username, password, role, divisi, status_kerja, no_kontak, is_active) VALUES
(1,  'Raka Pratama (Store Manager)', 'manager',  '$2y$10$iMHcxrM9y0IbObuLZX7vHeho2L5K6tk41/n7.oEKa9A2PeHUTL7xi', 'manager', 'bar',     'fulltime', '081234500001 / @rakalingkar', 1),
-- Divisi BAR (ID 2 s.d. 8 = 7 Kru)
(2,  'Alfonso Praditya',             'alfonso',  '$2y$10$iMHcxrM9y0IbObuLZX7vHeho2L5K6tk41/n7.oEKa9A2PeHUTL7xi', 'crew',    'bar',     'parttime', '081234500002 / @alfonsoprad', 1),
(3,  'Ignatius Yogyawan',            'yogyawan', '$2y$10$iMHcxrM9y0IbObuLZX7vHeho2L5K6tk41/n7.oEKa9A2PeHUTL7xi', 'crew',    'bar',     'parttime', '081234500003 / @iyogyawan', 1),
(4,  'Dimas Saputra',                'dimas',    '$2y$10$iMHcxrM9y0IbObuLZX7vHeho2L5K6tk41/n7.oEKa9A2PeHUTL7xi', 'crew',    'bar',     'fulltime', '081234500004 / @dimasbar', 1),
(5,  'Nadia Putri',                  'nadia',    '$2y$10$iMHcxrM9y0IbObuLZX7vHeho2L5K6tk41/n7.oEKa9A2PeHUTL7xi', 'crew',    'bar',     'parttime', '081234500005 / @nadiaptr', 1),
(6,  'Rizky Ramadhan',               'rizky',    '$2y$10$iMHcxrM9y0IbObuLZX7vHeho2L5K6tk41/n7.oEKa9A2PeHUTL7xi', 'crew',    'bar',     'fulltime', '081234500006 / @rizkybar', 1),
(7,  'Clara Wijaya',                 'clara',    '$2y$10$iMHcxrM9y0IbObuLZX7vHeho2L5K6tk41/n7.oEKa9A2PeHUTL7xi', 'crew',    'bar',     'parttime', '081234500007 / @clarawjy', 1),
(8,  'Fajar Nugroho',                'fajar',    '$2y$10$iMHcxrM9y0IbObuLZX7vHeho2L5K6tk41/n7.oEKa9A2PeHUTL7xi', 'crew',    'bar',     'fulltime', '081234500008 / @fajarnug', 1),
-- Divisi KITCHEN (ID 9 s.d. 14 = 6 Kru)
(9,  'Bagas Kurniawan',              'bagas',    '$2y$10$iMHcxrM9y0IbObuLZX7vHeho2L5K6tk41/n7.oEKa9A2PeHUTL7xi', 'crew',    'kitchen', 'fulltime', '081234500009 / @bagaskitchen', 1),
(10, 'Sinta Maharani',               'sinta',    '$2y$10$iMHcxrM9y0IbObuLZX7vHeho2L5K6tk41/n7.oEKa9A2PeHUTL7xi', 'crew',    'kitchen', 'fulltime', '081234500010 / @sintamhr', 1),
(11, 'Reza Mahendra',                'reza',     '$2y$10$iMHcxrM9y0IbObuLZX7vHeho2L5K6tk41/n7.oEKa9A2PeHUTL7xi', 'crew',    'kitchen', 'parttime', '081234500011 / @rezamhd', 1),
(12, 'Putri Lestari',                'putri',    '$2y$10$iMHcxrM9y0IbObuLZX7vHeho2L5K6tk41/n7.oEKa9A2PeHUTL7xi', 'crew',    'kitchen', 'fulltime', '081234500012 / @putrikit', 1),
(13, 'Hendra Setiawan',              'hendra',   '$2y$10$iMHcxrM9y0IbObuLZX7vHeho2L5K6tk41/n7.oEKa9A2PeHUTL7xi', 'crew',    'kitchen', 'parttime', '081234500013 / @hendrastw', 1),
(14, 'Dewi Anggraini',               'dewi',     '$2y$10$iMHcxrM9y0IbObuLZX7vHeho2L5K6tk41/n7.oEKa9A2PeHUTL7xi', 'crew',    'kitchen', 'parttime', '081234500014 / @dewiang', 1);

-- Kuota Kru: Morning = 2 orang, Middle = 1 orang, Evening = 2 orang
INSERT INTO shifts (id, nama_shift, kode_shift, jam_mulai, jam_selesai, kuota_kru, boleh_kosong_kitchen, urutan) VALUES
(1, 'Morning', 'morning', '07:00:00', '16:00:00', 2, 0, 1),
(2, 'Middle',  'middle',  '12:00:00', '21:00:00', 1, 1, 2),
(3, 'Evening', 'evening', '15:00:00', '00:00:00', 2, 0, 3);

-- ----------------------------------------------------------------------------
-- Jadwal Dinamis Minggu Berjalan (Senin s.d. Minggu minggu ini)
-- Bar: Morning (2), Middle (1), Evening (2) = 5 slot/hari
-- Kitchen: Morning (2), Middle kondisional Jumat-Sabtu (1), Evening (2)
-- ----------------------------------------------------------------------------
SET @senin  = DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY);
SET @selasa = DATE_ADD(@senin, INTERVAL 1 DAY);
SET @rabu   = DATE_ADD(@senin, INTERVAL 2 DAY);
SET @kamis  = DATE_ADD(@senin, INTERVAL 3 DAY);
SET @jumat  = DATE_ADD(@senin, INTERVAL 4 DAY);
SET @sabtu  = DATE_ADD(@senin, INTERVAL 5 DAY);
SET @minggu = DATE_ADD(@senin, INTERVAL 6 DAY);

INSERT INTO schedules (id, tanggal, divisi, shift_id, slot_ke, original_user_id, current_user_id, status_jadwal, catatan, created_by) VALUES
-- SENIN
(1,  @senin, 'bar',     1, 1, 4, 4, 'normal',  NULL, 1),
(2,  @senin, 'bar',     1, 2, 6, 6, 'normal',  NULL, 1),
(3,  @senin, 'bar',     2, 1, 2, 3, 'swapped', 'Tukar shift resmi Alfonso <-> Yogyawan', 1),
(4,  @senin, 'bar',     3, 1, 5, 5, 'normal',  NULL, 1),
(5,  @senin, 'bar',     3, 2, 7, 7, 'normal',  NULL, 1),
(6,  @senin, 'kitchen', 1, 1, 9, 9, 'normal',  NULL, 1),
(7,  @senin, 'kitchen', 1, 2, 10, 10, 'normal', NULL, 1),
(8,  @senin, 'kitchen', 3, 1, 11, 11, 'normal', NULL, 1),
(9,  @senin, 'kitchen', 3, 2, 12, 12, 'normal', NULL, 1),

-- SELASA (Tukar shift + contoh Izin Mendadak < 3 jam yang sudah diisi Backup)
(10, @selasa, 'bar',     1, 1, 3, 2, 'swapped',       'Tukar shift resmi Yogyawan <-> Alfonso', 1),
(11, @selasa, 'bar',     1, 2, 8, 8, 'normal',        NULL, 1),
(12, @selasa, 'bar',     2, 1, 4, 5, 'backup_filled', 'Dimas izin mendadak H-2 jam, dibackup Nadia', 1),
(13, @selasa, 'bar',     3, 1, 6, 6, 'normal',        NULL, 1),
(14, @selasa, 'bar',     3, 2, 7, 7, 'normal',        NULL, 1),
(15, @selasa, 'kitchen', 1, 1, 10, 10, 'normal',      NULL, 1),
(16, @selasa, 'kitchen', 1, 2, 13, 13, 'normal',      NULL, 1),
(17, @selasa, 'kitchen', 3, 1, 9,  9,  'normal',      NULL, 1),
(18, @selasa, 'kitchen', 3, 2, 14, 14, 'normal',      NULL, 1),

-- RABU
(19, @rabu, 'bar',     1, 1, 2, 2, 'normal', NULL, 1),
(20, @rabu, 'bar',     1, 2, 4, 4, 'normal', NULL, 1),
(21, @rabu, 'bar',     2, 1, 6, 6, 'normal', NULL, 1),
(22, @rabu, 'bar',     3, 1, 3, 3, 'normal', NULL, 1),
(23, @rabu, 'bar',     3, 2, 8, 8, 'normal', NULL, 1),
(24, @rabu, 'kitchen', 1, 1, 9, 9, 'normal', NULL, 1),
(25, @rabu, 'kitchen', 1, 2, 11, 11, 'normal', NULL, 1),
(26, @rabu, 'kitchen', 3, 1, 12, 12, 'normal', NULL, 1),
(27, @rabu, 'kitchen', 3, 2, 13, 13, 'normal', NULL, 1),

-- KAMIS
(28, @kamis, 'bar',     1, 1, 5, 5, 'normal', NULL, 1),
(29, @kamis, 'bar',     1, 2, 7, 7, 'normal', NULL, 1),
(30, @kamis, 'bar',     2, 1, 8, 8, 'normal', NULL, 1),
(31, @kamis, 'bar',     3, 1, 2, 2, 'normal', NULL, 1),
(32, @kamis, 'bar',     3, 2, 4, 4, 'normal', NULL, 1),
(33, @kamis, 'kitchen', 1, 1, 10, 10, 'normal', NULL, 1),
(34, @kamis, 'kitchen', 1, 2, 14, 14, 'normal', NULL, 1),
(35, @kamis, 'kitchen', 3, 1, 9,  9,  'normal', NULL, 1),
(36, @kamis, 'kitchen', 3, 2, 11, 11, 'normal', NULL, 1),

-- JUMAT (Weekend ramai: Kitchen pakai 1 orang Middle + contoh Open Backup aktif di Jumat Evening)
(37, @jumat, 'bar',     1, 1, 4, 4, 'normal',      NULL, 1),
(38, @jumat, 'bar',     1, 2, 6, 6, 'normal',      NULL, 1),
(39, @jumat, 'bar',     2, 1, 3, 3, 'normal',      NULL, 1),
(40, @jumat, 'bar',     3, 1, 2, 2, 'normal',      NULL, 1),
(41, @jumat, 'bar',     3, 2, 5, NULL, 'open_backup', 'URGENT: Nadia izin mendadak H-105 menit, butuh 1 pengganti Bar Evening!', 1),
(42, @jumat, 'kitchen', 1, 1, 9, 9, 'normal',      NULL, 1),
(43, @jumat, 'kitchen', 1, 2, 12, 12, 'normal',    NULL, 1),
(44, @jumat, 'kitchen', 2, 1, 13, 13, 'normal',    'Jumat ramai: Kitchen aktifkan 1 kru Middle', 1),
(45, @jumat, 'kitchen', 3, 1, 10, 10, 'normal',    NULL, 1),
(46, @jumat, 'kitchen', 3, 2, 14, 14, 'normal',    NULL, 1),

-- SABTU (Weekend ramai: Bar & Kitchen full 2-1-2)
(47, @sabtu, 'bar',     1, 1, 5, 5, 'normal',   NULL, 1),
(48, @sabtu, 'bar',     1, 2, 8, 8, 'normal',   NULL, 1),
(49, @sabtu, 'bar',     2, 1, 7, 7, 'normal',   NULL, 1),
(50, @sabtu, 'bar',     3, 1, 3, 3, 'normal',   NULL, 1),
(51, @sabtu, 'bar',     3, 2, 6, 6, 'normal',   NULL, 1),
(52, @sabtu, 'kitchen', 1, 1, 10, 10, 'normal', NULL, 1),
(53, @sabtu, 'kitchen', 1, 2, 11, 11, 'normal', NULL, 1),
(54, @sabtu, 'kitchen', 2, 1, 14, 14, 'normal', 'Sabtu ramai: Kitchen aktifkan 1 kru Middle', 1),
(55, @sabtu, 'kitchen', 3, 1, 9,  9,  'normal', NULL, 1),
(56, @sabtu, 'kitchen', 3, 2, 12, 12, 'normal', NULL, 1),

-- MINGGU
(57, @minggu, 'bar',     1, 1, 2, 2, 'normal',   NULL, 1),
(58, @minggu, 'bar',     1, 2, 3, 3, 'normal',   NULL, 1),
(59, @minggu, 'bar',     2, 1, 4, 4, 'normal',   NULL, 1),
(60, @minggu, 'bar',     3, 1, 7, 7, 'normal',   NULL, 1),
(61, @minggu, 'bar',     3, 2, 8, 8, 'normal',   NULL, 1),
(62, @minggu, 'kitchen', 1, 1, 11, 11, 'normal', NULL, 1),
(63, @minggu, 'kitchen', 1, 2, 13, 13, 'normal', NULL, 1),
(64, @minggu, 'kitchen', 3, 1, 10, 10, 'normal', NULL, 1),
(65, @minggu, 'kitchen', 3, 2, 12, 12, 'normal', NULL, 1);

-- Contoh Histori Pengajuan Tukar Shift & Izin Mendadak (< 3 jam = < 180 menit)
INSERT INTO shift_requests
(id, tipe_pengajuan, schedule_id, requester_id, target_user_id, target_schedule_id, alasan, waktu_pengajuan, waktu_mulai_shift, selisih_menit, is_mendadak, status_pengajuan, approved_by, approved_at, catatan_manager)
VALUES
(1, 'tukar', 3, 2, 3, 10, 'Ada jadwal bimbingan dosen siang hari Senin, tukar dengan shift Selasa Morning Yogyawan.',
    CONCAT(DATE_SUB(@senin, INTERVAL 1 DAY), ' 19:30:00'),
    CONCAT(@senin, ' 12:00:00'),
    990, 0, 'approved', 1, CONCAT(DATE_SUB(@senin, INTERVAL 1 DAY), ' 20:15:00'), 'Disetujui, sama-sama divisi Bar.'),

(2, 'izin', 12, 4, 5, NULL, 'Ban motor bocor & demam mendadak pagi menjelang berangkat.',
    CONCAT(@selasa, ' 09:50:00'),
    CONCAT(@selasa, ' 12:00:00'),
    130, 1, 'approved', 1, CONCAT(@selasa, ' 10:20:00'), 'Tercatat izin mendadak (H-2 jam 10 menit). Nadia ambil backup.'),

(3, 'izin', 41, 5, NULL, NULL, 'Mendadak harus mengantar keluarga ke IGD sebelum shift Evening dimulai.',
    CONCAT(@jumat, ' 13:15:00'),
    CONCAT(@jumat, ' 15:00:00'),
    105, 1, 'open_backup', NULL, NULL, NULL),

(4, 'tukar', 40, 2, 8, 48, 'Mohon tukar shift Jumat Evening dengan Sabtu Morning Fajar karena ada kegiatan kampus.',
    CONCAT(@kamis, ' 14:00:00'),
    CONCAT(@jumat, ' 15:00:00'),
    1500, 0, 'pending', NULL, NULL, NULL);

-- Contoh Log Audit Perubahan Jadwal untuk Rekonsiliasi Bot Telegram Manager
INSERT INTO schedule_logs
(schedule_id, request_id, tanggal_shift, divisi, shift_id, jenis_perubahan, user_awal_id, user_aktual_id, keterangan, created_by)
VALUES
(3,  1, @senin,  'bar', 2, 'tukar_shift',   2, 3,    'Tukar shift resmi: Alfonso Praditya digantikan Ignatius Yogyawan (Swap dengan Selasa Morning).', 1),
(10, 1, @selasa, 'bar', 1, 'tukar_shift',   3, 2,    'Tukar shift resmi: Ignatius Yogyawan digantikan Alfonso Praditya (Swap dengan Senin Middle).', 1),
(12, 2, @selasa, 'bar', 2, 'izin_mendadak', 4, NULL, 'Izin Mendadak (< 3 jam): Dimas Saputra mengajukan izin 2 jam 10 menit sebelum shift Middle.', 4),
(12, 2, @selasa, 'bar', 2, 'backup_terisi', 4, 5,    'Backup Terisi: Nadia Putri ditetapkan menggantikan Dimas Saputra pada shift Middle Bar.', 1),
(41, 3, @jumat,  'bar', 3, 'izin_mendadak', 5, NULL, 'Izin Mendadak (< 3 jam): Nadia Putri mengajukan izin 1 jam 45 menit sebelum shift Evening (Menunggu Backup).', 5);
