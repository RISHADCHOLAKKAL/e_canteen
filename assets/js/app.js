/**
 * Shared E-Canteen Frontend Helpers (CSRF Fetch, Toasts, Confirmations, Live Notifications)
 */
window.EC = {
  url(path) {
    const clean = String(path || '').replace(/^\/+/, '');
    return (window.EC_BASE || '') + '/' + clean;
  },

  async api(endpoint, options = {}) {
    const method = (options.method || 'GET').toUpperCase();
    const headers = Object.assign({}, options.headers || {});
    if (method !== 'GET' && !(options.body instanceof FormData)) {
      headers['Content-Type'] = 'application/json';
      headers['X-CSRF-Token'] = window.EC_CSRF || '';
    } else if (method !== 'GET') {
      headers['X-CSRF-Token'] = window.EC_CSRF || '';
    }

    const fetchOpts = {
      method,
      headers,
      credentials: 'same-origin',
    };
    if (options.body !== undefined) {
      fetchOpts.body = (options.body instanceof FormData || typeof options.body === 'string')
        ? options.body
        : JSON.stringify(Object.assign({ csrf_token: window.EC_CSRF }, options.body));
    }

    const res = await fetch(this.url(endpoint), fetchOpts);
    const data = await res.json().catch(() => ({ ok: false, error: 'Invalid server response' }));
    if (!res.ok && data.ok === undefined) {
      data.ok = false;
      data.error = data.error || ('Request failed (' + res.status + ')');
    }
    return data;
  },

  toast(message, type = 'success') {
    const container = document.getElementById('ecToastContainer');
    if (!container) return;
    const bgMap = {
      success: 'text-bg-success',
      error: 'text-bg-danger',
      warning: 'text-bg-warning',
      info: 'text-bg-dark',
    };
    const cls = bgMap[type] || 'text-bg-dark';
    const el = document.createElement('div');
    el.className = `toast align-items-center ${cls} border-0 rounded-4 shadow`;
    el.setAttribute('role', 'alert');
    el.innerHTML = `
      <div class="d-flex">
        <div class="toast-body fw-medium">${this.escapeHtml(message)}</div>
        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
      </div>`;
    container.appendChild(el);
    const toast = new bootstrap.Toast(el, { delay: 3800 });
    toast.show();
    el.addEventListener('hidden.bs.toast', () => el.remove());
  },

  escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str ?? '';
    return div.innerHTML;
  },

  money(val) {
    const num = Number(val || 0);
    return 'Rs.' + (Number.isInteger(num) ? num : num.toFixed(2));
  },

  updateBadges(cartCount, notifCount) {
    const cartEl = document.getElementById('navCartBadge');
    if (cartEl && cartCount !== undefined) {
      cartEl.textContent = cartCount;
      cartEl.classList.toggle('d-none', Number(cartCount) <= 0);
    }
    const notifEl = document.getElementById('navNotifBadge');
    if (notifEl && notifCount !== undefined) {
      notifEl.textContent = notifCount;
      notifEl.classList.toggle('d-none', Number(notifCount) <= 0);
    }
  }
};

