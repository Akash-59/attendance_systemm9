<?php
// admin/dashboard.php - Admin Dashboard with approval stats
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    redirect('../index.php');
}

$db = getDB();

// Get statistics
$stats = [
    'students' => getStudentCount(),
    'teachers' => getTeacherCount(),
    'today_attendance' => getTodayAttendance(),
    'total_attendance' => 0,
    'pending_approvals' => 0
];

$total_query = $db->query("SELECT COUNT(DISTINCT student_id, attendance_date) as total FROM attendance");
if ($total_query) {
    $stats['total_attendance'] = $total_query->fetch_assoc()['total'];
}

$pending_query = $db->query("SELECT COUNT(*) as total FROM students WHERE is_approved = 0");
if ($pending_query) {
    $stats['pending_approvals'] = $pending_query->fetch_assoc()['total'];
}

// 5 most recent pending students, for the quick-glance list on the dashboard
$pending_recent = $db->query("SELECT student_id, full_name, email, created_at 
                               FROM students 
                               WHERE is_approved = 0 
                               ORDER BY created_at DESC 
                               LIMIT 5");

// Daily attendance trend - last 7 days, split by status (for the Chart.js graph below)
$trend_query = "SELECT attendance_date,
                    SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) as present_count,
                    SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) as late_count,
                    SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) as absent_count
                 FROM attendance
                 WHERE attendance_date >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
                 GROUP BY attendance_date
                 ORDER BY attendance_date ASC";
$trend_result = $db->query($trend_query);
$trend_by_date = [];
if ($trend_result) {
    while ($row = $trend_result->fetch_assoc()) {
        $trend_by_date[$row['attendance_date']] = $row;
    }
}
// Fill in every day of the last 7 even if there were zero records, so the chart has no gaps
$trend_labels = [];
$trend_present = [];
$trend_late = [];
$trend_absent = [];
for ($i = 6; $i >= 0; $i--) {
    $day = date('Y-m-d', strtotime("-$i days"));
    $trend_labels[] = date('d M', strtotime($day));
    $trend_present[] = intval($trend_by_date[$day]['present_count'] ?? 0);
    $trend_late[] = intval($trend_by_date[$day]['late_count'] ?? 0);
    $trend_absent[] = intval($trend_by_date[$day]['absent_count'] ?? 0);
}

// System health widget data
$health_php_version = phpversion();
$health_table_count = 0;
$table_count_result = $db->query("SELECT COUNT(*) as total FROM information_schema.tables WHERE table_schema = DATABASE()");
if ($table_count_result) {
    $health_table_count = $table_count_result->fetch_assoc()['total'];
}
$health_last_backup = 'Never';
$backup_root = '../Database/backup_csv/';
if (is_dir($backup_root)) {
    $backup_folders = array_filter(scandir($backup_root), function($f) use ($backup_root) {
        return $f !== '.' && $f !== '..' && is_dir($backup_root . $f);
    });
    if (!empty($backup_folders)) {
        rsort($backup_folders);
        $latest = reset($backup_folders);
        // folder names are timestamps like 2026-07-23_10-30-00
        $parsed = DateTime::createFromFormat('Y-m-d_H-i-s', $latest);
        $health_last_backup = $parsed ? $parsed->format('d M Y, h:i A') : $latest;
    }
}

// Flash messages (set by bulk_approve.php, add_student.php, update/delete_attendance.php, etc.)
$flash_success = $_SESSION['flash_success'] ?? null;
$flash_error = $_SESSION['flash_error'] ?? null;
$flash_info = $_SESSION['flash_info'] ?? null;
unset($_SESSION['flash_success'], $_SESSION['flash_error'], $_SESSION['flash_info']);

// Departments and semesters for the Quick Add Student modal
$quick_add_departments = $db->query("SELECT department_id, department_name FROM departments ORDER BY department_name");
$quick_add_semesters = $db->query("SELECT semester_id, semester_name FROM semesters ORDER BY CAST(semester_name AS UNSIGNED)");

// Get recent attendance (optionally filtered to one date)
$filter_date = $_GET['filter_date'] ?? '';
$recent_query = "SELECT a.*, s.full_name as student_name, sess.*, sub.subject_name
                 FROM attendance a
                 JOIN students s ON a.student_id = s.student_id
                 JOIN attendance_sessions sess ON a.session_id = sess.session_id
                 JOIN subjects sub ON sess.subject_id = sub.subject_id";
if ($filter_date) {
    $filter_date_esc = $db->real_escape_string($filter_date);
    $recent_query .= " WHERE a.attendance_date = '$filter_date_esc'";
}
$recent_query .= " ORDER BY a.attendance_date DESC, a.attendance_time DESC LIMIT 10";
$recent_attendance = $db->query($recent_query);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/dashboard.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

    <style>
        :root {
            --navy-900: #123C6D;
            --navy-800: #123C6D;
            --navy-700: #1B4E85;
            --accent: #D97706;
            --accent-dark: #B45F04;
            --slate-100: #F4F6FA;
            --slate-200: #E7EAF1;
            --slate-500: #6b7688;
            --slate-700: #3c4657;
            --success: #1f9d55;
            --warning: #d68910;
            --danger: #c0392b;
            --radius: 10px;
        }

        * { box-sizing: border-box; }

        body {
            background-color: var(--slate-100);
            font-family: 'Inter', 'Segoe UI', Roboto, Arial, sans-serif;
            color: var(--slate-700);
        }

        /* ---------- Navbar ---------- */
        .navbar.official {
            background: linear-gradient(135deg, var(--navy-900), var(--navy-700));
            box-shadow: 0 2px 10px rgba(15, 27, 51, 0.25);
            padding-top: .65rem;
            padding-bottom: .65rem;
        }

        .navbar.official .navbar-brand {
            font-weight: 700;
            letter-spacing: .3px;
            display: flex;
            align-items: center;
            gap: .5rem;
            color: #fff;
        }

        .navbar.official .navbar-brand i {
            color: var(--accent);
        }

        .navbar.official .navbar-text {
            font-size: .9rem;
            opacity: .9;
        }

        .navbar.official .btn-logout {
            background-color: rgba(255,255,255,0.08);
            border: 1px solid rgba(255,255,255,0.35);
            color: #fff;
            font-weight: 500;
            transition: all .2s ease;
        }

        .navbar.official .btn-logout:hover {
            background-color: #fff;
            color: var(--navy-900);
        }

        /* ---------- Layout ---------- */
        .page-wrap {
            max-width: 1280px;
        }

        .section-title {
            font-size: 1.05rem;
            font-weight: 600;
            color: var(--navy-800);
            margin: 1.75rem 0 1rem;
            display: flex;
            align-items: center;
            gap: .5rem;
        }

        .section-title i { color: var(--accent); }

        /* ---------- Stat Cards ---------- */
        .stat-card {
            border: none;
            border-radius: var(--radius);
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(15, 27, 51, 0.08);
            transition: transform .15s ease, box-shadow .15s ease;
            height: 100%;
        }

        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 18px rgba(15, 27, 51, 0.14);
        }

        .stat-card .card-body {
            padding: 1.25rem 1rem;
            position: relative;
        }

        .stat-card h3 {
            font-weight: 700;
            font-size: 2rem;
            margin-bottom: .1rem;
        }

        .stat-card p {
            margin-bottom: 0;
            font-size: .85rem;
            text-transform: uppercase;
            letter-spacing: .5px;
            opacity: .9;
        }

        .stat-card .stat-icon {
            position: absolute;
            top: 1rem;
            right: 1rem;
            font-size: 1.6rem;
            opacity: .35;
        }

        .stat-students { background: linear-gradient(135deg, var(--navy-900), var(--navy-700)); color: #fff; }
        .stat-teachers { background: linear-gradient(135deg, var(--navy-700), var(--navy-900)); color: #fff; }
        .stat-today    { background: linear-gradient(135deg, var(--accent), var(--accent-dark)); color: #fff; }
        .stat-pending-alert  { background: linear-gradient(135deg, var(--accent-dark), var(--accent)); color: #fff; }
        .stat-pending-clear  { background: linear-gradient(135deg, var(--navy-800), var(--navy-700)); color: #fff; }
        .stat-total { background: linear-gradient(135deg, #1e293b, #334155); color: #fff; }

        .stat-card .btn-light {
            font-weight: 600;
            border: none;
        }

        /* ---------- Action Cards ---------- */
        .action-card {
            border: 1px solid var(--slate-200);
            border-radius: var(--radius);
            box-shadow: 0 1px 4px rgba(15, 27, 51, 0.05);
            height: 100%;
        }

        .action-card .card-header {
            background-color: var(--navy-800);
            color: #fff;
            border-radius: var(--radius) var(--radius) 0 0 !important;
            border: none;
            padding: .9rem 1.1rem;
        }

        .action-card .card-header h5 {
            font-size: .98rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: .5rem;
        }

        .action-card .card-body {
            padding: 1.1rem;
        }

        .action-card .btn {
            text-align: left;
            font-weight: 500;
            border-radius: 8px;
            padding: .55rem .9rem;
            display: flex;
            align-items: center;
            gap: .5rem;
        }

        .action-card .btn .badge {
            margin-left: auto;
        }

        .btn-primary { background-color: var(--accent); border-color: var(--accent); }
        .btn-primary:hover { background-color: var(--accent-dark); border-color: var(--accent-dark); }

        .btn-outline-official {
            border: 1px solid var(--slate-200);
            background-color: #fff;
            color: var(--slate-700);
        }
        .btn-outline-official:hover {
            background-color: var(--slate-100);
            color: var(--navy-800);
        }

        /* ---------- Table Card ---------- */
        .table-card {
            border: 1px solid var(--slate-200);
            border-radius: var(--radius);
            box-shadow: 0 1px 4px rgba(15, 27, 51, 0.05);
        }

        .table-card .card-header {
            background-color: var(--navy-800);
            color: #fff;
            border-radius: var(--radius) var(--radius) 0 0 !important;
            padding: .9rem 1.1rem;
        }

        .table-card .card-header h5 {
            font-size: .98rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: .5rem;
        }

        .table-responsive table thead th {
            background-color: var(--slate-100);
            color: var(--slate-700);
            font-size: .78rem;
            text-transform: uppercase;
            letter-spacing: .4px;
            font-weight: 600;
            border-bottom: 2px solid var(--slate-200);
        }

        .table-responsive table td {
            vertical-align: middle;
            font-size: .9rem;
        }

        .badge.bg-success { background-color: var(--success) !important; }
        .badge.bg-warning { background-color: var(--warning) !important; color: #fff; }
        .badge.bg-danger  { background-color: var(--danger) !important; }

        /* ---------- Responsive tweaks ---------- */
        @media (max-width: 767.98px) {
            .stat-card h3 { font-size: 1.6rem; }
            .section-title { margin-top: 1.25rem; }
            .navbar.official .navbar-text { display: none; }
        }

        @media (max-width: 575.98px) {
            .container.page-wrap { padding-left: .85rem; padding-right: .85rem; }
            .stat-card .card-body { padding: 1rem .75rem; }
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark official">
        <div class="container page-wrap">
            <a class="navbar-brand" href="#">
                <i class="fas fa-graduation-cap"></i> <?php echo APP_NAME; ?> <span class="d-none d-sm-inline">&mdash; Admin</span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#adminNavbar" aria-controls="adminNavbar" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="adminNavbar">
                <form method="GET" id="globalSearchForm" class="d-flex align-items-center me-lg-3 mb-2 mb-lg-0" style="gap:.4rem;">
                    <select name="search_target" class="form-select form-select-sm" style="width:auto;">
                        <option value="manage_students.php">Students</option>
                        <option value="manage_teachers.php">Teachers</option>
                    </select>
                    <input type="text" name="search" class="form-control form-control-sm" placeholder="Search by name or email" style="min-width:180px;">
                    <button type="submit" class="btn btn-sm btn-logout"><i class="fas fa-search"></i></button>
                </form>
                <div class="navbar-nav ms-auto align-items-lg-center">
                    <span id="dbHealthBadge" class="badge bg-secondary me-lg-3 mb-2 mb-lg-0">
                        <i class="fas fa-circle-notch fa-spin"></i> Checking database...
                    </span>
                    <span class="navbar-text text-white me-lg-3 mb-2 mb-lg-0">
                        <i class="fas fa-user-shield me-1"></i> Welcome, Admin
                    </span>
                    <a href="logout.php" class="btn btn-logout btn-sm">
                        <i class="fas fa-sign-out-alt me-1"></i> Logout
                    </a>
                </div>
            </div>
        </div>
    </nav>

    <div class="container page-wrap mt-4 mb-5">

        <?php if ($flash_success): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-1"></i> <?php echo htmlspecialchars($flash_success); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if ($flash_error): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-circle me-1"></i> <?php echo htmlspecialchars($flash_error); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if ($flash_info): ?>
            <div class="alert alert-info alert-dismissible fade show" role="alert">
                <i class="fas fa-info-circle me-1"></i> <?php echo htmlspecialchars($flash_info); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="row g-3">
            <div class="col-6 col-md-3">
                <div class="card stat-card stat-students">
                    <div class="card-body text-center">
                        <i class="fas fa-user-graduate stat-icon"></i>
                        <h3><?php echo $stats['students']; ?></h3>
                        <p>Students</p>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card stat-card stat-teachers">
                    <div class="card-body text-center">
                        <i class="fas fa-chalkboard-teacher stat-icon"></i>
                        <h3><?php echo $stats['teachers']; ?></h3>
                        <p>Teachers</p>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card stat-card stat-today">
                    <div class="card-body text-center">
                        <i class="fas fa-calendar-check stat-icon"></i>
                        <h3><?php echo $stats['today_attendance']; ?></h3>
                        <p>Today's Attendance</p>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card stat-card <?php echo $stats['pending_approvals'] > 0 ? 'stat-pending-alert' : 'stat-pending-clear'; ?>">
                    <div class="card-body text-center">
                        <i class="fas fa-user-clock stat-icon"></i>
                        <h3><?php echo $stats['pending_approvals']; ?></h3>
                        <p>Pending Approvals</p>
                        <?php if ($stats['pending_approvals'] > 0): ?>
                            <a href="approve_students.php" class="btn btn-light btn-sm mt-2">
                                <i class="fas fa-check"></i> Review
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card stat-card stat-total">
                    <div class="card-body text-center">
                        <i class="fas fa-database stat-icon"></i>
                        <h3><?php echo $stats['total_attendance']; ?></h3>
                        <p>Total Attendance</p>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($pending_recent && $pending_recent->num_rows > 0): ?>
        <div class="card table-card mt-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-user-clock"></i> Recent Pending Approvals</h5>
                <a href="approve_students.php" class="btn btn-sm btn-light">View All</a>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Registered</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($p = $pending_recent->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($p['full_name']); ?></td>
                                    <td><?php echo htmlspecialchars($p['email']); ?></td>
                                    <td><?php echo date('d M Y', strtotime($p['created_at'])); ?></td>
                                    <td>
                                        <a href="approve_students.php?approve=<?php echo $p['student_id']; ?>"
                                           class="btn btn-sm btn-success text-white" onclick="return confirm('Approve this student?')">
                                            <i class="fas fa-check"></i> Approve
                                        </a>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="section-title"><i class="fas fa-layer-group"></i> Management</div>

        <div class="row g-3">
            <div class="col-md-6 col-lg-4">
                <div class="card action-card">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-users"></i> Manage Students</h5>
                    </div>
                    <div class="card-body">
                        <div class="d-grid gap-2">
                            <a href="manage_students.php" class="btn btn-outline-official">
                                <i class="fas fa-list"></i> View All Students
                            </a>
                            <a href="approve_students.php" class="btn btn-primary text-white">
                                <i class="fas fa-check"></i> Approve Students
                                <?php if ($stats['pending_approvals'] > 0): ?>
                                    <span class="badge bg-danger"><?php echo $stats['pending_approvals']; ?></span>
                                <?php endif; ?>
                            </a>
                            <button type="button" class="btn btn-outline-official" data-bs-toggle="modal" data-bs-target="#quickAddStudentModal">
                                <i class="fas fa-user-plus"></i> Add Student
                            </button>
                            <a href="bulk_approve.php" class="btn btn-outline-official"
                               onclick="return confirm('Approve ALL pending students at once? This skips individually reviewing each one\'s proof document. Continue?')">
                                <i class="fas fa-check-double"></i> Bulk Approve All
                            </a>
                            <a href="reset_device.php" class="btn btn-outline-official">
                                <i class="fas fa-sync"></i> Reset Student Device
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-6 col-lg-4">
                <div class="card action-card">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-chalkboard-teacher"></i> Manage Teachers</h5>
                    </div>
                    <div class="card-body">
                        <div class="d-grid gap-2">
                            <a href="manage_teachers.php" class="btn btn-outline-official">
                                <i class="fas fa-list"></i> View All Teachers
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-6 col-lg-4">
                <div class="card action-card">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-graduation-cap"></i> Manage Academics</h5>
                    </div>
                    <div class="card-body">
                        <div class="d-grid gap-2">
                            <a href="manage_academics.php" class="btn btn-primary text-white">
                                <i class="fas fa-cogs"></i> Departments / Semesters / Subjects
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-6 col-lg-4">
                <div class="card action-card">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-user-shield"></i> VC / Dean / HOD Access</h5>
                    </div>
                    <div class="card-body">
                        <div class="d-grid gap-2">
                            <a href="manage_viewers.php" class="btn btn-primary text-white">
                                <i class="fas fa-users-cog"></i> Manage Viewer Accounts
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-12 col-lg-4">
                <div class="card action-card">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-database"></i> Reports &amp; Backup</h5>
                    </div>
                    <div class="card-body">
                        <div class="d-grid gap-2">
                            <a href="reports.php" class="btn btn-outline-official">
                                <i class="fas fa-file-alt"></i> View Reports
                            </a>
                            <a href="backup_csv.php" class="btn btn-outline-official">
                                <i class="fas fa-download"></i> Backup Database (CSV)
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12 col-md-6 col-lg-4">
                <div class="card action-card">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-robot"></i> AI Suite &amp; ERP Modules</h5>
                    </div>
                    <div class="card-body">
                        <div class="d-grid gap-2">
                            <a href="ai_dashboard.php" class="btn btn-outline-official">
                                <i class="fas fa-robot"></i> AI Suite (Risk, Fraud, Forecast, Chatbot)
                            </a>
                            <a href="leave_management.php" class="btn btn-outline-official">
                                <i class="fas fa-calendar-minus"></i> Leave Management
                            </a>
                            <a href="attendance_correction.php" class="btn btn-outline-official">
                                <i class="fas fa-pen"></i> Attendance Corrections
                            </a>
                            <a href="attendance_rules.php" class="btn btn-outline-official">
                                <i class="fas fa-gavel"></i> Attendance Rules
                            </a>
                            <a href="timetable.php" class="btn btn-outline-official">
                                <i class="fas fa-clock"></i> Timetable
                            </a>
                            <a href="academic_calendar.php" class="btn btn-outline-official">
                                <i class="fas fa-calendar-alt"></i> Academic Calendar
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card table-card mt-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-chart-line"></i> Daily Attendance Trend (Last 7 Days)</h5>
            </div>
            <div class="card-body">
                <canvas id="attendanceTrendChart" height="90"></canvas>
            </div>
        </div>

        <div class="card table-card mt-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-history"></i> Recent Attendance</h5>
            </div>
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-center mb-3" style="gap:.5rem;">
                    <form method="GET" class="d-flex align-items-center" style="gap:.5rem;">
                        <input type="date" name="filter_date" class="form-control form-control-sm" value="<?php echo htmlspecialchars($filter_date); ?>">
                        <button type="submit" class="btn btn-sm btn-primary text-white"><i class="fas fa-filter"></i> Filter</button>
                        <?php if ($filter_date): ?>
                            <a href="dashboard.php" class="btn btn-sm btn-outline-official">Clear</a>
                        <?php endif; ?>
                    </form>
                    <a href="export_attendance_csv.php?scope=recent<?php echo $filter_date ? '&filter_date=' . urlencode($filter_date) : ''; ?>" class="btn btn-sm btn-outline-official">
                        <i class="fas fa-file-csv"></i> Export to CSV
                    </a>
                </div>
                <div class="table-responsive">
                    <table class="table table-striped table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Student</th>
                                <th>Subject</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($recent_attendance && $recent_attendance->num_rows > 0): ?>
                                <?php while ($row = $recent_attendance->fetch_assoc()): ?>
                                    <tr>
                                        <td><?php echo date('d/m/Y', strtotime($row['attendance_date'])); ?></td>
                                        <td><?php echo htmlspecialchars($row['student_name']); ?></td>
                                        <td><?php echo htmlspecialchars($row['subject_name']); ?></td>
                                        <td>
                                            <span class="badge bg-<?php echo $row['status'] == 'Present' ? 'success' : ($row['status'] == 'Late' ? 'warning' : 'danger'); ?>">
                                                <?php echo $row['status']; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <button type="button" class="btn btn-sm btn-outline-official" title="Edit status"
                                                    onclick="openEditAttendance(<?php echo $row['attendance_id']; ?>, '<?php echo $row['status']; ?>')">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <a href="delete_attendance.php?id=<?php echo $row['attendance_id']; ?>"
                                               class="btn btn-sm btn-outline-official text-danger" title="Delete"
                                               onclick="return confirm('Delete this attendance record? This cannot be undone.')">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="text-center">No attendance records found</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="card table-card mt-4 mb-2">
            <div class="card-body">
                <div class="row text-center g-3" style="color: var(--slate-500); font-size: .85rem;">
                    <div class="col-md-4">
                        <i class="fas fa-code"></i> PHP Version: <strong class="text-dark"><?php echo htmlspecialchars($health_php_version); ?></strong>
                    </div>
                    <div class="col-md-4">
                        <i class="fas fa-table"></i> Database Tables: <strong class="text-dark"><?php echo intval($health_table_count); ?></strong>
                    </div>
                    <div class="col-md-4">
                        <i class="fas fa-save"></i> Last Backup: <strong class="text-dark"><?php echo htmlspecialchars($health_last_backup); ?></strong>
                        <a href="backup_csv.php" class="ms-1">(back up now)</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Attendance Modal -->
    <div class="modal fade" id="editAttendanceModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="update_attendance.php">
                    <div class="modal-header">
                        <h5 class="modal-title">Edit Attendance Status</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="attendance_id" id="editAttendanceId">
                        <label class="form-label">Status</label>
                        <select name="status" id="editAttendanceStatus" class="form-select">
                            <option value="Present">Present</option>
                            <option value="Late">Late</option>
                            <option value="Absent">Absent</option>
                        </select>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-official" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary text-white">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Quick Add Student Modal -->
    <div class="modal fade" id="quickAddStudentModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="add_student.php">
                    <div class="modal-header">
                        <h5 class="modal-title"><i class="fas fa-user-plus"></i> Quick Add Student</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Full Name</label>
                            <input type="text" name="full_name" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Department</label>
                            <select name="department_id" class="form-select" required>
                                <option value="">Select Department</option>
                                <?php while ($d = $quick_add_departments->fetch_assoc()): ?>
                                    <option value="<?php echo $d['department_id']; ?>"><?php echo htmlspecialchars($d['department_name']); ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Semester</label>
                            <select name="semester_id" class="form-select" required>
                                <option value="">Select Semester</option>
                                <?php while ($s = $quick_add_semesters->fetch_assoc()): ?>
                                    <option value="<?php echo $s['semester_id']; ?>">Semester <?php echo $s['semester_name']; ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="form-text">A temporary username and password will be generated for this student to log in and complete their profile.</div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-official" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary text-white">Add Student</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Global search: send the form to whichever page (students/teachers) is selected
        document.getElementById('globalSearchForm').addEventListener('submit', function(e) {
            e.preventDefault();
            const target = this.querySelector('[name="search_target"]').value;
            const q = this.querySelector('[name="search"]').value;
            window.location.href = target + '?search=' + encodeURIComponent(q);
        });

        // Edit Attendance modal - populate the hidden id + current status
        function openEditAttendance(attendanceId, status) {
            document.getElementById('editAttendanceId').value = attendanceId;
            document.getElementById('editAttendanceStatus').value = status;
            new bootstrap.Modal(document.getElementById('editAttendanceModal')).show();
        }

        // Daily attendance trend chart
        const trendCtx = document.getElementById('attendanceTrendChart');
        if (trendCtx) {
            new Chart(trendCtx, {
                type: 'bar',
                data: {
                    labels: <?php echo json_encode($trend_labels); ?>,
                    datasets: [
                        { label: 'Present', data: <?php echo json_encode($trend_present); ?>, backgroundColor: '#1f9d55', stack: 'attendance' },
                        { label: 'Late', data: <?php echo json_encode($trend_late); ?>, backgroundColor: '#d68910', stack: 'attendance' },
                        { label: 'Absent', data: <?php echo json_encode($trend_absent); ?>, backgroundColor: '#c0392b', stack: 'attendance' }
                    ]
                },
                options: {
                    responsive: true,
                    scales: {
                        x: { stacked: true },
                        y: { stacked: true, beginAtZero: true, ticks: { precision: 0 } }
                    },
                    plugins: { legend: { position: 'bottom' } }
                }
            });
        }
    </script>
    <script>
        // ============================================
        // Live database health check - polls every 5 seconds.
        // If XAMPP/MySQL goes down while you're on this page, you'll see
        // it turn red immediately instead of finding out when something fails.
        // ============================================
        function checkDbHealth() {
            const badge = document.getElementById('dbHealthBadge');
            fetch('db_health_check.php')
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'up') {
                        badge.className = 'badge bg-success me-lg-3 mb-2 mb-lg-0';
                        badge.innerHTML = '<i class="fas fa-check-circle"></i> Database Connected (checked ' + data.checked_at + ')';
                    } else {
                        badge.className = 'badge bg-danger me-lg-3 mb-2 mb-lg-0';
                        badge.innerHTML = '<i class="fas fa-exclamation-triangle"></i> Database Down! Check XAMPP.';
                    }
                })
                .catch(() => {
                    const badge = document.getElementById('dbHealthBadge');
                    badge.className = 'badge bg-danger me-lg-3 mb-2 mb-lg-0';
                    badge.innerHTML = '<i class="fas fa-exclamation-triangle"></i> Database Down! Check XAMPP.';
                });
        }
        checkDbHealth();
        setInterval(checkDbHealth, 5000);

        // ============================================
        // Best-effort silent CSV backup every 5 minutes while this dashboard
        // tab stays open. This is NOT a substitute for a real scheduled task -
        // see the note on the Backup Database page for setting up Task
        // Scheduler / cron so backups also happen while nobody is logged in.
        // ============================================
        function silentBackup() {
            const form = new FormData();
            form.append('run_backup', '1');
            fetch('backup_csv.php', { method: 'POST', body: form }).catch(() => {});
        }
        setInterval(silentBackup, 5 * 60 * 1000);
    </script>
</body>
</html>