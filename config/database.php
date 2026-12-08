<?php
/**
 * Konfigurasi Koneksi Database (PDO MySQL)
 * Mini CRM - Customer Relationship Management
 */

define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'mini_crm');
define('DB_USER', 'root');
define('DB_PASS', '1234');
define('DB_CHARSET', 'utf8mb4');

function get_db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            DB_HOST,
            DB_PORT,
            DB_NAME,
            DB_CHARSET
        );

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            http_response_code(500);
            die(
                '<div style="font-family:sans-serif;max-width:600px;margin:40px auto;padding:24px;border:1px solid #fecaca;background:#fef2f2;border-radius:10px;color:#991b1b;">'
                . '<h2 style="margin-top:0;">Koneksi Database Gagal</h2>'
                . '<p>Pastikan layanan MySQL/MariaDB aktif dan database <strong>' . htmlspecialchars(DB_NAME) . '</strong> sudah dibuat.</p>'
                . '<p>Anda dapat menjalankan <a href="setup.php" style="color:#b91c1c;font-weight:bold;">setup.php</a> untuk membuat database &amp; data awal secara otomatis, atau import file <code>database/mini_crm.sql</code> di phpMyAdmin.</p>'
                . '<small style="color:#7f1d1d;">Detail: ' . htmlspecialchars($e->getMessage()) . '</small>'
                . '</div>'
            );
        }
    }

    return $pdo;
}
