/**
 * Smart Cart, Menu Filter & Favorites Controller
 */
window.ECCart = {
  state: { cart: {}, total_qty: 0, total_amount: 0 },

  async init() {
    if (window.EC_ROLE === 'guest') return;
    await this.refresh();
  },

  async refresh() {
    if (window.EC_ROLE === 'guest') return { ok: true, empty: true, cart: {}, total_qty: 0, total_amount: 0 };
    const res = await EC.api('api/cart_api.php?action=get');
    if (res.ok) {
      this.applyState(res);
    }
    return res;
  },

  async update(foodId, delta, setQty = null) {
    if (window.EC_ROLE === 'guest') {
      EC.toast('Please sign in or register to order items.', 'warning');
      setTimeout(() => { window.location.href = EC.url('logout.php?next=login'); }, 900);
      return;
    }
    const payload = { food_item_id: Number(foodId) };
    if (setQty !== null) payload.quantity = Number(setQty);
    else payload.delta = Number(delta);

    const res = await EC.api('api/cart_api.php?action=update', { method: 'POST', body: payload });
    if (!res.ok) {
      EC.toast(res.error || 'Could not update cart', 'error');
      return;
    }
    if (res.warning) EC.toast(res.warning, 'warning');
    this.applyState(res);
    return res;
  },

  async addCombo(comboId) {
    if (window.EC_ROLE === 'guest') {
      EC.toast('Please sign in or register to order combos.', 'warning');
      setTimeout(() => { window.location.href = EC.url('logout.php?next=login'); }, 900);
      return;
    }
    const res = await EC.api('api/cart_api.php?action=add_combo', {
      method: 'POST',
      body: { combo_id: Number(comboId) }
    });
    if (!res.ok) {
      EC.toast(res.error || 'Could not add combo', 'error');
      return;
    }
    EC.toast(res.message || 'Combo added!', 'success');
    this.applyState(res);
  },

  async applyCoupon(code) {
    const res = await EC.api('api/cart_api.php?action=apply_coupon', {
      method: 'POST',
      body: { coupon_code: code }
    });
    if (!res.ok) {
      EC.toast(res.error || 'Invalid coupon', 'error');
      return res;
    }
    EC.toast(code ? (res.message || 'Coupon applied!') : 'Coupon removed', 'success');
    this.applyState(res);
    return res;
  },

  applyState(res) {
    this.state = res;
    const cartMap = res.cart || {};
    EC.updateBadges(res.total_qty || 0);

    // Update all qty badges on page cards
    document.querySelectorAll('[data-qty-for]').forEach(el => {
      const fid = el.getAttribute('data-qty-for');
      el.textContent = cartMap[fid] || 0;
    });

    // Update sticky bottom Go-to-Cart bar (PDF Page 5)
    const bar = document.getElementById('stickyCartBar');
    if (bar) {
      const qty = Number(res.total_qty || 0);
      if (qty > 0) {
        bar.classList.remove('d-none');
        const txt = document.getElementById('stickyCartText');
        if (txt) {
          txt.textContent = `Go to Cart | ${qty} item${qty > 1 ? 's' : ''} | ${EC.money(res.total_amount || 0)}`;
        }
      } else {
        bar.classList.add('d-none');
      }
    }

    // Notify cart.php renderer if present
    if (typeof window.renderCartPage === 'function') {
      window.renderCartPage(res);
    }
  },

  async toggleFavorite(foodId, btnEl) {
    const res = await EC.api('api/menu_api.php?action=toggle_favorite', {
      method: 'POST',
      body: { food_item_id: Number(foodId) }
    });
    if (!res.ok) {
      EC.toast(res.error || 'Action failed', 'error');
      return;
    }
    if (btnEl) {
      btnEl.classList.toggle('active', !!res.favorited);
      const icon = btnEl.querySelector('i');
      if (icon) {
        icon.className = res.favorited ? 'bi bi-heart-fill' : 'bi bi-heart';
      }
    }
    EC.toast(res.favorited ? 'Added to Favorites' : 'Removed from Favorites', 'info');
  }
};

document.addEventListener('DOMContentLoaded', () => {
  ECCart.init();
});

