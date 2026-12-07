<?php
$pageTitle = 'Manajemen Pengguna';
require_once __DIR__ . '/includes/auth.php';
require_role(['Admin']);
require_once __DIR__ . '/includes/header.php';

$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create' || $action === 'update') {
        $fullName      = trim($_POST['full_name'] ?? '');
        $username      = trim($_POST['username'] ?? '');
        $email         = trim($_POST['email'] ?? '');
        $role          = in_array($_POST['role'] ?? '', ['Admin', 'Sales'], true) ? $_POST['role'] : 'Sales';
        $phone         = trim($_POST['phone'] ?? '') ?: null;
        $password      = $_POST['password'] ?? '';
        $accountStatus = in_array($_POST['account_status'] ?? '', ['aktif', 'nonaktif'], true) ? $_POST['account_status'] : 'aktif';

        if ($fullName === '' || $username === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            set_flash('danger', 'Nama lengkap, username, dan email valid wajib diisi.');
            redirect('users.php');
        }

        try {
            if ($action === 'create') {
                if (strlen($password) < 6) {
                    set_flash('danger', 'Password minimal 6 karakter untuk pengguna baru.');
                    redirect('users.php');
                }
                $stmt = $pdo->prepare(
                    'INSERT INTO users (full_name, username, email, password_hash, role, phone, account_status)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([$fullName, $username, $email, password_hash($password, PASSWORD_DEFAULT), $role, $phone, $accountStatus]);
                set_flash('success', "Pengguna {$username} ({$role}) berhasil ditambahkan.");
            } else {
                $userId = (int)($_POST['user_id'] ?? 0);
                // Cegah admin menonaktifkan dirinya sendiri
                if ($userId === $user['user_id']) {
                    $accountStatus = 'aktif';
                }
                if ($password !== '') {
                    $stmt = $pdo->prepare(
                        'UPDATE users SET full_name=?, username=?, email=?, password_hash=?, role=?, phone=?, account_status=? WHERE user_id=?'
                    );
                    $stmt->execute([$fullName, $username, $email, password_hash($password, PASSWORD_DEFAULT), $role, $phone, $accountStatus, $userId]);
                } else {
                    $stmt = $pdo->prepare(
                        'UPDATE users SET full_name=?, username=?, email=?, role=?, phone=?, account_status=? WHERE user_id=?'
                    );
                    $stmt->execute([$fullName, $username, $email, $role, $phone, $accountStatus, $userId]);
                }
                set_flash('success', 'Data pengguna berhasil diperbarui.');
            }
        } catch (PDOException $e) {
            set_flash('danger', 'Gagal menyimpan pengguna. Username atau email mungkin sudah digunakan.');
        }
        redirect('users.php');
    }

    if ($action === 'toggle_status') {
        $userId = (int)($_POST['user_id'] ?? 0);
        if ($userId === $user['user_id']) {
            set_flash('warning', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
        } else {
            $stmt = $pdo->prepare("UPDATE users SET account_status = IF(account_status = 'aktif', 'nonaktif', 'aktif') WHERE user_id = ?");
            $stmt->execute([$userId]);
            set_flash('success', 'Status akun pengguna berhasil diubah.');
        }
        redirect('users.php');
    }
}

$users = $pdo->query("SELECT * FROM users ORDER BY FIELD(role, 'Admin', 'Sales'), full_name")->fetchAll();

$editUser = null;
if (isset($_GET['edit'])) {
    $s = $pdo->prepare('SELECT * FROM users WHERE user_id = ?');
    $s->execute([(int)$_GET['edit']]);
    $editUser = $s->fetch() ?: null;
}
?>

<div class="page-toolbar">
    <div>
        <p class="text-muted" style="margin:0;">Kelola akun pengguna Mini CRM (Role: <strong>Admin</strong> &amp; <strong>Sales</strong>).</p>
    </div>
    <button type="button" class="btn btn-primary" data-toggle-panel="userFormPanel">
        <?= $editUser ? 'Edit Pengguna' : '+ Tambah Pengguna' ?>
    </button>
</div>

<div class="card <?= $editUser ? '' : 'hidden' ?>" id="userFormPanel">
    <div class="card-header">
        <h3><?= $editUser ? 'Edit Pengguna: ' . e($editUser['username']) : 'Tambah Pengguna Baru' ?></h3>
        <?php if ($editUser): ?><a href="users.php" class="btn btn-sm btn-secondary">Batal</a><?php endif; ?>
    </div>
    <form method="POST" action="users.php" class="form-stack">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $editUser ? 'update' : 'create' ?>">
        <?php if ($editUser): ?><input type="hidden" name="user_id" value="<?= (int)$editUser['user_id'] ?>"><?php endif; ?>

        <div class="form-grid-3">
            <div class="form-group">
                <label>Nama Lengkap *</label>
                <input type="text" name="full_name" value="<?= e($editUser['full_name'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label>Username *</label>
                <input type="text" name="username" value="<?= e($editUser['username'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label>Email *</label>
                <input type="email" name="email" value="<?= e($editUser['email'] ?? '') ?>" required>
            </div>
        </div>

        <div class="form-grid-3">
            <div class="form-group">
                <label>Role *</label>
                <select name="role">
                    <option value="Admin" <?= ($editUser['role'] ?? '') === 'Admin' ? 'selected' : '' ?>>Admin</option>
                    <option value="Sales" <?= ($editUser['role'] ?? 'Sales') === 'Sales' ? 'selected' : '' ?>>Sales</option>
                </select>
            </div>
            <div class="form-group">
                <label>No. Telepon</label>
                <input type="text" name="phone" value="<?= e($editUser['phone'] ?? '') ?>" placeholder="08xx-xxxx-xxxx">
            </div>
            <div class="form-group">
                <label>Status Akun *</label>
                <select name="account_status">
                    <option value="aktif" <?= ($editUser['account_status'] ?? 'aktif') === 'aktif' ? 'selected' : '' ?>>Aktif</option>
                    <option value="nonaktif" <?= ($editUser['account_status'] ?? '') === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                </select>
            </div>
        </div>

        <div class="form-grid-2">
            <div class="form-group">
                <label>Password <?= $editUser ? '(Kosongkan jika tidak diubah)' : '*' ?></label>
                <input type="password" name="password" <?= $editUser ? '' : 'required' ?> minlength="6">
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary"><?= $editUser ? 'Simpan Perubahan' : 'Buat Akun' ?></button>
        </div>
    </form>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>Nama &amp; Email</th>
                    <th>Username</th>
                    <th>Role</th>
                    <th>No. Telepon</th>
                    <th>Login Terakhir</th>
                    <th>Status Akun</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td>
                            <strong><?= e($u['full_name']) ?></strong>
                            <div class="text-muted small"><?= e($u['email']) ?></div>
                        </td>
                        <td><code><?= e($u['username']) ?></code></td>
                        <td><span class="badge <?= status_badge_class($u['role']) ?>"><?= e(role_label($u['role'])) ?></span></td>
                        <td><?= e($u['phone'] ?: '-') ?></td>
                        <td><?= e(tgl_indo($u['last_login'], true)) ?></td>
                        <td>
                            <span class="badge <?= status_badge_class($u['account_status']) ?>">
                                <?= ucfirst(e($u['account_status'])) ?>
                            </span>
                        </td>
                        <td class="actions-cell">
                            <a href="users.php?edit=<?= (int)$u['user_id'] ?>" class="btn btn-sm btn-secondary">Edit</a>
                            <?php if ((int)$u['user_id'] !== $user['user_id']): ?>
                                <form method="POST" action="users.php" class="inline-form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_status">
                                    <input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
                                    <button type="submit" class="btn btn-sm <?= $u['account_status'] === 'aktif' ? 'btn-danger' : 'btn-primary' ?>">
                                        <?= $u['account_status'] === 'aktif' ? 'Nonaktifkan' : 'Aktifkan' ?>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
