<?php
require_once __DIR__ . '/includes/auth.php';
require_role(['student_staff', 'guest', 'admin', 'kitchen']);

$uid = current_user_id();
$myOrders = $uid ? db_fetch_all("SELECT id, order_code FROM orders WHERE user_id = ? ORDER BY created_at DESC LIMIT 15", [$uid]) : [];
$myComplaints = $uid ? db_fetch_all("SELECT * FROM complaints WHERE user_id = ? AND entry_type = 'complaint' ORDER BY created_at DESC LIMIT 10", [$uid]) : [];

$pageTitle = 'Complaints, Feedback & Support';
$activeNav = 'support';
require_once __DIR__ . '/includes/header.php';
?>
<main class="container py-4">
  <div class="mb-4">
    <h2 class="ec-section-title mb-1">Help &amp; Support</h2>
    <p class="ec-section-sub mb-0">Submit feedback, raise complaints, open support tickets, or browse canteen FAQs.</p>
  </div>

  <div class="row g-4">
    <!-- Feedback Form -->
    <div class="col-lg-6">
      <div class="ec-panel h-100">
        <h5 class="font-serif fw-bold mb-3"><i class="bi bi-star text-warning me-1"></i> Submit Canteen Feedback</h5>
        <form id="feedbackForm">
          <div class="row g-2 mb-3">
            <div class="col-4">
              <label class="form-label small">Food Quality</label>
              <select name="food_quality" class="form-select"><option value="5">5/5</option><option value="4">4/5</option><option value="3">3/5</option><option value="2">2/5</option><option value="1">1/5</option></select>
            </div>
            <div class="col-4">
              <label class="form-label small">Service Speed</label>
              <select name="service_speed" class="form-select"><option value="5">5/5</option><option value="4">4/5</option><option value="3">3/5</option><option value="2">2/5</option><option value="1">1/5</option></select>
            </div>
            <div class="col-4">
              <label class="form-label small">Cleanliness</label>
              <select name="cleanliness" class="form-select"><option value="5">5/5</option><option value="4">4/5</option><option value="3">3/5</option><option value="2">2/5</option><option value="1">1/5</option></select>
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label small">Comments</label>
            <textarea name="comments" rows="3" class="form-control rounded-3" placeholder="Tell us how we can serve you better..." required></textarea>
          </div>
          <button type="submit" class="btn btn-espresso w-100">Send Feedback</button>
        </form>
      </div>
    </div>

    <!-- Complaint / Support Ticket Form -->
    <div class="col-lg-6" id="complaintForm">
      <div class="ec-panel h-100">
        <h5 class="font-serif fw-bold mb-3"><i class="bi bi-exclamation-circle text-danger me-1"></i> File Complaint / Support Ticket</h5>
        <form id="complaintSubmitForm">
          <div class="row g-2 mb-2">
            <div class="col-6">
              <label class="form-label small">Category</label>
              <select name="category" class="form-select">
                <option value="delay">Order Delay</option>
                <option value="food_quality">Food Quality</option>
                <option value="billing_refund">Billing / Demo Refund</option>
                <option value="hygiene">Hygiene</option>
                <option value="app_issue">App Issue</option>
                <option value="other">Other</option>
              </select>
            </div>
            <div class="col-6">
              <label class="form-label small">Related Order (Optional)</label>
              <select name="order_id" class="form-select">
                <option value="">None</option>
                <?php foreach ($myOrders as $mo): ?>
                  <option value="<?= (int)$mo['id'] ?>"><?= e($mo['order_code']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
          <div class="mb-2">
            <label class="form-label small">Subject</label>
            <input name="subject" class="form-control rounded-3" placeholder="Brief summary of the issue" required>
          </div>
          <div class="mb-3">
            <label class="form-label small">Description</label>
            <textarea name="description" rows="3" class="form-control rounded-3" placeholder="Describe what happened..." required></textarea>
          </div>
          <button type="submit" class="btn btn-canteen w-100">Submit Complaint</button>
        </form>
      </div>
    </div>
  </div>

  <?php if ($uid && !empty($myComplaints)): ?>
  <div class="ec-panel mt-4">
    <h5 class="font-serif fw-bold mb-3">Your Submitted Complaints</h5>
    <div class="table-responsive">
      <table class="ec-table">
        <thead><tr><th>Subject</th><th>Category</th><th>Status</th><th>Admin Response</th><th>Date</th></tr></thead>
        <tbody>
          <?php foreach ($myComplaints as $c): ?>
            <tr>
              <td class="fw-semibold"><?= e($c['subject']) ?></td>
              <td><?= e(str_replace('_', ' ', $c['category'])) ?></td>
              <td><span class="badge text-bg-light border"><?= e(strtoupper($c['status'])) ?></span></td>
              <td class="small"><?= e($c['admin_response'] ?: 'Pending admin review') ?></td>
              <td class="small text-muted"><?= date('d M Y', strtotime($c['created_at'])) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>

  <!-- FAQ Section -->
  <div class="ec-panel mt-4">
    <h5 class="font-serif fw-bold mb-3">Frequently Asked Questions</h5>
    <div class="accordion accordion-flush" id="faqAcc">
      <div class="accordion-item">
        <h2 class="accordion-header"><button class="accordion-button collapsed fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#faq1">How do I get the Student / Staff discounted price?</button></h2>
        <div id="faq1" class="accordion-collapse collapse" data-bs-parent="#faqAcc"><div class="accordion-body small text-muted">Register and log in through the Student/Staff tab using your College ID. Discounts apply automatically on every eligible dish. Guests pay normal pricing.</div></div>
      </div>
      <div class="accordion-item">
        <h2 class="accordion-header"><button class="accordion-button collapsed fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#faq2">When is my collection token generated?</button></h2>
        <div id="faq2" class="accordion-collapse collapse" data-bs-parent="#faqAcc"><div class="accordion-body small text-muted">Your token (e.g. T-17) is generated automatically as soon as the kitchen taps "Mark Ready". You will see a live alert on the Order Status page.</div></div>
      </div>
      <div class="accordion-item">
        <h2 class="accordion-header"><button class="accordion-button collapsed fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#faq3">Are real payments charged on this website?</button></h2>
        <div id="faq3" class="accordion-collapse collapse" data-bs-parent="#faqAcc"><div class="accordion-body small text-muted">No. All UPI, Card, and Wallet options run in clearly marked Academic Demo Mode for project testing and demonstration.</div></div>
      </div>
    </div>
  </div>
</main>

<script>
document.getElementById('feedbackForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const res = await EC.api('api/customer_api.php?action=submit_feedback', {
    method: 'POST',
    body: Object.fromEntries(new FormData(e.target).entries())
  });
  if (res.ok) { EC.toast(res.message, 'success'); e.target.reset(); }
  else EC.toast(res.error || 'Error', 'error');
});

document.getElementById('complaintSubmitForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const res = await EC.api('api/customer_api.php?action=submit_complaint', {
    method: 'POST',
    body: Object.fromEntries(new FormData(e.target).entries())
  });
  if (res.ok) { EC.toast(res.message, 'success'); setTimeout(() => location.reload(), 900); }
  else EC.toast(res.error || 'Error', 'error');
});
</script>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

