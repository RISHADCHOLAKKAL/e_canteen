<?php
require_once __DIR__ . '/includes/auth.php';
ensure_guest_session();
require_role(['student_staff', 'guest', 'admin', 'kitchen']);

$orderId = (int)($_GET['order_id'] ?? 0);
$lookupCode = trim($_GET['code'] ?? '');
$order = null;

if ($orderId > 0) {
    $order = db_fetch_one("SELECT o.*, ct.table_number FROM orders o LEFT JOIN canteen_tables ct ON ct.id = o.table_id WHERE o.id = ?", [$orderId]);
} elseif ($lookupCode !== '') {
    $norm = strtoupper($lookupCode);
    $withHash = str_starts_with($norm, '#') ? $norm : '#' . $norm;
    $order = db_fetch_one("SELECT o.*, ct.table_number FROM orders o LEFT JOIN canteen_tables ct ON ct.id = o.table_id WHERE UPPER(o.order_code) = ? OR UPPER(o.collection_token) = ? ORDER BY o.id DESC LIMIT 1", [$withHash, $norm]);
} elseif (!empty($_SESSION['last_order_id'])) {
    $order = db_fetch_one("SELECT o.*, ct.table_number FROM orders o LEFT JOIN canteen_tables ct ON ct.id = o.table_id WHERE o.id = ?", [(int)$_SESSION['last_order_id']]);
} elseif (is_student_or_staff()) {
    $order = db_fetch_one("SELECT o.*, ct.table_number FROM orders o LEFT JOIN canteen_tables ct ON ct.id = o.table_id WHERE o.user_id = ? ORDER BY o.id DESC LIMIT 1", [current_user_id()]);
}

$pageTitle = $order ? ('Order ' . $order['order_code']) : 'Track Order';
$activeNav = 'track';
require_once __DIR__ . '/includes/header.php';
?>
<main class="container py-4">
  <div class="mx-auto" style="max-width:560px;">
    <!-- Lookup bar for Guest / Order ID / Token tracking -->
    <form method="GET" action="<?= e(app_url('order_status.php')) ?>" class="ec-panel mb-3 py-3">
      <div class="input-group">
        <input type="text" name="code" class="form-control rounded-start-pill" placeholder="Track by Order ID (#EC1024) or Token (T-17)" value="<?= e($lookupCode) ?>">
        <button class="btn btn-espresso rounded-end-pill px-4" type="submit">Track</button>
      </div>
    </form>

    <?php if (!$order): ?>
      <div class="ec-panel text-center py-5">
        <i class="bi bi-clock-history fs-1 text-muted"></i>
        <h5 class="font-serif mt-2">No active order selected</h5>
        <p class="small text-muted mb-3">Place an order or enter your Order ID / Token above to track live status.</p>
        <a href="<?= e(app_url('menu.php')) ?>" class="btn btn-canteen">Order Now</a>
      </div>
    <?php else: ?>
      <!-- Live Ready Alert Banner (PDF Page 7) -->
      <div id="readyToastBanner" class="p-3 rounded-4 mb-3 text-white shadow <?= $order['order_status'] === 'ready' ? '' : 'd-none' ?>" style="background:var(--ec-espresso-dark);">
        <div class="small text-warning fw-bold">E-Canteen | Live Alert</div>
        <div class="fw-semibold" id="readyToastText">
          Your order <?= e($order['order_code']) ?> is ready! Collect it with token <?= e($order['collection_token'] ?: '-') ?>.
        </div>
      </div>

      <div class="ec-panel p-0 overflow-hidden">
        <div class="px-4 py-3 fw-bold d-flex justify-content-between align-items-center" style="background:var(--ec-espresso); color:var(--ec-bg);">
          <span>Order <?= e($order['order_code']) ?></span>
          <a href="<?= e(app_url('receipt.php?order_id=' . $order['id'])) ?>" class="text-white small text-decoration-underline">View Receipt</a>
        </div>

        <div class="p-4">
          <?php $isOrderTableMode = ($order['service_mode'] === 'table_service'); ?>
          <!-- Table Number or Collection Token Box -->
          <?php if ($isOrderTableMode): ?>
            <div class="text-center mb-3">
              <div class="small text-muted fw-semibold mb-1">TABLE SERVICE</div>
              <div class="d-inline-block px-5 py-3 rounded-4 fw-bold fs-2" style="background:var(--ec-espresso); color:#fff;">
                Table <?= e($order['table_number'] ?: '-') ?>
              </div>
              <div class="small text-muted fst-italic mt-1">Food will be served directly to your table</div>
            </div>
          <?php else: ?>
            <div class="text-center mb-3">
              <div class="small text-muted fw-semibold mb-1">TOKEN</div>
              <div id="tokenBox" class="d-inline-block px-5 py-3 rounded-4 fw-bold fs-2"
                   style="background:<?= $order['collection_token'] ? 'var(--ec-espresso)' : 'var(--ec-surface-soft)' ?>; color:<?= $order['collection_token'] ? 'var(--ec-bg)' : 'var(--ec-muted)' ?>;">
                <?= e($order['collection_token'] ?: '---') ?>
              </div>
              <div class="small text-muted fst-italic mt-1" id="tokenHint">
                <?= $order['collection_token'] ? 'Show this token at the counter' : 'Token is generated when food is ready' ?>
              </div>
            </div>
          <?php endif; ?>

          <!-- Estimated Time -->
          <div id="estTimeBox" class="p-2 px-3 rounded-3 text-center mb-4" style="background:var(--ec-surface-soft); border:1px solid var(--ec-peach);">
            <div class="small text-muted">Estimated time</div>
            <div class="fw-bold" style="color:var(--ec-espresso);" id="estTimeVal">
              about <?= (int)($order['estimated_prep_min'] ?: 5) ?> min
            </div>
          </div>

          <!-- Cancelled / Rejected Alert -->
          <div id="terminalErrorBox" class="alert alert-danger rounded-3 <?= in_array($order['order_status'], ['cancelled','rejected','refund_requested','refunded'], true) ? '' : 'd-none' ?>">
            <strong>Status: <?= e(order_status_label($order['order_status'])) ?></strong>
            <div class="small"><?= e($order['rejection_reason'] ?: ($order['cancellation_reason'] ?: 'Order closed.')) ?></div>
          </div>

          <!-- 4-Step Vertical Progress Tracker -->
          <ul class="ec-step-list mb-4" id="statusSteps">
            <li class="ec-step-item" data-step="confirmed">
              <div class="ec-step-circle"><i class="bi bi-check-lg"></i></div>
              <div>
                <div class="fw-semibold">Confirmed</div>
                <small class="text-muted">Payment received (Demo)</small>
              </div>
            </li>
            <li class="ec-step-item" data-step="preparing">
              <div class="ec-step-circle"><i class="bi bi-fire"></i></div>
              <div>
                <div class="fw-semibold">Preparing</div>
                <small class="text-muted">Kitchen is cooking</small>
              </div>
            </li>
            <li class="ec-step-item" data-step="ready">
              <div class="ec-step-circle"><i class="bi bi-bell"></i></div>
              <div>
                <div class="fw-semibold">Ready</div>
                <small class="text-muted"><?= $isOrderTableMode ? 'Ready to be served' : 'Collect at counter' ?></small>
              </div>
            </li>
            <li class="ec-step-item" data-step="done">
              <div class="ec-step-circle"><i class="bi bi-bag-check"></i></div>
              <div>
                <div class="fw-semibold"><?= $isOrderTableMode ? 'Served' : 'Collected' ?></div>
                <small class="text-muted">Enjoy your meal!</small>
              </div>
            </li>
          </ul>

          <div class="d-flex justify-content-between align-items-center pt-3 border-top small text-muted">
            <span><i class="bi bi-arrow-repeat"></i> Auto-refreshing live</span>
            <?php if (is_student_or_staff() && in_array($order['order_status'], ['confirmed','accepted','preparing'], true)): ?>
              <button type="button" class="btn btn-sm btn-outline-danger rounded-pill" onclick="cancelThisOrder(<?= (int)$order['id'] ?>)">Cancel / Request Refund</button>
            <?php endif; ?>
          </div>
        </div>
      </div>
    <?php endif; ?>
  </div>
</main>

<?php if ($order): ?>
<script>
let lastStatus = <?= json_encode($order['order_status']) ?>;
const orderId = <?= (int)$order['id'] ?>;

function applyStepTracker(status) {
  const norm = status === 'accepted' ? 'preparing' : ((status === 'collected' || status === 'served') ? 'done' : status);
  const orderFlow = ['confirmed', 'preparing', 'ready', 'done'];
  const idx = orderFlow.indexOf(norm);

  document.querySelectorAll('#statusSteps .ec-step-item').forEach((li, i) => {
    li.classList.remove('done', 'current');
    if (idx === -1) return;
    if (i < idx || (norm === 'done' && i === idx)) {
      li.classList.add('done');
    } else if (i === idx) {
      li.classList.add('current');
    }
  });
}

async function pollOrderStatus() {
  const res = await EC.api('api/order_api.php?action=status&order_id=' + orderId);
  if (!res.ok || !res.order) return;
  const o = res.order;
  applyStepTracker(o.order_status);

  const tb = document.getElementById('tokenBox');
  if (tb && o.collection_token) {
    tb.textContent = o.collection_token;
    tb.style.background = 'var(--ec-espresso)';
    tb.style.color = 'var(--ec-bg)';
    const th = document.getElementById('tokenHint');
    if (th) th.textContent = 'Show this token at the counter';
  }
  if (o.estimated_prep_min) {
    document.getElementById('estTimeVal').textContent = 'about ' + o.estimated_prep_min + ' min';
  }
  if (o.order_status === 'ready') {
    document.getElementById('readyToastBanner').classList.remove('d-none');
    const msg = o.service_mode === 'table_service'
      ? `Your order ${o.order_code} for Table ${o.table_number || ''} is ready to be served!`
      : `Your order ${o.order_code} is ready! Collect it with token ${o.collection_token}.`;
    document.getElementById('readyToastText').textContent = msg;
    if (lastStatus !== 'ready') {
      EC.toast(msg, 'success');
    }
  }
  if (['cancelled','rejected','refund_requested','refunded'].includes(o.order_status)) {
    document.getElementById('terminalErrorBox').classList.remove('d-none');
  }
  lastStatus = o.order_status;
}

async function cancelThisOrder(oid) {
  if (!confirm('Are you sure you want to cancel or request a demo refund for this order?')) return;
  const res = await EC.api('api/order_api.php?action=cancel', {
    method: 'POST',
    body: { order_id: oid, reason: 'Customer requested cancellation' }
  });
  if (res.ok) {
    EC.toast('Order updated: ' + res.status, 'info');
    pollOrderStatus();
  } else {
    EC.toast(res.error || 'Unable to cancel', 'error');
  }
}

document.addEventListener('DOMContentLoaded', () => {
  applyStepTracker(lastStatus);
  setInterval(pollOrderStatus, 4000);
});
</script>
<?php endif; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

