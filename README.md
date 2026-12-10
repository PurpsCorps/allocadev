# SIALOKASI

**Sistem Alokasi Sumber Daya Multi-Proyek dan Perencanaan Kapasitas Kemampuan Developer**
Implementasi aplikasi web dari Laporan UAS Manajemen Proyek Sistem Informasi, Kelompok 4 SIBIL 5B, Universitas Sriwijaya.

Teknologi: PHP 8 (native, tanpa framework), MySQL 8, Chart.js (CDN). Tidak perlu Composer.

## Cara menjalankan di Laragon

1. Salin folder `sialokasi` ke `C:\laragon\www\sialokasi`.
2. Jalankan Laragon, lalu klik **Start All** (Apache/Nginx + MySQL).
3. Buka `http://localhost/sialokasi/install.php` (atau `http://sialokasi.test/install.php` bila auto virtual host aktif), lalu klik **Pasang sekarang**.
   Installer membuat database `sialokasi`, seluruh tabel, dan data demo.
4. Buka `http://localhost/sialokasi/` lalu login.
5. Setelah selesai, hapus atau ganti nama `install.php` agar database tidak bisa di-reset orang lain.

Koneksi database diatur di `config.php` (default Laragon: host `127.0.0.1`, user `root`, tanpa password).

## Akun demo

Semua akun demo memakai kata sandi **`password123`**.

| Peran | Email | Yang bisa dicoba |
|---|---|---|
| Project Manager | `pm@sialokasi.test` | Form alokasi + rekomendasi Top-3, pratinjau threshold, proyek, laporan |
| Project Manager 2 | `pm2@sialokasi.test` | PM lain, untuk melihat bentrok alokasi lintas PM |
| Admin / HR | `admin@sialokasi.test` | Data engineer & multi-tag skill, ambang batas, akun pengguna |
| Engineer | `andi@sialokasi.test` | Dashboard pribadi (Andi sedang overbooked 46 jam) |
| Manajemen | `manajemen@sialokasi.test` | Dashboard tim, tren, laporan & unduh CSV |

Setiap engineer juga punya akun `namadepan@sialokasi.test` (misalnya `siti@`, `budi@`, `gilang@`).

## Pemetaan fitur ke laporan

| Kebutuhan | Halaman / file |
|---|---|
| FR-01 Autentikasi & RBAC 4 peran | `login.php`, `includes/auth.php`, `users.php` (matriks hak akses) |
| FR-02 Data engineer & multi-tag skill | `engineers.php` (CRUD, pencarian, filter multi-skill) |
| FR-03 Manajemen alokasi proyek | `allocations.php`, `projects.php` |
| FR-04 Dashboard beban kerja | `dashboard.php`, `includes/dashboard_engineer.php` |
| FR-05 Peringatan threshold | `alerts.php`, banner merah + konfirmasi di form alokasi |
| FR-06 Laporan & rekap histori | `reports.php` (filter periode/proyek/engineer, unduh CSV, cetak) |
| FR-07 / AI-01 Rekomendasi Top-3 | `includes/recommend.php`, `api/recommend.php` |
| FR-08 / AI-02 Ringkasan naratif | `includes/ai.php` (kotak "Ringkasan AI (Saran)" di dashboard) |
| FR-09 Riwayat rekomendasi & cache AI | `history.php`, tabel `recommendation_logs` & `ai_summary_cache` |
| Design System (Tabel 9.1) | `assets/style.css` |

### Status utilisasi

Idle < 50% · Optimal 50–85% · Mendekati batas 86–100% · Overbooked > 100% dari ambang batas (default 40 jam/minggu, dapat diubah Admin/HR di **Pengaturan**).

### Rekomendasi Top-3 (AI-01)

1. *Hard filter*: engineer yang akan melewati ambang batas, atau sudah bertugas di proyek yang sama minggu itu, dikeluarkan.
2. Skor = 70% kecocokan skill + 30% sisa kapasitas setelah alokasi.
3. Tiga skor tertinggi ditampilkan; PM tetap yang memutuskan. Setiap penyimpanan alokasi dicatat di Riwayat Rekomendasi.

### Ringkasan naratif (AI-02)

Tanpa API key, dashboard memakai ringkasan berbasis template (fallback otomatis). Untuk memakai LLM (Claude), isi environment variable `ANTHROPIC_API_KEY` di server, atau konstanta `AI_API_KEY` di `config.php`. Hasil ringkasan disimpan sebagai cache per minggu dan hanya dibuat ulang saat data alokasi berubah atau tombol **Perbarui** ditekan. Data yang dikirim hanya angka agregasi dan nama engineer, tanpa email.

## Struktur folder

```
sialokasi/
├── config.php              konfigurasi DB & AI
├── install.php             pembuat tabel + data demo
├── login.php / logout.php
├── dashboard.php           dashboard tim & pribadi
├── engineers.php           data engineer + skill
├── projects.php            proyek
├── allocations.php         form alokasi + panel Top-3
├── alerts.php              peringatan threshold
├── reports.php             laporan & rekap (CSV)
├── history.php             riwayat rekomendasi
├── users.php               akun & RBAC
├── settings.php            ambang batas & status AI
├── api/recommend.php       endpoint JSON rekomendasi
├── includes/               bootstrap, db, auth, helper, AI, layout
├── assets/                 style.css, app.js
└── database/schema.sql     skema MySQL 8
```
