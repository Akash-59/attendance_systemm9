<?php
// dean/manage_hods.php - Dean adds / edits / deletes HOD accounts,
// scoped to departments that belong to the Dean's own faculty.
require_once '../config.php';
$faculty_id = requireDean();
$db = getDB();
$message = '';
$message_type = '';

// Departments the Dean is allowed to assign an HOD to
function deanDepartmentIds($db, $faculty_id) {
    $ids = [];
    $r = $db->query("SELECT department_id FROM departments WHERE faculty_id = " . intval($faculty_id));
    while ($row = $r->fetch_assoc()) { $ids[] = (int) $row['department_id']; }
    return $ids;
}
$allowed_dept_ids = deanDepartmentIds($db, $faculty_id);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_hod'])) {
    $full_name = sanitize($_POST['full_name'] ?? '');
    $username = sanitize($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $department_id = intval($_POST['department_id'] ?? 0);

    if (empty($full_name) || empty($username) || empty($password) || !$department_id) {
        $message = 'Name, username, password and department are required'; $message_type = 'danger';
    } elseif (strlen($password) < 6) {
        $message = 'Password must be at least 6 characters'; $message_type = 'danger';
    } elseif (!in_array($department_id, $allowed_dept_ids)) {
        $message = 'You can only assign an HOD to a department in your own faculty'; $message_type = 'danger';
    } else {
        $check = $db->prepare("SELECT viewer_id FROM viewer_accounts WHERE username = ?");
        $check->bind_param("s", $username);
        $check->execute();
        $existing_hod = $db->prepare("SELECT viewer_id FROM viewer_accounts WHERE role='HOD' AND department_id = ?");
        $existing_hod->bind_param("i", $department_id);
        $existing_hod->execute();

        if ($check->get_result()->num_rows > 0) {
            $message = 'That username is already taken'; $message_type = 'danger';
        } elseif ($existing_hod->get_result()->num_rows > 0) {
            $message = 'This department already has an HOD. Edit or remove the existing one first.'; $message_type = 'danger';
        } else {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $role = 'HOD';
            $stmt = $db->prepare("INSERT INTO viewer_accounts (role, full_name, username, password, department_id) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssi", $role, $full_name, $username, $hashed, $department_id);
            if ($stmt->execute()) {
                $message = "HOD account created for $full_name!"; $message_type = 'success';
            } else {
                $message = 'Failed to create account: ' . $db->error; $message_type = 'danger';
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_hod'])) {
    $viewer_id = intval($_POST['viewer_id'] ?? 0);
    $full_name = sanitize($_POST['full_name'] ?? '');
    $department_id = intval($_POST['department_id'] ?? 0);
    $password = $_POST['password'] ?? '';

    // Make sure this HOD account actually belongs to a department in the Dean's faculty
    $check = $db->prepare("SELECT v.viewer_id FROM viewer_accounts v JOIN departments d ON v.department_id = d.department_id
                            WHERE v.viewer_id = ? AND v.role='HOD' AND d.faculty_id = ?");
    $check->bind_param("ii", $viewer_id, $faculty_id);
    $check->execute();

    if (!$viewer_id || $check->get_result()->num_rows === 0) {
        $message = 'That HOD account is not in your faculty'; $message_type = 'danger';
    } elseif (!in_array($department_id, $allowed_dept_ids)) {
        $message = 'You can only assign an HOD to a department in your own faculty'; $message_type = 'danger';
    } else {
        if (!empty($password)) {
            if (strlen($password) < 6) {
                $message = 'Password must be at least 6 characters'; $message_type = 'danger';
            } else {
                $hashed = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $db->prepare("UPDATE viewer_accounts SET full_name=?, department_id=?, password=? WHERE viewer_id=?");
                $stmt->bind_param("sisi", $full_name, $department_id, $hashed, $viewer_id);
                $stmt->execute();
                $message = 'HOD updated (password changed)!'; $message_type = 'success';
            }
        } else {
            $stmt = $db->prepare("UPDATE viewer_accounts SET full_name=?, department_id=? WHERE viewer_id=?");
            $stmt->bind_param("sii", $full_name, $department_id, $viewer_id);
            $stmt->execute();
            $message = 'HOD updated!'; $message_type = 'success';
        }
    }
}

if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $viewer_id = intval($_GET['delete']);
    $stmt = $db->prepare("DELETE v FROM viewer_accounts v JOIN departments d ON v.department_id = d.department_id
                           WHERE v.viewer_id = ? AND v.role = 'HOD' AND d.faculty_id = ?");
    $stmt->bind_param("ii", $viewer_id, $faculty_id);
    if ($stmt->execute() && $stmt->affected_rows > 0) {
        $message = 'HOD account removed!'; $message_type = 'success';
    } else {
        $message = 'Could not remove that account.'; $message_type = 'danger';
    }
}

$edit_hod = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $stmt = $db->prepare("SELECT v.* FROM viewer_accounts v JOIN departments d ON v.department_id = d.department_id
                           WHERE v.viewer_id = ? AND v.role='HOD' AND d.faculty_id = ?");
    $stmt->bind_param("ii", $_GET['edit'], $faculty_id);
    $stmt->execute();
    $edit_hod = $stmt->get_result()->fetch_assoc();
}

$fac = $db->query("SELECT faculty_name FROM faculties WHERE faculty_id = " . intval($faculty_id))->fetch_assoc();
$faculty_name = $fac['faculty_name'] ?? 'Your Faculty';

$departments_list = $db->query("SELECT department_id, department_name FROM departments WHERE faculty_id = " . intval($faculty_id) . " ORDER BY department_name");

$hods = $db->query("SELECT v.*, d.department_name FROM viewer_accounts v
                     JOIN departments d ON v.department_id = d.department_id
                     WHERE v.role='HOD' AND d.faculty_id = " . intval($faculty_id) . "
                     ORDER BY d.department_name");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage HODs - Dean</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/table.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:#123C6D;">
        <div class="container">
            <a class="navbar-brand" href="dashboard.php"><i class="fas fa-user-graduate"></i> Dean Panel &mdash; <?php echo htmlspecialchars($faculty_name); ?></a>
            <div class="navbar-nav ms-auto">
                <a href="dashboard.php" class="btn btn-light btn-sm me-2">Back to Dashboard</a>
                <a href="logout.php" class="btn btn-outline-light btn-sm">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4 mb-5">
        <h3 class="mb-3"><i class="fas fa-user-tie"></i> Manage HOD Accounts &mdash; <?php echo htmlspecialchars($faculty_name); ?></h3>
        <p class="text-muted">Add, update, or remove HOD accounts for departments in your faculty. Each department can have one HOD, who can then manage their own teachers, subjects, and timetable.</p>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                <?php echo htmlspecialchars($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="row g-4">
            <div class="col-md-4">
                <div class="card">
                    <div class="card-header text-white" style="background:<?php echo $edit_hod ? '#B1802F' : '#123C6D'; ?>;">
                        <h5 class="mb-0"><i class="fas fa-<?php echo $edit_hod ? 'user-edit' : 'user-plus'; ?>"></i> <?php echo $edit_hod ? 'Edit HOD' : 'Add HOD'; ?></h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <?php if ($edit_hod): ?><input type="hidden" name="viewer_id" value="<?php echo $edit_hod['viewer_id']; ?>"><?php endif; ?>
                            <div class="mb-3">
                                <label class="form-label">Full Name *</label>
                                <input type="text" class="form-control" name="full_name" required
                                       value="<?php echo htmlspecialchars($edit_hod['full_name'] ?? ''); ?>">
                            </div>
                            <?php if (!$edit_hod): ?>
                            <div class="mb-3">
                                <label class="form-label">Username *</label>
                                <input type="text" class="form-control" name="username" required>
                            </div>
                            <?php else: ?>
                            <div class="mb-3">
                                <label class="form-label">Username</label>
                                <input type="text" class="form-control" value="<?php echo htmlspecialchars($edit_hod['username']); ?>" disabled>
                            </div>
                            <?php endif; ?>
                            <div class="mb-3">
                                <label class="form-label">Password <?php echo $edit_hod ? '(leave blank to keep unchanged)' : '*'; ?></label>
                                <input type="password" class="form-control" name="password" minlength="6" <?php echo $edit_hod ? '' : 'required'; ?>>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Department *</label>
                                <select class="form-select" name="department_id" required>
                                    <option value="">Select department</option>
                                    <?php $departments_list->data_seek(0); while ($d = $departments_list->fetch_assoc()): ?>
                                        <option value="<?php echo $d['department_id']; ?>"
                                            <?php echo (isset($edit_hod['department_id']) && $edit_hod['department_id'] == $d['department_id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($d['department_name']); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            <?php if ($edit_hod): ?>
                                <button type="submit" name="update_hod" class="btn text-white w-100" style="background:#B1802F;"><i class="fas fa-save"></i> Update HOD</button>
                                <a href="manage_hods.php" class="btn btn-outline-secondary w-100 mt-2">Cancel</a>
                            <?php else: ?>
                                <button type="submit" name="add_hod" class="btn text-white w-100" style="background:#123C6D;"><i class="fas fa-plus"></i> Create HOD</button>
                            <?php endif; ?>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-md-8">
                <div class="card">
                    <div class="card-header text-white" style="background:#123C6D;">
                        <h5 class="mb-0"><i class="fas fa-list"></i> HODs in <?php echo htmlspecialchars($faculty_name); ?></h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped table-hover">
                                <thead><tr><th>Department</th><th>Name</th><th>Username</th><th>Action</th></tr></thead>
                                <tbody>
                                    <?php if ($hods->num_rows > 0): while ($h = $hods->fetch_assoc()): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($h['department_name']); ?></td>
                                            <td><?php echo htmlspecialchars($h['full_name']); ?></td>
                                            <td><?php echo htmlspecialchars($h['username']); ?></td>
                                            <td>
                                                <a href="?edit=<?php echo $h['viewer_id']; ?>" class="btn btn-sm btn-outline-warning"><i class="fas fa-edit"></i></a>
                                                <a href="?delete=<?php echo $h['viewer_id']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Remove this HOD account?')"><i class="fas fa-trash"></i></a>
                                            </td>
                                        </tr>
                                    <?php endwhile; else: ?>
                                        <tr><td colspan="4" class="text-center text-muted">No HOD accounts yet.</td></tr>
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
