<?php
$hideFooter = $hideFooter ?? false;
?>
<?php if (!$hideFooter): ?>
<footer class="ec-footer-wrap">
  <svg class="ec-footer-wave" viewBox="0 0 1440 60" preserveAspectRatio="none">
    <path fill="#4A210F" d="M0,32 C240,68 480,0 720,30 C960,60 1200,8 1440,32 L1440,60 L0,60 Z"></path>
  </svg>
  <div class="container py-5">
    <div class="row g-4">
      <div class="col-lg-4 col-md-6">
        <div class="d-flex align-items-center gap-2 mb-3">
          <img src="<?= e(app_url('assets/images/logo.svg')) ?>" alt="E-Canteen" width="42" height="42" class="rounded-3">
          <div>
            <h5 class="font-serif mb-0 text-white">E-Canteen</h5>
            <small style="color:var(--ec-peach);">Order Smart. Eat Fresh.</small>
          </div>
        </div>
        <p class="small opacity-75 mb-0">
          AI-Powered Campus Canteen Management System featuring real-time kitchen tracking, automated ingredient inventory, and PHP machine-learning analytics.
        </p>
      </div>
      <div class="col-lg-2 col-md-3 col-6">
        <h6 class="text-white fw-semibold mb-3">Quick Links</h6>
        <ul class="list-unstyled d-flex flex-column gap-2 mb-0">
          <li><a href="<?= e(app_url('menu.php')) ?>">Menu</a></li>
          <li><a href="<?= e(app_url('cart.php')) ?>">My Cart</a></li>
          <li><a href="<?= e(app_url('order_status.php')) ?>">Track Order</a></li>
          <?php if (is_student_or_staff()): ?>
            <li><a href="<?= e(app_url('recommendations.php')) ?>">AI Picks</a></li>
          <?php endif; ?>
        </ul>
      </div>
      <div class="col-lg-3 col-md-3 col-6">
        <h6 class="text-white fw-semibold mb-3">Help & Support</h6>
        <ul class="list-unstyled d-flex flex-column gap-2 mb-0">
          <li><a href="<?= e(app_url('support.php')) ?>">FAQ & Help Desk</a></li>
          <li><a href="<?= e(app_url('support.php#complaintForm')) ?>">Submit Complaint</a></li>
          <li><a href="<?= e(app_url('notifications.php')) ?>">Notifications</a></li>
          <li><a href="<?= e(app_url('login.php')) ?>">Role Switch / Login</a></li>
        </ul>
      </div>
      <div class="col-lg-3 col-md-6">
        <h6 class="text-white fw-semibold mb-3">Campus Counter</h6>
        <ul class="list-unstyled small opacity-75 d-flex flex-column gap-2 mb-0">
          <li><i class="bi bi-geo-alt me-1"></i> Central Block, College Campus</li>
          <li><i class="bi bi-clock me-1"></i> Mon - Sat: <?= e(get_setting('canteen_open_time', '08:00')) ?> - <?= e(get_setting('canteen_close_time', '19:30')) ?></li>
          <li><i class="bi bi-shield-check me-1"></i> Demo Academic Mode Active</li>
        </ul>
      </div>
    </div>
    <hr class="my-4 opacity-25">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 small opacity-75">
      <span>&copy; <?= date('Y') ?> <?= e(get_setting('canteen_name', 'ECanteen Smart Campus Kitchen')) ?>. Final Year BCA Project.</span>
      <button type="button" onclick="window.scrollTo({top:0,behavior:'smooth'})" class="btn btn-sm btn-outline-light rounded-pill px-3">
        <i class="bi bi-arrow-up"></i> Top
      </button>
    </div>
  </div>
</footer>
<?php endif; ?>

<div class="toast-container position-fixed top-0 end-0 p-3" id="ecToastContainer" style="z-index: 1090;"></div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(app_url('assets/js/app.js')) ?>?v=<?= @filemtime(__DIR__ . '/../assets/js/app.js') ?: '1' ?>"></script>
<?php if (!empty($extraScripts) && is_array($extraScripts)): ?>
  <?php foreach ($extraScripts as $script): ?>
    <script src="<?= e(app_url($script)) ?>?v=<?= @filemtime(__DIR__ . '/../' . ltrim($script, '/')) ?: '1' ?>"></script>
  <?php endforeach; ?>
<?php endif; ?>
</body>
</html>

