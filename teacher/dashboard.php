<?php
// teacher/dashboard.php - Teacher Dashboard
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'teacher') {
    redirect('../index.php');
}

$teacher_id = $_SESSION['teacher_id'];
$db = getDB();

// Get teacher info
$query = "SELECT t.*, d.department_name 
          FROM teachers t
          LEFT JOIN departments d ON t.department_id = d.department_id
          WHERE t.teacher_id = ?";
$stmt = $db->prepare($query);
$stmt->bind_param("i", $teacher_id);
$stmt->execute();
$teacher = $stmt->get_result()->fetch_assoc();

// Get statistics
$stats_query = "SELECT 
                COUNT(DISTINCT sess.session_id) as total_sessions,
                COUNT(DISTINCT a.student_id) as total_students_marked,
                COUNT(a.attendance_id) as total_attendance
                FROM attendance_sessions sess
                LEFT JOIN attendance a ON sess.session_id = a.session_id
                WHERE sess.teacher_id = ?";
$stats_stmt = $db->prepare($stats_query);
$stats_stmt->bind_param("i", $teacher_id);
$stats_stmt->execute();
$stats = $stats_stmt->get_result()->fetch_assoc();

// Get today's active sessions
$today = date('Y-m-d');
$active_sessions = "SELECT sess.*, s.subject_name, 
                    COUNT(DISTINCT a.student_id) as marked_students,
                    COUNT(DISTINCT st.student_id) as total_students
                    FROM attendance_sessions sess
                    JOIN subjects s ON sess.subject_id = s.subject_id
                    LEFT JOIN attendance a ON sess.session_id = a.session_id
                    LEFT JOIN students st ON st.semester_id = sess.semester_id 
                      AND st.batch_id = sess.batch_id 
                      AND st.section_id = sess.section_id
                    WHERE sess.teacher_id = ? AND sess.session_date = ? AND sess.is_active = 1
                    GROUP BY sess.session_id
                    ORDER BY sess.start_time ASC";
$active_stmt = $db->prepare($active_sessions);
$active_stmt->bind_param("is", $teacher_id, $today);
$active_stmt->execute();
$active_sessions_result = $active_stmt->get_result();

// Get recent sessions
$recent_sessions = "SELECT sess.*, s.subject_name, 
                    COUNT(a.attendance_id) as total_attendance
                    FROM attendance_sessions sess
                    JOIN subjects s ON sess.subject_id = s.subject_id
                    LEFT JOIN attendance a ON sess.session_id = a.session_id
                    WHERE sess.teacher_id = ?
                    GROUP BY sess.session_id
                    ORDER BY sess.session_date DESC, sess.start_time DESC
                    LIMIT 10";
$recent_stmt = $db->prepare($recent_sessions);
$recent_stmt->bind_param("i", $teacher_id);
$recent_stmt->execute();
$recent_sessions_result = $recent_stmt->get_result();

// Subject-wise attendance % for sessions this teacher created
$subject_attendance_query = "SELECT s.subject_name, s.subject_code,
                COUNT(DISTINCT sess.session_id) as sessions_count,
                COUNT(a.attendance_id) as total_marks,
                SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) as present_marks
              FROM attendance_sessions sess
              JOIN subjects s ON sess.subject_id = s.subject_id
              LEFT JOIN attendance a ON sess.session_id = a.session_id
              WHERE sess.teacher_id = ?
              GROUP BY s.subject_id
              ORDER BY s.subject_name";
$subject_attendance_stmt = $db->prepare($subject_attendance_query);
$subject_attendance_stmt->bind_param("i", $teacher_id);
$subject_attendance_stmt->execute();
$subject_attendance_result = $subject_attendance_stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teacher Dashboard - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/dashboard.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500;600&display=swap" rel="stylesheet">
    <style>
        :root,
        [data-theme="light"] {
            --bg: #F5F7F6;
            --bg-grad-1: #EEF6F1;
            --bg-grad-2: #F7F5EE;
            --surface: #FFFFFF;
            --surface-alt: #EEF3F0;
            --border: #E1E8E4;
            --text: #17241E;
            --text-muted: #5C6B63;
            --primary: #1E6B4F;
            --primary-2: #2E8C68;
            --accent: #B1802F;
            --accent-soft: #F3E7CE;
            --info: #2470B8;
            --info-soft: #E4F0FB;
            --success: #1E8A5E;
            --success-soft: #E1F4EB;
            --secondary: #5B6478;
            --secondary-soft: #EBECF2;
            --shadow: 0 10px 30px rgba(23, 36, 30, 0.07);
            --shadow-sm: 0 2px 8px rgba(23, 36, 30, 0.05);
        }
        [data-theme="dark"] {
            --bg: #0C1512;
            --bg-grad-1: #0F1C17;
            --bg-grad-2: #10171F;
            --surface: #151F1A;
            --surface-alt: #1C2922;
            --border: #2A3B33;
            --text: #E7EFEA;
            --text-muted: #9CAFA5;
            --primary: #4FAE83;
            --primary-2: #6FC49E;
            --accent: #D9B370;
            --accent-soft: #372A16;
            --info: #5B9AD9;
            --info-soft: #16283A;
            --success: #3CBE87;
            --success-soft: #123328;
            --secondary: #8B94A8;
            --secondary-soft: #232B3A;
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

        h1, h2, h3, h4, h5, h6, .brand-word { font-family: 'Fraunces', Georgia, serif; }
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
        .brand-word { font-weight: 600; font-size: 1.25rem; color: #fff; letter-spacing: .01em; }
        .brand-sub {
            font-size: .72rem;
            color: rgba(255,255,255,0.75);
            text-transform: uppercase;
            letter-spacing: .12em;
        }
        .welcome-text { color: rgba(255,255,255,0.9); font-size: .92rem; }

        .theme-toggle {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            width: 40px; height: 40px;
            border-radius: 50%;
            border: 1px solid rgba(255,255,255,0.45);
            background: rgba(0,0,0,0.15);
            color: #fff;
            justify-content: center;
            cursor: pointer;
            flex-shrink: 0;
        }
        .theme-toggle i { color: #fff; font-size: 1rem; }
        .theme-toggle:hover { background: rgba(0,0,0,0.28); }
        .theme-toggle-label { display: none; font-size: .85rem; font-weight: 600; white-space: nowrap; }

        .btn-header-outline { border: 1px solid rgba(255,255,255,0.5); color: #fff; background: transparent; }
        .btn-header-outline:hover { background: rgba(255,255,255,0.15); color: #fff; }
        .btn-header-solid { background: #fff; color: var(--primary); border: none; font-weight: 600; }
        .btn-header-solid:hover { background: var(--accent-soft); color: var(--primary); }

        .header-controls { display: flex; align-items: center; gap: 10px; margin-left: auto; }

        /* ---------- Hamburger toggler ---------- */
        .navbar-toggler {
            width: 40px;
            height: 40px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: 1px solid rgba(255,255,255,0.45) !important;
            background: rgba(0,0,0,0.15) !important;
            border-radius: 8px;
            padding: 0;
            line-height: 1;
        }
        .navbar-toggler:hover { background: rgba(0,0,0,0.28) !important; }
        .navbar-toggler:focus { box-shadow: 0 0 0 .2rem rgba(255,255,255,0.3) !important; outline: none; }
        .navbar-toggler-icon {
            width: 1.4em;
            height: 1.4em;
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 30 30'%3e%3cpath stroke='%23ffffff' stroke-linecap='round' stroke-miterlimit='10' stroke-width='2.5' d='M4 7h22M4 15h22M4 23h22'/%3e%3c/svg%3e") !important;
            background-size: 100% 100%;
        }

        .notif-badge {
            position: absolute; top: -6px; right: -6px; font-size: .65rem;
        }

        /* ---------- Cards ---------- */
        .card {
            background: var(--surface);
            border-radius: 16px;
            border: 1px solid var(--border);
            box-shadow: var(--shadow-sm);
        }
        .card-title {
            font-family: 'Fraunces', serif;
            font-weight: 600;
            font-size: 1.05rem;
        }

        .section-label {
            font-size: .72rem;
            text-transform: uppercase;
            letter-spacing: .14em;
            color: var(--text-muted);
            font-weight: 600;
        }

        /* Teacher info panel */
        .info-row {
            display: flex;
            justify-content: space-between;
            padding: 9px 0;
            border-bottom: 1px dashed var(--border);
            font-size: .92rem;
        }
        .info-row:last-of-type { border-bottom: none; }
        .info-row .label {
            color: var(--text-muted);
            font-size: .78rem;
            text-transform: uppercase;
            letter-spacing: .06em;
        }
        .info-row .value { font-weight: 600; color: var(--text); text-align: right; }

        .teacher-avatar {
            width: 52px; height: 52px;
            border-radius: 14px;
            background: var(--surface-alt);
            border: 1px solid var(--border);
            display: flex; align-items: center; justify-content: center;
            color: var(--primary);
            font-size: 1.3rem;
            flex-shrink: 0;
        }

        /* Stat tiles for teacher stats */
        .tstat {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 4px;
            border-bottom: 1px solid var(--border);
        }
        .tstat:last-child { border-bottom: none; }
        .tstat .tstat-icon {
            width: 40px; height: 40px;
            border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            flex-shrink: 0;
            font-size: 1rem;
        }
        .tstat .tstat-num { font-weight: 700; font-size: 1.15rem; line-height: 1; }
        .tstat .tstat-label { color: var(--text-muted); font-size: .78rem; text-transform: uppercase; letter-spacing: .05em; }

        /* Session cards */
        .session-card {
            background: var(--surface-alt);
            border: 1px solid var(--border);
            border-radius: 12px;
        }
        .session-card h6 {
            font-family: 'Fraunces', serif;
            font-weight: 600;
            margin-bottom: 4px;
        }

        .badge { font-weight: 600; border-radius: 8px; padding: .45em .7em; }
        .badge.bg-info { background: var(--info) !important; }
        .badge.bg-success { background: var(--success) !important; }
        .badge.bg-secondary { background: var(--secondary) !important; }

        .btn { border-radius: 10px; font-weight: 600; }
        .btn-primary { background: linear-gradient(135deg, var(--primary) 0%, var(--primary-2) 100%); border: none; }
        .btn-primary:hover { transform: translateY(-1px); box-shadow: 0 6px 16px rgba(30,107,79,0.3); }
        .btn-success { background: linear-gradient(135deg, var(--success) 0%, #22c55e 100%); border: none; }
        .btn-success:hover { transform: translateY(-1px); box-shadow: 0 6px 16px rgba(34,197,94,0.3); }
        .btn-info { background: var(--info); border: none; color: #fff; }
        .btn-info:hover { filter: brightness(1.08); color: #fff; }

        .alert-info {
            background: var(--info-soft);
            border: 1px solid var(--info);
            color: var(--text);
            border-radius: 10px;
        }

        /* Table */
        .table { color: var(--text); margin-bottom: 0; }
        .table thead th {
            font-size: .72rem;
            text-transform: uppercase;
            letter-spacing: .08em;
            color: var(--text-muted);
            border-bottom: 2px solid var(--border);
            font-weight: 700;
        }
        .table td, .table th { border-color: var(--border); vertical-align: middle; }
        .table-hover tbody tr:hover { background: var(--surface-alt); }

        /* ---------- Responsive nav / hamburger dropdown ---------- */
        @media (max-width: 991.98px) {
            .navbar-collapse {
                margin-top: 14px;
                background: var(--surface);
                border: 1px solid var(--border);
                border-radius: 14px;
                padding: 14px;
                box-shadow: var(--shadow);
            }
            .nav-actions {
                flex-direction: column;
                align-items: stretch !important;
                gap: 8px !important;
            }
            .nav-actions .btn-header-solid {
                width: 100%;
                justify-content: flex-start;
                display: flex;
                align-items: center;
                gap: 8px;
                padding: 10px 14px;
            }
            .nav-actions .notif-badge {
                position: static !important;
                margin-left: auto;
            }
        }

        @media (max-width: 767.98px) {
            .header-controls .welcome-text {
                display: none !important;
            }
        }

        @media (max-width: 576px) {
            .brand-sub { display: none; }
        }

        /* ---------- Floating chatbot: mobile sizing ---------- *
           Best-effort overrides for the chatbot widget included via
           floating_chatbot.php. Selectors are generic/common ones;
           adjust class/ID names here if your chatbot markup differs. */
        @media (max-width: 576px) {
            #chatbotToggle, .chatbot-toggle, .chat-fab, .chatbot-launcher {
                width: 52px !important;
                height: 52px !important;
                font-size: 1.1rem !important;
                right: 14px !important;
                bottom: 14px !important;
            }
            #chatbotWindow, .chatbot-window, .chatbot-box, .chat-widget-box {
                width: calc(100vw - 24px) !important;
                max-width: 360px !important;
                height: 65vh !important;
                max-height: 480px !important;
                right: 12px !important;
                left: 12px !important;
                bottom: 78px !important;
                border-radius: 16px !important;
            }
            #chatbotWindow .chatbot-header, .chatbot-window .chatbot-header,
            .chatbot-box .chat-header, .chat-widget-box .chat-header {
                padding: 10px 14px !important;
                font-size: .95rem !important;
            }
        }
    </style>
</head>
<body>
    <nav class="app-header navbar navbar-expand-lg navbar-dark">
        <div class="container position-relative" style="z-index:1;">
            <a class="navbar-brand d-flex align-items-center gap-2" href="#">
                <span class="seal">T</span>
                <span class="d-flex flex-column lh-1">
                    <span class="brand-word"><?php echo APP_NAME; ?></span>
                    <span class="brand-sub">Teacher management system</span>
                </span>
            </a>

            <div class="header-controls">
                <span class="welcome-text d-none d-md-inline me-1">
                    Welcome, <?php echo htmlspecialchars($_SESSION['user_name']); ?>
                </span>
                <button type="button" class="theme-toggle" id="themeToggle" title="Toggle light / dark theme" aria-label="Toggle theme">
                    <i class="fas fa-moon" id="themeIcon"></i>
                    <span class="theme-toggle-label">Toggle theme</span>
                </button>
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarMain" aria-controls="navbarMain" aria-expanded="false" aria-label="Toggle navigation">
                    <span class="navbar-toggler-icon"></span>
                </button>
            </div>

            <div class="collapse navbar-collapse" id="navbarMain">
                <div class="d-flex align-items-center gap-2 ms-auto flex-wrap flex-lg-nowrap justify-content-end nav-actions">
                    <a href="profile.php" class="btn btn-header-solid btn-sm"><i class="fas fa-user"></i> Profile</a>
                    <a href="leave_requests.php" class="btn btn-header-solid btn-sm"><i class="fas fa-file-signature"></i> Leave</a>
                    <a href="correction_requests.php" class="btn btn-header-solid btn-sm"><i class="fas fa-rotate"></i> Corrections</a>
                    <a href="notifications.php" class="btn btn-header-solid btn-sm position-relative">
                        <i class="fas fa-bell"></i> Notifications
                        <?php $unread = getUnreadNotificationCount('teacher', $_SESSION['teacher_id']); ?>
                        <?php if ($unread > 0): ?>
                            <span class="badge rounded-pill bg-danger notif-badge"><?php echo $unread; ?></span>
                        <?php endif; ?>
                    </a>
                    <a href="logout.php" class="btn btn-header-solid btn-sm">Logout</a>
                </div>
            </div>
        </div>
    </nav>
    
    <div class="container mt-4 mb-5">
        <div class="row g-4">
            <div class="col-md-4">
                <div class="card">
                    <div class="card-body">
                        <div class="section-label mb-3">Teacher Information</div>
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <div class="teacher-avatar"><i class="fas fa-chalkboard-teacher"></i></div>
                            <div>
                                <div class="fw-semibold" style="font-size:1.02rem;"><?php echo htmlspecialchars($teacher['full_name']); ?></div>
                                <div class="text-muted" style="font-size:.82rem;"><?php echo htmlspecialchars($teacher['department_name'] ?? 'N/A'); ?></div>
                            </div>
                        </div>
                        <div class="info-row">
                            <span class="label">Email</span>
                            <span class="value" style="font-size:.85rem;"><?php echo htmlspecialchars($teacher['email']); ?></span>
                        </div>
                        <div class="info-row">
                            <span class="label">Department</span>
                            <span class="value"><?php echo htmlspecialchars($teacher['department_name'] ?? 'N/A'); ?></span>
                        </div>
                    </div>
                </div>
                
                <div class="card mt-3">
                    <div class="card-body">
                        <div class="section-label mb-2">Statistics</div>
                        <div class="tstat">
                            <div class="tstat-icon" style="background: var(--info-soft); color: var(--info);">
                                <i class="fas fa-calendar-check"></i>
                            </div>
                            <div>
                                <div class="tstat-num"><?php echo $stats['total_sessions'] ?? 0; ?></div>
                                <div class="tstat-label">Total Sessions</div>
                            </div>
                        </div>
                        <div class="tstat">
                            <div class="tstat-icon" style="background: var(--success-soft); color: var(--success);">
                                <i class="fas fa-user-check"></i>
                            </div>
                            <div>
                                <div class="tstat-num"><?php echo $stats['total_students_marked'] ?? 0; ?></div>
                                <div class="tstat-label">Students Marked</div>
                            </div>
                        </div>
                        <div class="tstat">
                            <div class="tstat-icon" style="background: var(--accent-soft); color: var(--accent);">
                                <i class="fas fa-clipboard-list"></i>
                            </div>
                            <div>
                                <div class="tstat-num"><?php echo $stats['total_attendance'] ?? 0; ?></div>
                                <div class="tstat-label">Total Attendance</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-md-8">
                <div class="card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h5 class="card-title mb-0">Active Sessions Today</h5>
                            <div class="d-flex gap-2">
                                <a href="timetable.php" class="btn btn-outline-success">
                                    <i class="fas fa-calendar-alt"></i> My Timetable
                                </a>
                                <a href="create_attendance.php" class="btn btn-primary">
                                    <i class="fas fa-plus"></i> Create Session
                                </a>
                            </div>
                        </div>
                        
                        <?php if ($active_sessions_result->num_rows > 0): ?>
                            <?php while ($session = $active_sessions_result->fetch_assoc()): ?>
                                <div class="card session-card mb-3">
                                    <div class="card-body">
                                        <h6><?php echo htmlspecialchars($session['subject_name']); ?></h6>
                                        <p class="mb-2">
                                            <small class="text-muted">
                                                <i class="far fa-clock"></i> <?php echo date('h:i A', strtotime($session['start_time'])); ?> - 
                                                <?php echo date('h:i A', strtotime($session['end_time'])); ?>
                                                <span class="badge bg-info ms-2"><?php echo $session['duration_minutes']; ?> min</span>
                                            </small>
                                        </p>
                                        <p>
                                            <span class="badge bg-success"><?php echo $session['marked_students'] ?? 0; ?> Marked</span>
                                            <span class="badge bg-secondary">Total: <?php echo $session['total_students'] ?? 0; ?></span>
                                        </p>
                                        <a href="live_attendance.php?session_id=<?php echo $session['session_id']; ?>" class="btn btn-sm btn-success">
                                            <i class="fas fa-eye"></i> View Live
                                        </a>
                                        <a href="generate_qr.php?session_id=<?php echo $session['session_id']; ?>" class="btn btn-sm btn-primary">
                                            <i class="fas fa-qrcode"></i> Generate QR
                                        </a>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <div class="alert alert-info mb-0">
                                <i class="fas fa-circle-info me-1"></i> No active sessions today.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card mt-3">
                    <div class="card-body">
                        <h5 class="card-title mb-3">Attendance % by Subject</h5>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover">
                                <thead>
                                    <tr>
                                        <th>Subject</th>
                                        <th>Sessions</th>
                                        <th>Attendance %</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($subject_attendance_result->num_rows > 0): ?>
                                        <?php while ($row = $subject_attendance_result->fetch_assoc()): ?>
                                            <?php
                                                $percent = $row['total_marks'] > 0
                                                    ? round(($row['present_marks'] / $row['total_marks']) * 100, 1)
                                                    : 0;
                                            ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($row['subject_name'] . ' (' . $row['subject_code'] . ')'); ?></td>
                                                <td><?php echo $row['sessions_count']; ?></td>
                                                <td>
                                                    <div class="d-flex align-items-center gap-2">
                                                        <div class="progress flex-grow-1" style="height:8px; max-width:120px;">
                                                            <div class="progress-bar bg-success" style="width: <?php echo $percent; ?>%;"></div>
                                                        </div>
                                                        <span><?php echo $percent; ?>%</span>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <tr><td colspan="3" class="text-muted">No sessions created yet.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                
                <div class="card mt-3">
                    <div class="card-body">
                        <h5 class="card-title mb-3">Recent Sessions</h5>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Subject</th>
                                        <th>Students</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($recent_sessions_result->num_rows > 0): ?>
                                        <?php while ($session = $recent_sessions_result->fetch_assoc()): ?>
                                            <tr>
                                                <td><?php echo date('d/m/Y', strtotime($session['session_date'])); ?></td>
                                                <td><?php echo htmlspecialchars($session['subject_name']); ?></td>
                                                <td><?php echo $session['total_attendance'] ?? 0; ?></td>
                                                <td>
                                                    <a href="reports.php?session_id=<?php echo $session['session_id']; ?>" class="btn btn-sm btn-info">
                                                        <i class="fas fa-file-alt"></i>
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="4" class="text-center text-muted">No sessions found</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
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