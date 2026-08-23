<?php
// admin/academic_calendar.php - Academic Calendar (Phase 3)
require_once '../config.php';
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') { redirect('../index.php'); }
$db = getDB();

if (isset($_POST['add_event'])) {
    $deptId = $_POST['department_id'] !== '' ? (int)$_POST['department_id'] : null;
    $end = $_POST['end_date'] !== '' ? $_POST['end_date'] : $_POST['start_date'];
    $stmt = $db->prepare("INSERT INTO academic_calendar (title, description, event_type, start_date, end_date, department_id, created_by) VALUES (?,?,?,?,?,?,?)");
    $stmt->bind_param('sssssii', $_POST['title'], $_POST['description'], $_POST['event_type'], $_POST['start_date'], $end, $deptId, $_SESSION['user_id']);
    $stmt->execute();
    $msg = "Event added.";
}
if (isset($_POST['delete_event'])) {
    $db->query("DELETE FROM academic_calendar WHERE event_id = " . (int)$_POST['event_id']);
    $msg = "Event removed.";
}

$events = $db->query("SELECT c.*, d.department_name FROM academic_calendar c LEFT JOIN departments d ON d.department_id=c.department_id ORDER BY start_date ASC")->fetch_all(MYSQLI_ASSOC);
$departments = $db->query("SELECT department_id, department_name FROM departments ORDER BY department_name")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Academic Calendar';
require_once '../includes/admin_ai_header.php';
?>
<h3><i class="fas fa-calendar-alt"></i> Academic Calendar</h3>
<?php if (!empty($msg)): ?><div class="alert alert-success"><?php echo $msg; ?></div><?php endif; ?>

<form method="post" class="metric-card mb-4 row g-2">
    <div class="col-md-3"><label class="form-label">Title</label><input name="title" class="form-control" required></div>
    <div class="col-md-2"><label class="form-label">Type</label>
        <select name="event_type" class="form-select">
            <?php foreach (['Holiday','Exam','Semester Start','Semester End','Event','Deadline'] as $t): ?><option><?php echo $t; ?></option><?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-2"><label class="form-label">Start date</label><input type="date" name="start_date" class="form-control" required></div>
    <div class="col-md-2"><label class="form-label">End date (optional)</label><input type="date" name="end_date" class="form-control"></div>
    <div class="col-md-2"><label class="form-label">Department (blank = all)</label>
        <select name="department_id" class="form-select"><option value="">All</option><?php foreach ($departments as $d): ?><option value="<?php echo $d['department_id']; ?>"><?php echo htmlspecialchars($d['department_name']); ?></option><?php endforeach; ?></select>
    </div>
    <div class="col-md-6"><label class="form-label">Description</label><input name="description" class="form-control"></div>
    <div class="col-12"><button class="btn btn-primary mt-2" name="add_event" value="1">Add Event</button></div>
</form>

<div class="table-responsive metric-card">
    <table class="table table-sm align-middle mb-0">
        <thead><tr><th>Title</th><th>Type</th><th>Dates</th><th>Scope</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($events as $e): ?>
        <tr>
            <td><?php echo htmlspecialchars($e['title']); ?><br><small class="text-muted"><?php echo htmlspecialchars($e['description']); ?></small></td>
            <td><span class="badge bg-info text-dark"><?php echo $e['event_type']; ?></span></td>
            <td><?php echo $e['start_date']; ?><?php echo $e['end_date'] && $e['end_date']!==$e['start_date'] ? ' → '.$e['end_date'] : ''; ?></td>
            <td><?php echo $e['department_name'] ?? 'University-wide'; ?></td>
            <td><form method="post"><input type="hidden" name="event_id" value="<?php echo $e['event_id']; ?>"><button class="btn btn-sm btn-outline-danger" name="delete_event" value="1">✕</button></form></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require_once '../includes/admin_ai_footer.php'; ?>
