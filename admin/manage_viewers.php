<?php
// admin/manage_viewers.php - create/manage VC, Dean, HOD read-only accounts
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    redirect('../index.php');
}

$db = getDB();
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_viewer'])) {
    $role = $_POST['role'] ?? '';
    $full_name = sanitize($_POST['full_name'] ?? '');
    $username = sanitize($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $faculty_id = !empty($_POST['faculty_id']) ? intval($_POST['faculty_id']) : null;
    $department_id = !empty($_POST['department_id']) ? intval($_POST['department_id']) : null;

    if (!in_array($role, ['VC', 'Registrar', 'Dean', 'HOD']) || empty($full_name) || empty($username) || empty($password)) {
        $message = 'Please fill role, name, username and password.';
        $message_type = 'danger';
    } elseif ($role === 'Dean' && !$faculty_id) {
        $message = 'A Dean account needs a faculty selected.';
        $message_type = 'danger';
    } elseif ($role === 'HOD' && !$department_id) {
        $message = 'An HOD account needs a department selected.';
        $message_type = 'danger';
    } else {
        // VC and Registrar see the whole university, so they ignore faculty/department scope
        if ($role === 'VC' || $role === 'Registrar') { $faculty_id = null; $department_id = null; }
        if ($role === 'Dean') { $department_id = null; }
        if ($role === 'HOD') { $faculty_id = null; }

        $check = $db->prepare("SELECT viewer_id FROM viewer_accounts WHERE username = ?");
        $check->bind_param("s", $username);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $message = 'That username is already taken.';
            $message_type = 'danger';
        } else {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $db->prepare("INSERT INTO viewer_accounts (role, full_name, username, password, faculty_id, department_id) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssii", $role, $full_name, $username, $hashed, $faculty_id, $department_id);
            if ($stmt->execute()) {
                $message = "$role account created for $full_name!";
                $message_type = 'success';
            } else {
                $message = 'Failed to create account: ' . $db->error;
                $message_type = 'danger';
            }
        }
    }
}

if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $viewer_id = intval($_GET['delete']);
    $stmt = $db->prepare("DELETE FROM viewer_accounts WHERE viewer_id = ?");
    $stmt->bind_param("i", $viewer_id);
    $stmt->execute();
    $message = 'Account removed.';
    $message_type = 'success';
}

$faculties_list = $db->query("SELECT faculty_id, faculty_name FROM faculties ORDER BY faculty_name");
$departments_list = $db->query("SELECT department_id, department_name FROM departments ORDER BY department_name");

$viewers = $db->query("SELECT v.*, f.faculty_name, d.department_name
                        FROM viewer_accounts v
                        LEFT JOIN faculties f ON v.faculty_id = f.faculty_id
                        LEFT JOIN departments d ON v.department_id = d.department_id
                        ORDER BY v.role, v.full_name");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Viewer Accounts - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:#123C6D;">
        <div class="container">
            <a class="navbar-brand" href="#"><?php echo APP_NAME; ?></a>
            <div class="navbar-nav ms-auto">
                <a href="dashboard.php" class="btn btn-light btn-sm">Back to Dashboard</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4 mb-5">
        <h3 class="mb-3"><i class="fas fa-user-shield"></i> Manage VC / Dean / HOD Accounts</h3>
        <p class="text-muted">
            Accounts are created here and log in from the same <a href="../viewer/login.php" target="_blank">VC / Dean / HOD login page</a> &mdash;
            the right dashboard opens automatically based on role. <strong>VC</strong> gets a read-only, university-wide report.
            <strong>Dean</strong> gets a dashboard to add/edit/delete HOD accounts for departments in their faculty.
            <strong>HOD</strong> gets a full dashboard to add/edit/delete teachers and subjects, build the weekly timetable,
            and view subject-wise attendance for their own department.
        </p>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show">
                <?php echo htmlspecialchars($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="row g-4">
            <div class="col-lg-5">
                <div class="card">
                    <div class="card-header text-white" style="background:#123C6D;">Add Account</div>
                    <div class="card-body">
                        <form method="POST">
                            <div class="mb-3">
                                <label class="form-label">Role</label>
                                <select name="role" id="roleSelect" class="form-select" required onchange="toggleScopeFields()">
                                    <option value="">Select role</option>
                                    <option value="VC">VC (whole university)</option>
                                    <option value="Registrar">Registrar (whole university)</option>
                                    <option value="Dean">Dean (one faculty)</option>
                                    <option value="HOD">HOD (one department)</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Full Name</label>
                                <input type="text" name="full_name" class="form-control" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Username</label>
                                <input type="text" name="username" class="form-control" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Password</label>
                                <input type="password" name="password" class="form-control" required minlength="6">
                            </div>
                            <div class="mb-3" id="facultyField" style="display:none;">
                                <label class="form-label">Faculty</label>
                                <select name="faculty_id" class="form-select">
                                    <option value="">Select faculty</option>
                                    <?php while ($f = $faculties_list->fetch_assoc()): ?>
                                        <option value="<?php echo $f['faculty_id']; ?>"><?php echo htmlspecialchars($f['faculty_name']); ?></option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            <div class="mb-3" id="departmentField" style="display:none;">
                                <label class="form-label">Department</label>
                                <select name="department_id" class="form-select">
                                    <option value="">Select department</option>
                                    <?php while ($d = $departments_list->fetch_assoc()): ?>
                                        <option value="<?php echo $d['department_id']; ?>"><?php echo htmlspecialchars($d['department_name']); ?></option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            <button type="submit" name="add_viewer" class="btn text-white w-100" style="background:#D97706;">
                                <i class="fas fa-plus"></i> Create Account
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="card">
                    <div class="card-header text-white" style="background:#123C6D;">Existing Accounts</div>
                    <div class="card-body">
                        <table class="table table-sm table-hover">
                            <thead><tr><th>Role</th><th>Name</th><th>Username</th><th>Scope</th><th></th></tr></thead>
                            <tbody>
                                <?php if ($viewers->num_rows > 0): while ($v = $viewers->fetch_assoc()): ?>
                                    <tr>
                                        <td><span class="badge bg-secondary"><?php echo htmlspecialchars($v['role']); ?></span></td>
                                        <td><?php echo htmlspecialchars($v['full_name']); ?></td>
                                        <td><?php echo htmlspecialchars($v['username']); ?></td>
                                        <td>
                                            <?php
                                                if ($v['role'] === 'VC' || $v['role'] === 'Registrar') echo 'Whole University';
                                                elseif ($v['role'] === 'Dean') echo htmlspecialchars($v['faculty_name'] ?? 'N/A');
                                                else echo htmlspecialchars($v['department_name'] ?? 'N/A');
                                            ?>
                                        </td>
                                        <td>
                                            <a href="?delete=<?php echo $v['viewer_id']; ?>" class="btn btn-sm btn-outline-danger"
                                               onclick="return confirm('Remove this account?')">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                        </td>
                                    </tr>
                                <?php endwhile; else: ?>
                                    <tr><td colspan="5" class="text-muted">No accounts yet.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function toggleScopeFields() {
            const role = document.getElementById('roleSelect').value;
            document.getElementById('facultyField').style.display = role === 'Dean' ? '' : 'none';
            document.getElementById('departmentField').style.display = role === 'HOD' ? '' : 'none';
        }
    </script>
</body>
</html>
