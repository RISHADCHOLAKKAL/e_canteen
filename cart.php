<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/services/TableService.php';
ensure_guest_session();
require_role(['student_staff', 'guest', 'admin', 'kitchen']);

$serviceMode = TableService::getServiceMode();
$isBothMode = ($serviceMode === 'both');
$customerOrderMode = TableService::getCustomerOrderMode();
$isTableService = ($customerOrderMode === 'table_service');
$allowsTables = TableService::allowsTableSelection();
$selectedTable = $isTableService ? TableService::getSessionTable() : null;
$selectableTables = $allowsTables ? TableService::getCustomerSelectableTables() : [];

$coupons = db_fetch_all(
    "SELECT code, title, discount_type, discount_value, min_order_amount, student_only
     FROM coupons WHERE is_active = 1 AND NOW() BETWEEN valid_from AND valid_to"
);

$pageTitle = 'My Cart';
$activeNav = 'cart';
$extraScripts = ['assets/js/cart.js'];
require_once __DIR__ . '/includes/header.php';
?>
<main class="container py-4">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <div>
      <h2 class="ec-section-title mb-1">My Cart</h2>
      <p class="ec-section-sub mb-0">
        Review your dishes, apply coupons &amp; proceed to demo checkout.
        <?php if (is_guest()): ?>
          <span class="badge rounded-pill ms-1" style="background:var(--ec-amber-soft);color:var(--ec-espresso);">Ordering as Guest: <?= e(current_user_name()) ?></span>
        <?php endif; ?>
      </p>
    </div>
    <a href="<?= e(app_url('menu.php')) ?>" class="btn btn-outline-espresso btn-sm"><i class="bi bi-arrow-left"></i> Add More Items</a>
  </div>

  <div class="row g-4">
    <div class="col-lg-7">
      <div class="ec-panel" id="cartItemsContainer">
        <div class="text-center py-4 text-muted">Loading cart...</div>
      </div>

      <!-- Available Coupons -->
      <?php if (!empty($coupons)): ?>
      <div class="ec-panel mt-3">
        <h6 class="fw-bold mb-2" style="color:var(--ec-espresso);"><i class="bi bi-ticket-perforated text-warning me-1"></i> Available Campus Coupons</h6>
        <div class="d-flex flex-wrap gap-2">
          <?php foreach ($coupons as $cp):
            if ((int)$cp['student_only'] === 1 && !is_student_or_staff()) continue;
          ?>
            <button type="button" class="btn btn-sm btn-outline-espresso" onclick="applyCouponQuick('<?= e($cp['code']) ?>')">
              <strong><?= e($cp['code']) ?></strong> · <?= e($cp['title']) ?> (Min <?= e(money($cp['min_order_amount'])) ?>)
            </button>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>
    </div>

    <div class="col-lg-5">
      <div class="ec-panel">
        <h5 class="font-serif fw-bold mb-3" style="color:var(--ec-espresso);">Order Summary</h5>

        <!-- Coupon Code Input -->
        <div class="input-group mb-3">
          <input type="text" id="couponInput" class="form-control rounded-start-3" placeholder="Enter coupon code (e.g. CAMPUS10)">
          <button type="button" class="btn btn-espresso rounded-end-3" onclick="applyCouponFromInput()">Apply</button>
        </div>

        <div id="cartSummaryRows" class="small d-flex flex-column gap-2 mb-3">
          <div class="d-flex justify-content-between"><span>Item total</span><strong id="sumNormal">Rs.0</strong></div>
        </div>

        <div class="p-2 px-3 rounded-3 mb-3 small d-flex justify-content-between align-items-center" style="background:var(--ec-surface-soft);">
          <span><i class="bi bi-clock me-1"></i> Estimated prep time</span>
          <strong id="sumPrepTime">0 min</strong>
        </div>

        <?php if ($isBothMode): ?>
          <div class="p-3 rounded-3 mb-3 border" style="background:#FBF3EB; border-color:var(--ec-border)!important;">
            <label class="form-label small fw-bold mb-2" style="color:var(--ec-espresso);">
              <i class="bi bi-sliders me-1"></i> Choose Service Option
            </label>
            <div class="d-flex gap-2 mb-2">
              <button type="button" class="btn btn-sm flex-fill <?= !$isTableService ? 'btn-espresso' : 'btn-outline-espresso' ?>" onclick="setCartOrderMode('self_service')">
                <i class="bi bi-upc-scan me-1"></i> Self-Service
              </button>
              <button type="button" class="btn btn-sm flex-fill <?= $isTableService ? 'btn-espresso' : 'btn-outline-espresso' ?>" onclick="setCartOrderMode('table_service')">
                <i class="bi bi-grid-3x3-gap me-1"></i> Table Service
              </button>
            </div>
            <?php if ($isTableService): ?>
              <select id="cartTableSelect" class="form-select form-select-sm rounded-3 mt-2" onchange="selectCartTable(this.value)">
                <option value="0">-- Choose an available table --</option>
                <?php foreach ($selectableTables as $tbl):
                  $isMine = $selectedTable && (int)$selectedTable['id'] === (int)$tbl['id'];
                  $isOcc = ($tbl['status'] === 'occupied' && !$isMine);
                ?>
                  <option value="<?= (int)$tbl['id'] ?>" <?= $isMine ? 'selected' : '' ?> <?= $isOcc ? 'disabled' : '' ?>>
                    <?= e($tbl['table_number']) ?> (<?= (int)$tbl['capacity'] ?> seats)<?= $isOcc ? ' - Occupied' : '' ?>
                  </option>
                <?php endforeach; ?>
              </select>
            <?php else: ?>
              <div class="small text-success fw-semibold mt-1"><i class="bi bi-upc-scan me-1"></i> Digital counter token generated when ready</div>
            <?php endif; ?>
          </div>
        <?php elseif ($isTableService): ?>
          <div class="p-3 rounded-3 mb-3 border" style="background:#FBF3EB; border-color:var(--ec-border)!important;">
            <label class="form-label small fw-bold mb-1" style="color:var(--ec-espresso);">
              <i class="bi bi-grid-3x3-gap me-1"></i> Table Service · Select Table *
            </label>
            <select id="cartTableSelect" class="form-select form-select-sm rounded-3" onchange="selectCartTable(this.value)">
              <option value="0">-- Choose an available table --</option>
              <?php foreach ($selectableTables as $tbl):
                $isMine = $selectedTable && (int)$selectedTable['id'] === (int)$tbl['id'];
                $isOcc = ($tbl['status'] === 'occupied' && !$isMine);
              ?>
                <option value="<?= (int)$tbl['id'] ?>" <?= $isMine ? 'selected' : '' ?> <?= $isOcc ? 'disabled' : '' ?>>
                  <?= e($tbl['table_number']) ?> (<?= (int)$tbl['capacity'] ?> seats)<?= $isOcc ? ' - Occupied' : '' ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php else: ?>
          <div class="p-2 px-3 rounded-3 mb-3 small text-success fw-semibold" style="background:var(--ec-green-soft);">
            <i class="bi bi-upc-scan me-1"></i> Self-Service: Digital counter token generated when ready
          </div>
        <?php endif; ?>

        <div class="d-flex justify-content-between align-items-center py-2 border-top mb-3">
          <span class="fw-bold fs-6">TOTAL AMOUNT</span>
          <span class="fw-bold fs-4" style="color:var(--ec-espresso);" id="sumTotal">Rs.0</span>
        </div>

        <a href="<?= e(app_url('payment.php')) ?>" id="proceedPayBtn" class="btn btn-success-pill w-100 d-flex align-items-center justify-content-center disabled">
          PAY Rs.0
        </a>
        <div class="text-center mt-2">
          <button type="button" class="btn btn-link btn-sm text-danger text-decoration-none" onclick="clearFullCart()">Clear Cart</button>
        </div>
      </div>
    </div>
  </div>
</main>

<script>
window.renderCartPage = function(res) {
  const container = document.getElementById('cartItemsContainer');
  const summaryRows = document.getElementById('cartSummaryRows');
  const payBtn = document.getElementById('proceedPayBtn');
  const couponInput = document.getElementById('couponInput');

  if (res.coupon_code && couponInput) {
    couponInput.value = res.coupon_code;
  }

  if (res.empty || !res.items || !res.items.length) {
    container.innerHTML = `
      <div class="text-center py-5">
        <i class="bi bi-cart-x fs-1 text-muted"></i>
        <h5 class="font-serif mt-2">Your cart is empty</h5>
        <p class="small text-muted mb-3">Add fresh meals, snacks or combos from the menu.</p>
        <a href="${EC.url('menu.php')}" class="btn btn-canteen">Browse Menu</a>
      </div>`;
    summaryRows.innerHTML = `<div class="d-flex justify-content-between"><span>Item total</span><strong>Rs.0</strong></div>`;
    document.getElementById('sumTotal').textContent = 'Rs.0';
    document.getElementById('sumPrepTime').textContent = '0 min';
    payBtn.textContent = 'PAY Rs.0';
    payBtn.classList.add('disabled');
    payBtn.style.background = '#B0BEC5';
    return;
  }

  container.innerHTML = res.items.map(it => `
    <div class="d-flex align-items-center justify-content-between gap-3 py-3 border-bottom" style="border-color:#F2E4D8!important;">
      <div class="d-flex align-items-center gap-3 min-w-0">
        <img src="${EC.url(it.image_path)}" alt="${EC.escapeHtml(it.name)}" width="58" height="58" class="rounded-3 p-1" style="background:var(--ec-surface-soft);object-fit:contain;">
        <div class="min-w-0">
          <div class="fw-semibold text-truncate" style="color:var(--ec-espresso);">${EC.escapeHtml(it.name)}</div>
          <div class="small text-muted">${EC.money(it.discount_unit_price)} each · Left: ${it.stock_qty}</div>
          <div class="ec-qty-stepper mt-1">
            <button type="button" class="ec-qty-btn" style="width:32px;height:32px;" onclick="ECCart.update(${it.food_item_id}, -1)">-</button>
            <span class="ec-qty-val">${it.quantity}</span>
            <button type="button" class="ec-qty-btn" style="width:32px;height:32px;" onclick="ECCart.update(${it.food_item_id}, 1)">+</button>
          </div>
        </div>
      </div>
      <div class="text-end flex-shrink-0">
        <div class="fw-bold" style="color:var(--ec-espresso);">${EC.money(it.line_total)}</div>
        <button type="button" class="btn btn-link btn-sm text-danger p-0 text-decoration-none" onclick="ECCart.update(${it.food_item_id}, 0, 0)">Remove</button>
      </div>
    </div>
  `).join('');

  let rowsHtml = `<div class="d-flex justify-content-between"><span>Item total (Normal price)</span><span>${EC.money(res.subtotal_normal)}</span></div>`;
  if (Number(res.role_discount) > 0) {
    rowsHtml += `<div class="d-flex justify-content-between text-success fw-semibold"><span>You saved (Student/Staff price)</span><span>-${EC.money(res.role_discount)}</span></div>`;
  }
  if (Number(res.combo_discount) > 0) {
    rowsHtml += `<div class="d-flex justify-content-between text-success fw-semibold"><span>Combo Savings</span><span>-${EC.money(res.combo_discount)}</span></div>`;
  }
  if (Number(res.coupon_discount) > 0) {
    rowsHtml += `<div class="d-flex justify-content-between text-success fw-semibold"><span>Coupon (${EC.escapeHtml(res.coupon_code)}) <a href="#" onclick="ECCart.applyCoupon('');return false;" class="text-danger ms-1">[x]</a></span><span>-${EC.money(res.coupon_discount)}</span></div>`;
  }
  if (Number(res.tax_amount) > 0) {
    rowsHtml += `<div class="d-flex justify-content-between"><span>Tax (${res.tax_rate}%)</span><span>${EC.money(res.tax_amount)}</span></div>`;
  }
  summaryRows.innerHTML = rowsHtml;

  document.getElementById('sumTotal').textContent = EC.money(res.total_amount);
  document.getElementById('sumPrepTime').textContent = 'about ' + res.estimated_prep_min + ' min';
  payBtn.textContent = 'PAY ' + EC.money(res.total_amount);
  payBtn.classList.remove('disabled');
  payBtn.style.background = '';
};

async function selectCartTable(tid) {
  const res = await EC.api('api/tables_api.php?action=select_table', { method: 'POST', body: { table_id: Number(tid) } });
  if (!res.ok) EC.toast(res.error || 'Could not select table', 'error');
  else if (!res.cleared) EC.toast('Table ' + res.table.table_number + ' selected!', 'success');
}

async function setCartOrderMode(mode) {
  const res = await EC.api('api/tables_api.php?action=set_customer_mode', { method: 'POST', body: { service_mode: mode } });
  if (res.ok) location.reload();
  else EC.toast(res.error || 'Could not switch service option', 'error');
}

function applyCouponFromInput() {
  const code = document.getElementById('couponInput').value.trim();
  ECCart.applyCoupon(code);
}
function applyCouponQuick(code) {
  document.getElementById('couponInput').value = code;
  ECCart.applyCoupon(code);
}
async function clearFullCart() {
  const res = await EC.api('api/cart_api.php?action=clear', { method: 'POST', body: {} });
  if (res.ok) {
    ECCart.applyState(res);
    EC.toast('Cart cleared', 'info');
  }
}
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

