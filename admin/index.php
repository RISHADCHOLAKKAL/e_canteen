<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../services/InventoryService.php';
require_once __DIR__ . '/../services/NotificationService.php';
require_once __DIR__ . '/../services/TableService.php';
require_role(['admin']);

$serviceMode = TableService::getServiceMode();
$tableStats = db_fetch_one("SELECT SUM(CASE WHEN status='available' AND is_active=1 THEN 1 ELSE 0 END) AS avail, SUM(CASE WHEN status='occupied' AND is_active=1 THEN 1 ELSE 0 END) AS occ FROM canteen_tables");

$todayStats = db_fetch_one(
    "SELECT COALESCE(SUM(CASE WHEN payment_status='paid' AND order_status NOT IN ('cancelled','rejected') THEN total_amount ELSE 0 END), 0) AS today_sales,
            COUNT(*) AS today_orders
     FROM orders WHERE DATE(created_at) = CURDATE()"
);
$overallStats = db_fetch_one(
    "SELECT COALESCE(SUM(CASE WHEN payment_status='paid' AND order_status NOT IN ('cancelled','rejected') THEN total_amount ELSE 0 END), 0) AS total_revenue,
            COUNT(*) AS total_orders,
            SUM(CASE WHEN order_status IN ('pending','confirmed','accepted','preparing','ready') THEN 1 ELSE 0 END) AS pending_orders,
            SUM(CASE WHEN order_status = 'collected' THEN 1 ELSE 0 END) AS completed_orders,
            SUM(CASE WHEN order_status IN ('cancelled','rejected') THEN 1 ELSE 0 END) AS cancelled_orders,
            COALESCE(AVG(CASE WHEN payment_status='paid' THEN total_amount END), 0) AS avg_order_val,
            SUM(CASE WHEN customer_role = 'guest' THEN 1 ELSE 0 END) AS guest_orders
     FROM orders"
);
$userCounts = db_fetch_one(
    "SELECT SUM(CASE WHEN user_type='student' THEN 1 ELSE 0 END) AS students,
            SUM(CASE WHEN user_type='staff' THEN 1 ELSE 0 END) AS staff
     FROM users WHERE is_active = 1"
);

$lowStockFood = db_fetch_all("SELECT id, name, stock_qty FROM food_items WHERE stock_qty <= min_stock_alert ORDER BY stock_qty ASC");
$lowStockIng = InventoryService::getLowStockItems();
$lowStockTotal = count($lowStockIng);

// Last 7 days sales for Chart.js (PDF Page 10)
$weeklySales = db_fetch_all(
    "SELECT DATE_FORMAT(created_at, '%a') AS day_lbl, DATE(created_at) AS dt,
            COALESCE(SUM(CASE WHEN payment_status='paid' AND order_status NOT IN ('cancelled','rejected') THEN total_amount ELSE 0 END), 0) AS sales
     FROM orders
     WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
     GROUP BY DATE(created_at)
     ORDER BY DATE(created_at) ASC"
);

$catPerf = db_fetch_all(
    "SELECT c.name, COALESCE(SUM(oi.line_total), 0) AS rev
     FROM categories c
     LEFT JOIN food_items f ON f.category_id = c.id
     LEFT JOIN order_items oi ON oi.food_item_id = f.id
     LEFT JOIN orders o ON o.id = oi.order_id AND o.payment_status='paid' AND o.order_status NOT IN ('cancelled','rejected')
     GROUP BY c.id, c.name ORDER BY rev DESC"
);

$peakHours = db_fetch_all(
    "SELECT HOUR(created_at) AS hr, COUNT(*) AS cnt
     FROM orders WHERE payment_status='paid'
     GROUP BY HOUR(created_at) ORDER BY hr ASC"
);

$specialId = resolve_todays_special_id();
$todaysSpecial = $specialId ? db_fetch_one("SELECT * FROM food_items WHERE id = ?", [$specialId]) : null;
$allFoods = db_fetch_all("SELECT id, name FROM food_items ORDER BY name ASC");

$recentOrders = db_fetch_all(
    "SELECT o.*, COALESCE(u.name, CONCAT('Guest: ', o.guest_name), 'Guest') AS customer_display, ct.table_number
     FROM orders o LEFT JOIN users u ON u.id = o.user_id LEFT JOIN canteen_tables ct ON ct.id = o.table_id
     ORDER BY o.created_at DESC LIMIT 8"
);

$popularFoods = db_fetch_all(
    "SELECT f.name, COALESCE(SUM(oi.quantity), 0) AS sold_qty
     FROM food_items f
     LEFT JOIN order_items oi ON oi.food_item_id = f.id
     GROUP BY f.id, f.name ORDER BY sold_qty DESC LIMIT 5"
);

$pageTitle = 'Admin Dashboard';
$adminActive = 'dashboard';
require_once __DIR__ . '/../includes/admin_sidebar.php';
?>
<!-- 4 Primary KPI Cards (PDF Page 10) -->
<div class="row g-3 mb-4">
  <div class="col-6 col-xl-3">
    <div class="ec-kpi-card ec-kpi-green h-100">
      <div class="small text-muted">Today's Sales</div>
      <div class="fs-3 fw-bold text-success"><?= e(money($todayStats['today_sales'])) ?></div>
      <small class="text-muted">Total Rev: <?= e(money($overallStats['total_revenue'])) ?></small>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="ec-kpi-card ec-kpi-blue h-100">
      <div class="small text-muted">Orders Today</div>
      <div class="fs-3 fw-bold" style="color:var(--ec-espresso);"><?= (int)$todayStats['today_orders'] ?></div>
      <small class="text-muted">All-time: <?= (int)$overallStats['total_orders'] ?> (AOV <?= e(money($overallStats['avg_order_val'])) ?>)</small>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="ec-kpi-card ec-kpi-amber h-100">
      <div class="small text-muted">Pending Orders</div>
      <div class="fs-3 fw-bold" style="color:var(--ec-secondary);"><?= (int)$overallStats['pending_orders'] ?></div>
      <small class="text-muted">Completed: <?= (int)$overallStats['completed_orders'] ?> · Cancelled: <?= (int)$overallStats['cancelled_orders'] ?></small>
    </div>
  </div>
  <div class="col-6 col-xl-3">
    <div class="ec-kpi-card ec-kpi-red h-100">
      <div class="small text-danger fw-semibold">Low Stock Items</div>
      <div class="fs-3 fw-bold text-danger"><?= $lowStockTotal ?></div>
      <small class="text-danger"><a href="<?= e(app_url('admin/inventory.php')) ?>" class="text-danger text-decoration-underline">Restock early &rarr;</a></small>
    </div>
  </div>
</div>

<!-- Secondary Metrics Strip + Quick Actions -->
<div class="ec-panel mb-4 py-3">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div class="d-flex flex-wrap gap-3 small">
      <span><strong>Students:</strong> <?= (int)($userCounts['students'] ?? 0) ?></span>
      <span><strong>Staff:</strong> <?= (int)($userCounts['staff'] ?? 0) ?></span>
      <span><strong>Mode:</strong> <span class="badge <?= $serviceMode === 'table_service' ? 'ec-badge-chocolate' : 'ec-badge-sage' ?>"><?= $serviceMode === 'table_service' ? 'Table Service' : 'Self-Service' ?></span></span>
      <span><strong>Tables:</strong> <?= (int)($tableStats['avail'] ?? 0) ?> free / <?= (int)($tableStats['occ'] ?? 0) ?> occupied</span>
      <span><strong>Top Items:</strong> <?= e(implode(', ', array_column($popularFoods, 'name'))) ?></span>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a href="<?= e(app_url('admin/tables.php')) ?>" class="btn btn-sm btn-espresso">Tables &amp; Mode</a>
      <a href="<?= e(app_url('admin/menu.php')) ?>" class="btn btn-sm btn-canteen">+ Add Food</a>
      <a href="<?= e(app_url('admin/inventory.php')) ?>" class="btn btn-sm btn-outline-espresso">+ Inventory</a>
      <a href="<?= e(app_url('admin/reports.php')) ?>" class="btn btn-sm btn-outline-espresso">Reports</a>
    </div>
  </div>
</div>

<!-- Charts Row + Today's Special (PDF Page 10) -->
<div class="row g-4 mb-4">
  <div class="col-lg-8">
    <div class="ec-panel h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0" style="color:var(--ec-espresso);">Sales This Week (Rs.)</h6>
        <a href="<?= e(app_url('admin/reports.php')) ?>" class="small text-decoration-underline">Full Reports</a>
      </div>
      <canvas id="weeklySalesChart" height="125"></canvas>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="ec-panel h-100 d-flex flex-column justify-content-between">
      <div>
        <div class="small fw-bold mb-2" style="color:var(--ec-caramel);">Today's Special</div>
        <?php if ($todaysSpecial): ?>
          <div class="d-flex align-items-center gap-3 mb-3">
            <img src="<?= e(app_url($todaysSpecial['image_path'])) ?>" width="68" height="68" class="rounded-3 p-1" style="background:var(--ec-surface-soft);object-fit:contain;" alt="Special">
            <div>
              <h5 class="font-serif fw-bold mb-1"><?= e($todaysSpecial['name']) ?></h5>
              <div class="fw-bold text-success"><?= e(money($todaysSpecial['student_price'])) ?> <small class="text-muted fw-normal">(Normal <?= e(money($todaysSpecial['normal_price'])) ?>)</small></div>
            </div>
          </div>
        <?php endif; ?>
      </div>
      <div>
        <button type="button" class="btn btn-canteen w-100 mb-2" data-bs-toggle="modal" data-bs-target="#changeSpecialModal">CHANGE SPECIAL</button>
        <div class="text-center small text-muted fst-italic">Auto-synced from <a href="<?= e(app_url('admin/weekly_menu.php')) ?>">Weekly Menu</a></div>
      </div>
    </div>
  </div>
</div>

<!-- Category Performance & Peak Ordering Hours -->
<div class="row g-4 mb-4">
  <div class="col-lg-6">
    <div class="ec-panel">
      <h6 class="fw-bold mb-3" style="color:var(--ec-espresso);">Category Performance (Revenue)</h6>
      <canvas id="catPerfChart" height="150"></canvas>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="ec-panel">
      <h6 class="fw-bold mb-3" style="color:var(--ec-espresso);">Peak Ordering Hours</h6>
      <canvas id="peakHoursChart" height="150"></canvas>
    </div>
  </div>
</div>

<!-- Recent Orders Table (PDF Page 10) -->
<div class="ec-panel">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h6 class="fw-bold mb-0" style="color:var(--ec-espresso);">Recent Orders</h6>
    <a href="<?= e(app_url('admin/orders.php')) ?>" class="btn btn-sm btn-outline-espresso">Manage All Orders</a>
  </div>
  <div class="table-responsive">
    <table class="ec-table">
      <thead><tr><th>Order ID</th><th>Customer</th><th>Mode / Table</th><th>Amount</th><th>Time</th><th>Status</th></tr></thead>
      <tbody>
        <?php foreach ($recentOrders as $ro): ?>
          <tr>
            <td class="fw-bold"><?= e($ro['order_code']) ?></td>
            <td><?= e($ro['customer_display']) ?> (<?= e(ucfirst($ro['customer_role'])) ?>)</td>
            <td class="small"><?= $ro['service_mode'] === 'table_service' ? 'Table ' . e($ro['table_number'] ?: '-') : 'Self-Service' ?></td>
            <td class="fw-semibold"><?= e(money($ro['total_amount'])) ?></td>
            <td class="small"><?= date('d M, h:i A', strtotime($ro['created_at'])) ?></td>
            <td><span class="badge-status <?= e(order_status_badge_class($ro['order_status'])) ?>"><?= e(order_status_label($ro['order_status'])) ?></span></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Change Today's Special Modal -->
<div class="modal fade" id="changeSpecialModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content rounded-4">
      <div class="modal-header"><h5 class="modal-title fw-bold">Override Today's Special</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <label class="form-label small">Select dish for Today's Special</label>
        <select id="overrideSpecialSelect" class="form-select">
          <?php foreach ($allFoods as $af): ?>
            <option value="<?= (int)$af['id'] ?>" <?= ($todaysSpecial && (int)$todaysSpecial['id'] === (int)$af['id']) ? 'selected' : '' ?>><?= e($af['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-canteen" onclick="saveSpecialOverride()">Update Special</button></div>
    </div>
  </div>
</div>

<script>
new Chart(document.getElementById('weeklySalesChart'), {
  type: 'bar',
  data: {
    labels: <?= json_encode(array_column($weeklySales, 'day_lbl')) ?>,
    datasets: [{
      label: 'Sales (Rs.)',
      data: <?= json_encode(array_map('floatval', array_column($weeklySales, 'sales'))) ?>,
      backgroundColor: '#6B3922',
      borderRadius: 8
    }]
  },
  options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
});

new Chart(document.getElementById('catPerfChart'), {
  type: 'doughnut',
  data: {
    labels: <?= json_encode(array_column($catPerf, 'name')) ?>,
    datasets: [{
      data: <?= json_encode(array_map('floatval', array_column($catPerf, 'rev'))) ?>,
      backgroundColor: ['#4A210F', '#A87550', '#3E6B48', '#EFCBB4', '#6B3922']
    }]
  }
});

new Chart(document.getElementById('peakHoursChart'), {
  type: 'line',
  data: {
    labels: <?= json_encode(array_map(fn($r) => sprintf('%02d:00', $r['hr']), $peakHours)) ?>,
    datasets: [{
      label: 'Orders',
      data: <?= json_encode(array_map('intval', array_column($peakHours, 'cnt'))) ?>,
      borderColor: '#4A210F',
      backgroundColor: 'rgba(168, 117, 80, 0.22)',
      fill: true,
      tension: 0.3
    }]
  }
});

async function saveSpecialOverride() {
  const foodId = document.getElementById('overrideSpecialSelect').value;
  const res = await EC.api('api/admin_api.php?action=set_todays_special', { method: 'POST', body: { food_item_id: foodId } });
  if (res.ok) location.reload();
  else EC.toast(res.error || 'Failed', 'error');
}
</script>
</div></div></div>
<?php $hideFooter = true; require_once __DIR__ . '/../includes/footer.php'; ?>

