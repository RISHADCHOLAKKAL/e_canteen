<?php
/**
 * MODEL 7: Sales & Revenue Forecasting
 * Time-Series Trend + Day-of-Week Regression for Tomorrow, 7-day, 30-day & Peak Hours
 */

require_once __DIR__ . '/MLHelper.php';

class SalesForecaster {
    public static function trainAndForecast(string $triggerType = 'manual', ?int $trainedBy = null): array {
        $start = microtime(true);
        $model = MLHelper::getModelRow('sales_forecasting');
        if (!$model || (int)$model['is_enabled'] !== 1) {
            return ['ok' => false, 'error' => 'Model is disabled or missing.'];
        }
        $modelId = (int)$model['id'];
        $minReq = (int)$model['min_records_required'];

        $dailyRows = db_fetch_all(
            "SELECT DATE(o.created_at) AS dt, SUM(o.total_amount) AS rev, COUNT(*) AS ord_cnt,
                    DAYOFWEEK(o.created_at) AS dow,
                    IF(DAYOFWEEK(o.created_at) IN (1,7), 'weekend', 'working_day') AS day_type
             FROM orders o
             WHERE o.payment_status = 'paid' AND o.order_status NOT IN ('cancelled','rejected')
               AND DATE(o.created_at) < CURDATE()
             GROUP BY DATE(o.created_at)
             ORDER BY DATE(o.created_at) ASC"
        );
        $count = count($dailyRows);
        if ($count < $minReq) {
            return MLHelper::markInsufficient($modelId, $count, $minReq, $triggerType, $trainedBy, (int)((microtime(true) - $start) * 1000));
        }

        $X = [];
        $yRev = [];
        $yOrd = [];
        $revHist = [];
        $ordHist = [];

        foreach ($dailyRows as $idx => $r) {
            $lagRev = empty($revHist) ? (float)$r['rev'] : (float)end($revHist);
            $last7Rev = array_slice($revHist, -7);
            $roll7Rev = empty($last7Rev) ? (float)$r['rev'] : (array_sum($last7Rev) / count($last7Rev));
            $dow = (int)$r['dow'];
            $angle = 2 * M_PI * ($dow / 7.0);
            $isWk = ($dow === 1 || $r['day_type'] === 'weekend') ? 1.0 : 0.0;
            $isExam = ($r['day_type'] === 'exam_period') ? 1.0 : 0.0;

            $X[] = [1.0, (float)$idx / max(1, $count), sin($angle), cos($angle), $isWk, $isExam, $lagRev, $roll7Rev];
            $yRev[] = (float)$r['rev'];
            $yOrd[] = (float)$r['ord_cnt'];
            $revHist[] = (float)$r['rev'];
            $ordHist[] = (float)$r['ord_cnt'];
        }

        $split = max(7, (int)floor($count * 0.8));
        $Xtrain = array_slice($X, 0, $split);
        $yTrain = array_slice($yRev, 0, $split);
        $Xtest  = array_slice($X, $split);
        $yTest  = array_slice($yRev, $split);

        $wRevTest = MLHelper::solveRidgeRegression($Xtrain, $yTrain, 1.5);
        $preds = [];
        foreach ($Xtest as $row) {
            $preds[] = max(0.0, MLHelper::predictLinear($wRevTest, $row));
        }
        $metrics = MLHelper::regressionMetrics($yTest, $preds);

        $wRev = MLHelper::solveRidgeRegression($X, $yRev, 1.5);
        $wOrd = MLHelper::solveRidgeRegression($X, $yOrd, 1.5);

        $avgOrdVal = array_sum($yOrd) > 0 ? (array_sum($yRev) / array_sum($yOrd)) : 50.0;
        $simLag = (float)end($revHist);
        $last7 = array_slice($revHist, -7);
        $simRoll = array_sum($last7) / count($last7);

        $revTom = 0.0; $rev7 = 0.0; $rev30 = 0.0; $ordTom = 0;
        for ($d = 1; $d <= 30; $d++) {
            $ts = strtotime("+$d day");
            $dow = (int)date('w', $ts) + 1;
            $angle = 2 * M_PI * ($dow / 7.0);
            $isWk = ($dow === 1) ? 1.0 : 0.0;
            $tNorm = ($count + $d) / max(1, $count);
            $feat = [1.0, $tNorm, sin($angle), cos($angle), $isWk, 0.0, $simLag, $simRoll];
            $predDayRev = max(0.0, MLHelper::predictLinear($wRev, $feat));
            if ($isWk > 0) $predDayRev *= 0.45;
            if ($d === 1) {
                $revTom = round($predDayRev, 2);
                $ordTom = max(1, (int)round($predDayRev / max(10.0, $avgOrdVal)));
            }
            if ($d <= 7) $rev7 += $predDayRev;
            $rev30 += $predDayRev;
            $simLag = $predDayRev;
            $simRoll = ($simRoll * 6.0 + $predDayRev) / 7.0;
        }

        // Peak hour from historical orders
        $peakRow = db_fetch_one(
            "SELECT HOUR(created_at) AS hr, COUNT(*) AS c FROM orders WHERE payment_status='paid' GROUP BY HOUR(created_at) ORDER BY c DESC LIMIT 1"
        );
        $pkHr = (int)($peakRow['hr'] ?? 12);
        $peakWindow = sprintf('%02d:00 - %02d:00', $pkHr, $pkHr + 1);

        $bestRow = db_fetch_one(
            "SELECT oi.food_item_id FROM order_items oi JOIN orders o ON o.id=oi.order_id WHERE o.payment_status='paid' GROUP BY oi.food_item_id ORDER BY SUM(oi.quantity) DESC LIMIT 1"
        );
        $bestFoodId = $bestRow ? (int)$bestRow['food_item_id'] : null;

        $tomorrowDate = date('Y-m-d', strtotime('+1 day'));
        $relNote = "Trained on $count historical sales days (MAE: Rs." . number_format((float)$metrics['mae'], 0) . ")";

        $existingSf = db_fetch_one("SELECT id FROM ai_insights WHERE insight_type = 'sales_forecast' AND forecast_date = ?", [$tomorrowDate]);
        if ($existingSf) {
            db_execute(
                "UPDATE ai_insights SET model_id=?, food_item_id=?, pred_revenue=?, pred_7d_revenue=?, pred_30d_revenue=?, pred_qty=?, peak_hour_window=?, note=? WHERE id=?",
                [$modelId, $bestFoodId, $revTom, round($rev7, 2), round($rev30, 2), $ordTom, $peakWindow, $relNote, $existingSf['id']]
            );
        } else {
            db_execute(
                "INSERT INTO ai_insights (insight_type, model_id, food_item_id, forecast_date, pred_revenue, pred_7d_revenue, pred_30d_revenue, pred_qty, peak_hour_window, note)
                 VALUES ('sales_forecast', ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$modelId, $bestFoodId, $tomorrowDate, $revTom, round($rev7, 2), round($rev30, 2), $ordTom, $peakWindow, $relNote]
            );
        }

        $dur = (int)((microtime(true) - $start) * 1000);
        return MLHelper::recordTrained(
            $modelId,
            $count,
            count($Xtrain),
            count($Xtest),
            ['weights_rev' => $wRev, 'peak_hour' => $peakWindow],
            $metrics,
            $triggerType,
            $trainedBy,
            $dur,
            "Trained sales forecasting Ridge Regression on $count historical days (80/20 temporal split)."
        );
    }
}

