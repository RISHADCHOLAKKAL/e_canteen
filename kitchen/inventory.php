<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../services/InventoryService.php';
require_role(['kitchen', 'admin']);

$ingredients = db_fetch_all(
    "SELECT *
     FROM ingredients
     WHERE is_active = 1
     ORDER BY (current_stock <= min_stock_level) DESC, name ASC"
);
$expiring = InventoryService::getExpiringSoon(5);

$pageTitle = 'Kitchen Ingredient Availability';
$hideNavbar = true;
$hideFooter = true;
require_once __DIR__ . '/../includes/header.php';
?>
<header class="ec-kitchen-topbar">
  <div class="container-fluid d-flex align-items-center justify-content-between">
    <h5 class="mb-0 fw-bold text-white"><i class="bi bi-box-seam me-2"></i>Kitchen Ingredient Availability</h5>
    <a href="<?= e(app_url('kitchen/index.php')) ?>" class="btn btn-sm btn-canteen">Back to Live Board</a>
  </div>
</header>
<main class="container py-4">
  <?php if (!empty($expiring)): ?>
    <div class="alert alert-warning rounded-4 mb-4">
      <strong><i class="bi bi-clock-history me-1"></i> Expiring Soon (Next 5 Days):</strong>
      <?php foreach ($expiring as $ex): ?>
        <span class="badge text-bg-danger ms-2"><?= e($ex['name']) ?> (<?= e($ex['expiry_date']) ?>)</span>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <div class="ec-panel">
    <div class="table-responsive">
      <table class="ec-table">
        <thead>
          <tr><th>Ingredient</th><th>Current Stock</th><th>Min Alert Level</th><th>Expiry Date</th><th>Status</th></tr>
        </thead>
        <tbody>
          <?php foreach ($ingredients as $ing):
            $isLow = (float)$ing['current_stock'] <= (float)$ing['min_stock_level'];
          ?>
            <tr>
              <td class="fw-semibold"><?= e($ing['name']) ?></td>
              <td><?= number_format((float)$ing['current_stock'], 2) . ' ' . e($ing['unit']) ?></td>
              <td><?= number_format((float)$ing['min_stock_level'], 2) . ' ' . e($ing['unit']) ?></td>
              <td><?= e($ing['expiry_date'] ?: '-') ?></td>
              <td>
                <?php if ($isLow): ?>
                  <span class="badge text-bg-danger">LOW STOCK</span>
                <?php else: ?>
                  <span class="badge text-bg-success">OK</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

