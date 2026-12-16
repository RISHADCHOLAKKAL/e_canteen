<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../services/NotificationService.php';
require_role(['admin']);

$models = db_fetch_all("SELECT * FROM ml_models ORDER BY id ASC");

$demandModel = db_fetch_one("SELECT status, is_enabled FROM ml_models WHERE model_key='demand_prediction'");
$wastageModel = db_fetch_one("SELECT status, is_enabled FROM ml_models WHERE model_key='wastage_prediction'");
$salesModel = db_fetch_one("SELECT status, is_enabled FROM ml_models WHERE model_key='sales_forecasting'");

$demandForecasts = ($demandModel && $demandModel['status'] === 'ready') ? db_fetch_all(
    "SELECT df.*, df.pred_qty AS pred_tomorrow_qty, f.name AS food_name
     FROM ai_insights df JOIN food_items f ON f.id=df.food_item_id
     WHERE df.insight_type = 'demand_forecast'
       AND df.forecast_date = (SELECT MAX(forecast_date) FROM ai_insights WHERE insight_type = 'demand_forecast')
     ORDER BY df.pred_qty DESC LIMIT 12"
) : [];

$wastageRisk = ($wastageModel && $wastageModel['status'] === 'ready') ? db_fetch_all(
    "SELECT df.food_item_id, f.name AS food_name, df.predicted_wastage_pct, df.recommended_prep_qty, df.pred_qty AS pred_tomorrow_qty
     FROM ai_insights df JOIN food_items f ON f.id=df.food_item_id
     WHERE df.insight_type = 'demand_forecast'
       AND df.forecast_date = (SELECT MAX(forecast_date) FROM ai_insights WHERE insight_type = 'demand_forecast')
     ORDER BY df.predicted_wastage_pct DESC LIMIT 8"
) : [];

$salesForecast = ($salesModel && $salesModel['status'] === 'ready') ? db_fetch_one(
    "SELECT sf.*, sf.pred_revenue AS pred_tomorrow_revenue, sf.pred_qty AS pred_tomorrow_orders,
            sf.food_item_id AS best_selling_food_id, f.name AS best_food_name
     FROM ai_insights sf LEFT JOIN food_items f ON f.id=sf.food_item_id
     WHERE sf.insight_type = 'sales_forecast'
     ORDER BY sf.forecast_date DESC LIMIT 1"
) : null;

$comboSuggestions = db_fetch_all(
    "SELECT mbr.*, f1.name AS ant_name, f2.name AS con_name
     FROM ai_insights mbr
     JOIN food_items f1 ON f1.id=mbr.food_item_id
     JOIN food_items f2 ON f2.id=mbr.related_food_id
     WHERE mbr.insight_type = 'market_basket'
     ORDER BY (mbr.admin_status='pending') DESC, mbr.confidence DESC LIMIT 10"
);

$trainingHistory = [];
foreach ($models as $m) {
    $runs = json_decode($m['training_history_json'] ?? '[]', true);
    if (!is_array($runs)) continue;
    foreach ($runs as $run) {
        $run['model_name'] = $m['name'];
        $trainingHistory[] = $run;
    }
}
usort($trainingHistory, fn($a, $b) => strcmp((string)($b['trained_at'] ?? ''), (string)($a['trained_at'] ?? '')));
$trainingHistory = array_slice($trainingHistory, 0, 15);

$predVsActual = db_fetch_all(
    "SELECT DATE_ADD(df.forecast_date, INTERVAL 1 DAY) AS prediction_date,
            f.name AS target_name,
            df.pred_qty AS predicted_value,
            COALESCE(SUM(oi.quantity), 0) AS actual_value,
            ABS(df.pred_qty - COALESCE(SUM(oi.quantity), 0)) AS error_abs
     FROM ai_insights df
     JOIN food_items f ON f.id = df.food_item_id
     LEFT JOIN orders o ON DATE(o.created_at) = DATE_ADD(df.forecast_date, INTERVAL 1 DAY)
       AND o.order_status NOT IN ('cancelled','rejected','refunded')
     LEFT JOIN order_items oi ON oi.order_id = o.id AND oi.food_item_id = df.food_item_id
     WHERE df.insight_type = 'demand_forecast'
       AND DATE_ADD(df.forecast_date, INTERVAL 1 DAY) < CURDATE()
     GROUP BY df.id, df.forecast_date, f.name, df.pred_qty
     ORDER BY prediction_date DESC LIMIT 15"
);

$activeSeason = current_season();

$pageTitle = 'AI Insights & ML Model Management';
$adminActive = 'ai';
require_once __DIR__ . '/../includes/admin_sidebar.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
  <div>
    <p class="small text-muted mb-0">Real PHP Machine Learning trained on MySQL historical records with temporal train/test evaluation.</p>
  </div>
  <button type="button" class="btn btn-canteen fw-bold" id="trainAllBtn" onclick="trainAllModels()">
    <i class="bi bi-play-circle me-1"></i> Train / Retrain All Enabled Models
  </button>
</div>

<!-- PDF Page 12 Core 4 Panels: Demand Prediction, Wastage Analysis, Combo Suggestions, Seasonal Trends -->
<div class="row g-4 mb-4">
  <!-- 1. Demand Prediction -->
  <div class="col-lg-6">
    <div class="ec-panel h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0" style="color:var(--ec-espresso);">DEMAND PREDICTION (Tomorrow / 7d / 30d)</h6>
        <span class="badge ec-badge-chocolate">Model 1</span>
      </div>
      <?php if (empty($demandForecasts)): ?>
        <div class="alert alert-warning small mb-0">Insufficient training data or model not trained yet. Click <strong>Train / Retrain</strong> below.</div>
      <?php else:
        $maxQ = max(1, (int)$demandForecasts[0]['pred_tomorrow_qty']);
        foreach (array_slice($demandForecasts, 0, 6) as $df):
          $wPct = min(100, round(((int)$df['pred_tomorrow_qty'] / $maxQ) * 100));
      ?>
        <div class="mb-2">
          <div class="d-flex justify-content-between small">
            <span class="fw-semibold"><?= e($df['food_name']) ?> <span class="badge bg-light text-dark border"><?= e(strtoupper($df['demand_tier'])) ?></span></span>
            <span>Tomorrow: <strong><?= (int)$df['pred_tomorrow_qty'] ?></strong> · 7d: <?= (int)$df['pred_7d_qty'] ?> · 30d: <?= (int)$df['pred_30d_qty'] ?></span>
          </div>
          <div class="progress" style="height:10px; background:var(--ec-surface-soft);">
            <div class="progress-bar" style="width:<?= $wPct ?>%; background:var(--ec-espresso);"></div>
          </div>
        </div>
      <?php endforeach; endif; ?>
      <div class="small text-muted fst-italic mt-3">Cook predicted portions to avoid stockouts.</div>
    </div>
  </div>

  <!-- 2. Wastage Analysis -->
  <div class="col-lg-6">
    <div class="ec-panel h-100" style="border-color:#E57373;">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold text-danger mb-0">WASTAGE ANALYSIS &amp; RECOMMENDED PREP</h6>
        <span class="badge text-bg-light border">Model 4</span>
      </div>
      <?php if (empty($wastageRisk)): ?>
        <div class="alert alert-warning small mb-0">Insufficient training data or model not trained yet.</div>
      <?php else: foreach (array_slice($wastageRisk, 0, 6) as $wr): ?>
        <div class="mb-2">
          <div class="d-flex justify-content-between small">
            <span class="fw-semibold"><?= e($wr['food_name']) ?></span>
            <span class="text-danger fw-bold"><?= number_format((float)$wr['predicted_wastage_pct'], 1) ?>% unsold · Prep: <?= (int)$wr['recommended_prep_qty'] ?></span>
          </div>
          <div class="progress" style="height:10px; background:#EDE7E0;">
            <div class="progress-bar bg-danger" style="width:<?= min(100, (float)$wr['predicted_wastage_pct'] * 3) ?>%;"></div>
          </div>
        </div>
      <?php endforeach; endif; ?>
      <div class="small text-muted fst-italic mt-3">Prepare recommended quantities for high-wastage red items.</div>
    </div>
  </div>

  <!-- 3. Combo Suggestions (Market Basket Apriori) -->
  <div class="col-lg-6">
    <div class="ec-panel h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0" style="color:var(--ec-secondary);">COMBO SUGGESTIONS (Apriori Market Basket)</h6>
        <span class="badge ec-badge-caramel">Model 3</span>
      </div>
      <?php if (empty($comboSuggestions)): ?>
        <div class="alert alert-warning small mb-0">Insufficient training data or no association rules mined yet.</div>
      <?php else: foreach (array_slice($comboSuggestions, 0, 4) as $cs): ?>
        <div class="p-3 rounded-3 border mb-2" style="background:#FFFDF9;">
          <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap">
            <div>
              <div class="fw-bold"><?= e($cs['ant_name']) ?> + <?= e($cs['con_name']) ?></div>
              <div class="small text-muted">
                <?= round((float)$cs['confidence'] * 100, 1) ?>% bought together · Support <?= round((float)$cs['support'] * 100, 1) ?>% · Lift <?= number_format((float)$cs['lift'], 2) ?>
              </div>
              <div class="small text-danger fw-semibold">Suggested discount: <?= e(money($cs['suggested_discount'])) ?> (Combo: <?= e(money($cs['suggested_combo_price'])) ?>)</div>
            </div>
            <div class="d-flex gap-1 align-items-center">
              <?php if ($cs['admin_status'] === 'approved'): ?>
                <span class="badge text-bg-success">APPROVED</span>
              <?php elseif ($cs['admin_status'] === 'rejected'): ?>
                <span class="badge text-bg-secondary">REJECTED</span>
              <?php endif; ?>
              <button type="button" class="btn btn-sm btn-success" onclick="decideCombo(<?= (int)$cs['id'] ?>, 'approve', <?= (float)$cs['suggested_discount'] ?>)">APPROVE</button>
              <button type="button" class="btn btn-sm btn-danger" onclick="decideCombo(<?= (int)$cs['id'] ?>, 'reject')">REJECT</button>
            </div>
          </div>
        </div>
      <?php endforeach; endif; ?>
    </div>
  </div>

  <!-- 4. Sales Forecast & Seasonal Trends -->
  <div class="col-lg-6">
    <div class="ec-panel h-100" style="border-color:#81C784;">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold text-success mb-0">SALES FORECAST &amp; SEASONAL TRENDS</h6>
        <span class="badge text-bg-light border">Model 7</span>
      </div>
      <?php if ($salesForecast): ?>
        <div class="row g-2 mb-3">
          <div class="col-4"><div class="p-2 rounded-3 bg-light text-center"><small class="text-muted d-block">Tomorrow</small><strong><?= e(money($salesForecast['pred_tomorrow_revenue'])) ?></strong></div></div>
          <div class="col-4"><div class="p-2 rounded-3 bg-light text-center"><small class="text-muted d-block">Next 7 Days</small><strong><?= e(money($salesForecast['pred_7d_revenue'])) ?></strong></div></div>
          <div class="col-4"><div class="p-2 rounded-3 bg-light text-center"><small class="text-muted d-block">Next 30 Days</small><strong><?= e(money($salesForecast['pred_30d_revenue'])) ?></strong></div></div>
        </div>
        <div class="small mb-3">
          Expected Tomorrow Orders: <strong><?= (int)$salesForecast['pred_tomorrow_orders'] ?></strong> ·
          Peak Hour: <strong><?= e($salesForecast['peak_hour_window']) ?></strong> ·
          Top Dish: <strong><?= e($salesForecast['best_food_name'] ?: '-') ?></strong>
        </div>
      <?php else: ?>
        <div class="alert alert-warning small mb-3">Sales Forecast: Insufficient training data or not trained yet.</div>
      <?php endif; ?>

      <div class="d-flex flex-column gap-2 small">
        <div class="p-2 px-3 rounded-3 border <?= $activeSeason === 'winter' ? 'border-warning bg-warning-subtle' : '' ?>">
          <strong>Winter <?= $activeSeason === 'winter' ? '(Active)' : '' ?>:</strong> Hot tea, veg soup &amp; warm snacks sell more
        </div>
        <div class="p-2 px-3 rounded-3 border <?= $activeSeason === 'summer' ? 'border-warning bg-warning-subtle' : '' ?>">
          <strong>Summer <?= $activeSeason === 'summer' ? '(Active)' : '' ?>:</strong> Lime juice &amp; cold coffee sell more
        </div>
        <div class="p-2 px-3 rounded-3 border <?= $activeSeason === 'exam' ? 'border-warning bg-warning-subtle' : '' ?>">
          <strong>Exam time <?= $activeSeason === 'exam' ? '(Active)' : '' ?>:</strong> Quick snacks, noodles &amp; coffee sell more
        </div>
      </div>
    </div>
  </div>
</div>

<!-- ML Models Registry & Evaluation Metrics -->
<div class="ec-panel mb-4">
  <h5 class="font-serif fw-bold mb-3">Machine Learning Models Registry</h5>
  <div class="table-responsive">
    <table class="ec-table">
      <thead>
        <tr><th>Model</th><th>Algorithm</th><th>Status</th><th>Records (Min)</th><th>Evaluation Metrics</th><th>Last Trained</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php foreach ($models as $m): ?>
          <tr>
            <td>
              <div class="fw-bold"><?= e($m['name']) ?></div>
              <small class="text-muted">v<?= e($m['version']) ?></small>
            </td>
            <td class="small"><?= e($m['algorithm']) ?></td>
            <td>
              <?php if ($m['status'] === 'ready'): ?>
                <span class="badge text-bg-success">READY</span>
              <?php elseif ($m['status'] === 'insufficient_data'): ?>
                <span class="badge text-bg-danger">Insufficient training data</span>
              <?php else: ?>
                <span class="badge text-bg-secondary"><?= e(strtoupper($m['status'])) ?></span>
              <?php endif; ?>
            </td>
            <td class="small"><?= (int)$m['current_records_count'] ?> / <?= (int)$m['min_records_required'] ?></td>
            <td class="small">
              <?php if ($m['status'] === 'ready'): ?>
                <?php if ($m['mae'] !== null): ?>MAE: <strong><?= number_format((float)$m['mae'], 2) ?></strong> · RMSE: <strong><?= number_format((float)$m['rmse'], 2) ?></strong><br><?php endif; ?>
                <?php if ($m['precision_score'] !== null): ?>P: <strong><?= number_format((float)$m['precision_score'], 2) ?></strong> · R: <strong><?= number_format((float)$m['recall_score'], 2) ?></strong><br><?php endif; ?>
                <?php if ($m['accuracy_pct'] !== null): ?>Eval Acc: <strong><?= number_format((float)$m['accuracy_pct'], 1) ?>%</strong><?php endif; ?>
              <?php else: ?>
                <span class="text-muted">Not evaluated yet</span>
              <?php endif; ?>
            </td>
            <td class="small"><?= $m['last_trained_at'] ? date('d M, h:i A', strtotime($m['last_trained_at'])) : 'Never' ?></td>
            <td>
              <div class="d-flex gap-1 align-items-center">
                <button type="button" class="btn btn-sm btn-canteen" onclick="trainSingle('<?= e($m['model_key']) ?>', this)">Train</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="toggleModel(<?= (int)$m['id'] ?>, <?= (int)$m['is_enabled'] ? 0 : 1 ?>)">
                  <?= (int)$m['is_enabled'] ? 'Disable' : 'Enable' ?>
                </button>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Predictions vs Actuals + Training History -->
<div class="row g-4">
  <div class="col-lg-6">
    <div class="ec-panel h-100">
      <h5 class="font-serif fw-bold mb-3">Predictions vs Actual Results</h5>
      <?php if (empty($predVsActual)): ?>
        <p class="small text-muted mb-0">Actual comparisons populate automatically as forecast dates pass and new orders arrive.</p>
      <?php else: ?>
        <div class="table-responsive">
          <table class="ec-table">
            <thead><tr><th>Date</th><th>Target</th><th>Predicted</th><th>Actual</th><th>Abs Error</th></tr></thead>
            <tbody>
              <?php foreach ($predVsActual as $pa): ?>
                <tr>
                  <td class="small"><?= e($pa['prediction_date']) ?></td>
                  <td class="small fw-semibold"><?= e($pa['target_name']) ?></td>
                  <td><?= number_format((float)$pa['predicted_value'], 1) ?></td>
                  <td class="fw-bold"><?= number_format((float)$pa['actual_value'], 1) ?></td>
                  <td class="small text-muted"><?= number_format((float)$pa['error_abs'], 1) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="ec-panel h-100">
      <h5 class="font-serif fw-bold mb-3">Model Training History</h5>
      <div class="table-responsive">
        <table class="ec-table">
          <thead><tr><th>Model</th><th>Ver</th><th>Records</th><th>Status</th><th>Time</th></tr></thead>
          <tbody>
            <?php foreach ($trainingHistory as $th): ?>
              <tr>
                <td class="small fw-semibold"><?= e($th['model_name']) ?></td>
                <td class="small">v<?= e($th['version']) ?></td>
                <td class="small"><?= (int)$th['records_used'] ?></td>
                <td><span class="badge <?= $th['status'] === 'success' ? 'text-bg-success' : 'text-bg-danger' ?>"><?= e($th['status']) ?></span></td>
                <td class="small"><?= (int)$th['duration_ms'] ?>ms · <?= date('d M, h:i A', strtotime($th['trained_at'])) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<script>
async function trainSingle(key, btn) {
  if (btn) { btn.disabled = true; btn.textContent = 'Training...'; }
  const res = await EC.api('api/ml_api.php?action=train_model', { method: 'POST', body: { model_key: key } });
  if (res.ok) {
    EC.toast('Model trained successfully!', 'success');
    setTimeout(() => location.reload(), 600);
  } else {
    EC.toast(res.message || res.error || 'Training note', 'warning');
    setTimeout(() => location.reload(), 900);
  }
}

async function trainAllModels() {
  const btn = document.getElementById('trainAllBtn');
  btn.disabled = true;
  btn.textContent = 'Training enabled ML models...';
  const res = await EC.api('api/ml_api.php?action=train_all', { method: 'POST', body: {} });
  if (res.ok) {
    EC.toast('All enabled ML models trained & evaluated!', 'success');
    setTimeout(() => location.reload(), 700);
  } else {
    EC.toast(res.error || 'Error', 'error');
    btn.disabled = false;
  }
}

async function toggleModel(id, enable) {
  const res = await EC.api('api/ml_api.php?action=toggle_model', { method: 'POST', body: { model_id: id, is_enabled: enable } });
  if (res.ok) location.reload();
}

async function decideCombo(ruleId, decision, currentDisc = 5) {
  let discount = currentDisc;
  if (decision === 'approve') {
    const val = prompt('Confirm or modify combo discount (Rs.):', currentDisc);
    if (val === null) return;
    discount = Number(val) || currentDisc;
  }
  const res = await EC.api('api/ml_api.php?action=combo_decision', {
    method: 'POST',
    body: { rule_id: ruleId, decision, discount }
  });
  if (res.ok) location.reload();
  else EC.toast(res.error || 'Failed', 'error');
}

</script>
</div></div></div>
<?php $hideFooter = true; require_once __DIR__ . '/../includes/footer.php'; ?>

