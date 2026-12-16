<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../services/NotificationService.php';
require_role(['admin']);

$foods = db_fetch_all("SELECT id, name FROM food_items ORDER BY name ASC");
$foodNames = [];
foreach ($foods as $f) $foodNames[(int)$f['id']] = $f['name'];

$rows = db_fetch_all("SELECT setting_key, setting_value, description FROM system_settings WHERE setting_group = 'weekly_menu'");
$byDay = [];
foreach ($rows as $r) {
    $dayKey = str_replace('weekly_', '', $r['setting_key']);
    $byDay[$dayKey] = [
        'day_of_week' => $dayKey,
        'special_food_id' => (int)$r['setting_value'],
        'notes' => $r['description'] ?? '',
    ];
}
$daysOrder = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
$todayName = date('l');

$pageTitle = 'Weekly Menu';
$adminActive = 'weekly';
require_once __DIR__ . '/../includes/admin_sidebar.php';
?>
<div class="d-flex justify-content-between align-items-center mb-4">
  <p class="small text-muted mb-0">Configure each day's special dish. The storefront automatically highlights today's (<strong><?= e($todayName) ?></strong>) special unless manually overridden.</p>
  <button type="button" class="btn btn-success-pill px-4" onclick="saveWeeklyMenu()">SAVE WEEK MENU</button>
</div>

<div class="ec-panel">
  <div class="table-responsive">
    <table class="ec-table">
      <thead><tr><th>Day</th><th>Day's Special</th><th>Notes / Highlights</th></tr></thead>
      <tbody>
        <?php foreach ($daysOrder as $day):
          $cur = $byDay[$day] ?? null;
          $isToday = ($day === $todayName);
        ?>
          <tr class="<?= $isToday ? 'table-warning' : '' ?>" data-day="<?= e($day) ?>">
            <td class="fw-bold">
              <?= e($day) ?>
              <?php if ($isToday): ?><span class="badge rounded-pill text-bg-warning ms-1">TODAY</span><?php endif; ?>
            </td>
            <td>
              <select class="form-select form-select-sm wm-special">
                <?php foreach ($foods as $f): ?>
                  <option value="<?= (int)$f['id'] ?>" <?= ($cur && (int)$cur['special_food_id'] === (int)$f['id']) ? 'selected' : '' ?>><?= e($f['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </td>
            <td><input type="text" class="form-control form-control-sm wm-notes" value="<?= e($cur['notes'] ?? '') ?>"></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
async function saveWeeklyMenu() {
  const days = {};
  document.querySelectorAll('tr[data-day]').forEach(tr => {
    const day = tr.dataset.day;
    days[day] = {
      special_food_id: tr.querySelector('.wm-special').value,
      notes: tr.querySelector('.wm-notes').value,
    };
  });
  const res = await EC.api('api/admin_api.php?action=save_weekly_menu', { method: 'POST', body: { days } });
  if (res.ok) EC.toast(res.message, 'success');
  else EC.toast(res.error || 'Error', 'error');
}
</script>
</div></div></div>
<?php $hideFooter = true; require_once __DIR__ . '/../includes/footer.php'; ?>

