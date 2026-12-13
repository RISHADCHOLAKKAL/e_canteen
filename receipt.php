<?php
require_once __DIR__ . '/includes/auth.php';
require_role(['student_staff', 'guest', 'admin', 'kitchen']);

$orderId = (int)($_GET['order_id'] ?? ($_SESSION['last_order_id'] ?? 0));
if ($orderId <= 0 && is_student_or_staff()) {
    $latest = db_fetch_one("SELECT id FROM orders WHERE user_id = ? ORDER BY created_at DESC LIMIT 1", [current_user_id()]);
    if ($latest) $orderId = (int)$latest['id'];
}
$order = db_fetch_one("SELECT o.*, ct.table_number FROM orders o LEFT JOIN canteen_tables ct ON ct.id = o.table_id WHERE o.id = ?", [$orderId]);

if (!$order) {
    flash_set('error', 'Receipt not found.');
    header('Location: ' . app_url('menu.php'));
    exit;
}

if (is_student_or_staff() && $order['user_id'] !== null && (int)$order['user_id'] !== current_user_id()) {
    flash_set('error', 'Access denied to this receipt.');
    header('Location: ' . app_url('menu.php'));
    exit;
}

$items = db_fetch_all("SELECT * FROM order_items WHERE order_id = ?", [$orderId]);
$payment = db_fetch_one("SELECT * FROM payments WHERE order_id = ?", [$orderId]);
$customerName = $order['guest_name'] ?: (db_fetch_one("SELECT name FROM users WHERE id = ?", [$order['user_id']])['name'] ?? 'Customer');
$trackUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . app_url('order_status.php?order_id=' . $orderId);

$pageTitle = 'Digital Receipt ' . $order['order_code'];
$activeNav = 'history';
require_once __DIR__ . '/includes/header.php';
?>
<main class="container py-4">
  <div class="mx-auto" style="max-width:500px;">
    <div class="ec-panel p-0 overflow-hidden" id="receiptPrintable">
      <div class="px-4 py-3 fw-bold d-flex justify-content-between align-items-center" style="background:var(--ec-espresso); color:var(--ec-bg);">
        <span>Receipt</span>
        <span class="badge bg-light text-dark"><?= $payment && $payment['is_demo_mode'] ? 'DEMO RECEIPT' : 'RECEIPT' ?></span>
      </div>

      <div class="p-4">
        <div class="text-center mb-4">
          <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-2" style="width:64px;height:64px;background:var(--ec-green);color:#fff;">
            <i class="bi bi-check-lg fs-2"></i>
          </div>
          <h4 class="fw-bold mb-1" style="color:var(--ec-green);">Demo Payment Successful!</h4>
          <small class="text-muted">Academic Demo Mode · No real money charged</small>
        </div>

        <div class="p-3 rounded-4 border mb-4" style="background:#FFFDF9; border-color:var(--ec-border)!important;">
          <div class="d-flex justify-content-between small mb-1">
            <span class="text-muted">Order ID</span>
            <strong style="color:var(--ec-espresso);"><?= e($order['order_code']) ?></strong>
          </div>
          <div class="d-flex justify-content-between small mb-1">
            <span class="text-muted">Customer</span>
            <strong><?= e($customerName) ?> (<?= e(ucfirst($order['customer_role'])) ?>)</strong>
          </div>
          <div class="d-flex justify-content-between small mb-1">
            <span class="text-muted">Service Mode</span>
            <strong>
              <?= $order['service_mode'] === 'table_service'
                  ? ('Table Service · Table ' . e($order['table_number'] ?: '-'))
                  : 'Self-Service (Counter Token)' ?>
            </strong>
          </div>
          <div class="d-flex justify-content-between small mb-1">
            <span class="text-muted">Date</span>
            <strong><?= date('d M Y, h:i A', strtotime($order['created_at'])) ?></strong>
          </div>
          <div class="d-flex justify-content-between small mb-3">
            <span class="text-muted">Ref / Method</span>
            <strong><?= e($payment['transaction_ref'] ?? '-') ?> (<?= e(strtoupper(str_replace('_', ' ', $payment['payment_method'] ?? 'demo'))) ?>)</strong>
          </div>

          <hr class="my-2">
          <?php foreach ($items as $it): ?>
            <div class="d-flex justify-content-between small py-1">
              <span><?= (int)$it['quantity'] ?> x <?= e($it['item_name']) ?></span>
              <strong><?= e(money($it['line_total'])) ?></strong>
            </div>
          <?php endforeach; ?>
          <hr class="my-2">

          <?php if ((float)$order['role_discount_amount'] > 0): ?>
            <div class="d-flex justify-content-between small text-success">
              <span>Student/Staff Savings</span>
              <span>-<?= e(money($order['role_discount_amount'])) ?></span>
            </div>
          <?php endif; ?>
          <?php if ((float)$order['combo_discount_amount'] > 0): ?>
            <div class="d-flex justify-content-between small text-success">
              <span>Combo Discount</span>
              <span>-<?= e(money($order['combo_discount_amount'])) ?></span>
            </div>
          <?php endif; ?>
          <?php if ((float)$order['coupon_discount_amount'] > 0): ?>
            <div class="d-flex justify-content-between small text-success">
              <span>Coupon Discount</span>
              <span>-<?= e(money($order['coupon_discount_amount'])) ?></span>
            </div>
          <?php endif; ?>

          <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top">
            <span class="fw-bold">TOTAL PAID (DEMO)</span>
            <span class="fw-bold fs-5" style="color:var(--ec-espresso);"><?= e(money($order['total_amount'])) ?></span>
          </div>
          <div class="d-flex justify-content-between align-items-center mt-2">
            <span class="small text-muted">Status</span>
            <span class="badge-status <?= e(order_status_badge_class($order['order_status'])) ?>"><?= e(strtoupper(order_status_label($order['order_status']))) ?></span>
          </div>
        </div>

        <!-- QR Code for Counter Collection / Order Tracking -->
        <div class="text-center mb-4">
          <div id="receiptQrCanvas" class="d-inline-block p-2 bg-white border rounded-3"></div>
          <div class="small text-muted mt-1">Scan or show Order ID <strong><?= e($order['order_code']) ?></strong> for live tracking</div>
        </div>

        <a href="<?= e(app_url('order_status.php?order_id=' . $orderId)) ?>" class="btn btn-canteen w-100 py-2 mb-2 fw-bold">
          TRACK MY ORDER
        </a>
        <div class="text-center">
          <button type="button" onclick="window.print()" class="btn btn-link text-decoration-none fw-semibold small" style="color:var(--ec-secondary);">
            <i class="bi bi-download me-1"></i> Download / Print Receipt
          </button>
        </div>
      </div>
    </div>
  </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const el = document.getElementById('receiptQrCanvas');
  if (el && typeof qrcode === 'function') {
    const qr = qrcode(0, 'M');
    qr.addData(<?= json_encode($trackUrl) ?>);
    qr.make();
    el.innerHTML = qr.createSvgTag({ cellSize: 3, margin: 2 });
  } else if (el) {
    el.innerHTML = `<div class="p-2 small fw-bold"><?= e($order['order_code']) ?></div>`;
  }
});
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
