<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../services/NotificationService.php';
require_role(['admin']);

$statusFilter = $_GET['status'] ?? 'all';
$where = '1=1';
$params = [];
if ($statusFilter !== 'all') {
    $where = 'o.order_status = ?';
    $params[] = $statusFilter;
}

$orders = db_fetch_all(
    "SELECT o.*, COALESCE(u.name, CONCAT('Guest: ', o.guest_name), 'Guest') AS customer_name,
            p.payment_method, p.transaction_ref, p.is_demo_mode, ct.table_number
     FROM orders o
     LEFT JOIN users u ON u.id = o.user_id
     LEFT JOIN payments p ON p.order_id = o.id
     LEFT JOIN canteen_tables ct ON ct.id = o.table_id
     WHERE $where
     ORDER BY o.created_at DESC LIMIT 100",
    $params
);

$refunds = db_fetch_all(
    "SELECT p.amount, p.refund_reason AS reason, p.refund_ref, p.status, o.order_code, COALESCE(u.name, o.guest_name, 'Customer') AS req_name
     FROM payments p
     JOIN orders o ON o.id = p.order_id
     LEFT JOIN users u ON u.id = o.user_id
     WHERE p.status IN ('refund_requested','refunded') OR p.refund_ref IS NOT NULL
     ORDER BY COALESCE(p.refunded_at, p.created_at) DESC LIMIT 20"
);

$pageTitle = 'Orders & Demo Payments';
$adminActive = 'orders';
require_once __DIR__ . '/../includes/admin_sidebar.php';
?>
<div class="d-flex flex-wrap gap-2 mb-4">
  <?php foreach (['all' => 'All', 'confirmed' => 'Confirmed', 'preparing' => 'Preparing', 'ready' => 'Ready', 'served' => 'Served', 'collected' => 'Collected', 'refund_requested' => 'Refund Req', 'cancelled' => 'Cancelled', 'refunded' => 'Refunded'] as $st => $lbl): ?>
    <a href="?status=<?= e($st) ?>" class="ec-chip <?= $statusFilter === $st ? 'active' : '' ?>"><?= e($lbl) ?></a>
  <?php endforeach; ?>
</div>

<div class="ec-panel mb-4">
  <div class="table-responsive">
    <table class="ec-table">
      <thead>
        <tr><th>Order ID</th><th>Customer</th><th>Amount</th><th>Demo Payment</th><th>Service / Token</th><th>Status</th><th>Date</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php foreach ($orders as $o): ?>
          <tr>
            <td class="fw-bold"><?= e($o['order_code']) ?></td>
            <td><?= e($o['customer_name']) ?></td>
            <td class="fw-semibold"><?= e(money($o['total_amount'])) ?></td>
            <td class="small">
              <div><?= e(strtoupper(str_replace('_', ' ', $o['payment_method'] ?? '-'))) ?></div>
              <span class="badge <?= $o['payment_status'] === 'paid' ? 'text-bg-success' : ($o['payment_status'] === 'refunded' ? 'text-bg-secondary' : 'text-bg-danger') ?>">
                <?= e(strtoupper($o['payment_status'])) ?> (DEMO)
              </span>
            </td>
            <td class="small">
              <?= $o['service_mode'] === 'table_service'
                  ? '<span class="badge ec-badge-chocolate">Table ' . e($o['table_number'] ?: '-') . '</span>'
                  : '<span class="badge ec-badge-caramel">Token: ' . e($o['collection_token'] ?: '-') . '</span>' ?>
            </td>
            <td><span class="badge-status <?= e(order_status_badge_class($o['order_status'])) ?>"><?= e(order_status_label($o['order_status'])) ?></span></td>
            <td class="small"><?= date('d M, h:i A', strtotime($o['created_at'])) ?></td>
            <td>
              <div class="d-flex gap-1">
                <a href="<?= e(app_url('receipt.php?order_id=' . $o['id'])) ?>" class="btn btn-sm btn-outline-espresso">Receipt</a>
                <?php if (!in_array($o['order_status'], ['cancelled','rejected','refunded'], true)): ?>
                  <button type="button" class="btn btn-sm btn-outline-danger" onclick="adminOrderOp(<?= (int)$o['id'] ?>, 'refund')">Refund (Demo)</button>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if (!empty($refunds)): ?>
<div class="ec-panel">
  <h5 class="font-serif fw-bold mb-3">Demo Refund Log</h5>
  <div class="table-responsive">
    <table class="ec-table">
      <thead><tr><th>Order</th><th>Requested By</th><th>Amount</th><th>Reason</th><th>Status</th><th>Ref</th></tr></thead>
      <tbody>
        <?php foreach ($refunds as $r): ?>
          <tr>
            <td class="fw-bold"><?= e($r['order_code']) ?></td>
            <td><?= e($r['req_name']) ?></td>
            <td><?= e(money($r['amount'])) ?></td>
            <td class="small"><?= e($r['reason'] ?: '-') ?></td>
            <td><span class="badge text-bg-light border"><?= e(strtoupper($r['status'])) ?></span></td>
            <td class="small"><?= e($r['refund_ref'] ?: '-') ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<script>
async function adminOrderOp(orderId, op) {
  const reason = prompt('Enter reason for demo refund / cancellation:', 'Admin processed demo refund');
  if (reason === null) return;
  const res = await EC.api('api/admin_api.php?action=order_action', { method: 'POST', body: { order_id: orderId, op, reason } });
  if (res.ok) location.reload();
  else EC.toast(res.error || 'Error', 'error');
}
</script>
</div></div></div>
<?php $hideFooter = true; require_once __DIR__ . '/../includes/footer.php'; ?>

