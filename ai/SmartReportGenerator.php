<?php
/**
 * SmartReportGenerator
 * ------------------------------------------------------------------
 * Builds human-readable summaries (university / department / faculty)
 * from real aggregated numbers. A deterministic template always runs
 * first (so the system works with zero external dependencies); if
 * AI_PROVIDER = 'llm' and an API key is configured, LLMClient is used
 * to rephrase the same underlying numbers into more natural prose.
 * The numbers themselves are never invented by the LLM — only the
 * wording is, and the template output is passed in as ground truth.
 */
class SmartReportGenerator {
    private mysqli $db;
    private FeatureExtractor $features;

    public function __construct(mysqli $db, FeatureExtractor $features) {
        $this->db = $db;
        $this->features = $features;
    }

    public function universitySummary(int $days = 30): array {
        $depts = $this->features->departmentComparison($days);
        $teachers = $this->features->teacherComparison($days);

        $overallAttended = array_sum(array_column($depts, 'attended'));
        $overallTotal = array_sum(array_column($depts, 'total'));
        $overallRate = $overallTotal > 0 ? round(($overallAttended / $overallTotal) * 100, 2) : 0;

        $best = null; $worst = null;
        foreach ($depts as $d) {
            if ($d['total'] == 0) continue;
            if ($best === null || $d['rate'] > $best['rate']) $best = $d;
            if ($worst === null || $d['rate'] < $worst['rate']) $worst = $d;
        }

        $template = "University-wide attendance over the last {$days} days is {$overallRate}%. ";
        if ($best) $template .= "{$best['department_name']} leads at {$best['rate']}%. ";
        if ($worst) $template .= "{$worst['department_name']} is lowest at {$worst['rate']}% and may need attention. ";
        $template .= count($teachers) . " faculty members held sessions in this period.";

        $insights = [
            'overall_rate' => $overallRate,
            'best_department' => $best['department_name'] ?? null,
            'worst_department' => $worst['department_name'] ?? null,
            'department_breakdown' => $depts,
        ];

        $summary = $template;
        if (LLMClient::isEnabled()) {
            $llmText = LLMClient::complete(
                'You are an academic analytics assistant. Rewrite the following factual attendance summary in clear, professional prose for a university dean. Do not invent any numbers beyond what is given.',
                $template . "\n\nRaw data: " . json_encode($insights)
            );
            if ($llmText) $summary = $llmText;
        }

        $this->persist('university', null, $days, $summary, $insights);
        return ['summary' => $summary, 'insights' => $insights];
    }

    public function departmentSummary(int $departmentId, int $days = 30): array {
        $depts = $this->features->departmentComparison($days);
        $dept = null;
        foreach ($depts as $d) if ((int)$d['department_id'] === $departmentId) $dept = $d;
        if (!$dept) return ['summary' => 'No data available for this department yet.', 'insights' => []];

        $template = "{$dept['department_name']} recorded a {$dept['rate']}% attendance rate over the last {$days} days across {$dept['total']} marked sessions.";
        $summary = $template;
        if (LLMClient::isEnabled()) {
            $llmText = LLMClient::complete(
                'You are an academic analytics assistant. Rewrite this factual department attendance summary in clear professional prose for a Head of Department. Do not invent numbers.',
                $template
            );
            if ($llmText) $summary = $llmText;
        }
        $this->persist('department', $departmentId, $days, $summary, $dept);
        return ['summary' => $summary, 'insights' => $dept];
    }

    public function facultySummary(int $teacherId, int $days = 30): array {
        $teachers = $this->features->teacherComparison($days);
        $t = null;
        foreach ($teachers as $row) if ((int)$row['teacher_id'] === $teacherId) $t = $row;
        if (!$t) return ['summary' => 'No session data available for this faculty member yet.', 'insights' => []];

        $rate = $t['avg_attendance_rate'] ?? 0;
        $template = "{$t['full_name']} held {$t['sessions_held']} sessions in the last {$days} days with an average attendance rate of {$rate}%.";
        $summary = $template;
        if (LLMClient::isEnabled()) {
            $llmText = LLMClient::complete(
                'You are an academic analytics assistant. Rewrite this factual faculty attendance summary in clear, encouraging professional prose. Do not invent numbers.',
                $template
            );
            if ($llmText) $summary = $llmText;
        }
        $this->persist('faculty', $teacherId, $days, $summary, $t);
        return ['summary' => $summary, 'insights' => $t];
    }

    private function persist(string $scopeType, ?int $scopeId, int $days, string $summary, array $insights): void {
        $stmt = $this->db->prepare(
            "INSERT INTO ai_smart_reports (scope_type, scope_id, period_start, period_end, summary_text, insights_json, source)
             VALUES (?, ?, DATE_SUB(CURDATE(), INTERVAL ? DAY), CURDATE(), ?, ?, ?)"
        );
        $source = LLMClient::isEnabled() ? 'llm' : 'template';
        $json = json_encode($insights);
        $stmt->bind_param('siisss', $scopeType, $scopeId, $days, $summary, $json, $source);
        $stmt->execute();
    }
}
