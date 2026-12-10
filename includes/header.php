<?php
$u = current_user();
$flashes = take_flash();
$alertCount = 0;
if ($u && in_array($u['role'], ['pm', 'admin', 'manajemen'], true)) {
    $alertCount = (int) db()->query('SELECT COUNT(*) FROM alerts WHERE is_read = 0')->fetchColumn();
}
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($pageTitle ?? 'Dashboard') ?> · <?= APP_NAME ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="app">
  <aside class="sidebar" id="sidebar">
    <a class="brand" href="dashboard.php">
      <div class="brand-mark">SA</div>
      <div>
        <div class="brand-name"><?= APP_NAME ?></div>
        <div class="brand-sub">Alokasi Multi-Proyek</div>
      </div>
    </a>
    <nav class="nav">
      <?php foreach (menu_items() as $m): if (!$u || !in_array($u['role'], $m['roles'], true)) continue; ?>
        <a class="nav-link<?= ($activeMenu ?? '') === $m['key'] ? ' active' : '' ?>" href="<?= h($m['href']) ?>">
          <?= icon($m['icon']) ?><span><?= h($m['label']) ?></span>
          <?php if ($m['key'] === 'alerts' && $alertCount > 0): ?><span class="nav-count"><?= $alertCount ?></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-foot">Kelompok 4 · SI Bilingual 5B<br>Universitas Sriwijaya</div>
  </aside>
  <div class="sidebar-backdrop" data-sidebar-close></div>

  <div class="main">
    <header class="topbar">
      <button class="btn btn-ghost btn-icon menu-toggle" data-sidebar-open aria-label="Buka menu"><?= icon('menu') ?></button>
      <h1 class="page-title"><?= h($pageTitle ?? '') ?></h1>
      <?php if ($u): ?>
      <div class="user-chip">
        <div class="avatar"><?= h(initials($u['name'])) ?></div>
        <div class="user-meta">
          <div class="user-name"><?= h($u['name']) ?></div>
          <span class="role-badge role-<?= h($u['role']) ?>"><?= h(ROLE_LABELS[$u['role']]) ?></span>
        </div>
        <a href="logout.php" class="btn btn-ghost btn-icon" title="Keluar"><?= icon('logout') ?></a>
      </div>
      <?php endif; ?>
    </header>
    <main class="content">
      <?php foreach ($flashes as $f): ?>
        <div class="flash flash-<?= h($f['type']) ?>"><?= $f['msg'] /* pesan flash dibuat oleh aplikasi & sudah di-escape */ ?></div>
      <?php endforeach; ?>
