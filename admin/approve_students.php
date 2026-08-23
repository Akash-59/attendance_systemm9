<?php
// admin/approve_students.php - Admin Approve Students (with real-time Edit/Update/Delete CRUD)
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    redirect('../index.php');
}

$db = getDB();

/* ==========================================================
   AJAX ENDPOINTS (real-time CRUD - return JSON, exit early)
   ========================================================== */

// UPDATE student (full edit: name, roll, email, phone, dept, batch, semester, section)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_student') {
    header('Content-Type: application/json');

    $student_id     = intval($_POST['student_id'] ?? 0);
    $full_name      = trim($_POST['full_name'] ?? '');
    $email          = trim($_POST['email'] ?? '');
    $roll_number    = trim($_POST['roll_number'] ?? '');
    $phone          = trim($_POST['phone'] ?? '');
    $department_id  = intval($_POST['department_id'] ?? 0);
    $batch_id       = intval($_POST['batch_id'] ?? 0);
    $semester_id    = intval($_POST['semester_id'] ?? 0);
    $section_id     = intval($_POST['section_id'] ?? 0);

    if ($student_id <= 0 || $full_name === '' || $email === '' || $roll_number === '') {
        echo json_encode(['success' => false, 'message' => 'Please fill all required fields.']);
        exit;
    }

    $query = "UPDATE students 
              SET full_name = ?, email = ?, roll_number = ?, phone = ?, 
                  department_id = ?, batch_id = ?, semester_id = ?, section_id = ?
              WHERE student_id = ?";
    $stmt = $db->prepare($query);
    $stmt->bind_param("ssssiiiii", $full_name, $email, $roll_number, $phone,
                       $department_id, $batch_id, $semester_id, $section_id, $student_id);

    if ($stmt->execute()) {
        // Return the joined display names so the table row can be updated live
        $lookup = $db->prepare("SELECT d.department_name, b.batch_year, sem.semester_name, sec.section_name
                                 FROM students s
                                 LEFT JOIN departments d ON s.department_id = d.department_id
                                 LEFT JOIN batches b ON s.batch_id = b.batch_id
                                 LEFT JOIN semesters sem ON s.semester_id = sem.semester_id
                                 LEFT JOIN sections sec ON s.section_id = sec.section_id
                                 WHERE s.student_id = ?");
        $lookup->bind_param("i", $student_id);
        $lookup->execute();
        $names = $lookup->get_result()->fetch_assoc();

        echo json_encode([
            'success' => true,
            'message' => 'Student updated successfully!',
            'data' => [
                'student_id'      => $student_id,
                'full_name'       => htmlspecialchars($full_name),
                'roll_number'     => htmlspecialchars($roll_number),
                'email'           => htmlspecialchars($email),
                'phone'           => htmlspecialchars($phone),
                'department_name' => htmlspecialchars($names['department_name'] ?? 'N/A'),
                'batch_year'      => htmlspecialchars($names['batch_year'] ?? 'N/A'),
                'semester_name'   => htmlspecialchars($names['semester_name'] ?? 'N/A'),
                'section_name'    => htmlspecialchars($names['section_name'] ?? 'N/A'),
            ]
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to update student.']);
    }
    exit;
}

// DELETE student (works for both pending and approved rows)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_student') {
    header('Content-Type: application/json');

    $student_id = intval($_POST['student_id'] ?? 0);
    if ($student_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid student.']);
        exit;
    }

    $query = "DELETE FROM students WHERE student_id = ?";
    $stmt = $db->prepare($query);
    $stmt->bind_param("i", $student_id);

    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Student deleted successfully!', 'student_id' => $student_id]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to delete student.']);
    }
    exit;
}

/* ==========================================================
   EXISTING APPROVE / REJECT LOGIC (unchanged)
   ========================================================== */

// Approve student
if (isset($_GET['approve']) && is_numeric($_GET['approve'])) {
    $student_id = intval($_GET['approve']);
    
    $query = "UPDATE students SET is_approved = 1, approved_at = NOW() WHERE student_id = ?";
    $stmt = $db->prepare($query);
    $stmt->bind_param("i", $student_id);
    
    if ($stmt->execute()) {
        // Get student info for notification
        $info_query = "SELECT full_name, email, phone FROM students WHERE student_id = ?";
        $info_stmt = $db->prepare($info_query);
        $info_stmt->bind_param("i", $student_id);
        $info_stmt->execute();
        $student = $info_stmt->get_result()->fetch_assoc();
        
        // Create notification for student
        $notify_query = "INSERT INTO notifications (user_type, user_id, title, message) VALUES 
                         ('student', ?, 'Account Approved', 'Your account has been approved by admin. You can now login.')";
        $notify_stmt = $db->prepare($notify_query);
        $notify_stmt->bind_param("i", $student_id);
        $notify_stmt->execute();

        // Send WhatsApp message to student's registered phone number
        $wa_message = "Congratulations " . $student['full_name'] . ", your account has been activated. You can now login successfully.";
        $wa_result = sendWhatsAppMessage($student['phone'] ?? '', $wa_message);
        
        $message = "Student approved successfully!" . ($wa_result['success'] ? ' WhatsApp message sent.' : ' (WhatsApp: ' . $wa_result['message'] . ')');
        $message_type = "success";
    } else {
        $message = "Failed to approve student";
        $message_type = "danger";
    }
}

// Reject/Delete student
if (isset($_GET['reject']) && is_numeric($_GET['reject'])) {
    $student_id = intval($_GET['reject']);

    // Get student info BEFORE deleting, so we can still message them
    $info_query = "SELECT full_name, phone FROM students WHERE student_id = ?";
    $info_stmt = $db->prepare($info_query);
    $info_stmt->bind_param("i", $student_id);
    $info_stmt->execute();
    $student = $info_stmt->get_result()->fetch_assoc();
    
    $query = "DELETE FROM students WHERE student_id = ?";
    $stmt = $db->prepare($query);
    $stmt->bind_param("i", $student_id);
    
    if ($stmt->execute()) {
        // Send WhatsApp decline message to student's registered phone number
        $wa_message = "We are regret to inform u that your data is not complete so try to register again on same or other device.";
        $wa_result = sendWhatsAppMessage($student['phone'] ?? '', $wa_message);

        $message = "Student rejected and removed!" . ($wa_result['success'] ? ' WhatsApp message sent.' : ' (WhatsApp: ' . $wa_result['message'] . ')');
        $message_type = "warning";
    } else {
        $message = "Failed to reject student";
        $message_type = "danger";
    }
}

// Get pending students
$pending_query = "SELECT s.*, d.department_name, b.batch_year, sem.semester_name, sec.section_name 
                  FROM students s
                  LEFT JOIN departments d ON s.department_id = d.department_id
                  LEFT JOIN batches b ON s.batch_id = b.batch_id
                  LEFT JOIN semesters sem ON s.semester_id = sem.semester_id
                  LEFT JOIN sections sec ON s.section_id = sec.section_id
                  WHERE s.is_approved = 0
                  ORDER BY s.created_at DESC";
$pending_students = $db->query($pending_query);

// Get approved students
$approved_query = "SELECT s.*, d.department_name, b.batch_year, sem.semester_name, sec.section_name 
                   FROM students s
                   LEFT JOIN departments d ON s.department_id = d.department_id
                   LEFT JOIN batches b ON s.batch_id = b.batch_id
                   LEFT JOIN semesters sem ON s.semester_id = sem.semester_id
                   LEFT JOIN sections sec ON s.section_id = sec.section_id
                   WHERE s.is_approved = 1
                   ORDER BY s.approved_at DESC";
$approved_students = $db->query($approved_query);

/* ==========================================================
   LOOKUP LISTS (for the Edit modal dropdowns)
   ========================================================== */
$departments_list = [];
$r = $db->query("SELECT department_id, department_name FROM departments ORDER BY department_name");
while ($row = $r->fetch_assoc()) { $departments_list[] = $row; }

$batches_list = [];
$r = $db->query("SELECT batch_id, batch_year FROM batches ORDER BY batch_year DESC");
while ($row = $r->fetch_assoc()) { $batches_list[] = $row; }

$semesters_list = [];
$r = $db->query("SELECT semester_id, semester_name FROM semesters ORDER BY semester_name");
while ($row = $r->fetch_assoc()) { $semesters_list[] = $row; }

$sections_list = [];
$r = $db->query("SELECT section_id, section_name FROM sections ORDER BY section_name");
while ($row = $r->fetch_assoc()) { $sections_list[] = $row; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Approve Students - <?php echo APP_NAME; ?></title>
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

        /* ---------- Cards ---------- */
        .card.official-card {
            border: 1px solid var(--slate-200);
            border-radius: var(--radius);
            box-shadow: 0 1px 4px rgba(15, 27, 51, 0.05);
        }

        .card.official-card .card-header {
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

        .header-pending {
            background: linear-gradient(135deg, var(--warning), #b5720a);
            color: #fff;
        }

        .header-approved {
            background: linear-gradient(135deg, var(--success), var(--success-dark));
            color: #fff;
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
        .btn-success { background-color: var(--success); border-color: var(--success); }
        .btn-success:hover { background-color: var(--success-dark); border-color: var(--success-dark); }
        .btn-danger { background-color: var(--danger); border-color: var(--danger); }
        .btn-info { background-color: var(--accent); border-color: var(--accent); color: #fff; }
        .btn-info:hover { background-color: var(--accent-dark); border-color: var(--accent-dark); color: #fff; }

        .action-cell .btn { margin-bottom: .25rem; }

        /* ---------- Alerts ---------- */
        .alert-success { background-color: #e7f7ee; color: var(--success-dark); border-color: #c7ecd9; }
        .alert-info { background-color: #eaf2fe; color: var(--accent-dark); border-color: #d3e4fd; }
        .alert-warning { background-color: #fdf3e2; color: var(--warning); border-color: #fbe6c2; }
        .alert-danger { background-color: #fbeae8; color: var(--danger); border-color: #f5d3ce; }

        /* ---------- Edit Modal ---------- */
        .modal-content { border-radius: var(--radius); border: none; }
        .modal-header {
            background: linear-gradient(135deg, var(--navy-900), var(--navy-700));
            color: #fff;
            border-radius: var(--radius) var(--radius) 0 0;
        }
        .modal-header .btn-close { filter: invert(1) grayscale(100%) brightness(200%); }
        .modal .form-label { font-size: .8rem; font-weight: 600; color: var(--slate-500); text-transform: uppercase; letter-spacing: .03em; }

        tr.row-flash { animation: flashRow 1.1s ease; }
        @keyframes flashRow {
            0% { background-color: #d7ecff; }
            100% { background-color: transparent; }
        }

        /* ---------- Responsive tweaks ---------- */
        @media (max-width: 767.98px) {
            .card.official-card .card-body { padding: .85rem; }
            .table-responsive table td .btn { margin-bottom: .25rem; }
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
        <div id="ajaxAlertZone">
        <?php if (isset($message)): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                <?php echo $message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        </div>
        
        <!-- Pending Students -->
        <div class="card official-card">
            <div class="card-header header-pending">
                <h5 class="mb-0"><i class="fas fa-clock"></i> Pending Approvals</h5>
            </div>
            <div class="card-body">
                <?php if ($pending_students->num_rows > 0): ?>
                    <div class="mb-3 d-flex align-items-center gap-2">
                        <label for="pendingDeptFilter" class="form-label mb-0">Filter by Department:</label>
                        <select id="pendingDeptFilter" class="form-select form-select-sm" style="max-width:260px;" onchange="filterByDepartment('pendingTable', this.value)">
                            <option value="">All Departments</option>
                            <?php foreach ($departments_list as $d): ?>
                                <option value="<?php echo $d['department_id']; ?>"><?php echo htmlspecialchars($d['department_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-striped table-hover" id="pendingTable">
                            <thead>
                                <tr>
                                    <th>Username</th>
                                    <th>Name</th>
                                    <th>Roll</th>
                                    <th>Email</th>
                                    <th>Department</th>
                                    <th>Batch</th>
                                    <th>Semester</th>
                                    <th>Section</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($student = $pending_students->fetch_assoc()): ?>
                                    <tr data-student-id="<?php echo $student['student_id']; ?>" data-department-id="<?php echo (int) ($student['department_id'] ?? 0); ?>">
                                        <td><?php echo htmlspecialchars($student['username']); ?></td>
                                        <td class="cell-full_name"><?php echo htmlspecialchars($student['full_name']); ?></td>
                                        <td class="cell-roll_number"><?php echo htmlspecialchars($student['roll_number']); ?></td>
                                        <td class="cell-email"><?php echo htmlspecialchars($student['email']); ?></td>
                                        <td class="cell-department_name"><?php echo htmlspecialchars($student['department_name'] ?? 'N/A'); ?></td>
                                        <td class="cell-batch_year"><?php echo htmlspecialchars($student['batch_year'] ?? 'N/A'); ?></td>
                                        <td class="cell-semester_name"><?php echo htmlspecialchars($student['semester_name'] ?? 'N/A'); ?></td>
                                        <td class="cell-section_name"><?php echo htmlspecialchars($student['section_name'] ?? 'N/A'); ?></td>
                                        <td class="action-cell">
                                            <button type="button" class="btn btn-sm btn-primary text-white"
                                                    onclick='openViewModal(<?php echo json_encode([
                                                        "student_id"      => $student["student_id"],
                                                        "username"        => $student["username"],
                                                        "full_name"       => $student["full_name"],
                                                        "father_name"     => $student["father_name"] ?? "",
                                                        "roll_number"     => $student["roll_number"],
                                                        "email"           => $student["email"],
                                                        "phone"           => $student["phone"] ?? "",
                                                        "shift"           => $student["shift"] ?? "",
                                                        "department_name" => $student["department_name"] ?? "N/A",
                                                        "batch_year"      => $student["batch_year"] ?? "N/A",
                                                        "semester_name"   => $student["semester_name"] ?? "N/A",
                                                        "section_name"    => $student["section_name"] ?? "N/A",
                                                        "profile_pic"     => $student["profile_pic"] ?? "",
                                                        "proof_document"  => $student["proof_document"] ?? "",
                                                        "is_approved"     => (int) $student["is_approved"],
                                                    ]); ?>)'>
                                                <i class="fas fa-eye"></i> View
                                            </button>
                                            <a href="?approve=<?php echo $student['student_id']; ?>" 
                                               class="btn btn-sm btn-success text-white" onclick="return confirm('Approve this student?')">
                                                <i class="fas fa-check"></i> Approve
                                            </a>
                                            <a href="?reject=<?php echo $student['student_id']; ?>" 
                                               class="btn btn-sm btn-danger text-white" onclick="return confirm('Reject this student? This will delete the account.')">
                                                <i class="fas fa-times"></i> Reject
                                            </a>
                                            <button type="button" class="btn btn-sm btn-info"
                                                    onclick='openEditModal(<?php echo json_encode([
                                                        "student_id"    => $student["student_id"],
                                                        "full_name"     => $student["full_name"],
                                                        "roll_number"   => $student["roll_number"],
                                                        "email"         => $student["email"],
                                                        "phone"         => $student["phone"] ?? "",
                                                        "department_id" => $student["department_id"],
                                                        "batch_id"      => $student["batch_id"],
                                                        "semester_id"   => $student["semester_id"],
                                                        "section_id"    => $student["section_id"],
                                                    ]); ?>)'>
                                                <i class="fas fa-edit"></i> Edit
                                            </button>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="alert alert-success" id="pendingEmptyMsg">No pending approvals. All students are approved!</div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Approved Students -->
        <div class="card official-card mt-4">
            <div class="card-header header-approved">
                <h5 class="mb-0"><i class="fas fa-check-circle"></i> Approved Students</h5>
            </div>
            <div class="card-body">
                <?php if ($approved_students->num_rows > 0): ?>
                    <div class="mb-3 d-flex align-items-center gap-2">
                        <label for="approvedDeptFilter" class="form-label mb-0">Filter by Department:</label>
                        <select id="approvedDeptFilter" class="form-select form-select-sm" style="max-width:260px;" onchange="filterByDepartment('approvedTable', this.value)">
                            <option value="">All Departments</option>
                            <?php foreach ($departments_list as $d): ?>
                                <option value="<?php echo $d['department_id']; ?>"><?php echo htmlspecialchars($d['department_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-striped table-hover" id="approvedTable">
                            <thead>
                                <tr>
                                    <th>Username</th>
                                    <th>Name</th>
                                    <th>Roll</th>
                                    <th>Email</th>
                                    <th>Department</th>
                                    <th>Batch</th>
                                    <th>Semester</th>
                                    <th>Section</th>
                                    <th>Approved</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($student = $approved_students->fetch_assoc()): ?>
                                    <tr data-student-id="<?php echo $student['student_id']; ?>" data-department-id="<?php echo (int) ($student['department_id'] ?? 0); ?>">
                                        <td><?php echo htmlspecialchars($student['username']); ?></td>
                                        <td class="cell-full_name"><?php echo htmlspecialchars($student['full_name']); ?></td>
                                        <td class="cell-roll_number"><?php echo htmlspecialchars($student['roll_number']); ?></td>
                                        <td class="cell-email"><?php echo htmlspecialchars($student['email']); ?></td>
                                        <td class="cell-department_name"><?php echo htmlspecialchars($student['department_name'] ?? 'N/A'); ?></td>
                                        <td class="cell-batch_year"><?php echo htmlspecialchars($student['batch_year'] ?? 'N/A'); ?></td>
                                        <td class="cell-semester_name"><?php echo htmlspecialchars($student['semester_name'] ?? 'N/A'); ?></td>
                                        <td class="cell-section_name"><?php echo htmlspecialchars($student['section_name'] ?? 'N/A'); ?></td>
                                        <td><?php echo date('d/m/Y', strtotime($student['approved_at'])); ?></td>
                                        <td class="action-cell">
                                            <button type="button" class="btn btn-sm btn-primary text-white"
                                                    onclick='openViewModal(<?php echo json_encode([
                                                        "student_id"      => $student["student_id"],
                                                        "username"        => $student["username"],
                                                        "full_name"       => $student["full_name"],
                                                        "father_name"     => $student["father_name"] ?? "",
                                                        "roll_number"     => $student["roll_number"],
                                                        "email"           => $student["email"],
                                                        "phone"           => $student["phone"] ?? "",
                                                        "shift"           => $student["shift"] ?? "",
                                                        "department_name" => $student["department_name"] ?? "N/A",
                                                        "batch_year"      => $student["batch_year"] ?? "N/A",
                                                        "semester_name"   => $student["semester_name"] ?? "N/A",
                                                        "section_name"    => $student["section_name"] ?? "N/A",
                                                        "profile_pic"     => $student["profile_pic"] ?? "",
                                                        "proof_document"  => $student["proof_document"] ?? "",
                                                        "is_approved"     => (int) $student["is_approved"],
                                                    ]); ?>)'>
                                                <i class="fas fa-eye"></i> View
                                            </button>
                                            <button type="button" class="btn btn-sm btn-info"
                                                    onclick='openEditModal(<?php echo json_encode([
                                                        "student_id"    => $student["student_id"],
                                                        "full_name"     => $student["full_name"],
                                                        "roll_number"   => $student["roll_number"],
                                                        "email"         => $student["email"],
                                                        "phone"         => $student["phone"] ?? "",
                                                        "department_id" => $student["department_id"],
                                                        "batch_id"      => $student["batch_id"],
                                                        "semester_id"   => $student["semester_id"],
                                                        "section_id"    => $student["section_id"],
                                                    ]); ?>)'>
                                                <i class="fas fa-edit"></i> Edit
                                            </button>
                                            <button type="button" class="btn btn-sm btn-danger text-white"
                                                    onclick="deleteStudent(<?php echo $student['student_id']; ?>, this)">
                                                <i class="fas fa-trash"></i> Delete
                                            </button>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="alert alert-info" id="approvedEmptyMsg">No approved students yet.</div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- ================= VIEW MODAL ================= -->
    <div class="modal fade" id="viewStudentModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-id-card"></i> Student Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-4 text-center mb-3">
                            <img id="view_profile_pic" src="" alt="Student photo"
                                 style="width:140px; height:170px; object-fit:cover; border:1px solid var(--slate-200); border-radius:8px; background:var(--slate-100);"
                                 onerror="this.src='';this.alt='No photo uploaded';">
                            <div class="mt-2">
                                <a id="view_proof_link" href="#" target="_blank" class="btn btn-sm btn-outline-secondary w-100">
                                    <i class="fas fa-file-alt"></i> View Proof Document
                                </a>
                            </div>
                        </div>
                        <div class="col-md-8">
                            <table class="table table-sm">
                                <tr><th style="width:40%;">Username</th><td id="view_username"></td></tr>
                                <tr><th>Full Name</th><td id="view_full_name"></td></tr>
                                <tr><th>Father Name</th><td id="view_father_name"></td></tr>
                                <tr><th>Roll Number</th><td id="view_roll_number"></td></tr>
                                <tr><th>Email</th><td id="view_email"></td></tr>
                                <tr><th>Phone (WhatsApp)</th><td id="view_phone"></td></tr>
                                <tr><th>Department</th><td id="view_department_name"></td></tr>
                                <tr><th>Batch</th><td id="view_batch_year"></td></tr>
                                <tr><th>Shift</th><td id="view_shift"></td></tr>
                                <tr><th>Semester</th><td id="view_semester_name"></td></tr>
                                <tr><th>Section</th><td id="view_section_name"></td></tr>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="modal-footer" id="view_action_footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                    <a id="view_approve_link" href="#" class="btn btn-success text-white" onclick="return confirm('Approve this student?')">
                        <i class="fas fa-check"></i> Approve
                    </a>
                    <a id="view_reject_link" href="#" class="btn btn-danger text-white" onclick="return confirm('Reject this student? This will delete the account.')">
                        <i class="fas fa-times"></i> Reject
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- ================= EDIT MODAL ================= -->
    <div class="modal fade" id="editStudentModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-user-edit"></i> Edit Student</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="editAlert" class="alert d-none"></div>
                    <form id="editStudentForm">
                        <input type="hidden" id="edit_student_id" name="student_id">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Full Name *</label>
                                <input type="text" class="form-control" id="edit_full_name" name="full_name" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Roll Number *</label>
                                <input type="text" class="form-control" id="edit_roll_number" name="roll_number" required>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Email *</label>
                                <input type="email" class="form-control" id="edit_email" name="email" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Phone</label>
                                <input type="tel" class="form-control" id="edit_phone" name="phone">
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Department *</label>
                                <select class="form-select" id="edit_department_id" name="department_id" required>
                                    <?php foreach ($departments_list as $d): ?>
                                        <option value="<?php echo $d['department_id']; ?>"><?php echo htmlspecialchars($d['department_name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Batch *</label>
                                <select class="form-select" id="edit_batch_id" name="batch_id" required>
                                    <?php foreach ($batches_list as $b): ?>
                                        <option value="<?php echo $b['batch_id']; ?>"><?php echo htmlspecialchars($b['batch_year']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Semester *</label>
                                <select class="form-select" id="edit_semester_id" name="semester_id" required>
                                    <?php foreach ($semesters_list as $s): ?>
                                        <option value="<?php echo $s['semester_id']; ?>"><?php echo htmlspecialchars($s['semester_name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Section *</label>
                                <select class="form-select" id="edit_section_id" name="section_id" required>
                                    <?php foreach ($sections_list as $sec): ?>
                                        <option value="<?php echo $sec['section_id']; ?>"><?php echo htmlspecialchars($sec['section_name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="saveEditBtn" onclick="submitEditForm()">
                        <i class="fas fa-save"></i> Save Changes
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Department-wise filter for the Pending / Approved tables (no reload, no random order)
        function filterByDepartment(tableId, departmentId) {
            const rows = document.querySelectorAll('#' + tableId + ' tbody tr');
            rows.forEach(function (row) {
                if (!departmentId || row.getAttribute('data-department-id') === departmentId) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        }
        const editModal = new bootstrap.Modal(document.getElementById('editStudentModal'));
        const viewModal = new bootstrap.Modal(document.getElementById('viewStudentModal'));

        function openViewModal(student) {
            document.getElementById('view_username').textContent = student.username;
            document.getElementById('view_full_name').textContent = student.full_name;
            document.getElementById('view_father_name').textContent = student.father_name || 'N/A';
            document.getElementById('view_roll_number').textContent = student.roll_number;
            document.getElementById('view_email').textContent = student.email;
            document.getElementById('view_phone').textContent = student.phone || 'N/A';
            document.getElementById('view_department_name').textContent = student.department_name;
            document.getElementById('view_batch_year').textContent = student.batch_year;
            document.getElementById('view_shift').textContent = student.shift || 'N/A';
            document.getElementById('view_semester_name').textContent = student.semester_name;
            document.getElementById('view_section_name').textContent = student.section_name;

            document.getElementById('view_profile_pic').src = student.profile_pic ? '../' + student.profile_pic : '';

            const proofLink = document.getElementById('view_proof_link');
            if (student.proof_document) {
                proofLink.href = '../' + student.proof_document;
                proofLink.classList.remove('disabled');
            } else {
                proofLink.href = '#';
                proofLink.classList.add('disabled');
            }

            // Only show Approve / Reject inside the modal for students still pending
            const approveLink = document.getElementById('view_approve_link');
            const rejectLink = document.getElementById('view_reject_link');
            if (student.is_approved === 1) {
                approveLink.style.display = 'none';
                rejectLink.style.display = 'none';
            } else {
                approveLink.style.display = '';
                rejectLink.style.display = '';
                approveLink.href = '?approve=' + student.student_id;
                rejectLink.href = '?reject=' + student.student_id;
            }

            viewModal.show();
        }

        function openEditModal(student) {
            document.getElementById('edit_student_id').value = student.student_id;
            document.getElementById('edit_full_name').value = student.full_name;
            document.getElementById('edit_roll_number').value = student.roll_number;
            document.getElementById('edit_email').value = student.email;
            document.getElementById('edit_phone').value = student.phone || '';
            document.getElementById('edit_department_id').value = student.department_id;
            document.getElementById('edit_batch_id').value = student.batch_id;
            document.getElementById('edit_semester_id').value = student.semester_id;
            document.getElementById('edit_section_id').value = student.section_id;

            const alertBox = document.getElementById('editAlert');
            alertBox.className = 'alert d-none';
            alertBox.innerHTML = '';

            editModal.show();
        }

        function submitEditForm() {
            const form = document.getElementById('editStudentForm');
            if (!form.checkValidity()) {
                form.reportValidity();
                return;
            }

            const saveBtn = document.getElementById('saveEditBtn');
            saveBtn.disabled = true;
            saveBtn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Saving...';

            const formData = new FormData(form);
            formData.append('action', 'update_student');

            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(response => {
                const alertBox = document.getElementById('editAlert');
                if (response.success) {
                    alertBox.className = 'alert alert-success';
                    alertBox.innerHTML = response.message;

                    // Update the row live in whichever table it's in
                    const row = document.querySelector('tr[data-student-id="' + response.data.student_id + '"]');
                    if (row) {
                        row.querySelector('.cell-full_name').textContent = response.data.full_name;
                        row.querySelector('.cell-roll_number').textContent = response.data.roll_number;
                        row.querySelector('.cell-email').textContent = response.data.email;
                        row.querySelector('.cell-department_name').textContent = response.data.department_name;
                        row.querySelector('.cell-batch_year').textContent = response.data.batch_year;
                        row.querySelector('.cell-semester_name').textContent = response.data.semester_name;
                        row.querySelector('.cell-section_name').textContent = response.data.section_name;
                        row.classList.add('row-flash');
                        setTimeout(() => row.classList.remove('row-flash'), 1100);
                    }

                    setTimeout(() => editModal.hide(), 700);
                } else {
                    alertBox.className = 'alert alert-danger';
                    alertBox.innerHTML = response.message;
                }
            })
            .catch(() => {
                const alertBox = document.getElementById('editAlert');
                alertBox.className = 'alert alert-danger';
                alertBox.innerHTML = 'An error occurred. Please try again.';
            })
            .finally(() => {
                saveBtn.disabled = false;
                saveBtn.innerHTML = '<i class="fas fa-save"></i> Save Changes';
            });
        }

        function deleteStudent(studentId, btn) {
            if (!confirm('Delete this student permanently? This cannot be undone.')) return;

            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';

            const formData = new FormData();
            formData.append('action', 'delete_student');
            formData.append('student_id', studentId);

            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(response => {
                if (response.success) {
                    const row = document.querySelector('tr[data-student-id="' + response.student_id + '"]');
                    if (row) {
                        row.style.transition = 'opacity .3s ease';
                        row.style.opacity = '0';
                        setTimeout(() => row.remove(), 300);
                    }
                } else {
                    alert(response.message);
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fas fa-trash"></i> Delete';
                }
            })
            .catch(() => {
                alert('An error occurred while deleting.');
                btn.disabled = false;
                btn.innerHTML = '<i class="fas fa-trash"></i> Delete';
            });
        }
    </script>
</body>
</html>

