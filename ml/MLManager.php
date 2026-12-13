<?php
/**
 * Central ML Orchestrator: Trains, Evaluates, Enables/Disables & Backfills All 8 Models
 */

require_once __DIR__ . '/MLHelper.php';
require_once __DIR__ . '/DemandPredictor.php';
require_once __DIR__ . '/RecommendationEngine.php';
require_once __DIR__ . '/MarketBasketAnalyzer.php';
require_once __DIR__ . '/WastagePredictor.php';
require_once __DIR__ . '/PrepTimePredictor.php';
require_once __DIR__ . '/SalesForecaster.php';

class MLManager {
    public static function trainModel(string $modelKey, string $triggerType = 'manual', ?int $trainedBy = null): array {
        MLHelper::backfillPredictionActuals();

        return match ($modelKey) {
            'demand_prediction'   => DemandPredictor::trainAndPredict($triggerType, $trainedBy),
            'food_recommendation' => RecommendationEngine::trainAndGenerate($triggerType, $trainedBy),
            'market_basket'       => MarketBasketAnalyzer::trainAndDiscover($triggerType, $trainedBy),
            'wastage_prediction'  => WastagePredictor::trainAndPredict($triggerType, $trainedBy),
            'prep_time_prediction'=> PrepTimePredictor::train($triggerType, $trainedBy),
            'sales_forecasting'   => SalesForecaster::trainAndForecast($triggerType, $trainedBy),
            default => ['ok' => false, 'error' => 'Unknown ML model key: ' . $modelKey],
        };
    }

    public static function trainAll(string $triggerType = 'manual', ?int $trainedBy = null): array {
        $models = db_fetch_all("SELECT model_key, is_enabled FROM ml_models ORDER BY id ASC");
        $results = [];
        foreach ($models as $m) {
            if ((int)$m['is_enabled'] !== 1) {
                $results[$m['model_key']] = ['ok' => false, 'skipped' => true, 'message' => 'Model disabled'];
                continue;
            }
            $results[$m['model_key']] = self::trainModel($m['model_key'], $triggerType, $trainedBy);
        }
        return $results;
    }
}

