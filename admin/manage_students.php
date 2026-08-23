<?php
// admin/manage_students.php - With force logout option
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    redirect('../index.php');
}

$db = getDB();

// Handle messages
$message = $_GET['message'] ?? '';
$message_type = $_GET['type'] ?? 'info';

// Get active sessions info
$sessions_query = "SELECT as.*, s.full_name, s.roll_number, s.email, sd.device_identifier 
                   FROM active_sessions as
                   JOIN students s ON as.student_id = s.student_id
                   JOIN student_devices sd ON as.device_id = sd.device_id
                   WHERE as.is_active = 1
                   ORDER BY as.login_time DESC";
$active_sessions = $db->query($sessions_query);

// Get search parameters
$search = $_GET['search'] ?? '';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

// Build query for students
$query = "SELECT s.*, d.department_name, b.batch_year, sem.semester_name, sec.section_name,
          sd.device_identifier, sd.is_active as device_active,
          (SELECT COUNT(*) FROM active_sessions WHERE student_id = s.student_id AND is_active = 1) as active_sessions_count
          FROM students s
          LEFT JOIN departments d ON s.department_id = d.department_id
          LEFT JOIN batches b ON s.batch_id = b.batch_id
          LEFT JOIN semesters sem ON s.semester_id = sem.semester_id
          LEFT JOIN sections sec ON s.section_id = sec.section_id
          LEFT JOIN student_devices sd ON s.student_id = sd.student_id
          WHERE 1=1";

$count_query = "SELECT COUNT(*) as total FROM students s WHERE 1=1";
$params = [];
$types = "";

if ($search) {
    $query .= " AND (s.full_name LIKE ? OR s.roll_number LIKE ? OR s.email LIKE ?)";
    $count_query .= " AND (s.full_name LIKE ? OR s.roll_number LIKE ? OR s.email LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $types .= "sss";
}

$query .= " GROUP BY s.student_id ORDER BY s.created_at DESC LIMIT ? OFFSET ?";
$params[] = $limit;
$params[] = $offset;
$types .= "ii";

// Get total count
$count_stmt = $db->prepare($count_query);
if (!empty($params)) {
    $count_params = array_slice($params, 0, count($params) - 2);
    if (!empty($count_params)) {
        $count_types = substr($types, 0, -2);
        $count_stmt->bind_param($count_types, ...$count_params);
    }
}
$count_stmt->execute();
$total_records = $count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = ceil($total_records / $limit);

// Get students
$stmt = $db->prepare($query);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$students = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Students - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/table.css" rel="stylesheet">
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

        /* ---------- Cards ---------- */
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

        .badge.bg-success { background-color: var(--success) !important; }
        .badge.bg-warning { background-color: var(--warning) !important; color: #fff; }
        .badge.bg-danger  { background-color: var(--danger) !important; }
        .badge.bg-info    { background-color: var(--accent) !important; }
        .badge.bg-secondary { background-color: var(--slate-500) !important; }

        .status-online { color: var(--success); }
        .status-offline { color: #94a3b8; }
        .session-badge { font-size: 11px; padding: 2px 8px; }

        /* ---------- Buttons ---------- */
        .btn-primary { background-color: var(--accent); border-color: var(--accent); }
        .btn-primary:hover { background-color: var(--accent-dark); border-color: var(--accent-dark); }

        .btn-danger { background-color: var(--danger); border-color: var(--danger); }
        .btn-warning { background-color: var(--warning); border-color: var(--warning); color: #fff; }
        .btn-warning:hover { color: #fff; opacity: .9; }

        /* ---------- Search form ---------- */
        .search-form .form-control {
            border-radius: 8px;
            border: 1px solid var(--slate-200);
            padding: .55rem .9rem;
        }

        .search-form .form-control:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 .2rem rgba(47, 111, 237, 0.15);
        }

        .search-form .btn {
            border-radius: 8px;
            font-weight: 500;
        }

        /* ---------- Pagination ---------- */
        .pagination .page-link {
            color: var(--navy-800);
            border-color: var(--slate-200);
        }

        .pagination .page-item.active .page-link {
            background-color: var(--accent);
            border-color: var(--accent);
        }

        .pagination .page-item.disabled .page-link {
            color: var(--slate-500);
        }

        /* ---------- Responsive tweaks ---------- */
        @media (max-width: 767.98px) {
            .card.official-card .card-body { padding: .85rem; }
            .search-form .col-md-2 { margin-top: .5rem; }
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
                <i class="fas fa-graduation-cap"></i> <?php echo APP_NAME; ?>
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
        
        <!-- Active Sessions Overview -->
        <div class="card official-card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-users"></i> Active Sessions</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-sm table-striped">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Roll</th>
                                <th>Device</th>
                                <th>Login Time</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($active_sessions && $active_sessions->num_rows > 0): ?>
                                <?php while ($session = $active_sessions->fetch_assoc()): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($session['full_name']); ?></td>
                                        <td><?php echo htmlspecialchars($session['roll_number']); ?></td>
                                        <td>
                                            <span class="badge bg-info">
                                                <?php echo substr($session['device_identifier'], 0, 12); ?>...
                                            </span>
                                        </td>
                                        <td><?php echo date('d/m/Y h:i A', strtotime($session['login_time'])); ?></td>
                                        <td>
                                            <a href="force_logout.php?student_id=<?php echo $session['student_id']; ?>" 
                                               class="btn btn-sm btn-danger" 
                                               onclick="return confirm('Force logout this student from all devices?')">
                                                <i class="fas fa-power-off"></i> Force Logout
                                            </a>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="text-center">No active sessions</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        
        <!-- All Students -->
        <div class="card official-card">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-list"></i> All Students</h5>
            </div>
            <div class="card-body">
                <form method="GET" class="mb-4 search-form">
                    <div class="row g-2">
                        <div class="col-md-10">
                            <input type="text" class="form-control" name="search" 
                                   placeholder="Search by name, roll number, or email" 
                                   value="<?php echo htmlspecialchars($search); ?>">
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-primary w-100 text-white">
                                <i class="fas fa-search"></i> Search
                            </button>
                        </div>
                    </div>
                </form>
                
                <div class="table-responsive">
                    <table class="table table-striped table-hover">
                        <thead>
                            <tr>
                                <th>Roll</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Status</th>
                                <th>Device</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($students->num_rows > 0): ?>
                                <?php while ($student = $students->fetch_assoc()): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($student['roll_number']); ?></td>
                                        <td><?php echo htmlspecialchars($student['full_name']); ?></td>
                                        <td><?php echo htmlspecialchars($student['email']); ?></td>
                                        <td>
                                            <?php if ($student['is_approved']): ?>
                                                <span class="badge bg-success">Approved</span>
                                            <?php else: ?>
                                                <span class="badge bg-warning">Pending</span>
                                            <?php endif; ?>
                                            <?php if ($student['active_sessions_count'] > 0): ?>
                                                <span class="badge bg-info status-online">
                                                    <i class="fas fa-circle"></i> Online
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($student['device_identifier']): ?>
                                                <span class="badge bg-secondary">
                                                    <?php echo substr($student['device_identifier'], 0, 10); ?>...
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-danger">Not Registered</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($student['active_sessions_count'] > 0): ?>
                                                <a href="force_logout.php?student_id=<?php echo $student['student_id']; ?>" 
                                                   class="btn btn-sm btn-danger" 
                                                   onclick="return confirm('Force logout this student?')">
                                                    <i class="fas fa-power-off"></i> Logout
                                                </a>
                                            <?php endif; ?>
                                            <a href="reset_device.php?student_id=<?php echo $student['student_id']; ?>" 
                                               class="btn btn-sm btn-warning"
                                               onclick="return confirm('Reset device for this student?')">
                                                <i class="fas fa-sync"></i> Reset
                                            </a>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="text-center">No students found</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <?php if ($total_pages > 1): ?>
                    <nav aria-label="Page navigation">
                        <ul class="pagination justify-content-center flex-wrap">
                            <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>">Previous</a>
                            </li>
                            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                    <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>"><?php echo $i; ?></a>
                                </li>
                            <?php endfor; ?>
                            <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>">Next</a>
                            </li>
                        </ul>
                    </nav>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>