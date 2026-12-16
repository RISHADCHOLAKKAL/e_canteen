<?php
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in() && !is_guest()) {
    header('Location: ' . app_url('menu.php'));
    exit;
}

$errorMsg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $errorMsg = 'Security token expired. Please refresh.';
    } else {
        $res = register_student_staff($_POST);
        if ($res['ok']) {
            $msg = $res['verified']
                ? 'Registration successful! Your College ID is verified. Please log in.'
                : 'Registration successful! Your College ID is queued for admin verification. You can log in now.';
            flash_set('success', $msg);
            header('Location: ' . app_url('login.php?tab=student_staff'));
            exit;
        }
        $errorMsg = $res['error'];
    }
}

$pageTitle = 'Student / Staff Registration';
$hideNavbar = true;
$hideFooter = true;
require_once __DIR__ . '/includes/header.php';
?>
<div class="min-vh-100 d-flex align-items-center justify-content-center py-4 px-3" style="background: radial-gradient(circle at top left, #F9E4D5, #FFF9F3 65%);">
  <div class="ec-auth-card" style="max-width:480px;">
    <div class="ec-auth-banner d-flex align-items-center justify-content-between">
      <span>Student / Staff Registration</span>
      <a href="<?= e(app_url('login.php')) ?>" class="text-white small text-decoration-underline">Back to Login</a>
    </div>
    <div class="p-4">
      <div class="text-center mb-3">
        <img src="<?= e(app_url('assets/images/logo.svg')) ?>" alt="EC" width="52" height="52" class="rounded-circle mb-2">
        <h4 class="font-serif fw-bold mb-0" style="color:var(--ec-espresso);">Create Campus Account</h4>
        <small class="text-muted">Unlock student/staff discounts, favorites &amp; AI recommendations</small>
      </div>

      <?php if ($errorMsg !== ''): ?>
        <div class="alert alert-danger rounded-3 py-2 small"><?= e($errorMsg) ?></div>
      <?php endif; ?>

      <form method="POST" action="<?= e(app_url('register.php')) ?>">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label small fw-semibold mb-1">Account Type</label>
            <select name="user_type" class="form-select rounded-3">
              <option value="student" <?= ($_POST['user_type'] ?? '') !== 'staff' ? 'selected' : '' ?>>Student</option>
              <option value="staff" <?= ($_POST['user_type'] ?? '') === 'staff' ? 'selected' : '' ?>>College Staff</option>
            </select>
          </div>
          <div class="col-6">
            <label class="form-label small fw-semibold mb-1">College ID *</label>
            <input type="text" name="college_id" class="form-control rounded-3" placeholder="e.g. BCA24050" required value="<?= e($_POST['college_id'] ?? '') ?>">
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold mb-1">Full Name *</label>
          <input type="text" name="name" class="form-control rounded-3" placeholder="Enter your full name" required value="<?= e($_POST['name'] ?? '') ?>">
        </div>
        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label small fw-semibold mb-1">Department</label>
            <input type="text" name="department" class="form-control rounded-3" placeholder="e.g. BCA" value="<?= e($_POST['department'] ?? '') ?>">
          </div>
          <div class="col-6">
            <label class="form-label small fw-semibold mb-1">Phone</label>
            <input type="text" name="phone" class="form-control rounded-3" placeholder="10-digit mobile" value="<?= e($_POST['phone'] ?? '') ?>">
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold mb-1">College Email *</label>
          <input type="email" name="email" class="form-control rounded-3" placeholder="name@ecanteen.edu" required value="<?= e($_POST['email'] ?? '') ?>">
        </div>
        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label small fw-semibold mb-1">Password *</label>
            <input type="password" name="password" class="form-control rounded-3" placeholder="Min 6 chars" required>
          </div>
          <div class="col-6">
            <label class="form-label small fw-semibold mb-1">Confirm Password *</label>
            <input type="password" name="confirm_password" class="form-control rounded-3" placeholder="Repeat password" required>
          </div>
        </div>
        <button type="submit" class="btn btn-canteen w-100 rounded-3 fw-bold py-2">REGISTER ACCOUNT</button>
      </form>
      <div class="text-center small mt-3">
        Already registered? <a href="<?= e(app_url('login.php')) ?>" class="fw-semibold" style="color:var(--ec-secondary);">Sign in here</a>
      </div>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

