<?php
// admin/attendance_rules.php - Attendance Rules engine configuration (Phase 2)
require_once '../config.php';
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') { redirect('../index.php'); }
$db = getDB();

if (isset($_POST['save_rule'])) {
    $deptId = $_POST['department_id'] !== '' ? (int)$_POST['department_id'] : null;
    $stmt = $db->prepare(
        "INSERT INTO attendance_rules (rule_name, department_id, min_attendance_percent, max_consecutive_absences, late_grace_minutes, late_counts_as_absent_after, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    );
    $stmt->bind_param('siddiii', $_POST['rule_name'], $deptId, $_POST['min_attendance_percent'], $_POST['max_consecutive_absences'], $_POST['late_grace_minutes'], $_POST['late_counts_as_absent_after'], $_SESSION['user_id']);
    $stmt->execute();
    $msg = "Rule saved.";
}
if (isset($_POST['toggle_rule'])) {
    $db->query("UPDATE attendance_rules SET is_active = 1 - is_active WHERE rule_id = " . (int)$_POST['rule_id']);
}

$rules = $db->query("SELECT r.*, d.department_name FROM attendance_rules r LEFT JOIN departments d ON d.department_id = r.department_id ORDER BY r.created_at DESC")->fetch_all(MYSQLI_ASSOC);
$departments = $db->query("SELECT department_id, department_name FROM departments ORDER BY department_name")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Attendance Rules';
require_once '../includes/admin_ai_header.php';
?>
<h3><i class="fas fa-gavel"></i> Attendance Rules</h3>
<p class="text-muted">These thresholds drive the AI Risk engine's shortage detection and the auto-flagging logic. University-wide rule applies when no department is selected.</p>
<?php if (!empty($msg)): ?><div class="alert alert-success"><?php echo $msg; ?></div><?php endif; ?>

<form method="post" class="metric-card mb-4 row g-2">
    <div class="col-md-3"><label class="form-label">Rule name</label><input name="rule_name" class="form-control" required></div>
    <div class="col-md-3"><label class="form-label">Department (blank = all)</label>
        <select name="department_id" class="form-select"><option value="">All</option>
            <?php foreach ($departments as $d): ?><option value="<?php echo $d['department_id']; ?>"><?php echo htmlspecialchars($d['department_name']); ?></option><?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-2"><label class="form-label">Min attendance %</label><input type="number" step="0.1" name="min_attendance_percent" class="form-control" value="75" required></div>
    <div class="col-md-2"><label class="form-label">Max consecutive absences</label><input type="number" name="max_consecutive_absences" class="form-control" value="3" required></div>
    <div class="col-md-1"><label class="form-label">Late grace (min)</label><input type="number" name="late_grace_minutes" class="form-control" value="10" required></div>
    <div class="col-md-1"><label class="form-label">Lates = 1 absent</label><input type="number" name="late_counts_as_absent_after" class="form-control" value="3" required></div>
    <div class="col-12"><button class="btn btn-primary mt-2" name="save_rule" value="1">Save Rule</button></div>
</form>

<div class="table-responsive metric-card">
    <table class="table table-sm align-middle mb-0">
        <thead><tr><th>Rule</th><th>Scope</th><th>Min %</th><th>Max Consec. Absent</th><th>Late Grace</th><th>Active</th></tr></thead>
        <tbody>
        <?php foreach ($rules as $r): ?>
        <tr>
            <td><?php echo htmlspecialchars($r['rule_name']); ?></td>
            <td><?php echo $r['department_name'] ?? 'University-wide'; ?></td>
            <td><?php echo $r['min_attendance_percent']; ?>%</td>
            <td><?php echo $r['max_consecutive_absences']; ?></td>
            <td><?php echo $r['late_grace_minutes']; ?> min</td>
            <td>
                <form method="post" class="d-inline">
                    <input type="hidden" name="rule_id" value="<?php echo $r['rule_id']; ?>">
                    <button class="btn btn-sm btn-outline-<?php echo $r['is_active']?'success':'secondary'; ?>" name="toggle_rule" value="1"><?php echo $r['is_active']?'Active':'Inactive'; ?></button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require_once '../includes/admin_ai_footer.php'; ?>
