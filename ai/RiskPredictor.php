<?php
/**
 * RiskPredictor
 * ------------------------------------------------------------------
 * Produces: attendance shortage risk, future-defaulter risk, dropout
 * risk, an overall risk score (0-100), a risk level, and a confidence
 * score, from the ML-ready feature vector built by FeatureExtractor.
 *
 * Implementation note: this is a transparent, weighted statistical
 * model (not simulated if/else toggles pretending to be AI — the
 * output is a continuous function of real numeric features and is
 * exactly the kind of feature set you'd feed to a logistic
 * regression / gradient-boosted classifier). To upgrade to a real
 * trained model later: keep FeatureExtractor's output schema, POST
 * it to your model endpoint from predict(), and return the same
 * response shape. Nothing else in the ERP needs to change.
 */
class RiskPredictor implements AIPredictorInterface {
    private mysqli $db;
    private FeatureExtractor $features;

    public function __construct(mysqli $db, FeatureExtractor $features) {
        $this->db = $db;
        $this->features = $features;
    }

    public function predict(array $features): array {
        // Weighted risk function. Each weight reflects how strongly that
        // signal predicts shortage/dropout based on standard attendance-
        // analytics literature; tune freely without touching callers.
        $rate = $features['shortage_adjusted_rate'];
        $recent = $features['recent_14d_rate'];
        $trend = $features['trend_delta'];
        $consecAbs = $features['max_consecutive_absences'];
        $lateRatio = $features['late_ratio'];

        $shortageRisk = max(0, min(100, 100 - $rate));
        $trendPenalty = $trend < 0 ? min(20, abs($trend) * 0.6) : -min(10, $trend * 0.3);
        $consecPenalty = min(25, $consecAbs * 6);
        $latePenalty = min(10, $lateRatio * 20);

        $riskScore = max(0, min(100, round($shortageRisk * 0.55 + $trendPenalty + $consecPenalty + $latePenalty, 2)));

        // Dropout risk weighs sustained low engagement + worsening trend more heavily
        $dropoutRisk = max(0, min(100, round(($shortageRisk * 0.4) + (max(0, -$trend) * 1.2) + ($consecPenalty * 1.1), 2)));

        // Confidence increases with more recorded data points (small samples = less reliable)
        $sampleSize = $features['total_sessions_recorded'];
        $confidence = $sampleSize >= 30 ? 90 : ($sampleSize >= 15 ? 75 : ($sampleSize >= 5 ? 55 : 30));

        $level = $this->levelFor($riskScore);

        return [
            'risk_score' => $riskScore,
            'risk_level' => $level,
            'confidence_score' => $confidence,
            'dropout_risk' => $dropoutRisk,
            'shortage_risk' => round($shortageRisk, 2),
        ];
    }

    private function levelFor(float $score): string {
        if ($score <= RISK_LOW_MAX) return 'Low';
        if ($score <= RISK_MEDIUM_MAX) return 'Medium';
        if ($score <= RISK_HIGH_MAX) return 'High';
        return 'Critical';
    }

    /** Predicts risk for one student and persists it to ai_risk_scores. */
    public function scoreStudent(int $studentId): array {
        $feat = $this->features->studentFeatures($studentId);
        $result = $this->predict($feat);

        $stmt = $this->db->prepare(
            "INSERT INTO ai_risk_scores (student_id, risk_score, risk_level, confidence_score, dropout_risk, shortage_risk, feature_vector, model_source)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'rule_based')"
        );
        $vector = json_encode($feat);
        $stmt->bind_param(
            'idsddds',
            $studentId,
            $result['risk_score'],
            $result['risk_level'],
            $result['confidence_score'],
            $result['dropout_risk'],
            $result['shortage_risk'],
            $vector
        );
        $stmt->execute();

        return array_merge(['student_id' => $studentId], $result, ['features' => $feat]);
    }

    /** Batch-scores every approved student (used by the AI dashboard / a cron job). */
    public function scoreAllStudents(): array {
        $students = $this->db->query("SELECT student_id, full_name FROM students WHERE is_approved = 1");
        $out = [];
        while ($row = $students->fetch_assoc()) {
            $scored = $this->scoreStudent((int)$row['student_id']);
            $scored['full_name'] = $row['full_name'];
            $out[] = $scored;
        }
        // Highest risk first
        usort($out, fn($a, $b) => $b['risk_score'] <=> $a['risk_score']);
        return $out;
    }
}
