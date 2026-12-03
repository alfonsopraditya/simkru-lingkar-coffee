# Daftar GitHub Issues & Skenario Branching Tim (Alfonso & Yogyawan)

Dokumen ini memudahkan **Alfonso (23.N4.0003)** dan **Ignatius Yogyawan (23.N4.0006)** menyiapkan papan **GitHub Projects**, **Milestones**, **Issues**, serta mempraktikkan **Branching & Pull Request via Git Bash** sesuai Proposal Proyek.

---

## A. 3 Milestones yang Dibuat di GitHub
1. `M1: Pondasi & Autentikasi` (Hari 1 – Hari 2)
2. `M2: Pengembangan Modul Inti` (Hari 3 – Hari 5)
3. `M3: Rekapitulasi, Pengujian & Rilis UAS` (Hari 6 – Hari 7)

---

## B. Daftar 8 GitHub Issues (Siap Copy-Paste ke Tab Issues)

| No | Judul Issue | Milestone | Assignee (PIC) | Nama Branch Git Bash |
| :-: | :--- | :--- | :--- | :--- |
| `#1` | Inisialisasi skema database (`schema.sql`), `.gitignore`, dan konfigurasi dasar | M1 | Alfonso | `feat/pondasi-database` |
| `#2` | Pembuatan autentikasi login multi-role (`Manager` & `Crew`) dan kerangka layout | M1 | Alfonso | `feat/auth-dan-layout` |
| `#3` | Pengembangan modul Master Data Kru (Bar/Kitchen, Full/Part-time) & Jam Shift | M2 | Alfonso | `feat/master-kru-shift` |
| `#4` | Pengembangan form pengajuan izin & logika deteksi otomatis Izin Mendadak (`< 3 jam`) | M2 | Yogyawan | `feat/izin-mendadak` |
| `#5` | Pengembangan modul penyusunan & tampilan Jadwal Shift Mingguan responsif | M2 | Alfonso | `feat/jadwal-mingguan` |
| `#6` | Pengembangan fitur Tukar Shift sesama divisi & Bursa Shift Backup (Rekomendasi Kru OFF) | M2 | Yogyawan | `feat/tukar-dan-backup` |
| `#7` | Pengembangan halaman persetujuan Manager & Rekapitulasi Shift Sah + Log Audit | M3 | Yogyawan | `feat/rekap-dan-approval` |
| `#8` | Pengujian akhir Black Box, dokumentasi `README.md`, dan rilis `v1.0` ke `main` | M3 | Alfonso & Yogyawan | `chore/rilis-akhir` |

---

## C. Urutan Perintah Git Bash untuk Mengunggah Bertahap per Modul (Agar Grafik Git Rapi!)

Jika kalian ingin riwayat *commit* dan *Pull Request* di GitHub terekam per modul sesuai pembagian kerja di proposal, jalankan dari **Git Bash** di folder `C:\MANPRO`:

```bash
# 1. Inisialisasi repo & branch main awal (Alfonso)
git init
git add .gitignore config/database.example.php config/helpers.php database/schema.sql README.md docs/
git commit -m "chore: inisialisasi struktur proyek dan skema database SIM-KRU"
git branch -M main
git remote add origin https://github.com/USERNAME_GITHUB_KAMU/simkru-lingkar-coffee.git
git push -u origin main

# 2. Buat branch develop
git checkout -b develop
git push -u origin develop

# 3. Contoh Branch Fitur Alfonso (Auth & Layout)
git checkout -b feat/auth-dan-layout
git add index.php assets/ includes/ auth/ dashboard.php
git commit -m "feat: tambah sistem login session multi-role dan dashboard utama"
git push -u origin feat/auth-dan-layout
# -> Buka GitHub: Buat Pull Request feat/auth-dan-layout -> develop (minta Yogyawan review & merge!)

# 4. Contoh Branch Fitur Alfonso (Master Kru & Jadwal)
git checkout develop && git pull origin develop
git checkout -b feat/kru-dan-jadwal
git add kru/ jadwal/
git commit -m "feat: tambah modul master kru dan penjadwalan mingguan bar serta kitchen"
git push -u origin feat/kru-dan-jadwal
# -> Buka GitHub: Buat Pull Request feat/kru-dan-jadwal -> develop

# 5. Contoh Branch Fitur Yogyawan (Izin < 3 Jam, Tukar Shift, Backup, & Rekap)
# Di laptop Yogyawan (atau setelah git pull origin develop):
git checkout develop && git pull origin develop
git checkout -b feat/operasional-dan-rekap
git add pengajuan/ rekap/
git commit -m "feat: tambah modul izin mendadak <3 jam, tukar shift, backup, dan rekapitulasi"
git push -u origin feat/operasional-dan-rekap
# -> Buka GitHub: Buat Pull Request feat/operasional-dan-rekap -> develop (Alfonso review & merge!)

# 6. Rilis Akhir UAS: Buat Pull Request di GitHub dari develop -> main!
```
