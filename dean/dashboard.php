<?php
// dean/dashboard.php - Dean Dashboard
require_once '../config.php';
$faculty_id = requireDean();
$db = getDB();

$fac = $db->query("SELECT faculty_name FROM faculties WHERE faculty_id = " . intval($faculty_id))->fetch_assoc();
$faculty_name = $fac['faculty_name'] ?? 'Your Faculty';

$dept_count = $db->query("SELECT COUNT(*) c FROM departments WHERE faculty_id = " . intval($faculty_id))->fetch_assoc()['c'];
$hod_count = $db->query("SELECT COUNT(*) c FROM viewer_accounts v JOIN departments d ON v.department_id = d.department_id WHERE v.role='HOD' AND d.faculty_id = " . intval($faculty_id))->fetch_assoc()['c'];
$teacher_count = $db->query("SELECT COUNT(*) c FROM teachers t JOIN departments d ON t.department_id = d.department_id WHERE d.faculty_id = " . intval($faculty_id))->fetch_assoc()['c'];
$student_count = $db->query("SELECT COUNT(*) c FROM students s JOIN departments d ON s.department_id = d.department_id WHERE d.faculty_id = " . intval($faculty_id) . " AND s.is_approved=1")->fetch_assoc()['c'];

// Departments in this faculty and whether they have an HOD assigned
$depts = $db->query("SELECT d.department_id, d.department_name, v.full_name as hod_name, v.username as hod_username
                      FROM departments d
                      LEFT JOIN viewer_accounts v ON v.department_id = d.department_id AND v.role='HOD'
                      WHERE d.faculty_id = " . intval($faculty_id) . "
                      ORDER BY d.department_name");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dean Dashboard - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .dean-stat { border-radius: 14px; padding: 20px; color: #fff; height: 100%; }
        .dean-stat i { font-size: 26px; opacity: .85; }
        .dean-stat .num { font-size: 1.7rem; font-weight: 700; }
        .dean-stat .lbl { font-size: .82rem; opacity: .9; }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:#123C6D;">
        <div class="container">
            <a class="navbar-brand" href="dashboard.php"><i class="fas fa-user-graduate"></i> Dean Panel &mdash; <?php echo htmlspecialchars($faculty_name); ?></a>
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
                <div class="dean-stat" style="background:linear-gradient(135deg,#123C6D,#2E4E8C);">
                    <i class="fas fa-building"></i>
                    <div class="num"><?php echo $dept_count; ?></div>
                    <div class="lbl">Departments</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="dean-stat" style="background:linear-gradient(135deg,#5B3A8E,#7C5CBF);">
                    <i class="fas fa-user-tie"></i>
                    <div class="num"><?php echo $hod_count; ?></div>
                    <div class="lbl">HODs Assigned</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="dean-stat" style="background:linear-gradient(135deg,#0f766e,#14b8a6);">
                    <i class="fas fa-chalkboard-teacher"></i>
                    <div class="num"><?php echo $teacher_count; ?></div>
                    <div class="lbl">Teachers</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="dean-stat" style="background:linear-gradient(135deg,#B1802F,#D9A94B);">
                    <i class="fas fa-user-graduate"></i>
                    <div class="num"><?php echo $student_count; ?></div>
                    <div class="lbl">Approved Students</div>
                </div>
            </div>
        </div>

        <div class="mb-4">
            <a href="manage_hods.php" class="btn btn-lg text-white" style="background:#123C6D;">
                <i class="fas fa-user-plus"></i> Manage HOD Accounts
            </a>
            <a href="faculty_attendance.php" class="btn btn-lg text-white" style="background:#8C2B2B;">
                <i class="fas fa-chart-pie"></i> Faculty Attendance Overview
            </a>
        </div>

        <div class="card">
            <div class="card-header text-white" style="background:#123C6D;">
                <i class="fas fa-building"></i> Departments in <?php echo htmlspecialchars($faculty_name); ?>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-striped table-hover">
                        <thead><tr><th>Department</th><th>HOD</th><th>Username</th></tr></thead>
                        <tbody>
                            <?php if ($depts->num_rows > 0): while ($d = $depts->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($d['department_name']); ?></td>
                                    <td>
                                        <?php if ($d['hod_name']): ?>
                                            <?php echo htmlspecialchars($d['hod_name']); ?>
                                        <?php else: ?>
                                            <span class="badge bg-warning text-dark">No HOD assigned</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($d['hod_username'] ?? '-'); ?></td>
                                </tr>
                            <?php endwhile; else: ?>
                                <tr><td colspan="3" class="text-center text-muted">No departments assigned to your faculty yet. Ask Admin to set this up in Manage Academics.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
