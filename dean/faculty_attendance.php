<?php
// dean/faculty_attendance.php - Faculty-wide attendance overview.
// Shows attendance % for every department inside the Dean's faculty, and
// lets the Dean drill into one department to see its subject breakdown -
// without needing separate HOD credentials.
require_once '../config.php';
$faculty_id = requireDean();
$db = getDB();

$fac = $db->query("SELECT faculty_name FROM faculties WHERE faculty_id = " . intval($faculty_id))->fetch_assoc();
$faculty_name = $fac['faculty_name'] ?? 'Your Faculty';

function pct($present, $total) {
    return $total > 0 ? round(($present / $total) * 100, 1) : 0;
}

// Overall faculty attendance %
$overall = $db->query("SELECT
        COUNT(a.attendance_id) as total_marks,
        SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as present_marks
    FROM attendance_sessions sess
    JOIN subjects sub ON sess.subject_id = sub.subject_id
    JOIN departments d ON sub.department_id = d.department_id
    LEFT JOIN attendance a ON a.session_id = sess.session_id
    WHERE d.faculty_id = " . intval($faculty_id))->fetch_assoc();
$overall_percent = pct($overall['present_marks'], $overall['total_marks']);

// By department (faculty-wide breakdown)
$by_department = $db->query("SELECT
        d.department_id, d.department_name,
        COUNT(DISTINCT sess.session_id) as sessions_count,
        COUNT(a.attendance_id) as total_marks,
        SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as present_marks
    FROM departments d
    LEFT JOIN subjects sub ON sub.department_id = d.department_id
    LEFT JOIN attendance_sessions sess ON sess.subject_id = sub.subject_id
    LEFT JOIN attendance a ON a.session_id = sess.session_id
    WHERE d.faculty_id = " . intval($faculty_id) . "
    GROUP BY d.department_id
    ORDER BY d.department_name");

// Optional drill-down into one department's subjects
$view_department_id = isset($_GET['department_id']) ? intval($_GET['department_id']) : 0;
$drill_department_name = '';
$drill_subjects = null;
if ($view_department_id) {
    $dchk = $db->query("SELECT department_name FROM departments WHERE department_id = " . $view_department_id . " AND faculty_id = " . intval($faculty_id))->fetch_assoc();
    if ($dchk) {
        $drill_department_name = $dchk['department_name'];
        $stmt = $db->prepare("SELECT sub.subject_name, sub.subject_code,
                COUNT(DISTINCT sess.session_id) as sessions_count,
                COUNT(a.attendance_id) as total_marks,
                SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as present_marks
            FROM subjects sub
            LEFT JOIN attendance_sessions sess ON sess.subject_id = sub.subject_id
            LEFT JOIN attendance a ON a.session_id = sess.session_id
            WHERE sub.department_id = ?
            GROUP BY sub.subject_id
            ORDER BY sub.subject_name");
        $stmt->bind_param("i", $view_department_id);
        $stmt->execute();
        $drill_subjects = $stmt->get_result();
    }
}

// Low-attendance students across the whole faculty
$low_attendance = $db->query("SELECT
        s.student_id, s.full_name, s.roll_number, d.department_name,
        COUNT(a.attendance_id) as total_marks,
        SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as present_marks
    FROM students s
    JOIN departments d ON s.department_id = d.department_id
    JOIN attendance a ON a.student_id = s.student_id
    JOIN attendance_sessions sess ON a.session_id = sess.session_id
    WHERE d.faculty_id = " . intval($faculty_id) . " AND s.is_approved = 1
    GROUP BY s.student_id
    HAVING (SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) / COUNT(a.attendance_id)) * 100 < 75
    ORDER BY (SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) / COUNT(a.attendance_id)) ASC
    LIMIT 25");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Faculty Attendance - Dean</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/table.css" rel="stylesheet">
    <style>
        body { background:#F4F6FA; }
        .progress { height: 8px; }
        .report-card { border:1px solid #E2E5EE; border-radius:10px; }
        .report-card .card-header { background:#123C6D; color:#fff; border-radius:10px 10px 0 0; }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:#123C6D;">
        <div class="container">
            <a class="navbar-brand" href="dashboard.php"><i class="fas fa-user-graduate"></i> Dean Panel &mdash; <?php echo htmlspecialchars($faculty_name); ?></a>
            <div class="navbar-nav ms-auto">
                <a href="dashboard.php" class="btn btn-light btn-sm me-2">Back to Dashboard</a>
                <a href="logout.php" class="btn btn-outline-light btn-sm">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4 mb-5">
        <h3 class="mb-1"><i class="fas fa-chart-bar"></i> Faculty Attendance Overview</h3>
        <p class="text-muted">Faculty-wide view for <strong><?php echo htmlspecialchars($faculty_name); ?></strong>, broken down by department.</p>

        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="report-card card text-center p-3">
                    <div class="text-muted small">TOTAL ATTENDANCE MARKS</div>
                    <div class="fs-3 fw-bold"><?php echo (int) $overall['total_marks']; ?></div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="report-card card text-center p-3">
                    <div class="text-muted small">FACULTY ATTENDANCE %</div>
                    <div class="fs-3 fw-bold text-success"><?php echo $overall_percent; ?>%</div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="report-card card text-center p-3">
                    <div class="text-muted small">STUDENTS BELOW 75%</div>
                    <div class="fs-3 fw-bold text-danger"><?php echo $low_attendance->num_rows; ?></div>
                </div>
            </div>
        </div>

        <div class="card report-card mb-4">
            <div class="card-header"><i class="fas fa-building"></i> Attendance % by Department</div>
            <div class="card-body">
                <table class="table table-sm table-hover mb-0">
                    <thead><tr><th>Department</th><th>Sessions</th><th>Attendance %</th><th></th></tr></thead>
                    <tbody>
                        <?php if ($by_department->num_rows > 0): while ($row = $by_department->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($row['department_name']); ?></td>
                                <td><?php echo (int) $row['sessions_count']; ?></td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="progress flex-grow-1" style="max-width:150px;">
                                            <div class="progress-bar bg-success" style="width:<?php echo pct($row['present_marks'], $row['total_marks']); ?>%"></div>
                                        </div>
                                        <span><?php echo pct($row['present_marks'], $row['total_marks']); ?>%</span>
                                    </div>
                                </td>
                                <td>
                                    <a href="?department_id=<?php echo $row['department_id']; ?>" class="btn btn-sm btn-outline-primary">
                                        View Subjects
                                    </a>
                                </td>
                            </tr>
                        <?php endwhile; else: ?>
                            <tr><td colspan="4" class="text-muted">No departments assigned to your faculty yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if ($view_department_id && $drill_department_name): ?>
        <div class="card report-card mb-4">
            <div class="card-header"><i class="fas fa-book"></i> <?php echo htmlspecialchars($drill_department_name); ?> &mdash; By Subject</div>
            <div class="card-body">
                <table class="table table-sm table-hover mb-0">
                    <thead><tr><th>Subject</th><th>Sessions</th><th>Attendance %</th></tr></thead>
                    <tbody>
                        <?php if ($drill_subjects && $drill_subjects->num_rows > 0): while ($row = $drill_subjects->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($row['subject_name'] . ' (' . $row['subject_code'] . ')'); ?></td>
                                <td><?php echo (int) $row['sessions_count']; ?></td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="progress flex-grow-1" style="max-width:150px;">
                                            <div class="progress-bar bg-success" style="width:<?php echo pct($row['present_marks'], $row['total_marks']); ?>%"></div>
                                        </div>
                                        <span><?php echo pct($row['present_marks'], $row['total_marks']); ?>%</span>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; else: ?>
                            <tr><td colspan="3" class="text-muted">No subjects found for this department.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php elseif ($view_department_id): ?>
            <div class="alert alert-warning">That department is not part of your faculty.</div>
        <?php endif; ?>

        <div class="card report-card">
            <div class="card-header bg-danger"><i class="fas fa-triangle-exclamation"></i> Students Below 75% Attendance (Faculty-wide)</div>
            <div class="card-body">
                <table class="table table-sm table-hover mb-0">
                    <thead><tr><th>Roll #</th><th>Student</th><th>Department</th><th>Attendance %</th></tr></thead>
                    <tbody>
                        <?php if ($low_attendance->num_rows > 0): while ($row = $low_attendance->fetch_assoc()):
                            $p = pct($row['present_marks'], $row['total_marks']);
                        ?>
                            <tr>
                                <td><?php echo htmlspecialchars($row['roll_number']); ?></td>
                                <td><?php echo htmlspecialchars($row['full_name']); ?></td>
                                <td><?php echo htmlspecialchars($row['department_name']); ?></td>
                                <td><span class="badge bg-danger"><?php echo $p; ?>%</span></td>
                            </tr>
                        <?php endwhile; else: ?>
                            <tr><td colspan="4" class="text-muted">No students below 75% right now.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>
