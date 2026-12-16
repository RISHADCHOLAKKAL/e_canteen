<?php
/**
 * MODEL 3: Market Basket Analysis (Apriori Algorithm)
 * Computes Support, Confidence, and Lift to propose Combo Deals
 */

require_once __DIR__ . '/MLHelper.php';

class MarketBasketAnalyzer {
    public static function trainAndDiscover(string $triggerType = 'manual', ?int $trainedBy = null): array {
        $start = microtime(true);
        $model = MLHelper::getModelRow('market_basket');
        if (!$model || (int)$model['is_enabled'] !== 1) {
            return ['ok' => false, 'error' => 'Model is disabled or missing.'];
        }
        $modelId = (int)$model['id'];
        $minReq = (int)$model['min_records_required'];

        // Build transactions (orders with >= 2 distinct items or all paid orders)
        $rows = db_fetch_all(
            "SELECT oi.order_id, oi.food_item_id
             FROM order_items oi
             JOIN orders o ON o.id = oi.order_id
             WHERE o.payment_status = 'paid' AND o.order_status NOT IN ('cancelled','rejected')
             ORDER BY o.created_at ASC"
        );
        $baskets = [];
        foreach ($rows as $r) {
            $baskets[(int)$r['order_id']][(int)$r['food_item_id']] = true;
        }
        $baskets = array_values(array_map('array_keys', $baskets));
        $totalBaskets = count($baskets);

        if ($totalBaskets < $minReq) {
            return MLHelper::markInsufficient($modelId, $totalBaskets, $minReq, $triggerType, $trainedBy, (int)((microtime(true) - $start) * 1000));
        }

        // Temporal 80/20 split: discover rules on train baskets, evaluate consequent hit precision/recall on test baskets
        $split = max(10, (int)floor($totalBaskets * 0.8));
        $trainBaskets = array_slice($baskets, 0, $split);
        $testBaskets  = array_slice($baskets, $split);

        $rules = self::runApriori($trainBaskets, 0.04, 0.20, 1.05);

        // Evaluate rules on held-out test baskets
        $tp = 0; $fp = 0; $fn = 0; $tn = 0;
        foreach ($testBaskets as $tb) {
            if (count($tb) < 2) continue;
            $predictedConsequents = [];
            foreach ($rules as $rule) {
                if (in_array($rule['a'], $tb, true)) {
                    $predictedConsequents[$rule['b']] = true;
                }
            }
            foreach (array_keys($predictedConsequents) as $pc) {
                if (in_array($pc, $tb, true)) $tp++;
                else $fp++;
            }
            foreach ($tb as $actualItem) {
                if (!isset($predictedConsequents[$actualItem])) $fn++;
            }
        }
        $metrics = MLHelper::classificationMetrics($tp, $fp, $fn, max(1, count($testBaskets)));

        // Re-mine on full baskets for production suggestions
        $fullRules = self::runApriori($baskets, 0.04, 0.20, 1.05);
        $foods = db_fetch_all("SELECT id, name, student_price FROM food_items");
        $foodMap = [];
        foreach ($foods as $f) $foodMap[(int)$f['id']] = $f;

        // Upsert top rules into ai_insights (insight_type = 'market_basket') without overwriting already-approved/rejected decisions
        $topRules = array_slice($fullRules, 0, 10);
        foreach ($topRules as $rule) {
            $a = $rule['a'];
            $b = $rule['b'];
            if (!isset($foodMap[$a], $foodMap[$b])) continue;

            $origSum = (float)$foodMap[$a]['student_price'] + (float)$foodMap[$b]['student_price'];
            $disc = max(3.0, min(15.0, round($origSum * 0.12)));
            $comboPrice = max(5.0, round($origSum - $disc, 2));

            $existing = db_fetch_one("SELECT id, admin_status FROM ai_insights WHERE insight_type = 'market_basket' AND food_item_id = ? AND related_food_id = ?", [$a, $b]);
            if ($existing) {
                db_execute(
                    "UPDATE ai_insights SET model_id=?, pair_count=?, support=?, confidence=?, lift=?, suggested_combo_price=?, suggested_discount=? WHERE id=?",
                    [$modelId, $rule['pair_count'], $rule['support'], $rule['confidence'], $rule['lift'], $comboPrice, $disc, $existing['id']]
                );
            } else {
                db_execute(
                    "INSERT INTO ai_insights (insight_type, model_id, food_item_id, related_food_id, pair_count, support, confidence, lift, suggested_combo_price, suggested_discount, admin_status)
                     VALUES ('market_basket', ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')",
                    [$modelId, $a, $b, $rule['pair_count'], $rule['support'], $rule['confidence'], $rule['lift'], $comboPrice, $disc]
                );
            }
        }

        $dur = (int)((microtime(true) - $start) * 1000);
        return MLHelper::recordTrained(
            $modelId,
            $totalBaskets,
            count($trainBaskets),
            count($testBaskets),
            ['rules_discovered' => count($fullRules), 'min_support' => 0.04, 'min_confidence' => 0.20],
            $metrics,
            $triggerType,
            $trainedBy,
            $dur,
            "Apriori mined " . count($fullRules) . " association rules across $totalBaskets historical baskets."
        );
    }

    private static function runApriori(array $baskets, float $minSupport, float $minConfidence, float $minLift): array {
        $n = count($baskets);
        if ($n === 0) return [];

        // L1: 1-itemset counts
        $c1 = [];
        foreach ($baskets as $b) {
            foreach ($b as $item) {
                $c1[$item] = ($c1[$item] ?? 0) + 1;
            }
        }
        $l1 = [];
        foreach ($c1 as $item => $cnt) {
            if (($cnt / $n) >= $minSupport) {
                $l1[$item] = $cnt;
            }
        }

        // L2: Candidate 2-itemsets from L1
        $c2 = [];
        foreach ($baskets as $b) {
            $freqInB = array_values(array_filter($b, fn($it) => isset($l1[$it])));
            sort($freqInB);
            $len = count($freqInB);
            for ($i = 0; $i < $len; $i++) {
                for ($j = $i + 1; $j < $len; $j++) {
                    $key = $freqInB[$i] . ':' . $freqInB[$j];
                    $c2[$key] = ($c2[$key] ?? 0) + 1;
                }
            }
        }

        $rules = [];
        foreach ($c2 as $key => $pairCnt) {
            $supAB = $pairCnt / $n;
            if ($supAB < $minSupport) continue;
            [$a, $b] = array_map('intval', explode(':', $key));
            $supA = $l1[$a] / $n;
            $supB = $l1[$b] / $n;

            // Rule A -> B
            $confAB = $pairCnt / $l1[$a];
            $liftAB = $supB > 0 ? $confAB / $supB : 0.0;
            if ($confAB >= $minConfidence && $liftAB >= $minLift) {
                $rules[] = [
                    'a' => $a,
                    'b' => $b,
                    'pair_count' => $pairCnt,
                    'support' => round($supAB, 4),
                    'confidence' => round($confAB, 4),
                    'lift' => round($liftAB, 4),
                ];
            }

            // Rule B -> A
            $confBA = $pairCnt / $l1[$b];
            $liftBA = $supA > 0 ? $confBA / $supA : 0.0;
            if ($confBA >= $minConfidence && $liftBA >= $minLift) {
                $rules[] = [
                    'a' => $b,
                    'b' => $a,
                    'pair_count' => $pairCnt,
                    'support' => round($supAB, 4),
                    'confidence' => round($confBA, 4),
                    'lift' => round($liftBA, 4),
                ];
            }
        }

        usort($rules, fn($x, $y) => ($y['confidence'] <=> $x['confidence']) ?: ($y['lift'] <=> $x['lift']));
        return $rules;
    }
}

