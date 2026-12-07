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
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> - <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="app-layout">
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <div class="brand-badge sm">CRM</div>
            <div>
                <div class="sidebar-brand">Mini CRM</div>
                <div class="sidebar-sub">Sales &amp; Customer Hub</div>
            </div>
        </div>

        <nav class="sidebar-nav">
            <div class="nav-section">Menu Utama</div>
            <a href="dashboard.php" class="nav-link <?= $currentPage === 'dashboard.php' ? 'active' : '' ?>">
                <span>Dashboard</span>
            </a>

            <div class="nav-section">Modul CRM</div>
            <a href="contacts.php" class="nav-link <?= $currentPage === 'contacts.php' ? 'active' : '' ?>">
                <span>Contacts</span>
            </a>
            <a href="leads.php" class="nav-link <?= $currentPage === 'leads.php' ? 'active' : '' ?>">
                <span>Leads</span>
            </a>
            <a href="pipeline.php" class="nav-link <?= $currentPage === 'pipeline.php' ? 'active' : '' ?>">
                <span>Sales Pipeline</span>
            </a>
            <a href="followups.php" class="nav-link <?= $currentPage === 'followups.php' ? 'active' : '' ?>">
                <span>Follow-up</span>
            </a>

            <div class="nav-section">Analitik &amp; Sistem</div>
            <a href="reports.php" class="nav-link <?= $currentPage === 'reports.php' ? 'active' : '' ?>">
                <span>Laporan</span>
            </a>

            <?php if (has_role(['Admin'])): ?>
            <a href="users.php" class="nav-link <?= $currentPage === 'users.php' ? 'active' : '' ?>">
                <span>Pengguna</span>
            </a>
            <?php endif; ?>
        </nav>

        <div class="sidebar-footer">
            <div class="user-card">
                <div class="user-avatar"><?= e(strtoupper(substr($user['full_name'], 0, 1))) ?></div>
                <div class="user-meta">
                    <div class="user-name"><?= e($user['full_name']) ?></div>
                    <div class="user-role"><?= e(role_label($user['role'])) ?></div>
                </div>
            </div>
            <a href="logout.php" class="btn btn-outline-light btn-sm btn-block" onclick="return confirm('Keluar dari Mini CRM?')">Logout</a>
        </div>
    </aside>

    <div class="main-wrapper">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="menu-toggle" id="menuToggle" aria-label="Toggle Menu">&#9776;</button>
                <h1 class="page-title"><?= e($pageTitle) ?></h1>
            </div>
            <div class="topbar-right">
                <span class="badge <?= status_badge_class($user['role']) ?>"><?= e(role_label($user['role'])) ?></span>
                <span class="topbar-area"><?= e($user['full_name']) ?></span>
            </div>
        </header>

        <main class="content">
            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>">
                    <?= e($flash['message']) ?>
                </div>
            <?php endif; ?>
