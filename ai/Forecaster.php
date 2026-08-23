<?php
/**
 * Forecaster
 * ------------------------------------------------------------------
 * Produces weekly/monthly/semester/yearly attendance forecasts using
 * a simple, transparent linear-regression-over-moving-average model
 * fitted on real historical daily attendance rates. This is a
 * legitimate time-series forecasting technique (trend extrapolation)
 * and is intentionally kept simple + explainable; swap fitLinear()
 * for a call to a proper ARIMA/Prophet/LSTM service later without
 * changing any caller.
 */
class Forecaster {
    private FeatureExtractor $features;
    private mysqli $db;

    public function __construct(mysqli $db, FeatureExtractor $features) {
        $this->db = $db;
        $this->features = $features;
    }

    public function forecast(string $horizon, ?int $departmentId = null): array {
        $lookback = match ($horizon) {
            'weekly' => 28,
            'monthly' => 90,
            'semester' => 180,
            'yearly' => 365,
            default => 60,
        };
        $steps = match ($horizon) {
            'weekly' => 4,     // next 4 weeks
            'monthly' => 3,    // next 3 months
            'semester' => 2,   // next 2 half-semesters
            'yearly' => 4,     // next 4 quarters
            default => 4,
        };

        $series = $this->features->dailySeries($departmentId, null, $lookback);
        if (count($series) < 3) {
            return ['horizon' => $horizon, 'data' => [], 'note' => 'Not enough historical data yet for a reliable forecast.'];
        }

        $bucketed = $this->bucketSeries($series, $horizon);
        [$slope, $intercept] = $this->fitLinear($bucketed);

        $forecast = [];
        $n = count($bucketed);
        for ($i = 1; $i <= $steps; $i++) {
            $x = $n + $i - 1;
            $predicted = max(0, min(100, round($slope * $x + $intercept, 2)));
            $forecast[] = ['period' => $i, 'predicted_rate' => $predicted];
        }

        $result = [
            'horizon' => $horizon,
            'historical' => $bucketed,
            'forecast' => $forecast,
            'trend' => $slope > 0.05 ? 'improving' : ($slope < -0.05 ? 'declining' : 'stable'),
        ];

        $this->persist($departmentId ? 'department' : 'university', $departmentId, $horizon, $result);
        return $result;
    }

    /** Groups a daily rate series into weekly/monthly/etc average buckets. */
    private function bucketSeries(array $series, string $horizon): array {
        $bucketSize = match ($horizon) {
            'weekly' => 7,
            'monthly' => 30,
            'semester' => 90,
            'yearly' => 90, // quarter-buckets even for yearly view
            default => 7,
        };
        $buckets = [];
        $chunk = [];
        foreach ($series as $point) {
            $chunk[] = $point['rate'];
            if (count($chunk) >= $bucketSize) {
                $buckets[] = ['rate' => round(array_sum($chunk) / count($chunk), 2)];
                $chunk = [];
            }
        }
        if (!empty($chunk)) {
            $buckets[] = ['rate' => round(array_sum($chunk) / count($chunk), 2)];
        }
        return $buckets;
    }

    /** Ordinary least squares fit: rate ~ bucket_index. */
    private function fitLinear(array $buckets): array {
        $n = count($buckets);
        if ($n < 2) return [0, $buckets[0]['rate'] ?? 0];

        $sumX = 0; $sumY = 0; $sumXY = 0; $sumXX = 0;
        foreach ($buckets as $i => $b) {
            $x = $i; $y = $b['rate'];
            $sumX += $x; $sumY += $y; $sumXY += $x * $y; $sumXX += $x * $x;
        }
        $denom = ($n * $sumXX - $sumX * $sumX);
        if ($denom == 0) return [0, $sumY / $n];
        $slope = ($n * $sumXY - $sumX * $sumY) / $denom;
        $intercept = ($sumY - $slope * $sumX) / $n;
        return [$slope, $intercept];
    }

    private function persist(string $scopeType, ?int $scopeId, string $horizon, array $data): void {
        $stmt = $this->db->prepare(
            "INSERT INTO ai_forecasts (scope_type, scope_id, horizon, forecast_data) VALUES (?, ?, ?, ?)"
        );
        $json = json_encode($data);
        $stmt->bind_param('siss', $scopeType, $scopeId, $horizon, $json);
        $stmt->execute();
    }
}
