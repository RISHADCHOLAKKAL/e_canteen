/**
 * Demo Payment Controller (Clearly marked academic demo mode)
 */
document.addEventListener('DOMContentLoaded', () => {
  const form = document.getElementById('demoPaymentForm');
  if (!form) return;

  const payBtn = document.getElementById('demoPayBtn');
  const procModalEl = document.getElementById('processingModal');
  const procModal = procModalEl ? new bootstrap.Modal(procModalEl) : null;

  // Generate unique idempotency key per payment attempt screen
  const idempInput = document.getElementById('idempotencyKey');
  if (idempInput && !idempInput.value) {
    idempInput.value = 'ECP-' + Date.now() + '-' + Math.random().toString(36).substring(2, 8);
  }

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (payBtn.disabled) return;

    const method = form.querySelector('input[name="payment_method"]:checked')?.value || 'upi_demo';
    const simFail = document.getElementById('simulateFailureChk')?.checked || false;
    const notes = document.getElementById('orderNotesInput')?.value || '';
    const idempotencyKey = idempInput?.value || '';
    const tableId = Number(document.getElementById('selectedTableIdInput')?.value || 0);
    const serviceMode = document.getElementById('orderServiceModeInput')?.value || '';
    const guestNameEl = document.getElementById('guestNameInput');
    const guestName = guestNameEl ? guestNameEl.value.trim() : '';
    if (guestNameEl && guestName.length < 2) {
      EC.toast('Please enter your name (at least 2 characters) for the order & payment.', 'error');
      guestNameEl.focus();
      return;
    }

    payBtn.disabled = true;
    if (procModal) procModal.show();

    // Realistic 1.5s demo processing feedback (matching PDF Page 6)
    await new Promise(r => setTimeout(r, 1500));

    const res = await EC.api('api/order_api.php?action=checkout', {
      method: 'POST',
      body: {
        payment_method: method,
        simulate_failure: simFail,
        notes: notes,
        idempotency_key: idempotencyKey,
        table_id: tableId,
        service_mode: serviceMode,
        guest_name: guestName,
      }
    });

    if (procModal) procModal.hide();

    if (res.ok) {
      EC.toast('Demo payment recorded! Order ' + res.order_code + ' confirmed.', 'success');
      window.location.href = EC.url('receipt.php?order_id=' + res.order_id);
    } else {
      // Regenerate idempotency key so user can retry if simulated failure
      if (idempInput) {
        idempInput.value = 'ECP-' + Date.now() + '-' + Math.random().toString(36).substring(2, 8);
      }
      payBtn.disabled = false;
      EC.toast(res.error || 'Payment failed', 'error');
      const errBox = document.getElementById('paymentErrorBox');
      if (errBox) {
        errBox.textContent = res.error || 'Payment failed';
        errBox.classList.remove('d-none');
      }
    }
  });
});

