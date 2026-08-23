<?php
// admin/leave_management.php - Leave Management (Phase 2)
require_once '../config.php';
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') { redirect('../index.php'); }
$db = getDB();

if (isset($_POST['action'], $_POST['leave_id'])) {
    $status = $_POST['action'] === 'approve' ? 'Approved' : 'Rejected';
    $stmt = $db->prepare("UPDATE leave_requests SET status=?, reviewed_by=?, review_note=?, reviewed_at=NOW() WHERE leave_id=?");
    $note = trim($_POST['review_note'] ?? '');
    $stmt->bind_param('sisi', $status, $_SESSION['user_id'], $note, $_POST['leave_id']);
    $stmt->execute();
    $msg = "Leave request $status.";
}

$filter = $_GET['status'] ?? 'Pending';
$where = $filter !== 'All' ? "WHERE l.status = '" . $db->real_escape_string($filter) . "'" : '';
$leaves = $db->query(
    "SELECT l.*,
        CASE WHEN l.applicant_type='student' THEN (SELECT full_name FROM students WHERE student_id=l.applicant_id)
             ELSE (SELECT full_name FROM teachers WHERE teacher_id=l.applicant_id) END as applicant_name
     FROM leave_requests l $where ORDER BY l.created_at DESC"
)->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Leave Management';
require_once '../includes/admin_ai_header.php';
?>
<h3><i class="fas fa-calendar-minus"></i> Leave Management</h3>
<?php if (!empty($msg)): ?><div class="alert alert-success"><?php echo $msg; ?></div><?php endif; ?>

<form method="get" class="mb-3">
    <select name="status" class="form-select w-auto d-inline-block" onchange="this.form.submit()">
        <?php foreach (['Pending','Approved','Rejected','All'] as $s): ?>
            <option value="<?php echo $s; ?>" <?php echo $filter===$s?'selected':''; ?>><?php echo $s; ?></option>
        <?php endforeach; ?>
    </select>
</form>

<?php if (!$leaves): ?>
    <div class="alert alert-info">No <?php echo strtolower($filter); ?> leave requests.</div>
<?php else: ?>
<div class="table-responsive metric-card">
    <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Applicant</th><th>Type</th><th>Leave Type</th><th>Dates</th><th>Reason</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach ($leaves as $l): ?>
        <tr>
            <td><?php echo htmlspecialchars($l['applicant_name'] ?? 'Unknown'); ?></td>
            <td><?php echo ucfirst($l['applicant_type']); ?></td>
            <td><?php echo $l['leave_type']; ?></td>
            <td><?php echo $l['start_date']; ?> → <?php echo $l['end_date']; ?></td>
            <td><?php echo htmlspecialchars($l['reason']); ?></td>
            <td><span class="badge bg-<?php echo $l['status']==='Approved'?'success':($l['status']==='Rejected'?'danger':'secondary'); ?>"><?php echo $l['status']; ?></span></td>
            <td>
                <?php if ($l['status'] === 'Pending'): ?>
                <form method="post" class="d-flex gap-1">
                    <input type="hidden" name="leave_id" value="<?php echo $l['leave_id']; ?>">
                    <input type="text" name="review_note" class="form-control form-control-sm" placeholder="Note (optional)">
                    <button class="btn btn-sm btn-success" name="action" value="approve">Approve</button>
                    <button class="btn btn-sm btn-danger" name="action" value="reject">Reject</button>
                </form>
                <?php else: ?>
                    <small class="text-muted"><?php echo htmlspecialchars($l['review_note'] ?? ''); ?></small>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>
<?php require_once '../includes/admin_ai_footer.php'; ?>
