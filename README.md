# SIM-KRU Lingkar Coffee an Idea

**Sistem Informasi Manajemen Jadwal, Pertukaran Shift, dan Rekapitulasi Kru Berbasis Web**  
*Studi Kasus: Lingkar Coffee an Idea, Jl. Sirojudin, Tembalang, Semarang*

Proyek Ujian Akhir Semester — Mata Kuliah **Manajemen Proyek**  
Program Studi Sistem Informasi, Fakultas Ilmu Komputer, **Universitas Katolik Soegijapranata Semarang (2026)**

---

## Tim Pengembang
1. **Alfonso Praditya Galuh Mahesa** (`23.N4.0003`) — *Project Manager & Developer Modul Fondasi, Master Kru, & Penjadwalan*
2. **Ignatius Yogyawan** (`23.N4.0006`) — *System Analyst & Developer Modul Pertukaran Shift, Izin Mendadak (< 3 Jam), Backup, & Rekapitulasi*

---

## Fitur Utama Sistem
1. **Autentikasi Multi-Role (`Manager` & `Crew`)** menggunakan PHP Session & *Password Hashing* (`bcrypt`).
2. **Master Data Kru & Konfigurasi Shift:**
   * Mendukung **Divisi Bar** & **Divisi Kitchen** dengan status **Full-time** & **Part-time**.
   * Konfigurasi jam shift: **Morning** (`07.00–16.00`), **Middle** (`12.00–21.00`, kondisional/opsional pada Kitchen), dan **Evening** (`15.00–00.00`).
3. **Penjadwalan Shift Mingguan Responsif:**
   * Penyusunan matriks jadwal mingguan oleh Manager dengan proteksi anti-jadwal ganda di hari yang sama.
   * Tampilan jadwal responsif di ponsel kru lengkap dengan sorotan jadwal pribadi.
4. **Deteksi Otomatis Izin Mendadak (`< 3 Jam`) & Bursa Shift Backup (*Open Backup*):**
   * Menghitung otomatis selisih menit antara waktu pengajuan dan waktu mulai shift (`Asia/Jakarta`). Pengajuan `< 180 menit` (`< 3 jam`) otomatis dilabeli **Izin Mendadak**.
   * Menyaring dan merekomendasikan daftar **kru aktif satu divisi yang sedang OFF** pada tanggal terkait agar dapat mengambil/ditetapkan sebagai *backup*.
5. **Pertukaran Shift (*Shift Swap*) Tercatat:**
   * Pengajuan tukar shift sesama divisi yang otomatis memperbarui jadwal aktual setelah disetujui Manager tanpa menghilangkan histori jadwal awal.
6. **Rekapitulasi Shift Aktual & Log Audit Perubahan (Pendamping Bot Telegram):**
   * Rekapitulasi total shift normal, tukar shift, *backup* diambil, izin terencana, dan frekuensi izin mendadak (`< 3 jam`), dilengkapi fitur ekspor **CSV** dan **Cetak Laporan**.

---

## Cara Instalasi & Menjalankan di Laragon

1. Pastikan **Apache/Nginx** dan **MySQL** di **Laragon** sudah berstatus *Running*.
2. Letakkan atau arahkan folder proyek ini ke dalam `C:\laragon\www\simkru-lingkar` (atau atur *Document Root* Laragon ke `C:\MANPRO`).
3. Salin file contoh konfigurasi database:
   ```bash
   cp config/database.example.php config/database.php
   ```
4. Buka **HeidiSQL** atau **phpMyAdmin** di Laragon, lalu *import* file:
   ```text
   database/schema.sql
   ```
   *(Otomatis membuat database `db_simkru_lingkar`, 5 tabel relasional, serta data jadwal minggu berjalan).*
5. Akses aplikasi melalui browser: `http://localhost/simkru-lingkar` (atau `http://localhost/` jika menjadi *Document Root*).

---

## Akun Demo Pengujian
Seluruh akun demo menggunakan password: **`123456`**

| Username | Role | Divisi | Status |
| :--- | :--- | :--- | :--- |
| `manager` | **Manager** | - | Full-time |
| `alfonso` | **Crew** | Bar | Part-time |
| `yogyawan` | **Crew** | Bar | Part-time |
| `dimas` | **Crew** | Bar | Full-time |
| `nadia` | **Crew** | Bar | Part-time |
| `bagas` | **Crew** | Kitchen | Full-time |
| `sinta` | **Crew** | Kitchen | Full-time |
| `reza` | **Crew** | Kitchen | Part-time |
