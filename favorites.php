<?php
require_once __DIR__ . '/includes/auth.php';
require_role(['student_staff', 'admin']);

$uid = current_user_id();
$favorites = db_fetch_all(
    "SELECT f.*, c.name AS category_name
     FROM favorites fav
     JOIN food_items f ON f.id = fav.food_item_id
     JOIN categories c ON c.id = f.category_id
     WHERE fav.user_id = ?
     ORDER BY fav.created_at DESC",
    [$uid]
);

$pageTitle = 'My Favorites';
$activeNav = 'favorites';
$extraScripts = ['assets/js/cart.js'];
require_once __DIR__ . '/includes/header.php';
?>
<main class="container py-4 pb-5 mb-4">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <div>
      <h2 class="ec-section-title mb-1">My Favorites</h2>
      <p class="ec-section-sub mb-0">Items you saved with the heart button for quick one-tap ordering.</p>
    </div>
    <a href="<?= e(app_url('menu.php')) ?>" class="btn btn-outline-espresso btn-sm">Browse Menu</a>
  </div>

  <?php if (empty($favorites)): ?>
    <div class="ec-panel text-center py-5">
      <i class="bi bi-heart fs-1 text-muted"></i>
      <h5 class="font-serif mt-2">No favorites yet</h5>
      <p class="small text-muted mb-3">Tap the heart icon on any dish in the menu to save it here.</p>
      <a href="<?= e(app_url('menu.php')) ?>" class="btn btn-canteen">Explore Menu</a>
    </div>
  <?php else: ?>
    <div class="row row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-lg-4 g-3">
      <?php foreach ($favorites as $item):
        $soldOut = ((int)$item['is_available'] !== 1 || (int)$item['stock_qty'] <= 0);
      ?>
        <div class="col" id="favCard-<?= (int)$item['id'] ?>">
          <div class="ec-food-card">
            <div class="ec-food-arch">
              <button type="button" class="ec-heart-btn active" onclick="removeFav(<?= (int)$item['id'] ?>, this)" title="Remove from Favorites">
                <i class="bi bi-heart-fill"></i>
              </button>
              <a href="<?= e(app_url('food_detail.php?id=' . $item['id'])) ?>" class="d-flex align-items-center justify-content-center w-100 h-100">
                <img src="<?= e(app_url($item['image_path'])) ?>" alt="<?= e($item['name']) ?>">
              </a>
            </div>
            <h6 class="fw-semibold text-truncate mb-1" style="color:var(--ec-espresso);"><?= e($item['name']) ?></h6>
            <div class="small text-muted mb-2"><?= e($item['category_name']) ?> · Left: <?= (int)$item['stock_qty'] ?></div>
            <div class="d-flex justify-content-between align-items-center mt-auto pt-2 border-top" style="border-color:#F5E8DC!important;">
              <div>
                <span class="ec-price-old"><?= e(money($item['normal_price'])) ?></span>
                <span class="ec-price-now"><?= e(money($item['student_price'])) ?></span>
              </div>
              <?php if ($soldOut): ?>
                <span class="badge bg-secondary rounded-pill px-3 py-2">Sold out</span>
              <?php else: ?>
                <button type="button" class="btn btn-canteen btn-sm px-3" onclick="ECCart.update(<?= (int)$item['id'] ?>, 1)">ADD</button>
              <?php endif; ?>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</main>

<a href="<?= e(app_url('cart.php')) ?>" id="stickyCartBar" class="ec-sticky-cart d-none">
  <span class="fw-semibold" id="stickyCartText">Go to Cart</span>
  <span class="fw-bold">View Cart <i class="bi bi-arrow-right"></i></span>
</a>

<script>
async function removeFav(foodId, btn) {
  await ECCart.toggleFavorite(foodId, btn);
  document.getElementById('favCard-' + foodId)?.remove();
}
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

