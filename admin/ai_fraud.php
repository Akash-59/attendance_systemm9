<?php
// admin/ai_fraud.php - AI Fraud / Anomaly Detection
require_once '../config.php';
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') { redirect('../index.php'); }
require_once '../ai/ai_config.php';

$db = getDB();
$ai = AIService::make($db);

if (isset($_POST['run_scan'])) {
    $ai->fraud->scan(30);
    $msg = "Fraud scan complete.";
}
if (isset($_POST['update_status'], $_POST['flag_id'])) {
    $stmt = $db->prepare("UPDATE ai_fraud_flags SET status=?, reviewed_by=?, reviewed_at=NOW() WHERE flag_id=?");
    $stmt->bind_param('sii', $_POST['update_status'], $_SESSION['user_id'], $_POST['flag_id']);
    $stmt->execute();
    $msg = "Flag updated.";
}

$flags = $db->query("SELECT f.*, s.full_name FROM ai_fraud_flags f JOIN students s ON s.student_id = f.student_id ORDER BY f.created_at DESC LIMIT 200")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'AI Fraud Detection';
require_once '../includes/admin_ai_header.php';
?>
<h3><i class="fas fa-user-secret"></i> AI Fraud Detection</h3>
<p class="text-muted">Detects duplicate-QR sharing, impossible time gaps between scans, one-device-many-students patterns, and GPS anomalies relative to campus location.</p>
<?php if (!empty($msg)): ?><div class="alert alert-success"><?php echo $msg; ?></div><?php endif; ?>

<form method="post" class="mb-3">
    <button class="btn btn-primary" name="run_scan" value="1"><i class="fas fa-magnifying-glass"></i> Run fraud scan (last 30 days)</button>
</form>

<?php if (!$flags): ?>
    <div class="alert alert-info">No flags yet. Run a scan above.</div>
<?php else: ?>
<div class="table-responsive metric-card">
    <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Student</th><th>Type</th><th>Score</th><th>Details</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach ($flags as $f): $d = json_decode($f['details'], true) ?: []; ?>
            <tr>
                <td><?php echo htmlspecialchars($f['full_name']); ?></td>
                <td><span class="badge bg-dark"><?php echo str_replace('_',' ',$f['flag_type']); ?></span></td>
                <td><?php echo $f['fraud_score']; ?>/100</td>
                <td><small><?php foreach ($d as $k=>$v) echo htmlspecialchars($k).': '.htmlspecialchars(is_array($v)?json_encode($v):$v).'<br>'; ?></small></td>
                <td><span class="badge badge-<?php echo strtolower($f['status']); ?>"><?php echo $f['status']; ?></span></td>
                <td>
                    <form method="post" class="d-flex gap-1">
                        <input type="hidden" name="flag_id" value="<?php echo $f['flag_id']; ?>">
                        <select name="update_status" class="form-select form-select-sm">
                            <?php foreach (['Open','Reviewed','Confirmed','Dismissed'] as $s): ?>
                                <option value="<?php echo $s; ?>" <?php echo $f['status']===$s?'selected':''; ?>><?php echo $s; ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button class="btn btn-sm btn-outline-primary">Save</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>
<?php require_once '../includes/admin_ai_footer.php'; ?>
