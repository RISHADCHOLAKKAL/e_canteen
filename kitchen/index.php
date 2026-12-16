<?php
require_once __DIR__ . '/../includes/auth.php';
require_role(['kitchen', 'admin']);

$pageTitle = 'Kitchen Dashboard';
$hideNavbar = true;
$hideFooter = true;
$extraScripts = ['assets/js/kitchen.js'];
require_once __DIR__ . '/../includes/header.php';
?>
<header class="ec-kitchen-topbar">
  <div class="container-fluid d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div class="d-flex align-items-center gap-3">
      <img src="<?= e(app_url('assets/images/logo.svg')) ?>" width="36" height="36" class="rounded-3" alt="EC">
      <div>
        <h5 class="mb-0 fw-bold text-white">Kitchen Dashboard</h5>
        <small class="text-white-50">Live Preparation &amp; Token Queue</small>
      </div>
    </div>
    <div class="d-flex align-items-center flex-wrap gap-2">
      <span class="badge rounded-pill px-3 py-2 text-bg-light" id="kitchenServiceModeBadge">MODE: LOADING...</span>
      <button type="button" id="toggleSoundBtn" class="btn btn-sm btn-outline-light rounded-pill px-3">
        <i class="bi bi-volume-up"></i> Sound ON
      </button>
      <a href="<?= e(app_url('kitchen/inventory.php')) ?>" class="btn btn-sm btn-outline-warning rounded-pill px-3">
        <i class="bi bi-box-seam"></i> Ingredient Stock
      </a>
      <span class="text-white-50 small ms-2"><?= e(current_user_name()) ?> (Kitchen Staff)</span>
      <span class="badge rounded-pill" style="background:var(--ec-caramel);" id="kitchenBellCount">0</span>
      <?php if (is_admin()): ?>
        <a href="<?= e(app_url('admin/index.php')) ?>" class="btn btn-sm btn-light rounded-pill">Admin</a>
      <?php endif; ?>
      <a href="<?= e(app_url('logout.php')) ?>" class="btn btn-sm btn-danger rounded-pill px-3">Logout</a>
    </div>
  </div>
</header>

<main class="container-fluid py-3 px-3 px-lg-4">
  <!-- Top Status Counters + Incoming Alert Popup (PDF Page 9) -->
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div class="d-flex flex-wrap gap-2">
      <span class="badge rounded-pill px-3 py-2 fs-6 ec-badge-chocolate" id="statNew">New: 0</span>
      <span class="badge rounded-pill px-3 py-2 fs-6" style="background:var(--ec-secondary);color:var(--ec-bg);" id="statPrep">Preparing: 0</span>
      <span class="badge rounded-pill px-3 py-2 fs-6" style="background:var(--ec-green);color:#fff;" id="statReady">Ready: 0</span>
      <span class="badge rounded-pill px-3 py-2 fs-6 ec-badge-caramel" id="statAvg">Avg prep time: 5 min</span>
      <span class="badge rounded-pill px-3 py-2 fs-6 ec-badge-terracotta d-none" id="delayedAlertBadge">0 Delayed!</span>
      <span class="badge rounded-pill px-3 py-2 fs-6 ec-badge-amber d-none" id="lowStockAlertBadge">0 Low Stock</span>
    </div>

    <div id="newOrderAlertBox" class="d-none px-3 py-2 rounded-3 shadow-sm" style="background:var(--ec-green-soft); border:1.5px solid var(--ec-green); color:#1B5E20;"></div>
  </div>

  <!-- Live Table Status & Clearing Panel (Visible ONLY in Table Service Mode) -->
  <div id="kitchenTablesPanel" class="ec-panel mb-3 d-none">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
      <div>
        <h6 class="fw-bold mb-0" style="color:var(--ec-espresso);"><i class="bi bi-grid-3x3-gap me-1"></i> Live Dining Tables (Table Service Mode)</h6>
        <small class="text-muted">Occupied tables are locked for other customers. Mark a table empty after collecting plates &amp; cleaning.</small>
      </div>
      <div id="kitchenTablesSummary" class="d-flex gap-2 small"></div>
    </div>
    <div id="kitchenTablesGrid" class="row row-cols-2 row-cols-sm-3 row-cols-md-4 row-cols-xl-6 g-2"></div>
  </div>

  <!-- 3-Column Live Kanban Board (PDF Page 9) -->
  <div class="row g-3 mb-4">
    <div class="col-lg-4">
      <div class="ec-kanban-col">
        <div class="ec-kanban-head col-new">NEW ORDERS (Confirmed)</div>
        <div class="p-3" id="colNewBody">
          <div class="text-center text-muted small py-5">Loading live orders...</div>
        </div>
      </div>
    </div>
    <div class="col-lg-4">
      <div class="ec-kanban-col">
        <div class="ec-kanban-head col-prep">PREPARING</div>
        <div class="p-3" id="colPrepBody"></div>
      </div>
    </div>
    <div class="col-lg-4">
      <div class="ec-kanban-col">
        <div class="ec-kanban-head col-ready">READY FOR COLLECTION</div>
        <div class="p-3" id="colReadyBody"></div>
      </div>
    </div>
  </div>

  <!-- Bottom Row: Staff Workload, Low-Stock Alerts & Completed Today -->
  <div class="row g-3">
    <div class="col-lg-4">
      <div class="ec-panel h-100">
        <h6 class="fw-bold mb-2" style="color:var(--ec-espresso);"><i class="bi bi-exclamation-triangle text-danger me-1"></i> Low-Stock Ingredient Alerts</h6>
        <div id="kitchenLowStockList" class="mb-3"></div>
        <h6 class="fw-bold mb-2" style="color:var(--ec-espresso);"><i class="bi bi-people me-1"></i> Kitchen Staff Workload</h6>
        <div id="kitchenWorkloadList" class="d-flex flex-wrap gap-2"></div>
      </div>
    </div>
    <div class="col-lg-8">
      <div class="ec-panel">
        <h6 class="fw-bold mb-3" style="color:var(--ec-espresso);">Completed &amp; Closed Today</h6>
        <div class="table-responsive">
          <table class="ec-table">
            <thead>
              <tr><th>Order</th><th>Customer</th><th>Items</th><th>Token</th><th>Status</th></tr>
            </thead>
            <tbody id="completedTodayBody"></tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</main>

<!-- Reject Order Modal -->
<div class="modal fade" id="rejectOrderModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content rounded-4">
      <div class="modal-header">
        <h5 class="modal-title fw-bold">Reject Order <span id="rejectOrderCode"></span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="rejectOrderId">
        <label class="form-label small fw-semibold">Reason for rejection (stock restored &amp; demo refund issued):</label>
        <input type="text" id="rejectReasonInput" class="form-control rounded-3" value="Ingredient temporarily out of stock">
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary rounded-pill" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-danger rounded-pill" onclick="ECKitchen.confirmReject()">Confirm Reject</button>
      </div>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

