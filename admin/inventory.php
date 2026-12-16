<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../services/InventoryService.php';
require_once __DIR__ . '/../services/NotificationService.php';

require_role(['admin']);

$ingredients = db_fetch_all(
    "SELECT *
     FROM ingredients
     ORDER BY (current_stock <= min_stock_level) DESC, name ASC"
);
$lowStock = InventoryService::getLowStockItems();
$expiring = InventoryService::getExpiringSoon(5);
$transactions = db_fetch_all(
    "SELECT t.*, ing.name AS ingredient_name, ing.unit, u.name AS actor_name
     FROM inventory_transactions t
     JOIN ingredients ing ON ing.id = t.ingredient_id
     LEFT JOIN users u ON u.id = t.created_by
     WHERE t.ingredient_id IS NOT NULL
     ORDER BY t.created_at DESC LIMIT 30"
);
$wastage = db_fetch_all(
    "SELECT w.*, w.notes AS reason, f.name AS food_name
     FROM inventory_transactions w
     JOIN food_items f ON f.id = w.food_item_id
     WHERE w.transaction_type = 'daily_wastage'
     ORDER BY w.record_date DESC, w.wastage_pct DESC LIMIT 30"
);
$foods = db_fetch_all("SELECT id, name FROM food_items ORDER BY name ASC");

$pageTitle = 'Inventory & Wastage Management';
$adminActive = 'inventory';
require_once __DIR__ . '/../includes/admin_sidebar.php';
?>
<div class="row g-3 mb-4">
  <div class="col-md-4">
    <div class="ec-kpi-card ec-kpi-blue">
      <div class="small text-muted">Total Ingredients</div>
      <div class="fs-3 fw-bold"><?= count($ingredients) ?></div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="ec-kpi-card ec-kpi-red">
      <div class="small text-danger fw-semibold">Low Stock Alerts</div>
      <div class="fs-3 fw-bold text-danger"><?= count($lowStock) ?></div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="ec-kpi-card ec-kpi-amber">
      <div class="small text-warning-emphasis fw-semibold">Expiring Within 5 Days</div>
      <div class="fs-3 fw-bold" style="color:var(--ec-amber);"><?= count($expiring) ?></div>
    </div>
  </div>
</div>

<div class="d-flex flex-wrap gap-2 mb-4">
  <button type="button" class="btn btn-canteen btn-sm" data-bs-toggle="modal" data-bs-target="#addIngredientModal">+ Add Ingredient</button>
  <button type="button" class="btn btn-espresso btn-sm" data-bs-toggle="modal" data-bs-target="#adjustStockModal">Stock In / Out Adjustment</button>
  <button type="button" class="btn btn-outline-espresso btn-sm" data-bs-toggle="modal" data-bs-target="#recordWastageModal">Record Daily Wastage</button>
</div>

<ul class="nav nav-pills gap-2 mb-3">
  <li class="nav-item"><button class="ec-chip active" data-bs-toggle="pill" data-bs-target="#tabStock">Raw Material Stock</button></li>
  <li class="nav-item"><button class="ec-chip" data-bs-toggle="pill" data-bs-target="#tabTx">Stock Adjustment History</button></li>
  <li class="nav-item"><button class="ec-chip" data-bs-toggle="pill" data-bs-target="#tabWaste">Wastage Records</button></li>
</ul>

<div class="tab-content">
  <div class="tab-pane fade show active" id="tabStock">
    <div class="ec-panel">
      <div class="table-responsive">
        <table class="ec-table">
          <thead>
            <tr><th>Ingredient</th><th>Current Stock</th><th>Min Level</th><th>Unit Cost</th><th>Expiry Date</th><th>Status</th><th>Action</th></tr>
          </thead>
          <tbody>
            <?php foreach ($ingredients as $ing):
              $isLow = (float)$ing['current_stock'] <= (float)$ing['min_stock_level'];
              $isExp = $ing['expiry_date'] && strtotime($ing['expiry_date']) <= strtotime('+5 days');
            ?>
              <tr>
                <td class="fw-semibold"><?= e($ing['name']) ?></td>
                <td class="<?= $isLow ? 'text-danger fw-bold' : '' ?>"><?= number_format((float)$ing['current_stock'], 2) . ' ' . e($ing['unit']) ?></td>
                <td><?= number_format((float)$ing['min_stock_level'], 2) . ' ' . e($ing['unit']) ?></td>
                <td><?= e(money_dec($ing['cost_per_unit'])) ?>/<?= e($ing['unit']) ?></td>
                <td class="<?= $isExp ? 'text-danger fw-semibold' : '' ?>"><?= e($ing['expiry_date'] ?: '-') ?></td>
                <td>
                  <?php if ($isLow): ?><span class="badge text-bg-danger">LOW STOCK</span>
                  <?php elseif ($isExp): ?><span class="badge text-bg-warning">EXPIRING</span>
                  <?php else: ?><span class="badge text-bg-success">OK</span><?php endif; ?>
                </td>
                <td>
                  <button type="button" class="btn btn-sm btn-outline-espresso" onclick="openQuickAdjust(<?= (int)$ing['id'] ?>)">Adjust</button>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="tab-pane fade" id="tabTx">
    <div class="ec-panel">
      <div class="table-responsive">
        <table class="ec-table">
          <thead>
            <tr><th>Date</th><th>Ingredient</th><th>Type</th><th>Change</th><th>Balance After</th><th>Notes</th></tr>
          </thead>
          <tbody>
            <?php foreach ($transactions as $t): ?>
              <tr>
                <td class="small"><?= date('d M, h:i A', strtotime($t['created_at'])) ?></td>
                <td class="fw-semibold"><?= e($t['ingredient_name']) ?></td>
                <td><span class="badge text-bg-light border"><?= e($t['transaction_type']) ?></span></td>
                <td class="<?= (float)$t['quantity_change'] >= 0 ? 'text-success' : 'text-danger' ?> fw-semibold">
                  <?= ((float)$t['quantity_change'] >= 0 ? '+' : '') . number_format((float)$t['quantity_change'], 2) . ' ' . e($t['unit']) ?>
                </td>
                <td><?= number_format((float)$t['balance_after'], 2) . ' ' . e($t['unit']) ?></td>
                <td class="small text-muted"><?= e($t['notes']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="tab-pane fade" id="tabWaste">
    <div class="ec-panel">
      <div class="table-responsive">
        <table class="ec-table">
          <thead>
            <tr><th>Date</th><th>Food Item</th><th>Prepared</th><th>Sold</th><th>Unsold</th><th>Wastage %</th><th>Est. Loss</th><th>Reason</th></tr>
          </thead>
          <tbody>
            <?php foreach ($wastage as $w): ?>
              <tr>
                <td><?= e($w['record_date']) ?></td>
                <td class="fw-semibold"><?= e($w['food_name']) ?></td>
                <td><?= (int)$w['prepared_qty'] ?></td>
                <td><?= (int)$w['sold_qty'] ?></td>
                <td class="text-danger fw-bold"><?= (int)$w['unsold_qty'] ?></td>
                <td><span class="badge <?= (float)$w['wastage_pct'] > 10 ? 'text-bg-danger' : 'text-bg-warning' ?>"><?= number_format((float)$w['wastage_pct'], 1) ?>%</span></td>
                <td><?= e(money($w['estimated_loss'])) ?></td>
                <td class="small text-muted"><?= e($w['reason']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- Add Ingredient Modal -->
<div class="modal fade" id="addIngredientModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content rounded-4" id="addIngredientForm">
      <div class="modal-header"><h5 class="modal-title fw-bold">Add Ingredient</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body row g-2">
        <div class="col-8"><label class="form-label small">Name</label><input name="name" class="form-control" required></div>
        <div class="col-4"><label class="form-label small">Unit</label><select name="unit" class="form-select"><option value="g">g</option><option value="kg">kg</option><option value="ml">ml</option><option value="l">l</option><option value="pcs">pcs</option></select></div>
        <div class="col-4"><label class="form-label small">Initial Stock</label><input name="initial_stock" type="number" step="0.01" class="form-control" value="500"></div>
        <div class="col-4"><label class="form-label small">Min Alert</label><input name="min_stock_level" type="number" step="0.01" class="form-control" value="100"></div>
        <div class="col-4"><label class="form-label small">Cost / Unit</label><input name="cost_per_unit" type="number" step="0.001" class="form-control" value="0.05"></div>
        <div class="col-12"><label class="form-label small">Expiry Date</label><input name="expiry_date" type="date" class="form-control"></div>
      </div>
      <div class="modal-footer"><button type="submit" class="btn btn-canteen">Save Ingredient</button></div>
    </form>
  </div>
</div>

<!-- Adjust Stock Modal -->
<div class="modal fade" id="adjustStockModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content rounded-4" id="adjustStockForm">
      <div class="modal-header"><h5 class="modal-title fw-bold">Stock In / Out Adjustment</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body row g-2">
        <div class="col-12">
          <label class="form-label small">Ingredient</label>
          <select name="ingredient_id" id="adjIngSelect" class="form-select" required>
            <?php foreach ($ingredients as $ing): ?>
              <option value="<?= (int)$ing['id'] ?>"><?= e($ing['name']) ?> (<?= number_format((float)$ing['current_stock'], 1) . e($ing['unit']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6">
          <label class="form-label small">Type</label>
          <select name="transaction_type" class="form-select">
            <option value="stock_in">Stock In (+)</option>
            <option value="stock_out">Stock Out (-)</option>
            <option value="wastage">Wastage (-)</option>
            <option value="expired">Expired (-)</option>
          </select>
        </div>
        <div class="col-6"><label class="form-label small">Quantity</label><input name="quantity" type="number" step="0.01" min="0.01" class="form-control" required></div>
        <div class="col-12"><label class="form-label small">Notes</label><input name="notes" class="form-control" placeholder="Reason or batch note"></div>
      </div>
      <div class="modal-footer"><button type="submit" class="btn btn-espresso">Apply Adjustment</button></div>
    </form>
  </div>
</div>

<!-- Record Wastage Modal -->
<div class="modal fade" id="recordWastageModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content rounded-4" id="recordWastageForm">
      <div class="modal-header"><h5 class="modal-title fw-bold">Record Daily Wastage</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body row g-2">
        <div class="col-8"><label class="form-label small">Food Item</label><select name="food_item_id" class="form-select"><?php foreach ($foods as $f): ?><option value="<?= (int)$f['id'] ?>"><?= e($f['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-4"><label class="form-label small">Date</label><input name="record_date" type="date" class="form-control" value="<?= date('Y-m-d') ?>"></div>
        <div class="col-6"><label class="form-label small">Prepared Qty</label><input name="prepared_qty" type="number" min="1" class="form-control" value="30" required></div>
        <div class="col-6"><label class="form-label small">Sold Qty</label><input name="sold_qty" type="number" min="0" class="form-control" value="26" required></div>
        <div class="col-12"><label class="form-label small">Reason</label><input name="reason" class="form-control" value="End of day unsold"></div>
      </div>
      <div class="modal-footer"><button type="submit" class="btn btn-canteen">Save Wastage</button></div>
    </form>
  </div>
</div>

<script>
function openQuickAdjust(ingId) {
  document.getElementById('adjIngSelect').value = ingId;
  new bootstrap.Modal(document.getElementById('adjustStockModal')).show();
}

document.getElementById('addIngredientForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const data = Object.fromEntries(new FormData(e.target).entries());
  const res = await EC.api('api/inventory_api.php?action=add_ingredient', { method: 'POST', body: data });
  if (res.ok) location.reload();
  else EC.toast(res.error || 'Error', 'error');
});

document.getElementById('adjustStockForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const data = Object.fromEntries(new FormData(e.target).entries());
  const res = await EC.api('api/inventory_api.php?action=adjust_stock', { method: 'POST', body: data });
  if (res.ok) location.reload();
  else EC.toast(res.error || 'Error', 'error');
});

document.getElementById('recordWastageForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const data = Object.fromEntries(new FormData(e.target).entries());
  const res = await EC.api('api/inventory_api.php?action=record_wastage', { method: 'POST', body: data });
  if (res.ok) location.reload();
  else EC.toast(res.error || 'Error', 'error');
});
</script>
</div></div></div>
<?php $hideFooter = true; require_once __DIR__ . '/../includes/footer.php'; ?>

