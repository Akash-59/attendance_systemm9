<?php
/**
 * RecommendationEngine
 * ------------------------------------------------------------------
 * Consumes RiskPredictor / FeatureExtractor output and produces
 * concrete, actionable recommendations. Kept separate from
 * RiskPredictor so the *scoring* logic and the *action* logic can
 * evolve independently (e.g. plug in a contextual-bandit model later
 * to learn which recommendation types actually reduce risk over time,
 * using ai_recommendations.status as the reward signal).
 */
class RecommendationEngine {
    private mysqli $db;

    public function __construct(mysqli $db) {
        $this->db = $db;
    }

    /** Generates recommendations for one student from their risk result + features. */
    public function forStudent(int $studentId, array $riskResult, array $features): array {
        $recs = [];

        if ($riskResult['risk_level'] === 'Critical' || $riskResult['risk_level'] === 'High') {
            $recs[] = [
                'type' => 'notify_student',
                'text' => "Attendance has dropped to {$features['shortage_adjusted_rate']}%. Notify the student and their advisor immediately.",
                'priority' => 'High',
            ];
        }

        if ($features['max_consecutive_absences'] >= 3) {
            $recs[] = [
                'type' => 'counselling',
                'text' => "Student has {$features['max_consecutive_absences']} consecutive absences — recommend a counselling session to check in on wellbeing/circumstances.",
                'priority' => 'High',
            ];
        }

        if ($features['trend_delta'] < -10) {
            $recs[] = [
                'type' => 'extra_class',
                'text' => "Attendance trend is declining sharply (down " . abs($features['trend_delta']) . " points recently). Suggest an extra revision class before the next assessment.",
                'priority' => 'Medium',
            ];
        }

        if ($riskResult['risk_level'] === 'Medium' && $features['late_ratio'] > 0.2) {
            $recs[] = [
                'type' => 'makeup_lecture',
                'text' => "High proportion of late marks (" . round($features['late_ratio'] * 100) . "%). A recorded makeup/catch-up lecture may help close gaps.",
                'priority' => 'Medium',
            ];
        }

        foreach ($recs as $r) {
            $this->persist('student', $studentId, $r);
        }
        return $recs;
    }

    /** Section-level recommendation, e.g. when a whole section's attendance is trending down (timetable-level fix). */
    public function forSection(int $sectionId, float $avgRate, float $trendSlope): array {
        $recs = [];
        if ($avgRate < 60 || $trendSlope < -0.3) {
            $recs[] = [
                'type' => 'timetable_change',
                'text' => "Section-wide attendance is low (avg {$avgRate}%) with a declining trend. Consider reviewing class timing/timetable clashes for this section.",
                'priority' => $avgRate < 50 ? 'High' : 'Medium',
            ];
            $this->persist('section', $sectionId, $recs[0]);
        }
        return $recs;
    }

    private function persist(string $targetType, int $targetId, array $rec): void {
        $stmt = $this->db->prepare(
            "INSERT INTO ai_recommendations (target_type, target_id, recommendation_type, recommendation_text, priority) VALUES (?, ?, ?, ?, ?)"
        );
        $stmt->bind_param('sisss', $targetType, $targetId, $rec['type'], $rec['text'], $rec['priority']);
        $stmt->execute();
    }
}
