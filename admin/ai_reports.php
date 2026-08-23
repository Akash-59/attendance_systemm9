<?php
// admin/ai_reports.php - AI Smart Reports (human-readable summaries)
require_once '../config.php';
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') { redirect('../index.php'); }
require_once '../ai/ai_config.php';

$db = getDB();
$ai = AIService::make($db);

$scope = $_POST['scope'] ?? null;
$report = null;
if ($scope === 'university') {
    $report = $ai->reports->universitySummary(30);
} elseif ($scope === 'department' && !empty($_POST['department_id'])) {
    $report = $ai->reports->departmentSummary((int)$_POST['department_id'], 30);
} elseif ($scope === 'faculty' && !empty($_POST['teacher_id'])) {
    $report = $ai->reports->facultySummary((int)$_POST['teacher_id'], 30);
}

$departments = $db->query("SELECT department_id, department_name FROM departments ORDER BY department_name")->fetch_all(MYSQLI_ASSOC);
$teachers = $db->query("SELECT teacher_id, full_name FROM teachers ORDER BY full_name")->fetch_all(MYSQLI_ASSOC);
$history = $db->query("SELECT * FROM ai_smart_reports ORDER BY generated_at DESC LIMIT 10")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'AI Smart Reports';
require_once '../includes/admin_ai_header.php';
?>
<h3><i class="fas fa-file-lines"></i> AI Smart Reports</h3>
<p class="text-muted">Generates a factual, numbers-first template every time; if an LLM provider is configured in ai/ai_config.php, the same numbers are re-phrased into more natural prose (the model never invents figures).</p>

<div class="row g-3 mb-3">
    <div class="col-md-4">
        <form method="post" class="metric-card">
            <b>University Summary</b>
            <input type="hidden" name="scope" value="university">
            <button class="btn btn-sm btn-primary mt-2">Generate</button>
        </form>
    </div>
    <div class="col-md-4">
        <form method="post" class="metric-card">
            <b>Department Summary</b>
            <input type="hidden" name="scope" value="department">
            <select name="department_id" class="form-select form-select-sm mt-2">
                <?php foreach ($departments as $d): ?><option value="<?php echo $d['department_id']; ?>"><?php echo htmlspecialchars($d['department_name']); ?></option><?php endforeach; ?>
            </select>
            <button class="btn btn-sm btn-primary mt-2">Generate</button>
        </form>
    </div>
    <div class="col-md-4">
        <form method="post" class="metric-card">
            <b>Faculty Summary</b>
            <input type="hidden" name="scope" value="faculty">
            <select name="teacher_id" class="form-select form-select-sm mt-2">
                <?php foreach ($teachers as $t): ?><option value="<?php echo $t['teacher_id']; ?>"><?php echo htmlspecialchars($t['full_name']); ?></option><?php endforeach; ?>
            </select>
            <button class="btn btn-sm btn-primary mt-2">Generate</button>
        </form>
    </div>
</div>

<?php if ($report): ?>
<div class="alert alert-light border">
    <i class="fas fa-quote-left"></i> <?php echo nl2br(htmlspecialchars($report['summary'])); ?>
</div>
<?php endif; ?>

<div class="metric-card">
    <b>Recent report history</b>
    <table class="table table-sm mt-2">
        <thead><tr><th>Scope</th><th>Generated</th><th>Summary</th></tr></thead>
        <tbody>
        <?php foreach ($history as $h): ?>
            <tr><td><?php echo ucfirst($h['scope_type']); ?></td><td><?php echo $h['generated_at']; ?></td><td><small><?php echo htmlspecialchars(substr($h['summary_text'],0,140)); ?>…</small></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require_once '../includes/admin_ai_footer.php'; ?>
