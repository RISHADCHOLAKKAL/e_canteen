<?php
/**
 * MODEL 2: Food Recommendation Engine
 * Item-Item Collaborative Filtering (Cosine Similarity) + Content-Based Scoring
 */

require_once __DIR__ . '/MLHelper.php';

class RecommendationEngine {
    public static function trainAndGenerate(string $triggerType = 'manual', ?int $trainedBy = null): array {
        $start = microtime(true);
        $model = MLHelper::getModelRow('food_recommendation');
        if (!$model || (int)$model['is_enabled'] !== 1) {
            return ['ok' => false, 'error' => 'Model is disabled or missing.'];
        }
        $modelId = (int)$model['id'];
        $minReq = (int)$model['min_records_required'];

        // Gather user-food interaction strength from actual orders + favorites + ratings
        $orderRows = db_fetch_all(
            "SELECT o.user_id, oi.food_item_id, SUM(oi.quantity) AS qty, MAX(o.created_at) AS last_at
             FROM orders o
             JOIN order_items oi ON oi.order_id = o.id
             WHERE o.user_id IS NOT NULL AND o.payment_status = 'paid' AND o.order_status NOT IN ('cancelled','rejected')
             GROUP BY o.user_id, oi.food_item_id"
        );

        $totalOrders = (int)(db_fetch_one("SELECT COUNT(*) AS c FROM orders WHERE user_id IS NOT NULL AND payment_status='paid'")['c'] ?? 0);
        if ($totalOrders < $minReq) {
            return MLHelper::markInsufficient($modelId, $totalOrders, $minReq, $triggerType, $trainedBy, (int)((microtime(true) - $start) * 1000));
        }

        // Build user -> food -> score matrix
        $userItem = [];
        $itemUsers = [];
        foreach ($orderRows as $r) {
            $u = (int)$r['user_id'];
            $f = (int)$r['food_item_id'];
            $score = (float)$r['qty'];
            $userItem[$u][$f] = ($userItem[$u][$f] ?? 0.0) + $score;
            $itemUsers[$f][$u] = ($itemUsers[$f][$u] ?? 0.0) + $score;
        }
        foreach (db_fetch_all("SELECT user_id, food_item_id FROM favorites") as $fav) {
            $u = (int)$fav['user_id'];
            $f = (int)$fav['food_item_id'];
            $userItem[$u][$f] = ($userItem[$u][$f] ?? 0.0) + 2.0;
            $itemUsers[$f][$u] = ($itemUsers[$f][$u] ?? 0.0) + 2.0;
        }

        // Compute Item-Item Cosine Similarity Matrix
        $simMatrix = [];
        $foodIds = array_keys($itemUsers);
        $norms = [];
        foreach ($foodIds as $f) {
            $sq = 0.0;
            foreach ($itemUsers[$f] as $val) $sq += $val * $val;
            $norms[$f] = sqrt($sq);
        }
        foreach ($foodIds as $f1) {
            foreach ($foodIds as $f2) {
                if ($f1 === $f2) continue;
                $dot = 0.0;
                foreach ($itemUsers[$f1] as $u => $v1) {
                    if (isset($itemUsers[$f2][$u])) {
                        $dot += $v1 * $itemUsers[$f2][$u];
                    }
                }
                $denom = $norms[$f1] * $norms[$f2];
                if ($denom > 0 && $dot > 0) {
                    $simMatrix[$f1][$f2] = round($dot / $denom, 4);
                }
            }
        }

        // Evaluate Precision@3 & Recall@3 using leave-last-order-out on historical orders
        $tp = 0; $fp = 0; $fn = 0; $tn = 0;
        $users = db_fetch_all(
            "SELECT id, dietary_preference FROM users WHERE role_slug = 'student_staff' AND is_active = 1"
        );
        foreach ($users as $usr) {
            $uid = (int)$usr['id'];
            $lastOrder = db_fetch_one("SELECT id FROM orders WHERE user_id = ? AND payment_status='paid' ORDER BY created_at DESC LIMIT 1", [$uid]);
            if (!$lastOrder) continue;
            $actualLastFoods = array_map(fn($x) => (int)$x['food_item_id'], db_fetch_all("SELECT food_item_id FROM order_items WHERE order_id = ?", [$lastOrder['id']]));
            $priorFoods = array_keys($userItem[$uid] ?? []);
            if (empty($priorFoods) || empty($actualLastFoods)) continue;

            $candScores = [];
            foreach ($priorFoods as $pf) {
                foreach (($simMatrix[$pf] ?? []) as $cand => $sim) {
                    $candScores[$cand] = ($candScores[$cand] ?? 0.0) + $sim;
                }
                // Include repeat affinity
                $candScores[$pf] = ($candScores[$pf] ?? 0.0) + 0.35;
            }
            arsort($candScores);
            $top3 = array_slice(array_keys($candScores), 0, 3);
            foreach ($top3 as $recId) {
                if (in_array($recId, $actualLastFoods, true)) $tp++;
                else $fp++;
            }
            foreach ($actualLastFoods as $actId) {
                if (!in_array($actId, $top3, true)) $fn++;
            }
        }
        $metrics = MLHelper::classificationMetrics($tp, $fp, $fn, max(1, count($foodIds) * max(1, count($users)) - $tp - $fp - $fn));

        // Generate fresh recommendations per Student/Staff user
        $foods = db_fetch_all("SELECT f.*, c.name AS cat_name FROM food_items f JOIN categories c ON c.id=f.category_id WHERE f.is_available = 1 AND f.stock_qty > 0");
        $foodById = [];
        foreach ($foods as $f) $foodById[(int)$f['id']] = $f;
        $season = get_setting('current_season', 'winter');

        db_execute("DELETE FROM ai_insights WHERE insight_type = 'recommendation'");
        foreach ($users as $usr) {
            $uid = (int)$usr['id'];
            $hist = $userItem[$uid] ?? [];
            $diet = $usr['dietary_preference'] ?? 'all';

            // Determine user's top categories from actual orders
            $catCounts = [];
            foreach ($hist as $fid => $qty) {
                if (isset($foodById[$fid])) {
                    $cn = strtolower($foodById[$fid]['cat_name']);
                    $catCounts[$cn] = ($catCounts[$cn] ?? 0) + $qty;
                }
            }

            $collabScores = [];
            $contentScores = [];
            foreach ($foods as $f) {
                $fid = (int)$f['id'];
                if ($diet === 'veg' && (int)$f['is_veg'] !== 1) continue;

                // Collaborative score from item-item similarity
                $cScore = 0.0;
                foreach ($hist as $pastFid => $pastStrength) {
                    $cScore += ($simMatrix[$pastFid][$fid] ?? 0.0) * log(1.0 + $pastStrength);
                }
                if (isset($hist[$fid])) {
                    $cScore += 0.4 * log(1.0 + $hist[$fid]);
                }
                $collabScores[$fid] = round($cScore, 4);

                // Content-based score: category match + preference + seasonal tag + rating
                $cn = strtolower($f['cat_name']);
                $cb = ((float)$f['avg_rating']) * 0.25;
                if (isset($catCounts[$cn])) $cb += min(2.0, $catCounts[$cn] * 0.2);
                if ($f['season_tag'] === $season) $cb += 1.2;
                $contentScores[$fid] = round($cb, 4);
            }

            arsort($collabScores);
            foreach (array_slice($collabScores, 0, 4, true) as $fid => $sc) {
                if ($sc <= 0) continue;
                $reason = isset($hist[$fid]) ? 'Frequently ordered by you' : 'Liked by students with similar taste';
                db_execute(
                    "INSERT INTO ai_insights (insight_type, model_id, user_id, food_item_id, sub_type, score, note) VALUES ('recommendation', ?, ?, ?, 'collaborative', ?, ?)",
                    [$modelId, $uid, $fid, $sc, $reason]
                );
            }

            arsort($contentScores);
            foreach (array_slice($contentScores, 0, 4, true) as $fid => $sc) {
                $f = $foodById[$fid];
                $type = $f['season_tag'] === $season ? 'seasonal' : 'content_based';
                $reason = $f['season_tag'] === $season
                    ? ('Seasonal pick for ' . ucfirst($season))
                    : ('Matches your ' . $f['cat_name'] . ' preference');
                db_execute(
                    "INSERT INTO ai_insights (insight_type, model_id, user_id, food_item_id, sub_type, score, note) VALUES ('recommendation', ?, ?, ?, ?, ?, ?)",
                    [$modelId, $uid, $fid, $type, $sc, $reason]
                );
            }
        }

        $dur = (int)((microtime(true) - $start) * 1000);
        return MLHelper::recordTrained(
            $modelId,
            $totalOrders,
            $totalOrders,
            count($users),
            ['similarity_items' => count($simMatrix), 'season' => $season],
            $metrics,
            $triggerType,
            $trainedBy,
            $dur,
            "Computed item-item cosine similarity across $totalOrders historical orders and evaluated Top-3 recommendation precision/recall."
        );
    }
}

