<?php
// admin/attendance_correction.php - Attendance Correction workflow (Phase 2)
require_once '../config.php';
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') { redirect('../index.php'); }
$db = getDB();

if (isset($_POST['action'], $_POST['correction_id'])) {
    $db->begin_transaction();
    try {
        $stmt = $db->prepare("SELECT * FROM attendance_corrections WHERE correction_id=?");
        $stmt->bind_param('i', $_POST['correction_id']);
        $stmt->execute();
        $corr = $stmt->get_result()->fetch_assoc();

        $status = $_POST['action'] === 'approve' ? 'Approved' : 'Rejected';
        $note = trim($_POST['review_note'] ?? '');
        $upd = $db->prepare("UPDATE attendance_corrections SET status=?, reviewed_by=?, review_note=?, reviewed_at=NOW() WHERE correction_id=?");
        $upd->bind_param('sisi', $status, $_SESSION['user_id'], $note, $_POST['correction_id']);
        $upd->execute();

        if ($status === 'Approved' && $corr) {
            if ($corr['attendance_id']) {
                $u = $db->prepare("UPDATE attendance SET status=? WHERE attendance_id=?");
                $u->bind_param('si', $corr['requested_status'], $corr['attendance_id']);
                $u->execute();
            } elseif ($corr['session_id']) {
                // No existing record: insert one (e.g. teacher marking a student present who couldn't scan)
                $ins = $db->prepare("INSERT INTO attendance (student_id, session_id, teacher_id, attendance_date, attendance_time, status)
                                     SELECT ?, ?, teacher_id, session_date, start_time, ? FROM attendance_sessions WHERE session_id=?");
                $ins->bind_param('iisi', $corr['student_id'], $corr['session_id'], $corr['requested_status'], $corr['session_id']);
                $ins->execute();
            }
        }
        $db->commit();
        $msg = "Correction request $status.";
    } catch (Exception $e) {
        $db->rollback();
        $msg = "Error: " . $e->getMessage();
    }
}

$filter = $_GET['status'] ?? 'Pending';
$where = $filter !== 'All' ? "WHERE c.status = '" . $db->real_escape_string($filter) . "'" : '';
$corrections = $db->query(
    "SELECT c.*, s.full_name FROM attendance_corrections c JOIN students s ON s.student_id = c.student_id $where ORDER BY c.created_at DESC"
)->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Attendance Correction';
require_once '../includes/admin_ai_header.php';
?>
<h3><i class="fas fa-pen"></i> Attendance Correction Requests</h3>
<?php if (!empty($msg)): ?><div class="alert alert-success"><?php echo $msg; ?></div><?php endif; ?>

<form method="get" class="mb-3">
    <select name="status" class="form-select w-auto d-inline-block" onchange="this.form.submit()">
        <?php foreach (['Pending','Approved','Rejected','All'] as $s): ?>
            <option value="<?php echo $s; ?>" <?php echo $filter===$s?'selected':''; ?>><?php echo $s; ?></option>
        <?php endforeach; ?>
    </select>
</form>

<?php if (!$corrections): ?>
    <div class="alert alert-info">No <?php echo strtolower($filter); ?> correction requests.</div>
<?php else: ?>
<div class="table-responsive metric-card">
    <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Student</th><th>Requested By</th><th>Current → Requested</th><th>Reason</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach ($corrections as $c): ?>
        <tr>
            <td><?php echo htmlspecialchars($c['full_name']); ?></td>
            <td><?php echo ucfirst($c['requested_by_type']); ?></td>
            <td><?php echo $c['current_status'] ?? '—'; ?> → <b><?php echo $c['requested_status']; ?></b></td>
            <td><?php echo htmlspecialchars($c['reason']); ?></td>
            <td><span class="badge bg-<?php echo $c['status']==='Approved'?'success':($c['status']==='Rejected'?'danger':'secondary'); ?>"><?php echo $c['status']; ?></span></td>
            <td>
                <?php if ($c['status'] === 'Pending'): ?>
                <form method="post" class="d-flex gap-1">
                    <input type="hidden" name="correction_id" value="<?php echo $c['correction_id']; ?>">
                    <input type="text" name="review_note" class="form-control form-control-sm" placeholder="Note">
                    <button class="btn btn-sm btn-success" name="action" value="approve">Approve</button>
                    <button class="btn btn-sm btn-danger" name="action" value="reject">Reject</button>
                </form>
                <?php else: ?>
                    <small class="text-muted"><?php echo htmlspecialchars($c['review_note'] ?? ''); ?></small>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>
<?php require_once '../includes/admin_ai_footer.php'; ?>
