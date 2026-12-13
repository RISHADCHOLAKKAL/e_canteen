<?php
/**
 * MODEL 5: Kitchen Preparation Time Prediction
 * Multivariate Linear Regression (OLS / Ridge)
 */

require_once __DIR__ . '/MLHelper.php';

class PrepTimePredictor {
    public static function train(string $triggerType = 'manual', ?int $trainedBy = null): array {
        $start = microtime(true);
        $model = MLHelper::getModelRow('prep_time_prediction');
        if (!$model || (int)$model['is_enabled'] !== 1) {
            return ['ok' => false, 'error' => 'Model is disabled or missing.'];
        }
        $modelId = (int)$model['id'];
        $minReq = (int)$model['min_records_required'];

        $rows = db_fetch_all(
            "SELECT o.id, o.actual_prep_min, o.prep_queue_depth, o.prep_staff_count,
                    COUNT(oi.id) AS total_items_count,
                    COALESCE(SUM(oi.quantity), 1) AS total_qty,
                    COALESCE(AVG(fi.complexity_score), 2.0) AS avg_complexity
             FROM orders o
             JOIN order_items oi ON oi.order_id = o.id
             JOIN food_items fi ON fi.id = oi.food_item_id
             WHERE o.actual_prep_min IS NOT NULL AND o.actual_prep_min > 0
             GROUP BY o.id
             ORDER BY o.created_at ASC"
        );
        $count = count($rows);
        if ($count < $minReq) {
            return MLHelper::markInsufficient($modelId, $count, $minReq, $triggerType, $trainedBy, (int)((microtime(true) - $start) * 1000));
        }

        $X = [];
        $y = [];
        foreach ($rows as $r) {
            $X[] = [
                1.0,
                (float)$r['total_items_count'],
                (float)$r['total_qty'],
                (float)$r['avg_complexity'],
                (float)$r['prep_queue_depth'],
                (float)$r['prep_staff_count'],
            ];
            $y[] = (float)$r['actual_prep_min'];
        }

        $split = max(10, (int)floor($count * 0.8));
        $Xtrain = array_slice($X, 0, $split);
        $yTrain = array_slice($y, 0, $split);
        $Xtest  = array_slice($X, $split);
        $yTest  = array_slice($y, $split);

        $weights = MLHelper::solveRidgeRegression($Xtrain, $yTrain, 0.5);
        $preds = [];
        foreach ($Xtest as $row) {
            $preds[] = max(1.0, MLHelper::predictLinear($weights, $row));
        }
        $metrics = MLHelper::regressionMetrics($yTest, $preds);

        $fullWeights = MLHelper::solveRidgeRegression($X, $y, 0.5);

        $dur = (int)((microtime(true) - $start) * 1000);
        return MLHelper::recordTrained(
            $modelId,
            $count,
            count($Xtrain),
            count($Xtest),
            ['weights' => $fullWeights, 'features' => ['bias','item_count','total_qty','avg_complexity','queue_depth','staff_count']],
            $metrics,
            $triggerType,
            $trainedBy,
            $dur,
            "Trained multivariate prep-time regression on $count historical kitchen preparation records."
        );
    }
}

