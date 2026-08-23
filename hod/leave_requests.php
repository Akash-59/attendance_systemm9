<?php
// hod/leave_requests.php - HOD's optional oversight review of leave requests.
// Teacher approval already updated attendance; this is a review/audit layer,
// not a gate (matches "HOD Approval (optional)" from the spec).
require_once '../config.php';
$department_id = requireHOD();
$viewer_id = $_SESSION['viewer_id'];
$db = getDB();

$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['decision'])) {
    $leave_id = intval($_POST['leave_id'] ?? 0);
    $decision = $_POST['decision'] === 'Approved' ? 'Approved' : 'Rejected';

    $stmt = $db->prepare("UPDATE leave_requests l
                           JOIN students s ON s.student_id = l.student_id
                           SET l.hod_status = ?, l.hod_viewer_id = ?, l.hod_decided_at = NOW()
                           WHERE l.leave_id = ? AND s.department_id = ?");
    $stmt->bind_param("siii", $decision, $viewer_id, $leave_id, $department_id);
    if ($stmt->execute() && $stmt->affected_rows > 0) {
        $sq = $db->prepare("SELECT student_id, from_date, to_date FROM leave_requests WHERE leave_id = ?");
        $sq->bind_param("i", $leave_id);
        $sq->execute();
        $leave = $sq->get_result()->fetch_assoc();
        if ($leave) {
            createNotification('student', $leave['student_id'], 'Leave Reviewed by HOD',
                'Your leave for ' . $leave['from_date'] . ' to ' . $leave['to_date'] . ' was reviewed by your HOD: ' . $decision . '.');
        }
        $message = 'Review recorded.';
        $message_type = 'success';
    } else {
        $message = 'Could not record review (request may not belong to your department).';
        $message_type = 'danger';
    }
}

// Requests already decided by a teacher, awaiting HOD oversight
$pending = $db->prepare("SELECT l.*, s.full_name, s.roll_number, sub.subject_name, t.full_name as teacher_name
                          FROM leave_requests l
                          JOIN students s ON s.student_id = l.student_id
                          LEFT JOIN subjects sub ON sub.subject_id = l.subject_id
                          LEFT JOIN teachers t ON t.teacher_id = l.teacher_id
                          WHERE s.department_id = ? AND l.teacher_status != 'Pending' AND l.hod_status = 'Pending'
                          ORDER BY l.teacher_decided_at DESC");
$pending->bind_param("i", $department_id);
$pending->execute();
$pending = $pending->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Leave Oversight - HOD</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body style="background:#F4F6FA;">
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:#5B3A8E;">
        <div class="container">
            <a class="navbar-brand" href="dashboard.php"><i class="fas fa-file-signature"></i> Leave Oversight</a>
            <div class="navbar-nav ms-auto">
                <a href="dashboard.php" class="btn btn-light btn-sm me-2">Back to Dashboard</a>
                <a href="logout.php" class="btn btn-outline-light btn-sm">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4 mb-5">
        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show">
                <?php echo htmlspecialchars($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <p class="text-muted">This is an optional oversight review. The teacher's decision already updated the student's attendance - your review here is for departmental record-keeping.</p>

        <div class="card">
            <div class="card-header text-white" style="background:#5B3A8E;"><i class="fas fa-clock"></i> Awaiting Your Review</div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead><tr><th>Student</th><th>Subject</th><th>Dates</th><th>Teacher Decision</th><th>Teacher</th><th>Action</th></tr></thead>
                        <tbody>
                            <?php if ($pending->num_rows > 0): while ($l = $pending->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($l['full_name'] . ' (' . $l['roll_number'] . ')'); ?></td>
                                    <td><?php echo htmlspecialchars($l['subject_name'] ?? 'General'); ?></td>
                                    <td><?php echo htmlspecialchars($l['from_date'] . ' to ' . $l['to_date']); ?></td>
                                    <td><span class="badge bg-<?php echo $l['teacher_status'] === 'Approved' ? 'success' : 'danger'; ?>"><?php echo htmlspecialchars($l['teacher_status']); ?></span></td>
                                    <td><?php echo htmlspecialchars($l['teacher_name'] ?? '-'); ?></td>
                                    <td class="text-nowrap">
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="leave_id" value="<?php echo $l['leave_id']; ?>">
                                            <button type="submit" name="decision" value="Approved" class="btn btn-sm btn-success">Acknowledge</button>
                                            <button type="submit" name="decision" value="Rejected" class="btn btn-sm btn-outline-danger">Flag</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endwhile; else: ?>
                                <tr><td colspan="6" class="text-muted text-center">Nothing awaiting review.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
