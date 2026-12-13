<?php
require_once __DIR__ . '/includes/auth.php';
require_role(['student_staff', 'admin']);

$uid = current_user_id();
$orders = db_fetch_all(
    "SELECT o.*, ct.table_number, GROUP_CONCAT(CONCAT(oi.quantity, ' x ', oi.item_name) SEPARATOR ', ') AS item_summary
     FROM orders o
     LEFT JOIN canteen_tables ct ON ct.id = o.table_id
     LEFT JOIN order_items oi ON oi.order_id = o.id
     WHERE o.user_id = ?
     GROUP BY o.id
     ORDER BY o.created_at DESC
     LIMIT 50",
    [$uid]
);

$spendStats = db_fetch_one(
    "SELECT COUNT(*) AS total_orders,
            COALESCE(SUM(CASE WHEN payment_status='paid' THEN total_amount ELSE 0 END),0) AS total_spent,
            COALESCE(SUM(CASE WHEN payment_status='paid' THEN role_discount_amount + combo_discount_amount + coupon_discount_amount ELSE 0 END),0) AS total_saved
     FROM orders WHERE user_id = ?",
    [$uid]
);

$pageTitle = 'Order History';
$activeNav = 'history';
require_once __DIR__ . '/includes/header.php';
?>
<main class="container py-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
      <h2 class="ec-section-title mb-1">Order History</h2>
      <p class="ec-section-sub mb-0">View past orders, receipts, live status &amp; reorder in one click.</p>
    </div>
    <a href="<?= e(app_url('menu.php')) ?>" class="btn btn-canteen btn-sm">+ New Order</a>
  </div>

  <!-- Quick Spending Summary -->
  <div class="row g-3 mb-4">
    <div class="col-md-4">
      <div class="ec-kpi-card ec-kpi-blue">
        <div class="small text-muted">Total Orders</div>
        <div class="fs-4 fw-bold"><?= (int)($spendStats['total_orders'] ?? 0) ?></div>
      </div>
    </div>
    <div class="col-md-4">
      <div class="ec-kpi-card ec-kpi-amber">
        <div class="small text-muted">Total Spent (Demo)</div>
        <div class="fs-4 fw-bold"><?= e(money($spendStats['total_spent'] ?? 0)) ?></div>
      </div>
    </div>
    <div class="col-md-4">
      <div class="ec-kpi-card ec-kpi-green">
        <div class="small text-success fw-semibold">Total Campus Savings</div>
        <div class="fs-4 fw-bold text-success"><?= e(money($spendStats['total_saved'] ?? 0)) ?></div>
      </div>
    </div>
  </div>

  <?php if (empty($orders)): ?>
    <div class="ec-panel text-center py-5">
      <i class="bi bi-receipt fs-1 text-muted"></i>
      <h5 class="font-serif mt-2">No orders placed yet</h5>
      <p class="small text-muted mb-3">Once you place an order, it will appear here with 1-click reorder.</p>
      <a href="<?= e(app_url('menu.php')) ?>" class="btn btn-canteen">Order Now</a>
    </div>
  <?php else: ?>
    <div class="d-flex flex-column gap-3">
      <?php foreach ($orders as $o): ?>
        <div class="ec-panel">
          <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
            <div>
              <span class="fw-bold fs-5" style="color:var(--ec-espresso);"><?= e($o['order_code']) ?></span>
              <span class="small text-muted ms-2"><?= date('d M Y, h:i A', strtotime($o['created_at'])) ?></span>
              <?php if ($o['service_mode'] === 'table_service'): ?>
                <span class="badge ec-badge-chocolate ms-2">Table <?= e($o['table_number'] ?: '-') ?></span>
              <?php elseif ($o['collection_token']): ?>
                <span class="badge ec-badge-caramel ms-2">Token: <?= e($o['collection_token']) ?></span>
              <?php endif; ?>
            </div>
            <span class="badge-status <?= e(order_status_badge_class($o['order_status'])) ?>"><?= e(order_status_label($o['order_status'])) ?></span>
          </div>

          <div class="small text-muted mb-3"><?= e($o['item_summary'] ?: 'Order items') ?></div>

          <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-2 border-top" style="border-color:#F2E4D8!important;">
            <div class="fw-bold fs-5" style="color:var(--ec-green);"><?= e(money($o['total_amount'])) ?></div>
            <div class="d-flex flex-wrap gap-2">
              <a href="<?= e(app_url('receipt.php?order_id=' . $o['id'])) ?>" class="btn btn-sm btn-outline-espresso">Receipt</a>
              <a href="<?= e(app_url('order_status.php?order_id=' . $o['id'])) ?>" class="btn btn-sm btn-outline-espresso">Track</a>
              <button type="button" class="btn btn-sm btn-canteen px-3" onclick="reorderPast(<?= (int)$o['id'] ?>)">REORDER</button>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</main>

<script>
async function reorderPast(orderId) {
  const res = await EC.api('api/order_api.php?action=reorder', { method: 'POST', body: { order_id: orderId } });
  if (res.ok) {
    EC.toast(res.message || 'Added to cart!', 'success');
    window.location.href = res.redirect || EC.url('cart.php');
  } else {
    EC.toast(res.error || 'Could not reorder', 'error');
  }
}
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

