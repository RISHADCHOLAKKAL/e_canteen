<?php
/**
 * MODEL 4: Food Wastage Prediction
 * Ridge Regression on prepared vs sold vs unsold + seasonal & day-type features
 */

require_once __DIR__ . '/MLHelper.php';

class WastagePredictor {
    public static function trainAndPredict(string $triggerType = 'manual', ?int $trainedBy = null): array {
        $start = microtime(true);
        $model = MLHelper::getModelRow('wastage_prediction');
        if (!$model || (int)$model['is_enabled'] !== 1) {
            return ['ok' => false, 'error' => 'Model is disabled or missing.'];
        }
        $modelId = (int)$model['id'];
        $minReq = (int)$model['min_records_required'];

        $activeSeason = get_setting('current_season', 'winter');
        $rows = db_fetch_all(
            "SELECT w.*, DAYOFWEEK(w.record_date) AS dow,
                    IF(DAYOFWEEK(w.record_date) IN (1,7), 'weekend', 'working_day') AS day_type
             FROM inventory_transactions w
             WHERE w.transaction_type = 'daily_wastage' AND w.food_item_id IS NOT NULL
             ORDER BY w.record_date ASC, w.food_item_id ASC"
        );
        $count = count($rows);
        if ($count < $minReq) {
            return MLHelper::markInsufficient($modelId, $count, $minReq, $triggerType, $trainedBy, (int)((microtime(true) - $start) * 1000));
        }

        $soldHist = [];
        $X = [];
        $y = [];
        foreach ($rows as $r) {
            $fid = (int)$r['food_item_id'];
            $h = $soldHist[$fid] ?? [];
            $last7 = array_slice($h, -7);
            $roll7Sold = empty($last7) ? (float)$r['sold_qty'] : (array_sum($last7) / count($last7));
            $isWeekend = ((int)$r['dow'] === 1 || $r['day_type'] === 'weekend') ? 1.0 : 0.0;
            $isExam    = 0.0;
            $isWinter  = $activeSeason === 'winter' ? 1.0 : 0.0;

            $X[] = [1.0, (float)$r['prepared_qty'], $roll7Sold, $isWeekend, $isExam, $isWinter];
            $y[] = (float)$r['unsold_qty'];
            $soldHist[$fid][] = (float)$r['sold_qty'];
        }

        $split = max(8, (int)floor($count * 0.8));
        $Xtrain = array_slice($X, 0, $split);
        $yTrain = array_slice($y, 0, $split);
        $Xtest  = array_slice($X, $split);
        $yTest  = array_slice($y, $split);

        $weights = MLHelper::solveRidgeRegression($Xtrain, $yTrain, 1.0);
        $preds = [];
        foreach ($Xtest as $row) {
            $preds[] = max(0.0, MLHelper::predictLinear($weights, $row));
        }
        $metrics = MLHelper::regressionMetrics($yTest, $preds);

        $fullWeights = MLHelper::solveRidgeRegression($X, $y, 1.0);

        // Update recommended preparation quantity & predicted wastage % in ai_insights
        $tomorrowDate = date('Y-m-d', strtotime('+1 day'));
        $season = get_setting('current_season', 'winter');
        $isWin = $season === 'winter' ? 1.0 : 0.0;
        $dow = (int)date('w', strtotime($tomorrowDate)) + 1;
        $isWk = ($dow === 1) ? 1.0 : 0.0;

        $foods = db_fetch_all("SELECT id, name FROM food_items");
        $itemSummaries = [];
        foreach ($foods as $f) {
            $fid = (int)$f['id'];
            $h = $soldHist[$fid] ?? [];
            $last7 = array_slice($h, -7);
            $roll7Sold = empty($last7) ? 10.0 : (array_sum($last7) / count($last7));

            $df = db_fetch_one("SELECT pred_qty AS pred_tomorrow_qty FROM ai_insights WHERE insight_type = 'demand_forecast' AND food_item_id = ? AND forecast_date = ?", [$fid, $tomorrowDate]);
            $predDemand = $df ? (int)$df['pred_tomorrow_qty'] : (int)round($roll7Sold);

            // Predict unsold if we prepared predDemand * 1.15
            $plannedPrep = max(1, (int)round($predDemand * 1.10));
            $predUnsold = max(0.0, MLHelper::predictLinear($fullWeights, [1.0, (float)$plannedPrep, $roll7Sold, $isWk, 0.0, $isWin]));
            $predWastePct = round(min(95.0, ($predUnsold / max(1, $plannedPrep)) * 100), 2);

            // Recommend optimal prep qty reducing wastage while covering demand
            $optPrep = max(0, (int)round($predDemand + max(1, round($predDemand * 0.05)) - ($predWastePct > 12 ? round($predUnsold * 0.5) : 0)));

            if ($df) {
                db_execute(
                    "UPDATE ai_insights SET recommended_prep_qty = ?, predicted_wastage_pct = ? WHERE insight_type = 'demand_forecast' AND food_item_id = ? AND forecast_date = ?",
                    [$optPrep, $predWastePct, $fid, $tomorrowDate]
                );
            }
            $itemSummaries[] = [
                'food_item_id' => $fid,
                'name' => $f['name'],
                'predicted_wastage_pct' => $predWastePct,
                'recommended_prep_qty' => $optPrep,
            ];
        }

        $dur = (int)((microtime(true) - $start) * 1000);
        return MLHelper::recordTrained(
            $modelId,
            $count,
            count($Xtrain),
            count($Xtest),
            ['weights' => $fullWeights, 'items' => $itemSummaries],
            $metrics,
            $triggerType,
            $trainedBy,
            $dur,
            "Trained wastage regression on $count preparation/sales records (80/20 temporal split)."
        );
    }
}

