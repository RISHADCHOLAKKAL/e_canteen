<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../services/NotificationService.php';
require_role(['admin']);

$coupons = db_fetch_all("SELECT * FROM coupons ORDER BY id DESC");
$combos = db_fetch_all("SELECT * FROM combo_offers ORDER BY id DESC");
$foods = db_fetch_all("SELECT id, name, student_price FROM food_items ORDER BY name ASC");

$pageTitle = 'Coupons & Combo Deals';
$adminActive = 'offers';
require_once __DIR__ . '/../includes/admin_sidebar.php';
?>
<div class="row g-4">
  <div class="col-lg-6">
    <div class="ec-panel mb-4">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="font-serif fw-bold mb-0">Discount Coupons</h5>
        <button class="btn btn-sm btn-canteen" data-bs-toggle="modal" data-bs-target="#couponModal">+ New Coupon</button>
      </div>
      <div class="table-responsive">
        <table class="ec-table">
          <thead><tr><th>Code</th><th>Discount</th><th>Min Order</th><th>Audience</th><th>Used</th></tr></thead>
          <tbody>
            <?php foreach ($coupons as $c): ?>
              <tr>
                <td class="fw-bold"><?= e($c['code']) ?></td>
                <td><?= $c['discount_type'] === 'percent' ? (float)$c['discount_value'] . '%' : e(money($c['discount_value'])) ?></td>
                <td><?= e(money($c['min_order_amount'])) ?></td>
                <td><?= (int)$c['student_only'] ? 'Student/Staff' : 'All Users' ?></td>
                <td><?= (int)$c['used_count'] ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="ec-panel">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="font-serif fw-bold mb-0">Combo Offers</h5>
        <button class="btn btn-sm btn-espresso" data-bs-toggle="modal" data-bs-target="#comboModal">+ Create Combo</button>
      </div>
      <div class="table-responsive">
        <table class="ec-table">
          <thead><tr><th>Combo Name</th><th>Combo Price</th><th>Save</th><th>Source</th><th>Status</th></tr></thead>
          <tbody>
            <?php foreach ($combos as $cb): ?>
              <tr>
                <td class="fw-semibold"><?= e($cb['name']) ?></td>
                <td class="text-success fw-bold"><?= e(money($cb['combo_price'])) ?></td>
                <td><?= e(money($cb['discount_amount'])) ?></td>
                <td><span class="badge text-bg-light border"><?= e($cb['source']) ?></span></td>
                <td><span class="badge <?= $cb['status'] === 'approved' ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= e(strtoupper($cb['status'])) ?></span></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- New Coupon Modal -->
<div class="modal fade" id="couponModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content rounded-4" id="couponForm">
      <div class="modal-header"><h5 class="modal-title fw-bold">Create / Update Coupon</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body row g-2">
        <div class="col-5"><label class="form-label small">Code</label><input name="code" class="form-control" placeholder="CAMPUS20" required></div>
        <div class="col-7"><label class="form-label small">Title</label><input name="title" class="form-control" required></div>
        <div class="col-4"><label class="form-label small">Type</label><select name="discount_type" class="form-select"><option value="flat">Flat Rs.</option><option value="percent">Percent %</option></select></div>
        <div class="col-4"><label class="form-label small">Value</label><input name="discount_value" type="number" step="0.01" class="form-control" value="10" required></div>
        <div class="col-4"><label class="form-label small">Min Order</label><input name="min_order_amount" type="number" step="0.01" class="form-control" value="50"></div>
        <div class="col-6"><label class="form-label small">Valid Days</label><input name="valid_days" type="number" class="form-control" value="30"></div>
        <div class="col-6 d-flex align-items-end"><label class="form-check"><input type="checkbox" name="student_only" value="1" class="form-check-input" checked> Student/Staff Only</label></div>
      </div>
      <div class="modal-footer"><button type="submit" class="btn btn-canteen">Save Coupon</button></div>
    </form>
  </div>
</div>

<!-- Create Combo Modal -->
<div class="modal fade" id="comboModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content rounded-4" id="comboForm">
      <div class="modal-header"><h5 class="modal-title fw-bold">Create Combo Deal</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body row g-2">
        <div class="col-12"><label class="form-label small">Combo Name</label><input name="name" class="form-control" placeholder="e.g. Parotta + Tea" required></div>
        <div class="col-6"><label class="form-label small">Dish 1</label><select name="food_1" class="form-select"><?php foreach ($foods as $f): ?><option value="<?= (int)$f['id'] ?>"><?= e($f['name']) ?> (<?= e(money($f['student_price'])) ?>)</option><?php endforeach; ?></select></div>
        <div class="col-6"><label class="form-label small">Dish 2</label><select name="food_2" class="form-select"><?php foreach ($foods as $f): ?><option value="<?= (int)$f['id'] ?>"><?= e($f['name']) ?> (<?= e(money($f['student_price'])) ?>)</option><?php endforeach; ?></select></div>
        <div class="col-12"><label class="form-label small">Combo Discount (Rs.)</label><input name="discount_amount" type="number" step="0.5" class="form-control" value="5" required></div>
      </div>
      <div class="modal-footer"><button type="submit" class="btn btn-espresso">Publish Combo</button></div>
    </form>
  </div>
</div>

<script>
document.getElementById('couponForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const data = Object.fromEntries(new FormData(e.target).entries());
  data.student_only = e.target.querySelector('[name="student_only"]').checked ? 1 : 0;
  const res = await EC.api('api/admin_api.php?action=save_coupon', { method: 'POST', body: data });
  if (res.ok) location.reload();
  else EC.toast(res.error || 'Error', 'error');
});

document.getElementById('comboForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const res = await EC.api('api/admin_api.php?action=save_combo', { method: 'POST', body: Object.fromEntries(new FormData(e.target).entries()) });
  if (res.ok) location.reload();
  else EC.toast(res.error || 'Error', 'error');
});
</script>
</div></div></div>
<?php $hideFooter = true; require_once __DIR__ . '/../includes/footer.php'; ?>

