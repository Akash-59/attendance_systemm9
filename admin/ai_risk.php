<?php
// admin/ai_risk.php - AI Risk Prediction (shortage / dropout / defaulter risk)
require_once '../config.php';
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') { redirect('../index.php'); }
require_once '../ai/ai_config.php';

$db = getDB();
$ai = AIService::make($db);

$results = [];
if (isset($_POST['run_scan'])) {
    $results = $ai->risk->scoreAllStudents();
    foreach ($results as $r) {
        if (in_array($r['risk_level'], ['High','Critical'])) {
            $ai->recommendations->forStudent($r['student_id'], $r, $r['features']);
        }
    }
} else {
    // Show most recent scores if we have them
    $latest = $db->query("SELECT r.*, s.full_name FROM ai_risk_scores r JOIN students s ON s.student_id = r.student_id
                           WHERE r.generated_at = (SELECT MAX(generated_at) FROM ai_risk_scores)
                           ORDER BY r.risk_score DESC")->fetch_all(MYSQLI_ASSOC);
    foreach ($latest as $l) {
        $results[] = [
            'student_id' => $l['student_id'], 'full_name' => $l['full_name'],
            'risk_score' => $l['risk_score'], 'risk_level' => $l['risk_level'],
            'confidence_score' => $l['confidence_score'], 'dropout_risk' => $l['dropout_risk'],
            'features' => json_decode($l['feature_vector'], true) ?: [],
        ];
    }
}

$pageTitle = 'AI Risk Prediction';
require_once '../includes/admin_ai_header.php';
?>
<h3><i class="fas fa-triangle-exclamation risk-High"></i> AI Risk Prediction</h3>
<p class="text-muted">Attendance-shortage, future-defaulter and dropout risk, scored from real historical attendance features with a transparent confidence score. Recommendations auto-generate for High/Critical students.</p>

<form method="post" class="mb-3">
    <button class="btn btn-primary" name="run_scan" value="1"><i class="fas fa-play"></i> Run risk scan for all approved students</button>
</form>

<?php if (!$results): ?>
    <div class="alert alert-info">No risk scores yet. Click "Run risk scan" above.</div>
<?php else: ?>
<div class="table-responsive metric-card">
    <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Student</th><th>Risk Score</th><th>Level</th><th>Confidence</th><th>Dropout Risk</th><th>Attendance Rate</th><th>Trend</th></tr></thead>
        <tbody>
        <?php foreach ($results as $r): $f = $r['features']; ?>
            <tr>
                <td><?php echo htmlspecialchars($r['full_name']); ?></td>
                <td><?php echo $r['risk_score']; ?>/100</td>
                <td class="risk-<?php echo $r['risk_level']; ?>"><?php echo $r['risk_level']; ?></td>
                <td><?php echo $r['confidence_score']; ?>%</td>
                <td><?php echo $r['dropout_risk']; ?>/100</td>
                <td><?php echo $f['shortage_adjusted_rate'] ?? '—'; ?>%</td>
                <td><?php $t = $f['trend_delta'] ?? 0; ?>
                    <span class="<?php echo $t < 0 ? 'text-danger' : 'text-success'; ?>"><?php echo ($t > 0 ? '+' : '') . $t; ?></span>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<p class="mt-2"><a href="ai_dashboard.php#recommendations"><i class="fas fa-lightbulb"></i> High/Critical students automatically received recommendations — view them via the AI Chatbot ("top risk students") or the ai_recommendations table.</a></p>
<?php endif; ?>
<?php require_once '../includes/admin_ai_footer.php'; ?>
