<?php
/**
 * Sistem Autentikasi, Session, RBAC (Admin & Sales), CSRF, & Flash Message
 * Mini CRM - Customer Relationship Management
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/app.php';

/**
 * Ambil data user yang sedang login dari session
 */
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

/**
 * Cek apakah user sudah login
 */
function is_logged_in(): bool
{
    return isset($_SESSION['user']['user_id']);
}

/**
 * Cek apakah user memiliki salah satu role yang diizinkan ('Admin', 'Sales')
 */
function has_role(array|string $roles): bool
{
    if (!is_logged_in()) {
        return false;
    }
    $roles = is_array($roles) ? $roles : [$roles];
    return in_array($_SESSION['user']['role'], $roles, true);
}

/**
 * Wajib login untuk mengakses halaman
 */
function require_login(): void
{
    if (!is_logged_in()) {
        set_flash('warning', 'Silakan login terlebih dahulu untuk mengakses Mini CRM.');
        redirect('login.php');
    }
}

/**
 * Wajib memiliki role tertentu
 */
function require_role(array $allowedRoles): void
{
    require_login();
    if (!has_role($allowedRoles)) {
        set_flash('danger', 'Akses ditolak. Role Anda tidak memiliki izin untuk membuka halaman tersebut.');
        redirect('dashboard.php');
    }
}

/**
 * Proses login user (menggunakan tabel users: user_id, account_status)
 */
function attempt_login(string $identity, string $password): array
{
    $pdo = get_db();
    $stmt = $pdo->prepare('SELECT * FROM users WHERE (username = ? OR email = ?) LIMIT 1');
    $stmt->execute([$identity, $identity]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        return ['ok' => false, 'message' => 'Username/email atau password salah.'];
    }

    if ($user['account_status'] !== 'aktif') {
        return ['ok' => false, 'message' => 'Akun Anda sedang dinonaktifkan. Hubungi Admin.'];
    }

    // Update last_login
    $upd = $pdo->prepare('UPDATE users SET last_login = NOW() WHERE user_id = ?');
    $upd->execute([$user['user_id']]);

    session_regenerate_id(true);
    $_SESSION['user'] = [
        'user_id'   => (int)$user['user_id'],
        'full_name' => $user['full_name'],
        'username'  => $user['username'],
        'email'     => $user['email'],
        'role'      => $user['role'],
        'phone'     => $user['phone'],
    ];

    return ['ok' => true, 'user' => $_SESSION['user']];
}

/**
 * Logout user
 */
function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}

/**
 * Flash message
 */
function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

function get_flash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

/**
 * CSRF Protection
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (empty($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(403);
        die('Permintaan tidak valid (CSRF token mismatch). Silakan muat ulang halaman.');
    }
}
