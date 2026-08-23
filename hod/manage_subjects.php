<?php
// hod/manage_subjects.php - HOD adds / edits / deletes subjects for their own department
require_once '../config.php';
$department_id = requireHOD();
$db = getDB();
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_subject'])) {
    $subject_name = sanitize($_POST['subject_name'] ?? '');
    $subject_code = sanitize($_POST['subject_code'] ?? '');
    $semester_id = intval($_POST['semester_id'] ?? 0);
    $book_title = sanitize($_POST['book_title'] ?? '');
    $book_author = sanitize($_POST['book_author'] ?? '');
    $book_link = sanitize($_POST['book_link'] ?? '');
    $book_title = $book_title !== '' ? $book_title : null;
    $book_author = $book_author !== '' ? $book_author : null;
    $book_link = $book_link !== '' ? $book_link : null;

    if (empty($subject_name) || empty($subject_code) || !$semester_id) {
        $message = 'Subject name, code and semester are required'; $message_type = 'danger';
    } else {
        $stmt = $db->prepare("INSERT INTO subjects (subject_name, subject_code, department_id, semester_id, book_title, book_author, book_link) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssiisss", $subject_name, $subject_code, $department_id, $semester_id, $book_title, $book_author, $book_link);
        if ($stmt->execute()) {
            $message = 'Subject added!'; $message_type = 'success';
        } else {
            $message = 'Failed to add subject: ' . $db->error; $message_type = 'danger';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_subject'])) {
    $subject_id = intval($_POST['subject_id'] ?? 0);
    $subject_name = sanitize($_POST['subject_name'] ?? '');
    $subject_code = sanitize($_POST['subject_code'] ?? '');
    $semester_id = intval($_POST['semester_id'] ?? 0);
    $book_title = sanitize($_POST['book_title'] ?? '');
    $book_author = sanitize($_POST['book_author'] ?? '');
    $book_link = sanitize($_POST['book_link'] ?? '');
    $book_title = $book_title !== '' ? $book_title : null;
    $book_author = $book_author !== '' ? $book_author : null;
    $book_link = $book_link !== '' ? $book_link : null;

    if ($subject_id && $subject_name && $subject_code && $semester_id) {
        $stmt = $db->prepare("UPDATE subjects SET subject_name=?, subject_code=?, semester_id=?, book_title=?, book_author=?, book_link=?
                              WHERE subject_id=? AND department_id=?");
        $stmt->bind_param("ssisssii", $subject_name, $subject_code, $semester_id, $book_title, $book_author, $book_link, $subject_id, $department_id);
        $stmt->execute();
        $message = 'Subject updated!'; $message_type = 'success';
    }
}

if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $subject_id = intval($_GET['delete']);
    $stmt = $db->prepare("DELETE FROM subjects WHERE subject_id = ? AND department_id = ?");
    $stmt->bind_param("ii", $subject_id, $department_id);
    if ($stmt->execute() && $stmt->affected_rows > 0) {
        $message = 'Subject deleted!'; $message_type = 'success';
    } else {
        $message = 'Could not delete subject - it may already have attendance sessions or timetable entries.'; $message_type = 'danger';
    }
}

$edit_subject = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $stmt = $db->prepare("SELECT * FROM subjects WHERE subject_id = ? AND department_id = ?");
    $stmt->bind_param("ii", $_GET['edit'], $department_id);
    $stmt->execute();
    $edit_subject = $stmt->get_result()->fetch_assoc();
}

$dept = $db->query("SELECT department_name FROM departments WHERE department_id = " . intval($department_id))->fetch_assoc();
$department_name = $dept['department_name'] ?? 'Your Department';

$semesters = $db->query("SELECT semester_id, semester_name FROM semesters ORDER BY semester_name+0");

$subjects = $db->query("SELECT sub.*, sem.semester_name FROM subjects sub
                         LEFT JOIN semesters sem ON sub.semester_id = sem.semester_id
                         WHERE sub.department_id = " . intval($department_id) . "
                         ORDER BY sem.semester_name+0, sub.subject_name");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Subjects - HOD</title>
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
        <h3 class="mb-3"><i class="fas fa-book-open"></i> Manage Subjects &mdash; <?php echo htmlspecialchars($department_name); ?></h3>
        <p class="text-muted">Add, edit, or remove subjects for any semester of your department. Attaching a recommended book is optional but shows up for teachers and students.</p>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                <?php echo htmlspecialchars($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="row g-4">
            <div class="col-md-4">
                <div class="card">
                    <div class="card-header text-white" style="background:<?php echo $edit_subject ? '#B1802F' : '#0f766e'; ?>;">
                        <h5 class="mb-0">
                            <i class="fas fa-<?php echo $edit_subject ? 'edit' : 'plus'; ?>"></i>
                            <?php echo $edit_subject ? 'Edit Subject' : 'Add Subject'; ?>
                        </h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <?php if ($edit_subject): ?>
                                <input type="hidden" name="subject_id" value="<?php echo $edit_subject['subject_id']; ?>">
                            <?php endif; ?>
                            <div class="mb-3">
                                <label class="form-label">Subject Name *</label>
                                <input type="text" class="form-control" name="subject_name" required
                                       value="<?php echo htmlspecialchars($edit_subject['subject_name'] ?? ''); ?>">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Subject / Course Code *</label>
                                <input type="text" class="form-control" name="subject_code" required
                                       value="<?php echo htmlspecialchars($edit_subject['subject_code'] ?? ''); ?>">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Semester *</label>
                                <select class="form-select" name="semester_id" required>
                                    <option value="">Select Semester</option>
                                    <?php $semesters->data_seek(0); while ($s = $semesters->fetch_assoc()): ?>
                                        <option value="<?php echo $s['semester_id']; ?>"
                                            <?php echo (isset($edit_subject['semester_id']) && $edit_subject['semester_id'] == $s['semester_id']) ? 'selected' : ''; ?>>
                                            Semester <?php echo htmlspecialchars($s['semester_name']); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            <hr>
                            <div class="mb-2 small text-muted">Recommended book (optional)</div>
                            <div class="mb-3">
                                <input type="text" class="form-control" name="book_title" placeholder="Book title"
                                       value="<?php echo htmlspecialchars($edit_subject['book_title'] ?? ''); ?>">
                            </div>
                            <div class="mb-3">
                                <input type="text" class="form-control" name="book_author" placeholder="Author"
                                       value="<?php echo htmlspecialchars($edit_subject['book_author'] ?? ''); ?>">
                            </div>
                            <div class="mb-3">
                                <input type="url" class="form-control" name="book_link" placeholder="Link (PDF / store / library)"
                                       value="<?php echo htmlspecialchars($edit_subject['book_link'] ?? ''); ?>">
                            </div>
                            <?php if ($edit_subject): ?>
                                <button type="submit" name="update_subject" class="btn text-white w-100" style="background:#B1802F;">
                                    <i class="fas fa-save"></i> Update Subject
                                </button>
                                <a href="manage_subjects.php" class="btn btn-outline-secondary w-100 mt-2">Cancel</a>
                            <?php else: ?>
                                <button type="submit" name="add_subject" class="btn text-white w-100" style="background:#0f766e;">
                                    <i class="fas fa-plus"></i> Add Subject
                                </button>
                            <?php endif; ?>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-md-8">
                <div class="card">
                    <div class="card-header text-white" style="background:#0f766e;">
                        <h5 class="mb-0"><i class="fas fa-list"></i> Subjects in <?php echo htmlspecialchars($department_name); ?></h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped table-hover">
                                <thead>
                                    <tr><th>Semester</th><th>Code</th><th>Subject</th><th>Book</th><th>Action</th></tr>
                                </thead>
                                <tbody>
                                    <?php if ($subjects->num_rows > 0): while ($s = $subjects->fetch_assoc()): ?>
                                        <tr>
                                            <td>Sem <?php echo htmlspecialchars($s['semester_name'] ?? '-'); ?></td>
                                            <td><span class="mono"><?php echo htmlspecialchars($s['subject_code']); ?></span></td>
                                            <td><?php echo htmlspecialchars($s['subject_name']); ?></td>
                                            <td>
                                                <?php if (!empty($s['book_title'])): ?>
                                                    <?php if (!empty($s['book_link'])): ?>
                                                        <a href="<?php echo htmlspecialchars($s['book_link']); ?>" target="_blank"><?php echo htmlspecialchars($s['book_title']); ?></a>
                                                    <?php else: ?>
                                                        <?php echo htmlspecialchars($s['book_title']); ?>
                                                    <?php endif; ?>
                                                    <?php if (!empty($s['book_author'])): ?>
                                                        <div class="text-muted small">by <?php echo htmlspecialchars($s['book_author']); ?></div>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <span class="text-muted small">Not set</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <a href="?edit=<?php echo $s['subject_id']; ?>" class="btn btn-sm btn-outline-warning">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <a href="?delete=<?php echo $s['subject_id']; ?>" class="btn btn-sm btn-danger"
                                                   onclick="return confirm('Delete this subject?')">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endwhile; else: ?>
                                        <tr><td colspan="5" class="text-center">No subjects yet in this department</td></tr>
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
