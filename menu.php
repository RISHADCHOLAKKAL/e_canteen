<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/services/TableService.php';
ensure_guest_session();
require_role(['student_staff', 'guest', 'admin', 'kitchen']);

// Handle Table QR Scan (?qr=...) or deferred pending QR from before login
$qrParam = trim($_GET['qr'] ?? ($_SESSION['pending_table_qr'] ?? ''));
if ($qrParam !== '') {
    unset($_SESSION['pending_table_qr']);
    $qrRes = TableService::validateAndBindQr($qrParam);
    if ($qrRes['ok']) {
        flash_set('success', 'Table ' . $qrRes['table']['table_number'] . ' identified via QR code!');
    } else {
        flash_set('error', $qrRes['error']);
    }
    if (isset($_GET['qr'])) {
        header('Location: ' . app_url('menu.php'));
        exit;
    }
}

$serviceMode = TableService::getServiceMode();
$isBothMode = ($serviceMode === 'both');
$customerOrderMode = TableService::getCustomerOrderMode();
$isTableService = ($customerOrderMode === 'table_service');
$allowsTables = TableService::allowsTableSelection();
$selectedTable = $isTableService ? TableService::getSessionTable() : null;
$selectableTables = $allowsTables ? TableService::getCustomerSelectableTables() : [];

// Redirect kitchen/admin if they only want menu? Actually let's allow them to preview storefront too!
$userId = current_user_id();
$isStudentStaff = is_student_or_staff();
$isGuest = is_guest();
$roleLabel = match (current_user_type()) {
    'student' => 'Student',
    'staff'   => 'Staff',
    'admin'   => 'Admin',
    'kitchen' => 'Kitchen',
    default   => 'Guest',
};

$categories = db_fetch_all("SELECT * FROM categories WHERE is_active = 1 ORDER BY display_order ASC");
$specialId = resolve_todays_special_id();
$todaysSpecial = $specialId ? db_fetch_one(
    "SELECT f.*, c.name AS category_name, c.slug AS category_slug FROM food_items f JOIN categories c ON c.id=f.category_id WHERE f.id=?",
    [$specialId]
) : null;

$combos = db_fetch_all(
    "SELECT co.* FROM combo_offers co WHERE co.status = 'approved' AND co.is_active = 1 ORDER BY co.id ASC"
);

$favIds = [];
if ($userId) {
    foreach (db_fetch_all("SELECT food_item_id FROM favorites WHERE user_id = ?", [$userId]) as $fr) {
        $favIds[] = (int)$fr['food_item_id'];
    }
}

$allItems = db_fetch_all(
    "SELECT f.*, c.name AS category_name, c.slug AS category_slug
     FROM food_items f
     JOIN categories c ON c.id = f.category_id
     ORDER BY f.is_bestseller DESC, f.popularity_score DESC"
);

$pageTitle = 'Menu';
$activeNav = 'menu';
$extraScripts = ['assets/js/cart.js'];
require_once __DIR__ . '/includes/header.php';
?>
<main class="container py-4 pb-5 mb-4">
  <!-- Greeting & Discount Status Banner (PDF Page 5 #1) -->
  <div class="ec-panel mb-4 py-3 px-3 px-md-4 d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div>
      <div class="d-flex align-items-center gap-2 flex-wrap">
        <h5 class="mb-0 fw-bold" style="color:var(--ec-espresso);">
          Hi, <?= e(current_user_name()) ?> (<?= e($roleLabel) ?>)
        </h5>
        <?php if ($isStudentStaff): ?>
          <span class="badge rounded-pill px-3 py-2" style="background:var(--ec-green); color:#fff;">
            <i class="bi bi-patch-check-fill me-1"></i> Discount ON
          </span>
        <?php else: ?>
          <span class="badge rounded-pill px-3 py-2" style="background:var(--ec-amber-soft); color:var(--ec-espresso); border:1px solid #FFCC80;">
            Guest Mode: Normal Prices (No Sign-in Needed)
          </span>
        <?php endif; ?>
      </div>
      <small class="text-muted">Today is <?= date('l, d M Y') ?> · Fresh campus meals ready to order</small>
    </div>

    <div class="d-flex align-items-center gap-2">
      <?php if ($isStudentStaff): ?>
        <a href="<?= e(app_url('recommendations.php')) ?>" class="btn btn-outline-espresso btn-sm">
          <i class="bi bi-stars text-warning"></i> AI Picks
        </a>
        <a href="<?= e(app_url('history.php')) ?>" class="btn btn-outline-espresso btn-sm">
          <i class="bi bi-clock-history"></i> Reorder
        </a>
      <?php elseif ($isGuest): ?>
        <a href="<?= e(app_url('logout.php?next=login')) ?>" class="btn btn-espresso btn-sm">Sign In</a>
        <a href="<?= e(app_url('logout.php?next=register')) ?>" class="btn btn-canteen btn-sm">Register</a>
      <?php endif; ?>
    </div>
  </div>

  <!-- Active Service Mode Banner & Table Selector -->
  <div class="ec-panel mb-4 py-3 px-3 px-md-4" style="background:<?= $isTableService ? 'var(--ec-bg-warm)' : 'var(--ec-surface-soft)' ?>;">
    <?php if ($isBothMode): ?>
      <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
        <div class="d-flex flex-wrap align-items-center gap-2">
          <span class="badge ec-badge-chocolate rounded-pill">TABLE + SELF-SERVICE</span>
          <small class="text-muted">Choose how you want to receive this order:</small>
        </div>
        <div class="btn-group btn-group-sm" role="group">
          <button type="button" class="btn <?= !$isTableService ? 'btn-espresso' : 'btn-outline-espresso' ?>" onclick="setMenuOrderMode('self_service')">
            <i class="bi bi-upc-scan me-1"></i> Self-Service (Token)
          </button>
          <button type="button" class="btn <?= $isTableService ? 'btn-espresso' : 'btn-outline-espresso' ?>" onclick="setMenuOrderMode('table_service')">
            <i class="bi bi-grid-3x3-gap me-1"></i> Table Service
          </button>
        </div>
      </div>
    <?php endif; ?>

    <?php if ($isTableService): ?>
      <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
        <div>
          <?php if (!$isBothMode): ?>
            <span class="badge ec-badge-chocolate rounded-pill me-2">TABLE SERVICE MODE</span>
          <?php endif; ?>
          <?php if ($selectedTable): ?>
            <strong style="color:var(--ec-espresso);">Ordering for Table <?= e($selectedTable['table_number']) ?></strong>
            <small class="text-muted ms-1">(<?= (int)$selectedTable['capacity'] ?> seats)</small>
          <?php else: ?>
            <strong class="text-danger">Please select an available table below or scan a table QR code</strong>
          <?php endif; ?>
        </div>
        <?php if ($selectedTable): ?>
          <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" onclick="selectMenuTable(0)">Change Table</button>
        <?php endif; ?>
      </div>
      <div class="d-flex flex-wrap gap-2">
        <?php foreach ($selectableTables as $tbl):
          $isMine = $selectedTable && (int)$selectedTable['id'] === (int)$tbl['id'];
          $isOcc = ($tbl['status'] === 'occupied' && !$isMine);
        ?>
          <button type="button"
                  class="btn btn-sm rounded-pill <?= $isMine ? 'btn-espresso' : ($isOcc ? 'btn-outline-secondary disabled' : 'btn-outline-espresso') ?>"
                  <?= $isOcc ? 'disabled' : '' ?>
                  onclick="selectMenuTable(<?= (int)$tbl['id'] ?>)">
            <i class="bi bi-grid-3x3-gap me-1"></i><?= e($tbl['table_number']) ?>
            <small>(<?= (int)$tbl['capacity'] ?>)</small>
            <?= $isOcc ? ' · Occupied' : ($isMine ? ' · Selected' : '') ?>
          </button>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
          <?php if (!$isBothMode): ?>
            <span class="badge ec-badge-chocolate rounded-pill me-2">SELF-SERVICE MODE</span>
          <?php endif; ?>
          <span class="small fw-medium" style="color:var(--ec-espresso);">Place your order without selecting a table and collect at the counter with your digital token.</span>
        </div>
      </div>
    <?php endif; ?>
  </div>

  <!-- Search + Category Chips + Smart Filters (PDF Page 5 #2) -->
  <section class="mb-4">
    <div class="row g-2 align-items-center mb-3">
      <div class="col-lg-5">
        <div class="input-group">
          <span class="input-group-text bg-white border-end-0 rounded-start-pill ps-3" style="border-color:var(--ec-border);">
            <i class="bi bi-search text-muted"></i>
          </span>
          <input type="text" id="menuSearchInput" class="form-control border-start-0 rounded-end-pill py-2"
                 placeholder="Search food... (e.g. Dosa, Meals, Tea)" style="border-color:var(--ec-border);">
        </div>
      </div>
      <div class="col-6 col-lg-2">
        <select id="vegFilter" class="form-select rounded-pill py-2 small" style="border-color:var(--ec-border);">
          <option value="all">All Dietary</option>
          <option value="veg">Veg Only</option>
          <option value="non_veg">Non-Veg Only</option>
        </select>
      </div>
      <div class="col-6 col-lg-2">
        <select id="availFilter" class="form-select rounded-pill py-2 small" style="border-color:var(--ec-border);">
          <option value="all">All Availability</option>
          <option value="in_stock">In Stock Only</option>
        </select>
      </div>
      <div class="col-lg-3">
        <select id="sortFilter" class="form-select rounded-pill py-2 small" style="border-color:var(--ec-border);">
          <option value="popular">Sort: Popularity</option>
          <option value="rating">Sort: Highest Rated</option>
          <option value="price_low">Sort: Price Low to High</option>
          <option value="price_high">Sort: Price High to Low</option>
        </select>
      </div>
    </div>

    <div class="d-flex gap-2 overflow-auto pb-1" id="categoryChips">
      <button type="button" class="ec-chip active" data-cat="all">All</button>
      <?php foreach ($categories as $cat): ?>
        <button type="button" class="ec-chip" data-cat="<?= e($cat['slug']) ?>">
          <i class="bi <?= e($cat['icon']) ?> me-1"></i><?= e($cat['name']) ?>
        </button>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- TODAY'S SPECIAL (PDF Page 5 #3 + Reference Image Featured Showcase) -->
  <?php if ($todaysSpecial):
    $spSoldOut = ((int)$todaysSpecial['is_available'] !== 1 || (int)$todaysSpecial['stock_qty'] <= 0);
    $spIsFav = in_array((int)$todaysSpecial['id'], $favIds, true);
  ?>
  <section class="mb-5">
    <div class="d-flex justify-content-between align-items-center mb-2">
      <span class="small fw-bold text-uppercase" style="letter-spacing:0.08em; color:var(--ec-caramel);">TODAY'S SPECIAL</span>
      <span class="badge rounded-pill ec-badge-caramel">Featured Dish</span>
    </div>
    <div class="ec-showcase-box">
      <div class="row align-items-center g-3">
        <div class="col-md-3 text-center position-relative">
          <a href="<?= e(app_url('food_detail.php?id=' . $todaysSpecial['id'])) ?>">
            <img src="<?= e(app_url($todaysSpecial['image_path'])) ?>" alt="<?= e($todaysSpecial['name']) ?>" class="img-fluid rounded-4" style="max-height:150px;">
          </a>
        </div>
        <div class="col-md-6">
          <div class="d-flex align-items-center gap-2 mb-1">
            <span class="ec-veg-dot <?= (int)$todaysSpecial['is_veg'] === 1 ? '' : 'non-veg' ?>"></span>
            <h3 class="font-serif fw-bold mb-0" style="color:var(--ec-espresso);">
              <a href="<?= e(app_url('food_detail.php?id=' . $todaysSpecial['id'])) ?>"><?= e($todaysSpecial['name']) ?></a>
            </h3>
          </div>
          <p class="small text-muted mb-2"><?= e($todaysSpecial['description']) ?></p>
          <div class="d-flex align-items-center flex-wrap gap-3">
            <div>
              <?php if ($isStudentStaff): ?>
                <span class="ec-price-old"><?= e(money($todaysSpecial['normal_price'])) ?></span>
                <span class="ec-price-now fs-5"><?= e(money($todaysSpecial['student_price'])) ?></span>
              <?php else: ?>
                <span class="ec-price-normal fs-5"><?= e(money($todaysSpecial['normal_price'])) ?></span>
              <?php endif; ?>
            </div>
            <span class="small text-muted">Left: <strong><?= (int)$todaysSpecial['stock_qty'] ?></strong></span>
            <span class="small text-warning fw-semibold"><i class="bi bi-star-fill"></i> <?= number_format((float)$todaysSpecial['avg_rating'], 1) ?></span>
          </div>
        </div>
        <div class="col-md-3 d-flex flex-md-column align-items-center align-items-md-end justify-content-between gap-2">
          <?php if ($isStudentStaff): ?>
            <button type="button" class="ec-heart-btn position-static <?= $spIsFav ? 'active' : '' ?>"
                    onclick="ECCart.toggleFavorite(<?= (int)$todaysSpecial['id'] ?>, this)" title="Favorite">
              <i class="bi <?= $spIsFav ? 'bi-heart-fill' : 'bi-heart' ?>"></i>
            </button>
          <?php endif; ?>
          <?php if ($spSoldOut): ?>
            <span class="badge bg-secondary px-3 py-2 rounded-pill">Sold out</span>
          <?php else: ?>
            <div class="ec-qty-stepper">
              <button type="button" class="ec-qty-btn" onclick="ECCart.update(<?= (int)$todaysSpecial['id'] ?>, -1)">-</button>
              <span class="ec-qty-val" data-qty-for="<?= (int)$todaysSpecial['id'] ?>">0</span>
              <button type="button" class="ec-qty-btn" onclick="ECCart.update(<?= (int)$todaysSpecial['id'] ?>, 1)">+</button>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <!-- COMBO OFFERS (PDF Page 5 #4) -->
  <?php if (!empty($combos)): ?>
  <section class="mb-5">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <div>
        <h2 class="ec-section-title mb-0" style="font-size:1.35rem;">Combo Offers</h2>
        <p class="ec-section-sub small mb-0">Admin-approved &amp; AI-discovered meal pairings at special combo savings.</p>
      </div>
    </div>
    <div class="row g-3">
      <?php foreach ($combos as $combo): ?>
        <div class="col-md-6 col-lg-4">
          <div class="ec-combo-card h-100 d-flex flex-column justify-content-between">
            <div>
              <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                <h6 class="fw-bold mb-0" style="color:var(--ec-espresso);"><?= e($combo['name']) ?></h6>
                <?php if ($combo['source'] === 'ai_apriori'): ?>
                  <span class="badge rounded-pill text-bg-light border small"><i class="bi bi-stars text-warning"></i> AI Pick</span>
                <?php endif; ?>
              </div>
              <p class="small text-muted mb-2"><?= e($combo['description']) ?></p>
            </div>
            <div class="d-flex align-items-center justify-content-between gap-2 pt-2 border-top" style="border-color:#F6E5D6!important;">
              <div>
                <span class="ec-price-old"><?= e(money($combo['original_total'])) ?></span>
                <span class="ec-price-now me-2"><?= e(money($combo['combo_price'])) ?></span>
                <span class="badge rounded-pill ec-badge-terracotta">Save <?= e(money($combo['discount_amount'])) ?></span>
              </div>
              <?php if ($isGuest): ?>
                <a href="<?= e(app_url('logout.php?next=login')) ?>" class="btn btn-outline-espresso btn-sm px-3">Sign in</a>
              <?php else: ?>
                <button type="button" class="btn btn-canteen btn-sm px-3" onclick="ECCart.addCombo(<?= (int)$combo['id'] ?>)">ADD</button>
              <?php endif; ?>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <!-- ALL ITEMS GRID (PDF Page 5 #5-8 + Reference Design Arched Cards) -->
  <section>
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h2 class="ec-section-title mb-0" style="font-size:1.5rem;">All Menu Items</h2>
      <span class="small text-muted" id="menuCountLabel"><?= count($allItems) ?> items</span>
    </div>

    <div class="row row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-lg-4 g-3" id="menuItemsGrid">
      <?php foreach ($allItems as $item):
        $soldOut = ((int)$item['is_available'] !== 1 || (int)$item['stock_qty'] <= 0);
        $isFav = in_array((int)$item['id'], $favIds, true);
      ?>
        <div class="col menu-item-col"
             data-name="<?= e(strtolower($item['name'])) ?>"
             data-cat="<?= e($item['category_slug']) ?>"
             data-veg="<?= (int)$item['is_veg'] ?>">
          <div class="ec-food-card">
            <?php if ($userId): ?>
              <button type="button" class="ec-heart-btn <?= $isFav ? 'active' : '' ?>"
                      onclick="ECCart.toggleFavorite(<?= (int)$item['id'] ?>, this)" title="Favorite">
                <i class="bi <?= $isFav ? 'bi-heart-fill' : 'bi-heart' ?>"></i>
              </button>
            <?php else: ?>
              <button type="button" class="ec-heart-btn"
                      onclick="EC.toast('Sign in to save favorites!', 'info')" title="Sign in to Favorite">
                <i class="bi bi-heart"></i>
              </button>
            <?php endif; ?>
            <div class="ec-food-arch">
              <?php if ((int)$item['is_bestseller'] === 1): ?>
                <span class="badge position-absolute bottom-0 start-0 m-2 rounded-pill" style="background:var(--ec-espresso); color:#fff; font-size:0.68rem; z-index:2;">
                  Bestseller
                </span>
              <?php endif; ?>
              <a href="<?= e(app_url('food_detail.php?id=' . $item['id'])) ?>" class="d-flex align-items-center justify-content-center w-100 h-100">
                <img src="<?= e(app_url($item['image_path'])) ?>" alt="<?= e($item['name']) ?>">
              </a>
            </div>

            <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
              <div class="d-flex align-items-center gap-2 min-w-0">
                <span class="ec-veg-dot flex-shrink-0 <?= (int)$item['is_veg'] === 1 ? '' : 'non-veg' ?>"></span>
                <a href="<?= e(app_url('food_detail.php?id=' . $item['id'])) ?>" class="fw-semibold text-truncate" style="color:var(--ec-espresso);">
                  <?= e($item['name']) ?>
                </a>
              </div>
              <span class="small text-warning fw-semibold flex-shrink-0">
                <i class="bi bi-star-fill"></i> <?= number_format((float)$item['avg_rating'], 1) ?>
              </span>
            </div>

            <div class="small text-muted mb-2 d-flex justify-content-between">
              <span><?= e($item['category_name']) ?></span>
              <span class="<?= $soldOut ? 'text-danger fw-semibold' : '' ?>">Left: <?= (int)$item['stock_qty'] ?></span>
            </div>

            <div class="d-flex align-items-center justify-content-between gap-2 mt-auto pt-2 border-top" style="border-color:#F5E8DC!important;">
              <div>
                <?php if ($isStudentStaff): ?>
                  <span class="ec-price-old"><?= e(money($item['normal_price'])) ?></span>
                  <span class="ec-price-now"><?= e(money($item['student_price'])) ?></span>
                <?php else: ?>
                  <span class="ec-price-normal"><?= e(money($item['normal_price'])) ?></span>
                <?php endif; ?>
              </div>

              <?php if ($soldOut): ?>
                <span class="badge bg-secondary px-3 py-2 rounded-pill">Sold out</span>
              <?php else: ?>
                <div class="ec-qty-stepper">
                  <button type="button" class="ec-qty-btn" onclick="ECCart.update(<?= (int)$item['id'] ?>, -1)">-</button>
                  <span class="ec-qty-val" data-qty-for="<?= (int)$item['id'] ?>">0</span>
                  <button type="button" class="ec-qty-btn" onclick="ECCart.update(<?= (int)$item['id'] ?>, 1)">+</button>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <div id="menuEmptyState" class="ec-panel text-center py-5 d-none mt-3">
      <i class="bi bi-search fs-1 text-muted"></i>
      <h5 class="mt-2 font-serif">No matching dishes found</h5>
      <p class="small text-muted mb-0">Try clearing your search or switching category filters.</p>
    </div>
  </section>
</main>

<!-- Sticky Bottom Go-to-Cart Bar (PDF Page 5 #9) -->
<a href="<?= e(app_url('cart.php')) ?>" id="stickyCartBar" class="ec-sticky-cart d-none">
  <span class="fw-semibold" id="stickyCartText">Go to Cart | 0 items | Rs.0</span>
  <span class="fw-bold">View Cart <i class="bi bi-arrow-right"></i></span>
</a>

<script>
async function selectMenuTable(tableId) {
  const res = await EC.api('api/tables_api.php?action=select_table', { method: 'POST', body: { table_id: tableId } });
  if (res.ok) location.reload();
  else EC.toast(res.error || 'Could not select table', 'error');
}

async function setMenuOrderMode(mode) {
  const res = await EC.api('api/tables_api.php?action=set_customer_mode', { method: 'POST', body: { service_mode: mode } });
  if (res.ok) location.reload();
  else EC.toast(res.error || 'Could not switch mode', 'error');
}

document.addEventListener('DOMContentLoaded', () => {
  const searchInput = document.getElementById('menuSearchInput');
  const vegSel = document.getElementById('vegFilter');
  const availSel = document.getElementById('availFilter');
  const sortSel = document.getElementById('sortFilter');
  const chips = document.querySelectorAll('#categoryChips .ec-chip');
  const grid = document.getElementById('menuItemsGrid');
  const emptyState = document.getElementById('menuEmptyState');
  const countLabel = document.getElementById('menuCountLabel');
  let activeCat = 'all';

  async function fetchFilteredMenu() {
    const params = new URLSearchParams({
      action: 'list',
      q: searchInput.value.trim(),
      category: activeCat,
      veg: vegSel.value,
      avail: availSel.value,
      sort: sortSel.value,
    });
    const res = await EC.api('api/menu_api.php?' + params.toString());
    if (!res.ok) return;
    renderMenuGrid(res.items, res.is_student_staff, !!res.is_guest);
  }

  function renderMenuGrid(items, isStudentStaff, isGuest = false) {
    countLabel.textContent = items.length + ' item' + (items.length === 1 ? '' : 's');
    if (!items.length) {
      grid.innerHTML = '';
      emptyState.classList.remove('d-none');
      return;
    }
    emptyState.classList.add('d-none');
    const cartMap = (window.ECCart && ECCart.state && ECCart.state.cart) ? ECCart.state.cart : {};
    grid.innerHTML = items.map(it => {
      const priceHtml = isStudentStaff
        ? `<span class="ec-price-old">${EC.money(it.normal_price)}</span><span class="ec-price-now">${EC.money(it.student_price)}</span>`
        : `<span class="ec-price-normal">${EC.money(it.normal_price)}</span>`;
      const heartHtml = !isGuest
        ? `<button type="button" class="ec-heart-btn ${it.is_favorite ? 'active' : ''}" onclick="ECCart.toggleFavorite(${it.id}, this)" title="Favorite"><i class="bi ${it.is_favorite ? 'bi-heart-fill' : 'bi-heart'}"></i></button>`
        : `<button type="button" class="ec-heart-btn" onclick="EC.toast('Sign in to save favorites!', 'info')" title="Sign in to Favorite"><i class="bi bi-heart"></i></button>`;
      const bestHtml = Number(it.is_bestseller) === 1
        ? `<span class="badge position-absolute bottom-0 start-0 m-2 rounded-pill" style="background:var(--ec-espresso);color:#fff;font-size:0.68rem;z-index:2;">Bestseller</span>`
        : '';
      const actionHtml = it.sold_out
        ? `<span class="badge bg-secondary px-3 py-2 rounded-pill">Sold out</span>`
        : `<div class="ec-qty-stepper">
             <button type="button" class="ec-qty-btn" onclick="ECCart.update(${it.id}, -1)">-</button>
             <span class="ec-qty-val" data-qty-for="${it.id}">${cartMap[String(it.id)] || 0}</span>
             <button type="button" class="ec-qty-btn" onclick="ECCart.update(${it.id}, 1)">+</button>
           </div>`;

      return `<div class="col">
        <div class="ec-food-card">
          ${heartHtml}
          <div class="ec-food-arch">
            ${bestHtml}
            <a href="${EC.url('food_detail.php?id=' + it.id)}" class="d-flex align-items-center justify-content-center w-100 h-100">
              <img src="${EC.url(it.image_path)}" alt="${EC.escapeHtml(it.name)}">
            </a>
          </div>
          <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
            <div class="d-flex align-items-center gap-2 min-w-0">
              <span class="ec-veg-dot flex-shrink-0 ${Number(it.is_veg) === 1 ? '' : 'non-veg'}"></span>
              <a href="${EC.url('food_detail.php?id=' + it.id)}" class="fw-semibold text-truncate" style="color:var(--ec-espresso);">${EC.escapeHtml(it.name)}</a>
            </div>
            <span class="small text-warning fw-semibold flex-shrink-0"><i class="bi bi-star-fill"></i> ${Number(it.avg_rating).toFixed(1)}</span>
          </div>
          <div class="small text-muted mb-2 d-flex justify-content-between">
            <span>${EC.escapeHtml(it.category_name)}</span>
            <span class="${it.sold_out ? 'text-danger fw-semibold' : ''}">Left: ${it.stock_qty}</span>
          </div>
          <div class="d-flex align-items-center justify-content-between gap-2 mt-auto pt-2 border-top" style="border-color:#F5E8DC!important;">
            <div>${priceHtml}</div>
            ${actionHtml}
          </div>
        </div>
      </div>`;
    }).join('');
  }

  let debounceTimer;
  searchInput.addEventListener('input', () => {
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(fetchFilteredMenu, 220);
  });
  [vegSel, availSel, sortSel].forEach(el => el.addEventListener('change', fetchFilteredMenu));
  chips.forEach(c => c.addEventListener('click', () => {
    chips.forEach(x => x.classList.remove('active'));
    c.classList.add('active');
    activeCat = c.dataset.cat;
    fetchFilteredMenu();
  }));
});
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

