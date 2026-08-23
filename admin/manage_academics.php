<?php
// admin/manage_academics.php - CRUD for Departments, Semesters, Subjects/Courses
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    redirect('../index.php');
}

$db = getDB();
$message = '';
$message_type = '';

// ============================================
// DEPARTMENTS: add / rename / delete
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_department'])) {
    $department_name = sanitize($_POST['department_name'] ?? '');
    if (empty($department_name)) {
        $message = 'Department name is required'; $message_type = 'danger';
    } else {
        $stmt = $db->prepare("INSERT INTO departments (department_name) VALUES (?)");
        $stmt->bind_param("s", $department_name);
        if ($stmt->execute()) {
            $message = 'Department added!'; $message_type = 'success';
        } else {
            $message = 'Failed to add department (it may already exist)'; $message_type = 'danger';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['rename_department'])) {
    $department_id = intval($_POST['department_id'] ?? 0);
    $department_name = sanitize($_POST['department_name'] ?? '');
    $faculty_id = !empty($_POST['faculty_id']) ? intval($_POST['faculty_id']) : null;
    if ($department_id && $department_name) {
        $stmt = $db->prepare("UPDATE departments SET department_name = ?, faculty_id = ? WHERE department_id = ?");
        $stmt->bind_param("sii", $department_name, $faculty_id, $department_id);
        $stmt->execute();
        $message = 'Department updated!'; $message_type = 'success';
    }
}

// Add a new faculty (used to group departments for Dean-level reports)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_faculty'])) {
    $faculty_name = sanitize($_POST['faculty_name'] ?? '');
    if (empty($faculty_name)) {
        $message = 'Faculty name is required'; $message_type = 'danger';
    } else {
        $stmt = $db->prepare("INSERT INTO faculties (faculty_name) VALUES (?)");
        $stmt->bind_param("s", $faculty_name);
        if ($stmt->execute()) {
            $message = 'Faculty added!'; $message_type = 'success';
        } else {
            $message = 'Failed to add faculty (it may already exist)'; $message_type = 'danger';
        }
    }
}

if (isset($_GET['delete_department']) && is_numeric($_GET['delete_department'])) {
    $department_id = intval($_GET['delete_department']);
    $stmt = $db->prepare("DELETE FROM departments WHERE department_id = ?");
    $stmt->bind_param("i", $department_id);
    if ($stmt->execute()) {
        $message = 'Department deleted!'; $message_type = 'success';
    } else {
        $message = 'Could not delete department - it may still be used by students, teachers or subjects.';
        $message_type = 'danger';
    }
}

// ============================================
// PROGRAMS: add / rename / delete (sits between Department and Batch)
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_program'])) {
    $program_name = sanitize($_POST['program_name'] ?? '');
    $program_code = sanitize($_POST['program_code'] ?? '');
    $department_id = intval($_POST['program_department_id'] ?? 0);
    $degree_level = sanitize($_POST['degree_level'] ?? 'BS');
    $duration_years = intval($_POST['duration_years'] ?? 4);

    if (empty($program_name) || empty($program_code) || !$department_id) {
        $message = 'Program name, code and department are required'; $message_type = 'danger';
    } else {
        $total_semesters = max(1, $duration_years) * 2;
        $stmt = $db->prepare("INSERT INTO programs (department_id, program_name, program_code, degree_level, duration_years, total_semesters) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("isssii", $department_id, $program_name, $program_code, $degree_level, $duration_years, $total_semesters);
        if ($stmt->execute()) {
            $message = 'Program added!'; $message_type = 'success';
        } else {
            $message = 'Failed to add program (code may already exist)'; $message_type = 'danger';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['rename_program'])) {
    $program_id = intval($_POST['program_id'] ?? 0);
    $program_name = sanitize($_POST['program_name'] ?? '');
    $department_id = intval($_POST['program_department_id'] ?? 0);
    $degree_level = sanitize($_POST['degree_level'] ?? 'BS');
    if ($program_id && $program_name && $department_id) {
        $stmt = $db->prepare("UPDATE programs SET program_name = ?, department_id = ?, degree_level = ? WHERE program_id = ?");
        $stmt->bind_param("sisi", $program_name, $department_id, $degree_level, $program_id);
        $stmt->execute();
        $message = 'Program updated!'; $message_type = 'success';
    }
}

if (isset($_GET['delete_program']) && is_numeric($_GET['delete_program'])) {
    $program_id = intval($_GET['delete_program']);
    $stmt = $db->prepare("UPDATE programs SET is_active = 0 WHERE program_id = ?");
    $stmt->bind_param("i", $program_id);
    if ($stmt->execute()) {
        $message = 'Program deactivated! (kept for historical students/records, hidden from new selection)'; $message_type = 'success';
    } else {
        $message = 'Could not deactivate program.'; $message_type = 'danger';
    }
}

// ============================================
// SUBJECTS / COURSES: add / edit (incl. change course id) / delete
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_subject'])) {
    $subject_name = sanitize($_POST['subject_name'] ?? '');
    $subject_code = sanitize($_POST['subject_code'] ?? '');
    $department_id = intval($_POST['department_id'] ?? 0);
    $semester_id = intval($_POST['semester_id'] ?? 0);

    if (empty($subject_name) || empty($subject_code) || !$department_id || !$semester_id) {
        $message = 'Subject name, course code, department and semester are all required';
        $message_type = 'danger';
    } else {
        $stmt = $db->prepare("INSERT INTO subjects (subject_name, subject_code, department_id, semester_id) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssii", $subject_name, $subject_code, $department_id, $semester_id);
        if ($stmt->execute()) {
            $message = 'Subject added to that semester!'; $message_type = 'success';
        } else {
            $message = 'Failed to add subject: ' . $db->error; $message_type = 'danger';
        }
    }
}

// Edit subject: rename, change course/subject code, move to a different semester or department
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_subject'])) {
    $subject_id = intval($_POST['subject_id'] ?? 0);
    $subject_name = sanitize($_POST['subject_name'] ?? '');
    $subject_code = sanitize($_POST['subject_code'] ?? '');
    $department_id = intval($_POST['department_id'] ?? 0);
    $semester_id = intval($_POST['semester_id'] ?? 0);

    if ($subject_id && $subject_name && $subject_code && $department_id && $semester_id) {
        $stmt = $db->prepare("UPDATE subjects SET subject_name = ?, subject_code = ?, department_id = ?, semester_id = ? WHERE subject_id = ?");
        $stmt->bind_param("ssiii", $subject_name, $subject_code, $department_id, $semester_id, $subject_id);
        $stmt->execute();
        $message = 'Subject updated!'; $message_type = 'success';
    }
}

if (isset($_GET['delete_subject']) && is_numeric($_GET['delete_subject'])) {
    $subject_id = intval($_GET['delete_subject']);
    $stmt = $db->prepare("DELETE FROM subjects WHERE subject_id = ?");
    $stmt->bind_param("i", $subject_id);
    if ($stmt->execute()) {
        $message = 'Subject deleted!'; $message_type = 'success';
    } else {
        $message = 'Could not delete subject - it may still be used by an attendance session.';
        $message_type = 'danger';
    }
}

// ============================================
// LOOKUP LISTS
// ============================================
$departments_list = [];
$r = $db->query("SELECT department_id, department_name, faculty_id FROM departments ORDER BY department_name");
while ($row = $r->fetch_assoc()) { $departments_list[] = $row; }

$faculties_list = [];
$r = $db->query("SELECT faculty_id, faculty_name FROM faculties ORDER BY faculty_name");
while ($row = $r->fetch_assoc()) { $faculties_list[] = $row; }

$programs_list = [];
$r = $db->query("SELECT p.*, d.department_name FROM programs p
                  JOIN departments d ON d.department_id = p.department_id
                  WHERE p.is_active = 1 ORDER BY d.department_name, p.program_name");
while ($row = $r->fetch_assoc()) { $programs_list[] = $row; }

$semesters_list = [];
$r = $db->query("SELECT semester_id, semester_name FROM semesters ORDER BY semester_name");
while ($row = $r->fetch_assoc()) { $semesters_list[] = $row; }

$subjects_list = [];
$r = $db->query("SELECT sub.*, d.department_name, sem.semester_name
                 FROM subjects sub
                 LEFT JOIN departments d ON sub.department_id = d.department_id
                 LEFT JOIN semesters sem ON sub.semester_id = sem.semester_id
                 ORDER BY d.department_name, sem.semester_name, sub.subject_name");
while ($row = $r->fetch_assoc()) { $subjects_list[] = $row; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Academics - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/table.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-danger">
        <div class="container">
            <a class="navbar-brand" href="#"><?php echo APP_NAME; ?> &mdash; Teacher management system</a>
            <div class="navbar-nav ms-auto">
                <a href="dashboard.php" class="btn btn-light btn-sm me-2">Back to Dashboard</a>
                <a href="logout.php" class="btn btn-outline-light btn-sm">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <h3 class="mb-3"><i class="fas fa-graduation-cap"></i> Manage Academics</h3>
        <p class="text-muted">Add departments, and add or update subjects/courses for any semester. New departments
        and subjects show up immediately in student registration and in the teacher's session-creation screen.</p>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                <?php echo htmlspecialchars($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="row g-4">
            <!-- Departments -->
            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header bg-danger text-white">
                        <h5 class="mb-0"><i class="fas fa-building"></i> Departments</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" class="d-flex gap-2 mb-2">
                            <input type="text" name="faculty_name" class="form-control form-control-sm" placeholder="New faculty name">
                            <button type="submit" name="add_faculty" class="btn btn-sm btn-outline-danger">+ Faculty</button>
                        </form>
                        <form method="POST" class="d-flex gap-2 mb-3">
                            <input type="text" name="department_name" class="form-control" placeholder="New department name" required>
                            <button type="submit" name="add_department" class="btn btn-danger text-white">Add</button>
                        </form>
                        <div class="table-responsive" style="max-height:420px; overflow-y:auto;">
                            <table class="table table-sm table-striped">
                                <tbody>
                                    <?php foreach ($departments_list as $d): ?>
                                        <tr>
                                            <td class="w-100">
                                                <input type="text" class="form-control form-control-sm dept-name-input mb-1"
                                                       data-department-id="<?php echo $d['department_id']; ?>"
                                                       value="<?php echo htmlspecialchars($d['department_name']); ?>">
                                                <select class="form-select form-select-sm dept-faculty-input" data-department-id="<?php echo $d['department_id']; ?>">
                                                    <option value="">No faculty assigned</option>
                                                    <?php foreach ($faculties_list as $f): ?>
                                                        <option value="<?php echo $f['faculty_id']; ?>" <?php echo $f['faculty_id'] == $d['faculty_id'] ? 'selected' : ''; ?>>
                                                            <?php echo htmlspecialchars($f['faculty_name']); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </td>
                                            <td class="text-nowrap">
                                                <button type="button" class="btn btn-sm btn-outline-secondary" title="Save"
                                                        onclick="saveDepartment(<?php echo $d['department_id']; ?>)">
                                                    <i class="fas fa-save"></i>
                                                </button>
                                                <a href="?delete_department=<?php echo $d['department_id']; ?>"
                                                   class="btn btn-sm btn-outline-danger" title="Delete"
                                                   onclick="return confirm('Delete this department?')">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Programs -->
            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header bg-danger text-white">
                        <h5 class="mb-0"><i class="fas fa-graduation-cap"></i> Programs</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" class="row g-2 mb-3">
                            <div class="col-12">
                                <input type="text" name="program_name" class="form-control form-control-sm" placeholder="Program name, e.g. BS Computer Science" required>
                            </div>
                            <div class="col-6">
                                <input type="text" name="program_code" class="form-control form-control-sm" placeholder="Code, e.g. BSCS" required>
                            </div>
                            <div class="col-6">
                                <select name="degree_level" class="form-select form-select-sm">
                                    <option value="BS">BS</option>
                                    <option value="BSc">BSc</option>
                                    <option value="MS">MS</option>
                                    <option value="MPhil">MPhil</option>
                                    <option value="PhD">PhD</option>
                                    <option value="Diploma">Diploma</option>
                                </select>
                            </div>
                            <div class="col-8">
                                <select name="program_department_id" class="form-select form-select-sm" required>
                                    <option value="">Select department</option>
                                    <?php foreach ($departments_list as $d): ?>
                                        <option value="<?php echo $d['department_id']; ?>"><?php echo htmlspecialchars($d['department_name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-4">
                                <input type="number" name="duration_years" class="form-control form-control-sm" placeholder="Years" value="4" min="1" max="6">
                            </div>
                            <div class="col-12">
                                <button type="submit" name="add_program" class="btn btn-danger btn-sm text-white w-100">Add Program</button>
                            </div>
                        </form>
                        <div class="table-responsive" style="max-height:340px; overflow-y:auto;">
                            <table class="table table-sm table-striped">
                                <thead><tr><th>Program</th><th>Dept.</th><th></th></tr></thead>
                                <tbody>
                                    <?php foreach ($programs_list as $p): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($p['program_name'] . ' (' . $p['program_code'] . ')'); ?></td>
                                            <td class="small text-muted"><?php echo htmlspecialchars($p['department_name']); ?></td>
                                            <td class="text-nowrap">
                                                <a href="?delete_program=<?php echo $p['program_id']; ?>"
                                                   class="btn btn-sm btn-outline-danger" title="Deactivate"
                                                   onclick="return confirm('Deactivate this program? Existing students keep it, it just stops appearing for new selection.')">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Add subject -->
            <div class="col-lg-8">
                <div class="card mb-4">
                    <div class="card-header bg-danger text-white">
                        <h5 class="mb-0"><i class="fas fa-book"></i> Add Subject / Course to a Semester</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" class="row g-2">
                            <div class="col-md-4">
                                <label class="form-label">Subject Name</label>
                                <input type="text" name="subject_name" class="form-control" required>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Course ID / Code</label>
                                <input type="text" name="subject_code" class="form-control" placeholder="e.g. CS-401" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Department</label>
                                <select name="department_id" class="form-select" required>
                                    <option value="">Select</option>
                                    <?php foreach ($departments_list as $d): ?>
                                        <option value="<?php echo $d['department_id']; ?>"><?php echo htmlspecialchars($d['department_name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Semester</label>
                                <select name="semester_id" class="form-select" required>
                                    <option value="">Select</option>
                                    <?php foreach ($semesters_list as $s): ?>
                                        <option value="<?php echo $s['semester_id']; ?>"><?php echo htmlspecialchars($s['semester_name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-1 d-flex align-items-end">
                                <button type="submit" name="add_subject" class="btn btn-danger text-white w-100">Add</button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Subjects list / edit -->
                <div class="card">
                    <div class="card-header bg-danger text-white">
                        <h5 class="mb-0"><i class="fas fa-list"></i> All Subjects</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive" style="max-height:480px; overflow-y:auto;">
                            <table class="table table-sm table-striped table-hover">
                                <thead>
                                    <tr>
                                        <th>Subject</th>
                                        <th>Course ID</th>
                                        <th>Department</th>
                                        <th>Semester</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($subjects_list as $s): ?>
                                        <tr data-subject-id="<?php echo $s['subject_id']; ?>">
                                            <td><input type="text" class="form-control form-control-sm f-name" value="<?php echo htmlspecialchars($s['subject_name']); ?>"></td>
                                            <td><input type="text" class="form-control form-control-sm f-code" value="<?php echo htmlspecialchars($s['subject_code']); ?>"></td>
                                            <td>
                                                <select class="form-select form-select-sm f-dept">
                                                    <?php foreach ($departments_list as $d): ?>
                                                        <option value="<?php echo $d['department_id']; ?>" <?php echo $d['department_id'] == $s['department_id'] ? 'selected' : ''; ?>>
                                                            <?php echo htmlspecialchars($d['department_name']); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </td>
                                            <td>
                                                <select class="form-select form-select-sm f-sem">
                                                    <?php foreach ($semesters_list as $sem): ?>
                                                        <option value="<?php echo $sem['semester_id']; ?>" <?php echo $sem['semester_id'] == $s['semester_id'] ? 'selected' : ''; ?>>
                                                            <?php echo htmlspecialchars($sem['semester_name']); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </td>
                                            <td class="text-nowrap">
                                                <button type="button" class="btn btn-sm btn-outline-secondary" title="Save"
                                                        onclick="saveSubject(<?php echo $s['subject_id']; ?>)">
                                                    <i class="fas fa-save"></i>
                                                </button>
                                                <a href="?delete_subject=<?php echo $s['subject_id']; ?>"
                                                   class="btn btn-sm btn-outline-danger" title="Delete"
                                                   onclick="return confirm('Delete this subject?')">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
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
        function saveDepartment(departmentId) {
            const input = document.querySelector('.dept-name-input[data-department-id="' + departmentId + '"]');
            const facultySelect = document.querySelector('.dept-faculty-input[data-department-id="' + departmentId + '"]');
            const params = new URLSearchParams();
            params.append('rename_department', '1');
            params.append('department_id', departmentId);
            params.append('department_name', input.value);
            params.append('faculty_id', facultySelect.value);

            fetch('manage_academics.php', { method: 'POST', body: params })
                .then(() => window.location.reload());
        }

        function saveSubject(subjectId) {
            const row = document.querySelector('tr[data-subject-id="' + subjectId + '"]');
            const params = new URLSearchParams();
            params.append('edit_subject', '1');
            params.append('subject_id', subjectId);
            params.append('subject_name', row.querySelector('.f-name').value);
            params.append('subject_code', row.querySelector('.f-code').value);
            params.append('department_id', row.querySelector('.f-dept').value);
            params.append('semester_id', row.querySelector('.f-sem').value);

            fetch('manage_academics.php', { method: 'POST', body: params })
                .then(() => window.location.reload());
        }
    </script>
</body>
</html>
