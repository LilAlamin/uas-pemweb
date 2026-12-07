<?php
/**
 * Auto-Setup Database & Seed Data Mini CRM
 * Jalankan file ini sekali di browser: http://localhost/.../setup.php
 */

require_once __DIR__ . '/config/database.php';

$messages = [];
$hasError = false;

try {
    // 1. Koneksi ke MySQL server tanpa memilih database dulu
    $dsn = sprintf('mysql:host=%s;port=%s;charset=%s', DB_HOST, DB_PORT, DB_CHARSET);
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    // 2. Baca dan eksekusi file SQL standar Mini CRM
    $sqlFile = __DIR__ . '/database/mini_crm.sql';
    if (!file_exists($sqlFile)) {
        throw new RuntimeException('File database/mini_crm.sql tidak ditemukan.');
    }

    $sql = file_get_contents($sqlFile);
    $pdo->exec($sql);
    $messages[] = 'Database <strong>' . htmlspecialchars(DB_NAME) . '</strong> dan 4 tabel standar (<code>users</code>, <code>contacts</code>, <code>leads</code>, <code>followups</code>) berhasil dibuat.';

    // 3. Pastikan password semua akun demo ter-hash dengan password_hash('password123', PASSWORD_DEFAULT)
    $pdo->exec('USE `' . DB_NAME . '`');
    $demoHash = password_hash('password123', PASSWORD_DEFAULT);
    $stmt = $pdo->prepare('UPDATE users SET password_hash = ? WHERE username IN ("admin", "sales1", "sales2")');
    $stmt->execute([$demoHash]);
    $messages[] = 'Password semua akun demo telah disetel ke <code>password123</code> (bcrypt).';
} catch (Throwable $e) {
    $hasError = true;
    $messages[] = 'Error: ' . htmlspecialchars($e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Setup Database - Mini CRM</title>
    <style>
        body { font-family: 'Segoe UI', system-ui, sans-serif; background: #f1f5f9; color: #0f172a; margin: 0; padding: 40px 16px; }
        .card { max-width: 640px; margin: 0 auto; background: #fff; border-radius: 14px; padding: 32px; box-shadow: 0 10px 25px rgba(15,23,42,0.08); }
        h1 { margin-top: 0; font-size: 1.5rem; color: #1e3a8a; }
        .alert { padding: 12px 16px; border-radius: 8px; margin-bottom: 12px; font-size: 0.95rem; }
        .ok { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; }
        .err { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; font-size: 0.9rem; }
        th, td { text-align: left; padding: 8px 10px; border-bottom: 1px solid #e2e8f0; }
        th { background: #f8fafc; color: #475569; }
        .btn { display: inline-block; margin-top: 20px; padding: 10px 20px; background: #2563eb; color: #fff; text-decoration: none; border-radius: 8px; font-weight: 600; }
        .btn:hover { background: #1d4ed8; }
    </style>
</head>
<body>
    <div class="card">
        <h1>Setup Database Mini CRM</h1>
        <?php foreach ($messages as $msg): ?>
            <div class="alert <?= $hasError ? 'err' : 'ok' ?>"><?= $msg ?></div>
        <?php endforeach; ?>

        <?php if (!$hasError): ?>
            <h3>Akun Demo Siap Digunakan (2 Role: Admin &amp; Sales):</h3>
            <table>
                <thead>
                    <tr>
                        <th>Role</th>
                        <th>Nama</th>
                        <th>Username</th>
                        <th>Password</th>
                    </tr>
                </thead>
                <tbody>
                    <tr><td>Admin</td><td>Budi Santoso</td><td><code>admin</code></td><td><code>password123</code></td></tr>
                    <tr><td>Sales</td><td>Andi Pratama</td><td><code>sales1</code></td><td><code>password123</code></td></tr>
                    <tr><td>Sales</td><td>Dewi Lestari</td><td><code>sales2</code></td><td><code>password123</code></td></tr>
                </tbody>
            </table>
            <a class="btn" href="login.php">Lanjut ke Halaman Login &rarr;</a>
        <?php endif; ?>
    </div>
</body>
</html>
