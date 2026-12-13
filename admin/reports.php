<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../services/NotificationService.php';
require_role(['admin']);

$from = $_GET['from'] ?? date('Y-m-d', strtotime('-30 days'));
$to = $_GET['to'] ?? date('Y-m-d');
$period = $_GET['period'] ?? 'daily';
$reportType = $_GET['type'] ?? 'sales';

$summary = db_fetch_one(
    "SELECT COALESCE(SUM(CASE WHEN payment_status='paid' AND order_status NOT IN ('cancelled','rejected') THEN total_amount ELSE 0 END), 0) AS total_sales,
            COUNT(*) AS total_orders
     FROM orders WHERE DATE(created_at) BETWEEN ? AND ?",
    [$from, $to]
);
$bestSeller = db_fetch_one(
    "SELECT f.name, SUM(oi.quantity) AS q FROM order_items oi JOIN orders o ON o.id=oi.order_id JOIN food_items f ON f.id=oi.food_item_id
     WHERE o.payment_status='paid' AND o.order_status NOT IN ('cancelled','rejected') AND DATE(o.created_at) BETWEEN ? AND ?
     GROUP BY f.id, f.name ORDER BY q DESC LIMIT 1",
    [$from, $to]
);
$peakHour = db_fetch_one(
    "SELECT HOUR(created_at) AS hr, COUNT(*) AS c FROM orders WHERE payment_status='paid' AND DATE(created_at) BETWEEN ? AND ?
     GROUP BY HOUR(created_at) ORDER BY c DESC LIMIT 1",
    [$from, $to]
);
$peakWindow = $peakHour ? sprintf('%02d:00 - %02d:00', $peakHour['hr'], $peakHour['hr'] + 1) : '-';

$groupExpr = match ($period) {
    'weekly'  => "DATE_FORMAT(o.created_at, '%x-W%v')",
    'monthly' => "DATE_FORMAT(o.created_at, '%Y-%m')",
    default   => "DATE(o.created_at)",
};

$dailyRows = db_fetch_all(
    "SELECT $groupExpr AS period_lbl, COUNT(*) AS orders_cnt,
            SUM(CASE WHEN o.payment_status='paid' AND o.order_status NOT IN ('cancelled','rejected') THEN o.total_amount ELSE 0 END) AS sales
     FROM orders o
     WHERE DATE(o.created_at) BETWEEN ? AND ?
     GROUP BY period_lbl ORDER BY period_lbl DESC",
    [$from, $to]
);

$foodWise = db_fetch_all(
    "SELECT f.name, c.name AS category_name, SUM(oi.quantity) AS qty, SUM(oi.line_total) AS revenue
     FROM order_items oi JOIN orders o ON o.id=oi.order_id JOIN food_items f ON f.id=oi.food_item_id JOIN categories c ON c.id=f.category_id
     WHERE o.payment_status='paid' AND o.order_status NOT IN ('cancelled','rejected') AND DATE(o.created_at) BETWEEN ? AND ?
     GROUP BY f.id, f.name, c.name ORDER BY revenue DESC",
    [$from, $to]
);

$kitchenPerf = db_fetch_all(
    "SELECT u.name, COUNT(o.id) AS orders_prepped, ROUND(AVG(o.actual_prep_min), 1) AS avg_min
     FROM orders o JOIN users u ON u.id=o.kitchen_staff_id
     WHERE o.actual_prep_min IS NOT NULL AND DATE(o.ready_at) BETWEEN ? AND ?
     GROUP BY u.id, u.name ORDER BY orders_prepped DESC",
    [$from, $to]
);

$exportQuery = http_build_query(['from' => $from, 'to' => $to, 'period' => $period, 'type' => $reportType]);

$pageTitle = 'Sales & Analytics Reports';
$adminActive = 'reports';
require_once __DIR__ . '/../includes/admin_sidebar.php';
?>
<!-- Filter & Export Bar (PDF Page 12) -->
<form method="GET" class="ec-panel mb-4 py-3">
  <div class="row g-2 align-items-end">
    <div class="col-6 col-md-2">
      <label class="form-label small mb-1">From date</label>
      <input type="date" name="from" class="form-control form-control-sm" value="<?= e($from) ?>">
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label small mb-1">To date</label>
      <input type="date" name="to" class="form-control form-control-sm" value="<?= e($to) ?>">
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label small mb-1">Period</label>
      <select name="period" class="form-select form-select-sm">
        <option value="daily" <?= $period === 'daily' ? 'selected' : '' ?>>Daily</option>
        <option value="weekly" <?= $period === 'weekly' ? 'selected' : '' ?>>Weekly</option>
        <option value="monthly" <?= $period === 'monthly' ? 'selected' : '' ?>>Monthly</option>
      </select>
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label small mb-1">Export Scope</label>
      <select name="type" class="form-select form-select-sm">
        <option value="sales" <?= $reportType === 'sales' ? 'selected' : '' ?>>Sales Summary</option>
        <option value="food_sales" <?= $reportType === 'food_sales' ? 'selected' : '' ?>>Food-Wise Sales</option>
        <option value="inventory" <?= $reportType === 'inventory' ? 'selected' : '' ?>>Inventory Stock</option>
        <option value="wastage" <?= $reportType === 'wastage' ? 'selected' : '' ?>>Wastage</option>
        <option value="ai" <?= $reportType === 'ai' ? 'selected' : '' ?>>AI Forecasts</option>
      </select>
    </div>
    <div class="col-md-4 d-flex flex-wrap gap-2">
      <button type="submit" class="btn btn-canteen btn-sm px-3">GENERATE</button>
      <a href="<?= e(app_url('api/export_report.php?' . $exportQuery . '&format=pdf')) ?>" class="btn btn-espresso btn-sm px-3">DOWNLOAD PDF</a>
      <a href="<?= e(app_url('api/export_report.php?' . $exportQuery . '&format=excel')) ?>" class="btn btn-caramel btn-sm px-3">DOWNLOAD EXCEL</a>
    </div>
  </div>
</form>

<!-- 4 Summary Cards (PDF Page 12) -->
<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3"><div class="ec-kpi-card ec-kpi-green"><div class="small text-muted">Total Sales</div><div class="fs-4 fw-bold text-success"><?= e(money($summary['total_sales'])) ?></div></div></div>
  <div class="col-6 col-lg-3"><div class="ec-kpi-card ec-kpi-blue"><div class="small text-muted">Total Orders</div><div class="fs-4 fw-bold" style="color:var(--ec-espresso);"><?= (int)$summary['total_orders'] ?></div></div></div>
  <div class="col-6 col-lg-3"><div class="ec-kpi-card ec-kpi-amber"><div class="small text-muted">Best Seller</div><div class="fs-5 fw-bold text-truncate" style="color:var(--ec-secondary);"><?= e($bestSeller['name'] ?? '-') ?></div></div></div>
  <div class="col-6 col-lg-3"><div class="ec-kpi-card"><div class="small text-muted">Peak Hour</div><div class="fs-5 fw-bold"><?= e($peakWindow) ?></div></div></div>
</div>

<div class="row g-4">
  <div class="col-lg-6">
    <div class="ec-panel h-100">
      <h5 class="font-serif fw-bold mb-3"><?= e(ucfirst($period)) ?> Sales Breakdown</h5>
      <div class="table-responsive">
        <table class="ec-table">
          <thead><tr><th>Period</th><th>Orders</th><th>Sales</th></tr></thead>
          <tbody>
            <?php foreach ($dailyRows as $dr): ?>
              <tr>
                <td class="fw-semibold"><?= e($dr['period_lbl']) ?></td>
                <td><?= (int)$dr['orders_cnt'] ?></td>
                <td class="fw-bold text-success"><?= e(money($dr['sales'])) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="ec-panel mb-4">
      <h5 class="font-serif fw-bold mb-3">Food-Wise Sales</h5>
      <div class="table-responsive">
        <table class="ec-table">
          <thead><tr><th>Dish</th><th>Category</th><th>Qty Sold</th><th>Revenue</th></tr></thead>
          <tbody>
            <?php foreach ($foodWise as $fw): ?>
              <tr>
                <td class="fw-semibold"><?= e($fw['name']) ?></td>
                <td><?= e($fw['category_name']) ?></td>
                <td><?= (int)$fw['qty'] ?></td>
                <td class="fw-bold"><?= e(money($fw['revenue'])) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="ec-panel">
      <h5 class="font-serif fw-bold mb-3">Kitchen Staff Performance</h5>
      <div class="table-responsive">
        <table class="ec-table">
          <thead><tr><th>Kitchen Staff</th><th>Orders Prepared</th><th>Avg Prep Time</th></tr></thead>
          <tbody>
            <?php foreach ($kitchenPerf as $kp): ?>
              <tr>
                <td class="fw-semibold"><?= e($kp['name']) ?></td>
                <td><?= (int)$kp['orders_prepped'] ?></td>
                <td><?= e($kp['avg_min']) ?> min</td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
</div></div></div>
<?php $hideFooter = true; require_once __DIR__ . '/../includes/footer.php'; ?>

