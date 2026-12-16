<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../ml/MLManager.php';

require_role(['admin'], true);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
}
require_api_csrf();
$data = read_json_input();
$action = $_GET['action'] ?? '';
$uid = current_user_id();

if ($action === 'train_model') {
    $key = trim($data['model_key'] ?? '');
    $res = MLManager::trainModel($key, 'manual', $uid);
    audit_log($uid, 'admin', 'ml_train_model', 'ml_model', null, "Model $key: " . json_encode($res));
    json_response($res);
}

if ($action === 'train_all') {
    $res = MLManager::trainAll('manual', $uid);
    audit_log($uid, 'admin', 'ml_train_all', 'ml_model', null, 'Trained all enabled ML models');
    json_response(['ok' => true, 'results' => $res]);
}

if ($action === 'toggle_model') {
    $id = (int)($data['model_id'] ?? 0);
    $enabled = !empty($data['is_enabled']) ? 1 : 0;
    db_execute("UPDATE ml_models SET is_enabled = ? WHERE id = ?", [$enabled, $id]);
    audit_log($uid, 'admin', 'ml_toggle', 'ml_model', $id, "Set enabled=$enabled");
    json_response(['ok' => true]);
}

if ($action === 'combo_decision') {
    $ruleId = (int)($data['rule_id'] ?? 0);
    $decision = ($data['decision'] ?? '') === 'approve' ? 'approved' : 'rejected';
    $customDiscount = isset($data['discount']) ? (float)$data['discount'] : null;

    $rule = db_fetch_one(
        "SELECT mbr.*, mbr.food_item_id AS antecedent_food_id, mbr.related_food_id AS consequent_food_id,
                f1.name AS ant_name, f1.student_price AS ant_price, f2.name AS con_name, f2.student_price AS con_price
         FROM ai_insights mbr
         JOIN food_items f1 ON f1.id = mbr.food_item_id
         JOIN food_items f2 ON f2.id = mbr.related_food_id
         WHERE mbr.id = ? AND mbr.insight_type = 'market_basket'",
        [$ruleId]
    );
    if (!$rule) {
        json_response(['ok' => false, 'error' => 'Suggestion not found.'], 404);
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        if ($decision === 'approved') {
            $origTotal = round((float)$rule['ant_price'] + (float)$rule['con_price'], 2);
            $disc = $customDiscount !== null ? max(1.0, $customDiscount) : (float)$rule['suggested_discount'];
            $comboPrice = max(5.0, round($origTotal - $disc, 2));
            $name = $rule['ant_name'] . ' + ' . $rule['con_name'];
            $desc = sprintf('AI Market Basket Combo (%.0f%% bought together, Lift %.2f)', $rule['confidence'] * 100, $rule['lift']);
            $itemsJson = json_encode([
                ['food_item_id' => (int)$rule['antecedent_food_id'], 'quantity' => 1],
                ['food_item_id' => (int)$rule['consequent_food_id'], 'quantity' => 1],
            ]);

            if ($rule['combo_offer_id']) {
                $pdo->prepare("UPDATE combo_offers SET items_json=?, original_total=?, combo_price=?, discount_amount=?, status='approved', is_active=1, approved_by=? WHERE id=?")
                    ->execute([$itemsJson, $origTotal, $comboPrice, $disc, $uid, $rule['combo_offer_id']]);
                $comboId = (int)$rule['combo_offer_id'];
            } else {
                $pdo->prepare("INSERT INTO combo_offers (name, description, items_json, original_total, combo_price, discount_amount, source, support_pct, confidence_pct, lift_score, status, is_active, approved_by) VALUES (?, ?, ?, ?, ?, ?, 'ai_apriori', ?, ?, ?, 'approved', 1, ?)")
                    ->execute([$name, $desc, $itemsJson, $origTotal, $comboPrice, $disc, round($rule['support'] * 100, 2), round($rule['confidence'] * 100, 2), $rule['lift'], $uid]);
                $comboId = (int)$pdo->lastInsertId();
            }
            $pdo->prepare("UPDATE ai_insights SET admin_status='approved', combo_offer_id=?, suggested_discount=?, suggested_combo_price=? WHERE id=?")
                ->execute([$comboId, $disc, $comboPrice, $ruleId]);
        } else {
            if ($rule['combo_offer_id']) {
                $pdo->prepare("UPDATE combo_offers SET status='rejected', is_active=0 WHERE id=?")->execute([$rule['combo_offer_id']]);
            }
            $pdo->prepare("UPDATE ai_insights SET admin_status='rejected' WHERE id=?")->execute([$ruleId]);
        }
        $pdo->commit();
        audit_log($uid, 'admin', 'combo_suggestion_' . $decision, 'market_basket_rule', $ruleId, "Decision: $decision");
        json_response(['ok' => true, 'status' => $decision]);
    } catch (Throwable $e) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => $e->getMessage()], 500);
    }
}

json_response(['ok' => false, 'error' => 'Unknown ML action'], 400);

