<?php
// teacher/reports.php - Attendance Reports
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'teacher') {
    redirect('../index.php');
}

$teacher_id = $_SESSION['teacher_id'];
$db = getDB();

$session_id = intval($_GET['session_id'] ?? 0);
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';

// If session_id is provided, show specific session report
if ($session_id > 0) {
    $query = "SELECT sess.*, s.subject_name, t.full_name as teacher_name,
              COUNT(a.attendance_id) as total_present
              FROM attendance_sessions sess
              JOIN subjects s ON sess.subject_id = s.subject_id
              JOIN teachers t ON sess.teacher_id = t.teacher_id
              LEFT JOIN attendance a ON sess.session_id = a.session_id AND a.status = 'Present'
              WHERE sess.session_id = ? AND sess.teacher_id = ?
              GROUP BY sess.session_id";
    $stmt = $db->prepare($query);
    $stmt->bind_param("ii", $session_id, $teacher_id);
    $stmt->execute();
    $session = $stmt->get_result()->fetch_assoc();
    
    if (!$session) {
        redirect('dashboard.php');
    }
    
    // Get attendance details for this session
    $attendance_query = "SELECT a.*, s.full_name as student_name, s.roll_number
                         FROM attendance a
                         JOIN students s ON a.student_id = s.student_id
                         WHERE a.session_id = ?
                         ORDER BY s.roll_number";
    $attendance_stmt = $db->prepare($attendance_query);
    $attendance_stmt->bind_param("i", $session_id);
    $attendance_stmt->execute();
    $attendance_list = $attendance_stmt->get_result();
    
    // Get total students
    $total_query = "SELECT COUNT(*) as total 
                    FROM students 
                    WHERE semester_id = ? AND batch_id = ? AND section_id = ?";
    $total_stmt = $db->prepare($total_query);
    $total_stmt->bind_param("iii", $session['semester_id'], $session['batch_id'], $session['section_id']);
    $total_stmt->execute();
    $total_students = $total_stmt->get_result()->fetch_assoc()['total'] ?? 0;
    
    $absent_count = $total_students - $attendance_list->num_rows;
} else {
    // Show summary report for date range
    $conditions = "sess.teacher_id = ?";
    $params = [$teacher_id];
    $types = "i";
    
    if ($date_from) {
        $conditions .= " AND sess.session_date >= ?";
        $params[] = $date_from;
        $types .= "s";
    }
    if ($date_to) {
        $conditions .= " AND sess.session_date <= ?";
        $params[] = $date_to;
        $types .= "s";
    }
    
    $query = "SELECT sess.*, s.subject_name,
              COUNT(a.attendance_id) as total_present,
              (SELECT COUNT(*) FROM students st 
               WHERE st.semester_id = sess.semester_id 
               AND st.batch_id = sess.batch_id 
               AND st.section_id = sess.section_id) as total_students
              FROM attendance_sessions sess
              JOIN subjects s ON sess.subject_id = s.subject_id
              LEFT JOIN attendance a ON sess.session_id = a.session_id AND a.status = 'Present'
              WHERE $conditions
              GROUP BY sess.session_id
              ORDER BY sess.session_date DESC, sess.start_time DESC";
    
    $stmt = $db->prepare($query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $sessions = $stmt->get_result();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/table.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-success">
        <div class="container">
            <a class="navbar-brand" href="#"><?php echo APP_NAME; ?></a>
            <div class="navbar-nav ms-auto">
                <a href="dashboard.php" class="btn btn-light btn-sm">Back to Dashboard</a>
            </div>
        </div>
    </nav>
    
    <div class="container mt-4">
        <?php if ($session_id > 0 && isset($session)): ?>
            <!-- Session Report -->
            <div class="card">
                <div class="card-header bg-success text-white">
                    <h4 class="mb-0"><i class="fas fa-file-alt"></i> Session Report</h4>
                </div>
                <div class="card-body">
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <p><strong>Subject:</strong> <?php echo htmlspecialchars($session['subject_name']); ?></p>
                            <p><strong>Teacher:</strong> <?php echo htmlspecialchars($session['teacher_name']); ?></p>
                            <p><strong>Date:</strong> <?php echo date('d/m/Y', strtotime($session['session_date'])); ?></p>
                        </div>
                        <div class="col-md-6">
                            <p><strong>Semester:</strong> <?php echo $session['semester_id']; ?></p>
                            <p><strong>Batch:</strong> <?php echo $session['batch_id']; ?></p>
                            <p><strong>Section:</strong> <?php echo $session['section_id']; ?></p>
                        </div>
                    </div>
                    
                    <div class="row mb-4">
                        <div class="col-md-4">
                            <div class="card bg-success text-white">
                                <div class="card-body text-center">
                                    <h5>Present</h5>
                                    <h3><?php echo $attendance_list->num_rows; ?></h3>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="card bg-danger text-white">
                                <div class="card-body text-center">
                                    <h5>Absent</h5>
                                    <h3><?php echo $absent_count; ?></h3>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="card bg-secondary text-white">
                                <div class="card-body text-center">
                                    <h5>Total</h5>
                                    <h3><?php echo $total_students; ?></h3>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <h5>Attendance List</h5>
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Roll</th>
                                    <th>Student</th>
                                    <th>Status</th>
                                    <th>Time</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($attendance_list->num_rows > 0): ?>
                                    <?php while ($attendance = $attendance_list->fetch_assoc()): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($attendance['roll_number']); ?></td>
                                            <td><?php echo htmlspecialchars($attendance['student_name']); ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo $attendance['status'] == 'Present' ? 'success' : ($attendance['status'] == 'Late' ? 'warning' : 'danger'); ?>">
                                                    <?php echo $attendance['status']; ?>
                                                </span>
                                            </td>
                                            <td><?php echo date('h:i A', strtotime($attendance['attendance_time'])); ?></td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="4" class="text-center">No attendance recorded</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <!-- Summary Report -->
            <div class="card">
                <div class="card-header bg-success text-white">
                    <h4 class="mb-0"><i class="fas fa-file-alt"></i> Summary Report</h4>
                </div>
                <div class="card-body">
                    <form method="GET" class="row g-3 mb-4">
                        <div class="col-md-4">
                            <label for="date_from" class="form-label">Date From</label>
                            <input type="date" class="form-control" id="date_from" name="date_from" value="<?php echo $date_from; ?>">
                        </div>
                        <div class="col-md-4">
                            <label for="date_to" class="form-label">Date To</label>
                            <input type="date" class="form-control" id="date_to" name="date_to" value="<?php echo $date_to; ?>">
                        </div>
                        <div class="col-md-4 d-flex align-items-end">
                            <button type="submit" class="btn btn-success w-100">
                                <i class="fas fa-filter"></i> Filter
                            </button>
                        </div>
                    </form>
                    
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Subject</th>
                                    <th>Semester</th>
                                    <th>Section</th>
                                    <th>Present</th>
                                    <th>Total</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (isset($sessions) && $sessions->num_rows > 0): ?>
                                    <?php while ($row = $sessions->fetch_assoc()): ?>
                                        <tr>
                                            <td><?php echo date('d/m/Y', strtotime($row['session_date'])); ?></td>
                                            <td><?php echo htmlspecialchars($row['subject_name']); ?></td>
                                            <td><?php echo $row['semester_id']; ?></td>
                                            <td><?php echo $row['section_id']; ?></td>
                                            <td><?php echo $row['total_present'] ?? 0; ?></td>
                                            <td><?php echo $row['total_students'] ?? 0; ?></td>
                                            <td>
                                                <a href="reports.php?session_id=<?php echo $row['session_id']; ?>" class="btn btn-sm btn-info">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="7" class="text-center">No sessions found</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<?php include '../includes/floating_chatbot.php'; ?>
</body>
</html>