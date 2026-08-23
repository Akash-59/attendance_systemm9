<?php
// viewer/dashboard.php - read-only attendance view, scoped by role
// VC sees the whole university, Dean sees their faculty, HOD sees their department.
require_once '../config.php';

if (isset($_SESSION['viewer_id']) && ($_SESSION['user_type'] ?? '') === 'hod') {
    redirect('../hod/dashboard.php');
}
if (isset($_SESSION['viewer_id']) && ($_SESSION['user_type'] ?? '') === 'dean') {
    redirect('../dean/dashboard.php');
}
if (isset($_SESSION['viewer_id']) && ($_SESSION['user_type'] ?? '') === 'vc') {
    redirect('../vc/dashboard.php');
}
if (isset($_SESSION['viewer_id']) && ($_SESSION['user_type'] ?? '') === 'registrar') {
    redirect('../registrar/dashboard.php');
}
if (!isset($_SESSION['viewer_id']) || $_SESSION['user_type'] !== 'viewer') {
    redirect('login.php');
}

$db = getDB();
$role = $_SESSION['viewer_role'];
$faculty_id = $_SESSION['viewer_faculty_id'];
$department_id = $_SESSION['viewer_department_id'];

// Build the WHERE scope based on role
$scope_label = 'Whole University';
$where = '1=1';

if ($role === 'Dean' && $faculty_id) {
    $where = "d.faculty_id = " . intval($faculty_id);
    $f = $db->query("SELECT faculty_name FROM faculties WHERE faculty_id = " . intval($faculty_id))->fetch_assoc();
    $scope_label = htmlspecialchars($f['faculty_name'] ?? 'Your Faculty');
} elseif ($role === 'HOD' && $department_id) {
    $where = "d.department_id = " . intval($department_id);
    $dpt = $db->query("SELECT department_name FROM departments WHERE department_id = " . intval($department_id))->fetch_assoc();
    $scope_label = htmlspecialchars($dpt['department_name'] ?? 'Your Department');
}

// Overall numbers within scope
$overall = $db->query("SELECT
        COUNT(DISTINCT sess.session_id) as total_sessions,
        COUNT(a.attendance_id) as total_marks,
        SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as present_marks
    FROM attendance_sessions sess
    JOIN subjects sub ON sess.subject_id = sub.subject_id
    JOIN departments d ON sub.department_id = d.department_id
    LEFT JOIN attendance a ON sess.session_id = a.session_id
    WHERE $where
")->fetch_assoc();

function pct($present, $total) {
    return $total > 0 ? round(($present / $total) * 100, 1) : 0;
}
$overall_percent = pct($overall['present_marks'], $overall['total_marks']);

// Department breakdown within scope (VC and Dean see multiple departments; HOD sees just their own)
$by_department = $db->query("SELECT
        d.department_name,
        COUNT(DISTINCT sess.session_id) as sessions_count,
        COUNT(a.attendance_id) as total_marks,
        SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as present_marks
    FROM attendance_sessions sess
    JOIN subjects sub ON sess.subject_id = sub.subject_id
    JOIN departments d ON sub.department_id = d.department_id
    LEFT JOIN attendance a ON sess.session_id = a.session_id
    WHERE $where
    GROUP BY d.department_id
    ORDER BY d.department_name
");

// Subject breakdown within scope
$by_subject = $db->query("SELECT
        sub.subject_name, sub.subject_code, d.department_name,
        COUNT(DISTINCT sess.session_id) as sessions_count,
        COUNT(a.attendance_id) as total_marks,
        SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as present_marks
    FROM attendance_sessions sess
    JOIN subjects sub ON sess.subject_id = sub.subject_id
    JOIN departments d ON sub.department_id = d.department_id
    LEFT JOIN attendance a ON sess.session_id = a.session_id
    WHERE $where
    GROUP BY sub.subject_id
    ORDER BY d.department_name, sub.subject_name
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Viewer Dashboard - <?php echo APP_NAME; ?></title>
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
            <a class="navbar-brand" href="#"><?php echo APP_NAME; ?> &mdash; <?php echo htmlspecialchars($role); ?> View</a>
            <div class="navbar-nav ms-auto">
                <span class="navbar-text text-white me-3">Welcome, <?php echo htmlspecialchars($_SESSION['viewer_name']); ?></span>
                <a href="logout.php" class="btn btn-outline-light btn-sm">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4 mb-5">
        <h3 class="mb-1"><i class="fas fa-chart-bar"></i> Attendance Overview</h3>
        <p class="text-muted">Scope: <strong><?php echo $scope_label; ?></strong> &mdash; view-only, no edits possible from this account.</p>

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

        <?php if ($role !== 'HOD'): ?>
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
        <?php endif; ?>

        <div class="card report-card">
            <div class="card-header"><i class="fas fa-book"></i> Attendance % by Subject</div>
            <div class="card-body">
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
