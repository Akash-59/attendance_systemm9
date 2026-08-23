<?php
// hod/dashboard.php - HOD Dashboard
require_once '../config.php';
$department_id = requireHOD();
$db = getDB();

$dept = $db->query("SELECT department_name FROM departments WHERE department_id = " . intval($department_id))->fetch_assoc();
$department_name = $dept['department_name'] ?? 'Your Department';

// Quick counts
$teacher_count = $db->query("SELECT COUNT(*) c FROM teachers WHERE department_id = " . intval($department_id))->fetch_assoc()['c'];
$subject_count = $db->query("SELECT COUNT(*) c FROM subjects WHERE department_id = " . intval($department_id))->fetch_assoc()['c'];
$student_count = $db->query("SELECT COUNT(*) c FROM students WHERE department_id = " . intval($department_id) . " AND is_approved = 1")->fetch_assoc()['c'];
$timetable_count = $db->query("SELECT COUNT(*) c FROM timetable WHERE department_id = " . intval($department_id))->fetch_assoc()['c'];

// Batch & semester wise breakdown of students in this department
$breakdown_q = "SELECT b.batch_year, sem.semester_name, sec.section_name, COUNT(s.student_id) as total
                FROM students s
                LEFT JOIN batches b ON s.batch_id = b.batch_id
                LEFT JOIN semesters sem ON s.semester_id = sem.semester_id
                LEFT JOIN sections sec ON s.section_id = sec.section_id
                WHERE s.department_id = ? AND s.is_approved = 1
                GROUP BY b.batch_year, sem.semester_name, sec.section_name
                ORDER BY b.batch_year DESC, sem.semester_name+0 ASC, sec.section_name ASC";
$stmt = $db->prepare($breakdown_q);
$stmt->bind_param("i", $department_id);
$stmt->execute();
$breakdown = $stmt->get_result();

// Teachers in this department (for a quick glance)
$teachers = $db->query("SELECT full_name, email, phone FROM teachers WHERE department_id = " . intval($department_id) . " ORDER BY full_name");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HOD Dashboard - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .hod-stat { border-radius: 14px; padding: 20px; color: #fff; height: 100%; }
        .hod-stat i { font-size: 26px; opacity: .85; }
        .hod-stat .num { font-size: 1.7rem; font-weight: 700; }
        .hod-stat .lbl { font-size: .82rem; opacity: .9; }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:#5B3A8E;">
        <div class="container">
            <a class="navbar-brand" href="dashboard.php"><i class="fas fa-user-tie"></i> HOD Panel &mdash; <?php echo htmlspecialchars($department_name); ?></a>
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
                <div class="hod-stat" style="background:linear-gradient(135deg,#5B3A8E,#7C5CBF);">
                    <i class="fas fa-chalkboard-teacher"></i>
                    <div class="num"><?php echo $teacher_count; ?></div>
                    <div class="lbl">Teachers</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="hod-stat" style="background:linear-gradient(135deg,#0f766e,#14b8a6);">
                    <i class="fas fa-book"></i>
                    <div class="num"><?php echo $subject_count; ?></div>
                    <div class="lbl">Subjects</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="hod-stat" style="background:linear-gradient(135deg,#1E3A6D,#2E4E8C);">
                    <i class="fas fa-user-graduate"></i>
                    <div class="num"><?php echo $student_count; ?></div>
                    <div class="lbl">Approved Students</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="hod-stat" style="background:linear-gradient(135deg,#B1802F,#D9A94B);">
                    <i class="fas fa-calendar-week"></i>
                    <div class="num"><?php echo $timetable_count; ?></div>
                    <div class="lbl">Timetable Slots</div>
                </div>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <a href="manage_teachers.php" class="btn btn-lg w-100 text-white" style="background:#5B3A8E;">
                    <i class="fas fa-user-plus"></i><br>Manage Teachers
                </a>
            </div>
            <div class="col-md-3">
                <a href="manage_subjects.php" class="btn btn-lg w-100 text-white" style="background:#0f766e;">
                    <i class="fas fa-book-open"></i><br>Manage Subjects
                </a>
            </div>
            <div class="col-md-3">
                <a href="timetable.php" class="btn btn-lg w-100 text-white" style="background:#1E3A6D;">
                    <i class="fas fa-calendar-alt"></i><br>Build Timetable
                </a>
            </div>
            <div class="col-md-3">
                <a href="attendance_report.php" class="btn btn-lg w-100 text-white" style="background:#B1802F;">
                    <i class="fas fa-chart-bar"></i><br>Attendance Report
                </a>
            </div>
            <div class="col-md-3">
                <a href="department_attendance.php" class="btn btn-lg w-100 text-white" style="background:#8C2B2B;">
                    <i class="fas fa-chart-pie"></i><br>Department Attendance Overview
                </a>
            </div>
            <div class="col-md-3">
                <a href="leave_requests.php" class="btn btn-lg w-100 text-white" style="background:#0f766e;">
                    <i class="fas fa-file-signature"></i><br>Leave Oversight
                </a>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-lg-7">
                <div class="card">
                    <div class="card-header text-white" style="background:#5B3A8E;">
                        <i class="fas fa-layer-group"></i> Batch &amp; Semester wise Students
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm table-striped">
                                <thead>
                                    <tr><th>Batch</th><th>Semester</th><th>Section</th><th>Students</th></tr>
                                </thead>
                                <tbody>
                                    <?php if ($breakdown->num_rows > 0): while ($row = $breakdown->fetch_assoc()): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($row['batch_year'] ?? 'N/A'); ?></td>
                                            <td>Semester <?php echo htmlspecialchars($row['semester_name'] ?? 'N/A'); ?></td>
                                            <td><?php echo htmlspecialchars($row['section_name'] ?? 'N/A'); ?></td>
                                            <td><span class="badge bg-primary"><?php echo $row['total']; ?></span></td>
                                        </tr>
                                    <?php endwhile; else: ?>
                                        <tr><td colspan="4" class="text-center text-muted">No approved students yet in this department.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="card">
                    <div class="card-header text-white" style="background:#0f766e;">
                        <i class="fas fa-chalkboard-teacher"></i> Department Teachers
                    </div>
                    <div class="card-body" style="max-height:360px; overflow-y:auto;">
                        <table class="table table-sm">
                            <tbody>
                                <?php if ($teachers->num_rows > 0): while ($t = $teachers->fetch_assoc()): ?>
                                    <tr>
                                        <td>
                                            <div class="fw-semibold"><?php echo htmlspecialchars($t['full_name']); ?></div>
                                            <div class="text-muted small"><?php echo htmlspecialchars($t['email']); ?></div>
                                        </td>
                                    </tr>
                                <?php endwhile; else: ?>
                                    <tr><td class="text-muted text-center">No teachers yet - add one from Manage Teachers.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
