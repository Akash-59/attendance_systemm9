<?php
// hod/timetable.php - HOD builds & edits the weekly timetable for their department
// Saturday and Sunday are always off - only Monday-Friday slots can be created.
require_once '../config.php';
$department_id = requireHOD();
$db = getDB();
$message = '';
$message_type = '';

$working_days = TIMETABLE_WORKING_DAYS;

// ------------------------------------------------------------------
// Add a new slot
// ------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_slot'])) {
    $semester_id = intval($_POST['semester_id'] ?? 0);
    $section_id = !empty($_POST['section_id']) ? intval($_POST['section_id']) : null;
    $subject_id = intval($_POST['subject_id'] ?? 0);
    $teacher_id = intval($_POST['teacher_id'] ?? 0);
    $day_of_week = $_POST['day_of_week'] ?? '';
    $start_time = $_POST['start_time'] ?? '';
    $end_time = $_POST['end_time'] ?? '';
    $room = sanitize($_POST['room'] ?? '');

    if (!$semester_id || !$subject_id || !$teacher_id || !in_array($day_of_week, $working_days) || !$start_time || !$end_time) {
        $message = 'Please fill semester, subject, teacher, day, and both times (Saturday & Sunday are always off).';
        $message_type = 'danger';
    } elseif ($start_time >= $end_time) {
        $message = 'End time must be after start time.'; $message_type = 'danger';
    } else {
        // Conflict check: is this teacher already booked at an overlapping time, on this day, anywhere?
        $conflict_q = "SELECT t.timetable_id, s.subject_name, d.department_name FROM timetable t
                        JOIN subjects s ON t.subject_id = s.subject_id
                        JOIN departments d ON t.department_id = d.department_id
                        WHERE t.teacher_id = ? AND t.day_of_week = ?
                          AND NOT (t.end_time <= ? OR t.start_time >= ?)";
        $cstmt = $db->prepare($conflict_q);
        $cstmt->bind_param("isss", $teacher_id, $day_of_week, $start_time, $end_time);
        $cstmt->execute();
        $conflict = $cstmt->get_result()->fetch_assoc();

        if ($conflict) {
            $message = 'That teacher is already scheduled for "' . htmlspecialchars($conflict['subject_name']) . '" ('
                      . htmlspecialchars($conflict['department_name']) . ') at an overlapping time on ' . $day_of_week . '.';
            $message_type = 'danger';
        } else {
            $created_by = $_SESSION['viewer_id'];
            $stmt = $db->prepare("INSERT INTO timetable (department_id, semester_id, section_id, subject_id, teacher_id, day_of_week, start_time, end_time, room, created_by)
                                   VALUES (?,?,?,?,?,?,?,?,?,?)");
            $stmt->bind_param("iiiiissssi", $department_id, $semester_id, $section_id, $subject_id, $teacher_id, $day_of_week, $start_time, $end_time, $room, $created_by);
            if ($stmt->execute()) {
                $message = 'Timetable slot added!'; $message_type = 'success';
            } else {
                $message = 'Failed to add slot: ' . $db->error; $message_type = 'danger';
            }
        }
    }
}

// ------------------------------------------------------------------
// Update existing slot
// ------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_slot'])) {
    $timetable_id = intval($_POST['timetable_id'] ?? 0);
    $subject_id = intval($_POST['subject_id'] ?? 0);
    $teacher_id = intval($_POST['teacher_id'] ?? 0);
    $day_of_week = $_POST['day_of_week'] ?? '';
    $start_time = $_POST['start_time'] ?? '';
    $end_time = $_POST['end_time'] ?? '';
    $room = sanitize($_POST['room'] ?? '');

    if ($timetable_id && $subject_id && $teacher_id && in_array($day_of_week, $working_days) && $start_time < $end_time) {
        $conflict_q = "SELECT timetable_id FROM timetable
                        WHERE teacher_id = ? AND day_of_week = ? AND timetable_id != ?
                          AND NOT (end_time <= ? OR start_time >= ?)";
        $cstmt = $db->prepare($conflict_q);
        $cstmt->bind_param("isiss", $teacher_id, $day_of_week, $timetable_id, $start_time, $end_time);
        $cstmt->execute();
        if ($cstmt->get_result()->num_rows > 0) {
            $message = 'That teacher already has another class overlapping this time.'; $message_type = 'danger';
        } else {
            $stmt = $db->prepare("UPDATE timetable SET subject_id=?, teacher_id=?, day_of_week=?, start_time=?, end_time=?, room=?
                                   WHERE timetable_id=? AND department_id=?");
            $stmt->bind_param("iisssiii", $subject_id, $teacher_id, $day_of_week, $start_time, $end_time, $room, $timetable_id, $department_id);
            $stmt->execute();
            $message = 'Slot updated!'; $message_type = 'success';
        }
    }
}

// ------------------------------------------------------------------
// Delete slot
// ------------------------------------------------------------------
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $timetable_id = intval($_GET['delete']);
    $stmt = $db->prepare("DELETE FROM timetable WHERE timetable_id = ? AND department_id = ?");
    $stmt->bind_param("ii", $timetable_id, $department_id);
    $stmt->execute();
    $message = 'Slot removed!'; $message_type = 'success';
}

$dept = $db->query("SELECT department_name FROM departments WHERE department_id = " . intval($department_id))->fetch_assoc();
$department_name = $dept['department_name'] ?? 'Your Department';

// Filters: which semester/section are we viewing?
$semesters = $db->query("SELECT DISTINCT sem.semester_id, sem.semester_name FROM subjects sub
                          JOIN semesters sem ON sub.semester_id = sem.semester_id
                          WHERE sub.department_id = " . intval($department_id) . "
                          ORDER BY sem.semester_name+0");
$sections = $db->query("SELECT section_id, section_name FROM sections ORDER BY section_name");

$view_semester_id = isset($_GET['semester_id']) ? intval($_GET['semester_id']) : 0;
$view_section_id = isset($_GET['section_id']) && $_GET['section_id'] !== '' ? intval($_GET['section_id']) : null;

// Subjects for the add-slot form (only this dept + chosen semester)
$subjects_for_form = [];
if ($view_semester_id) {
    $stmt = $db->prepare("SELECT subject_id, subject_name, subject_code FROM subjects WHERE department_id = ? AND semester_id = ? ORDER BY subject_name");
    $stmt->bind_param("ii", $department_id, $view_semester_id);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) { $subjects_for_form[] = $row; }
}

// Teachers: own department first, then all other faculty (for cross-department teaching, e.g. an
// IT teacher who also teaches a Software Engineering class)
$own_teachers = [];
$r = $db->query("SELECT teacher_id, full_name FROM teachers WHERE department_id = " . intval($department_id) . " ORDER BY full_name");
while ($row = $r->fetch_assoc()) { $own_teachers[] = $row; }

$other_teachers = [];
$r = $db->query("SELECT t.teacher_id, t.full_name, d.department_name FROM teachers t
                  LEFT JOIN departments d ON t.department_id = d.department_id
                  WHERE t.department_id != " . intval($department_id) . " OR t.department_id IS NULL
                  ORDER BY d.department_name, t.full_name");
while ($row = $r->fetch_assoc()) { $other_teachers[] = $row; }

// Existing timetable slots for the chosen semester/section
$slots_by_day = array_fill_keys($working_days, []);
if ($view_semester_id) {
    $q = "SELECT t.*, s.subject_name, s.subject_code, te.full_name as teacher_name, dpt.department_name as teacher_dept
          FROM timetable t
          JOIN subjects s ON t.subject_id = s.subject_id
          JOIN teachers te ON t.teacher_id = te.teacher_id
          LEFT JOIN departments dpt ON te.department_id = dpt.department_id
          WHERE t.department_id = ? AND t.semester_id = ?" . ($view_section_id !== null ? " AND (t.section_id = ? OR t.section_id IS NULL)" : "") . "
          ORDER BY t.start_time";
    $stmt = $db->prepare($q);
    if ($view_section_id !== null) {
        $stmt->bind_param("iii", $department_id, $view_semester_id, $view_section_id);
    } else {
        $stmt->bind_param("ii", $department_id, $view_semester_id);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $slots_by_day[$row['day_of_week']][] = $row;
    }
}

$edit_slot = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $stmt = $db->prepare("SELECT * FROM timetable WHERE timetable_id = ? AND department_id = ?");
    $stmt->bind_param("ii", $_GET['edit'], $department_id);
    $stmt->execute();
    $edit_slot = $stmt->get_result()->fetch_assoc();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Timetable - HOD</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .day-col { min-height: 160px; }
        .day-head { font-weight:600; padding:8px 10px; border-radius:8px 8px 0 0; color:#fff; text-align:center; }
        .day-off { background:#e9ecef; color:#6c757d; text-align:center; padding:20px 10px; border-radius:8px; font-size:.85rem; }
        .slot-card { border:1px solid var(--border,#e2e5ee); border-radius:8px; padding:8px 10px; margin-bottom:8px; font-size:.82rem; background:#fff; }
        .slot-card .time { font-weight:600; color:#5B3A8E; }
        .slot-card .actions a { font-size:.72rem; }
    </style>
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
        <h3 class="mb-2"><i class="fas fa-calendar-alt"></i> Weekly Timetable &mdash; <?php echo htmlspecialchars($department_name); ?></h3>
        <p class="text-muted mb-3">Monday to Friday only &mdash; Saturday and Sunday are automatically off for every class. Pick a semester (and optionally a section) to view or edit its schedule.</p>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                <?php echo $message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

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
                        <option value="<?php echo $sec['section_id']; ?>" <?php echo ($view_section_id !== null && $view_section_id == $sec['section_id']) ? 'selected' : ''; ?>>
                            Section <?php echo htmlspecialchars($sec['section_name']); ?>
                        </option>
                    <?php endwhile; ?>
                </select>
            </div>
        </form>

        <?php if (!$view_semester_id): ?>
            <div class="alert alert-info">Select a semester above to view or build its timetable. If no semesters appear, add subjects first in <a href="manage_subjects.php">Manage Subjects</a>.</div>
        <?php else: ?>

        <div class="row g-4">
            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header text-white" style="background:<?php echo $edit_slot ? '#B1802F' : '#1E3A6D'; ?>;">
                        <i class="fas fa-<?php echo $edit_slot ? 'edit' : 'plus'; ?>"></i>
                        <?php echo $edit_slot ? 'Edit Slot' : 'Add Timetable Slot'; ?>
                    </div>
                    <div class="card-body">
                        <?php if (empty($subjects_for_form)): ?>
                            <p class="text-muted small">No subjects exist yet for this semester. Add one in <a href="manage_subjects.php">Manage Subjects</a> first.</p>
                        <?php else: ?>
                        <form method="POST">
                            <input type="hidden" name="semester_id" value="<?php echo $view_semester_id; ?>">
                            <?php if ($view_section_id !== null): ?>
                                <input type="hidden" name="section_id" value="<?php echo $view_section_id; ?>">
                            <?php endif; ?>
                            <?php if ($edit_slot): ?>
                                <input type="hidden" name="timetable_id" value="<?php echo $edit_slot['timetable_id']; ?>">
                            <?php endif; ?>

                            <div class="mb-2">
                                <label class="form-label small mb-1">Subject *</label>
                                <select name="subject_id" class="form-select" required>
                                    <?php foreach ($subjects_for_form as $sub): ?>
                                        <option value="<?php echo $sub['subject_id']; ?>"
                                            <?php echo (isset($edit_slot['subject_id']) && $edit_slot['subject_id'] == $sub['subject_id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($sub['subject_code'] . ' - ' . $sub['subject_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="mb-2">
                                <label class="form-label small mb-1">Teacher *</label>
                                <select name="teacher_id" class="form-select" required>
                                    <optgroup label="<?php echo htmlspecialchars($department_name); ?> (your department)">
                                        <?php foreach ($own_teachers as $t): ?>
                                            <option value="<?php echo $t['teacher_id']; ?>"
                                                <?php echo (isset($edit_slot['teacher_id']) && $edit_slot['teacher_id'] == $t['teacher_id']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($t['full_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                    <optgroup label="Other departments / faculty">
                                        <?php foreach ($other_teachers as $t): ?>
                                            <option value="<?php echo $t['teacher_id']; ?>"
                                                <?php echo (isset($edit_slot['teacher_id']) && $edit_slot['teacher_id'] == $t['teacher_id']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($t['full_name'] . ' (' . ($t['department_name'] ?? 'N/A') . ')'); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                </select>
                                <div class="form-text">Pick a teacher from another department if they also teach a class here (e.g. an IT teacher taking a Software Engineering section).</div>
                            </div>

                            <div class="mb-2">
                                <label class="form-label small mb-1">Day *</label>
                                <select name="day_of_week" class="form-select" required>
                                    <?php foreach ($working_days as $d): ?>
                                        <option value="<?php echo $d; ?>" <?php echo (isset($edit_slot['day_of_week']) && $edit_slot['day_of_week'] === $d) ? 'selected' : ''; ?>><?php echo $d; ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-text">Saturday &amp; Sunday are not selectable - always off.</div>
                            </div>

                            <div class="row">
                                <div class="col-6 mb-2">
                                    <label class="form-label small mb-1">Start *</label>
                                    <input type="time" name="start_time" class="form-control" required
                                           value="<?php echo htmlspecialchars($edit_slot['start_time'] ?? ''); ?>">
                                </div>
                                <div class="col-6 mb-2">
                                    <label class="form-label small mb-1">End *</label>
                                    <input type="time" name="end_time" class="form-control" required
                                           value="<?php echo htmlspecialchars($edit_slot['end_time'] ?? ''); ?>">
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label small mb-1">Room</label>
                                <input type="text" name="room" class="form-control" placeholder="e.g. Lab 2, Room 305"
                                       value="<?php echo htmlspecialchars($edit_slot['room'] ?? ''); ?>">
                            </div>

                            <?php if ($edit_slot): ?>
                                <button type="submit" name="update_slot" class="btn text-white w-100" style="background:#B1802F;">Save Changes</button>
                                <a href="?semester_id=<?php echo $view_semester_id; ?>&section_id=<?php echo $view_section_id; ?>" class="btn btn-outline-secondary w-100 mt-2">Cancel</a>
                            <?php else: ?>
                                <button type="submit" name="add_slot" class="btn text-white w-100" style="background:#1E3A6D;">
                                    <i class="fas fa-plus"></i> Add Slot
                                </button>
                            <?php endif; ?>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="col-lg-8">
                <div class="row g-2">
                    <?php foreach (['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'] as $day): ?>
                        <?php $is_off = !in_array($day, $working_days); ?>
                        <div class="col">
                            <div class="day-head" style="background:<?php echo $is_off ? '#adb5bd' : '#5B3A8E'; ?>;"><?php echo substr($day,0,3); ?></div>
                            <div class="day-col p-1" style="background:#f8f9fa;">
                                <?php if ($is_off): ?>
                                    <div class="day-off"><i class="fas fa-mug-hot"></i><br>Off</div>
                                <?php else: ?>
                                    <?php if (empty($slots_by_day[$day])): ?>
                                        <div class="text-muted small text-center p-2">No class</div>
                                    <?php else: foreach ($slots_by_day[$day] as $slot): ?>
                                        <div class="slot-card">
                                            <div class="time"><?php echo substr($slot['start_time'],0,5) . ' - ' . substr($slot['end_time'],0,5); ?></div>
                                            <div><?php echo htmlspecialchars($slot['subject_code']); ?></div>
                                            <div class="text-muted"><?php echo htmlspecialchars($slot['teacher_name']); ?>
                                                <?php if (($slot['teacher_dept'] ?? '') !== $department_name): ?>
                                                    <span class="badge bg-secondary" style="font-size:.6rem;"><?php echo htmlspecialchars($slot['teacher_dept'] ?? ''); ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <?php if (!empty($slot['room'])): ?><div class="text-muted small"><i class="fas fa-door-open"></i> <?php echo htmlspecialchars($slot['room']); ?></div><?php endif; ?>
                                            <div class="actions mt-1">
                                                <a href="?semester_id=<?php echo $view_semester_id; ?>&section_id=<?php echo $view_section_id; ?>&edit=<?php echo $slot['timetable_id']; ?>">Edit</a> |
                                                <a href="?semester_id=<?php echo $view_semester_id; ?>&section_id=<?php echo $view_section_id; ?>&delete=<?php echo $slot['timetable_id']; ?>"
                                                   onclick="return confirm('Remove this slot?')">Delete</a>
                                            </div>
                                        </div>
                                    <?php endforeach; endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
