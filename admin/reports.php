<?php
// admin/reports.php - University-wide attendance reports
// Breakdown by faculty, department, and subject. Read-only.
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    redirect('../index.php');
}

$db = getDB();

// ============================================
// Overall university-wide numbers
// ============================================
$overall = $db->query("SELECT
        COUNT(DISTINCT sess.session_id) as total_sessions,
        COUNT(a.attendance_id) as total_marks,
        SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as present_marks
    FROM attendance_sessions sess
    LEFT JOIN attendance a ON sess.session_id = a.session_id
")->fetch_assoc();
$overall_percent = $overall['total_marks'] > 0
    ? round(($overall['present_marks'] / $overall['total_marks']) * 100, 1)
    : 0;

// ============================================
// By Faculty
// ============================================
$by_faculty = $db->query("SELECT
        f.faculty_name,
        COUNT(DISTINCT sess.session_id) as sessions_count,
        COUNT(a.attendance_id) as total_marks,
        SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as present_marks
    FROM attendance_sessions sess
    JOIN subjects sub ON sess.subject_id = sub.subject_id
    JOIN departments d ON sub.department_id = d.department_id
    LEFT JOIN faculties f ON d.faculty_id = f.faculty_id
    LEFT JOIN attendance a ON sess.session_id = a.session_id
    GROUP BY f.faculty_id
    ORDER BY f.faculty_name
");

// ============================================
// By Department
// ============================================
$by_department = $db->query("SELECT
        d.department_name,
        COUNT(DISTINCT sess.session_id) as sessions_count,
        COUNT(a.attendance_id) as total_marks,
        SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as present_marks
    FROM attendance_sessions sess
    JOIN subjects sub ON sess.subject_id = sub.subject_id
    JOIN departments d ON sub.department_id = d.department_id
    LEFT JOIN attendance a ON sess.session_id = a.session_id
    GROUP BY d.department_id
    ORDER BY d.department_name
");

// ============================================
// By Subject (optionally filtered by department via dropdown)
// ============================================
$filter_department_id = intval($_GET['department_id'] ?? 0);

$subject_query = "SELECT
        sub.subject_name, sub.subject_code, d.department_name,
        COUNT(DISTINCT sess.session_id) as sessions_count,
        COUNT(a.attendance_id) as total_marks,
        SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as present_marks
    FROM attendance_sessions sess
    JOIN subjects sub ON sess.subject_id = sub.subject_id
    JOIN departments d ON sub.department_id = d.department_id
    LEFT JOIN attendance a ON sess.session_id = a.session_id";
if ($filter_department_id) {
    $subject_query .= " WHERE d.department_id = " . $filter_department_id;
}
$subject_query .= " GROUP BY sub.subject_id ORDER BY d.department_name, sub.subject_name";
$by_subject = $db->query($subject_query);

$departments_list = $db->query("SELECT department_id, department_name FROM departments ORDER BY department_name");

function pct($present, $total) {
    return $total > 0 ? round(($present / $total) * 100, 1) : 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance Reports - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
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
            <a class="navbar-brand" href="#"><?php echo APP_NAME; ?></a>
            <div class="navbar-nav ms-auto">
                <a href="dashboard.php" class="btn btn-light btn-sm">Back to Dashboard</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4 mb-5">
        <h3 class="mb-3"><i class="fas fa-chart-bar"></i> University-wide Attendance Reports</h3>

        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="report-card card text-center p-3">
                    <div class="text-muted small">TOTAL SESSIONS</div>
                    <div class="fs-3 fw-bold"><?php echo $overall['total_sessions']; ?></div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="report-card card text-center p-3">
                    <div class="text-muted small">TOTAL ATTENDANCE MARKS</div>
                    <div class="fs-3 fw-bold"><?php echo $overall['total_marks']; ?></div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="report-card card text-center p-3">
                    <div class="text-muted small">OVERALL ATTENDANCE %</div>
                    <div class="fs-3 fw-bold text-success"><?php echo $overall_percent; ?>%</div>
                </div>
            </div>
        </div>

        <div class="card report-card mb-4">
            <div class="card-header"><i class="fas fa-university"></i> Attendance % by Faculty</div>
            <div class="card-body">
                <table class="table table-sm table-hover mb-0">
                    <thead><tr><th>Faculty</th><th>Sessions</th><th>Attendance %</th></tr></thead>
                    <tbody>
                        <?php if ($by_faculty->num_rows > 0): while ($row = $by_faculty->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($row['faculty_name'] ?? 'Unassigned'); ?></td>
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
                <small class="text-muted">"Unassigned" means that department hasn't been linked to a faculty yet - do that in Manage Academics.</small>
            </div>
        </div>

        <div class="card report-card mb-4">
            <div class="card-header"><i class="fas fa-building"></i> Attendance % by Department</div>
            <div class="card-body">
                <table class="table table-sm table-hover mb-0">
                    <thead><tr><th>Department</th><th>Sessions</th><th>Attendance %</th></tr></thead>
                    <tbody>
                        <?php if ($by_department->num_rows > 0): while ($row = $by_department->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($row['department_name']); ?></td>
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

        <div class="card report-card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="fas fa-book"></i> Attendance % by Subject</span>
            </div>
            <div class="card-body">
                <form method="GET" class="mb-3">
                    <select name="department_id" class="form-select form-select-sm d-inline-block" style="max-width:260px;" onchange="this.form.submit()">
                        <option value="0">All Departments</option>
                        <?php while ($d = $departments_list->fetch_assoc()): ?>
                            <option value="<?php echo $d['department_id']; ?>" <?php echo $filter_department_id == $d['department_id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($d['department_name']); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </form>
                <table class="table table-sm table-hover mb-0">
                    <thead><tr><th>Subject</th><th>Department</th><th>Sessions</th><th>Attendance %</th></tr></thead>
                    <tbody>
                        <?php if ($by_subject->num_rows > 0): while ($row = $by_subject->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($row['subject_name'] . ' (' . $row['subject_code'] . ')'); ?></td>
                                <td><?php echo htmlspecialchars($row['department_name']); ?></td>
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
                            <tr><td colspan="4" class="text-muted">No data yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>
