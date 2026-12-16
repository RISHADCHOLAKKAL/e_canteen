<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/services/OrderService.php';
require_once __DIR__ . '/services/TableService.php';
ensure_guest_session();
require_role(['student_staff', 'guest', 'admin', 'kitchen']);

$globalMode = TableService::getServiceMode();
$serviceMode = TableService::getCustomerOrderMode();
$selectedTable = $serviceMode === 'table_service' ? TableService::getSessionTable() : null;
if ($serviceMode === 'table_service' && !$selectedTable) {
    flash_set('warning', 'Please select an available table (or scan a table QR code) before paying.');
    header('Location: ' . app_url('cart.php'));
    exit;
}

$cart = $_SESSION['cart'] ?? [];
$cartItems = [];
foreach ($cart as $fid => $qty) {
    if ((int)$qty > 0) $cartItems[] = ['food_item_id' => (int)$fid, 'quantity' => (int)$qty];
}
if (empty($cartItems)) {
    flash_set('warning', 'Your cart is empty. Add items before checking out.');
    header('Location: ' . app_url('menu.php'));
    exit;
}

$summary = OrderService::calculateSummary($cartItems, [], is_student_or_staff(), $_SESSION['cart_coupon'] ?? null);
if (!$summary['ok']) {
    flash_set('error', $summary['error']);
    header('Location: ' . app_url('cart.php'));
    exit;
}

$pageTitle = 'Demo Payment';
$activeNav = 'cart';
$extraScripts = ['assets/js/payment.js'];
require_once __DIR__ . '/includes/header.php';
?>
<main class="container py-4">
  <div class="mx-auto" style="max-width:520px;">
    <div class="ec-panel p-0 overflow-hidden">
      <div class="px-4 py-3 fw-bold d-flex justify-content-between align-items-center" style="background:var(--ec-espresso); color:var(--ec-bg);">
        <span>Payment</span>
        <a href="<?= e(app_url('cart.php')) ?>" class="text-white small text-decoration-underline">Edit Cart</a>
      </div>
      <div class="p-4">
        <!-- Clear Demo Mode Banner (PDF Page 6 + Prompt Rule) -->
        <div class="p-3 rounded-3 mb-4 small fw-semibold" style="background:var(--ec-amber-soft); border:1.5px solid #FFCC80; color:#8D4E00;">
          <i class="bi bi-info-circle-fill me-1"></i> DEMO MODE: No real money is charged. This academic payment screen simulates UPI, Card, and Wallet verification.
        </div>

        <div class="text-center mb-4">
          <div class="small text-muted">Amount to pay</div>
          <div class="display-6 fw-bold" style="color:var(--ec-espresso);"><?= e(money($summary['total_amount'])) ?></div>
          <small class="text-muted"><?= (int)$summary['total_qty'] ?> items · Est. prep ~<?= (int)$summary['estimated_prep_min'] ?> min</small>
          <div class="mt-2">
            <?php if ($serviceMode === 'table_service' && $selectedTable): ?>
              <span class="badge ec-badge-chocolate rounded-pill px-3 py-2">Table Service · Table <?= e($selectedTable['table_number']) ?></span>
            <?php else: ?>
              <span class="badge ec-badge-sage rounded-pill px-3 py-2">Self-Service · Counter Token</span>
            <?php endif; ?>
          </div>
        </div>

        <div id="paymentErrorBox" class="alert alert-danger rounded-3 small d-none"></div>

        <form id="demoPaymentForm">
          <input type="hidden" id="idempotencyKey" value="">
          <input type="hidden" id="selectedTableIdInput" value="<?= (int)($selectedTable['id'] ?? 0) ?>">
          <input type="hidden" id="orderServiceModeInput" value="<?= e($serviceMode) ?>">

          <div class="d-flex flex-column gap-2 mb-3">
            <label class="p-3 rounded-3 border d-flex align-items-center gap-3" style="cursor:pointer; border-color:var(--ec-caramel)!important; background:var(--ec-bg-warm);">
              <input class="form-check-input mt-0" type="radio" name="payment_method" value="upi_demo" checked>
              <div class="flex-grow-1">
                <div class="fw-semibold">UPI (demo)</div>
                <small class="text-muted">Simulated GPay / PhonePe / Campus UPI</small>
              </div>
              <i class="bi bi-qr-code-scan fs-4 text-warning"></i>
            </label>

            <label class="p-3 rounded-3 border d-flex align-items-center gap-3" style="cursor:pointer;">
              <input class="form-check-input mt-0" type="radio" name="payment_method" value="card_demo">
              <div class="flex-grow-1">
                <div class="fw-semibold">Card (demo)</div>
                <small class="text-muted">Simulated Debit / Credit Card gateway</small>
              </div>
              <i class="bi bi-credit-card fs-4 text-secondary"></i>
            </label>

            <label class="p-3 rounded-3 border d-flex align-items-center gap-3" style="cursor:pointer;">
              <input class="form-check-input mt-0" type="radio" name="payment_method" value="wallet_demo">
              <div class="flex-grow-1">
                <div class="fw-semibold">Wallet (demo)</div>
                <small class="text-muted">Simulated Campus Smart Wallet</small>
              </div>
              <i class="bi bi-wallet2 fs-4 text-secondary"></i>
            </label>

            <label class="p-3 rounded-3 border d-flex align-items-center gap-3" style="cursor:pointer;">
              <input class="form-check-input mt-0" type="radio" name="payment_method" value="cash_counter">
              <div class="flex-grow-1">
                <div class="fw-semibold">Counter Demo Receipt</div>
                <small class="text-muted">Simulated counter slip verification</small>
              </div>
              <i class="bi bi-cash-coin fs-4 text-secondary"></i>
            </label>
          </div>

          <?php if (is_guest()): ?>
          <div class="p-3 rounded-3 mb-3 border" style="background:#FFF8EE; border-color:var(--ec-peach)!important;">
            <label for="guestNameInput" class="form-label small fw-bold mb-1" style="color:var(--ec-espresso);">
              <i class="bi bi-person-badge me-1"></i> Guest Name (Order &amp; Demo Payment Under) *
            </label>
            <input type="text" id="guestNameInput" class="form-control rounded-3" minlength="2" maxlength="60" required
                   placeholder="Enter your name" value="<?= current_user_name() !== 'Guest' ? e(current_user_name()) : '' ?>">
            <small class="text-muted">No login or registration required — your receipt and token will be issued under this name.</small>
          </div>
          <?php endif; ?>

          <div class="mb-3">
            <label class="form-label small fw-semibold">Kitchen Note (Optional)</label>
            <input type="text" id="orderNotesInput" class="form-control rounded-3" placeholder="e.g. Less spicy, pack separately">
          </div>

          <div class="form-check form-switch mb-4 small text-muted">
            <input class="form-check-input" type="checkbox" id="simulateFailureChk">
            <label class="form-check-label" for="simulateFailureChk">Simulate Failed Payment (for testing failed-payment handling)</label>
          </div>

          <button type="submit" id="demoPayBtn" class="btn btn-success-pill w-100 fs-6">
            PAY <?= e(money($summary['total_amount'])) ?>
          </button>
        </form>
      </div>
    </div>
  </div>
</main>

<!-- Processing Spinner Modal (PDF Page 6) -->
<div class="modal fade" id="processingModal" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <div class="modal-content rounded-4 text-center p-4">
      <div class="spinner-border text-warning mx-auto mb-3" role="status"></div>
      <h6 class="fw-bold mb-1">Processing Demo Payment...</h6>
      <small class="text-muted">Verifying transaction &amp; reserving kitchen slot</small>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

