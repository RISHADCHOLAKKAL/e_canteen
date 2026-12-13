<?php
/**
 * MODEL 1: Food Demand Prediction
 * Ridge Regression + Day-of-Week Cyclical, Holiday, Exam & Seasonal Features
 */

require_once __DIR__ . '/MLHelper.php';

class DemandPredictor {
    public static function trainAndPredict(string $triggerType = 'manual', ?int $trainedBy = null): array {
        $start = microtime(true);
        $model = MLHelper::getModelRow('demand_prediction');
        if (!$model || (int)$model['is_enabled'] !== 1) {
            return ['ok' => false, 'error' => 'Model is disabled or missing.'];
        }
        $modelId = (int)$model['id'];
        $minReq = (int)$model['min_records_required'];

        $activeSeason = get_setting('current_season', 'winter');
        $rows = db_fetch_all(
            "SELECT oi.food_item_id, DATE(o.created_at) AS order_date, SUM(oi.quantity) AS qty,
                    DAYOFWEEK(o.created_at) AS dow, MONTH(o.created_at) AS mon,
                    IF(DAYOFWEEK(o.created_at) IN (1,7), 'weekend', 'working_day') AS day_type
             FROM order_items oi
             JOIN orders o ON o.id = oi.order_id
             WHERE o.payment_status = 'paid' AND o.order_status NOT IN ('cancelled','rejected')
               AND DATE(o.created_at) < CURDATE()
             GROUP BY oi.food_item_id, DATE(o.created_at)
             ORDER BY DATE(o.created_at) ASC, oi.food_item_id ASC"
        );

        $count = count($rows);
        if ($count < $minReq) {
            return MLHelper::markInsufficient($modelId, $count, $minReq, $triggerType, $trainedBy, (int)((microtime(true) - $start) * 1000));
        }

        // Build per-item rolling lag features without future leakage
        $itemHistory = [];
        $X = [];
        $y = [];
        $dates = [];
        foreach ($rows as $r) {
            $fid = (int)$r['food_item_id'];
            $hist = $itemHistory[$fid] ?? [];
            $lag1 = empty($hist) ? (float)$r['qty'] : (float)end($hist);
            $last7 = array_slice($hist, -7);
            $roll7 = empty($last7) ? (float)$r['qty'] : (array_sum($last7) / count($last7));

            $dow = (int)$r['dow']; // 1=Sun..7=Sat
            $angle = 2 * M_PI * ($dow / 7.0);
            $isWeekend = ($r['day_type'] === 'weekend' || $dow === 1) ? 1.0 : 0.0;
            $isHoliday = $r['day_type'] === 'holiday' ? 1.0 : 0.0;
            $isExam    = $r['day_type'] === 'exam_period' ? 1.0 : 0.0;
            $isWinter  = $activeSeason === 'winter' ? 1.0 : 0.0;
            $isSummer  = $activeSeason === 'summer' ? 1.0 : 0.0;

            $X[] = [1.0, sin($angle), cos($angle), $isWeekend, $isHoliday, $isExam, $isWinter, $isSummer, $lag1, $roll7];
            $y[] = (float)$r['qty'];
            $dates[] = $r['order_date'];

            $itemHistory[$fid][] = (float)$r['qty'];
        }

        // Temporal 80/20 split
        $splitIdx = max(10, (int)floor($count * 0.8));
        $Xtrain = array_slice($X, 0, $splitIdx);
        $yTrain = array_slice($y, 0, $splitIdx);
        $Xtest  = array_slice($X, $splitIdx);
        $yTest  = array_slice($y, $splitIdx);

        $weights = MLHelper::solveRidgeRegression($Xtrain, $yTrain, 1.5);
        $predsTest = [];
        foreach ($Xtest as $row) {
            $predsTest[] = max(0.0, MLHelper::predictLinear($weights, $row));
        }
        $metrics = MLHelper::regressionMetrics($yTest, $predsTest);

        // Retrain on full historical set for forward predictions
        $fullWeights = MLHelper::solveRidgeRegression($X, $y, 1.5);

        // Forecast tomorrow, next 7 days, and next 30 days for each active food item
        $foods = db_fetch_all("SELECT * FROM food_items");
        $tomorrowDate = date('Y-m-d', strtotime('+1 day'));
        $calTomorrow = null;
        $holidayTom = null;

        $tomorrowPreds = [];
        foreach ($foods as $f) {
            $fid = (int)$f['id'];
            $hist = $itemHistory[$fid] ?? [];
            $histCount = count($hist);
            $lag1 = empty($hist) ? 0.0 : (float)end($hist);
            $last7 = array_slice($hist, -7);
            $roll7 = empty($last7) ? 0.0 : (array_sum($last7) / count($last7));

            // Simulate next 30 days day-by-day
            $qtyTomorrow = 0;
            $qty7d = 0;
            $qty30d = 0;
            $simLag = $lag1;
            $simRoll = $roll7;

            for ($d = 1; $d <= 30; $d++) {
                $ts = strtotime("+$d day");
                $dStr = date('Y-m-d', $ts);
                $dow = (int)date('w', $ts) + 1;
                $angle = 2 * M_PI * ($dow / 7.0);
                $isWeekend = ($dow === 1) ? 1.0 : 0.0;
                $isHol = ($d === 1 && $holidayTom) ? 1.0 : 0.0;
                $isExam = ($calTomorrow && $calTomorrow['day_type'] === 'exam_period') ? 1.0 : 0.0;
                $isWin = $activeSeason === 'winter' ? 1.0 : 0.0;
                $isSum = $activeSeason === 'summer' ? 1.0 : 0.0;

                // Seasonal item boost from item tag
                $seasonMult = ($f['season_tag'] === $activeSeason) ? 1.15 : 1.0;
                if ($isHol > 0) {
                    $qDay = 0;
                } else {
                    $feat = [1.0, sin($angle), cos($angle), $isWeekend, $isHol, $isExam, $isWin, $isSum, $simLag, $simRoll];
                    $raw = max(0.0, MLHelper::predictLinear($fullWeights, $feat) * $seasonMult);
                    $qDay = (int)round($histCount > 0 ? $raw : 0);
                }

                if ($d === 1) $qtyTomorrow = $qDay;
                if ($d <= 7) $qty7d += $qDay;
                $qty30d += $qDay;
                $simLag = $qDay;
                $simRoll = ($simRoll * 6.0 + $qDay) / 7.0;
            }

            $tomorrowPreds[] = [
                'food' => $f,
                'q1' => $qtyTomorrow,
                'q7' => $qty7d,
                'q30' => $qty30d,
                'hist_count' => $histCount,
            ];
        }

        // Rank demand tiers dynamically by predicted quantity percentiles
        $q1Vals = array_column($tomorrowPreds, 'q1');
        sort($q1Vals);
        $p33 = $q1Vals[(int)floor(count($q1Vals) * 0.33)] ?? 5;
        $p66 = $q1Vals[(int)floor(count($q1Vals) * 0.66)] ?? 15;

        foreach ($tomorrowPreds as $tp) {
            $f = $tp['food'];
            $fid = (int)$f['id'];
            $q1 = $tp['q1'];
            $tier = $q1 >= $p66 ? 'high' : ($q1 <= $p33 ? 'low' : 'medium');
            $expRev = round($q1 * (float)$f['student_price'], 2);
            $rel = $tp['hist_count'] >= 14 ? "Trained on {$tp['hist_count']} historical days" : ($tp['hist_count'] > 0 ? "Limited item history ({$tp['hist_count']} days)" : 'Insufficient item history');
            $relLabel = $tp['hist_count'] >= 14 ? 'high' : ($tp['hist_count'] >= 5 ? 'medium' : 'low');

            db_execute(
                "INSERT INTO demand_forecasts (model_id, food_item_id, forecast_date, pred_tomorrow_qty, pred_7d_qty, pred_30d_qty, expected_tomorrow_revenue, demand_tier, recommended_prep_qty, reliability_note)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE pred_tomorrow_qty=VALUES(pred_tomorrow_qty), pred_7d_qty=VALUES(pred_7d_qty), pred_30d_qty=VALUES(pred_30d_qty), expected_tomorrow_revenue=VALUES(expected_tomorrow_revenue), demand_tier=VALUES(demand_tier), recommended_prep_qty=VALUES(recommended_prep_qty), reliability_note=VALUES(reliability_note)",
                [$modelId, $fid, $tomorrowDate, $q1, $tp['q7'], $tp['q30'], $expRev, $tier, $q1, $rel]
            );
        }

        $dur = (int)((microtime(true) - $start) * 1000);
        return MLHelper::recordTrained(
            $modelId,
            $count,
            count($Xtrain),
            count($Xtest),
            ['weights' => $fullWeights, 'features' => ['bias','sin_dow','cos_dow','weekend','holiday','exam','winter','summer','lag1','roll7']],
            $metrics,
            $triggerType,
            $trainedBy,
            $dur,
            "Trained Ridge Regression on $count daily item-demand records (80/20 temporal split)."
        );
    }
}

