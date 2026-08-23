<?php
// hod/department_attendance.php - Department-wide attendance overview.
// Unlike attendance_report.php (which drills into ONE subject at a time),
// this page shows the whole department's attendance at a glance: overall %,
// broken down by semester, by section, and by subject - so the HOD can spot
// weak spots without picking a subject first.
require_once '../config.php';
$department_id = requireHOD();
$db = getDB();

$dept = $db->query("SELECT department_name FROM departments WHERE department_id = " . intval($department_id))->fetch_assoc();
$department_name = $dept['department_name'] ?? 'Your Department';

function pct($present, $total) {
    return $total > 0 ? round(($present / $total) * 100, 1) : 0;
}

// Overall department attendance %
$overall = $db->query("SELECT
        COUNT(a.attendance_id) as total_marks,
        SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as present_marks
    FROM attendance_sessions sess
    JOIN subjects sub ON sess.subject_id = sub.subject_id
    LEFT JOIN attendance a ON a.session_id = sess.session_id
    WHERE sub.department_id = " . intval($department_id))->fetch_assoc();
$overall_percent = pct($overall['present_marks'], $overall['total_marks']);

// By semester
$by_semester = $db->query("SELECT
        sem.semester_name,
        COUNT(DISTINCT sess.session_id) as sessions_count,
        COUNT(a.attendance_id) as total_marks,
        SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as present_marks
    FROM attendance_sessions sess
    JOIN subjects sub ON sess.subject_id = sub.subject_id
    LEFT JOIN semesters sem ON sess.semester_id = sem.semester_id
    LEFT JOIN attendance a ON a.session_id = sess.session_id
    WHERE sub.department_id = " . intval($department_id) . "
    GROUP BY sem.semester_id
    ORDER BY sem.semester_name + 0");

// By section
$by_section = $db->query("SELECT
        sec.section_name,
        COUNT(DISTINCT sess.session_id) as sessions_count,
        COUNT(a.attendance_id) as total_marks,
        SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as present_marks
    FROM attendance_sessions sess
    JOIN subjects sub ON sess.subject_id = sub.subject_id
    LEFT JOIN sections sec ON sess.section_id = sec.section_id
    LEFT JOIN attendance a ON a.session_id = sess.session_id
    WHERE sub.department_id = " . intval($department_id) . "
    GROUP BY sec.section_id
    ORDER BY sec.section_name");

// By subject
$by_subject = $db->query("SELECT
        sub.subject_name, sub.subject_code,
        COUNT(DISTINCT sess.session_id) as sessions_count,
        COUNT(a.attendance_id) as total_marks,
        SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as present_marks
    FROM subjects sub
    LEFT JOIN attendance_sessions sess ON sess.subject_id = sub.subject_id
    LEFT JOIN attendance a ON a.session_id = sess.session_id
    WHERE sub.department_id = " . intval($department_id) . "
    GROUP BY sub.subject_id
    ORDER BY sub.subject_name");

// Students below 75% (the standard eligibility threshold) - quick low-attendance list
$low_attendance = $db->query("SELECT
        s.student_id, s.full_name, s.roll_number,
        COUNT(a.attendance_id) as total_marks,
        SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as present_marks
    FROM students s
    JOIN attendance a ON a.student_id = s.student_id
    JOIN attendance_sessions sess ON a.session_id = sess.session_id
    JOIN subjects sub ON sess.subject_id = sub.subject_id
    WHERE s.department_id = " . intval($department_id) . " AND s.is_approved = 1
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
    <title>Department Attendance - HOD</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/table.css" rel="stylesheet">
    <style>
        body { background:#F4F6FA; }
        .progress { height: 8px; }
        .report-card { border:1px solid #E2E5EE; border-radius:10px; }
        .report-card .card-header { background:#5B3A8E; color:#fff; border-radius:10px 10px 0 0; }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:#5B3A8E;">
        <div class="container">
            <a class="navbar-brand" href="dashboard.php"><i class="fas fa-user-tie"></i> HOD Panel &mdash; <?php echo htmlspecialchars($department_name); ?></a>
            <div class="navbar-nav ms-auto">
                <a href="dashboard.php" class="btn btn-light btn-sm me-2">Back to Dashboard</a>
                <a href="logout.php" class="btn btn-outline-light btn-sm">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4 mb-5">
        <h3 class="mb-1"><i class="fas fa-chart-bar"></i> Department Attendance Overview</h3>
        <p class="text-muted">Whole-department view for <strong><?php echo htmlspecialchars($department_name); ?></strong>. Need one subject in detail? Use <a href="attendance_report.php">Attendance Report</a>.</p>

        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="report-card card text-center p-3">
                    <div class="text-muted small">TOTAL ATTENDANCE MARKS</div>
                    <div class="fs-3 fw-bold"><?php echo (int) $overall['total_marks']; ?></div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="report-card card text-center p-3">
                    <div class="text-muted small">DEPARTMENT ATTENDANCE %</div>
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

        <div class="row g-4 mb-4">
            <div class="col-lg-6">
                <div class="card report-card h-100">
                    <div class="card-header"><i class="fas fa-layer-group"></i> By Semester</div>
                    <div class="card-body">
                        <table class="table table-sm table-hover mb-0">
                            <thead><tr><th>Semester</th><th>Sessions</th><th>Attendance %</th></tr></thead>
                            <tbody>
                                <?php if ($by_semester->num_rows > 0): while ($row = $by_semester->fetch_assoc()): ?>
                                    <tr>
                                        <td>Semester <?php echo htmlspecialchars($row['semester_name'] ?? 'N/A'); ?></td>
                                        <td><?php echo $row['sessions_count']; ?></td>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="progress flex-grow-1" style="max-width:120px;">
                                                    <div class="progress-bar bg-success" style="width:<?php echo pct($row['present_marks'], $row['total_marks']); ?>%"></div>
                                                </div>
                                                <span><?php echo pct($row['present_marks'], $row['total_marks']); ?>%</span>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; else: ?>
                                    <tr><td colspan="3" class="text-muted">No data yet.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="card report-card h-100">
                    <div class="card-header"><i class="fas fa-users"></i> By Section</div>
                    <div class="card-body">
                        <table class="table table-sm table-hover mb-0">
                            <thead><tr><th>Section</th><th>Sessions</th><th>Attendance %</th></tr></thead>
                            <tbody>
                                <?php if ($by_section->num_rows > 0): while ($row = $by_section->fetch_assoc()): ?>
                                    <tr>
                                        <td>Section <?php echo htmlspecialchars($row['section_name'] ?? 'N/A'); ?></td>
                                        <td><?php echo $row['sessions_count']; ?></td>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="progress flex-grow-1" style="max-width:120px;">
                                                    <div class="progress-bar bg-success" style="width:<?php echo pct($row['present_marks'], $row['total_marks']); ?>%"></div>
                                                </div>
                                                <span><?php echo pct($row['present_marks'], $row['total_marks']); ?>%</span>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; else: ?>
                                    <tr><td colspan="3" class="text-muted">No data yet.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="card report-card mb-4">
            <div class="card-header"><i class="fas fa-book"></i> By Subject</div>
            <div class="card-body">
                <div class="table-responsive" style="max-height:400px; overflow-y:auto;">
                    <table class="table table-sm table-hover mb-0">
                        <thead><tr><th>Subject</th><th>Sessions</th><th>Attendance %</th></tr></thead>
                        <tbody>
                            <?php if ($by_subject->num_rows > 0): while ($row = $by_subject->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($row['subject_name'] . ' (' . $row['subject_code'] . ')'); ?></td>
                                    <td><?php echo $row['sessions_count']; ?></td>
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
                                <tr><td colspan="3" class="text-muted">No data yet.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card report-card">
            <div class="card-header bg-danger"><i class="fas fa-triangle-exclamation"></i> Students Below 75% Attendance</div>
            <div class="card-body">
                <table class="table table-sm table-hover mb-0">
                    <thead><tr><th>Roll #</th><th>Student</th><th>Attendance %</th></tr></thead>
                    <tbody>
                        <?php if ($low_attendance->num_rows > 0): while ($row = $low_attendance->fetch_assoc()):
                            $p = pct($row['present_marks'], $row['total_marks']);
                        ?>
                            <tr>
                                <td><?php echo htmlspecialchars($row['roll_number']); ?></td>
                                <td><?php echo htmlspecialchars($row['full_name']); ?></td>
                                <td><span class="badge bg-danger"><?php echo $p; ?>%</span></td>
                            </tr>
                        <?php endwhile; else: ?>
                            <tr><td colspan="3" class="text-muted">No students below 75% right now.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>
