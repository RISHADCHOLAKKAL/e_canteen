<?php
require_once __DIR__ . '/includes/auth.php';
require_role(['student_staff', 'admin']);

$user = current_user_record();
$uid = (int)$user['id'];

$monthlySpend = db_fetch_all(
    "SELECT DATE_FORMAT(created_at, '%b %d') AS day_lbl, SUM(total_amount) AS spend
     FROM orders WHERE user_id = ? AND payment_status = 'paid' AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
     GROUP BY DATE(created_at) ORDER BY DATE(created_at) ASC",
    [$uid]
);

$pageTitle = 'My Profile & Spending';
$activeNav = 'profile';
require_once __DIR__ . '/includes/header.php';
?>
<main class="container py-4">
  <div class="row g-4">
    <div class="col-lg-5">
      <div class="ec-panel mb-4">
        <div class="d-flex align-items-center gap-3 mb-3">
          <div class="rounded-circle d-flex align-items-center justify-content-center text-white fw-bold fs-4" style="width:58px;height:58px;background:var(--ec-espresso);">
            <?= e(strtoupper(substr($user['name'], 0, 1))) ?>
          </div>
          <div>
            <h4 class="font-serif fw-bold mb-0"><?= e($user['name']) ?></h4>
            <div class="small text-muted"><?= e($user['email']) ?> · <?= e(ucfirst($user['user_type'])) ?></div>
            <div class="mt-1">
              <span class="badge text-bg-light border">College ID: <?= e($user['college_id'] ?: '-') ?></span>
              <?php if ((int)$user['college_id_verified'] === 1): ?>
                <span class="badge text-bg-success"><i class="bi bi-patch-check-fill"></i> Verified</span>
              <?php else: ?>
                <span class="badge text-bg-warning">Pending Verification</span>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <form id="profileForm">
          <div class="mb-2">
            <label class="form-label small fw-semibold">Full Name</label>
            <input name="name" class="form-control rounded-3" value="<?= e($user['name']) ?>" required>
          </div>
          <div class="row g-2 mb-2">
            <div class="col-6">
              <label class="form-label small fw-semibold">Phone</label>
              <input name="phone" class="form-control rounded-3" value="<?= e($user['phone']) ?>">
            </div>
            <div class="col-6">
              <label class="form-label small fw-semibold">Department</label>
              <input name="department" class="form-control rounded-3" value="<?= e($user['department']) ?>">
            </div>
          </div>
          <div class="row g-2 mb-2">
            <div class="col-6">
              <label class="form-label small fw-semibold">Dietary Preference</label>
              <select name="dietary_preference" class="form-select rounded-3">
                <?php foreach (['all' => 'All Items', 'veg' => 'Vegetarian Only', 'non_veg' => 'Non-Veg Included', 'vegan' => 'Vegan'] as $k => $lbl): ?>
                  <option value="<?= $k ?>" <?= ($user['dietary_preference'] ?? 'all') === $k ? 'selected' : '' ?>><?= $lbl ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-6">
              <label class="form-label small fw-semibold">Spice Preference</label>
              <select name="spice_preference" class="form-select rounded-3">
                <?php foreach (['mild' => 'Mild', 'medium' => 'Medium', 'spicy' => 'Spicy'] as $k => $lbl): ?>
                  <option value="<?= $k ?>" <?= ($user['spice_preference'] ?? 'medium') === $k ? 'selected' : '' ?>><?= $lbl ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
          <button type="submit" class="btn btn-canteen w-100 mt-2">Save Profile &amp; Preferences</button>
        </form>
      </div>
    </div>

    <div class="col-lg-7">
      <!-- Spending Chart -->
      <div class="ec-panel mb-4">
        <h5 class="font-serif fw-bold mb-3">30-Day Spending Trend</h5>
        <?php if (empty($monthlySpend)): ?>
          <p class="small text-muted mb-0">No spending records in the last 30 days yet.</p>
        <?php else: ?>
          <canvas id="userSpendChart" height="160"></canvas>
        <?php endif; ?>
      </div>
    </div>
  </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
document.getElementById('profileForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const data = Object.fromEntries(new FormData(e.target).entries());
  const res = await EC.api('api/customer_api.php?action=update_profile', { method: 'POST', body: data });
  if (res.ok) EC.toast(res.message, 'success');
  else EC.toast(res.error || 'Failed', 'error');
});

<?php if (!empty($monthlySpend)): ?>
new Chart(document.getElementById('userSpendChart'), {
  type: 'bar',
  data: {
    labels: <?= json_encode(array_column($monthlySpend, 'day_lbl')) ?>,
    datasets: [{
      label: 'Spent (Rs.)',
      data: <?= json_encode(array_map('floatval', array_column($monthlySpend, 'spend'))) ?>,
      backgroundColor: '#6B3922',
      borderRadius: 6
    }]
  },
  options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
});
<?php endif; ?>
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

