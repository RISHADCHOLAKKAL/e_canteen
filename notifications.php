<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/services/NotificationService.php';
require_role(['student_staff', 'guest', 'admin', 'kitchen']);

$notifs = NotificationService::getForCurrentUser(50);

$pageTitle = 'Notifications';
$activeNav = 'notifications';
require_once __DIR__ . '/includes/header.php';
?>
<main class="container py-4">
  <div class="mx-auto" style="max-width:720px;">
    <div class="d-flex justify-content-between align-items-center mb-4">
      <div>
        <h2 class="ec-section-title mb-1">Notifications</h2>
        <p class="ec-section-sub mb-0">Order updates, ready alerts, low-stock warnings &amp; campus offers.</p>
      </div>
      <button type="button" class="btn btn-outline-espresso btn-sm" onclick="markAllRead()">Mark All Read</button>
    </div>

    <?php if (empty($notifs)): ?>
      <div class="ec-panel text-center py-5">
        <i class="bi bi-bell-slash fs-1 text-muted"></i>
        <h5 class="font-serif mt-2">All caught up!</h5>
        <p class="small text-muted mb-0">No notifications right now.</p>
      </div>
    <?php else: ?>
      <div class="d-flex flex-column gap-2">
        <?php foreach ($notifs as $n): ?>
          <div class="ec-panel py-3 <?= (int)$n['is_read'] === 0 ? 'border-2' : '' ?>" style="<?= (int)$n['is_read'] === 0 ? 'border-color:var(--ec-caramel)!important; background:var(--ec-bg-warm);' : '' ?>" id="notif-<?= (int)$n['id'] ?>">
            <div class="d-flex justify-content-between align-items-start gap-2">
              <div>
                <div class="fw-bold" style="color:var(--ec-espresso);">
                  <?php if ((int)$n['is_read'] === 0): ?><span class="badge ec-badge-chocolate me-1">NEW</span><?php endif; ?>
                  <?= e($n['title']) ?>
                </div>
                <div class="small text-muted mt-1"><?= e($n['message']) ?></div>
                <small class="text-muted"><?= date('d M Y, h:i A', strtotime($n['created_at'])) ?></small>
              </div>
              <div class="d-flex gap-2 flex-shrink-0">
                <?php if ($n['link_url']): ?>
                  <a href="<?= e(app_url($n['link_url'])) ?>" class="btn btn-sm btn-canteen">Open</a>
                <?php endif; ?>
                <?php if ((int)$n['is_read'] === 0): ?>
                  <button type="button" class="btn btn-sm btn-outline-espresso" onclick="markOneRead(<?= (int)$n['id'] ?>)">Read</button>
                <?php endif; ?>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</main>

<script>
async function markOneRead(id) {
  const res = await EC.api('api/customer_api.php?action=mark_notif_read', { method: 'POST', body: { id } });
  if (res.ok) {
    EC.updateBadges(undefined, res.unread);
    location.reload();
  }
}
async function markAllRead() {
  const res = await EC.api('api/customer_api.php?action=mark_all_notifs_read', { method: 'POST', body: {} });
  if (res.ok) {
    EC.updateBadges(undefined, 0);
    location.reload();
  }
}
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

