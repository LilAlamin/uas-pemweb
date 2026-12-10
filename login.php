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
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/assets/css/style.css') ?>">
</head>
<body class="auth-body">
    <div class="auth-wrapper">
        <!-- Panel Kiri: Hero Brand (senada dengan Hero Banner Dashboard) -->
        <div class="auth-brand-panel">
            <img src="assets/img/k33-hero.jpg?v=<?= filemtime(__DIR__ . '/assets/img/k33-hero.jpg') ?>" alt="PT K33 Distribusi" class="auth-bg-photo">
            <div class="auth-bg-overlay"></div>

            <div class="auth-brand-inner">
                <div class="auth-brand-top">
                    <img src="assets/img/k33-logo.png?v=<?= filemtime(__DIR__ . '/assets/img/k33-logo.png') ?>" alt="Logo PT K33 Distribusi" class="auth-logo-img">
                    <div>
                        <div class="auth-brand-name">PT K33 Distribusi</div>
                        <div class="auth-brand-sub">Mini CRM &bull; Sales &amp; Customer Hub</div>
                    </div>
                </div>

                <div class="auth-hero-copy">
                    <div class="hero-badge"><i class="bi bi-graph-up-arrow"></i> Sales Management Portal</div>
                    <h1>Prospek. Follow-up. Closing.</h1>
                    <p>Kelola data pelanggan, peluang penjualan, dan jadwal follow-up tim Sales dalam satu dashboard terpadu.</p>
                </div>

                <div class="auth-feature-list">
                    <div class="auth-feature-item">
                        <div class="auth-feature-icon"><i class="bi bi-people-fill"></i></div>
                        <div>
                            <div class="auth-feature-title">Master Contacts Tanpa Duplikasi</div>
                            <div class="auth-feature-desc">Data Prospect &amp; Customer tersimpan rapi dan terhubung ke Leads.</div>
                        </div>
                    </div>
                    <div class="auth-feature-item">
                        <div class="auth-feature-icon"><i class="bi bi-kanban-fill"></i></div>
                        <div>
                            <div class="auth-feature-title">Sales Pipeline &amp; Konversi Otomatis</div>
                            <div class="auth-feature-desc">Lead berstatus Won otomatis mengubah Prospect menjadi Customer.</div>
                        </div>
                    </div>
                    <div class="auth-feature-item">
                        <div class="auth-feature-icon"><i class="bi bi-bar-chart-line-fill"></i></div>
                        <div>
                            <div class="auth-feature-title">Laporan Real-time &amp; Cetak PDF</div>
                            <div class="auth-feature-desc">Pantau performa tim Sales, ekspor CSV, dan cetak laporan rapi.</div>
                        </div>
                    </div>
                </div>

                <div class="demo-box">
                    <div class="demo-title"><i class="bi bi-lightning-charge-fill"></i> Akun Demo (Klik untuk isi otomatis)</div>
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
                    <small class="demo-note">Password default: <code>password123</code> &bull; <a href="setup.php">Setup DB</a></small>
                </div>
            </div>
        </div>

        <!-- Panel Kanan: Form Login (senada dengan Card Dashboard) -->
        <div class="auth-form-panel">
            <div class="auth-form-badge">
                <i class="bi bi-shield-lock-fill"></i> Portal Admin &amp; Sales
            </div>
            <h2>Masuk ke Mini CRM</h2>
            <p class="auth-form-subtitle">Silakan masuk menggunakan akun Admin atau Sales Anda.</p>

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
                    <div class="input-icon-wrap">
                        <i class="bi bi-person"></i>
                        <input type="text" id="identity" name="identity" value="<?= e($identity) ?>" placeholder="contoh: admin atau sales1" required autofocus>
                    </div>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <div class="input-icon-wrap">
                        <i class="bi bi-lock"></i>
                        <input type="password" id="password" name="password" placeholder="Masukkan password Anda" required>
                        <button type="button" class="toggle-pass-btn" id="togglePass" aria-label="Tampilkan password">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary btn-block auth-submit-btn">
                    <i class="bi bi-box-arrow-in-right"></i> Masuk ke Dashboard
                </button>
            </form>

            <div class="auth-footer-links">
                <span>Belum punya akun Sales?</span>
                <a href="register.php">Daftar Akun Baru</a>
            </div>

            <div class="auth-copyright">
                &copy; <?= date('Y') ?> PT K33 Distribusi &bull; <?= e(APP_NAME) ?> v<?= e(APP_VERSION) ?>
            </div>
        </div>
    </div>

    <script src="assets/js/app.js?v=<?= filemtime(__DIR__ . '/assets/js/app.js') ?>"></script>
    <script>
        // Isi otomatis akun demo saat chip diklik
        document.querySelectorAll('.demo-chip').forEach(function (btn) {
            btn.addEventListener('click', function () {
                document.getElementById('identity').value = btn.dataset.user;
                document.getElementById('password').value = btn.dataset.pass;
            });
        });

        // Tombol tampilkan / sembunyikan password
        const togglePass = document.getElementById('togglePass');
        const passInput = document.getElementById('password');
        if (togglePass && passInput) {
            togglePass.addEventListener('click', function () {
                const isHidden = passInput.type === 'password';
                passInput.type = isHidden ? 'text' : 'password';
                togglePass.innerHTML = isHidden ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
            });
        }
    </script>
</body>
</html>
