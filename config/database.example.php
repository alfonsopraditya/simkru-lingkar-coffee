<?php
/**
 * Contoh Konfigurasi Koneksi Database SIM-KRU Lingkar Coffee
 * 
 * Cara penggunaan untuk anggota tim baru (setelah git clone):
 * 1. Salin file ini menjadi: config/database.php
 * 2. Sesuaikan DB_HOST, DB_USER, DB_PASS, dan DB_NAME dengan pengaturan Laragon lokal.
 * 3. Import file database/schema.sql ke MySQL / phpMyAdmin / HeidiSQL.
 */

date_default_timezone_set('Asia/Jakarta');

define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'db_simkru_lingkar');

try {
    $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    die('<div style="font-family:sans-serif;max-width:640px;margin:40px auto;padding:24px;border:1px solid #f5c2c7;background:#f8d7da;color:#842029;border-radius:8px;">'
        . '<h3 style="margin-top:0;">Koneksi Database Gagal</h3>'
        . '<p>Pastikan <strong>MySQL di Laragon</strong> sudah dijalankan dan file <code>database/schema.sql</code> sudah di-import ke database <code>' . htmlspecialchars(DB_NAME) . '</code>.</p>'
        . '<p style="font-size:13px;margin-bottom:0;">Detail teknis: ' . htmlspecialchars($e->getMessage()) . '</p>'
        . '</div>');
}
