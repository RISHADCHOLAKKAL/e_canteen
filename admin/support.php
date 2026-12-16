<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../services/NotificationService.php';
require_role(['admin']);

$complaints = db_fetch_all(
    "SELECT c.*, COALESCE(u.name, c.guest_name, 'Guest') AS author_name, o.order_code
     FROM complaints c LEFT JOIN users u ON u.id=c.user_id LEFT JOIN orders o ON o.id=c.order_id
     WHERE c.entry_type = 'complaint'
     ORDER BY (c.status='open') DESC, c.created_at DESC"
);
$feedbacks = db_fetch_all(
    "SELECT c.*, COALESCE(u.name, c.guest_name, 'Guest') AS author_name
     FROM complaints c LEFT JOIN users u ON u.id=c.user_id
     WHERE c.entry_type = 'feedback'
     ORDER BY c.created_at DESC LIMIT 25"
);
$reviews = db_fetch_all(
    "SELECT r.*, r.description AS comment, f.name AS food_name, COALESCE(u.name, r.guest_name, 'Guest') AS author_name
     FROM complaints r JOIN food_items f ON f.id=r.food_item_id LEFT JOIN users u ON u.id=r.user_id
     WHERE r.entry_type = 'review'
     ORDER BY r.created_at DESC LIMIT 25"
);

$pageTitle = 'Complaints, Feedback & Reviews';
$adminActive = 'support';
require_once __DIR__ . '/../includes/admin_sidebar.php';
?>
<div class="ec-panel mb-4">
  <h5 class="font-serif fw-bold mb-3">Customer Complaints</h5>
  <?php if (empty($complaints)): ?>
    <p class="small text-muted mb-0">No complaints submitted.</p>
  <?php else: ?>
    <div class="table-responsive">
      <table class="ec-table">
        <thead><tr><th>Customer</th><th>Order</th><th>Category</th><th>Subject &amp; Details</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>
          <?php foreach ($complaints as $c): ?>
            <tr>
              <td class="fw-semibold"><?= e($c['author_name']) ?></td>
              <td><?= e($c['order_code'] ?: '-') ?></td>
              <td><?= e(str_replace('_', ' ', $c['category'])) ?></td>
              <td class="small">
                <strong><?= e($c['subject']) ?></strong>
                <div class="text-muted"><?= e($c['description']) ?></div>
                <?php if ($c['admin_response']): ?><div class="text-success mt-1">Reply: <?= e($c['admin_response']) ?></div><?php endif; ?>
              </td>
              <td><span class="badge text-bg-light border"><?= e(strtoupper($c['status'])) ?></span></td>
              <td>
                <button type="button" class="btn btn-sm btn-canteen" onclick="respondComplaint(<?= (int)$c['id'] ?>, '<?= e($c['status']) ?>')">Respond</button>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<div class="row g-4">
  <div class="col-lg-6">
    <div class="ec-panel h-100">
      <h5 class="font-serif fw-bold mb-3">Recent Canteen Feedback</h5>
      <?php foreach ($feedbacks as $fb): ?>
        <div class="p-3 rounded-3 mb-2" style="background:var(--ec-surface-soft);">
          <div class="d-flex justify-content-between small fw-bold">
            <span><?= e($fb['author_name']) ?></span>
            <span class="text-warning">Overall: <?= (int)($fb['rating'] ?? 5) ?>/5</span>
          </div>
          <div class="small text-muted"><?= e($fb['subject']) ?></div>
          <p class="small mb-0 mt-1"><?= e($fb['description']) ?></p>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="ec-panel h-100">
      <h5 class="font-serif fw-bold mb-3">Dish Reviews</h5>
      <?php foreach ($reviews as $rv): ?>
        <div class="p-3 rounded-3 mb-2" style="background:var(--ec-surface-soft);">
          <div class="d-flex justify-content-between small fw-bold">
            <span><?= e($rv['food_name']) ?> — <?= e($rv['author_name']) ?></span>
            <span class="text-warning"><?= str_repeat('★', (int)$rv['rating']) ?></span>
          </div>
          <p class="small mb-0 mt-1"><?= e($rv['comment']) ?></p>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<script>
async function respondComplaint(id, curStatus) {
  const reply = prompt('Enter admin response for the customer:');
  if (reply === null) return;
  const res = await EC.api('api/admin_api.php?action=respond_complaint', {
    method: 'POST',
    body: { id, status: 'resolved', admin_response: reply }
  });
  if (res.ok) location.reload();
  else EC.toast(res.error || 'Error', 'error');
}
</script>
</div></div></div>
<?php $hideFooter = true; require_once __DIR__ . '/../includes/footer.php'; ?>

