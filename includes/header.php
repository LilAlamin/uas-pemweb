<?php
/**
 * Shared Header & Sidebar Navigation (Mini CRM - Multi-Role Admin & Sales)
 */
require_once __DIR__ . '/auth.php';
require_login();

$user = current_user();
$currentPage = basename($_SERVER['PHP_SELF']);
$pageTitle = $pageTitle ?? 'Dashboard';
$flash = get_flash();
$firstName = explode(' ', trim($user['full_name']))[0] ?: $user['full_name'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> - <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head>
<body>
<div class="app-layout">
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <img src="assets/img/k33-logo.png?v=<?= filemtime(__DIR__ . '/../assets/img/k33-logo.png') ?>" alt="Logo PT K33 Distribusi" class="brand-logo-img" height="36">
            <div>
                <div class="sidebar-brand">PT K33</div>
                <div class="sidebar-sub">Mini CRM</div>
            </div>
        </div>

        <nav class="sidebar-nav">
            <a href="dashboard.php" class="nav-link <?= $currentPage === 'dashboard.php' ? 'active' : '' ?>">
                <i class="bi bi-house-door-fill"></i>
                <span>Dashboard</span>
            </a>
            <a href="contacts.php" class="nav-link <?= $currentPage === 'contacts.php' ? 'active' : '' ?>">
                <i class="bi bi-people"></i>
                <span>Contacts</span>
            </a>
            <a href="leads.php" class="nav-link <?= $currentPage === 'leads.php' ? 'active' : '' ?>">
                <i class="bi bi-briefcase"></i>
                <span>Leads</span>
            </a>
            <a href="pipeline.php" class="nav-link <?= $currentPage === 'pipeline.php' ? 'active' : '' ?>">
                <i class="bi bi-kanban"></i>
                <span>Sales Pipeline</span>
            </a>
            <a href="followups.php" class="nav-link <?= $currentPage === 'followups.php' ? 'active' : '' ?>">
                <i class="bi bi-chat-dots"></i>
                <span>Follow-up</span>
            </a>
            <a href="reports.php" class="nav-link <?= $currentPage === 'reports.php' ? 'active' : '' ?>">
                <i class="bi bi-bar-chart-line"></i>
                <span>Laporan</span>
            </a>

            <?php if (has_role(['Admin'])): ?>
            <a href="users.php" class="nav-link <?= $currentPage === 'users.php' ? 'active' : '' ?>">
                <i class="bi bi-person-gear"></i>
                <span>Pengguna</span>
            </a>
            <?php endif; ?>

            <a href="profile.php" class="nav-link <?= $currentPage === 'profile.php' ? 'active' : '' ?>">
                <i class="bi bi-person-circle"></i>
                <span>Profil Saya</span>
            </a>

            <a href="logout.php" class="nav-link nav-link-logout" onclick="return confirm('Keluar dari Mini CRM?')">
                <i class="bi bi-box-arrow-right"></i>
                <span>Logout</span>
            </a>
        </nav>

        <div class="sidebar-footer">
            <div class="sidebar-promo-card">
                <div class="sidebar-promo-icon"><i class="bi bi-graph-up-arrow"></i></div>
                <div class="sidebar-promo-title">Prospek. Follow-up. Closing.</div>
                <div class="sidebar-promo-sub">PT K33 Distribusi Sales Hub</div>
            </div>
        </div>
    </aside>

    <div class="main-wrapper">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="menu-toggle" id="menuToggle" aria-label="Toggle Menu"><i class="bi bi-list"></i></button>
                <div>
                    <h1 class="page-title"><?= e($pageTitle) ?></h1>
                    <div class="topbar-subtitle">PT K33 Distribusi &mdash; Sales &amp; Customer Hub</div>
                </div>
            </div>

            <form action="contacts.php" method="GET" class="topbar-search">
                <input type="text" name="q" placeholder="Cari contact / perusahaan..." aria-label="Cari contact">
                <button type="submit" aria-label="Cari"><i class="bi bi-search"></i></button>
            </form>

            <div class="topbar-right">
                <a href="followups.php" class="topbar-icon-btn" title="Jadwal Follow-up">
                    <i class="bi bi-bell"></i>
                </a>
                <a href="leads.php" class="topbar-icon-btn" title="Kelola Leads">
                    <i class="bi bi-briefcase"></i>
                </a>
                <a href="profile.php" class="topbar-profile" title="Profil & Ganti Password" style="text-decoration:none;">
                    <div class="user-avatar"><?= e(strtoupper(substr($user['full_name'], 0, 1))) ?></div>
                    <div class="topbar-profile-meta">
                        <div class="topbar-profile-name">Hi, <?= e($firstName) ?> &#128075;</div>
                        <div class="topbar-profile-role"><?= e(role_label($user['role'])) ?></div>
                    </div>
                </a>
            </div>
        </header>

        <main class="content">
            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>">
                    <?= e($flash['message']) ?>
                </div>
            <?php endif; ?>
