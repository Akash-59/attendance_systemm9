<?php
// hod/manage_teachers.php - HOD adds / edits / deletes teachers of their own department
require_once '../config.php';
$department_id = requireHOD();
$db = getDB();
$message = '';
$message_type = '';

// Add new teacher (always saved into the HOD's own department)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_teacher'])) {
    $full_name = sanitize($_POST['full_name'] ?? '');
    $email = sanitize($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $phone = sanitize($_POST['phone'] ?? '');

    if (empty($full_name) || empty($email) || empty($password)) {
        $message = 'Name, email and password are required'; $message_type = 'danger';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = 'Invalid email format'; $message_type = 'danger';
    } elseif (strlen($password) < 6) {
        $message = 'Password must be at least 6 characters'; $message_type = 'danger';
    } else {
        $check = $db->prepare("SELECT teacher_id FROM teachers WHERE email = ?");
        $check->bind_param("s", $email);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $message = 'A teacher with that email already exists'; $message_type = 'danger';
        } else {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $db->prepare("INSERT INTO teachers (full_name, email, password, department_id, phone) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("sssis", $full_name, $email, $hashed, $department_id, $phone);
            if ($stmt->execute()) {
                $message = 'Teacher added to your department!'; $message_type = 'success';
            } else {
                $message = 'Failed to add teacher: ' . $db->error; $message_type = 'danger';
            }
        }
    }
}

// Update an existing teacher - HOD can only touch teachers already in their own department
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_teacher'])) {
    $teacher_id = intval($_POST['teacher_id'] ?? 0);
    $full_name = sanitize($_POST['full_name'] ?? '');
    $email = sanitize($_POST['email'] ?? '');
    $phone = sanitize($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!$teacher_id || empty($full_name) || empty($email)) {
        $message = 'Name and email are required'; $message_type = 'danger';
    } else {
        if (!empty($password)) {
            if (strlen($password) < 6) {
                $message = 'Password must be at least 6 characters'; $message_type = 'danger';
            } else {
                $hashed = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $db->prepare("UPDATE teachers SET full_name=?, email=?, phone=?, password=? WHERE teacher_id=? AND department_id=?");
                $stmt->bind_param("ssssii", $full_name, $email, $phone, $hashed, $teacher_id, $department_id);
                $stmt->execute();
                $message = 'Teacher updated (password changed)!'; $message_type = 'success';
            }
        } else {
            $stmt = $db->prepare("UPDATE teachers SET full_name=?, email=?, phone=? WHERE teacher_id=? AND department_id=?");
            $stmt->bind_param("sssii", $full_name, $email, $phone, $teacher_id, $department_id);
            $stmt->execute();
            $message = 'Teacher updated!'; $message_type = 'success';
        }
    }
}

// Delete - scoped so an HOD cannot delete a teacher outside their department
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $teacher_id = intval($_GET['delete']);
    $stmt = $db->prepare("DELETE FROM teachers WHERE teacher_id = ? AND department_id = ?");
    $stmt->bind_param("ii", $teacher_id, $department_id);
    if ($stmt->execute() && $stmt->affected_rows > 0) {
        $message = 'Teacher removed!'; $message_type = 'success';
    } else {
        $message = 'Could not remove teacher (may still have sessions/timetable entries).'; $message_type = 'danger';
    }
}

// Pre-fill edit form
$edit_teacher = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $stmt = $db->prepare("SELECT * FROM teachers WHERE teacher_id = ? AND department_id = ?");
    $stmt->bind_param("ii", $_GET['edit'], $department_id);
    $stmt->execute();
    $edit_teacher = $stmt->get_result()->fetch_assoc();
}

$dept = $db->query("SELECT department_name FROM departments WHERE department_id = " . intval($department_id))->fetch_assoc();
$department_name = $dept['department_name'] ?? 'Your Department';

$teachers = $db->query("SELECT * FROM teachers WHERE department_id = " . intval($department_id) . " ORDER BY full_name");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Teachers - HOD</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/table.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:#5B3A8E;">
        <div class="container">
            <a class="navbar-brand" href="dashboard.php"><i class="fas fa-user-tie"></i> HOD Panel &mdash; <?php echo htmlspecialchars($department_name); ?></a>
            <div class="navbar-nav ms-auto">
                <a href="dashboard.php" class="btn btn-light btn-sm me-2">Back to Dashboard</a>
                <a href="logout.php" class="btn btn-outline-light btn-sm">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4 mb-5">
        <h3 class="mb-3"><i class="fas fa-chalkboard-teacher"></i> Manage Teachers &mdash; <?php echo htmlspecialchars($department_name); ?></h3>
        <p class="text-muted">Add, update, or remove teachers in your department. Teachers you add here can immediately log in and take attendance for your department's subjects.</p>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                <?php echo htmlspecialchars($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="row g-4">
            <div class="col-md-4">
                <div class="card">
                    <div class="card-header text-white" style="background:<?php echo $edit_teacher ? '#B1802F' : '#5B3A8E'; ?>;">
                        <h5 class="mb-0">
                            <i class="fas fa-<?php echo $edit_teacher ? 'user-edit' : 'user-plus'; ?>"></i>
                            <?php echo $edit_teacher ? 'Edit Teacher' : 'Add Teacher'; ?>
                        </h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <?php if ($edit_teacher): ?>
                                <input type="hidden" name="teacher_id" value="<?php echo $edit_teacher['teacher_id']; ?>">
                            <?php endif; ?>
                            <div class="mb-3">
                                <label class="form-label">Full Name *</label>
                                <input type="text" class="form-control" name="full_name" required
                                       value="<?php echo htmlspecialchars($edit_teacher['full_name'] ?? ''); ?>">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Email *</label>
                                <input type="email" class="form-control" name="email" required
                                       value="<?php echo htmlspecialchars($edit_teacher['email'] ?? ''); ?>">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Password <?php echo $edit_teacher ? '(leave blank to keep unchanged)' : '*'; ?></label>
                                <input type="password" class="form-control" name="password" <?php echo $edit_teacher ? '' : 'required'; ?>>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Phone</label>
                                <input type="tel" class="form-control" name="phone"
                                       value="<?php echo htmlspecialchars($edit_teacher['phone'] ?? ''); ?>">
                            </div>
                            <div class="mb-2 small text-muted">Department: <strong><?php echo htmlspecialchars($department_name); ?></strong> (fixed to your department)</div>
                            <?php if ($edit_teacher): ?>
                                <button type="submit" name="update_teacher" class="btn text-white w-100" style="background:#B1802F;">
                                    <i class="fas fa-save"></i> Update Teacher
                                </button>
                                <a href="manage_teachers.php" class="btn btn-outline-secondary w-100 mt-2">Cancel</a>
                            <?php else: ?>
                                <button type="submit" name="add_teacher" class="btn text-white w-100" style="background:#5B3A8E;">
                                    <i class="fas fa-plus"></i> Add Teacher
                                </button>
                            <?php endif; ?>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-md-8">
                <div class="card">
                    <div class="card-header text-white" style="background:#5B3A8E;">
                        <h5 class="mb-0"><i class="fas fa-list"></i> Teachers in <?php echo htmlspecialchars($department_name); ?></h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped table-hover">
                                <thead>
                                    <tr><th>Name</th><th>Email</th><th>Phone</th><th>Action</th></tr>
                                </thead>
                                <tbody>
                                    <?php if ($teachers->num_rows > 0): while ($t = $teachers->fetch_assoc()): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($t['full_name']); ?></td>
                                            <td><?php echo htmlspecialchars($t['email']); ?></td>
                                            <td><?php echo htmlspecialchars($t['phone'] ?? '-'); ?></td>
                                            <td>
                                                <a href="?edit=<?php echo $t['teacher_id']; ?>" class="btn btn-sm btn-outline-warning">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <a href="?delete=<?php echo $t['teacher_id']; ?>" class="btn btn-sm btn-danger delete-confirm"
                                                   onclick="return confirm('Remove this teacher?')">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endwhile; else: ?>
                                        <tr><td colspan="4" class="text-center">No teachers yet in this department</td></tr>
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
</body>
</html>
