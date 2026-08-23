<?php
/**
 * Shared header for the new Phase 2-4 admin pages (AI suite + ERP
 * modules). Expects $pageTitle to be set before include.
 */
if (!isset($pageTitle)) { $pageTitle = 'Admin'; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle); ?> — <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <style>
        body { background: var(--bg, #F5F6FA); }
        .ai-nav-pill { border-radius: 999px; padding: .35rem .9rem; font-size: .82rem; margin: .15rem; display:inline-block; }
        .metric-card { border-radius: 14px; border: 1px solid #e2e5ee; background:#fff; padding: 1.1rem 1.3rem; }
        .risk-Low { color:#0f766e; } .risk-Medium { color:#b45309; } .risk-High { color:#c2410c; } .risk-Critical { color:#be123c; font-weight:700; }
        .badge-open { background:#be123c; } .badge-reviewed{ background:#5B6478; } .badge-confirmed{ background:#c2410c; } .badge-dismissed{ background:#6b7280; }
    </style>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark official">
    <div class="container-fluid px-4">
        <a class="navbar-brand" href="dashboard.php"><i class="fas fa-graduation-cap"></i> <?php echo APP_NAME; ?> <span class="d-none d-sm-inline">— Admin</span></a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#aiNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="aiNav">
            <div class="navbar-nav ms-auto flex-wrap">
                <a class="nav-link text-white" href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a>
                <a class="nav-link text-white" href="ai_dashboard.php"><i class="fas fa-robot"></i> AI Suite</a>
                <a class="nav-link text-white" href="leave_management.php"><i class="fas fa-calendar-minus"></i> Leave</a>
                <a class="nav-link text-white" href="attendance_correction.php"><i class="fas fa-pen"></i> Corrections</a>
                <a class="nav-link text-white" href="attendance_rules.php"><i class="fas fa-gavel"></i> Rules</a>
                <a class="nav-link text-white" href="timetable.php"><i class="fas fa-clock"></i> Timetable</a>
                <a class="nav-link text-white" href="academic_calendar.php"><i class="fas fa-calendar-alt"></i> Calendar</a>
                <a class="nav-link text-white" href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </div>
        </div>
    </div>
</nav>
<div class="container-fluid px-4 mt-4 mb-5">
