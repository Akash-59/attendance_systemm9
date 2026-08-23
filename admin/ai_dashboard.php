<?php
// admin/ai_dashboard.php - AI Suite overview (Phase 3 + Phase 4 entry point)
require_once '../config.php';
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') { redirect('../index.php'); }
require_once '../ai/ai_config.php';

$db = getDB();
$ai = AIService::make($db);

$deptComparison = $ai->featureExtractor->departmentComparison(30);
$teacherComparison = $ai->featureExtractor->teacherComparison(30);
$trend = $ai->featureExtractor->dailySeries(null, null, 30);

// Day-of-week x department heatmap matrix (real attendance data)
$heatRows = $db->query(
    "SELECT d.department_name, DAYNAME(a.attendance_date) as dow,
            SUM(CASE WHEN a.status IN ('Present','Late') THEN 1 ELSE 0 END) as attended,
            COUNT(*) as total
     FROM attendance a
     JOIN students s ON s.student_id = a.student_id
     JOIN departments d ON d.department_id = s.department_id
     WHERE a.attendance_date >= DATE_SUB(CURDATE(), INTERVAL 60 DAY)
     GROUP BY d.department_name, dow"
)->fetch_all(MYSQLI_ASSOC);
$heatmap = [];
foreach ($heatRows as $r) {
    $rate = $r['total'] > 0 ? round(($r['attended'] / $r['total']) * 100) : 0;
    $heatmap[$r['department_name']][$r['dow']] = $rate;
}
$days = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];

$openFraud = $db->query("SELECT COUNT(*) c FROM ai_fraud_flags WHERE status='Open'")->fetch_assoc()['c'] ?? 0;
$riskCounts = $db->query("SELECT risk_level, COUNT(*) c FROM ai_risk_scores WHERE generated_at = (SELECT MAX(generated_at) FROM ai_risk_scores) GROUP BY risk_level")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'AI Suite';
require_once '../includes/admin_ai_header.php';
?>
<h3 class="mb-1"><i class="fas fa-robot"></i> AI Suite <span class="badge bg-secondary" style="font-size:.6rem;">provider: <?php echo AI_PROVIDER; ?></span></h3>
<p class="text-muted">Attendance analytics, risk, fraud, forecasting, smart reports, and the AI chatbot — all built on real attendance data with an ML-ready architecture.</p>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3"><div class="metric-card text-center"><h4><?php echo $openFraud; ?></h4><small class="text-muted">Open fraud flags</small></div></div>
    <div class="col-6 col-md-3"><div class="metric-card text-center"><h4><?php echo count($deptComparison); ?></h4><small class="text-muted">Departments tracked</small></div></div>
    <div class="col-6 col-md-3"><div class="metric-card text-center"><h4><?php echo count($teacherComparison); ?></h4><small class="text-muted">Faculty tracked</small></div></div>
    <div class="col-6 col-md-3"><div class="metric-card text-center"><h4><?php echo count($trend); ?></h4><small class="text-muted">Days of trend data</small></div></div>
</div>

<div class="row g-3 mb-3">
    <div class="col-12 col-lg-4">
        <a href="ai_risk.php" class="text-decoration-none"><div class="metric-card mb-2"><i class="fas fa-triangle-exclamation risk-High"></i> <b>Risk Prediction</b><br><small class="text-muted">Shortage, dropout & defaulter risk with confidence scores</small></div></a>
        <a href="ai_fraud.php" class="text-decoration-none"><div class="metric-card mb-2"><i class="fas fa-user-secret"></i> <b>Fraud Detection</b><br><small class="text-muted">Duplicate QR, proxy, device & GPS anomaly scan</small></div></a>
        <a href="ai_forecast.php" class="text-decoration-none"><div class="metric-card mb-2"><i class="fas fa-chart-line"></i> <b>Forecasting</b><br><small class="text-muted">Weekly / monthly / semester / yearly projections</small></div></a>
    </div>
    <div class="col-12 col-lg-4">
        <a href="ai_reports.php" class="text-decoration-none"><div class="metric-card mb-2"><i class="fas fa-file-lines"></i> <b>Smart Reports</b><br><small class="text-muted">University, department & faculty narrative summaries</small></div></a>
        <a href="ai_insights.php" class="text-decoration-none"><div class="metric-card mb-2"><i class="fas fa-users"></i> <b>Teacher & Student Insights</b><br><small class="text-muted">Class completion, engagement, attendance behavior</small></div></a>
        <a href="ai_chatbot.php" class="text-decoration-none"><div class="metric-card mb-2"><i class="fas fa-comment-dots"></i> <b>AI Chatbot</b><br><small class="text-muted">Role-aware commands for every level of staff & students</small></div></a>
    </div>
    <div class="col-12 col-lg-4">
        <div class="metric-card">
            <b>Latest risk distribution</b>
            <canvas id="riskDonut" height="180"></canvas>
            <?php if (!$riskCounts): ?><small class="text-muted">Run AI Risk once to populate this.</small><?php endif; ?>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-12 col-lg-7">
        <div class="metric-card">
            <b>University attendance trend (30 days)</b>
            <canvas id="trendChart" height="110"></canvas>
        </div>
    </div>
    <div class="col-12 col-lg-5">
        <div class="metric-card">
            <b>Department comparison (30 days)</b>
            <canvas id="deptChart" height="140"></canvas>
        </div>
    </div>
</div>

<div class="metric-card mb-4">
    <b>Attendance heatmap — Department × Day of week (last 60 days)</b>
    <div class="table-responsive mt-2">
        <table class="table table-sm text-center align-middle">
            <thead><tr><th>Department</th><?php foreach ($days as $d) echo "<th>".substr($d,0,3)."</th>"; ?></tr></thead>
            <tbody>
            <?php foreach ($heatmap as $dept => $row): ?>
                <tr>
                    <td class="text-start"><?php echo htmlspecialchars($dept); ?></td>
                    <?php foreach ($days as $d):
                        $v = $row[$d] ?? null;
                        $bg = $v === null ? '#f1f1f1' : 'rgba(30,58,109,' . max(0.08, $v/100) . ')';
                        $color = $v !== null && $v > 55 ? '#fff' : '#333';
                    ?>
                        <td style="background:<?php echo $bg; ?>; color:<?php echo $color; ?>;"><?php echo $v === null ? '—' : $v.'%'; ?></td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
new Chart(document.getElementById('trendChart'), {
    type: 'line',
    data: { labels: <?php echo json_encode(array_column($trend, 'date')); ?>,
        datasets: [{ label: 'Attendance rate %', data: <?php echo json_encode(array_column($trend, 'rate')); ?>, borderColor:'#1E3A6D', tension:.3, fill:false }] },
    options: { scales: { y: { min:0, max:100 } } }
});
new Chart(document.getElementById('deptChart'), {
    type: 'bar',
    data: { labels: <?php echo json_encode(array_column($deptComparison, 'department_name')); ?>,
        datasets: [{ label:'Rate %', data: <?php echo json_encode(array_column($deptComparison, 'rate')); ?>, backgroundColor:'#B1802F' }] },
    options: { scales: { y: { min:0, max:100 } } }
});
<?php if ($riskCounts): ?>
new Chart(document.getElementById('riskDonut'), {
    type: 'doughnut',
    data: { labels: <?php echo json_encode(array_column($riskCounts,'risk_level')); ?>,
        datasets:[{ data: <?php echo json_encode(array_column($riskCounts,'c')); ?>, backgroundColor:['#0f766e','#b45309','#c2410c','#be123c'] }] }
});
<?php endif; ?>
</script>
<?php require_once '../includes/admin_ai_footer.php'; ?>
