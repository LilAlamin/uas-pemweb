<?php
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

$errors = [];
$old = [
    'full_name' => '',
    'username'  => '',
    'email'     => '',
    'phone'     => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $old['full_name'] = trim($_POST['full_name'] ?? '');
    $old['username']  = trim($_POST['username'] ?? '');
    $old['email']     = trim($_POST['email'] ?? '');
    $old['phone']     = trim($_POST['phone'] ?? '');
    $password         = $_POST['password'] ?? '';
    $confirm          = $_POST['password_confirm'] ?? '';

    if ($old['full_name'] === '') {
        $errors[] = 'Nama lengkap wajib diisi.';
    }
    if (!preg_match('/^[a-zA-Z0-9_]{4,30}$/', $old['username'])) {
        $errors[] = 'Username harus 4-30 karakter (huruf, angka, atau underscore).';
    }
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Format email tidak valid.';
    }
    if (strlen($password) < 6) {
        $errors[] = 'Password minimal 6 karakter.';
    }
    if ($password !== $confirm) {
        $errors[] = 'Konfirmasi password tidak cocok.';
    }

    if (empty($errors)) {
        $pdo = get_db();
        $check = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ? OR email = ?');
        $check->execute([$old['username'], $old['email']]);
        if ((int)$check->fetchColumn() > 0) {
            $errors[] = 'Username atau email sudah terdaftar.';
        } else {
            // Registrasi mandiri otomatis mendapatkan role Sales dengan account_status 'aktif'
            $stmt = $pdo->prepare(
                "INSERT INTO users (full_name, username, email, password_hash, role, phone, account_status)
                 VALUES (?, ?, ?, ?, 'Sales', ?, 'aktif')"
            );
            $stmt->execute([
                $old['full_name'],
                $old['username'],
                $old['email'],
                password_hash($password, PASSWORD_DEFAULT),
                $old['phone'] ?: null,
            ]);

            set_flash('success', 'Registrasi akun Sales berhasil! Silakan login menggunakan akun baru Anda.');
            redirect('login.php');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrasi Sales - <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/assets/css/style.css') ?>">
</head>
<body class="auth-body">
    <div class="auth-wrapper auth-wrapper-compact">
        <div class="auth-form-panel">
            <div class="brand-inline">
                <img src="assets/img/k33-logo.png?v=<?= filemtime(__DIR__ . '/assets/img/k33-logo.png') ?>" alt="Logo PT K33 Distribusi" class="brand-logo-img" height="34">
                <div>
                    <div style="font-weight:800;color:#0f172a;line-height:1.1;">PT K33 Distribusi</div>
                    <div class="small text-muted"><?= e(APP_NAME) ?> &bull; Sales Hub</div>
                </div>
            </div>
            <h2>Registrasi Akun Sales</h2>
            <p class="text-muted">Buat akun Sales untuk mulai mengelola Contact, Lead, dan Follow-up.</p>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <ul style="margin:0;padding-left:18px;">
                        <?php foreach ($errors as $err): ?>
                            <li><?= e($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="register.php" class="form-stack">
                <?= csrf_field() ?>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label for="full_name">Nama Lengkap *</label>
                        <input type="text" id="full_name" name="full_name" value="<?= e($old['full_name']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="username">Username *</label>
                        <input type="text" id="username" name="username" value="<?= e($old['username']) ?>" required>
                    </div>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label for="email">Email *</label>
                        <input type="email" id="email" name="email" value="<?= e($old['email']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="phone">No. HP / WhatsApp</label>
                        <input type="text" id="phone" name="phone" value="<?= e($old['phone']) ?>" placeholder="08xx-xxxx-xxxx">
                    </div>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label for="password">Password *</label>
                        <input type="password" id="password" name="password" minlength="6" required>
                    </div>
                    <div class="form-group">
                        <label for="password_confirm">Konfirmasi Password *</label>
                        <input type="password" id="password_confirm" name="password_confirm" minlength="6" required>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary btn-block">Daftar Sekarang</button>
            </form>

            <div class="auth-footer-links">
                <span>Sudah punya akun?</span>
                <a href="login.php">Kembali ke Login</a>
            </div>
        </div>
    </div>
</body>
</html>
