<?php
// hod/attendance_report.php - HOD views attendance for every student, subject-wise,
// for their own department, including which teacher took the sessions.
require_once '../config.php';
$department_id = requireHOD();
$db = getDB();

$dept = $db->query("SELECT department_name FROM departments WHERE department_id = " . intval($department_id))->fetch_assoc();
$department_name = $dept['department_name'] ?? 'Your Department';

$semesters = $db->query("SELECT DISTINCT sem.semester_id, sem.semester_name FROM subjects sub
                          JOIN semesters sem ON sub.semester_id = sem.semester_id
                          WHERE sub.department_id = " . intval($department_id) . "
                          ORDER BY sem.semester_name+0");
$sections = $db->query("SELECT section_id, section_name FROM sections ORDER BY section_name");

$view_semester_id = isset($_GET['semester_id']) ? intval($_GET['semester_id']) : 0;
$view_section_id = isset($_GET['section_id']) && $_GET['section_id'] !== '' ? intval($_GET['section_id']) : 0;
$view_subject_id = isset($_GET['subject_id']) ? intval($_GET['subject_id']) : 0;

$subjects_for_form = [];
if ($view_semester_id) {
    $stmt = $db->prepare("SELECT subject_id, subject_name, subject_code FROM subjects WHERE department_id = ? AND semester_id = ? ORDER BY subject_name");
    $stmt->bind_param("ii", $department_id, $view_semester_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) { $subjects_for_form[] = $row; }
}

$teachers_for_subject = [];
$rows = [];
$subject_info = null;

if ($view_semester_id && $view_subject_id) {
    // Who has taught this subject (teacher name shown to the HOD)
    $tq = "SELECT DISTINCT te.teacher_id, te.full_name FROM attendance_sessions sess
           JOIN teachers te ON sess.teacher_id = te.teacher_id
           WHERE sess.subject_id = ? AND sess.semester_id = ?" . ($view_section_id ? " AND sess.section_id = ?" : "");
    $stmt = $db->prepare($tq);
    if ($view_section_id) { $stmt->bind_param("iii", $view_subject_id, $view_semester_id, $view_section_id); }
    else { $stmt->bind_param("ii", $view_subject_id, $view_semester_id); }
    $stmt->execute();
    $tres = $stmt->get_result();
    while ($row = $tres->fetch_assoc()) { $teachers_for_subject[] = $row['full_name']; }

    $subject_info = $db->query("SELECT subject_name, subject_code FROM subjects WHERE subject_id = " . intval($view_subject_id))->fetch_assoc();

    // Per-student attendance for this subject/semester(/section)
    $sq = "SELECT s.student_id, s.full_name, s.roll_number,
                  COUNT(DISTINCT sess.session_id) as total_sessions,
                  COUNT(DISTINCT CASE WHEN a.status='Present' THEN a.session_id END) as present_sessions
           FROM students s
           JOIN attendance_sessions sess ON sess.subject_id = ? AND sess.semester_id = s.semester_id
                  " . ($view_section_id ? " AND sess.section_id = s.section_id" : "") . "
           LEFT JOIN attendance a ON a.session_id = sess.session_id AND a.student_id = s.student_id
           WHERE s.department_id = ? AND s.semester_id = ? AND s.is_approved = 1" . ($view_section_id ? " AND s.section_id = ?" : "") . "
           GROUP BY s.student_id, s.full_name, s.roll_number
           ORDER BY s.full_name";
    $stmt = $db->prepare($sq);
    if ($view_section_id) {
        $stmt->bind_param("iiii", $view_subject_id, $department_id, $view_semester_id, $view_section_id);
    } else {
        $stmt->bind_param("iii", $view_subject_id, $department_id, $view_semester_id);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) { $rows[] = $row; }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance Report - HOD</title>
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
        <h3 class="mb-2"><i class="fas fa-chart-bar"></i> Attendance Report &mdash; <?php echo htmlspecialchars($department_name); ?></h3>
        <p class="text-muted">Pick a semester and subject to see every student's attendance for that subject, along with the teacher who took the sessions.</p>

        <form method="GET" class="row g-2 mb-4 align-items-end">
            <div class="col-md-3">
                <label class="form-label small mb-1">Semester *</label>
                <select name="semester_id" class="form-select" required onchange="this.form.submit()">
                    <option value="">Select Semester</option>
                    <?php $semesters->data_seek(0); while ($sem = $semesters->fetch_assoc()): ?>
                        <option value="<?php echo $sem['semester_id']; ?>" <?php echo $view_semester_id == $sem['semester_id'] ? 'selected' : ''; ?>>
                            Semester <?php echo htmlspecialchars($sem['semester_name']); ?>
                        </option>
                    <?php endwhile; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-1">Section (optional)</label>
                <select name="section_id" class="form-select" onchange="this.form.submit()">
                    <option value="">All sections</option>
                    <?php $sections->data_seek(0); while ($sec = $sections->fetch_assoc()): ?>
                        <option value="<?php echo $sec['section_id']; ?>" <?php echo $view_section_id == $sec['section_id'] ? 'selected' : ''; ?>>
                            Section <?php echo htmlspecialchars($sec['section_name']); ?>
                        </option>
                    <?php endwhile; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small mb-1">Subject *</label>
                <select name="subject_id" class="form-select" <?php echo empty($subjects_for_form) ? 'disabled' : ''; ?> onchange="this.form.submit()">
                    <option value="">Select Subject</option>
                    <?php foreach ($subjects_for_form as $sub): ?>
                        <option value="<?php echo $sub['subject_id']; ?>" <?php echo $view_subject_id == $sub['subject_id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($sub['subject_code'] . ' - ' . $sub['subject_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>

        <?php if ($view_semester_id && $view_subject_id): ?>
            <div class="card mb-3">
                <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h5 class="mb-1"><?php echo htmlspecialchars(($subject_info['subject_code'] ?? '') . ' - ' . ($subject_info['subject_name'] ?? '')); ?></h5>
                        <div class="text-muted small">
                            <i class="fas fa-chalkboard-teacher"></i> Taught by:
                            <?php echo !empty($teachers_for_subject) ? htmlspecialchars(implode(', ', $teachers_for_subject)) : 'No sessions recorded yet'; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header text-white" style="background:#5B3A8E;">
                    <i class="fas fa-list"></i> Student Attendance
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover">
                            <thead>
                                <tr><th>Roll #</th><th>Student</th><th>Present</th><th>Total Sessions</th><th>Percentage</th></tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($rows)): foreach ($rows as $r):
                                    $pct = $r['total_sessions'] > 0 ? round(($r['present_sessions'] / $r['total_sessions']) * 100, 1) : 0;
                                    $badge = $pct >= 75 ? 'success' : ($pct >= 50 ? 'warning' : 'danger');
                                ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($r['roll_number']); ?></td>
                                        <td><?php echo htmlspecialchars($r['full_name']); ?></td>
                                        <td><?php echo $r['present_sessions']; ?></td>
                                        <td><?php echo $r['total_sessions']; ?></td>
                                        <td><span class="badge bg-<?php echo $badge; ?>"><?php echo $pct; ?>%</span></td>
                                    </tr>
                                <?php endforeach; else: ?>
                                    <tr><td colspan="5" class="text-center text-muted">No students or sessions found for this selection.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <div class="alert alert-info">Select a semester and a subject above to view attendance.</div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
