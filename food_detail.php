<?php
require_once __DIR__ . '/includes/auth.php';
ensure_guest_session();
require_role(['student_staff', 'guest', 'admin', 'kitchen']);

$foodId = (int)($_GET['id'] ?? 0);
$food = db_fetch_one(
    "SELECT f.*, c.name AS category_name FROM food_items f JOIN categories c ON c.id = f.category_id WHERE f.id = ?",
    [$foodId]
);
if (!$food) {
    flash_set('error', 'Food item not found.');
    header('Location: ' . app_url('menu.php'));
    exit;
}

// Handle review submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_review'])) {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        flash_set('error', 'Security token expired.');
    } else {
        $rating = max(1, min(5, (int)($_POST['rating'] ?? 5)));
        $comment = trim($_POST['comment'] ?? '');
        $uid = current_user_id();
        $gName = $uid ? null : current_user_name();

        db_execute(
            "INSERT INTO complaints (entry_type, user_id, guest_name, food_item_id, category, subject, description, rating, is_approved, status)
             VALUES ('review', ?, ?, ?, 'food_quality', 'Dish Review', ?, ?, 1, 'resolved')",
            [$uid, $gName, $foodId, $comment, $rating]
        );
        $avg = db_fetch_one("SELECT AVG(rating) AS a, COUNT(*) AS c FROM complaints WHERE food_item_id = ? AND entry_type = 'review' AND is_approved = 1", [$foodId]);
        db_execute("UPDATE food_items SET avg_rating = ?, rating_count = ? WHERE id = ?", [round((float)$avg['a'], 2), (int)$avg['c'], $foodId]);
        flash_set('success', 'Thank you! Your review has been published.');
        header('Location: ' . app_url('food_detail.php?id=' . $foodId));
        exit;
    }
}

$ingredients = db_fetch_all(
    "SELECT ing.name, fi.quantity_required, ing.unit FROM food_ingredients fi JOIN ingredients ing ON ing.id = fi.ingredient_id WHERE fi.food_item_id = ?",
    [$foodId]
);
$reviews = db_fetch_all(
    "SELECT r.*, r.description AS comment, COALESCE(u.name, r.guest_name, 'Guest') AS author_name
     FROM complaints r LEFT JOIN users u ON u.id = r.user_id
     WHERE r.food_item_id = ? AND r.entry_type = 'review' AND r.is_approved = 1 ORDER BY r.created_at DESC LIMIT 20",
    [$foodId]
);
$isStudentStaff = is_student_or_staff();
$soldOut = ((int)$food['is_available'] !== 1 || (int)$food['stock_qty'] <= 0);
$uidDetail = current_user_id();
$isFav = $uidDetail ? (bool)db_fetch_one("SELECT id FROM favorites WHERE user_id = ? AND food_item_id = ?", [$uidDetail, $foodId]) : false;

$pageTitle = $food['name'];
$activeNav = 'menu';
$extraScripts = ['assets/js/cart.js'];
require_once __DIR__ . '/includes/header.php';
?>
<main class="container py-4">
  <div class="mb-3">
    <a href="<?= e(app_url('menu.php')) ?>" class="btn btn-outline-espresso btn-sm"><i class="bi bi-arrow-left"></i> Back to Menu</a>
  </div>

  <div class="ec-panel mb-4">
    <div class="row g-4 align-items-center">
      <div class="col-md-5 text-center position-relative">
        <?php if ($uidDetail): ?>
          <button type="button" class="ec-heart-btn <?= $isFav ? 'active' : '' ?>" style="top:12px;right:20px;"
                  onclick="ECCart.toggleFavorite(<?= $foodId ?>, this)" title="Favorite">
            <i class="bi <?= $isFav ? 'bi-heart-fill' : 'bi-heart' ?>"></i>
          </button>
        <?php else: ?>
          <button type="button" class="ec-heart-btn" style="top:12px;right:20px;"
                  onclick="EC.toast('Sign in to save favorites!', 'info')" title="Sign in to Favorite">
            <i class="bi bi-heart"></i>
          </button>
        <?php endif; ?>
        <div class="ec-food-arch" style="height:260px;">
          <img id="mainFoodImg" src="<?= e(app_url($food['image_path'])) ?>" alt="<?= e($food['name']) ?>">
        </div>
      </div>

      <div class="col-md-7">
        <div class="d-flex align-items-center gap-2 mb-2 flex-wrap">
          <span class="ec-veg-dot <?= (int)$food['is_veg'] === 1 ? '' : 'non-veg' ?>"></span>
          <span class="badge rounded-pill text-bg-light border"><?= e($food['category_name']) ?></span>
          <?php if ((int)$food['is_bestseller'] === 1): ?>
            <span class="badge rounded-pill" style="background:var(--ec-espresso);color:#fff;">Bestseller</span>
          <?php endif; ?>
          <span class="badge rounded-pill ec-badge-caramel"><i class="bi bi-clock"></i> ~<?= (int)$food['prep_time_min'] ?> min prep</span>
        </div>

        <h1 class="font-serif fw-bold mb-2" style="color:var(--ec-espresso);"><?= e($food['name']) ?></h1>
        <p class="text-muted mb-3"><?= e($food['description']) ?></p>

        <div class="d-flex align-items-center gap-3 mb-3">
          <?php if ($isStudentStaff): ?>
            <span class="ec-price-old fs-5"><?= e(money($food['normal_price'])) ?></span>
            <span class="ec-price-now fs-2"><?= e(money($food['student_price'])) ?></span>
            <span class="badge bg-success-subtle text-success">Student/Staff Savings</span>
          <?php else: ?>
            <span class="ec-price-normal fs-2"><?= e(money($food['normal_price'])) ?></span>
          <?php endif; ?>
        </div>

        <div class="row g-2 mb-3 small">
          <div class="col-sm-6">
            <div class="p-2 rounded-3" style="background:var(--ec-surface-soft);">
              <strong>Stock Left:</strong> <?= (int)$food['stock_qty'] ?> portions
            </div>
          </div>
          <div class="col-sm-6">
            <div class="p-2 rounded-3" style="background:var(--ec-surface-soft);">
              <strong>Dietary:</strong> <?= (int)$food['is_veg'] === 1 ? 'Vegetarian' : 'Non-Vegetarian' ?>
            </div>
          </div>
        </div>

        <?php if (!empty($ingredients)): ?>
          <div class="mb-3">
            <div class="small fw-semibold mb-1">Key Recipe Ingredients (Auto-tracked in Inventory):</div>
            <div class="d-flex flex-wrap gap-1">
              <?php foreach ($ingredients as $ing): ?>
                <span class="badge rounded-pill text-bg-light border"><?= e($ing['name']) ?> (<?= (float)$ing['quantity_required'] . e($ing['unit']) ?>)</span>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>

        <div class="d-flex align-items-center gap-3 pt-2 flex-wrap">
          <?php if ($soldOut): ?>
            <span class="badge bg-secondary px-4 py-2 rounded-pill fs-6">Sold Out</span>
          <?php else: ?>
            <div class="ec-qty-stepper">
              <button type="button" class="ec-qty-btn" onclick="ECCart.update(<?= $foodId ?>, -1)">-</button>
              <span class="ec-qty-val" data-qty-for="<?= $foodId ?>">0</span>
              <button type="button" class="ec-qty-btn" onclick="ECCart.update(<?= $foodId ?>, 1)">+</button>
            </div>
            <a href="<?= e(app_url('cart.php')) ?>" class="btn btn-espresso">Go to Cart <i class="bi bi-arrow-right"></i></a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <!-- Reviews & Ratings -->
  <div class="row g-4">
    <div class="col-lg-5">
      <div class="ec-panel">
        <h5 class="font-serif fw-bold mb-3">Rate &amp; Review <?= e($food['name']) ?></h5>
        <form method="POST">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="submit_review" value="1">
          <div class="mb-3">
            <label class="form-label small fw-semibold">Rating</label>
            <select name="rating" class="form-select rounded-3">
              <option value="5">5 Stars - Excellent</option>
              <option value="4">4 Stars - Very Good</option>
              <option value="3">3 Stars - Good</option>
              <option value="2">2 Stars - Fair</option>
              <option value="1">1 Star - Needs Improvement</option>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Your Review</label>
            <textarea name="comment" rows="3" class="form-control rounded-3" placeholder="Share taste, portion size, freshness..." required></textarea>
          </div>
          <button type="submit" class="btn btn-canteen w-100">Submit Review</button>
        </form>
      </div>
    </div>

    <div class="col-lg-7">
      <div class="ec-panel">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h5 class="font-serif fw-bold mb-0">Customer Reviews</h5>
          <span class="badge text-bg-warning"><i class="bi bi-star-fill"></i> <?= number_format((float)$food['avg_rating'], 1) ?> (<?= (int)$food['rating_count'] ?>)</span>
        </div>
        <?php if (empty($reviews)): ?>
          <p class="small text-muted mb-0">No reviews yet. Be the first to review this dish!</p>
        <?php else: ?>
          <div class="d-flex flex-column gap-3">
            <?php foreach ($reviews as $rev): ?>
              <div class="p-3 rounded-3" style="background:var(--ec-surface-soft);">
                <div class="d-flex justify-content-between align-items-center mb-1">
                  <strong><?= e($rev['author_name']) ?></strong>
                  <span class="text-warning small"><?= str_repeat('★', (int)$rev['rating']) ?></span>
                </div>
                <p class="small mb-1"><?= e($rev['comment']) ?></p>
                <small class="text-muted"><?= date('d M Y, h:i A', strtotime($rev['created_at'])) ?></small>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

