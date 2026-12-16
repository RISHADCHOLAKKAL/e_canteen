<?php
/**
 * Shared PHP Machine Learning Math, Preprocessing & Evaluation Library
 */

require_once __DIR__ . '/../config/database.php';

class MLHelper {
    /**
     * Solve Ridge Regression: w = (X^T X + lambda * I)^-1 X^T y
     * Feature 0 (bias/intercept) is not regularized.
     */
    public static function solveRidgeRegression(array $X, array $y, float $lambda = 1.0): array {
        $n = count($X);
        if ($n === 0) return [];
        $d = count($X[0]);

        // Compute A = X^T X + lambda * I and b = X^T y
        $A = array_fill(0, $d, array_fill(0, $d, 0.0));
        $b = array_fill(0, $d, 0.0);

        for ($i = 0; $i < $n; $i++) {
            $row = $X[$i];
            $yi = (float)$y[$i];
            for ($j = 0; $j < $d; $j++) {
                $b[$j] += $row[$j] * $yi;
                for ($k = 0; $k < $d; $k++) {
                    $A[$j][$k] += $row[$j] * $row[$k];
                }
            }
        }
        for ($j = 1; $j < $d; $j++) {
            $A[$j][$j] += $lambda;
        }
        $A[0][0] += 1e-6; // numerical stability on intercept

        return self::gaussianSolve($A, $b);
    }

    public static function gaussianSolve(array $A, array $b): array {
        $n = count($b);
        for ($i = 0; $i < $n; $i++) {
            $maxRow = $i;
            $maxVal = abs($A[$i][$i]);
            for ($k = $i + 1; $k < $n; $k++) {
                if (abs($A[$k][$i]) > $maxVal) {
                    $maxVal = abs($A[$k][$i]);
                    $maxRow = $k;
                }
            }
            if ($maxRow !== $i) {
                [$A[$i], $A[$maxRow]] = [$A[$maxRow], $A[$i]];
                [$b[$i], $b[$maxRow]] = [$b[$maxRow], $b[$i]];
            }
            $pivot = $A[$i][$i];
            if (abs($pivot) < 1e-10) {
                $pivot = 1e-10;
            }
            for ($k = $i + 1; $k < $n; $k++) {
                $factor = $A[$k][$i] / $pivot;
                for ($j = $i; $j < $n; $j++) {
                    $A[$k][$j] -= $factor * $A[$i][$j];
                }
                $b[$k] -= $factor * $b[$i];
            }
        }
        $x = array_fill(0, $n, 0.0);
        for ($i = $n - 1; $i >= 0; $i--) {
            $sum = $b[$i];
            for ($j = $i + 1; $j < $n; $j++) {
                $sum -= $A[$i][$j] * $x[$j];
            }
            $denom = abs($A[$i][$i]) < 1e-10 ? 1e-10 : $A[$i][$i];
            $x[$i] = $sum / $denom;
        }
        return $x;
    }

    public static function predictLinear(array $weights, array $features): float {
        $sum = 0.0;
        foreach ($weights as $idx => $w) {
            $sum += $w * (float)($features[$idx] ?? 0.0);
        }
        return $sum;
    }

    public static function regressionMetrics(array $actual, array $predicted): array {
        $n = count($actual);
        if ($n === 0) {
            return ['mae' => null, 'rmse' => null, 'r2' => null, 'accuracy_pct' => null];
        }
        $sumAbs = 0.0;
        $sumSq = 0.0;
        $mean = array_sum($actual) / $n;
        $ssTot = 0.0;
        $withinTol = 0;

        for ($i = 0; $i < $n; $i++) {
            $a = (float)$actual[$i];
            $p = (float)$predicted[$i];
            $err = abs($a - $p);
            $sumAbs += $err;
            $sumSq += ($a - $p) ** 2;
            $ssTot += ($a - $mean) ** 2;
            $tol = max(2.0, abs($a) * 0.25);
            if ($err <= $tol) $withinTol++;
        }

        $mae = round($sumAbs / $n, 4);
        $rmse = round(sqrt($sumSq / $n), 4);
        $r2 = $ssTot > 1e-9 ? round(max(-1.0, min(1.0, 1.0 - ($sumSq / $ssTot))), 4) : 0.0;
        $acc = round(($withinTol / $n) * 100, 2);

        return ['mae' => $mae, 'rmse' => $rmse, 'r2' => $r2, 'accuracy_pct' => $acc];
    }

    public static function classificationMetrics(int $tp, int $fp, int $fn, int $tn): array {
        $prec = ($tp + $fp) > 0 ? round($tp / ($tp + $fp), 4) : 0.0;
        $rec  = ($tp + $fn) > 0 ? round($tp / ($tp + $fn), 4) : 0.0;
        $f1   = ($prec + $rec) > 0 ? round((2 * $prec * $rec) / ($prec + $rec), 4) : 0.0;
        $tot  = $tp + $fp + $fn + $tn;
        $acc  = $tot > 0 ? round((($tp + $tn) / $tot) * 100, 2) : 0.0;
        return [
            'precision_score' => $prec,
            'recall_score' => $rec,
            'f1_score' => $f1,
            'accuracy_pct' => $acc,
        ];
    }

    public static function median(array $vals): float {
        if (empty($vals)) return 0.0;
        sort($vals);
        $c = count($vals);
        $mid = intdiv($c, 2);
        return $c % 2 === 1 ? (float)$vals[$mid] : (($vals[$mid - 1] + $vals[$mid]) / 2.0);
    }

    public static function getModelRow(string $key): ?array {
        return db_fetch_one("SELECT * FROM ml_models WHERE model_key = ?", [$key]);
    }

    public static function markInsufficient(int $modelId, int $recordsCount, int $minRequired, string $triggerType = 'manual', ?int $trainedBy = null, int $durationMs = 0): array {
        $model = db_fetch_one("SELECT version, training_history_json FROM ml_models WHERE id = ?", [$modelId]);
        $ver = $model['version'] ?? '1.0.0';
        $note = "Insufficient training data: found $recordsCount records, minimum $minRequired required.";

        $hist = self::prependHistory($model['training_history_json'] ?? null, [
            'version' => $ver,
            'records_used' => $recordsCount,
            'train_rows' => 0,
            'test_rows' => 0,
            'trigger_type' => $triggerType,
            'status' => 'insufficient_data',
            'duration_ms' => $durationMs,
            'notes' => $note,
            'trained_by' => $trainedBy,
            'trained_at' => date('Y-m-d H:i:s'),
        ]);

        db_execute(
            "UPDATE ml_models SET status = 'insufficient_data', current_records_count = ?, records_used = ?, train_rows = 0, test_rows = 0, duration_ms = ?, params_json = NULL, training_history_json = ? WHERE id = ?",
            [$recordsCount, $recordsCount, $durationMs, $hist, $modelId]
        );
        return ['ok' => false, 'insufficient_data' => true, 'message' => $note, 'records' => $recordsCount, 'min_required' => $minRequired];
    }

    public static function recordTrained(int $modelId, int $recordsUsed, int $trainRows, int $testRows, array $params, array $metrics, string $triggerType = 'manual', ?int $trainedBy = null, int $durationMs = 0, string $notes = ''): array {
        $model = db_fetch_one("SELECT version, training_history_json FROM ml_models WHERE id = ?", [$modelId]);
        $parts = explode('.', $model['version'] ?? '1.0.0');
        $parts[2] = ((int)($parts[2] ?? 0)) + 1;
        $newVer = implode('.', $parts);

        $finalNotes = $notes ?: 'Evaluated on held-out historical split';
        $hist = self::prependHistory($model['training_history_json'] ?? null, [
            'version' => $newVer,
            'records_used' => $recordsUsed,
            'train_rows' => $trainRows,
            'test_rows' => $testRows,
            'trigger_type' => $triggerType,
            'status' => 'success',
            'duration_ms' => $durationMs,
            'mae' => $metrics['mae'] ?? null,
            'rmse' => $metrics['rmse'] ?? null,
            'r2_score' => $metrics['r2'] ?? null,
            'precision_score' => $metrics['precision_score'] ?? null,
            'recall_score' => $metrics['recall_score'] ?? null,
            'f1_score' => $metrics['f1_score'] ?? null,
            'accuracy_pct' => $metrics['accuracy_pct'] ?? null,
            'notes' => $finalNotes,
            'trained_by' => $trainedBy,
            'trained_at' => date('Y-m-d H:i:s'),
        ]);

        db_execute(
            "UPDATE ml_models
             SET status = 'ready', version = ?, current_records_count = ?, records_used = ?, train_rows = ?, test_rows = ?, duration_ms = ?,
                 mae = ?, rmse = ?, r2_score = ?, precision_score = ?, recall_score = ?, f1_score = ?, accuracy_pct = ?,
                 last_trained_at = NOW(), params_json = ?, training_history_json = ?
             WHERE id = ?",
            [
                $newVer,
                $recordsUsed,
                $recordsUsed,
                $trainRows,
                $testRows,
                $durationMs,
                $metrics['mae'] ?? null,
                $metrics['rmse'] ?? null,
                $metrics['r2'] ?? null,
                $metrics['precision_score'] ?? null,
                $metrics['recall_score'] ?? null,
                $metrics['f1_score'] ?? null,
                $metrics['accuracy_pct'] ?? null,
                json_encode($params),
                $hist,
                $modelId,
            ]
        );

        return ['ok' => true, 'version' => $newVer, 'metrics' => $metrics, 'records_used' => $recordsUsed];
    }

    private static function prependHistory(?string $existingJson, array $entry): string {
        $arr = $existingJson ? json_decode($existingJson, true) : [];
        if (!is_array($arr)) $arr = [];
        array_unshift($arr, $entry);
        return json_encode(array_slice($arr, 0, 25));
    }

    public static function backfillPredictionActuals(): int {
        return 0;
    }
}

