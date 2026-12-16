/**
 * Kitchen Live Dashboard Controller (AJAX 4-second polling + Web Audio alert)
 */
window.ECKitchen = {
  knownNewIds: null,
  soundEnabled: true,

  init() {
    this.poll();
    setInterval(() => this.poll(), 4000);
  },

  playChime() {
    if (!this.soundEnabled) return;
    try {
      const ctx = new (window.AudioContext || window.webkitAudioContext)();
      const osc = ctx.createOscillator();
      const gain = ctx.createGain();
      osc.type = 'sine';
      osc.frequency.setValueAtTime(660, ctx.currentTime);
      osc.frequency.exponentialRampToValueAtTime(880, ctx.currentTime + 0.16);
      gain.gain.setValueAtTime(0.15, ctx.currentTime);
      gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.45);
      osc.connect(gain);
      gain.connect(ctx.destination);
      osc.start();
      osc.stop(ctx.currentTime + 0.45);
    } catch (e) {}
  },

  async poll() {
    const res = await EC.api('api/kitchen_api.php?action=board');
    if (!res.ok) return;

    const currentNewIds = new Set(res.new_orders.map(o => Number(o.id)));
    if (this.knownNewIds !== null) {
      for (const o of res.new_orders) {
        if (!this.knownNewIds.has(Number(o.id))) {
          this.showNewOrderPopup(o);
          this.playChime();
        }
      }
    }
    this.knownNewIds = currentNewIds;

    this.renderStats(res.stats, res.active_service_mode);
    this.renderTables(res.active_service_mode, res.tables || []);
    this.renderNewOrders(res.new_orders);
    this.renderPreparing(res.preparing_orders);
    this.renderReady(res.ready_orders);
    this.renderCompleted(res.completed_today, res.cancelled_today);
    this.renderLowStock(res.low_stock);
    this.renderWorkload(res.staff_workload);
  },

  showNewOrderPopup(o) {
    const box = document.getElementById('newOrderAlertBox');
    if (!box) return;
    const itemCount = (o.items || []).reduce((s, it) => s + Number(it.quantity), 0);
    box.innerHTML = `<strong>New order ${EC.escapeHtml(o.order_code)}</strong><div class="small">${itemCount} items | ${EC.money(o.total_amount)}</div>`;
    box.classList.remove('d-none');
    setTimeout(() => box.classList.add('d-none'), 7000);
  },

  renderTables(mode, tables) {
    const panel = document.getElementById('kitchenTablesPanel');
    const grid = document.getElementById('kitchenTablesGrid');
    const summary = document.getElementById('kitchenTablesSummary');
    if (!panel || !grid) return;

    if (mode !== 'table_service' && mode !== 'both') {
      panel.classList.add('d-none');
      return;
    }
    panel.classList.remove('d-none');

    const activeTables = (tables || []).filter(t => Number(t.is_active) === 1 && t.status !== 'disabled');
    const freeCnt = activeTables.filter(t => t.status === 'available').length;
    const occCnt = activeTables.filter(t => t.status === 'occupied').length;

    if (summary) {
      summary.innerHTML = `
        <span class="badge rounded-pill text-bg-success px-3 py-2">Free: ${freeCnt}</span>
        <span class="badge rounded-pill text-bg-danger px-3 py-2">Occupied: ${occCnt}</span>
      `;
    }

    if (!tables || !tables.length) {
      grid.innerHTML = '<div class="col-12 small text-muted">No tables configured.</div>';
      return;
    }

    grid.innerHTML = tables.map(t => {
      const isDisabled = Number(t.is_active) !== 1 || t.status === 'disabled';
      const isOcc = !isDisabled && t.status === 'occupied';
      const pending = Number(t.pending_count || 0);
      const activeOrders = t.active_orders || [];
      const servedToday = t.completed_today_orders || [];

      let borderStyle = 'border-color:#A5D6A7!important; background:#F4FBF5;';
      let badgeHtml = '<span class="badge text-bg-success">FREE</span>';
      let infoHtml = `<div class="small text-muted">${t.capacity} seats · Available</div>`;
      let btnHtml = '';

      if (isDisabled) {
        borderStyle = 'border-color:#CFD8DC!important; background:#F5F5F5; opacity:0.65;';
        badgeHtml = '<span class="badge text-bg-secondary">DISABLED</span>';
        infoHtml = `<div class="small text-muted">${t.capacity} seats</div>`;
      } else if (isOcc) {
        borderStyle = 'border-color:#EF9A9A!important; background:#FFF5F5;';
        badgeHtml = '<span class="badge text-bg-danger">OCCUPIED</span>';
        if (pending > 0) {
          const codes = activeOrders.map(o => EC.escapeHtml(o.order_code)).join(', ');
          infoHtml = `<div class="small fw-semibold text-danger">Active: ${codes}</div>`;
          btnHtml = `<span class="badge bg-light text-dark border w-100 py-2 mt-2">Serving in progress</span>`;
        } else {
          const lastCust = servedToday[0] ? `${EC.escapeHtml(servedToday[0].order_code)} (${EC.escapeHtml(servedToday[0].customer_name)})` : 'Customer dining';
          infoHtml = `<div class="small text-muted text-truncate" title="${lastCust}">${lastCust} · Plates to clear</div>`;
          btnHtml = `<button type="button" class="btn btn-sm btn-success w-100 rounded-3 mt-2 fw-semibold" onclick="ECKitchen.freeTable(${t.id}, '${EC.escapeHtml(t.table_number)}')">
            <i class="bi bi-check2-circle me-1"></i>Seat Empty / Clean
          </button>`;
        }
      }

      return `<div class="col">
        <div class="p-2 px-3 rounded-3 border h-100 d-flex flex-column justify-content-between" style="${borderStyle}">
          <div>
            <div class="d-flex justify-content-between align-items-center mb-1">
              <strong style="color:var(--ec-espresso);">${EC.escapeHtml(t.table_number)}</strong>
              ${badgeHtml}
            </div>
            ${infoHtml}
          </div>
          ${btnHtml}
        </div>
      </div>`;
    }).join('');
  },

  renderStats(s, mode) {
    const modeBadge = document.getElementById('kitchenServiceModeBadge');
    if (modeBadge && mode) {
      if (mode === 'both') {
        modeBadge.textContent = 'MODE: TABLE + SELF-SERVICE';
        modeBadge.className = 'badge rounded-pill px-3 py-2 ec-badge-chocolate';
      } else {
        const isTbl = mode === 'table_service';
        modeBadge.textContent = isTbl ? 'MODE: TABLE SERVICE' : 'MODE: SELF-SERVICE';
        modeBadge.className = 'badge rounded-pill px-3 py-2 ' + (isTbl ? 'ec-badge-caramel' : 'ec-badge-sage');
      }
    }
    document.getElementById('statNew').textContent = 'New: ' + s.new_count;
    document.getElementById('statPrep').textContent = 'Preparing: ' + s.preparing_count;
    document.getElementById('statReady').textContent = 'Ready: ' + s.ready_count;
    document.getElementById('statAvg').textContent = 'Avg prep time: ' + (s.avg_prep_min || 5) + ' min';
    const bell = document.getElementById('kitchenBellCount');
    if (bell) bell.textContent = s.new_count;

    const delayBadge = document.getElementById('delayedAlertBadge');
    if (delayBadge) {
      delayBadge.classList.toggle('d-none', Number(s.delayed_count) <= 0);
      delayBadge.textContent = s.delayed_count + ' Delayed!';
    }
    const lowBadge = document.getElementById('lowStockAlertBadge');
    if (lowBadge) {
      lowBadge.classList.toggle('d-none', Number(s.low_stock_count) <= 0);
      lowBadge.textContent = s.low_stock_count + ' Low Stock';
    }
  },

  formatItems(items) {
    return (items || []).map(it => `${it.quantity} x ${EC.escapeHtml(it.item_name)}`).join(', ');
  },

  serviceBadge(o) {
    if (o.service_mode === 'table_service') {
      return `<span class="badge ec-badge-chocolate rounded-pill me-1"><i class="bi bi-grid-3x3-gap me-1"></i>Table ${EC.escapeHtml(o.table_number || '-')}</span>`;
    }
    return `<span class="badge ec-badge-caramel rounded-pill me-1">Self-Service</span>`;
  },

  renderNewOrders(list) {
    const el = document.getElementById('colNewBody');
    if (!list.length) {
      el.innerHTML = '<div class="text-center text-muted small py-5">No new incoming orders right now.</div>';
      return;
    }
    el.innerHTML = list.map(o => `
      <div class="p-3 rounded-4 border bg-white shadow-sm mb-3">
        <div class="d-flex justify-content-between align-items-center mb-1">
          <div><strong style="color:var(--ec-espresso);">${EC.escapeHtml(o.order_code)}</strong> ${this.serviceBadge(o)}</div>
          <small class="text-muted">${EC.escapeHtml(o.time_label)}</small>
        </div>
        <div class="small text-muted mb-1">${EC.escapeHtml(o.customer_name)} (${EC.escapeHtml(o.customer_role)})</div>
        <div class="small fw-medium mb-2">${this.formatItems(o.items)}</div>
        ${o.notes ? `<div class="small text-warning-emphasis mb-2"><i class="bi bi-chat-left-text"></i> ${EC.escapeHtml(o.notes)}</div>` : ''}
        <div class="d-flex gap-2">
          <button type="button" class="btn btn-success-pill flex-grow-1 py-2 fw-bold" onclick="ECKitchen.acceptOrder(${o.id})">
            ACCEPT ORDER
          </button>
          <button type="button" class="btn btn-outline-danger rounded-3 px-3" onclick="ECKitchen.openReject(${o.id}, '${EC.escapeHtml(o.order_code)}')" title="Reject Order">
            <i class="bi bi-x-lg"></i>
          </button>
        </div>
      </div>
    `).join('');
  },

  renderPreparing(list) {
    const el = document.getElementById('colPrepBody');
    if (!list.length) {
      el.innerHTML = '<div class="text-center text-muted small py-5">Nothing currently preparing.</div>';
      return;
    }
    el.innerHTML = list.map(o => `
      <div class="p-3 rounded-4 border bg-white shadow-sm mb-3 ${o.is_delayed ? 'border-danger border-2' : ''}">
        <div class="d-flex justify-content-between align-items-center mb-1">
          <div><strong style="color:var(--ec-espresso);">${EC.escapeHtml(o.order_code)}</strong> ${this.serviceBadge(o)}</div>
          <small class="text-muted">${EC.escapeHtml(o.time_label)}</small>
        </div>
        <div class="small fw-medium mb-2">${this.formatItems(o.items)}</div>
        <div class="d-flex justify-content-between align-items-center small mb-2">
          <span class="fw-semibold" style="color:var(--ec-secondary);">Est. time: ${o.estimated_prep_min || 5} min</span>
          <span class="badge ${o.is_delayed ? 'text-bg-danger' : 'text-bg-light border'}">Elapsed: ${o.elapsed_min} min</span>
        </div>
        <button type="button" class="btn btn-canteen w-100 rounded-3 py-2 fw-bold" onclick="ECKitchen.markReady(${o.id})">
          MARK READY
        </button>
      </div>
    `).join('');
  },

  renderReady(list) {
    const el = document.getElementById('colReadyBody');
    if (!list.length) {
      el.innerHTML = '<div class="text-center text-muted small py-5">No orders waiting at counter or table.</div>';
      return;
    }
    el.innerHTML = list.map(o => {
      const isTbl = o.service_mode === 'table_service';
      const targetInfo = isTbl
        ? `<div class="fw-bold mb-2 text-primary"><i class="bi bi-grid-3x3-gap me-1"></i>Serve to Table ${EC.escapeHtml(o.table_number || '-')}</div>`
        : `<div class="fw-bold mb-2" style="color:var(--ec-green);">Token: ${EC.escapeHtml(o.collection_token || '-')}</div>`;
      const btnHtml = isTbl
        ? `<button type="button" class="btn btn-espresso flex-grow-1 rounded-3 py-2 fw-bold" onclick="ECKitchen.markServed(${o.id}, '${EC.escapeHtml(o.table_number || '')}')">MARK SERVED</button>`
        : `<button type="button" class="btn btn-espresso flex-grow-1 rounded-3 py-2 fw-bold" onclick="ECKitchen.handedOver(${o.id}, '${EC.escapeHtml(o.collection_token || '')}')">HANDED OVER</button>`;
      return `
      <div class="p-3 rounded-4 border bg-white shadow-sm mb-3">
        <div class="d-flex justify-content-between align-items-center mb-1">
          <div><strong style="color:var(--ec-espresso);">${EC.escapeHtml(o.order_code)}</strong> ${this.serviceBadge(o)}</div>
          <small class="text-muted">${EC.escapeHtml(o.time_label)}</small>
        </div>
        <div class="small fw-medium mb-2">${this.formatItems(o.items)}</div>
        ${targetInfo}
        <div class="d-flex gap-2">${btnHtml}</div>
      </div>`;
    }).join('');
  },

  renderCompleted(completed, cancelled) {
    const el = document.getElementById('completedTodayBody');
    if (!el) return;
    const all = [...completed, ...cancelled];
    if (!all.length) {
      el.innerHTML = '<tr><td colspan="5" class="text-center text-muted py-3">No completed or cancelled orders today yet.</td></tr>';
      return;
    }
    el.innerHTML = all.map(o => `
      <tr>
        <td class="fw-bold">${EC.escapeHtml(o.order_code)}</td>
        <td>${EC.escapeHtml(o.customer_name)}</td>
        <td class="small">${this.formatItems(o.items)}</td>
        <td>${o.service_mode === 'table_service' ? `<span class="badge ec-badge-chocolate">Table ${EC.escapeHtml(o.table_number || '-')}</span>` : (o.collection_token ? `<span class="badge ec-badge-caramel">${EC.escapeHtml(o.collection_token)}</span>` : '-')}</td>
        <td><span class="badge ${(o.order_status === 'collected' || o.order_status === 'served') ? 'text-bg-success' : 'text-bg-danger'}">${EC.escapeHtml(o.order_status.toUpperCase())}</span></td>
      </tr>
    `).join('');
  },

  renderLowStock(items) {
    const el = document.getElementById('kitchenLowStockList');
    if (!el) return;
    if (!items.length) {
      el.innerHTML = '<div class="small text-success"><i class="bi bi-check-circle me-1"></i> All ingredient stocks are healthy.</div>';
      return;
    }
    el.innerHTML = items.map(i => `
      <div class="d-flex justify-content-between align-items-center py-1 border-bottom small">
        <span class="fw-semibold text-danger">${EC.escapeHtml(i.name)}</span>
        <span>${i.current_stock}${i.unit} (min ${i.min_stock_level}${i.unit})</span>
      </div>
    `).join('');
  },

  renderWorkload(staff) {
    const el = document.getElementById('kitchenWorkloadList');
    if (!el) return;
    el.innerHTML = (staff || []).map(s => `
      <span class="badge rounded-pill text-bg-light border px-3 py-2">${EC.escapeHtml(s.name)}: <strong>${s.active_count}</strong> active</span>
    `).join('');
  },

  async acceptOrder(orderId) {
    const res = await EC.api('api/kitchen_api.php?action=accept', { method: 'POST', body: { order_id: orderId } });
    if (res.ok) {
      EC.toast(`Order accepted (Est. ${res.estimated_prep_min} min)`, 'success');
      this.poll();
    } else EC.toast(res.error || 'Failed', 'error');
  },

  openReject(orderId, code) {
    document.getElementById('rejectOrderId').value = orderId;
    document.getElementById('rejectOrderCode').textContent = code;
    new bootstrap.Modal(document.getElementById('rejectOrderModal')).show();
  },

  async confirmReject() {
    const orderId = document.getElementById('rejectOrderId').value;
    const reason = document.getElementById('rejectReasonInput').value.trim();
    const res = await EC.api('api/kitchen_api.php?action=reject', { method: 'POST', body: { order_id: orderId, reason } });
    bootstrap.Modal.getInstance(document.getElementById('rejectOrderModal'))?.hide();
    if (res.ok) {
      EC.toast('Order rejected & stock restored', 'warning');
      this.poll();
    } else EC.toast(res.error || 'Failed', 'error');
  },

  async markReady(orderId) {
    const res = await EC.api('api/kitchen_api.php?action=mark_ready', { method: 'POST', body: { order_id: orderId } });
    if (res.ok) {
      EC.toast(res.token ? `Order ready! Token generated: ${res.token}` : 'Order marked Ready for Table Service!', 'success');
      this.poll();
    } else EC.toast(res.error || 'Failed', 'error');
  },

  async markServed(orderId, tableNum) {
    const res = await EC.api('api/kitchen_api.php?action=handed_over', {
      method: 'POST',
      body: { order_id: orderId }
    });
    if (res.ok) {
      EC.toast(`Order served to Table ${tableNum}! Mark the table empty once customer leaves & plates are cleared.`, 'success');
      this.poll();
    } else EC.toast(res.error || 'Failed', 'error');
  },

  async freeTable(tableId, tableNum) {
    if (!confirm(`Confirm Table ${tableNum} is cleaned and customer has left?\n\nThis will mark ${tableNum} as FREE for new orders.`)) return;
    const res = await EC.api('api/kitchen_api.php?action=free_table', {
      method: 'POST',
      body: { table_id: tableId }
    });
    if (res.ok) {
      EC.toast(`Table ${tableNum} is now FREE / available!`, 'success');
      this.poll();
    } else EC.toast(res.error || 'Could not free table', 'error');
  },

  async handedOver(orderId, expectedToken) {
    const entered = prompt(`Verify collection token before handover (expected ${expectedToken}):`, expectedToken);
    if (entered === null) return;
    const res = await EC.api('api/kitchen_api.php?action=handed_over', {
      method: 'POST',
      body: { order_id: orderId, token: entered }
    });
    if (res.ok) {
      EC.toast('Token verified & Order marked Collected!', 'success');
      this.poll();
    } else EC.toast(res.error || 'Verification failed', 'error');
  }
};

document.addEventListener('DOMContentLoaded', () => {
  ECKitchen.init();
  const sndBtn = document.getElementById('toggleSoundBtn');
  if (sndBtn) {
    sndBtn.addEventListener('click', () => {
      ECKitchen.soundEnabled = !ECKitchen.soundEnabled;
      sndBtn.innerHTML = ECKitchen.soundEnabled
        ? '<i class="bi bi-volume-up"></i> Sound ON'
        : '<i class="bi bi-volume-mute"></i> Sound OFF';
    });
  }
});

