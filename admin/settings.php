<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../services/NotificationService.php';
require_once __DIR__ . '/../services/TableService.php';
require_role(['admin']);

$serviceMode = TableService::getServiceMode();

$settings = [];
foreach (db_fetch_all("SELECT * FROM system_settings") as $r) {
    $settings[$r['setting_key']] = $r['setting_value'];
}
$auditLogs = db_fetch_all(
    "SELECT n.id, n.user_id, n.target_role AS role_slug, n.title AS action, n.entity_type, n.entity_id,
            n.message AS details, n.ip_address, n.created_at, u.name AS user_name
     FROM notifications n
     LEFT JOIN users u ON u.id = n.user_id
     WHERE n.record_kind = 'audit'
     ORDER BY n.created_at DESC LIMIT 30"
);

$pageTitle = 'Settings & Audit Logs';
$adminActive = 'settings';
require_once __DIR__ . '/../includes/admin_sidebar.php';
?>
<div class="ec-panel mb-4" style="background:linear-gradient(120deg, var(--ec-bg-warm), var(--ec-surface-soft));">
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
    <div>
      <h5 class="font-serif fw-bold mb-1" style="color:var(--ec-espresso);">Canteen Service Mode</h5>
      <p class="small text-muted mb-0">
        Choose how customers receive food: <strong>Table Service</strong> (table selection / QR scan, marked Served), <strong>Self-Service</strong> (counter token, marked Collected), or <strong>Table + Self-Service</strong> (customer chooses either option at checkout). Existing orders retain their original mode.
      </p>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <button type="button" class="btn <?= $serviceMode === 'table_service' ? 'btn-espresso' : 'btn-outline-espresso' ?>"
              onclick="changeServiceMode('table_service')">
        <i class="bi bi-grid-3x3-gap me-1"></i> Table Service
      </button>
      <button type="button" class="btn <?= $serviceMode === 'self_service' ? 'btn-espresso' : 'btn-outline-espresso' ?>"
              onclick="changeServiceMode('self_service')">
        <i class="bi bi-upc-scan me-1"></i> Self-Service
      </button>
      <button type="button" class="btn <?= $serviceMode === 'both' ? 'btn-espresso' : 'btn-outline-espresso' ?>"
              onclick="changeServiceMode('both')">
        <i class="bi bi-sliders me-1"></i> Table + Self-Service
      </button>
    </div>
  </div>
</div>

<div class="row g-4 mb-4">
  <div class="col-12">
    <div class="ec-panel">
      <h5 class="font-serif fw-bold mb-3">Canteen &amp; Automation Settings</h5>
      <form id="settingsForm" class="row g-2">
        <div class="col-md-6"><label class="form-label small">Canteen Name</label><input name="canteen_name" class="form-control" value="<?= e($settings['canteen_name'] ?? '') ?>"></div>
        <div class="col-md-6"><label class="form-label small">Tagline</label><input name="canteen_tagline" class="form-control" value="<?= e($settings['canteen_tagline'] ?? '') ?>"></div>
        <div class="col-4"><label class="form-label small">Currency</label><input name="currency_symbol" class="form-control" value="<?= e($settings['currency_symbol'] ?? 'Rs.') ?>"></div>
        <div class="col-4"><label class="form-label small">Tax %</label><input name="tax_rate_percent" type="number" step="0.1" class="form-control" value="<?= e($settings['tax_rate_percent'] ?? '0') ?>"></div>
        <div class="col-4">
          <label class="form-label small">Active Season</label>
          <select name="current_season" class="form-select">
            <?php foreach (['winter','summer','monsoon','exam'] as $s): ?>
              <option value="<?= $s ?>" <?= ($settings['current_season'] ?? 'winter') === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6"><label class="form-label small">Open Time</label><input name="canteen_open_time" class="form-control" value="<?= e($settings['canteen_open_time'] ?? '08:00') ?>"></div>
        <div class="col-6"><label class="form-label small">Close Time</label><input name="canteen_close_time" class="form-control" value="<?= e($settings['canteen_close_time'] ?? '19:30') ?>"></div>
        <div class="col-12 mt-2">
          <label class="form-label small">Auto-Deduct Ingredients</label>
          <select name="auto_deduct_ingredients" class="form-select"><option value="1" <?= ($settings['auto_deduct_ingredients'] ?? '1') === '1' ? 'selected' : '' ?>>Enabled</option><option value="0" <?= ($settings['auto_deduct_ingredients'] ?? '1') === '0' ? 'selected' : '' ?>>Disabled</option></select>
        </div>
        <div class="col-12 mt-3 d-flex gap-2">
          <button type="submit" class="btn btn-canteen">Save Settings</button>
          <a href="<?= e(app_url('cron/daily_tasks.php?token=' . CRON_SECRET_TOKEN)) ?>" target="_blank" class="btn btn-outline-espresso">Run Daily Automation Now</a>
        </div>
      </form>
    </div>
  </div>
</div>

<div class="ec-panel">
  <h5 class="font-serif fw-bold mb-3">System Audit Logs</h5>
  <div class="table-responsive">
    <table class="ec-table">
      <thead><tr><th>Time</th><th>User</th><th>Role</th><th>Action</th><th>Details</th><th>IP</th></tr></thead>
      <tbody>
        <?php foreach ($auditLogs as $al): ?>
          <tr>
            <td class="small"><?= date('d M, h:i A', strtotime($al['created_at'])) ?></td>
            <td class="small fw-semibold"><?= e($al['user_name'] ?: 'Guest/System') ?></td>
            <td><span class="badge text-bg-light border"><?= e($al['role_slug']) ?></span></td>
            <td class="small fw-semibold"><?= e($al['action']) ?></td>
            <td class="small text-muted"><?= e($al['details']) ?></td>
            <td class="small"><?= e($al['ip_address']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
async function changeServiceMode(mode) {
  const labels = {
    table_service: 'Table Service (Table Selection / QR)',
    self_service: 'Self-Service (Counter Token)',
    both: 'Table Service + Self-Service (Customer Choice)'
  };
  const lbl = labels[mode] || mode;
  if (!confirm(`Change Canteen Service Mode to ${lbl}?\n\nExisting active orders will retain their original mode until completed.`)) return;
  const res = await EC.api('api/tables_api.php?action=set_service_mode', { method: 'POST', body: { service_mode: mode } });
  if (res.ok) location.reload();
  else EC.toast(res.error || 'Failed to update mode', 'error');
}

document.getElementById('settingsForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const res = await EC.api('api/admin_api.php?action=save_settings', { method: 'POST', body: Object.fromEntries(new FormData(e.target).entries()) });
  if (res.ok) EC.toast(res.message, 'success');
  else EC.toast(res.error || 'Error', 'error');
});
</script>
</div></div></div>
<?php $hideFooter = true; require_once __DIR__ . '/../includes/footer.php'; ?>

