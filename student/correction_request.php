<?php
// student/correction_request.php - Student disputes a specific session's
// marked attendance status and asks the teacher to fix it.
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'student') {
    redirect('../index.php');
}

$student_id = $_SESSION['student_id'];
$db = getDB();

$stu = $db->query("SELECT semester_id, section_id, full_name FROM students WHERE student_id = " . intval($student_id))->fetch_assoc();

$message = '';
$message_type = '';

// Sessions this student could have attended in the last 30 days, with
// whatever attendance row (if any) they already have for each one.
$sess_stmt = $db->prepare("SELECT sess.session_id, sess.session_date, sub.subject_name, sub.subject_code,
                                   a.status as current_status
                            FROM attendance_sessions sess
                            JOIN subjects sub ON sub.subject_id = sess.subject_id
                            LEFT JOIN attendance a ON a.session_id = sess.session_id AND a.student_id = ?
                            WHERE sess.semester_id = ? AND sess.section_id = ?
                              AND sess.session_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                              AND sess.session_date <= CURDATE()
                            ORDER BY sess.session_date DESC, sess.start_time DESC
                            LIMIT 100");
$sess_stmt->bind_param("iii", $student_id, $stu['semester_id'], $stu['section_id']);
$sess_stmt->execute();
$recent_sessions = $sess_stmt->get_result();
$sessions_list = [];
while ($row = $recent_sessions->fetch_assoc()) { $sessions_list[] = $row; }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['request_correction'])) {
    $session_id = intval($_POST['session_id'] ?? 0);
    $requested_status = sanitize($_POST['requested_status'] ?? '');
    $reason = sanitize($_POST['reason'] ?? '');
    $current_status = sanitize($_POST['current_status'] ?? 'Absent'); // 'Absent' also covers "no row yet"

    if (!$session_id || !in_array($requested_status, ['Present', 'Absent', 'Late']) || empty($reason)) {
        $message = 'Please pick a session, the status you are requesting, and a reason.';
        $message_type = 'danger';
    } elseif ($requested_status === $current_status) {
        $message = 'Requested status is the same as the current one.';
        $message_type = 'danger';
    } else {
        // One pending request per session at a time
        $dup = $db->prepare("SELECT correction_id FROM attendance_correction_requests WHERE student_id = ? AND session_id = ? AND status = 'Pending'");
        $dup->bind_param("ii", $student_id, $session_id);
        $dup->execute();
        if ($dup->get_result()->num_rows > 0) {
            $message = 'You already have a pending correction request for this session.';
            $message_type = 'danger';
        } else {
            $stmt = $db->prepare("INSERT INTO attendance_correction_requests (student_id, session_id, current_status, requested_status, reason) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("issss", $student_id, $session_id, $current_status, $requested_status, $reason);
            if ($stmt->execute()) {
                $message = 'Correction request submitted!';
                $message_type = 'success';

                $tq = $db->prepare("SELECT teacher_id FROM attendance_sessions WHERE session_id = ?");
                $tq->bind_param("i", $session_id);
                $tq->execute();
                $trow = $tq->get_result()->fetch_assoc();
                if ($trow) {
                    createNotification('teacher', $trow['teacher_id'], 'Attendance Correction Request',
                        htmlspecialchars($stu['full_name']) . ' requested a correction (' . $current_status . ' -> ' . $requested_status . ').');
                }
            } else {
                $message = 'Failed to submit request.';
                $message_type = 'danger';
            }
        }
    }
}

$my_requests = $db->prepare("SELECT cr.*, sub.subject_name, sess.session_date
                              FROM attendance_correction_requests cr
                              JOIN attendance_sessions sess ON sess.session_id = cr.session_id
                              JOIN subjects sub ON sub.subject_id = sess.subject_id
                              WHERE cr.student_id = ? ORDER BY cr.created_at DESC");
$my_requests->bind_param("i", $student_id);
$my_requests->execute();
$my_requests = $my_requests->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance Correction - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body style="background:#F4F6FA;">
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:#1E3A6D;">
        <div class="container">
            <a class="navbar-brand" href="dashboard.php"><i class="fas fa-rotate"></i> Attendance Correction</a>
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

        <div class="row g-4">
            <div class="col-lg-5">
                <div class="card">
                    <div class="card-header text-white" style="background:#1E3A6D;">
                        <h5 class="mb-0"><i class="fas fa-pen"></i> Request a Correction</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($sessions_list)): ?>
                            <p class="text-muted">No sessions found in the last 30 days for your section.</p>
                        <?php else: ?>
                        <form method="POST">
                            <div class="mb-3">
                                <label class="form-label small text-muted text-uppercase">Session</label>
                                <select name="session_picker" id="session_picker" class="form-select" required>
                                    <option value="">Select a class session</option>
                                    <?php foreach ($sessions_list as $s): ?>
                                        <option value="<?php echo $s['session_id']; ?>" data-status="<?php echo htmlspecialchars($s['current_status'] ?? 'Absent'); ?>">
                                            <?php echo htmlspecialchars($s['session_date'] . ' - ' . $s['subject_code'] . ' - ' . $s['subject_name']); ?>
                                            (currently <?php echo htmlspecialchars($s['current_status'] ?? 'Absent'); ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <input type="hidden" name="session_id" id="session_id">
                                <input type="hidden" name="current_status" id="current_status">
                            </div>
                            <div class="mb-3">
                                <label class="form-label small text-muted text-uppercase">Requested Status</label>
                                <select name="requested_status" class="form-select" required>
                                    <option value="Present">Present</option>
                                    <option value="Late">Late</option>
                                    <option value="Absent">Absent</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small text-muted text-uppercase">Reason</label>
                                <textarea name="reason" class="form-control" rows="3" required placeholder="e.g. I was present but the QR expired before I could scan"></textarea>
                            </div>
                            <button type="submit" name="request_correction" class="btn text-white w-100" style="background:#1E3A6D;">Submit Request</button>
                        </form>
                        <script>
                            // Keep the hidden session_id/current_status fields in sync with the dropdown
                            document.getElementById('session_picker').addEventListener('change', function () {
                                var opt = this.options[this.selectedIndex];
                                document.getElementById('session_id').value = this.value;
                                document.getElementById('current_status').value = opt.getAttribute('data-status') || 'Absent';
                            });
                        </script>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="card">
                    <div class="card-header text-white" style="background:#1E3A6D;">
                        <h5 class="mb-0"><i class="fas fa-list"></i> My Correction Requests</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm table-hover mb-0">
                                <thead><tr><th>Session</th><th>Change</th><th>Status</th></tr></thead>
                                <tbody>
                                    <?php if ($my_requests->num_rows > 0): while ($r = $my_requests->fetch_assoc()):
                                        $badge = ['Pending' => 'secondary', 'Approved' => 'success', 'Rejected' => 'danger'][$r['status']];
                                    ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($r['session_date'] . ' - ' . $r['subject_name']); ?></td>
                                            <td><?php echo htmlspecialchars($r['current_status']) . ' &rarr; ' . htmlspecialchars($r['requested_status']); ?></td>
                                            <td><span class="badge bg-<?php echo $badge; ?>"><?php echo htmlspecialchars($r['status']); ?></span></td>
                                        </tr>
                                    <?php endwhile; else: ?>
                                        <tr><td colspan="3" class="text-muted text-center">No correction requests yet.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<?php include '../includes/floating_chatbot.php'; ?>
</body>
</html>
