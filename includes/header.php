<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../services/NotificationService.php';

$pageTitle = $pageTitle ?? 'E-Canteen';
$activeNav = $activeNav ?? '';
$hideNavbar = $hideNavbar ?? false;
$unreadNotifs = is_logged_in() ? NotificationService::unreadCount() : 0;
$cartCount = 0;
if (!empty($_SESSION['cart']) && is_array($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $q) {
        $cartCount += (int)$q;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <title><?= e($pageTitle) ?> | <?= e(get_setting('canteen_name', 'ECanteen')) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= e(app_url('assets/css/style.css')) ?>" rel="stylesheet">
  <script>
    window.EC_BASE = <?= json_encode(BASE_URL === '' ? '' : BASE_URL) ?>;
    window.EC_CSRF = <?= json_encode(csrf_token()) ?>;
    window.EC_ROLE = <?= json_encode(current_role()) ?>;
  </script>
</head>
<body>
<?php if (!$hideNavbar): ?>
<header class="ec-navbar">
  <div class="container">
    <div class="d-flex align-items-center justify-content-between gap-2">
      <a href="<?= e(app_url('menu.php')) ?>" class="ec-brand">
        <img src="<?= e(app_url('assets/images/logo.svg')) ?>" alt="E-Canteen">
        <div>
          <span class="ec-brand-title">E-Canteen</span>
          <span class="ec-brand-sub">Smart Campus</span>
        </div>
      </a>

      <nav class="d-none d-lg-flex align-items-center gap-1 ec-nav-links">
        <a class="nav-link <?= $activeNav === 'menu' ? 'active' : '' ?>" href="<?= e(app_url('menu.php')) ?>">Menu</a>
        <?php if (is_student_or_staff()): ?>
          <a class="nav-link <?= $activeNav === 'favorites' ? 'active' : '' ?>" href="<?= e(app_url('favorites.php')) ?>">Favorites</a>
          <a class="nav-link <?= $activeNav === 'history' ? 'active' : '' ?>" href="<?= e(app_url('history.php')) ?>">Orders</a>
          <a class="nav-link <?= $activeNav === 'recommendations' ? 'active' : '' ?>" href="<?= e(app_url('recommendations.php')) ?>">AI Picks</a>
        <?php endif; ?>
        <a class="nav-link <?= $activeNav === 'track' ? 'active' : '' ?>" href="<?= e(app_url('order_status.php')) ?>">Track Order</a>
        <a class="nav-link <?= $activeNav === 'support' ? 'active' : '' ?>" href="<?= e(app_url('support.php')) ?>">Support</a>
      </nav>

      <div class="d-flex align-items-center gap-2">
        <?php if (is_logged_in()): ?>
          <a href="<?= e(app_url('notifications.php')) ?>" class="ec-icon-btn" title="Notifications">
            <i class="bi bi-bell"></i>
            <span class="ec-badge-count <?= $unreadNotifs > 0 ? '' : 'd-none' ?>" id="navNotifBadge"><?= $unreadNotifs ?></span>
          </a>
          <?php if (!is_guest()): ?>
          <a href="<?= e(app_url('cart.php')) ?>" class="ec-icon-btn" title="My Cart">
            <i class="bi bi-cart3"></i>
            <span class="ec-badge-count <?= $cartCount > 0 ? '' : 'd-none' ?>" id="navCartBadge"><?= $cartCount ?></span>
          </a>
          <?php else: ?>
            <a href="<?= e(app_url('logout.php?next=login')) ?>" class="btn btn-espresso btn-sm d-none d-md-inline-flex">Sign In / Register</a>
          <?php endif; ?>
          <?php if (is_student_or_staff()): ?>
            <a href="<?= e(app_url('profile.php')) ?>" class="btn btn-outline-espresso btn-sm d-none d-md-inline-flex">
              <i class="bi bi-person-circle"></i> <?= e(explode(' ', current_user_name())[0]) ?>
            </a>
          <?php elseif (is_admin()): ?>
            <a href="<?= e(app_url('admin/index.php')) ?>" class="btn btn-espresso btn-sm d-none d-md-inline-flex">Admin Panel</a>
          <?php elseif (is_kitchen()): ?>
            <a href="<?= e(app_url('kitchen/index.php')) ?>" class="btn btn-espresso btn-sm d-none d-md-inline-flex">Kitchen Board</a>
          <?php endif; ?>
          <a href="<?= e(app_url('logout.php')) ?>" class="ec-icon-btn d-none d-lg-inline-flex" title="Logout">
            <i class="bi bi-box-arrow-right"></i>
          </a>
        <?php else: ?>
          <a href="<?= e(app_url('login.php')) ?>" class="btn btn-espresso btn-sm">Login <i class="bi bi-arrow-right"></i></a>
        <?php endif; ?>
        <button class="ec-icon-btn d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileNavDrawer" aria-label="Open menu">
          <i class="bi bi-list fs-5"></i>
        </button>
      </div>
    </div>
  </div>
</header>

<div class="offcanvas offcanvas-end" tabindex="-1" id="mobileNavDrawer" style="background:var(--ec-bg);">
  <div class="offcanvas-header border-bottom" style="border-color:var(--ec-border)!important;">
    <h5 class="offcanvas-title font-serif fw-bold text-espresso">E-Canteen Navigation</h5>
    <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
  </div>
  <div class="offcanvas-body d-flex flex-column gap-2">
    <a class="btn btn-outline-espresso justify-content-start" href="<?= e(app_url('menu.php')) ?>"><i class="bi bi-grid"></i> Menu Home</a>
    <?php if (!is_guest()): ?>
      <a class="btn btn-outline-espresso justify-content-start" href="<?= e(app_url('cart.php')) ?>"><i class="bi bi-cart3"></i> My Cart</a>
    <?php else: ?>
      <a class="btn btn-espresso justify-content-start" href="<?= e(app_url('logout.php?next=login')) ?>"><i class="bi bi-box-arrow-in-right"></i> Sign In to Order</a>
      <a class="btn btn-canteen justify-content-start" href="<?= e(app_url('logout.php?next=register')) ?>"><i class="bi bi-person-plus"></i> Register</a>
    <?php endif; ?>
    <a class="btn btn-outline-espresso justify-content-start" href="<?= e(app_url('order_status.php')) ?>"><i class="bi bi-clock-history"></i> Track Order</a>
    <?php if (is_student_or_staff()): ?>
      <a class="btn btn-outline-espresso justify-content-start" href="<?= e(app_url('favorites.php')) ?>"><i class="bi bi-heart"></i> Favorites</a>
      <a class="btn btn-outline-espresso justify-content-start" href="<?= e(app_url('history.php')) ?>"><i class="bi bi-receipt"></i> Order History</a>
      <a class="btn btn-outline-espresso justify-content-start" href="<?= e(app_url('recommendations.php')) ?>"><i class="bi bi-stars"></i> AI Recommendations</a>
      <a class="btn btn-outline-espresso justify-content-start" href="<?= e(app_url('profile.php')) ?>"><i class="bi bi-person"></i> Profile & Spending</a>
    <?php endif; ?>
    <a class="btn btn-outline-espresso justify-content-start" href="<?= e(app_url('notifications.php')) ?>"><i class="bi bi-bell"></i> Notifications</a>
    <a class="btn btn-outline-espresso justify-content-start" href="<?= e(app_url('support.php')) ?>"><i class="bi bi-life-preserver"></i> Support & Complaints</a>
    <?php if (is_logged_in()): ?>
      <hr>
      <a class="btn btn-canteen" href="<?= e(app_url('logout.php')) ?>"><i class="bi bi-box-arrow-right"></i> Logout (<?= e(current_user_name()) ?>)</a>
    <?php else: ?>
      <a class="btn btn-espresso" href="<?= e(app_url('login.php')) ?>">Login / Register</a>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

<div class="container mt-3">
  <?php foreach (['success' => 'success', 'error' => 'danger', 'warning' => 'warning'] as $fk => $bsClass): ?>
    <?php if ($msg = flash_get($fk)): ?>
      <div class="alert alert-<?= $bsClass ?> alert-dismissible fade show rounded-4 shadow-sm" role="alert">
        <?= e($msg) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
      </div>
    <?php endif; ?>
  <?php endforeach; ?>
</div>

