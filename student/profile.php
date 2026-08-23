<?php
// student/profile.php - Student Profile
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'student') {
    redirect('../index.php');
}

$student_id = $_SESSION['student_id'];
$db = getDB();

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
$student = $stmt->get_result()->fetch_assoc();

// Get device info
$device_query = "SELECT device_identifier, device_name, last_used, registered_at 
                 FROM student_devices WHERE student_id = ?";
$device_stmt = $db->prepare($device_query);
$device_stmt->bind_param("i", $student_id);
$device_stmt->execute();
$device = $device_stmt->get_result()->fetch_assoc();

// Update profile
$message = '';
$message_type = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $phone = sanitize($_POST['phone'] ?? '');

    if (!empty($_FILES['profile_pic']['name'] ?? '')) {
        $upload = uploadProfilePhoto($_FILES['profile_pic'], 'students', $student_id);
        if ($upload['success']) {
            $pic_stmt = $db->prepare("UPDATE students SET profile_pic = ? WHERE student_id = ?");
            $pic_stmt->bind_param("si", $upload['path'], $student_id);
            $pic_stmt->execute();
        } else {
            $message = $upload['message'];
            $message_type = 'danger';
        }
    }

    $update_query = "UPDATE students SET phone = ? WHERE student_id = ?";
    $update_stmt = $db->prepare($update_query);
    $update_stmt->bind_param("si", $phone, $student_id);
    
    if ($update_stmt->execute()) {
        if (!$message) {
            $message = 'Profile updated successfully!';
            $message_type = 'success';
        }
        // Refresh data
        $stmt->execute();
        $student = $stmt->get_result()->fetch_assoc();
    } elseif (!$message) {
        $message = 'Failed to update profile.';
        $message_type = 'danger';
    }
}

// Change password - Without hashing
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    // Verify current password - plain text comparison
    $pass_query = "SELECT password FROM students WHERE student_id = ?";
    $pass_stmt = $db->prepare($pass_query);
    $pass_stmt->bind_param("i", $student_id);
    $pass_stmt->execute();
    $user_data = $pass_stmt->get_result()->fetch_assoc();
    
    if ($current_password !== $user_data['password']) {
        $message = 'Current password is incorrect.';
        $message_type = 'danger';
    } elseif ($new_password !== $confirm_password) {
        $message = 'New passwords do not match.';
        $message_type = 'danger';
    } elseif (strlen($new_password) < 6) {
        $message = 'New password must be at least 6 characters.';
        $message_type = 'danger';
    } else {
        // Update with plain text password
        $update_query = "UPDATE students SET password = ? WHERE student_id = ?";
        $update_stmt = $db->prepare($update_query);
        $update_stmt->bind_param("si", $new_password, $student_id);
        
        if ($update_stmt->execute()) {
            $message = 'Password changed successfully!';
            $message_type = 'success';
        } else {
            $message = 'Failed to change password.';
            $message_type = 'danger';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - <?php echo APP_NAME; ?></title>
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
            --info: #2470B8;
            --info-soft: #E4F0FB;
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
            --info: #5B9AD9;
            --info-soft: #16283A;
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
        .brand-word { font-weight: 600; font-size: 1.25rem; color: #fff; letter-spacing: .01em; }
        .brand-sub { font-size: .72rem; color: rgba(255,255,255,0.75); text-transform: uppercase; letter-spacing: .12em; }

        .theme-toggle {
            width: 40px; height: 40px;
            border-radius: 50%;
            border: 1px solid rgba(255,255,255,0.35);
            background: rgba(255,255,255,0.08);
            color: #fff;
            display: flex; align-items: center; justify-content: center;
            cursor: pointer;
        }
        .theme-toggle:hover { background: rgba(255,255,255,0.18); }

        .btn-header-solid { background: #fff; color: var(--primary); border: none; font-weight: 600; }
        .btn-header-solid:hover { background: var(--accent-soft); color: var(--primary); }

        /* ---------- Cards ---------- */
        .card {
            background: var(--surface);
            border-radius: 16px;
            border: 1px solid var(--border);
            box-shadow: var(--shadow-sm);
        }
        .card-header {
            background: linear-gradient(120deg, var(--primary) 0%, var(--primary-2) 100%) !important;
            border: none;
            border-radius: 16px 16px 0 0 !important;
            color: #fff;
        }
        .card-header h5 { font-family: 'Fraunces', serif; font-weight: 600; margin: 0; }

        .form-label { font-size: .8rem; font-weight: 600; color: var(--text-muted); text-transform: uppercase; letter-spacing: .04em; }
        .form-control {
            border-radius: 10px;
            border: 1.5px solid var(--border);
            padding: 11px 14px;
            background: var(--surface-alt);
            color: var(--text);
        }
        .form-control:focus {
            border-color: var(--primary);
            background: var(--surface);
            box-shadow: 0 0 0 0.2rem rgba(30, 58, 109, 0.15);
            color: var(--text);
        }
        .form-control:disabled {
            background: var(--surface-alt);
            color: var(--text-muted);
            opacity: 1;
        }

        .btn { border-radius: 10px; font-weight: 600; }
        .btn-primary {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-2) 100%);
            border: none;
        }
        .btn-primary:hover { transform: translateY(-1px); box-shadow: 0 8px 20px rgba(30,58,109,0.3); }
        .btn-warning {
            background: linear-gradient(135deg, var(--warning) 0%, #d9a441 100%);
            border: none;
            color: #1e293b;
        }
        .btn-warning:hover { transform: translateY(-1px); box-shadow: 0 8px 20px rgba(184,134,11,0.3); color: #1e293b; }

        .alert { border-radius: 12px; }
        .alert-success { background: var(--success-soft); border: 1px solid var(--success); color: var(--text); }
        .alert-danger { background: var(--danger-soft); border: 1px solid var(--danger); color: var(--text); }
        .alert-info { background: var(--info-soft); border: 1px solid var(--info); color: var(--text); }

        /* ---------- Device info ---------- */
        .device-row {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px dashed var(--border);
            font-size: .92rem;
        }
        .device-row:last-of-type { border-bottom: none; }
        .device-row .label { color: var(--text-muted); font-size: .78rem; text-transform: uppercase; letter-spacing: .06em; }
        .device-row .value { font-weight: 600; color: var(--text); text-align: right; }

        .no-device {
            color: var(--text-muted);
            font-size: .92rem;
            padding: 8px 0;
        }
    </style>
</head>
<body>
    <nav class="app-header navbar navbar-expand-lg navbar-dark">
        <div class="container position-relative" style="z-index:1;">
            <a class="navbar-brand d-flex align-items-center gap-2" href="#">
                <span class="seal">A</span>
                <span class="d-flex flex-column lh-1">
                    <span class="brand-word"><?php echo APP_NAME; ?></span>
                    <span class="brand-sub">My Profile</span>
                </span>
            </a>
            <div class="d-flex align-items-center gap-2 ms-auto">
                <button type="button" class="theme-toggle" id="themeToggle" title="Toggle light / dark theme" aria-label="Toggle theme">
                    <i class="fas fa-moon" id="themeIcon"></i>
                </button>
                <a href="dashboard.php" class="btn btn-header-solid btn-sm">
                    <i class="fas fa-arrow-left"></i> Back to Dashboard
                </a>
            </div>
        </div>
    </nav>
    
    <div class="container mt-4 mb-5">
        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                <?php echo $message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <div class="row g-4">
            <div class="col-md-4">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-user"></i> Profile</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" enctype="multipart/form-data">
                            <div class="mb-3 text-center">
                                <img src="<?php echo !empty($student['profile_pic']) ? '../' . htmlspecialchars($student['profile_pic']) : 'https://ui-avatars.com/api/?name=' . urlencode($student['full_name']) . '&background=1E3A6D&color=fff'; ?>"
                                     alt="Profile photo" class="rounded-circle" style="width:96px;height:96px;object-fit:cover;border:3px solid var(--border);">
                            </div>
                            <div class="mb-3">
                                <label for="profile_pic" class="form-label">Profile Photo</label>
                                <input type="file" class="form-control" id="profile_pic" name="profile_pic" accept="image/jpeg,image/png,image/webp">
                                <div class="form-text">JPG, PNG or WEBP, up to 2MB.</div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Full Name</label>
                                <input type="text" class="form-control" value="<?php echo htmlspecialchars($student['full_name']); ?>" disabled>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Roll Number</label>
                                <input type="text" class="form-control" value="<?php echo htmlspecialchars($student['roll_number']); ?>" disabled>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Email</label>
                                <input type="email" class="form-control" value="<?php echo htmlspecialchars($student['email']); ?>" disabled>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Department</label>
                                <input type="text" class="form-control" value="<?php echo htmlspecialchars($student['department_name'] ?? 'N/A'); ?>" disabled>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Batch</label>
                                <input type="text" class="form-control" value="<?php echo htmlspecialchars($student['batch_year'] ?? 'N/A'); ?>" disabled>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Semester</label>
                                <input type="text" class="form-control" value="<?php echo htmlspecialchars($student['semester_name'] ?? 'N/A'); ?>" disabled>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Section</label>
                                <input type="text" class="form-control" value="<?php echo htmlspecialchars($student['section_name'] ?? 'N/A'); ?>" disabled>
                            </div>
                            <div class="mb-3">
                                <label for="phone" class="form-label">Phone Number</label>
                                <input type="tel" class="form-control" id="phone" name="phone" value="<?php echo htmlspecialchars($student['phone'] ?? ''); ?>">
                            </div>
                            <button type="submit" name="update_profile" class="btn btn-primary w-100">Update Profile</button>
                        </form>
                    </div>
                </div>
            </div>
            
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-lock"></i> Change Password</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <div class="mb-3">
                                <label for="current_password" class="form-label">Current Password</label>
                                <input type="password" class="form-control" id="current_password" name="current_password" required>
                            </div>
                            <div class="mb-3">
                                <label for="new_password" class="form-label">New Password</label>
                                <input type="password" class="form-control" id="new_password" name="new_password" required>
                            </div>
                            <div class="mb-3">
                                <label for="confirm_password" class="form-label">Confirm New Password</label>
                                <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                            </div>
                            <button type="submit" name="change_password" class="btn btn-warning">Change Password</button>
                        </form>
                    </div>
                </div>
                
                <div class="card mt-4">
                    <div class="card-header">
                        <h5><i class="fas fa-laptop"></i> Device Information</h5>
                    </div>
                    <div class="card-body">
                        <?php if ($device): ?>
                            <div class="device-row">
                                <span class="label">Device ID</span>
                                <span class="value mono" style="font-size:.85rem;"><?php echo htmlspecialchars($device['device_identifier']); ?></span>
                            </div>
                            <div class="device-row">
                                <span class="label">Registered</span>
                                <span class="value"><?php echo date('d/m/Y h:i A', strtotime($device['registered_at'])); ?></span>
                            </div>
                            <div class="device-row">
                                <span class="label">Last Used</span>
                                <span class="value"><?php echo date('d/m/Y h:i A', strtotime($device['last_used'])); ?></span>
                            </div>
                        <?php else: ?>
                            <p class="no-device">No device registered</p>
                        <?php endif; ?>
                        <div class="alert alert-info mt-3 mb-0">
                            <i class="fas fa-info-circle"></i> You are currently logged in from a single device. To use a different device, please contact admin.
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