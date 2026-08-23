<?php
// student/dashboard.php - CORRECTED VERSION
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'student') {
    redirect('../index.php');
}

$student_id = $_SESSION['student_id'];
$db = getDB();

// ============================================
// DEVICE VALIDATION - Check if this is the registered device
// ============================================
$device_id = $_SESSION['device_id'] ?? '';

$device_check = $db->prepare("SELECT * FROM student_devices WHERE student_id = ? AND device_identifier = ?");
$device_check->bind_param("is", $student_id, $device_id);
$device_check->execute();
$device_result = $device_check->get_result();

if ($device_result->num_rows === 0) {
    // Device was reset or changed - force logout
    session_destroy();
    redirect('login.php?device_reset=1');
}

// Get student info
$query = "SELECT s.*, d.department_name, b.batch_year, sem.semester_name, sec.section_name 
          FROM students s
          LEFT JOIN departments d ON s.department_id = d.department_id
          LEFT JOIN batches b ON s.batch_id = b.batch_id
          LEFT JOIN semesters sem ON s.semester_id = sem.semester_id
          LEFT JOIN sections sec ON s.section_id = sec.section_id
          WHERE s.student_id = ?";
$stmt = $db->prepare($query);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    session_destroy();
    redirect('login.php');
}

$student = $result->fetch_assoc();

// Get today's attendance
$today = date('Y-m-d');
$query = "SELECT a.*, sess.*, s.subject_name 
          FROM attendance a
          JOIN attendance_sessions sess ON a.session_id = sess.session_id
          JOIN subjects s ON sess.subject_id = s.subject_id
          WHERE a.student_id = ? AND a.attendance_date = ? 
          ORDER BY a.attendance_time DESC LIMIT 1";
$stmt = $db->prepare($query);
$stmt->bind_param("is", $student_id, $today);
$stmt->execute();
$today_attendance = $stmt->get_result()->fetch_assoc();

// Get attendance statistics
$query = "SELECT 
          COUNT(CASE WHEN status = 'Present' THEN 1 END) as present,
          COUNT(CASE WHEN status = 'Absent' THEN 1 END) as absent,
          COUNT(CASE WHEN status = 'Late' THEN 1 END) as late,
          COUNT(*) as total
          FROM attendance WHERE student_id = ?";
$stmt = $db->prepare($query);
$stmt->bind_param("i", $student_id);
$stmt->execute();
$stats = $stmt->get_result()->fetch_assoc();

if (!$stats) {
    $stats = ['present' => 0, 'absent' => 0, 'late' => 0, 'total' => 0];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Dashboard - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500;600&display=swap" rel="stylesheet">
    <style>
        :root,
        [data-theme="light"] {
            --bg: #F5F6FA;
            --bg-grad-1: #EEF1F8;
            --bg-grad-2: #F7F5EE;
            --surface: #FFFFFF;
            --surface-alt: #EEF0F6;
            --border: #E2E5EE;
            --text: #182338;
            --text-muted: #5B6478;
            --primary: #1E3A6D;
            --primary-2: #2E4E8C;
            --accent: #B1802F;
            --accent-soft: #F3E7CE;
            --success: #1E8A5E;
            --success-soft: #E1F4EB;
            --danger: #C13F3F;
            --danger-soft: #FBE9E9;
            --warning: #B8860B;
            --warning-soft: #FCF1DA;
            --shadow: 0 10px 30px rgba(24, 35, 56, 0.07);
            --shadow-sm: 0 2px 8px rgba(24, 35, 56, 0.05);
        }
        [data-theme="dark"] {
            --bg: #0C111D;
            --bg-grad-1: #0F1626;
            --bg-grad-2: #10141F;
            --surface: #161D2E;
            --surface-alt: #1D2540;
            --border: #2A3454;
            --text: #E8EBF3;
            --text-muted: #9CA6BE;
            --primary: #5C86C9;
            --primary-2: #7DA0DD;
            --accent: #D9B370;
            --accent-soft: #372A16;
            --success: #3CBE87;
            --success-soft: #123328;
            --danger: #E3706E;
            --danger-soft: #3A1A1B;
            --warning: #E3B24A;
            --warning-soft: #362C11;
            --shadow: 0 10px 30px rgba(0, 0, 0, 0.35);
            --shadow-sm: 0 2px 10px rgba(0, 0, 0, 0.25);
        }

        * { transition: background-color .25s ease, border-color .25s ease, color .25s ease, box-shadow .25s ease; }

        body {
            background:
                radial-gradient(1200px 500px at 100% -10%, var(--bg-grad-2), transparent),
                radial-gradient(1200px 500px at -10% 0%, var(--bg-grad-1), transparent),
                var(--bg);
            font-family: 'Inter', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: var(--text);
            min-height: 100vh;
        }

        h1, h2, h3, h4, h5, .brand-word { font-family: 'Fraunces', Georgia, serif; }

        .mono { font-family: 'JetBrains Mono', monospace; letter-spacing: .02em; }

        /* ---------- Top bar ---------- */
        .app-header {
            background: linear-gradient(120deg, var(--primary) 0%, var(--primary-2) 100%);
            box-shadow: var(--shadow);
            position: relative;
            overflow: hidden;
        }
        .app-header::after {
            content: "";
            position: absolute;
            inset: 0;
            background-image: radial-gradient(rgba(255,255,255,0.10) 1px, transparent 1px);
            background-size: 14px 14px;
            opacity: .35;
            pointer-events: none;
        }
        .seal {
            width: 42px; height: 42px;
            border-radius: 50%;
            background: var(--accent);
            display: flex; align-items: center; justify-content: center;
            color: var(--primary);
            font-family: 'Fraunces', serif;
            font-weight: 700;
            font-size: 18px;
            box-shadow: 0 0 0 3px rgba(255,255,255,0.25);
            flex-shrink: 0;
        }
        .brand-word {
            font-weight: 600;
            font-size: 1.25rem;
            color: #fff;
            letter-spacing: .01em;
        }
        .brand-sub {
            font-size: .72rem;
            color: rgba(255,255,255,0.75);
            text-transform: uppercase;
            letter-spacing: .12em;
        }
        .welcome-text {
            color: rgba(255,255,255,0.9);
            font-size: .92rem;
        }

        .theme-toggle {
            width: 40px; height: 40px;
            border-radius: 50%;
            border: 1px solid rgba(255,255,255,0.35);
            background: rgba(255,255,255,0.08);
            color: #fff;
            display: flex; align-items: center; justify-content: center;
            cursor: pointer;
            flex-shrink: 0;
        }
        .theme-toggle:hover { background: rgba(255,255,255,0.18); }

        .device-chip {
            background: rgba(255,255,255,0.12);
            border: 1px solid rgba(255,255,255,0.25);
            color: #fff;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 11.5px;
        }

        .btn-header-outline {
            border: 1px solid rgba(255,255,255,0.5);
            color: #fff;
            background: transparent;
        }
        .btn-header-outline:hover { background: rgba(255,255,255,0.15); color: #fff; }
        .btn-header-solid {
            background: #fff;
            color: var(--primary);
            border: none;
            font-weight: 600;
        }
        .btn-header-solid:hover { background: var(--accent-soft); color: var(--primary); }

        /* ---------- Hamburger toggler ---------- */
        .navbar-toggler {
            width: 40px; height: 40px;
            border-radius: 50%;
            border: 1px solid rgba(255,255,255,0.35);
            background: rgba(255,255,255,0.08);
            color: #fff;
            display: flex; align-items: center; justify-content: center;
            padding: 0;
            flex-shrink: 0;
        }
        .navbar-toggler:hover { background: rgba(255,255,255,0.18); }
        .navbar-toggler:focus { box-shadow: none; outline: none; }
        .navbar-toggler i { font-size: 1.05rem; }

        .navbar-collapse .nav-actions {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        @media (max-width: 991.98px) {
            .navbar-collapse {
                background: rgba(255,255,255,0.08);
                border: 1px solid rgba(255,255,255,0.18);
                border-radius: 14px;
                margin-top: 14px;
                padding: 12px;
            }
            .navbar-collapse .nav-actions {
                flex-direction: column;
                align-items: stretch;
                gap: 8px;
            }
            .navbar-collapse .nav-actions .btn {
                width: 100%;
                justify-content: flex-start;
                text-align: left;
            }
        }

        /* ---------- Cards ---------- */
        .card {
            background: var(--surface);
            border-radius: 16px;
            border: 1px solid var(--border);
            box-shadow: var(--shadow-sm);
        }

        /* Official ID-style student card */
        .id-card {
            position: relative;
            overflow: hidden;
        }
        .id-card::before {
            content: "";
            position: absolute;
            top: -60px; right: -60px;
            width: 200px; height: 200px;
            border-radius: 50%;
            border: 18px solid var(--accent-soft);
            opacity: .6;
        }
        .id-card .id-ribbon {
            background: linear-gradient(90deg, var(--primary), var(--primary-2));
            color: #fff;
            font-size: .68rem;
            text-transform: uppercase;
            letter-spacing: .14em;
            padding: 6px 16px;
            border-radius: 999px;
            display: inline-block;
            font-weight: 600;
        }
        .id-avatar {
            width: 58px; height: 58px;
            border-radius: 14px;
            background: var(--surface-alt);
            border: 1px solid var(--border);
            display: flex; align-items: center; justify-content: center;
            color: var(--primary);
            font-size: 1.4rem;
        }
        .id-field {
            display: flex;
            justify-content: space-between;
            padding: 9px 0;
            border-bottom: 1px dashed var(--border);
            font-size: .92rem;
        }
        .id-field:last-of-type { border-bottom: none; }
        .id-field .label {
            color: var(--text-muted);
            font-size: .78rem;
            text-transform: uppercase;
            letter-spacing: .06em;
        }
        .id-field .value { font-weight: 600; color: var(--text); text-align: right; }

        .device-note {
            background: var(--surface-alt);
            border: 1px solid var(--border);
            border-radius: 10px;
            padding: 10px 14px;
            font-size: .82rem;
            color: var(--text-muted);
        }
        .device-note strong { color: var(--text); }

        /* ---------- Attendance status ---------- */
        .status-banner {
            border-radius: 12px;
            padding: 16px 18px;
            display: flex;
            gap: 14px;
            align-items: flex-start;
        }
        .status-banner.success { background: var(--success-soft); color: var(--text); border: 1px solid var(--success); }
        .status-banner.pending { background: var(--warning-soft); color: var(--text); border: 1px solid var(--warning); }
        .status-icon {
            width: 40px; height: 40px;
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            flex-shrink: 0;
            font-size: 1.1rem;
        }
        .status-banner.success .status-icon { background: var(--success); color: #fff; }
        .status-banner.pending .status-icon { background: var(--warning); color: #fff; }

        /* ---------- Stats ---------- */
        .stats-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 22px 12px;
            text-align: center;
            box-shadow: var(--shadow-sm);
        }
        .stats-card .stat-icon-wrap {
            width: 46px; height: 46px;
            border-radius: 12px;
            display: flex; align-items: center; justify-content: center;
            margin: 0 auto 10px;
            font-size: 1.1rem;
        }
        .stats-card h3 { margin-bottom: 2px; font-weight: 700; font-size: 1.9rem; }
        .stats-card p { color: var(--text-muted); margin-bottom: 0; font-size: .82rem; text-transform: uppercase; letter-spacing: .06em; }

        /* ---------- Camera warning ---------- */
        .camera-warning {
            background: var(--warning-soft);
            border: 1px solid var(--warning);
            border-left-width: 5px;
            padding: 12px 16px;
            border-radius: 10px;
            margin-top: 18px;
            font-size: .9rem;
            color: var(--text);
        }

        /* ---------- Action buttons ---------- */
        .btn { border-radius: 12px; font-weight: 600; padding: .8rem 1rem; }
        .btn-action {
            display: flex;
            align-items: center;
            gap: 14px;
            text-align: left;
            border: 1px solid transparent;
        }
        .btn-action i.fa-fw { font-size: 1.2rem; }
        .btn-action .btn-sub { display: block; font-weight: 400; font-size: .78rem; opacity: .85; }

        .btn-success {
            background: linear-gradient(135deg, var(--success) 0%, #22c55e 100%);
            border: none; color: #fff;
        }
        .btn-success:hover { transform: translateY(-2px); box-shadow: 0 8px 22px rgba(34,197,94,0.35); color: #fff; }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-2) 100%);
            border: none; color: #fff;
        }
        .btn-primary:hover { transform: translateY(-2px); box-shadow: 0 8px 22px rgba(30,58,109,0.35); color: #fff; }

        .btn-outline-secondary {
            border: 1px solid var(--border);
            color: var(--text-muted);
            background: var(--surface);
        }
        .btn-outline-secondary:hover { background: var(--surface-alt); color: var(--text); }

        .section-label {
            font-size: .72rem;
            text-transform: uppercase;
            letter-spacing: .14em;
            color: var(--text-muted);
            font-weight: 600;
            margin-bottom: 10px;
        }

        @media (max-width: 576px) {
            .stats-card { padding: 14px 8px; }
            .stats-card h3 { font-size: 1.5rem; }
            .brand-sub { display: none; }
        }
    </style>
</head>
<body>
    <nav class="app-header navbar navbar-expand-lg navbar-dark">
        <div class="container position-relative flex-wrap" style="z-index:1;">
            <a class="navbar-brand d-flex align-items-center gap-2" href="#">
                <span class="seal">A</span>
                <span class="d-flex flex-column lh-1">
                    <span class="brand-word"><?php echo APP_NAME; ?></span>
                    <span class="brand-sub">Attendance Portal</span>
                </span>
            </a>

            <!-- Always-visible controls: welcome text (desktop), device chip, theme toggle, hamburger -->
            <div class="d-flex align-items-center gap-2 ms-auto order-lg-2">
                <span class="welcome-text d-none d-md-inline me-1">
                    Welcome, <?php echo htmlspecialchars($_SESSION['user_name'] ?? 'Student'); ?>
                </span>
                <span class="device-chip mono d-none d-sm-inline-flex align-items-center gap-1">
                    <i class="fas fa-laptop"></i> <?php echo substr($_SESSION['device_id'] ?? '', 0, 8); ?>...
                </span>
                <button type="button" class="theme-toggle" id="themeToggle" title="Toggle light / dark theme" aria-label="Toggle theme">
                    <i class="fas fa-moon" id="themeIcon"></i>
                </button>
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#studentNavMenu" aria-controls="studentNavMenu" aria-expanded="false" aria-label="Toggle navigation">
                    <i class="fas fa-bars"></i>
                </button>
            </div>

            <!-- Collapsible menu: all page links -->
            <div class="collapse navbar-collapse order-lg-1 w-100" id="studentNavMenu">
                <div class="nav-actions mt-3 mt-lg-0 ms-lg-2">
                    <a href="timetable.php" class="btn btn-header-outline btn-sm"><i class="fas fa-calendar-alt"></i> Timetable</a>
                    <a href="leave.php" class="btn btn-header-outline btn-sm"><i class="fas fa-file-signature"></i> Leave</a>
                    <a href="correction_request.php" class="btn btn-header-outline btn-sm"><i class="fas fa-rotate"></i> Correction</a>
                    <a href="../chandi_transport_100/student/index.html" class="btn btn-header-outline btn-sm"><i class="fas fa-bus"></i> Bus Tracking</a>
                    <a href="notifications.php" class="btn btn-header-outline btn-sm position-relative">
                        <i class="fas fa-bell"></i> Notifications
                        <?php $unread = getUnreadNotificationCount('student', $_SESSION['student_id']); ?>
                        <?php if ($unread > 0): ?>
                            <span class="badge rounded-pill bg-danger" style="position:absolute; top:-6px; right:-6px; font-size:.65rem;"><?php echo $unread; ?></span>
                        <?php endif; ?>
                    </a>
                    <a href="profile.php" class="btn btn-header-outline btn-sm">Profile</a>
                    <a href="logout.php" class="btn btn-header-solid btn-sm">Logout</a>
                </div>
            </div>
        </div>
    </nav>

    <div class="container mt-4 mb-5">
        <div class="row g-4">
            <div class="col-md-4">
                <div class="card id-card">
                    <div class="card-body">
                        <span class="id-ribbon">Student ID</span>
                        <div class="d-flex align-items-center gap-3 mt-3 mb-3">
                            <div class="id-avatar"><i class="fas fa-user-graduate"></i></div>
                            <div>
                                <div class="fw-semibold" style="font-size:1.05rem;">
                                    <?php echo htmlspecialchars($student['full_name'] ?? 'N/A'); ?>
                                </div>
                                <div class="text-muted mono" style="font-size:.82rem;">
                                    <?php echo htmlspecialchars($student['roll_number'] ?? 'N/A'); ?>
                                </div>
                            </div>
                        </div>

                        <div class="id-field">
                            <span class="label">Department</span>
                            <span class="value"><?php echo htmlspecialchars($student['department_name'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="id-field">
                            <span class="label">Batch</span>
                            <span class="value"><?php echo htmlspecialchars($student['batch_year'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="id-field">
                            <span class="label">Semester</span>
                            <span class="value"><?php echo htmlspecialchars($student['semester_name'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="id-field">
                            <span class="label">Section</span>
                            <span class="value"><?php echo htmlspecialchars($student['section_name'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="id-field">
                            <span class="label">Father's Name</span>
                            <span class="value"><?php echo htmlspecialchars($student['father_name'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="id-field">
                            <span class="label">Shift</span>
                            <span class="value"><?php echo htmlspecialchars($student['shift'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="id-field">
                            <span class="label">Phone</span>
                            <span class="value"><?php echo htmlspecialchars($student['phone'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="id-field">
                            <span class="label">Gmail</span>
                            <span class="value"><?php echo htmlspecialchars($student['email'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="id-field">
                            <span class="label">Account Status</span>
                            <span class="value">
                                <?php if (!empty($student['is_approved'])): ?>
                                    <span class="badge bg-success">Approved</span>
                                <?php else: ?>
                                    <span class="badge bg-warning text-dark">Pending Approval</span>
                                <?php endif; ?>
                            </span>
                        </div>

                        <div class="device-note mt-3">
                            <i class="fas fa-shield-halved me-1"></i>
                            <strong>Registered device:</strong>
                            <span class="mono"><?php echo substr($_SESSION['device_id'] ?? '', 0, 16); ?>...</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-8">
                <div class="card">
                    <div class="card-body">
                        <div class="section-label">Today's Attendance</div>
                        <?php if ($today_attendance): ?>
                            <div class="status-banner success">
                                <div class="status-icon"><i class="fas fa-check"></i></div>
                                <div>
                                    Status: <strong><?php echo $today_attendance['status']; ?></strong><br>
                                    Subject: <?php echo htmlspecialchars($today_attendance['subject_name']); ?><br>
                                    Time: <?php echo date('h:i A', strtotime($today_attendance['attendance_time'])); ?>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="status-banner pending">
                                <div class="status-icon"><i class="fas fa-clock"></i></div>
                                <div>No attendance marked today yet.</div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="row mt-4 g-3">
                    <div class="col-4">
                        <div class="stats-card">
                            <div class="stat-icon-wrap" style="background: var(--success-soft); color: var(--success);">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <h3 style="color: var(--success);"><?php echo $stats['present'] ?? 0; ?></h3>
                            <p>Present</p>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="stats-card">
                            <div class="stat-icon-wrap" style="background: var(--danger-soft); color: var(--danger);">
                                <i class="fas fa-times-circle"></i>
                            </div>
                            <h3 style="color: var(--danger);"><?php echo $stats['absent'] ?? 0; ?></h3>
                            <p>Absent</p>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="stats-card">
                            <div class="stat-icon-wrap" style="background: var(--warning-soft); color: var(--warning);">
                                <i class="fas fa-clock"></i>
                            </div>
                            <h3 style="color: var(--warning);"><?php echo $stats['late'] ?? 0; ?></h3>
                            <p>Late</p>
                        </div>
                    </div>
                </div>

                <!-- Camera Warning -->
                <div class="camera-warning">
                    <i class="fas fa-exclamation-triangle"></i>
                    <strong>Camera not working?</strong> Use the <strong>"Enter Session Code"</strong> button below.
                    <br>
                    <small>Ask your teacher for the 4-digit session code.</small>
                </div>

                <div class="mt-3">
                    <div class="d-grid gap-2">
                        <a href="entry_fast.php" class="btn btn-success btn-lg btn-action">
                            <i class="fas fa-keyboard fa-fw"></i>
                            <span>
                                Enter Session Code
                                <small class="btn-sub">Recommended - No camera needed</small>
                            </span>
                        </a>
                        <a href="scan_qr_enhanced.php" class="btn btn-primary btn-lg btn-action">
                            <i class="fas fa-qrcode fa-fw"></i>
                            <span>
                                Scan QR Code
                                <small class="btn-sub">Camera required</small>
                            </span>
                        </a>
                        <a href="history.php" class="btn btn-outline-secondary btn-action">
                            <i class="fas fa-history fa-fw"></i>
                            <span>Attendance History</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        (function () {
            var root = document.documentElement;
            var toggleBtn = document.getElementById('themeToggle');
            var icon = document.getElementById('themeIcon');

            function applyTheme(theme) {
                root.setAttribute('data-theme', theme);
                icon.className = theme === 'dark' ? 'fas fa-sun' : 'fas fa-moon';
                localStorage.setItem('dashboard-theme', theme);
            }

            var saved = localStorage.getItem('dashboard-theme');
            var prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
            applyTheme(saved || (prefersDark ? 'dark' : 'light'));

            toggleBtn.addEventListener('click', function () {
                var current = root.getAttribute('data-theme');
                applyTheme(current === 'dark' ? 'light' : 'dark');
            });
        })();
    </script>
<?php include '../includes/floating_chatbot.php'; ?>
</body>
</html>