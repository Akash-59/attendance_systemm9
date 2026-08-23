<?php
// vc/dashboard.php - VC Dashboard (university-wide, read + approval authority)
// Phase 1: hierarchy/foundation view. Rankings, live classes, AI predictions
// and monthly/year comparisons are built out in the analytics phase.
require_once '../config.php';
requireVC();
$db = getDB();

$faculty_count = $db->query("SELECT COUNT(*) c FROM faculties")->fetch_assoc()['c'];
$department_count = $db->query("SELECT COUNT(*) c FROM departments")->fetch_assoc()['c'];
$program_count = $db->query("SELECT COUNT(*) c FROM programs WHERE is_active = 1")->fetch_assoc()['c'];
$teacher_count = $db->query("SELECT COUNT(*) c FROM teachers")->fetch_assoc()['c'];
$student_count = $db->query("SELECT COUNT(*) c FROM students WHERE is_approved = 1")->fetch_assoc()['c'];

$overall = $db->query("SELECT
        COUNT(a.attendance_id) as total_marks,
        SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as present_marks
    FROM attendance a")->fetch_assoc();
$overall_percent = $overall['total_marks'] > 0
    ? round(($overall['present_marks'] / $overall['total_marks']) * 100, 1)
    : 0;

// Faculty ranking by attendance %
$faculty_ranking = $db->query("SELECT
        f.faculty_name,
        COUNT(a.attendance_id) as total_marks,
        SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as present_marks
    FROM faculties f
    LEFT JOIN departments d ON d.faculty_id = f.faculty_id
    LEFT JOIN subjects sub ON sub.department_id = d.department_id
    LEFT JOIN attendance_sessions sess ON sess.subject_id = sub.subject_id
    LEFT JOIN attendance a ON a.session_id = sess.session_id
    GROUP BY f.faculty_id
    ORDER BY (SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) / NULLIF(COUNT(a.attendance_id),0)) DESC");

// Reports waiting on VC review (forwarded by a Dean)
$pending_reports = $db->query("SELECT ra.*, v.full_name as dean_name
    FROM report_approvals ra
    LEFT JOIN viewer_accounts v ON v.viewer_id = ra.dean_reviewed_by
    WHERE ra.status = 'Approved'
    ORDER BY ra.dean_reviewed_at DESC LIMIT 10");

function pct($present, $total) {
    return $total > 0 ? round(($present / $total) * 100, 1) : 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>VC Dashboard - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .vc-stat { border-radius: 14px; padding: 20px; color: #fff; height: 100%; }
        .vc-stat i { font-size: 26px; opacity: .85; }
        .vc-stat .num { font-size: 1.7rem; font-weight: 700; }
        .vc-stat .lbl { font-size: .82rem; opacity: .9; }
        .report-card { border:1px solid #E2E5EE; border-radius:10px; }
        .report-card .card-header { background:#123C6D; color:#fff; border-radius:10px 10px 0 0; }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:#123C6D;">
        <div class="container">
            <a class="navbar-brand" href="dashboard.php"><i class="fas fa-university"></i> VC Panel &mdash; University-wide</a>
            <div class="navbar-nav ms-auto d-flex flex-row gap-2">
                <span class="navbar-text text-white-50 me-2 d-none d-md-inline">
                    <?php echo htmlspecialchars($_SESSION['viewer_name']); ?>
                </span>
                <a href="logout.php" class="btn btn-outline-light btn-sm">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4 mb-5">
        <div class="row g-3 mb-4">
            <div class="col-6 col-md-3">
                <div class="vc-stat" style="background:linear-gradient(135deg,#123C6D,#2E4E8C);">
                    <i class="fas fa-sitemap"></i>
                    <div class="num"><?php echo $faculty_count; ?></div>
                    <div class="lbl">Faculties</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="vc-stat" style="background:linear-gradient(135deg,#7A3E9D,#A25BC7);">
                    <i class="fas fa-building"></i>
                    <div class="num"><?php echo $department_count; ?></div>
                    <div class="lbl">Departments</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="vc-stat" style="background:linear-gradient(135deg,#1E7A5B,#2EAE84);">
                    <i class="fas fa-user-tie"></i>
                    <div class="num"><?php echo $teacher_count; ?></div>
                    <div class="lbl">Teachers</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="vc-stat" style="background:linear-gradient(135deg,#B4720B,#E0A937);">
                    <i class="fas fa-user-graduate"></i>
                    <div class="num"><?php echo $student_count; ?></div>
                    <div class="lbl">Students</div>
                </div>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="report-card card text-center p-3">
                    <div class="text-muted small">ACTIVE PROGRAMS</div>
                    <div class="fs-3 fw-bold"><?php echo $program_count; ?></div>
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
                    <div class="text-muted small">UNIVERSITY ATTENDANCE %</div>
                    <div class="fs-3 fw-bold text-success"><?php echo $overall_percent; ?>%</div>
                </div>
            </div>
        </div>

        <div class="card report-card mb-4">
            <div class="card-header"><i class="fas fa-ranking-star"></i> Faculty Ranking (by Attendance %)</div>
            <div class="card-body">
                <table class="table table-sm table-hover mb-0">
                    <thead><tr><th>#</th><th>Faculty</th><th>Attendance %</th></tr></thead>
                    <tbody>
                        <?php if ($faculty_ranking->num_rows > 0): $i = 1; while ($row = $faculty_ranking->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo $i++; ?></td>
                                <td><?php echo htmlspecialchars($row['faculty_name']); ?></td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="progress flex-grow-1" style="max-width:150px; height:8px;">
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
            <div class="card-header"><i class="fas fa-file-circle-check"></i> Reports Forwarded by Deans</div>
            <div class="card-body">
                <table class="table table-sm table-hover mb-0">
                    <thead><tr><th>Type</th><th>Scope</th><th>Period</th><th>Forwarded By</th><th>Status</th></tr></thead>
                    <tbody>
                        <?php if ($pending_reports->num_rows > 0): while ($row = $pending_reports->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($row['report_type']); ?></td>
                                <td><?php echo htmlspecialchars($row['scope_type']); ?></td>
                                <td><?php echo htmlspecialchars($row['period_start'] . ' to ' . $row['period_end']); ?></td>
                                <td><?php echo htmlspecialchars($row['dean_name'] ?? '-'); ?></td>
                                <td><span class="badge bg-info text-dark"><?php echo htmlspecialchars($row['status']); ?></span></td>
                            </tr>
                        <?php endwhile; else: ?>
                            <tr><td colspan="5" class="text-muted">No reports forwarded yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>
