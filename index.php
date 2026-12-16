<?php
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    $dest = match (current_role()) {
        'admin'   => 'admin/index.php',
        'kitchen' => 'kitchen/index.php',
        default   => 'menu.php',
    };
    header('Location: ' . app_url($dest));
    exit;
}

// Public Showcase Home matching uploaded reference image (media_1797136511268_fa6bab8f.jpg)
$specialId = resolve_todays_special_id();
$todaysSpecial = $specialId ? db_fetch_one("SELECT f.*, c.name AS category_name FROM food_items f JOIN categories c ON c.id=f.category_id WHERE f.id=?", [$specialId]) : null;
$specials = db_fetch_all("SELECT * FROM food_items WHERE is_available = 1 ORDER BY is_bestseller DESC, popularity_score DESC LIMIT 5");
$combos = db_fetch_all("SELECT co.* FROM combo_offers co WHERE co.status = 'approved' AND co.is_active = 1 ORDER BY co.id ASC LIMIT 4");
$categories = db_fetch_all("SELECT * FROM categories WHERE is_active = 1 ORDER BY display_order ASC");
$menuItems = db_fetch_all("SELECT f.*, c.slug AS category_slug FROM food_items f JOIN categories c ON c.id=f.category_id WHERE f.is_available = 1 ORDER BY f.popularity_score DESC LIMIT 12");
$stats = db_fetch_one("SELECT COUNT(*) AS orders_cnt FROM orders WHERE order_status = 'collected'");
$userCnt = db_fetch_one("SELECT COUNT(*) AS u_cnt FROM users WHERE is_active = 1");

$pageTitle = 'Welcome';
$activeNav = 'menu';
$extraScripts = ['assets/js/cart.js'];
require_once __DIR__ . '/includes/header.php';
?>
<main class="container py-4">
  <!-- Hero Section matching Reference Design -->
  <section class="ec-hero mb-5">
    <div class="row align-items-center g-4">
      <div class="col-lg-6">
        <div class="ec-hero-eyebrow">FRESHNESS IN EVERY BITE</div>
        <h1 class="ec-hero-title">Order Smart.<br>Eat Fresh.</h1>
        <p class="text-muted mb-4" style="max-width:460px;">
          Skip the canteen queue with instant online ordering, live kitchen token tracking, student/staff campus discounts, and AI-powered meal recommendations.
        </p>
        <div class="d-flex flex-wrap gap-2">
          <a href="<?= e(app_url('menu.php')) ?>" class="btn btn-espresso">
            Order Online <i class="bi bi-arrow-right"></i>
          </a>
          <a href="<?= e(app_url('login.php')) ?>" class="btn btn-outline-espresso">
            Student / Staff Login
          </a>
        </div>
      </div>
      <div class="col-lg-6">
        <div class="ec-hero-pedestal">
          <div class="row g-2 align-items-end justify-content-center">
            <?php foreach (array_slice($specials, 0, 3) as $idx => $sp): ?>
              <div class="col-4">
                <div class="bg-white rounded-4 p-2 shadow-sm <?= $idx === 1 ? 'mb-3' : '' ?>">
                  <img src="<?= e(app_url($sp['image_path'])) ?>" alt="<?= e($sp['name']) ?>" class="img-fluid rounded-3" style="height:<?= $idx === 1 ? '115px' : '86px' ?>; object-fit:contain;">
                  <div class="small fw-semibold mt-1 text-truncate"><?= e($sp['name']) ?></div>
                  <div class="small text-success fw-bold"><?= e(money($sp['student_price'])) ?></div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- Our Specials Row -->
  <section class="mb-5">
    <div class="d-flex justify-content-between align-items-end mb-3">
      <div>
        <h2 class="ec-section-title mb-1">Our Specials</h2>
        <p class="ec-section-sub mb-0">Handpicked campus favourites, freshly prepared every day.</p>
      </div>
      <a href="<?= e(app_url('login.php')) ?>" class="btn btn-outline-espresso btn-sm">Explore Menu <i class="bi bi-arrow-right"></i></a>
    </div>
    <div class="row row-cols-2 row-cols-md-3 row-cols-lg-5 g-3">
      <?php foreach ($specials as $item): ?>
        <div class="col">
          <div class="ec-food-card">
            <a href="<?= e(app_url('login.php')) ?>" class="ec-heart-btn" title="Sign in to Favorite">
              <i class="bi bi-heart"></i>
            </a>
            <div class="ec-food-arch">
              <img src="<?= e(app_url($item['image_path'])) ?>" alt="<?= e($item['name']) ?>">
            </div>
            <div class="fw-semibold text-truncate mb-1"><?= e($item['name']) ?></div>
            <div class="d-flex align-items-center justify-content-between mt-auto">
              <div>
                <span class="ec-price-old"><?= e(money($item['normal_price'])) ?></span>
                <span class="ec-price-now"><?= e(money($item['student_price'])) ?></span>
              </div>
              <button type="button" class="ec-icon-btn" style="width:34px;height:34px;" onclick="ECCart.update(<?= (int)$item['id'] ?>, 1)" title="Add to Cart">
                <i class="bi bi-cart-plus"></i>
              </button>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- Our Menu Featured Showcase -->
  <?php if ($todaysSpecial): ?>
  <section class="mb-5">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
      <div>
        <h2 class="ec-section-title mb-1">Today's Special</h2>
        <p class="ec-section-sub mb-0">Picked automatically from the campus weekly menu.</p>
      </div>
      <div class="d-flex flex-wrap gap-2">
        <?php foreach ($categories as $idx => $cat): ?>
          <a href="<?= e(app_url('login.php')) ?>" class="ec-chip <?= $idx === 0 ? 'active' : '' ?>"><?= e($cat['name']) ?></a>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="ec-showcase-box">
      <div class="row align-items-center g-4">
        <div class="col-lg-5">
          <span class="badge rounded-pill ec-badge-caramel mb-2">TODAY'S SPECIAL</span>
          <h3 class="font-serif fw-bold mb-2" style="color:var(--ec-espresso);"><?= e($todaysSpecial['name']) ?></h3>
          <p class="small text-muted mb-3"><?= e($todaysSpecial['description']) ?></p>
          <div class="mb-3">
            <span class="ec-price-old fs-6"><?= e(money($todaysSpecial['normal_price'])) ?></span>
            <span class="ec-price-now fs-4"><?= e(money($todaysSpecial['student_price'])) ?></span>
            <span class="badge bg-success-subtle text-success ms-2">Student/Staff Price</span>
          </div>
          <a href="<?= e(app_url('login.php')) ?>" class="btn btn-espresso">Login to Order <i class="bi bi-arrow-right"></i></a>
        </div>
        <div class="col-lg-3 text-center">
          <img src="<?= e(app_url($todaysSpecial['image_path'])) ?>" alt="<?= e($todaysSpecial['name']) ?>" class="img-fluid rounded-4" style="max-height:190px;">
        </div>
        <div class="col-lg-4">
          <div class="row g-2">
            <?php foreach (array_slice($menuItems, 1, 3) as $mini): ?>
              <div class="col-4 col-lg-12">
                <div class="bg-white rounded-4 p-2 d-flex align-items-center gap-2 border" style="border-color:var(--ec-border)!important;">
                  <img src="<?= e(app_url($mini['image_path'])) ?>" alt="<?= e($mini['name']) ?>" width="48" height="48" class="rounded-3 object-fit-contain">
                  <div class="min-w-0 flex-grow-1">
                    <div class="small fw-semibold text-truncate"><?= e($mini['name']) ?></div>
                    <div class="small text-success fw-bold"><?= e(money($mini['student_price'])) ?></div>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <!-- Combo Offers -->
  <?php if (!empty($combos)): ?>
  <section class="mb-5">
    <div class="d-flex justify-content-between align-items-end mb-3">
      <div>
        <h2 class="ec-section-title mb-1">Combo Offers</h2>
        <p class="ec-section-sub mb-0">Admin-approved &amp; AI-discovered meal pairings at special savings.</p>
      </div>
      <a href="<?= e(app_url('login.php')) ?>" class="btn btn-outline-espresso btn-sm">Order Combos <i class="bi bi-arrow-right"></i></a>
    </div>
    <div class="row g-3">
      <?php foreach ($combos as $combo): ?>
        <div class="col-md-6">
          <div class="ec-combo-card h-100 d-flex flex-column justify-content-between">
            <div>
              <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                <h6 class="fw-bold mb-0" style="color:var(--ec-espresso);"><?= e($combo['name']) ?></h6>
                <?php if ($combo['source'] === 'ai_apriori'): ?>
                  <span class="badge rounded-pill ec-badge-caramel"><i class="bi bi-stars"></i> AI Discovered</span>
                <?php endif; ?>
              </div>
              <p class="small text-muted mb-2"><?= e($combo['description']) ?></p>
            </div>
            <div class="d-flex align-items-center justify-content-between pt-2">
              <div>
                <span class="ec-price-old"><?= e(money($combo['original_total'])) ?></span>
                <span class="ec-price-now me-2"><?= e(money($combo['combo_price'])) ?></span>
                <span class="badge rounded-pill ec-badge-terracotta">Save <?= e(money($combo['discount_amount'])) ?></span>
              </div>
              <button type="button" class="btn btn-canteen btn-sm px-3" onclick="ECCart.addCombo(<?= (int)$combo['id'] ?>)">Add Combo</button>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <!-- Our Story & Smart Canteen Stats -->
  <section class="mb-4">
    <div class="ec-panel">
      <div class="row align-items-center g-4">
        <div class="col-lg-4">
          <div class="rounded-4 p-4 text-center" style="background:linear-gradient(135deg,#4A210F,#6B3922); color:#FFF9F3;">
            <img src="<?= e(app_url('assets/images/logo.svg')) ?>" width="68" height="68" class="mb-3" alt="Logo">
            <h4 class="font-serif mb-1">Smart Campus Kitchen</h4>
            <p class="small opacity-75 mb-0">4 dedicated counters · Live token queue · Zero-wastage AI</p>
          </div>
        </div>
        <div class="col-lg-5">
          <h3 class="ec-section-title mb-2">Our Story</h3>
          <p class="small text-muted mb-3">
            Built for modern college campuses, E-Canteen combines nutritious freshly prepared meals with real-time kitchen orchestration, automated ingredient tracking, and PHP machine-learning demand forecasting.
          </p>
          <a href="<?= e(app_url('login.php')) ?>" class="btn btn-outline-espresso btn-sm">Sign In to Start <i class="bi bi-arrow-right"></i></a>
        </div>
        <div class="col-lg-3">
          <div class="d-flex flex-column gap-3">
            <div class="d-flex align-items-center gap-3">
              <div class="ec-icon-btn"><i class="bi bi-bag-check"></i></div>
              <div>
                <div class="fw-bold"><?= (int)($stats['orders_cnt'] ?? 0) ?>+ Orders</div>
                <small class="text-muted">Served smoothly</small>
              </div>
            </div>
            <div class="d-flex align-items-center gap-3">
              <div class="ec-icon-btn"><i class="bi bi-people"></i></div>
              <div>
                <div class="fw-bold"><?= (int)($userCnt['u_cnt'] ?? 0) ?>+ Campus Users</div>
                <small class="text-muted">Students, Staff &amp; Kitchen</small>
              </div>
            </div>
            <div class="d-flex align-items-center gap-3">
              <div class="ec-icon-btn"><i class="bi bi-cpu"></i></div>
              <div>
                <div class="fw-bold">Smart ML Engine</div>
                <small class="text-muted">Demand, Basket &amp; Recommendations</small>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

