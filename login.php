<?php
require_once __DIR__ . '/includes/auth.php';

if (is_logged_in() && !is_guest()) {
    $dest = match (current_role()) {
        'admin'   => 'admin/index.php',
        'kitchen' => 'kitchen/index.php',
        default   => 'menu.php',
    };
    header('Location: ' . app_url($dest));
    exit;
}

$activeTab = $_POST['role_tab'] ?? ($_GET['tab'] ?? 'student_staff');
if (!in_array($activeTab, ['student_staff', 'guest', 'kitchen', 'admin'], true)) {
    $activeTab = 'student_staff';
}

$errorMsg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $errorMsg = 'Security token expired. Please refresh and try again.';
    } elseif ($activeTab === 'guest') {
        $res = start_guest_session($_POST['guest_name'] ?? '');
        if ($res['ok']) {
            header('Location: ' . $res['redirect']);
            exit;
        }
        $errorMsg = $res['error'];
    } else {
        $res = attempt_credential_login($_POST['email'] ?? '', $_POST['password'] ?? '', $activeTab);
        if ($res['ok']) {
            header('Location: ' . $res['redirect']);
            exit;
        }
        $errorMsg = $res['error'];
    }
}

$pageTitle = 'E-Canteen Login';
$hideNavbar = true;
$hideFooter = true;
require_once __DIR__ . '/includes/header.php';
?>
<div class="min-vh-100 d-flex align-items-center justify-content-center py-4 px-3" style="background: radial-gradient(circle at top right, #F9E4D5, #FFF9F3 65%);">
  <div class="ec-auth-card">
    <div class="ec-auth-banner d-flex align-items-center justify-content-between">
      <span>E-Canteen Login</span>
      <a href="<?= e(app_url('index.php')) ?>" class="text-white small text-decoration-underline">Home</a>
    </div>
    <div class="p-4">
      <div class="text-center mb-4">
        <img src="<?= e(app_url('assets/images/logo.svg')) ?>" alt="EC" width="60" height="60" class="rounded-circle shadow-sm mb-2">
        <h3 class="font-serif fw-bold mb-0" style="color:var(--ec-espresso);">E-Canteen</h3>
        <small class="text-muted"><?= e(get_setting('canteen_tagline', 'Order Smart. Eat Fresh.')) ?></small>
      </div>

      <!-- 4 Role Tabs -->
      <div class="row g-2 mb-4" id="roleTabs">
        <div class="col-6">
          <button type="button" class="ec-role-tab <?= $activeTab === 'student_staff' ? 'active' : '' ?>" data-role="student_staff">Student / Staff</button>
        </div>
        <div class="col-6">
          <button type="button" class="ec-role-tab <?= $activeTab === 'guest' ? 'active' : '' ?>" data-role="guest">Guest</button>
        </div>
        <div class="col-6">
          <button type="button" class="ec-role-tab <?= $activeTab === 'kitchen' ? 'active' : '' ?>" data-role="kitchen">Kitchen</button>
        </div>
        <div class="col-6">
          <button type="button" class="ec-role-tab <?= $activeTab === 'admin' ? 'active' : '' ?>" data-role="admin">Admin</button>
        </div>
      </div>

      <?php if ($errorMsg !== ''): ?>
        <div class="alert alert-danger rounded-3 py-2 small mb-3"><?= e($errorMsg) ?></div>
      <?php endif; ?>

      <form method="POST" action="<?= e(app_url('login.php')) ?>" id="loginForm" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="role_tab" id="roleTabInput" value="<?= e($activeTab) ?>">

        <!-- Credential Fields (Student/Staff, Kitchen, Admin) -->
        <div id="credentialFields" class="<?= $activeTab === 'guest' ? 'd-none' : '' ?>">
          <div class="mb-3">
            <input type="email" name="email" id="loginEmail" class="form-control form-control-lg rounded-3 fs-6"
                   placeholder="Email" value="<?= e($_POST['email'] ?? '') ?>">
          </div>
          <div class="mb-3 position-relative">
            <input type="password" name="password" id="loginPassword" class="form-control form-control-lg rounded-3 fs-6 pe-5"
                   placeholder="Password">
            <button type="button" id="togglePwdBtn" class="btn btn-link position-absolute top-50 end-0 translate-middle-y text-decoration-none fw-semibold small" style="color:var(--ec-secondary);">
              Show
            </button>
          </div>
          <button type="submit" class="btn btn-canteen w-100 rounded-3 py-2 fw-bold mb-3">LOGIN</button>

          <div id="studentExtras" class="<?= $activeTab === 'student_staff' ? '' : 'd-none' ?>">
            <div class="text-center small mb-3">
              <a href="#" data-bs-toggle="modal" data-bs-target="#forgotModal" class="text-primary">Forgot password?</a>
              <div class="mt-2">
                New student/staff? <a href="<?= e(app_url('register.php')) ?>" class="fw-semibold" style="color:var(--ec-secondary);">Register</a>
              </div>
            </div>
            <div class="p-3 rounded-3 small" style="background:var(--ec-green-soft); color:#1B5E20; border:1px solid #A5D6A7;">
              Login to get the student/staff discount, favorites and personal AI picks.
            </div>
          </div>

          <div id="staffNotice" class="<?= in_array($activeTab, ['kitchen', 'admin'], true) ? '' : 'd-none' ?> p-3 rounded-3 small" style="background:var(--ec-surface-soft); border:1px solid var(--ec-border); color:var(--ec-espresso);">
            Kitchen &amp; Admin accounts are provisioned by the canteen administrator.
          </div>
        </div>

        <!-- Guest Fields -->
        <div id="guestFields" class="<?= $activeTab === 'guest' ? '' : 'd-none' ?>">
          <div class="mb-3">
            <input type="text" name="guest_name" id="guestUsername" class="form-control form-control-lg rounded-3 fs-6"
                   placeholder="Enter a username" value="<?= e($_POST['guest_name'] ?? '') ?>">
          </div>
          <button type="submit" class="btn btn-espresso w-100 rounded-3 py-2 fw-bold mb-3">CONTINUE AS GUEST</button>
          <div class="p-3 rounded-3 small" style="background:var(--ec-amber-soft); border:1px solid #FFCC80; color:#5D4037;">
            Guest: normal prices only. Order and pay directly with your name (no account required). No student discount, favorites, history or AI picks.
          </div>
        </div>
      </form>

      <!-- Helpful Demo Credentials Accordion for Academic Review -->
      <div class="mt-3 pt-3 border-top">
        <button class="btn btn-sm btn-link text-muted p-0 text-decoration-none w-100 text-start d-flex justify-content-between align-items-center" type="button" data-bs-toggle="collapse" data-bs-target="#demoCreds">
          <span><i class="bi bi-key me-1"></i> Demo Accounts (Quick Fill)</span>
          <i class="bi bi-chevron-down"></i>
        </button>
        <div class="collapse mt-2" id="demoCreds">
          <div class="d-grid gap-1 small">
            <button type="button" class="btn btn-sm btn-outline-secondary text-start" onclick="fillDemo('student_staff','anu.student@ecanteen.edu','Student@123')">
              <strong>Student:</strong> anu.student@ecanteen.edu / Student@123
            </button>
            <button type="button" class="btn btn-sm btn-outline-secondary text-start" onclick="fillDemo('student_staff','meera.staff@ecanteen.edu','Staff@123')">
              <strong>Staff:</strong> meera.staff@ecanteen.edu / Staff@123
            </button>
            <button type="button" class="btn btn-sm btn-outline-secondary text-start" onclick="fillDemo('kitchen','ravi.kitchen@ecanteen.edu','Kitchen@123')">
              <strong>Kitchen:</strong> ravi.kitchen@ecanteen.edu / Kitchen@123
            </button>
            <button type="button" class="btn btn-sm btn-outline-secondary text-start" onclick="fillDemo('admin','admin@ecanteen.edu','Admin@123')">
              <strong>Admin:</strong> admin@ecanteen.edu / Admin@123
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Forgot Password Modal -->
<div class="modal fade" id="forgotModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content rounded-4">
      <div class="modal-header">
        <h5 class="modal-title font-serif fw-bold">Reset Student / Staff Password</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <p class="small text-muted">Enter your registered college email to request a password reset from the canteen administrator, or verify your College ID.</p>
        <input type="email" id="forgotEmail" class="form-control rounded-3 mb-2" placeholder="you@college.edu">
        <input type="text" id="forgotCid" class="form-control rounded-3" placeholder="College ID (e.g. BCA24015)">
        <div id="forgotFeedback" class="small mt-2"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-canteen btn-sm" onclick="submitForgot()">Submit Request</button>
      </div>
    </div>
  </div>
</div>

<script>
const tabs = document.querySelectorAll('#roleTabs .ec-role-tab');
const roleInput = document.getElementById('roleTabInput');
const credFields = document.getElementById('credentialFields');
const guestFields = document.getElementById('guestFields');
const studentExtras = document.getElementById('studentExtras');
const staffNotice = document.getElementById('staffNotice');

function selectRoleTab(role) {
  roleInput.value = role;
  tabs.forEach(t => t.classList.toggle('active', t.dataset.role === role));
  if (role === 'guest') {
    credFields.classList.add('d-none');
    guestFields.classList.remove('d-none');
  } else {
    credFields.classList.remove('d-none');
    guestFields.classList.add('d-none');
    studentExtras.classList.toggle('d-none', role !== 'student_staff');
    staffNotice.classList.toggle('d-none', role === 'student_staff');
  }
}

tabs.forEach(btn => btn.addEventListener('click', () => selectRoleTab(btn.dataset.role)));

document.getElementById('togglePwdBtn').addEventListener('click', function () {
  const pwd = document.getElementById('loginPassword');
  const isPwd = pwd.type === 'password';
  pwd.type = isPwd ? 'text' : 'password';
  this.textContent = isPwd ? 'Hide' : 'Show';
});

function fillDemo(role, email, pass) {
  selectRoleTab(role);
  document.getElementById('loginEmail').value = email;
  document.getElementById('loginPassword').value = pass;
}

async function submitForgot() {
  const email = document.getElementById('forgotEmail').value.trim();
  const cid = document.getElementById('forgotCid').value.trim();
  const fb = document.getElementById('forgotFeedback');
  if (!email || !cid) {
    fb.innerHTML = '<span class="text-danger">Please fill all fields.</span>';
    return;
  }
  const res = await EC.api('api/auth_api.php?action=forgot_request', {
    method: 'POST',
    body: { email, college_id: cid }
  });
  fb.innerHTML = res.ok
    ? `<span class="text-success">${EC.escapeHtml(res.message)}</span>`
    : `<span class="text-danger">${EC.escapeHtml(res.error)}</span>`;
}
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

