<?php
// teacher/correction_requests.php - Teacher reviews attendance correction
// requests for sessions they personally took.
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'teacher') {
    redirect('../index.php');
}

$teacher_id = $_SESSION['teacher_id'];
$db = getDB();

$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['decision'])) {
    $correction_id = intval($_POST['correction_id'] ?? 0);
    $decision = $_POST['decision'] === 'Approved' ? 'Approved' : 'Rejected';
    $remarks = sanitize($_POST['remarks'] ?? '');

    // Only allow deciding requests for sessions this teacher actually took
    $cq = $db->prepare("SELECT cr.*, sess.teacher_id as session_teacher_id, sess.session_date
                         FROM attendance_correction_requests cr
                         JOIN attendance_sessions sess ON sess.session_id = cr.session_id
                         WHERE cr.correction_id = ? AND cr.status = 'Pending'");
    $cq->bind_param("i", $correction_id);
    $cq->execute();
    $correction = $cq->get_result()->fetch_assoc();

    if (!$correction || (int) $correction['session_teacher_id'] !== (int) $teacher_id) {
        $message = 'That request is not available for you to review.';
        $message_type = 'danger';
    } else {
        $stmt = $db->prepare("UPDATE attendance_correction_requests SET status = ?, teacher_id = ?, teacher_remarks = ?, decided_at = NOW() WHERE correction_id = ?");
        $stmt->bind_param("sisi", $decision, $teacher_id, $remarks, $correction_id);
        $stmt->execute();

        if ($decision === 'Approved') {
            $chk = $db->prepare("SELECT attendance_id FROM attendance WHERE session_id = ? AND student_id = ?");
            $chk->bind_param("ii", $correction['session_id'], $correction['student_id']);
            $chk->execute();
            $existing = $chk->get_result()->fetch_assoc();

            if ($existing) {
                $upd = $db->prepare("UPDATE attendance SET status = ? WHERE attendance_id = ?");
                $upd->bind_param("si", $correction['requested_status'], $existing['attendance_id']);
                $upd->execute();
            } else {
                // No row existed (student was never marked for this session at all)
                $ins = $db->prepare("INSERT INTO attendance (student_id, session_id, teacher_id, attendance_date, attendance_time, status) VALUES (?, ?, ?, ?, CURTIME(), ?)");
                $ins->bind_param("iiiss", $correction['student_id'], $correction['session_id'], $teacher_id, $correction['session_date'], $correction['requested_status']);
                $ins->execute();
            }
        }

        createNotification('student', $correction['student_id'], 'Attendance Correction ' . $decision,
            'Your correction request (' . $correction['current_status'] . ' -> ' . $correction['requested_status'] . ') was ' . strtolower($decision) . '.' . ($remarks ? ' Remarks: ' . $remarks : ''));

        $message = 'Correction request ' . strtolower($decision) . '.';
        $message_type = 'success';
    }
}

$pending = $db->prepare("SELECT cr.*, s.full_name, s.roll_number, sub.subject_name
                          FROM attendance_correction_requests cr
                          JOIN students s ON s.student_id = cr.student_id
                          JOIN attendance_sessions sess ON sess.session_id = cr.session_id
                          JOIN subjects sub ON sub.subject_id = sess.subject_id
                          WHERE cr.status = 'Pending' AND sess.teacher_id = ?
                          ORDER BY cr.created_at DESC");
$pending->bind_param("i", $teacher_id);
$pending->execute();
$pending = $pending->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Correction Requests - Teacher</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body style="background:#F4F6FA;">
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:#1E3A6D;">
        <div class="container">
            <a class="navbar-brand" href="dashboard.php"><i class="fas fa-rotate"></i> Attendance Correction Requests</a>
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

        <div class="card">
            <div class="card-header text-white" style="background:#1E3A6D;"><i class="fas fa-clock"></i> Pending Requests</div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead><tr><th>Student</th><th>Subject</th><th>Change</th><th>Reason</th><th>Action</th></tr></thead>
                        <tbody>
                            <?php if ($pending->num_rows > 0): while ($c = $pending->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($c['full_name'] . ' (' . $c['roll_number'] . ')'); ?></td>
                                    <td><?php echo htmlspecialchars($c['subject_name']); ?></td>
                                    <td><?php echo htmlspecialchars($c['current_status']) . ' &rarr; ' . htmlspecialchars($c['requested_status']); ?></td>
                                    <td class="small"><?php echo htmlspecialchars($c['reason']); ?></td>
                                    <td class="text-nowrap">
                                        <form method="POST" class="d-inline-flex gap-1 align-items-center">
                                            <input type="hidden" name="correction_id" value="<?php echo $c['correction_id']; ?>">
                                            <input type="text" name="remarks" class="form-control form-control-sm" placeholder="Remarks (optional)" style="width:150px;">
                                            <button type="submit" name="decision" value="Approved" class="btn btn-sm btn-success">Approve</button>
                                            <button type="submit" name="decision" value="Rejected" class="btn btn-sm btn-danger">Reject</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endwhile; else: ?>
                                <tr><td colspan="5" class="text-muted text-center">No pending correction requests.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<?php include '../includes/floating_chatbot.php'; ?>
</body>
</html>
