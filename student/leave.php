<?php
// student/leave.php - Student applies for leave and tracks its status.
// Workflow: Student -> Teacher (required) -> HOD (optional oversight review).
// Attendance is auto-updated as soon as the Teacher approves (HOD review does
// not gate it - matches "HOD Approval (optional)" from the spec).
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'student') {
    redirect('../index.php');
}

$student_id = $_SESSION['student_id'];
$db = getDB();

$stu = $db->query("SELECT department_id, full_name FROM students WHERE student_id = " . intval($student_id))->fetch_assoc();
$department_id = $stu['department_id'];

$message = '';
$message_type = '';

// Subjects this student can request leave against (their own department/semester)
$subjects = $db->query("SELECT subject_id, subject_name, subject_code FROM subjects
                         WHERE department_id = " . intval($department_id) . " ORDER BY subject_name");

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['apply_leave'])) {
    $subject_id = !empty($_POST['subject_id']) ? intval($_POST['subject_id']) : null;
    $from_date = sanitize($_POST['from_date'] ?? '');
    $to_date = sanitize($_POST['to_date'] ?? '');
    $reason = sanitize($_POST['reason'] ?? '');

    if (empty($from_date) || empty($to_date) || empty($reason)) {
        $message = 'From date, to date and reason are required.';
        $message_type = 'danger';
    } elseif (strtotime($to_date) < strtotime($from_date)) {
        $message = 'To date cannot be before from date.';
        $message_type = 'danger';
    } else {
        $upload = uploadSupportingDocument($_FILES['attachment'] ?? null, 'leave_documents', $student_id);
        if (!$upload['success']) {
            $message = $upload['message'];
            $message_type = 'danger';
        } else {
            $stmt = $db->prepare("INSERT INTO leave_requests (student_id, subject_id, from_date, to_date, reason, attachment_path) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("iissss", $student_id, $subject_id, $from_date, $to_date, $reason, $upload['path']);
            if ($stmt->execute()) {
                $message = 'Leave request submitted!';
                $message_type = 'success';

                // Notify every teacher of the selected subject (or, if no
                // subject was picked, every teacher who has taken a session
                // for this student's department) so someone can act on it.
                if ($subject_id) {
                    $tq = $db->prepare("SELECT DISTINCT teacher_id FROM attendance_sessions WHERE subject_id = ?");
                    $tq->bind_param("i", $subject_id);
                } else {
                    $tq = $db->prepare("SELECT DISTINCT t.teacher_id FROM teachers t WHERE t.department_id = ?");
                    $tq->bind_param("i", $department_id);
                }
                $tq->execute();
                $tres = $tq->get_result();
                while ($trow = $tres->fetch_assoc()) {
                    createNotification('teacher', $trow['teacher_id'], 'New Leave Request',
                        htmlspecialchars($stu['full_name']) . ' applied for leave from ' . $from_date . ' to ' . $to_date . '.');
                }
            } else {
                $message = 'Failed to submit leave request.';
                $message_type = 'danger';
            }
        }
    }
}

$my_leaves = $db->prepare("SELECT l.*, sub.subject_name FROM leave_requests l
                            LEFT JOIN subjects sub ON sub.subject_id = l.subject_id
                            WHERE l.student_id = ? ORDER BY l.created_at DESC");
$my_leaves->bind_param("i", $student_id);
$my_leaves->execute();
$my_leaves = $my_leaves->get_result();

function statusBadge($status) {
    $map = ['Pending' => 'secondary', 'Approved' => 'success', 'Rejected' => 'danger'];
    return '<span class="badge bg-' . ($map[$status] ?? 'secondary') . '">' . htmlspecialchars($status) . '</span>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Leave Requests - <?php echo APP_NAME; ?></title>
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

        <div class="row g-4">
            <div class="col-lg-5">
                <div class="card">
                    <div class="card-header text-white" style="background:#1E3A6D;">
                        <h5 class="mb-0"><i class="fas fa-pen"></i> Apply for Leave</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" enctype="multipart/form-data">
                            <div class="mb-3">
                                <label class="form-label small text-muted text-uppercase">Subject (optional)</label>
                                <select name="subject_id" class="form-select">
                                    <option value="">All subjects / general leave</option>
                                    <?php while ($sub = $subjects->fetch_assoc()): ?>
                                        <option value="<?php echo $sub['subject_id']; ?>"><?php echo htmlspecialchars($sub['subject_code'] . ' - ' . $sub['subject_name']); ?></option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <label class="form-label small text-muted text-uppercase">From</label>
                                    <input type="date" name="from_date" class="form-control" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small text-muted text-uppercase">To</label>
                                    <input type="date" name="to_date" class="form-control" required>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small text-muted text-uppercase">Reason</label>
                                <textarea name="reason" class="form-control" rows="3" required></textarea>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small text-muted text-uppercase">Medical Document (optional)</label>
                                <input type="file" name="attachment" class="form-control" accept="image/jpeg,image/png,application/pdf">
                                <div class="form-text">JPG, PNG or PDF, up to 5MB.</div>
                            </div>
                            <button type="submit" name="apply_leave" class="btn text-white w-100" style="background:#1E3A6D;">Submit Request</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="card">
                    <div class="card-header text-white" style="background:#1E3A6D;">
                        <h5 class="mb-0"><i class="fas fa-list"></i> My Leave Requests</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm table-hover mb-0">
                                <thead><tr><th>Dates</th><th>Subject</th><th>Teacher</th><th>HOD</th></tr></thead>
                                <tbody>
                                    <?php if ($my_leaves->num_rows > 0): while ($l = $my_leaves->fetch_assoc()): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($l['from_date'] . ' to ' . $l['to_date']); ?></td>
                                            <td><?php echo htmlspecialchars($l['subject_name'] ?? 'General'); ?></td>
                                            <td><?php echo statusBadge($l['teacher_status']); ?></td>
                                            <td><?php echo statusBadge($l['hod_status']); ?></td>
                                        </tr>
                                    <?php endwhile; else: ?>
                                        <tr><td colspan="4" class="text-muted text-center">No leave requests yet.</td></tr>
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
