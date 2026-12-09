# SIM-KRU Lingkar Coffee an Idea

**Sistem Informasi Manajemen Jadwal, Pertukaran Shift, dan Rekapitulasi Kru Berbasis Web**  
*Studi Kasus: Lingkar Coffee an Idea, Jl. Sirojudin, Tembalang, Semarang*

Proyek Ujian Akhir Semester — Mata Kuliah **Manajemen Proyek**  
Program Studi Sistem Informasi, Fakultas Ilmu Komputer, **Universitas Katolik Soegijapranata Semarang (2026)**

---

## Pembagian Peran & Modul Tim Pengembang

| Nama & NIM | Peran Proyek | Tanggung Jawab Direktori & Modul |
| :--- | :--- | :--- |
| **Alfonso Praditya Galuh Mahesa** (`23.N4.0003`) | *Project Manager & Developer Sisi User (Kru)* | Pondasi proyek (`config/`, `database/`, `includes/`), Autentikasi (`auth/`), serta seluruh **Portal User / Kru (`crew/`)**: Dashboard Kru, Jadwal Shift Mingguan Kru, Form Pengajuan Izin (`< 3 Jam`), Form Pertukaran Shift & Riwayat, Klaim Bursa Shift Backup, dan Pengaturan Profil/Akun Kru. |
| **Ignatius Yogyawan** (`23.N4.0006`) | *System Analyst & Developer Sisi Admin (Manager)* | Seluruh **Panel Admin / Manager (`manager/`)**: Dashboard Eksekutif Manager, CRUD Master Data Kru & Konfigurasi Jam/Kuota Shift (`2-1-2`), Monitoring & Matriks Penyusunan Jadwal Mingguan, Panel Persetujuan (*Approval*) Izin/Tukar & Penetapan Pengganti Backup, serta Laporan Rekapitulasi Shift Sah, Log Audit, Cetak PDF, & Export CSV. |

---

## Arsitektur Direktori Sistem

```text
simkru-lingkar-coffee/
├── assets/css/             # Stylesheet tema Lingkar Coffee responsif & print-friendly
├── auth/                   # Login & Logout multi-role (Manager / Crew)
├── config/                 # Koneksi PDO MySQL (.gitignore) & helper logika < 3 jam
├── crew/                   # [MODUL ALFONSO] Seluruh fitur Portal User / Kru (Bar & Kitchen)
│   ├── dashboard.php       # Ringkasan jadwal kru, alert backup divisi, & pengajuan aktif
│   ├── jadwal.php          # Papan jadwal mingguan kru & filter shift pribadi
│   ├── izin.php            # Pengajuan izin + kalkulasi otomatis Izin Mendadak (< 3 jam)
│   ├── tukar.php           # Pengajuan tukar shift sesama divisi & riwayat pengajuan kru
│   ├── backup.php          # Bursa shift kosong divisi untuk klaim backup saat kru OFF
│   └── profil.php          # Pembaruan kontak WA/Telegram & ganti password mandiri kru
├── manager/                # [MODUL YOGYAWAN] Seluruh fitur Panel Admin / Manager
│   ├── dashboard.php       # Pusat kendali operasional harian & antrean persetujuan
│   ├── kru.php             # Master data kru (Bar/Kitchen, Full/Part-time) & kuota shift
│   ├── kru_form.php        # Tambah & edit akun kepegawaian kru
│   ├── jadwal.php          # Monitoring jadwal induk seluruh divisi
│   ├── jadwal_kelola.php   # Matriks penyusunan jadwal (Morning 2, Middle 1, Evening 2)
│   ├── approval.php        # Persetujuan tukar shift, izin, & penunjukan kru pengganti OFF
│   └── rekap.php           # Rekapitulasi shift aktual, log audit, ekspor CSV, & cetak PDF
├── database/schema.sql     # Skema 5 tabel relasional & seed data minggu berjalan
└── includes/               # Header, Sidebar dinamis per role, & Footer
```

---

## Cara Instalasi di Laragon

1. Jalankan **Apache** dan **MySQL** di **Laragon**.
2. Salin `config/database.example.php` menjadi `config/database.php`.
3. Import `database/schema.sql` ke MySQL / HeidiSQL / phpMyAdmin.
4. Buka aplikasi melalui `http://localhost` (password default seluruh akun demo: **`123456`**).
