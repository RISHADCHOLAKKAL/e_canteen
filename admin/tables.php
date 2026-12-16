<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../services/TableService.php';
require_once __DIR__ . '/../services/NotificationService.php';
require_role(['admin']);

$serviceMode = TableService::getServiceMode();
$tables = TableService::listTablesWithOrders();

$availCnt = 0; $occCnt = 0; $disCnt = 0; $pendTableCnt = 0; $compTableCnt = 0;
foreach ($tables as $t) {
    if ((int)$t['is_active'] !== 1 || $t['status'] === 'disabled') $disCnt++;
    elseif ($t['status'] === 'occupied') $occCnt++;
    else $availCnt++;
    if ($t['pending_count'] > 0) $pendTableCnt++;
    if ($t['completed_count'] > 0) $compTableCnt++;
}

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$baseQrUrl = $scheme . '://' . $host . app_url('menu.php?qr=');

$pageTitle = 'Table Management & Service Mode';
$adminActive = 'tables';
require_once __DIR__ . '/../includes/admin_sidebar.php';
?>
<!-- Service Mode Control Banner -->
<div class="ec-panel mb-4" style="background:linear-gradient(120deg, var(--ec-bg-warm), var(--ec-surface-soft));">
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
    <div>
      <div class="small fw-bold text-uppercase" style="color:var(--ec-caramel); letter-spacing:0.08em;">Canteen Service Mode</div>
      <h5 class="font-serif fw-bold mb-1" style="color:var(--ec-espresso);">
        Active Mode:
        <span class="badge rounded-pill ms-1 <?= $serviceMode === 'table_service' ? 'ec-badge-chocolate' : ($serviceMode === 'both' ? 'ec-badge-caramel' : 'ec-badge-sage') ?>">
          <?= $serviceMode === 'table_service' ? 'MODE A: TABLE SERVICE' : ($serviceMode === 'both' ? 'MODE C: TABLE + SELF-SERVICE' : 'MODE B: SELF-SERVICE') ?>
        </span>
      </h5>
      <small class="text-muted">Switching modes preserves all existing orders with their original service mode and table assignment.</small>
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2">
      <button type="button" class="btn <?= $serviceMode === 'table_service' ? 'btn-espresso' : 'btn-outline-espresso' ?> btn-sm"
              onclick="switchServiceMode('table_service')">
        <i class="bi bi-grid-3x3-gap me-1"></i> Table Service
      </button>
      <button type="button" class="btn <?= $serviceMode === 'self_service' ? 'btn-espresso' : 'btn-outline-espresso' ?> btn-sm"
              onclick="switchServiceMode('self_service')">
        <i class="bi bi-upc-scan me-1"></i> Self-Service (Token)
      </button>
      <button type="button" class="btn <?= $serviceMode === 'both' ? 'btn-espresso' : 'btn-outline-espresso' ?> btn-sm"
              onclick="switchServiceMode('both')">
        <i class="bi bi-sliders me-1"></i> Table + Self-Service
      </button>
    </div>
  </div>
</div>

<!-- Visual Summary Counters -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-4 col-xl">
    <div class="ec-kpi-card ec-kpi-green h-100">
      <div class="small text-muted">Available Tables</div>
      <div class="fs-3 fw-bold text-success"><?= $availCnt ?></div>
    </div>
  </div>
  <div class="col-6 col-md-4 col-xl">
    <div class="ec-kpi-card ec-kpi-amber h-100">
      <div class="small text-muted">Occupied Tables</div>
      <div class="fs-3 fw-bold" style="color:var(--ec-amber);"><?= $occCnt ?></div>
    </div>
  </div>
  <div class="col-6 col-md-4 col-xl">
    <div class="ec-kpi-card ec-kpi-red h-100">
      <div class="small text-muted">Disabled Tables</div>
      <div class="fs-3 fw-bold text-danger"><?= $disCnt ?></div>
    </div>
  </div>
  <div class="col-6 col-md-6 col-xl">
    <div class="ec-kpi-card ec-kpi-blue h-100">
      <div class="small text-muted">With Pending Orders</div>
      <div class="fs-3 fw-bold" style="color:var(--ec-espresso);"><?= $pendTableCnt ?></div>
    </div>
  </div>
  <div class="col-6 col-md-6 col-xl">
    <div class="ec-kpi-card h-100">
      <div class="small text-muted">Completed Today</div>
      <div class="fs-3 fw-bold" style="color:var(--ec-espresso);"><?= $compTableCnt ?></div>
    </div>
  </div>
</div>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <div class="d-flex gap-2 align-items-center small">
    <span class="badge ec-badge-sage">Available</span>
    <span class="badge ec-badge-amber">Occupied</span>
    <span class="badge ec-badge-terracotta">Disabled</span>
  </div>
  <button type="button" class="btn btn-canteen" onclick="openAddTable()">+ Add New Table</button>
</div>

<!-- Visual Table Cards Grid -->
<div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3">
  <?php foreach ($tables as $t):
    $isDisabled = ((int)$t['is_active'] !== 1 || $t['status'] === 'disabled');
    $isOccupied = (!$isDisabled && $t['status'] === 'occupied');
    $borderCls = $isDisabled ? 'border-secondary opacity-75' : ($isOccupied ? 'border-warning border-2' : 'border-success');
    $statusBadge = $isDisabled ? '<span class="badge ec-badge-terracotta">Disabled</span>'
      : ($isOccupied ? '<span class="badge ec-badge-amber">Occupied</span>' : '<span class="badge ec-badge-sage">Available</span>');
  ?>
    <div class="col">
      <div class="ec-panel h-100 d-flex flex-column justify-content-between <?= $borderCls ?>">
        <div>
          <div class="d-flex justify-content-between align-items-start mb-2">
            <div>
              <h4 class="font-serif fw-bold mb-0" style="color:var(--ec-espresso);"><?= e($t['table_number']) ?></h4>
              <small class="text-muted"><i class="bi bi-people me-1"></i>Capacity: <?= (int)$t['capacity'] ?> seats</small>
            </div>
            <?= $statusBadge ?>
          </div>

          <!-- Active Orders on this Table -->
          <div class="my-3 p-2 rounded-3 small" style="background:var(--ec-surface-soft); min-height:66px;">
            <?php if (!empty($t['active_orders'])): ?>
              <div class="fw-semibold text-danger mb-1">Active Orders (<?= $t['pending_count'] ?>):</div>
              <?php foreach ($t['active_orders'] as $ao): ?>
                <div class="d-flex justify-content-between align-items-center mb-1">
                  <span><strong><?= e($ao['order_code']) ?></strong> · <?= e($ao['customer_name']) ?></span>
                  <span class="badge text-bg-light border"><?= e(order_status_label($ao['order_status'])) ?></span>
                </div>
              <?php endforeach; ?>
            <?php else: ?>
              <div class="text-muted">No active pending orders</div>
            <?php endif; ?>
            <?php if ($t['completed_count'] > 0): ?>
              <div class="text-success mt-1"><i class="bi bi-check2-circle"></i> <?= $t['completed_count'] ?> completed today</div>
            <?php endif; ?>
          </div>
        </div>

        <div class="d-flex flex-wrap gap-1 pt-2 border-top" style="border-color:var(--ec-border)!important;">
          <button type="button" class="btn btn-sm btn-espresso flex-grow-1"
                  onclick='openQrModal(<?= json_encode($t) ?>)'>
            <i class="bi bi-qr-code"></i> QR
          </button>
          <button type="button" class="btn btn-sm btn-outline-espresso"
                  onclick='openEditTable(<?= json_encode($t) ?>)'>Edit</button>
          <?php if ($isOccupied && $t['pending_count'] === 0): ?>
            <button type="button" class="btn btn-sm btn-success" onclick="toggleTableOp(<?= (int)$t['id'] ?>, 'mark_available')">Free</button>
          <?php endif; ?>
          <button type="button" class="btn btn-sm <?= $isDisabled ? 'btn-outline-success' : 'btn-outline-warning' ?>"
                  onclick="toggleTableOp(<?= (int)$t['id'] ?>, 'toggle_active')">
            <?= $isDisabled ? 'Enable' : 'Disable' ?>
          </button>
          <button type="button" class="btn btn-sm btn-outline-danger" onclick="deleteTable(<?= (int)$t['id'] ?>, '<?= e($t['table_number']) ?>')" title="Delete">
            <i class="bi bi-trash"></i>
          </button>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<!-- Add / Edit Table Modal -->
<div class="modal fade" id="tableModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content rounded-4" id="tableForm">
      <div class="modal-header"><h5 class="modal-title fw-bold" id="tableModalTitle">Add Table</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body row g-3">
        <input type="hidden" name="id" id="tId" value="0">
        <div class="col-6">
          <label class="form-label small fw-semibold">Table Number *</label>
          <input name="table_number" id="tNumber" class="form-control" placeholder="e.g. T09" required>
        </div>
        <div class="col-6">
          <label class="form-label small fw-semibold">Capacity (Seats)</label>
          <input name="capacity" id="tCapacity" type="number" min="1" max="20" class="form-control" value="4" required>
        </div>
        <div class="col-12">
          <label class="form-check">
            <input type="checkbox" name="is_active" id="tActive" value="1" class="form-check-input" checked>
            Table Enabled (Available for Customer Ordering)
          </label>
        </div>
      </div>
      <div class="modal-footer"><button type="submit" class="btn btn-canteen">Save Table</button></div>
    </form>
  </div>
</div>

<!-- Table QR Modal -->
<div class="modal fade" id="qrModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content rounded-4 text-center">
      <div class="modal-header"><h5 class="modal-title fw-bold">Table QR Standee: <span id="qrTableTitle"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body p-4" id="qrPrintableArea">
        <h4 class="font-serif fw-bold mb-1" style="color:var(--ec-espresso);">E-Canteen Smart Table</h4>
        <div class="badge ec-badge-chocolate mb-3 fs-6" id="qrTableNumBadge"></div>
        <div id="tableQrRender" class="d-inline-block p-3 bg-white border rounded-4 shadow-sm mb-3"></div>
        <div class="small text-muted mb-2">Scan to order directly for this table</div>
        <div class="small bg-light p-2 rounded-3 text-break" id="qrUrlPreview"></div>
      </div>
      <div class="modal-footer justify-content-between">
        <button type="button" class="btn btn-sm btn-outline-warning" id="regenQrBtn">Regenerate QR</button>
        <div class="d-flex gap-2">
          <a id="openQrLink" href="#" target="_blank" class="btn btn-sm btn-outline-espresso">Test Link</a>
          <button type="button" class="btn btn-sm btn-espresso" onclick="window.print()"><i class="bi bi-printer me-1"></i> Print QR</button>
        </div>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.min.js"></script>
<script>
const baseQrUrl = <?= json_encode($baseQrUrl) ?>;
function getModal(id) {
  return bootstrap.Modal.getOrCreateInstance(document.getElementById(id));
}

async function switchServiceMode(mode) {
  const labels = {
    table_service: 'MODE A: TABLE SERVICE',
    self_service: 'MODE B: SELF-SERVICE',
    both: 'MODE C: TABLE + SELF-SERVICE'
  };
  const label = labels[mode] || mode;
  if (!confirm(`Switch Canteen Service Mode to ${label}?\n\nActive orders will keep their original service mode until completion.`)) return;
  const res = await EC.api('api/tables_api.php?action=set_service_mode', { method: 'POST', body: { service_mode: mode } });
  if (res.ok) location.reload();
  else EC.toast(res.error || 'Failed to switch mode', 'error');
}

function openAddTable() {
  document.getElementById('tableModalTitle').textContent = 'Add New Table';
  document.getElementById('tableForm').reset();
  document.getElementById('tId').value = 0;
  document.getElementById('tActive').checked = true;
  getModal('tableModal').show();
}

function openEditTable(t) {
  document.getElementById('tableModalTitle').textContent = 'Edit Table ' + t.table_number;
  document.getElementById('tId').value = t.id;
  document.getElementById('tNumber').value = t.table_number;
  document.getElementById('tCapacity').value = t.capacity;
  document.getElementById('tActive').checked = Number(t.is_active) === 1;
  getModal('tableModal').show();
}

document.getElementById('tableForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const data = {
    id: document.getElementById('tId').value,
    table_number: document.getElementById('tNumber').value,
    capacity: document.getElementById('tCapacity').value,
    is_active: document.getElementById('tActive').checked ? 1 : 0,
  };
  const res = await EC.api('api/tables_api.php?action=save_table', { method: 'POST', body: data });
  if (res.ok) location.reload();
  else EC.toast(res.error || 'Error saving table', 'error');
});

async function toggleTableOp(id, op) {
  const res = await EC.api('api/tables_api.php?action=toggle_table', { method: 'POST', body: { id, op } });
  if (res.ok) location.reload();
  else EC.toast(res.error || 'Action failed', 'error');
}

async function deleteTable(id, num) {
  if (!confirm(`Delete table ${num}? Historical orders will be preserved.`)) return;
  const res = await EC.api('api/tables_api.php?action=delete_table', { method: 'POST', body: { id } });
  if (res.ok) location.reload();
  else EC.toast(res.error || 'Cannot delete table', 'error');
}

function renderQrIntoModal(tableNum, qrCode, tableId) {
  const fullUrl = baseQrUrl + encodeURIComponent(qrCode);
  document.getElementById('qrTableTitle').textContent = tableNum;
  document.getElementById('qrTableNumBadge').textContent = 'Table ' + tableNum;
  document.getElementById('qrUrlPreview').textContent = fullUrl;
  document.getElementById('openQrLink').href = fullUrl;

  const target = document.getElementById('tableQrRender');
  if (typeof qrcode === 'function') {
    const q = qrcode(0, 'M');
    q.addData(fullUrl);
    q.make();
    target.innerHTML = q.createSvgTag({ cellSize: 4, margin: 2 });
  } else {
    target.textContent = qrCode;
  }

  document.getElementById('regenQrBtn').onclick = async () => {
    if (!confirm('Regenerating QR will invalidate old printed stickers for ' + tableNum + '. Continue?')) return;
    const res = await EC.api('api/tables_api.php?action=regenerate_qr', { method: 'POST', body: { id: tableId } });
    if (res.ok) {
      EC.toast('New QR code generated!', 'success');
      renderQrIntoModal(tableNum, res.qr_code, tableId);
    } else EC.toast(res.error || 'Error', 'error');
  };
}

function openQrModal(t) {
  renderQrIntoModal(t.table_number, t.qr_code, t.id);
  getModal('qrModal').show();
}
</script>
</div></div></div>
<?php $hideFooter = true; require_once __DIR__ . '/../includes/footer.php'; ?>

