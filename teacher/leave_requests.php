<?php
// teacher/leave_requests.php - Teacher reviews leave requests from students
// in subjects they teach (or general requests from their department).
// Approving auto-updates attendance for the affected session(s); HOD review
// afterwards is an optional oversight step and does not block this.
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'teacher') {
    redirect('../index.php');
}

$teacher_id = $_SESSION['teacher_id'];
$db = getDB();

$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['decide'])) {
    $leave_id = intval($_POST['leave_id'] ?? 0);
    $decision = $_POST['decision'] === 'Approved' ? 'Approved' : 'Rejected';

    $lq = $db->prepare("SELECT * FROM leave_requests WHERE leave_id = ?");
    $lq->bind_param("i", $leave_id);
    $lq->execute();
    $leave = $lq->get_result()->fetch_assoc();

    if ($leave) {
        $stmt = $db->prepare("UPDATE leave_requests SET teacher_status = ?, teacher_id = ?, teacher_decided_at = NOW() WHERE leave_id = ?");
        $stmt->bind_param("sii", $decision, $teacher_id, $leave_id);
        $stmt->execute();

        if ($decision === 'Approved') {
            // Mark every session in the leave date range (matching subject, if
            // one was specified) as Present for this student, since approved
            // leave should not count against attendance %.
            $sess_q = "SELECT sess.session_id FROM attendance_sessions sess
                       JOIN students s ON s.student_id = ?
                       WHERE sess.semester_id = s.semester_id AND sess.section_id = s.section_id
                         AND sess.session_date BETWEEN ? AND ?" .
                      ($leave['subject_id'] ? " AND sess.subject_id = ?" : "");
            $sq = $db->prepare($sess_q);
            if ($leave['subject_id']) {
                $sq->bind_param("issi", $leave['student_id'], $leave['from_date'], $leave['to_date'], $leave['subject_id']);
            } else {
                $sq->bind_param("iss", $leave['student_id'], $leave['from_date'], $leave['to_date']);
            }
            $sq->execute();
            $sres = $sq->get_result();
            while ($srow = $sres->fetch_assoc()) {
                // Insert if missing, otherwise leave existing Present/Late rows untouched
                $chk = $db->prepare("SELECT attendance_id FROM attendance WHERE session_id = ? AND student_id = ?");
                $chk->bind_param("ii", $srow['session_id'], $leave['student_id']);
                $chk->execute();
                if ($chk->get_result()->num_rows === 0) {
                    $ins = $db->prepare("INSERT INTO attendance (student_id, session_id, teacher_id, attendance_date, attendance_time, status) VALUES (?, ?, ?, CURDATE(), CURTIME(), 'Present')");
                    $ins->bind_param("iii", $leave['student_id'], $srow['session_id'], $teacher_id);
                    $ins->execute();
                }
            }
            $upd = $db->prepare("UPDATE leave_requests SET attendance_updated = 1 WHERE leave_id = ?");
            $upd->bind_param("i", $leave_id);
            $upd->execute();
        }

        createNotification('student', $leave['student_id'], 'Leave Request ' . $decision,
            'Your leave request for ' . $leave['from_date'] . ' to ' . $leave['to_date'] . ' was ' . strtolower($decision) . ' by your teacher.');

        // Notify the department's HOD for oversight (optional review, does not block anything)
        $dq = $db->prepare("SELECT department_id FROM teachers WHERE teacher_id = ?");
        $dq->bind_param("i", $teacher_id);
        $dq->execute();
        $drow = $dq->get_result()->fetch_assoc();
        if ($drow) {
            $hq = $db->prepare("SELECT viewer_id FROM viewer_accounts WHERE role = 'HOD' AND department_id = ?");
            $hq->bind_param("i", $drow['department_id']);
            $hq->execute();
            $hrow = $hq->get_result()->fetch_assoc();
            if ($hrow) {
                createNotification('hod', $hrow['viewer_id'], 'Leave Request Reviewed',
                    'A leave request was ' . strtolower($decision) . ' by a teacher and is available for your review.');
            }
        }

        $message = 'Leave request ' . strtolower($decision) . '.';
        $message_type = 'success';
    }
}

$pending = $db->prepare("SELECT l.*, s.full_name, s.roll_number, sub.subject_name
                          FROM leave_requests l
                          JOIN students s ON s.student_id = l.student_id
                          LEFT JOIN subjects sub ON sub.subject_id = l.subject_id
                          WHERE l.teacher_status = 'Pending'
                            AND (l.subject_id IS NULL OR l.subject_id IN (SELECT DISTINCT subject_id FROM attendance_sessions WHERE teacher_id = ?))
                          ORDER BY l.created_at DESC");
$pending->bind_param("i", $teacher_id);
$pending->execute();
$pending = $pending->get_result();

$history = $db->prepare("SELECT l.*, s.full_name, s.roll_number, sub.subject_name
                          FROM leave_requests l
                          JOIN students s ON s.student_id = l.student_id
                          LEFT JOIN subjects sub ON sub.subject_id = l.subject_id
                          WHERE l.teacher_id = ? AND l.teacher_status != 'Pending'
                          ORDER BY l.teacher_decided_at DESC LIMIT 30");
$history->bind_param("i", $teacher_id);
$history->execute();
$history = $history->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Leave Requests - Teacher</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body style="background:#F4F6FA;">
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:#1E3A6D;">
        <div class="container">
            <a class="navbar-brand" href="dashboard.php"><i class="fas fa-file-signature"></i> Leave Requests</a>
            <a href="dashboard.php" class="btn btn-outline-light btn-sm ms-auto"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
        </div>
    </nav>

    <div class="container mt-4 mb-5">
        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show">
                <?php echo htmlspecialchars($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="card mb-4">
            <div class="card-header text-white" style="background:#1E3A6D;"><i class="fas fa-clock"></i> Pending Requests</div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead><tr><th>Student</th><th>Subject</th><th>Dates</th><th>Reason</th><th>Attachment</th><th>Action</th></tr></thead>
                        <tbody>
                            <?php if ($pending->num_rows > 0): while ($l = $pending->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($l['full_name'] . ' (' . $l['roll_number'] . ')'); ?></td>
                                    <td><?php echo htmlspecialchars($l['subject_name'] ?? 'General'); ?></td>
                                    <td><?php echo htmlspecialchars($l['from_date'] . ' to ' . $l['to_date']); ?></td>
                                    <td class="small"><?php echo htmlspecialchars($l['reason']); ?></td>
                                    <td><?php if ($l['attachment_path']): ?><a href="../<?php echo htmlspecialchars($l['attachment_path']); ?>" target="_blank">View</a><?php else: ?>-<?php endif; ?></td>
                                    <td class="text-nowrap">
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="leave_id" value="<?php echo $l['leave_id']; ?>">
                                            <input type="hidden" name="decision" value="Approved">
                                            <button type="submit" name="decide" class="btn btn-sm btn-success">Approve</button>
                                        </form>
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="leave_id" value="<?php echo $l['leave_id']; ?>">
                                            <input type="hidden" name="decision" value="Rejected">
                                            <button type="submit" name="decide" class="btn btn-sm btn-danger">Reject</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endwhile; else: ?>
                                <tr><td colspan="6" class="text-muted text-center">No pending leave requests.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header text-white" style="background:#1E3A6D;"><i class="fas fa-history"></i> Recently Decided</div>
            <div class="card-body">
                <table class="table table-sm table-hover mb-0">
                    <thead><tr><th>Student</th><th>Dates</th><th>Decision</th></tr></thead>
                    <tbody>
                        <?php if ($history->num_rows > 0): while ($l = $history->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($l['full_name']); ?></td>
                                <td><?php echo htmlspecialchars($l['from_date'] . ' to ' . $l['to_date']); ?></td>
                                <td><span class="badge bg-<?php echo $l['teacher_status'] === 'Approved' ? 'success' : 'danger'; ?>"><?php echo htmlspecialchars($l['teacher_status']); ?></span></td>
                            </tr>
                        <?php endwhile; else: ?>
                            <tr><td colspan="3" class="text-muted text-center">No history yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<?php include '../includes/floating_chatbot.php'; ?>
</body>
</html>
