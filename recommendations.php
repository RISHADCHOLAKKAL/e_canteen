<?php
require_once __DIR__ . '/includes/auth.php';
require_role(['student_staff', 'admin']);

$uid = current_user_id();
$recModel = db_fetch_one("SELECT status, is_enabled, last_trained_at FROM ml_models WHERE model_key = 'food_recommendation'");

$personalPicks = [];
$seasonalPicks = [];

if ($recModel && (int)$recModel['is_enabled'] === 1 && $recModel['status'] === 'ready') {
    $personalPicks = db_fetch_all(
        "SELECT ar.score, ar.note AS reason, ar.sub_type AS rec_type, f.*, c.name AS category_name
         FROM ai_insights ar
         JOIN food_items f ON f.id = ar.food_item_id
         JOIN categories c ON c.id = f.category_id
         WHERE ar.insight_type = 'recommendation' AND ar.user_id = ? AND ar.sub_type IN ('collaborative','content_based') AND f.is_available = 1 AND f.stock_qty > 0
         ORDER BY ar.score DESC LIMIT 4",
        [$uid]
    );
    $seasonalPicks = db_fetch_all(
        "SELECT ar.score, ar.note AS reason, ar.sub_type AS rec_type, f.*, c.name AS category_name
         FROM ai_insights ar
         JOIN food_items f ON f.id = ar.food_item_id
         JOIN categories c ON c.id = f.category_id
         WHERE ar.insight_type = 'recommendation' AND ar.user_id = ? AND ar.sub_type = 'seasonal' AND f.is_available = 1 AND f.stock_qty > 0
         ORDER BY ar.score DESC LIMIT 4",
        [$uid]
    );
}

$combos = db_fetch_all("SELECT * FROM combo_offers WHERE status = 'approved' AND is_active = 1 ORDER BY id DESC LIMIT 4");
$favIds = [];
if ($uid) {
    foreach (db_fetch_all("SELECT food_item_id FROM favorites WHERE user_id = ?", [$uid]) as $fr) {
        $favIds[] = (int)$fr['food_item_id'];
    }
}
$seasonName = strtoupper(current_season());

$pageTitle = 'AI Recommendations';
$activeNav = 'recommendations';
$extraScripts = ['assets/js/cart.js'];
require_once __DIR__ . '/includes/header.php';
?>
<main class="container py-4 pb-5 mb-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
      <h2 class="ec-section-title mb-1">Recommended For You</h2>
      <p class="ec-section-sub mb-0">
        Powered by Collaborative Filtering, Content-Based Preferences &amp; Market Basket AI.
      </p>
    </div>
    <?php if ($recModel && $recModel['last_trained_at']): ?>
      <span class="badge rounded-pill text-bg-light border px-3 py-2">
        <i class="bi bi-cpu text-warning me-1"></i> Model Trained: <?= date('d M, h:i A', strtotime($recModel['last_trained_at'])) ?>
      </span>
    <?php endif; ?>
  </div>

  <?php if (!$recModel || (int)$recModel['is_enabled'] !== 1 || $recModel['status'] !== 'ready'): ?>
    <div class="ec-panel text-center py-5 mb-4">
      <i class="bi bi-cpu fs-1 text-warning"></i>
      <h5 class="font-serif mt-2">Insufficient training data</h5>
      <p class="small text-muted mb-0">
        The AI Recommendation model has not been trained yet or needs more historical order records (status: <strong><?= e($recModel['status'] ?? 'not_trained') ?></strong>).
        <?php if (is_admin()): ?>
          <a href="<?= e(app_url('admin/ai_insights.php')) ?>" class="fw-semibold">Train ML Models in Admin AI Insights</a>.
        <?php endif; ?>
      </p>
    </div>
  <?php else: ?>
    <!-- BASED ON YOUR ORDERS (PDF Page 8) -->
    <section class="mb-5">
      <div class="small fw-bold text-uppercase mb-3" style="letter-spacing:0.08em; color:var(--ec-caramel);">
        BASED ON YOUR ORDERS &amp; SIMILAR STUDENTS
      </div>
      <?php if (empty($personalPicks)): ?>
        <div class="ec-panel small text-muted">Place a couple of orders so our collaborative filter learns your personal taste!</div>
      <?php else: ?>
        <div class="row row-cols-2 row-cols-md-4 g-3">
          <?php foreach ($personalPicks as $item): $isFav = in_array((int)$item['id'], $favIds, true); ?>
            <div class="col">
              <div class="ec-food-card">
                <button type="button" class="ec-heart-btn <?= $isFav ? 'active' : '' ?>"
                        onclick="ECCart.toggleFavorite(<?= (int)$item['id'] ?>, this)" title="Favorite">
                  <i class="bi <?= $isFav ? 'bi-heart-fill' : 'bi-heart' ?>"></i>
                </button>
                <div class="ec-food-arch">
                  <img src="<?= e(app_url($item['image_path'])) ?>" alt="<?= e($item['name']) ?>">
                </div>
                <div class="fw-semibold text-truncate"><?= e($item['name']) ?></div>
                <small class="text-muted mb-2"><?= e($item['reason']) ?></small>
                <div class="d-flex justify-content-between align-items-center mt-auto pt-2 border-top" style="border-color:#F5E8DC!important;">
                  <span class="ec-price-now"><?= e(money($item['student_price'])) ?></span>
                  <button type="button" class="ec-qty-btn" onclick="ECCart.update(<?= (int)$item['id'] ?>, 1)">+</button>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <!-- SEASONAL PICKS (PDF Page 8) -->
    <?php if (!empty($seasonalPicks)): ?>
    <section class="mb-5">
      <div class="small fw-bold text-uppercase mb-3" style="letter-spacing:0.08em; color:var(--ec-caramel);">
        SEASONAL PICKS: <?= e($seasonName) ?>
      </div>
      <div class="row row-cols-2 row-cols-md-4 g-3">
        <?php foreach ($seasonalPicks as $item): $isFav = in_array((int)$item['id'], $favIds, true); ?>
          <div class="col">
            <div class="ec-food-card">
              <button type="button" class="ec-heart-btn <?= $isFav ? 'active' : '' ?>"
                      onclick="ECCart.toggleFavorite(<?= (int)$item['id'] ?>, this)" title="Favorite">
                <i class="bi <?= $isFav ? 'bi-heart-fill' : 'bi-heart' ?>"></i>
              </button>
              <div class="ec-food-arch">
                <img src="<?= e(app_url($item['image_path'])) ?>" alt="<?= e($item['name']) ?>">
              </div>
              <div class="fw-semibold text-truncate"><?= e($item['name']) ?></div>
              <small class="text-muted mb-2"><?= e($item['reason']) ?></small>
              <div class="d-flex justify-content-between align-items-center mt-auto pt-2 border-top" style="border-color:#F5E8DC!important;">
                <span class="ec-price-now"><?= e(money($item['student_price'])) ?></span>
                <button type="button" class="ec-qty-btn" onclick="ECCart.update(<?= (int)$item['id'] ?>, 1)">+</button>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
    <?php endif; ?>
  <?php endif; ?>

  <!-- COMBO OFFERS (PDF Page 8) -->
  <?php if (!empty($combos)): ?>
  <section>
    <div class="small fw-bold text-uppercase mb-3" style="letter-spacing:0.08em; color:var(--ec-caramel);">
      COMBO OFFERS (MARKET BASKET AI &amp; CANTEEN DEALS)
    </div>
    <div class="row g-3">
      <?php foreach ($combos as $c): ?>
        <div class="col-md-6">
          <div class="ec-combo-card d-flex justify-content-between align-items-center gap-3">
            <div>
              <h6 class="fw-bold mb-1"><?= e($c['name']) ?></h6>
              <div class="fs-5 fw-bold text-success"><?= e(money($c['combo_price'])) ?></div>
              <small class="text-danger fw-semibold">You save <?= e(money($c['discount_amount'])) ?></small>
            </div>
            <button type="button" class="btn btn-canteen px-4" onclick="ECCart.addCombo(<?= (int)$c['id'] ?>)">ADD</button>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>
</main>

<a href="<?= e(app_url('cart.php')) ?>" id="stickyCartBar" class="ec-sticky-cart d-none">
  <span class="fw-semibold" id="stickyCartText">Go to Cart</span>
  <span class="fw-bold">View Cart <i class="bi bi-arrow-right"></i></span>
</a>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

