<?php
// includes/header.php
// Call requireLogin() before including this
$user = currentUser();
$flash = getFlash();
$currentPage = basename($_SERVER['PHP_SELF'], '.php');

$navItems = [
    'dashboard'  => ['icon' => '⊞',  'label' => 'Dashboard'],
    'projects'   => ['icon' => '◫',  'label' => 'Projects'],
    'timer'      => ['icon' => '◷',  'label' => 'Timer'],
    'logs'       => ['icon' => '≡',  'label' => 'Logs'],
    'reports'    => ['icon' => '◈',  'label' => 'Reports'],
    'profile'    => ['icon' => '◉',  'label' => 'Profile'],
];

// Count running timers
$db = getDB();
$stmt = $db->prepare("SELECT COUNT(*) FROM time_logs WHERE user_id = ? AND is_running = 1");
$stmt->execute([$user['id']]);
$runningCount = $stmt->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= APP_NAME ?> — <?= ucfirst($currentPage) ?></title>
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css" />
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <meta name="theme-color" content="#0d0f14" />
</head>
<body>

<div class="app-layout">

  <!-- Sidebar Overlay (mobile) -->
  <div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>

  <!-- Sidebar -->
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-header">
      <div class="sidebar-logo">
        <div class="logo-mark">⏱</div>
        <span><?= APP_NAME ?></span>
      </div>
    </div>

    <div class="sidebar-user">
      <div class="user-avatar">
        <?= strtoupper(substr($user['name'], 0, 1)) ?>
      </div>
      <div class="user-info">
        <div class="name"><?= sanitize($user['name']) ?></div>
        <div class="role"><?= $user['role'] ?></div>
      </div>
    </div>

    <nav class="sidebar-nav">
      <div class="nav-section-label">Menu</div>
      <?php foreach ($navItems as $page => $item): ?>
        <a href="<?= APP_URL ?>/<?= $page ?>.php"
           class="nav-item <?= $currentPage === $page ? 'active' : '' ?>">
          <span class="nav-icon"><?= $item['icon'] ?></span>
          <?= $item['label'] ?>
          <?php if ($page === 'timer' && $runningCount > 0): ?>
            <span class="badge"><?= $runningCount ?></span>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>

    <div class="sidebar-footer">
      <a href="<?= APP_URL ?>/logout.php" class="nav-item" style="color:var(--accent-red)">
        <span class="nav-icon">⏻</span>
        Logout
      </a>
    </div>
  </aside>

  <!-- Main Content -->
  <div class="main-content">
    <!-- Topbar -->
    <header class="topbar">
      <button class="hamburger" onclick="toggleSidebar()">☰</button>
      <div class="topbar-title"><?= $navItems[$currentPage]['label'] ?? 'Page' ?></div>
      <div class="topbar-actions">
        <?php if ($runningCount > 0): ?>
          <a href="<?= APP_URL ?>/timer.php" class="btn btn-danger btn-sm">
            <span class="running-dot"></span> Running
          </a>
        <?php endif; ?>
      </div>
    </header>

    <!-- Page Content -->
    <div class="page-content fade-in">

      <?php if ($flash): ?>
        <div class="alert alert-<?= $flash['type'] ?>">
          <?= $flash['type'] === 'success' ? '✓' : ($flash['type'] === 'error' ? '✕' : 'ℹ') ?>
          <?= sanitize($flash['message']) ?>
        </div>
      <?php endif; ?>
