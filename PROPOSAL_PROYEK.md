# PROPOSAL PROYEK SISTEM INFORMASI
## Pengembangan Sistem Informasi Manajemen Jadwal, Pertukaran Shift, dan Rekapitulasi Kru (SIM-KRU) Berbasis Web
**Studi Kasus: Lingkar Coffee an Idea, Sirojudin, Semarang**

---

### Identitas Proyek
* **Mata Kuliah:** Manajemen Proyek (Proyek Ujian Akhir Semester)
* **Nama Sistem:** SIM-KRU Lingkar Coffee
* **Objek Studi Kasus:** Lingkar Coffee an Idea, Jl. Sirojudin, Tembalang, Semarang
* **Durasi Pelaksanaan:** 7 Hari Kalender
* **Teknologi Utama:** PHP Native, MySQL (Laragon), Bootstrap, Git Bash & GitHub
* **Tim Pelaksana:**
  1. **[Nama Lengkap Kamu]** (`[NIM Kamu]`) — *Project Manager & Developer Modul Master & Penjadwalan*
  2. **Yogi [Nama Lengkap Yogi]** (`[NIM Yogi]`) — *System Analyst & Developer Modul Operasional Shift & Rekapitulasi*

---

## BAB I: PENDAHULUAN

### 1.1 Latar Belakang Masalah
**Lingkar Coffee an Idea** yang berlokasi di kawasan Sirojudin, Tembalang, Semarang merupakan unit usaha di bidang *Food and Beverage* (F&B) dengan ritme operasional harian yang padat. Operasional kedai dijalankan oleh kru yang terbagi ke dalam dua divisi utama, yaitu **Divisi Bar** dan **Divisi Kitchen**, dengan status kepegawaian campuran antara pekerja tetap (**Full-time**) dan pekerja paruh waktu (**Part-time**). Dalam satu hari operasional, jam kerja terbagi menjadi tiga pembagian waktu (*shift*), yaitu **Morning** (`07.00 – 16.00`), **Middle** (`12.00 – 21.00`, yang bersifat kondisional khususnya pada Divisi Kitchen), serta **Evening** (`15.00 – 00.00`).

Saat ini, pencatatan presensi kehadiran harian (*clock-in* dan *clock-out*) di Lingkar Coffee an Idea sebenarnya telah berjalan dengan baik dan praktis menggunakan **Bot Telegram**. Namun, kendala utama justru terjadi pada proses **pra-kehadiran dan pengendalian perubahan jadwal** yang masih mengandalkan percakapan manual di grup **WhatsApp**.

Berdasarkan observasi lapangan, terdapat tiga permasalahan krusial yang sering menghambat operasional dan menyulitkan *Manager*:
1. **Distribusi jadwal tidak terpusat:** File atau pesan jadwal mingguan di grup WhatsApp mudah tertumpuk oleh percakapan harian.
2. **Izin mendadak mendekati jam operasional:** Sering terjadi kru mengajukan izin tidak dapat masuk kerja pada jam-jam kritis menjelang *shift* dimulai (kurang dari 3 jam sebelum jam kerja), sehingga *Manager* maupun rekan kerja kesulitan mencari kru pengganti (*backup*) dari divisi yang sama secara cepat.
3. **Pertukaran *shift* (*shift swap*) tidak terekam pada rekapan resmi:** Kesepakatan tukar jadwal antar kru yang hanya terjadi via obrolan WhatsApp sering kali luput dari catatan *Manager*. Akibatnya, ketika *Manager* melakukan rekonsiliasi data antara **Jadwal Awal** dengan **Rekapitulasi Absensi Bot Telegram** di akhir periode, data terlihat tidak sinkron dan membingungkan.

Oleh karena itu, dibutuhkan sebuah sistem berbasis web yang **komplementer** (melengkapi alur Bot Telegram yang sudah efektif, bukan menggantikannya secara paksa) sebagai pusat kendali jadwal mingguan, pencatatan resmi pertukaran *shift*, penanganan izin mendadak beserta pencarian kru pengganti, hingga penyajian rekapitulasi *shift* aktual yang akurat.

### 1.2 Rumusan Masalah
1. Bagaimana merancang dan membangun sistem informasi penjadwalan kru Divisi Bar dan Kitchen yang terpusat dan mudah diakses melalui perangkat seluler maupun komputer?
2. Bagaimana mengelola alur pertukaran *shift* serta pengajuan izin—khususnya pendeteksian otomatis **izin mendadak (`< 3 jam` sebelum *shift* dimulai)** dan pencarian kru pengganti (*backup*)—agar setiap perubahan tercatat secara *real-time*?
3. Bagaimana menyajikan laporan rekapitulasi *shift* aktual beserta histori perubahan jadwal guna memudahkan *Manager* dalam mencocokkan data dengan rekap presensi Bot Telegram?
4. Bagaimana menerapkan metodologi Manajemen Proyek dan kolaborasi kode menggunakan **Git Bash** serta **GitHub** secara terstruktur dalam batas waktu 7 hari pengerjaan?

### 1.3 Tujuan Proyek
1. Menghasilkan website **SIM-KRU Lingkar Coffee** menggunakan PHP Native dan MySQL dalam durasi 7 hari kerja.
2. Menyediakan fitur deteksi otomatis status **Izin Mendadak** apabila pengajuan dilakukan kurang dari 3 jam sebelum jam *shift* dimulai, disertai rekomendasi kru satu divisi yang sedang libur (*OFF*) sebagai kandidat pengganti.
3. Menyediakan halaman rekapitulasi *shift* sah dan log perubahan jadwal (*jadwal awal vs pelaksana aktual*) bagi *Manager*.
4. Mendokumentasikan seluruh siklus manajemen proyek (perencanaan tugas, pembagian cabang kode, *code review*, dan integrasi rilis) menggunakan ekosistem Git dan GitHub.

### 1.4 Manfaat Proyek
* **Bagi Manager Lingkar Coffee:** Menghilangkan kebingungan saat mencocokkan jadwal dengan rekap Bot Telegram, mempercepat pencarian kru *backup* saat ada izin mendadak, dan memantau kedisiplinan kru berdasarkan riwayat izin mendadak.
* **Bagi Kru (Bar & Kitchen):** Memudahkan pengecekan jadwal kerja mingguan, transparansi saat melakukan tukar *shift*, dan kejelasan pencatatan tambahan *shift* bagi kru yang mengambil *backup*.

---

## BAB II: RUANG LINGKUP PROYEK (*PROJECT SCOPE MANAGEMENT*)

Agar proyek dapat diselesaikan tepat waktu dalam **7 hari** dengan kualitas optimal, ruang lingkup proyek dibatasi secara tegas sebagai berikut:

### 2.1 Ruang Lingkup Fungsional (*In-Scope*)
1. **Modul Autentikasi & Manajemen Pengguna:**
   * Login berbasis *session* dengan 2 hak akses (*Role*): **Manager** dan **Crew**.
2. **Modul Master Data Kru & Shift:**
   * Pengelolaan profil kru: Nama, Username, Divisi (`Bar` / `Kitchen`), Tipe Kontrak (`Full-time` / `Part-time`), Nomor WhatsApp/Telegram, dan Status Aktif.
   * Pengaturan jam *shift*: `Morning (07.00 - 16.00)`, `Middle (12.00 - 21.00)`, dan `Evening (15.00 - 00.00)`.
3. **Modul Penjadwalan Mingguan:**
   * Penyusunan jadwal kru per tanggal untuk Divisi Bar dan Divisi Kitchen (mendukung fleksibilitas pengosongan *shift Middle* pada Divisi Kitchen).
   * Tampilan tabel/kalender jadwal mingguan yang responsif untuk dilihat kru lewat *smartphone*.
4. **Modul Pertukaran Shift, Izin Mendadak, & Backup:**
   * **Tukar Shift (*Shift Swap*):** Pengajuan pertukaran jadwal antar kru pada divisi yang sama dengan persetujuan (*approval*) Manager.
   * **Pengajuan Izin & Indikator Izin Mendadak (`< 3 Jam`):** Sistem menghitung selisih waktu antara jam pengajuan dengan jam mulai *shift*. Jika selisih waktu **kurang dari 3 jam**, pengajuan otomatis diberi label **Izin Mendadak (*Urgent*)**.
   * **Pencarian Pengganti / *Open Backup*:** Slot jadwal kru yang izin otomatis ditandai membutuhkan pengganti dan sistem menampilkan daftar kru dari divisi yang sama yang sedang tidak memiliki jadwal (*OFF*) pada hari tersebut agar dapat mengambil/ditugaskan sebagai *backup*.
5. **Modul Rekapitulasi Shift Aktual & Log Perubahan:**
   * Rekapitulasi per periode untuk setiap kru: Total *Shift* Normal, Total Tukar *Shift*, Total *Backup* Diambil, Total Izin Terencana, dan Total Izin Mendadak (`< 3 jam`).
   * Log audit perubahan jadwal (*Kru Asli -> Kru Pengganti + Alasan + Waktu Pengajuan*) sebagai acuan pencocokan dengan Bot Telegram.

### 2.2 Batasan Proyek (*Out-of-Scope*)
* Sistem **tidak menggantikan** proses *absen masuk/pulang* harian yang sudah berjalan menggunakan Bot Telegram.
* Sistem tidak menangani transaksi penjualan kasir (*Point of Sales*), inventaris bahan baku, maupun transfer penggajian perbankan otomatis.

---

## BAB III: ORGANISASI TIM & MATRIKS TANGGUNG JAWAB

Proyek dikerjakan oleh tim beranggotakan **2 orang** dengan pembagian modul yang terisolasi agar meminimalkan konflik penggabungan kode (*merge conflict*) pada Git:

### 3.1 Pembagian Peran Tim
| Nama Anggota | Peran Proyek | Tanggung Jawab Modul Teknis |
| :--- | :--- | :--- |
| **[Nama Kamu]** | *Project Manager* & *Developer 1* | Inisialisasi Repo Git/GitHub, Desain Skema Database, Autentikasi Login, Modul Master Kru & Shift, serta Modul Penjadwalan Mingguan (`Bar` & `Kitchen`). |
| **Yogi** | *System Analyst* & *Developer 2* | Manajemen *Board* Dokumentasi Pengujian, Modul Tukar *Shift*, Modul Izin & Logika Deteksi Izin Mendadak (`< 3 Jam`) + *Backup*, serta Modul Rekapitulasi *Manager*. |

### 3.2 Matriks RACI (*Responsible, Accountable, Consulted, Informed*)
Keterangan: **R** = *Responsible* (Pelaksana), **A** = *Accountable* (Penanggung Jawab Akhir), **C** = *Consulted* (Tempat Diskusi), **I** = *Informed* (Diberi Informasi).

| Aktivitas / Deliverable | [Nama Kamu] | Yogi |
| :--- | :---: | :---: |
| Penyusunan Proposal & Perencanaan WBS | **A / R** | **C** |
| Setup Repository GitHub, Branching, & Skema Database | **A / R** | **I** |
| Pengembangan Modul Auth, Master Kru, & Jadwal Shift | **A / R** | **C** (Code Reviewer) |
| Pengembangan Modul Tukar Shift, Izin `< 3 Jam`, & Backup | **C** (Code Reviewer) | **A / R** |
| Pengembangan Modul Rekapitulasi & Log Perubahan Jadwal | **C** (Code Reviewer) | **A / R** |
| Pengujian Integrasi (*Testing*) & Rilis ke Branch `main` | **A / R** | **R** |

---

## BAB IV: PERENCANAAN WAKTU & WBS (*PROJECT TIME MANAGEMENT*)

### 4.1 Jadwal Pelaksanaan Proyek (Timeline 7 Hari)

| Hari | Tahapan (*Milestone*) | Aktivitas Utama | PIC | Output / Artefak GitHub |
| :---: | :--- | :--- | :---: | :--- |
| **Hari 1** | *M1: Inisiasi & Pondasi* | Finalisasi proposal, pembuatan repo GitHub, *Kanban Project Board*, *Issues*, serta pembuatan `schema.sql` & *template layout*. | Kamu & Yogi | Repo aktif, `main` & `develop` siap, DB siap |
| **Hari 2** | *M1: Inisiasi & Pondasi* | Pembuatan sistem Login multi-role (`Manager` & `Crew`) dan halaman Dashboard ringkasan awal. | Kamu (Dibantu Yogi) | PR `feat/auth-login` merged ke `develop` |
| **Hari 3** | *M2: Modul Inti* | **[Kamu]** CRUD Data Kru (`Bar`/`Kitchen`, `Full`/`Part-time`) & Master Shift.<br>**[Yogi]** Form pengajuan Izin & logika deteksi otomatis `< 3 jam` (*Izin Mendadak*). | Paralel | PR `feat/master-kru` & PR `feat/izin-mendadak` |
| **Hari 4** | *M2: Modul Inti* | **[Kamu]** Penyusunan & tabel Jadwal Mingguan.<br>**[Yogi]** Fitur Tukar *Shift* (*Swap*) & daftar rekomendasi kru *OFF* untuk ambil *Backup*. | Paralel | PR `feat/jadwal-mingguan` & PR `feat/tukar-dan-backup` |
| **Hari 5** | *M2: Modul Inti* | **[Kamu]** Tampilan jadwal responsif sisi Kru & filter divisi.<br>**[Yogi]** Persetujuan (*Approval*) Manager yang otomatis memperbarui jadwal & mencatat log histori. | Paralel | PR `feat/view-jadwal-kru` & PR `feat/approval-manager` |
| **Hari 6** | *M3: Rekap & QA* | **[Yogi]** Halaman Rekapitulasi *Shift* Sah & cetak/ekspor laporan.<br>**[Kamu]** *Testing* menyeluruh, perbaikan *bug* tampilan, & validasi skenario kasus. | Kamu & Yogi | PR `feat/rekap-shift` & PR `fix/ui-dan-validasi` |
| **Hari 7** | *M3: Rilis Akhir* | Penggabungan akhir (`develop` -> `main`), penulisan `README.md` proyek, rekap *screenshot* aktivitas Git/GitHub, dan persiapan presentasi UAS. | Kamu & Yogi | Release `v1.0` pada `main` & Laporan siap |

---

## BAB V: SPESIFIKASI TEKNIS & IMPLEMENTASI GIT/GITHUB

### 5.1 Spesifikasi Lingkungan Pengembangan
* **Bahasa Pemrograman:** PHP 8.x (PHP Native).
* **Basis Data:** MySQL / MariaDB (Laragon).
* **Antarmuka Pengguna (*Frontend*):** HTML5, CSS3, Bootstrap 5.
* **Version Control & Manajemen Proyek:** Git (via **Git Bash** CLI) dan **GitHub**.

### 5.2 Standar Manajemen Konfigurasi Git & GitHub
1. **Pelacakan Tugas (*Issue Tracking*):** Seluruh fitur pada WBS didaftarkan sebagai **GitHub Issues**, diberi bobot target (*Milestone*), dan dipantau pergerakannya pada papan **GitHub Projects** (*To Do*, *In Progress*, *In Review*, *Done*).
2. **Isolasi Cabang (*Branching Strategy*):**
   * `main` untuk kode rilis akhir yang stabil.
   * `develop` untuk integrasi kode harian tim.
   * `feat/<nama-fitur>` dan `fix/<nama-perbaikan>` untuk pengerjaan mandiri di masing-masing laptop melalui **Git Bash**.
3. **Standarisasi Commit & *Peer Review*:** Setiap pesan *commit* mengikuti format *Conventional Commits* (`feat:`, `fix:`, `docs:`, `chore:`), dan penggabungan ke `develop` wajib melewati **Pull Request (PR)** yang ditinjau oleh rekan satu tim.

---

## BAB VI: ANALISIS RISIKO PROYEK (*PROJECT RISK MANAGEMENT*)

| ID | Potensi Risiko | Dampak | Tingkat Risiko | Strategi Mitigasi |
| :-: | :--- | :--- | :---: | :--- |
| **R1** | Durasi pengerjaan sangat singkat (hanya 7 hari). | Fitur tidak selesai saat *deadline* UAS. | Tinggi | Membatasi *scope* pada MVP inti menggunakan PHP Native yang sudah dikuasai tim tanpa waktu belajar *framework* baru. |
| **R2** | Terjadi *Merge Conflict* di Git saat Kamu dan Yogi mengedit kode bersamaan. | Menghambat integrasi kode dan membuang waktu perbaikan. | Sedang | Memisahkan folder modul kerja (`kru/` & `jadwal/` vs `pengajuan/` & `rekap/`) serta disiplin melakukan `git pull origin develop` sebelum membuat *branch* baru. |
| **R3** | Perbedaan konfigurasi database lokal Laragon antar laptop anggota tim. | Aplikasi error saat dijalankan di laptop rekan tim. | Sedang | Mengabaikan file `config/database.php` via `.gitignore`, menyediakan `database.example.php`, dan selalu memperbarui `database/schema.sql`. |
| **R4** | Kesalahan perhitungan waktu pada indikator *Izin Mendadak* (`< 3 jam`). | Status izin salah terdeteksi akibat perbedaan zona waktu server PHP. | Rendah | Mengatur zona waktu eksplisit `date_default_timezone_set('Asia/Jakarta');` pada file konfigurasi utama PHP. |

---

## BAB VII: PENUTUP

Demikian proposal proyek pengembangan **SIM-KRU Lingkar Coffee** ini disusun sebagai acuan perencanaan, pelaksanaan, pengendalian ruang lingkup, serta kolaborasi kode berbasis Git dan GitHub pada Ujian Akhir Semester mata kuliah Manajemen Proyek. Dengan fokus menyelesaikan permasalahan nyata pada penjadwalan *shift*, izin mendadak (`< 3 jam`), dan rekonsiliasi rekapitulasi kru di **Lingkar Coffee an Idea, Sirojudin, Semarang**, sistem ini diharapkan memberikan solusi tepat guna yang realistis dan terukur.
