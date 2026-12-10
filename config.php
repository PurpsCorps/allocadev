<?php
/**
 * Konfigurasi aplikasi SIALOKASI.
 * Default sudah cocok untuk Laragon (MySQL user "root" tanpa password).
 * Setiap nilai bisa ditimpa lewat environment variable dengan nama yang sama.
 */

define('APP_NAME', 'SIALOKASI');
define('APP_FULLNAME', 'Sistem Alokasi Sumber Daya Multi-Proyek dan Perencanaan Kapasitas Developer');

// --- Basis data (MySQL 8) ---
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'sialokasi');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');
define('DB_SOCKET', getenv('DB_SOCKET') ?: ''); // opsional, kosongkan untuk koneksi TCP

// --- Layanan AI ringkasan naratif (AI-02) ---
// Isi API key Anthropic di environment variable ANTHROPIC_API_KEY (disarankan)
// atau langsung di sini. Jika kosong, sistem otomatis memakai ringkasan berbasis template.
define('AI_API_KEY', getenv('ANTHROPIC_API_KEY') ?: '');
define('AI_MODEL', 'claude-opus-5-5');
define('AI_TIMEOUT', 25); // detik

date_default_timezone_set('Asia/Jakarta');
