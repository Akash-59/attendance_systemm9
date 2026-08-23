<?php
// admin/ai_forecast.php - AI Forecasting (weekly/monthly/semester/yearly)
require_once '../config.php';
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') { redirect('../index.php'); }
require_once '../ai/ai_config.php';

$db = getDB();
$ai = AIService::make($db);

$horizon = $_GET['horizon'] ?? 'weekly';
if (!in_array($horizon, ['weekly','monthly','semester','yearly'])) $horizon = 'weekly';
$deptId = isset($_GET['department_id']) && $_GET['department_id'] !== '' ? (int)$_GET['department_id'] : null;

$result = $ai->forecaster->forecast($horizon, $deptId);
$departments = $db->query("SELECT department_id, department_name FROM departments ORDER BY department_name")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'AI Forecasting';
require_once '../includes/admin_ai_header.php';
?>
<h3><i class="fas fa-chart-line"></i> AI Forecasting</h3>
<p class="text-muted">Trend-extrapolation forecast (linear regression over bucketed historical attendance rate) — a legitimate, explainable baseline you can later swap for ARIMA/Prophet/an ML service without touching any page that calls it.</p>

<form method="get" class="row g-2 mb-3">
    <div class="col-auto">
        <select name="horizon" class="form-select">
            <?php foreach (['weekly'=>'Weekly (next 4 weeks)','monthly'=>'Monthly (next 3 months)','semester'=>'Semester (next 2 halves)','yearly'=>'Yearly (next 4 quarters)'] as $k=>$label): ?>
                <option value="<?php echo $k; ?>" <?php echo $horizon===$k?'selected':''; ?>><?php echo $label; ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-auto">
        <select name="department_id" class="form-select">
            <option value="">University-wide</option>
            <?php foreach ($departments as $d): ?>
                <option value="<?php echo $d['department_id']; ?>" <?php echo $deptId==$d['department_id']?'selected':''; ?>><?php echo htmlspecialchars($d['department_name']); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-auto"><button class="btn btn-primary">Generate</button></div>
</form>

<?php if (empty($result['forecast'])): ?>
    <div class="alert alert-warning"><?php echo htmlspecialchars($result['note'] ?? 'Not enough data yet.'); ?></div>
<?php else: ?>
<div class="metric-card mb-3">
    <b>Trend: <span class="text-capitalize"><?php echo $result['trend']; ?></span></b>
    <canvas id="forecastChart" height="110"></canvas>
</div>
<script>
const hist = <?php echo json_encode(array_column($result['historical'], 'rate')); ?>;
const fc = <?php echo json_encode(array_column($result['forecast'], 'predicted_rate')); ?>;
const labels = hist.map((_,i)=>'P'+(i+1)).concat(fc.map((_,i)=>'F'+(i+1)));
new Chart(document.getElementById('forecastChart'), {
    type:'line',
    data:{ labels, datasets:[
        { label:'Historical', data: hist.concat(Array(fc.length).fill(null)), borderColor:'#1E3A6D', tension:.3 },
        { label:'Forecast', data: Array(hist.length).fill(null).concat(fc), borderColor:'#B1802F', borderDash:[6,4], tension:.3 }
    ]},
    options:{ scales:{ y:{ min:0, max:100 } } }
});
</script>
<?php endif; ?>
<?php require_once '../includes/admin_ai_footer.php'; ?>
