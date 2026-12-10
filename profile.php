<?php
$pageTitle = 'Profil & Ganti Password';
require_once __DIR__ . '/includes/auth.php';
require_login();

$pdo = get_db();
$uid = current_user()['user_id'];

// Proses form saat disubmit (Ubah Profil / Ganti Password)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    // 1. Ubah Nama Lengkap & No. HP
    if ($action === 'update_profile') {
        $fullName = trim($_POST['full_name'] ?? '');
        $phone    = trim($_POST['phone'] ?? '');

        if ($fullName === '') {
            set_flash('danger', 'Nama lengkap wajib diisi.');
            redirect('profile.php');
        }

        $stmt = $pdo->prepare('UPDATE users SET full_name = ?, phone = ? WHERE user_id = ?');
        $stmt->execute([$fullName, $phone !== '' ? $phone : null, $uid]);

        // Perbarui data session agar nama di topbar langsung berubah
        $_SESSION['user']['full_name'] = $fullName;
        $_SESSION['user']['phone']     = $phone !== '' ? $phone : null;

        set_flash('success', 'Data profil berhasil diperbarui.');
        redirect('profile.php');
    }

    // 2. Ganti Password
    if ($action === 'change_password') {
        $oldPassword     = $_POST['old_password'] ?? '';
        $newPassword     = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if ($oldPassword === '' || $newPassword === '' || $confirmPassword === '') {
            set_flash('danger', 'Semua kolom password wajib diisi.');
            redirect('profile.php');
        }

        if (strlen($newPassword) < 6) {
            set_flash('danger', 'Password baru minimal 6 karakter.');
            redirect('profile.php');
        }

        if ($newPassword !== $confirmPassword) {
            set_flash('danger', 'Konfirmasi password baru tidak cocok.');
            redirect('profile.php');
        }

        // Cek password lama dari database
        $cek = $pdo->prepare('SELECT password_hash FROM users WHERE user_id = ? LIMIT 1');
        $cek->execute([$uid]);
        $currentHash = (string)$cek->fetchColumn();

        if (!password_verify($oldPassword, $currentHash)) {
            set_flash('danger', 'Password lama yang Anda masukkan salah.');
            redirect('profile.php');
        }

        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
        $upd = $pdo->prepare('UPDATE users SET password_hash = ? WHERE user_id = ?');
        $upd->execute([$newHash, $uid]);

        set_flash('success', 'Password berhasil diganti.');
        redirect('profile.php');
    }
}

// Ambil data terbaru user dari database
$stmt = $pdo->prepare('SELECT user_id, full_name, username, email, role, phone, last_login, created_at FROM users WHERE user_id = ? LIMIT 1');
$stmt->execute([$uid]);
$profile = $stmt->fetch();

require_once __DIR__ . '/includes/header.php';
?>

<div class="form-grid-2">
    <!-- Kartu Ubah Profil -->
    <div class="card">
        <div class="card-header">
            <h3><i class="bi bi-person-circle"></i> Informasi Profil</h3>
            <span class="badge <?= status_badge_class($profile['role']) ?>"><?= e(role_label($profile['role'])) ?></span>
        </div>

        <form method="POST" action="profile.php" class="form-stack">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_profile">

            <div class="form-group">
                <label>Username</label>
                <input type="text" value="<?= e($profile['username']) ?>" disabled>
            </div>

            <div class="form-group">
                <label>Email</label>
                <input type="email" value="<?= e($profile['email']) ?>" disabled>
            </div>

            <div class="form-group">
                <label>Nama Lengkap *</label>
                <input type="text" name="full_name" value="<?= e($profile['full_name']) ?>" required>
            </div>

            <div class="form-group">
                <label>No. HP / Telepon</label>
                <input type="text" name="phone" value="<?= e($profile['phone'] ?? '') ?>" placeholder="08xx-xxxx-xxxx">
            </div>

            <div class="text-muted small">
                Login terakhir: <?= e(tgl_indo($profile['last_login'], true)) ?> &bull;
                Terdaftar: <?= e(tgl_indo($profile['created_at'])) ?>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Simpan Profil</button>
            </div>
        </form>
    </div>

    <!-- Kartu Ganti Password -->
    <div class="card">
        <div class="card-header">
            <h3><i class="bi bi-shield-lock"></i> Ganti Password</h3>
            <span class="text-muted small">Minimal 6 karakter</span>
        </div>

        <form method="POST" action="profile.php" class="form-stack">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="change_password">

            <div class="form-group">
                <label>Password Lama *</label>
                <input type="password" name="old_password" placeholder="Masukkan password saat ini" required>
            </div>

            <div class="form-group">
                <label>Password Baru *</label>
                <input type="password" name="new_password" minlength="6" placeholder="Minimal 6 karakter" required>
            </div>

            <div class="form-group">
                <label>Konfirmasi Password Baru *</label>
                <input type="password" name="confirm_password" minlength="6" placeholder="Ulangi password baru" required>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Ganti Password</button>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
