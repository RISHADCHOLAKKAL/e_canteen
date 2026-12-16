<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../services/NotificationService.php';
require_role(['admin']);

$users = db_fetch_all(
    "SELECT u.*,
            CASE u.role_slug
                WHEN 'admin' THEN 'Administrator'
                WHEN 'kitchen' THEN 'Kitchen Staff'
                WHEN 'guest' THEN 'Guest'
                ELSE 'Student / Staff'
            END AS role_name,
            (SELECT COUNT(*) FROM orders o WHERE o.user_id = u.id) AS orders_count
     FROM users u
     ORDER BY FIELD(u.role_slug, 'admin','kitchen','student_staff','guest'), u.created_at DESC"
);
$guestSessions = db_fetch_all(
    "SELECT guest_name, COUNT(*) AS orders_count, SUM(total_amount) AS total_spent, MAX(created_at) AS last_order
     FROM orders WHERE customer_role = 'guest' AND guest_name IS NOT NULL
     GROUP BY guest_name ORDER BY last_order DESC LIMIT 30"
);

$pageTitle = 'Manage Users & Kitchen Staff';
$adminActive = 'users';
require_once __DIR__ . '/../includes/admin_sidebar.php';
?>
<div class="d-flex justify-content-between align-items-center mb-4">
  <p class="small text-muted mb-0">Provision Kitchen Staff &amp; Admin accounts, verify Student/Staff College IDs, and view Guest ordering activity.</p>
  <button type="button" class="btn btn-canteen" data-bs-toggle="modal" data-bs-target="#addStaffModal">+ Add Kitchen / Admin Staff</button>
</div>

<div class="ec-panel mb-4">
  <h5 class="font-serif fw-bold mb-3">Registered Users &amp; Staff</h5>
  <div class="table-responsive">
    <table class="ec-table">
      <thead><tr><th>Name</th><th>Email</th><th>Role / Type</th><th>College ID</th><th>Orders</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
        <?php foreach ($users as $u): ?>
          <tr>
            <td class="fw-semibold"><?= e($u['name']) ?></td>
            <td class="small"><?= e($u['email']) ?></td>
            <td><span class="badge text-bg-light border"><?= e(ucfirst($u['user_type'])) ?></span></td>
            <td>
              <span class="small fw-semibold"><?= e($u['college_id'] ?: '-') ?></span>
              <?php if ((int)$u['college_id_verified'] === 1): ?>
                <span class="badge text-bg-success ms-1">Verified</span>
              <?php else: ?>
                <button type="button" class="btn btn-xs btn-warning btn-sm py-0 px-2 ms-1" onclick="toggleUserField(<?= (int)$u['id'] ?>, 'college_id_verified', 1)">Verify</button>
              <?php endif; ?>
            </td>
            <td><?= (int)$u['orders_count'] ?></td>
            <td>
              <span class="badge <?= (int)$u['is_active'] ? 'text-bg-success' : 'text-bg-danger' ?>">
                <?= (int)$u['is_active'] ? 'Active' : 'Inactive' ?>
              </span>
            </td>
            <td>
              <?php if ((int)$u['id'] !== current_user_id()): ?>
                <button type="button" class="btn btn-sm btn-outline-espresso" onclick="toggleUserField(<?= (int)$u['id'] ?>, 'is_active', <?= (int)$u['is_active'] ? 0 : 1 ?>)">
                  <?= (int)$u['is_active'] ? 'Deactivate' : 'Activate' ?>
                </button>
              <?php else: ?>
                <span class="small text-muted">You</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="ec-panel">
  <h5 class="font-serif fw-bold mb-3">Recent Guest Customers</h5>
  <div class="table-responsive">
    <table class="ec-table">
      <thead><tr><th>Guest Username</th><th>Total Orders</th><th>Total Spent</th><th>Last Order</th></tr></thead>
      <tbody>
        <?php foreach ($guestSessions as $gs): ?>
          <tr>
            <td class="fw-semibold"><?= e($gs['guest_name']) ?></td>
            <td><?= (int)$gs['orders_count'] ?></td>
            <td><?= e(money($gs['total_spent'])) ?></td>
            <td class="small"><?= date('d M Y, h:i A', strtotime($gs['last_order'])) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Add Kitchen / Admin Staff Modal -->
<div class="modal fade" id="addStaffModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content rounded-4" id="addStaffForm">
      <div class="modal-header"><h5 class="modal-title fw-bold">Create Kitchen / Admin Account</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body row g-2">
        <div class="col-6"><label class="form-label small">Role</label><select name="user_type" class="form-select"><option value="kitchen">Kitchen Staff</option><option value="admin">Admin</option></select></div>
        <div class="col-6"><label class="form-label small">Staff ID</label><input name="college_id" class="form-control" placeholder="KIT-105"></div>
        <div class="col-12"><label class="form-label small">Full Name *</label><input name="name" class="form-control" required></div>
        <div class="col-6"><label class="form-label small">Email *</label><input name="email" type="email" class="form-control" required></div>
        <div class="col-6"><label class="form-label small">Password *</label><input name="password" type="password" class="form-control" minlength="6" required></div>
        <div class="col-6"><label class="form-label small">Phone</label><input name="phone" class="form-control"></div>
        <div class="col-6"><label class="form-label small">Counter / Dept</label><input name="department" class="form-control" value="Main Kitchen"></div>
      </div>
      <div class="modal-footer"><button type="submit" class="btn btn-canteen">Create Staff Account</button></div>
    </form>
  </div>
</div>

<script>
document.getElementById('addStaffForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const res = await EC.api('api/admin_api.php?action=create_staff', { method: 'POST', body: Object.fromEntries(new FormData(e.target).entries()) });
  if (res.ok) location.reload();
  else EC.toast(res.error || 'Error', 'error');
});

async function toggleUserField(userId, field, value) {
  const res = await EC.api('api/admin_api.php?action=toggle_user', { method: 'POST', body: { user_id: userId, field, value } });
  if (res.ok) location.reload();
  else EC.toast(res.error || 'Error', 'error');
}
</script>
</div></div></div>
<?php $hideFooter = true; require_once __DIR__ . '/../includes/footer.php'; ?>

