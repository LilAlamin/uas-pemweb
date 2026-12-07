<?php
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

$error = '';
$identity = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $identity = trim($_POST['identity'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($identity === '' || $password === '') {
        $error = 'Username/email dan password wajib diisi.';
    } else {
        $result = attempt_login($identity, $password);
        if ($result['ok']) {
            set_flash('success', 'Selamat datang kembali, ' . $result['user']['full_name'] . '!');
            redirect('dashboard.php');
        } else {
            $error = $result['message'];
        }
    }
}

$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="auth-body">
    <div class="auth-wrapper">
        <div class="auth-brand-panel">
            <div class="brand-badge">CRM</div>
            <h1>Mini CRM</h1>
            <p class="auth-subtitle">Customer Relationship Management &mdash; Kelola Pelanggan, Prospek &amp; Penjualan</p>
            <ul class="auth-highlights">
                <li><strong>Multi-Role (Admin &amp; Sales):</strong> Hak akses terpisah untuk pengelola data master dan tim penjualan.</li>
                <li><strong>Tanpa Redundansi Data:</strong> 1 Contact master (Prospect/Customer) terhubung ke banyak Leads &amp; Follow-ups.</li>
                <li><strong>Sales Pipeline &amp; Konversi Otomatis:</strong> Lead berstatus <em>Won</em> otomatis mengonversi Contact menjadi <em>Customer</em>.</li>
            </ul>

            <div class="demo-box">
                <div class="demo-title">Akun Demo (Klik untuk isi otomatis)</div>
                <div class="demo-grid">
                    <button type="button" class="demo-chip" data-user="admin" data-pass="password123">
                        <span>Admin</span><small>admin</small>
                    </button>
                    <button type="button" class="demo-chip" data-user="sales1" data-pass="password123">
                        <span>Sales 1</span><small>sales1</small>
                    </button>
                    <button type="button" class="demo-chip" data-user="sales2" data-pass="password123">
                        <span>Sales 2</span><small>sales2</small>
                    </button>
                </div>
                <small class="demo-note">Password default: <code>password123</code> (jalankan <a href="setup.php">setup.php</a> jika belum migrasi).</small>
            </div>
        </div>

        <div class="auth-form-panel">
            <h2>Masuk ke Mini CRM</h2>
            <p class="text-muted">Gunakan akun Admin atau Sales Anda untuk melanjutkan.</p>

            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-danger"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="POST" action="login.php" class="form-stack">
                <?= csrf_field() ?>
                <div class="form-group">
                    <label for="identity">Username atau Email</label>
                    <input type="text" id="identity" name="identity" value="<?= e($identity) ?>" placeholder="contoh: admin atau sales1" required autofocus>
                </div>
                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" placeholder="Masukkan password" required>
                </div>
                <button type="submit" class="btn btn-primary btn-block">Masuk</button>
            </form>

            <div class="auth-footer-links">
                <span>Belum punya akun Sales?</span>
                <a href="register.php">Daftar Akun Baru</a>
            </div>
        </div>
    </div>

    <script>
        document.querySelectorAll('.demo-chip').forEach(function (btn) {
            btn.addEventListener('click', function () {
                document.getElementById('identity').value = btn.dataset.user;
                document.getElementById('password').value = btn.dataset.pass;
            });
        });
    </script>
</body>
</html>
