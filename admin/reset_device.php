<?php
// admin/reset_device.php - Reset device for a student
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    redirect('../index.php');
}

$db = getDB();
$message = '';
$message_type = '';

// Reset device for a student
if (isset($_GET['reset']) && isset($_GET['student_id'])) {
    $student_id = intval($_GET['student_id']);
    
    // Get student info for message
    $student_info = $db->prepare("SELECT full_name FROM students WHERE student_id = ?");
    $student_info->bind_param("i", $student_id);
    $student_info->execute();
    $student = $student_info->get_result()->fetch_assoc();
    
    // Delete device binding
    $delete = $db->prepare("DELETE FROM student_devices WHERE student_id = ?");
    $delete->bind_param("i", $student_id);
    
    if ($delete->execute()) {
        $message = "✅ Device reset successfully for " . $student['full_name'] . "! They can now login from any device.";
        $message_type = "success";
    } else {
        $message = "❌ Failed to reset device: " . $db->error;
        $message_type = "danger";
    }
}

// Get all students with device info
$students_query = "SELECT s.*, sd.device_identifier, sd.device_name, sd.last_used, sd.registered_at
                   FROM students s
                   LEFT JOIN student_devices sd ON s.student_id = sd.student_id
                   ORDER BY s.student_id DESC";
$students = $db->query($students_query);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Device - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <style>
        :root {
            --navy-900: #0f1b33;
            --navy-800: #16233f;
            --navy-700: #1f2f52;
            --accent: #2f6fed;
            --accent-dark: #1f4fb8;
            --slate-100: #f4f6fa;
            --slate-200: #e7eaf1;
            --slate-500: #6b7688;
            --slate-700: #3c4657;
            --success: #1f9d55;
            --success-dark: #167a42;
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

        .navbar.official .navbar-brand i { color: var(--accent); }

        .navbar.official .btn-back {
            background-color: rgba(255,255,255,0.08);
            border: 1px solid rgba(255,255,255,0.35);
            color: #fff;
            font-weight: 500;
            transition: all .2s ease;
        }

        .navbar.official .btn-back:hover {
            background-color: #fff;
            color: var(--navy-900);
        }

        .page-wrap { max-width: 1280px; }

        /* ---------- Card ---------- */
        .card.official-card {
            border: 1px solid var(--slate-200);
            border-radius: var(--radius);
            box-shadow: 0 1px 4px rgba(15, 27, 51, 0.05);
        }

        .card.official-card .card-header {
            background-color: var(--navy-800);
            color: #fff;
            border-radius: var(--radius) var(--radius) 0 0 !important;
            border: none;
            padding: .9rem 1.1rem;
        }

        .card.official-card .card-header h5 {
            font-size: .98rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: .5rem;
        }

        .card.official-card .card-body { padding: 1.1rem; }

        /* ---------- Info alert ---------- */
        .alert-info {
            background-color: #eaf2fe;
            color: var(--accent-dark);
            border: 1px solid #d3e4fd;
            border-radius: 8px;
        }

        .alert-info ul { padding-left: 1.4rem; margin-top: .4rem; }
        .alert-info li { margin-bottom: .15rem; }

        .alert-success {
            background-color: #e7f7ee;
            color: var(--success-dark);
            border-color: #c7ecd9;
        }

        .alert-danger {
            background-color: #fbeae8;
            color: var(--danger);
            border-color: #f5d3ce;
        }

        /* ---------- Device status pill ---------- */
        .device-status {
            padding: 4px 12px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            white-space: nowrap;
        }
        .device-status.registered { background: var(--success); color: #fff; }
        .device-status.not-registered { background: var(--danger); color: #fff; }

        .device-id {
            font-family: 'SFMono-Regular', Consolas, monospace;
            font-size: 12px;
            background-color: var(--slate-100);
            padding: 2px 6px;
            border-radius: 5px;
            color: var(--slate-700);
        }

        /* ---------- Table ---------- */
        .table-responsive table thead th {
            background-color: var(--slate-100);
            color: var(--slate-700);
            font-size: .78rem;
            text-transform: uppercase;
            letter-spacing: .4px;
            font-weight: 600;
            border-bottom: 2px solid var(--slate-200);
            white-space: nowrap;
        }

        .table-responsive table td {
            vertical-align: middle;
            font-size: .9rem;
        }

        /* ---------- Buttons ---------- */
        .btn-warning { background-color: var(--warning); border-color: var(--warning); color: #fff; }
        .btn-warning:hover { color: #fff; opacity: .9; }

        /* ---------- Responsive tweaks ---------- */
        @media (max-width: 767.98px) {
            .card.official-card .card-body { padding: .85rem; }
        }

        @media (max-width: 575.98px) {
            .container.page-wrap { padding-left: .85rem; padding-right: .85rem; }
            .table-responsive table td, .table-responsive table th {
                font-size: .82rem;
            }
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark official">
        <div class="container page-wrap">
            <a class="navbar-brand" href="#">
                <i class="fas fa-graduation-cap"></i> <?php echo APP_NAME; ?> <span class="d-none d-sm-inline">&mdash; Admin</span>
            </a>
            <div class="navbar-nav ms-auto">
                <a href="dashboard.php" class="btn btn-back btn-sm">
                    <i class="fas fa-arrow-left me-1"></i> Back to Dashboard
                </a>
            </div>
        </div>
    </nav>
    
    <div class="container page-wrap mt-4 mb-5">
        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                <?php echo $message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <div class="card official-card">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-sync"></i> Reset Student Device</h5>
            </div>
            <div class="card-body">
                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i>
                    <strong>Device Binding Rules:</strong>
                    <ul class="mb-0">
                        <li>✅ One device = One student only</li>
                        <li>✅ Student can ONLY login from their registered device</li>
                        <li>✅ Reset device if student wants to change device</li>
                    </ul>
                </div>
                
                <div class="table-responsive">
                    <table class="table table-striped table-hover">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Student</th>
                                <th>Email</th>
                                <th>Device Status</th>
                                <th>Device ID</th>
                                <th>Registered</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($students && $students->num_rows > 0): ?>
                                <?php while ($student = $students->fetch_assoc()): ?>
                                    <tr>
                                        <td><?php echo $student['student_id']; ?></td>
                                        <td><strong><?php echo htmlspecialchars($student['full_name']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($student['email']); ?></td>
                                        <td>
                                            <?php if ($student['device_identifier']): ?>
                                                <span class="device-status registered">
                                                    <i class="fas fa-check-circle"></i> Registered
                                                </span>
                                            <?php else: ?>
                                                <span class="device-status not-registered">
                                                    <i class="fas fa-times-circle"></i> Not Registered
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($student['device_identifier']): ?>
                                                <code class="device-id">
                                                    <?php echo substr($student['device_identifier'], 0, 15); ?>...
                                                </code>
                                            <?php else: ?>
                                                <span class="text-muted">No device</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($student['registered_at']): ?>
                                                <?php echo date('d/m/Y', strtotime($student['registered_at'])); ?>
                                            <?php else: ?>
                                                Never
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($student['device_identifier']): ?>
                                                <a href="?student_id=<?php echo $student['student_id']; ?>&reset=1" 
                                                   class="btn btn-sm btn-warning"
                                                   onclick="return confirm('⚠️ Reset device for <?php echo $student['full_name']; ?>? They will need to login again from any device to re-register.')">
                                                    <i class="fas fa-sync"></i> Reset
                                                </a>
                                            <?php else: ?>
                                                <span class="text-muted">No device</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7" class="text-center">No students found</td>
                                </tr>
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