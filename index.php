<?php
// index.php - Main Landing Page
require_once 'config.php';

// Check if user is already logged in
if (isset($_SESSION['user_id'])) {
    $user_type = $_SESSION['user_type'];
    if ($user_type === 'student') {
        redirect('student/dashboard.php');
    } elseif ($user_type === 'teacher') {
        redirect('teacher/dashboard.php');
    } elseif ($user_type === 'admin') {
        redirect('admin/dashboard.php');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700;9..144,800&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500;600&display=swap" rel="stylesheet">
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
            --student: #4f46e5;
            --student-2: #7c3aed;
            --teacher: #059669;
            --teacher-2: #22c55e;
            --admin: #be123c;
            --admin-2: #f43f5e;
            --viewer: #0f766e;
            --viewer-2: #14b8a6;
            --hod: #5B3A8E;
            --hod-2: #7C5CBF;
            --dean: #B1802F;
            --dean-2: #D9A94B;
            --success: #1E8A5E;
            --success-soft: #E1F4EB;
            --info: #2470B8;
            --info-soft: #E4F0FB;
            --warning: #B8860B;
            --warning-soft: #FCF1DA;
            --danger: #C13F3F;
            --danger-soft: #FBE9E9;
            --shadow: 0 10px 30px rgba(24, 35, 56, 0.08);
            --shadow-lg: 0 25px 70px rgba(24, 35, 56, 0.18);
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
            --student: #7C86F0;
            --student-2: #A78BFA;
            --teacher: #3CBE87;
            --teacher-2: #6FE3AD;
            --admin: #F06A87;
            --admin-2: #F98CA3;
            --viewer: #5EEAD4;
            --viewer-2: #2DD4BF;
            --hod: #A78BFA;
            --hod-2: #C4B5FD;
            --dean: #D9B370;
            --dean-2: #EFCB8E;
            --success: #3CBE87;
            --success-soft: #123328;
            --info: #5B9AD9;
            --info-soft: #16283A;
            --warning: #E3B24A;
            --warning-soft: #362C11;
            --danger: #E3706E;
            --danger-soft: #3A1A1B;
            --shadow: 0 10px 30px rgba(0, 0, 0, 0.4);
            --shadow-lg: 0 25px 70px rgba(0, 0, 0, 0.5);
            --shadow-sm: 0 2px 10px rgba(0, 0, 0, 0.3);
        }

        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body {
            background:
                radial-gradient(1100px 500px at 100% -10%, var(--bg-grad-2), transparent),
                radial-gradient(1100px 500px at -10% 10%, var(--bg-grad-1), transparent),
                var(--bg);
            font-family: 'Inter', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: var(--text);
            min-height: 100vh;
            transition: background-color .3s ease, color .3s ease;
        }
        h1, h2, h3, h4, h5, .brand-word { font-family: 'Fraunces', Georgia, serif; }
        .mono { font-family: 'JetBrains Mono', monospace; letter-spacing: .02em; }

        /* ---------- Top bar ---------- */
        .top-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 20px 0;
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
            flex-shrink: 0;
        }
        .brand-word { font-weight: 600; font-size: 1.15rem; color: var(--text); }
        .brand-sub {
            font-size: .68rem;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: .12em;
        }
        .theme-toggle {
            width: 42px; height: 42px;
            border-radius: 50%;
            border: 1px solid var(--border);
            background: var(--surface);
            color: var(--text);
            box-shadow: var(--shadow-sm);
            display: flex; align-items: center; justify-content: center;
            cursor: pointer;
        }
        .theme-toggle:hover { transform: translateY(-2px); box-shadow: var(--shadow); }

        /* ---------- Hero ---------- */
        .hero {
            padding: 50px 0 30px;
            text-align: center;
        }
        .hero-eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: var(--surface);
            border: 1px solid var(--border);
            padding: 6px 16px;
            border-radius: 999px;
            font-size: .78rem;
            color: var(--text-muted);
            box-shadow: var(--shadow-sm);
            margin-bottom: 22px;
        }
        .hero-eyebrow .dot {
            width: 7px; height: 7px; border-radius: 50%;
            background: var(--success);
            box-shadow: 0 0 0 4px var(--success-soft);
        }
        .hero h1 {
            font-size: clamp(2rem, 5vw, 3.1rem);
            font-weight: 700;
            line-height: 1.12;
            margin-bottom: 16px;
        }
        .hero h1 .accent-text { color: var(--primary); }
        .hero p.lead {
            color: var(--text-muted);
            font-size: 1.1rem;
            max-width: 620px;
            margin: 0 auto 8px;
        }
        .hero .sub-lead {
            color: var(--text-muted);
            font-size: .85rem;
        }

        /* ---------- Role cards ---------- */
        .role-section { padding: 30px 0 10px; }
        .role-card {
            text-decoration: none;
            color: inherit;
            display: block;
            height: 100%;
        }
        .role-card .card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 18px;
            box-shadow: var(--shadow-sm);
            height: 100%;
            transition: transform .28s ease, box-shadow .28s ease, border-color .28s ease;
            position: relative;
            overflow: hidden;
        }
        .role-card .card::before {
            content: "";
            position: absolute;
            inset: 0 0 auto 0;
            height: 4px;
        }
        .role-card.student .card::before { background: linear-gradient(90deg, var(--student), var(--student-2)); }
        .role-card.teacher .card::before { background: linear-gradient(90deg, var(--teacher), var(--teacher-2)); }
        .role-card.admin .card::before   { background: linear-gradient(90deg, var(--admin), var(--admin-2)); }
        .role-card.viewer .card::before  { background: linear-gradient(90deg, var(--viewer), var(--viewer-2)); }
        .role-card.hod .card::before     { background: linear-gradient(90deg, var(--hod), var(--hod-2)); }
        .role-card.dean .card::before    { background: linear-gradient(90deg, var(--dean), var(--dean-2)); }

        .role-card:hover .card {
            transform: translateY(-8px);
            box-shadow: var(--shadow-lg);
        }
        .role-card .card-body { padding: 34px 22px; text-align: center; }
        .role-icon {
            width: 68px; height: 68px;
            border-radius: 18px;
            display: flex; align-items: center; justify-content: center;
            margin: 0 auto 18px;
            font-size: 28px;
            color: #fff;
        }
        .role-card.student .role-icon { background: linear-gradient(135deg, var(--student), var(--student-2)); }
        .role-card.teacher .role-icon { background: linear-gradient(135deg, var(--teacher), var(--teacher-2)); }
        .role-card.admin .role-icon   { background: linear-gradient(135deg, var(--admin), var(--admin-2)); }
        .role-card.viewer .role-icon  { background: linear-gradient(135deg, var(--viewer), var(--viewer-2)); }
        .role-card.hod .role-icon     { background: linear-gradient(135deg, var(--hod), var(--hod-2)); }
        .role-card.dean .role-icon    { background: linear-gradient(135deg, var(--dean), var(--dean-2)); }

        .role-card .card-body h5 { font-weight: 600; margin-bottom: 8px; font-size: 1.15rem; }
        .role-card .card-body p { color: var(--text-muted); margin-bottom: 14px; font-size: .89rem; }
        .role-enter {
            font-size: .78rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .role-card.student .role-enter { color: var(--student); }
        .role-card.teacher .role-enter { color: var(--teacher); }
        .role-card.admin .role-enter   { color: var(--admin); }
        .role-card.viewer .role-enter  { color: var(--viewer); }
        .role-card.hod .role-enter     { color: var(--hod); }
        .role-card.dean .role-enter    { color: var(--dean); }
        .role-card:hover .role-enter i { transform: translateX(4px); }
        .role-enter i { transition: transform .2s ease; }

        /* ---------- Feature strip ---------- */
        .feature-section { padding: 50px 0; }
        .feature-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 24px 20px;
            height: 100%;
            box-shadow: var(--shadow-sm);
        }
        .feature-icon {
            width: 46px; height: 46px;
            border-radius: 12px;
            display: flex; align-items: center; justify-content: center;
            margin-bottom: 14px;
            font-size: 1.15rem;
        }
        .feature-card h6 { font-weight: 600; margin-bottom: 6px; font-family: 'Fraunces', serif; }
        .feature-card p { color: var(--text-muted); font-size: .85rem; margin-bottom: 0; }

        /* ---------- How it works ---------- */
        .steps-section { padding: 30px 0 50px; }
        .step {
            display: flex;
            gap: 16px;
            padding: 18px 0;
            border-bottom: 1px solid var(--border);
        }
        .step:last-child { border-bottom: none; }
        .step-num {
            font-family: 'Fraunces', serif;
            font-weight: 700;
            font-size: 1.3rem;
            color: var(--accent);
            width: 34px;
            flex-shrink: 0;
        }
        .step h6 { font-weight: 600; margin-bottom: 3px; }
        .step p { color: var(--text-muted); font-size: .85rem; margin-bottom: 0; }

        /* ---------- Live-status strip ---------- */
        .status-strip {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 18px 26px;
            display: flex;
            flex-wrap: wrap;
            gap: 18px;
            align-items: center;
            justify-content: space-between;
            box-shadow: var(--shadow-sm);
            margin-bottom: 45px;
        }
        .status-strip .item { display: flex; align-items: center; gap: 8px; font-size: .84rem; color: var(--text-muted); }
        .status-strip .item .val { color: var(--text); font-weight: 700; }
        .pulse {
            width: 9px; height: 9px; border-radius: 50%;
            background: var(--success);
            box-shadow: 0 0 0 0 var(--success);
            animation: pulse 1.8s infinite;
        }
        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(30,138,94,0.5); }
            70% { box-shadow: 0 0 0 8px rgba(30,138,94,0); }
            100% { box-shadow: 0 0 0 0 rgba(30,138,94,0); }
        }

        /* ---------- Footer ---------- */
        .site-footer {
            margin-top: 60px;
            border-top: 1px solid var(--border);
            padding: 56px 0 0;
        }
        .footer-brand-row { display: flex; align-items: center; gap: 12px; margin-bottom: 14px; }
        .footer-seal {
            width: 44px; height: 44px; border-radius: 12px;
            display: flex; align-items: center; justify-content: center;
            background: linear-gradient(135deg, var(--primary), var(--primary-2));
            color: #fff; font-size: 18px;
        }
        .footer-about p { color: var(--text-muted); font-size: .88rem; max-width: 320px; line-height: 1.6; }
        .footer-col h6 {
            font-family: 'Inter', sans-serif;
            font-size: .78rem;
            text-transform: uppercase;
            letter-spacing: .1em;
            font-weight: 700;
            color: var(--text);
            margin-bottom: 16px;
        }
        .footer-col ul { list-style: none; padding: 0; margin: 0; }
        .footer-col ul li { margin-bottom: 10px; }
        .footer-col ul li a {
            color: var(--text-muted);
            text-decoration: none;
            font-size: .87rem;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: color .2s ease, transform .2s ease;
        }
        .footer-col ul li a i { width: 14px; font-size: .78rem; opacity: .8; }
        .footer-col ul li a:hover { color: var(--primary); transform: translateX(3px); }
        .footer-contact li { color: var(--text-muted); font-size: .87rem; display: flex; gap: 8px; align-items: flex-start; margin-bottom: 12px; }
        .footer-contact li i { color: var(--primary); margin-top: 3px; }
        .footer-socials { display: flex; gap: 10px; margin-top: 18px; }
        .footer-socials a {
            width: 36px; height: 36px; border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            background: var(--surface-alt);
            color: var(--text-muted);
            border: 1px solid var(--border);
            transition: all .2s ease;
        }
        .footer-socials a:hover { background: var(--primary); color: #fff; border-color: var(--primary); transform: translateY(-3px); }
        .footer-badges-row { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 6px; }
        .footer-badges-row .badge {
            font-weight: 600;
            padding: .5em .85em;
            border-radius: 8px;
        }
        .footer-bottom {
            margin-top: 44px;
            padding: 20px 0 26px;
            border-top: 1px solid var(--border);
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            align-items: center;
            justify-content: space-between;
            color: var(--text-muted);
            font-size: .82rem;
        }
        .footer-bottom .bottom-links { display: flex; gap: 18px; }
        .footer-bottom .bottom-links a { color: var(--text-muted); text-decoration: none; }
        .footer-bottom .bottom-links a:hover { color: var(--primary); }
        @media (max-width: 767px) {
            .footer-col { margin-top: 28px; }
        }

        /* reveal animation */
        .reveal {
            opacity: 0;
            transform: translateY(16px);
            animation: reveal .6s ease forwards;
        }
        @keyframes reveal { to { opacity: 1; transform: translateY(0); } }

        @media (max-width: 576px) {
            .brand-sub { display: none; }
            .status-strip { justify-content: center; text-align: center; }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="top-bar">
            <div class="d-flex align-items-center gap-2">
                <span class="seal"><i class="fas fa-graduation-cap"></i></span>
                <span class="d-flex flex-column lh-1">
                    <span class="brand-word"><?php echo APP_NAME; ?></span>
                    <span class="brand-sub">Attendance Platform</span>
                </span>
            </div>
            <button type="button" class="theme-toggle" id="themeToggle" title="Toggle light / dark theme" aria-label="Toggle theme">
                <i class="fas fa-moon" id="themeIcon"></i>
            </button>
        </div>

        <!-- Hero -->
        <section class="hero reveal">
            <div class="hero-eyebrow"><span class="dot"></span> Works fully offline over a local Wi-Fi hotspot</div>
            <h1>Smart attendance,<br><span class="accent-text">without the guesswork.</span></h1>
            <p class="lead">One platform for students, teachers, and admins to mark, monitor, and manage attendance in real time &mdash; QR codes, session codes, and device binding built in.</p>
            <p class="sub-lead"><?php echo APP_NAME; ?> &middot; No internet required in the classroom</p>
        </section>

        <!-- Live status strip -->
        <div class="status-strip reveal" style="animation-delay:.05s;">
            <div class="item"><span class="pulse"></span> <span class="val">Live</span>&nbsp;session tracking</div>
            <div class="item"><i class="fas fa-wifi"></i> <span class="val">Offline-first</span>&nbsp;local network</div>
            <div class="item"><i class="fas fa-shield-halved"></i> <span class="val">1 device</span>&nbsp;per student</div>
            <div class="item"><i class="fas fa-bolt"></i> <span class="val">Instant</span>&nbsp;QR check-in</div>
        </div>

        <!-- Role selection -->
        <section class="role-section reveal" style="animation-delay:.1s;">
            <h4 class="text-center mb-4">Select your role to continue</h4>
            <div class="row g-4">
                <div class="col-6 col-md-4">
                    <a href="student/login.php" class="role-card student">
                        <div class="card">
                            <div class="card-body">
                                <div class="role-icon"><i class="fas fa-user-graduate"></i></div>
                                <h5>Student</h5>
                                <p>Mark attendance and view your history</p>
                                <span class="role-enter">Login as student <i class="fas fa-arrow-right"></i></span>
                            </div>
                        </div>
                    </a>
                </div>
                <div class="col-6 col-md-4">
                    <a href="teacher/login.php" class="role-card teacher">
                        <div class="card">
                            <div class="card-body">
                                <div class="role-icon"><i class="fas fa-chalkboard-teacher"></i></div>
                                <h5>Teacher</h5>
                                <p>Manage classes and run live sessions</p>
                                <span class="role-enter">Login as teacher <i class="fas fa-arrow-right"></i></span>
                            </div>
                        </div>
                    </a>
                </div>
                <div class="col-6 col-md-4">
                    <a href="viewer/login.php" class="role-card hod">
                        <div class="card">
                            <div class="card-body">
                                <div class="role-icon"><i class="fas fa-user-tie"></i></div>
                                <h5>HOD</h5>
                                <p>Manage teachers, subjects &amp; department timetable</p>
                                <span class="role-enter">Login as HOD <i class="fas fa-arrow-right"></i></span>
                            </div>
                        </div>
                    </a>
                </div>
                <div class="col-6 col-md-4">
                    <a href="viewer/login.php" class="role-card dean">
                        <div class="card">
                            <div class="card-body">
                                <div class="role-icon"><i class="fas fa-user-graduate"></i></div>
                                <h5>Dean</h5>
                                <p>Assign and manage HODs across your faculty</p>
                                <span class="role-enter">Login as Dean <i class="fas fa-arrow-right"></i></span>
                            </div>
                        </div>
                    </a>
                </div>
                <div class="col-6 col-md-4">
                    <a href="admin/login.php" class="role-card admin">
                        <div class="card">
                            <div class="card-body">
                                <div class="role-icon"><i class="fas fa-user-shield"></i></div>
                                <h5>Admin</h5>
                                <p>Manage the system, users, and reports</p>
                                <span class="role-enter">Login as admin <i class="fas fa-arrow-right"></i></span>
                            </div>
                        </div>
                    </a>
                </div>
                <div class="col-6 col-md-4">
                    <a href="viewer/login.php" class="role-card viewer">
                        <div class="card">
                            <div class="card-body">
                                <div class="role-icon"><i class="fas fa-user-shield"></i></div>
                                <h5>VC</h5>
                                <p>Read-only view of university-wide attendance</p>
                                <span class="role-enter">Login as viewer <i class="fas fa-arrow-right"></i></span>
                            </div>
                        </div>
                    </a>
                </div>
            </div>
        </section>

        <!-- Features -->
        <section class="feature-section reveal" style="animation-delay:.15s;">
            <div class="section-label text-center text-muted mb-1" style="font-size:.72rem; text-transform:uppercase; letter-spacing:.14em;">Built for the classroom</div>
            <h4 class="text-center mb-4">Everything attendance needs, in one place</h4>
            <div class="row g-3">
                <div class="col-6 col-md-3">
                    <div class="feature-card">
                        <div class="feature-icon" style="background: var(--success-soft); color: var(--success);"><i class="fas fa-qrcode"></i></div>
                        <h6>QR Code Check-in</h6>
                        <p>Students scan a live session QR to mark attendance instantly.</p>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="feature-card">
                        <div class="feature-icon" style="background: var(--info-soft); color: var(--info);"><i class="fas fa-shield-halved"></i></div>
                        <h6>Device Binding</h6>
                        <p>Each student is tied to one registered device to prevent proxy check-ins.</p>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="feature-card">
                        <div class="feature-icon" style="background: var(--warning-soft); color: var(--warning);"><i class="fas fa-satellite-dish"></i></div>
                        <h6>Live Attendance</h6>
                        <p>Teachers watch check-ins arrive in real time as the session runs.</p>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="feature-card">
                        <div class="feature-icon" style="background: var(--danger-soft); color: var(--danger);"><i class="fas fa-file-excel"></i></div>
                        <h6>Export to Excel</h6>
                        <p>Download attendance reports for any session or date range.</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- How it works -->
        <section class="steps-section reveal" style="animation-delay:.2s;">
            <div class="row g-4">
                <div class="col-md-6">
                    <h4 class="mb-3">How a session works</h4>
                    <div class="step">
                        <div class="step-num">01</div>
                        <div>
                            <h6>Teacher starts a session</h6>
                            <p>A subject, batch, and section are selected and a session code or QR is generated.</p>
                        </div>
                    </div>
                    <div class="step">
                        <div class="step-num">02</div>
                        <div>
                            <h6>Students check in</h6>
                            <p>Scan the QR, or type the 4-digit code if the camera isn't available.</p>
                        </div>
                    </div>
                    <div class="step">
                        <div class="step-num">03</div>
                        <div>
                            <h6>Attendance is recorded live</h6>
                            <p>The teacher sees each check-in appear as students mark in.</p>
                        </div>
                    </div>
                    <div class="step">
                        <div class="step-num">04</div>
                        <div>
                            <h6>Reports export in one click</h6>
                            <p>Session and range reports are ready to download as Excel files.</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <h4 class="mb-3">Why offline-first matters</h4>
                    <div class="step">
                        <div class="step-num"><i class="fas fa-wifi" style="font-size:1rem;"></i></div>
                        <div>
                            <h6>No internet dependency</h6>
                            <p>Runs entirely over the teacher's local Wi-Fi hotspot &mdash; no data plan needed.</p>
                        </div>
                    </div>
                    <div class="step">
                        <div class="step-num"><i class="fas fa-bolt" style="font-size:1rem;"></i></div>
                        <div>
                            <h6>Fast even in large classes</h6>
                            <p>QR and code entry are built to keep check-in under a couple of seconds per student.</p>
                        </div>
                    </div>
                    <div class="step">
                        <div class="step-num"><i class="fas fa-lock" style="font-size:1rem;"></i></div>
                        <div>
                            <h6>Harder to fake</h6>
                            <p>Device binding and time-bound sessions cut down on buddy check-ins.</p>
                        </div>
                    </div>
                    <div class="step">
                        <div class="step-num"><i class="fas fa-chart-line" style="font-size:1rem;"></i></div>
                        <div>
                            <h6>Clear records for everyone</h6>
                            <p>Students, teachers, and admins each get the view relevant to them.</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Footer -->
        <footer class="site-footer reveal" style="animation-delay:.25s;">
            <div class="row g-4">
                <div class="col-lg-4 col-md-12">
                    <div class="footer-brand-row">
                        <div class="footer-seal"><i class="fas fa-clipboard-check"></i></div>
                        <div>
                            <div style="font-weight:700; font-size:1.05rem;"><?php echo APP_NAME; ?></div>
                            <div class="text-muted" style="font-size:.78rem;">Smart Attendance Management System</div>
                        </div>
                    </div>
                    <div class="footer-about">
                        <p>A complete attendance ecosystem for universities &mdash; QR-based sessions, device binding,
                        real-time reports, and dedicated dashboards for students, teachers, HODs, Deans, VC and admins,
                        all working together on one platform.</p>
                    </div>
                    <div class="footer-badges-row">
                        <span class="badge bg-success">QR Code</span>
                        <span class="badge bg-info">Device Binding</span>
                        <span class="badge bg-warning text-dark">Live Attendance</span>
                        <span class="badge bg-danger">Export Excel</span>
                    </div>
                    <div class="footer-socials">
                        <a href="#" title="Facebook"><i class="fab fa-facebook-f"></i></a>
                        <a href="#" title="Twitter / X"><i class="fab fa-x-twitter"></i></a>
                        <a href="#" title="LinkedIn"><i class="fab fa-linkedin-in"></i></a>
                        <a href="#" title="Instagram"><i class="fab fa-instagram"></i></a>
                    </div>
                </div>

                <div class="col-6 col-md-3 col-lg-2 footer-col">
                    <h6>Login Portals</h6>
                    <ul>
                        <li><a href="student/login.php"><i class="fas fa-user-graduate"></i> Student</a></li>
                        <li><a href="teacher/login.php"><i class="fas fa-chalkboard-teacher"></i> Teacher</a></li>
                        <li><a href="viewer/login.php"><i class="fas fa-user-tie"></i> HOD</a></li>
                        <li><a href="viewer/login.php"><i class="fas fa-user-graduate"></i> Dean</a></li>
                        <li><a href="admin/login.php"><i class="fas fa-user-shield"></i> Admin</a></li>
                        <li><a href="viewer/login.php"><i class="fas fa-eye"></i> VC (Read-only)</a></li>
                    </ul>
                </div>

                <div class="col-6 col-md-3 col-lg-2 footer-col">
                    <h6>Features</h6>
                    <ul>
                        <li><a href="#"><i class="fas fa-qrcode"></i> QR Attendance</a></li>
                        <li><a href="#"><i class="fas fa-calendar-alt"></i> Weekly Timetable</a></li>
                        <li><a href="#"><i class="fas fa-chart-bar"></i> Attendance Reports</a></li>
                        <li><a href="#"><i class="fas fa-book"></i> Subject &amp; Books</a></li>
                        <li><a href="#"><i class="fas fa-bell"></i> Notifications</a></li>
                    </ul>
                </div>

                <div class="col-md-6 col-lg-3 footer-col">
                    <h6>Contact</h6>
                    <ul class="footer-contact">
                        <li><i class="fas fa-envelope"></i> support@<?php echo strtolower(str_replace(' ', '', APP_NAME)); ?>.edu</li>
                        <li><i class="fas fa-phone"></i> +92 300 0000000</li>
                        <li><i class="fas fa-location-dot"></i> University Campus, Admin Block, Room 12</li>
                    </ul>
                </div>
            </div>

            <div class="footer-bottom">
                <div>&copy; <?php echo date('Y'); ?> <?php echo APP_NAME; ?>. All rights reserved.</div>
                <div class="bottom-links">
                    <a href="#"><i class="fas fa-info-circle"></i> Works offline over the teacher's Wi-Fi hotspot</a>
                </div>
            </div>
        </footer>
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
</body>
</html>