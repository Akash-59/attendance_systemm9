<?php
// registrar/dashboard.php - Registrar Dashboard
// University-wide like VC, but focused on academic records and approvals
// rather than performance analytics: programs, batches, leave requests,
// pending student approvals.
require_once '../config.php';
requireRegistrar();
$db = getDB();

$program_count = $db->query("SELECT COUNT(*) c FROM programs WHERE is_active = 1")->fetch_assoc()['c'];
$pending_students = $db->query("SELECT COUNT(*) c FROM students WHERE is_approved = 0")->fetch_assoc()['c'];
$pending_leaves = $db->query("SELECT COUNT(*) c FROM leave_requests WHERE dean_status = 'Pending' AND hod_status = 'Approved'")->fetch_assoc()['c'];
$total_students = $db->query("SELECT COUNT(*) c FROM students WHERE is_approved = 1")->fetch_assoc()['c'];

$programs = $db->query("SELECT p.*, d.department_name
    FROM programs p
    JOIN departments d ON d.department_id = p.department_id
    ORDER BY d.department_name, p.program_name");

$recent_leaves = $db->query("SELECT l.*, s.full_name as student_name, s.roll_number
    FROM leave_requests l
    JOIN students s ON s.student_id = l.student_id
    ORDER BY l.created_at DESC LIMIT 10");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrar Dashboard - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .reg-stat { border-radius: 14px; padding: 20px; color: #fff; height: 100%; }
        .reg-stat i { font-size: 26px; opacity: .85; }
        .reg-stat .num { font-size: 1.7rem; font-weight: 700; }
        .reg-stat .lbl { font-size: .82rem; opacity: .9; }
        .report-card { border:1px solid #E2E5EE; border-radius:10px; }
        .report-card .card-header { background:#123C6D; color:#fff; border-radius:10px 10px 0 0; }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:#123C6D;">
        <div class="container">
            <a class="navbar-brand" href="dashboard.php"><i class="fas fa-folder-open"></i> Registrar Panel</a>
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
                <div class="reg-stat" style="background:linear-gradient(135deg,#123C6D,#2E4E8C);">
                    <i class="fas fa-graduation-cap"></i>
                    <div class="num"><?php echo $program_count; ?></div>
                    <div class="lbl">Active Programs</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="reg-stat" style="background:linear-gradient(135deg,#1E7A5B,#2EAE84);">
                    <i class="fas fa-user-check"></i>
                    <div class="num"><?php echo $total_students; ?></div>
                    <div class="lbl">Approved Students</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="reg-stat" style="background:linear-gradient(135deg,#B4720B,#E0A937);">
                    <i class="fas fa-user-clock"></i>
                    <div class="num"><?php echo $pending_students; ?></div>
                    <div class="lbl">Students Awaiting Approval</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="reg-stat" style="background:linear-gradient(135deg,#8C2B2B,#C4573F);">
                    <i class="fas fa-file-signature"></i>
                    <div class="num"><?php echo $pending_leaves; ?></div>
                    <div class="lbl">Leave Requests Pending Dean</div>
                </div>
            </div>
        </div>

        <div class="card report-card mb-4">
            <div class="card-header"><i class="fas fa-graduation-cap"></i> Programs</div>
            <div class="card-body">
                <div class="table-responsive" style="max-height:360px; overflow-y:auto;">
                    <table class="table table-sm table-hover mb-0">
                        <thead><tr><th>Program</th><th>Code</th><th>Department</th><th>Degree Level</th><th>Duration</th></tr></thead>
                        <tbody>
                            <?php if ($programs->num_rows > 0): while ($row = $programs->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($row['program_name']); ?></td>
                                    <td><?php echo htmlspecialchars($row['program_code']); ?></td>
                                    <td><?php echo htmlspecialchars($row['department_name']); ?></td>
                                    <td><?php echo htmlspecialchars($row['degree_level']); ?></td>
                                    <td><?php echo (int) $row['duration_years']; ?> yrs</td>
                                </tr>
                            <?php endwhile; else: ?>
                                <tr><td colspan="5" class="text-muted">No programs added yet. Ask Admin to add one from Manage Academics.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card report-card">
            <div class="card-header"><i class="fas fa-file-signature"></i> Recent Leave Requests</div>
            <div class="card-body">
                <div class="table-responsive" style="max-height:360px; overflow-y:auto;">
                    <table class="table table-sm table-hover mb-0">
                        <thead><tr><th>Student</th><th>Dates</th><th>Teacher</th><th>HOD</th><th>Dean</th></tr></thead>
                        <tbody>
                            <?php if ($recent_leaves->num_rows > 0): while ($row = $recent_leaves->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($row['student_name'] . ' (' . $row['roll_number'] . ')'); ?></td>
                                    <td><?php echo htmlspecialchars($row['from_date'] . ' to ' . $row['to_date']); ?></td>
                                    <td><span class="badge bg-secondary"><?php echo htmlspecialchars($row['teacher_status']); ?></span></td>
                                    <td><span class="badge bg-secondary"><?php echo htmlspecialchars($row['hod_status']); ?></span></td>
                                    <td><span class="badge bg-secondary"><?php echo htmlspecialchars($row['dean_status']); ?></span></td>
                                </tr>
                            <?php endwhile; else: ?>
                                <tr><td colspan="5" class="text-muted">No leave requests yet.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
