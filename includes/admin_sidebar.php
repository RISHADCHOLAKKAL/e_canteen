<?php
$adminActive = $adminActive ?? 'dashboard';
$unreadAdmin = NotificationService::unreadCount();
$sideLinks = [
    ['key' => 'dashboard',  'label' => 'Dashboard',           'icon' => 'bi-speedometer2',         'url' => 'admin/index.php'],
    ['key' => 'tables',     'label' => 'Tables & QR Mode',    'icon' => 'bi-grid-3x3-gap',         'url' => 'admin/tables.php'],
    ['key' => 'menu',       'label' => 'Menu Items',          'icon' => 'bi-cup-hot',              'url' => 'admin/menu.php'],
    ['key' => 'weekly',     'label' => 'Weekly Menu',         'icon' => 'bi-calendar-week',        'url' => 'admin/weekly_menu.php'],
    ['key' => 'orders',     'label' => 'Orders & Payments',   'icon' => 'bi-bag-check',            'url' => 'admin/orders.php'],
    ['key' => 'inventory',  'label' => 'Inventory & Wastage', 'icon' => 'bi-box-seam',             'url' => 'admin/inventory.php'],
    ['key' => 'offers',     'label' => 'Coupons & Combos',    'icon' => 'bi-tags',                 'url' => 'admin/offers.php'],
    ['key' => 'users',      'label' => 'Manage Users',        'icon' => 'bi-people',               'url' => 'admin/users.php'],
    ['key' => 'support',    'label' => 'Complaints & Reviews','icon' => 'bi-chat-square-text',     'url' => 'admin/support.php'],
    ['key' => 'reports',    'label' => 'Reports & Export',    'icon' => 'bi-file-earmark-bar-graph','url' => 'admin/reports.php'],
    ['key' => 'ai',         'label' => 'AI Insights & ML',    'icon' => 'bi-cpu',                  'url' => 'admin/ai_insights.php'],
    ['key' => 'settings',   'label' => 'Settings & Logs',     'icon' => 'bi-gear',                 'url' => 'admin/settings.php'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <title><?= e($pageTitle ?? 'Admin') ?> | E-Canteen Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= e(app_url('assets/css/style.css')) ?>" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
  <script>
    window.EC_BASE = <?= json_encode(BASE_URL === '' ? '' : BASE_URL) ?>;
    window.EC_CSRF = <?= json_encode(csrf_token()) ?>;
    window.EC_ROLE = 'admin';
  </script>
</head>
<body>
<div class="ec-admin-shell">
  <aside class="ec-admin-sidebar" id="adminSidebar">
    <div class="d-flex align-items-center justify-content-between px-2 pb-3 mb-3 border-bottom border-secondary">
      <div class="d-flex align-items-center gap-2">
        <img src="<?= e(app_url('assets/images/logo.svg')) ?>" alt="Logo" width="36" height="36" class="rounded-3">
        <div>
          <div class="fw-bold text-white lh-1">ADMIN</div>
          <small class="text-warning" style="font-size:0.7rem;">E-Canteen Control</small>
        </div>
      </div>
      <button class="btn btn-sm text-white d-lg-none" type="button" onclick="document.getElementById('adminSidebar').classList.remove('open')">
        <i class="bi bi-x-lg"></i>
      </button>
    </div>

    <div class="flex-grow-1 overflow-auto">
      <?php foreach ($sideLinks as $link): ?>
        <a href="<?= e(app_url($link['url'])) ?>" class="ec-side-link <?= $adminActive === $link['key'] ? 'active' : '' ?>">
          <i class="bi <?= e($link['icon']) ?>"></i>
          <span class="flex-grow-1"><?= e($link['label']) ?></span>
          <?php if (!empty($link['badge'])): ?>
            <span class="badge rounded-pill bg-danger"><?= (int)$link['badge'] ?></span>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
    </div>

    <div class="pt-3 mt-2 border-top border-secondary">
      <div class="small text-white-50 px-2 mb-2">Signed in as <strong class="text-white"><?= e(current_user_name()) ?></strong></div>
      <a href="<?= e(app_url('logout.php')) ?>" class="ec-side-link text-danger-emphasis">
        <i class="bi bi-box-arrow-right"></i> Logout
      </a>
    </div>
  </aside>

  <div class="ec-admin-main">
    <div class="d-flex align-items-center justify-content-between px-3 px-lg-4 py-3 bg-white border-bottom" style="border-color:var(--ec-border)!important;">
      <div class="d-flex align-items-center gap-2">
        <button class="btn btn-outline-espresso btn-sm d-lg-none" type="button" onclick="document.getElementById('adminSidebar').classList.add('open')">
          <i class="bi bi-list"></i>
        </button>
        <h4 class="mb-0 font-serif fw-bold" style="color:var(--ec-espresso);"><?= e($pageTitle ?? 'Admin Dashboard') ?></h4>
      </div>
      <div class="d-flex align-items-center gap-2">
        <a href="<?= e(app_url('menu.php')) ?>" class="btn btn-outline-espresso btn-sm d-none d-sm-inline-flex"><i class="bi bi-shop"></i> View Storefront</a>
        <a href="<?= e(app_url('admin/ai_insights.php')) ?>" class="btn btn-canteen btn-sm"><i class="bi bi-cpu"></i> AI Insights</a>
      </div>
    </div>

    <div class="p-3 p-lg-4 flex-grow-1">
      <?php foreach (['success' => 'success', 'error' => 'danger', 'warning' => 'warning'] as $fk => $bsClass): ?>
        <?php if ($msg = flash_get($fk)): ?>
          <div class="alert alert-<?= $bsClass ?> alert-dismissible fade show rounded-4 shadow-sm" role="alert">
            <?= e($msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
          </div>
        <?php endif; ?>
      <?php endforeach; ?>

