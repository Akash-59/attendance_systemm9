<?php
// student/timetable.php - Student views the weekly timetable for their own
// department, semester & section. Saturday & Sunday are always off.
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'student') {
    redirect('../index.php');
}

$student_id = $_SESSION['student_id'];
$db = getDB();
$working_days = TIMETABLE_WORKING_DAYS;

$stmt = $db->prepare("SELECT s.*, d.department_name, sem.semester_name, sec.section_name
                       FROM students s
                       LEFT JOIN departments d ON s.department_id = d.department_id
                       LEFT JOIN semesters sem ON s.semester_id = sem.semester_id
                       LEFT JOIN sections sec ON s.section_id = sec.section_id
                       WHERE s.student_id = ?");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$student = $stmt->get_result()->fetch_assoc();

$slots_by_day = array_fill_keys($working_days, []);

if (!empty($student['department_id']) && !empty($student['semester_id'])) {
    $q = "SELECT t.*, s.subject_name, s.subject_code, te.full_name as teacher_name
          FROM timetable t
          JOIN subjects s ON t.subject_id = s.subject_id
          JOIN teachers te ON t.teacher_id = te.teacher_id
          WHERE t.department_id = ? AND t.semester_id = ?
                AND (t.section_id = ? OR t.section_id IS NULL)
          ORDER BY t.start_time";
    $stmt = $db->prepare($q);
    $stmt->bind_param("iii", $student['department_id'], $student['semester_id'], $student['section_id']);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $slots_by_day[$row['day_of_week']][] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Timetable - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .day-head { font-weight:600; padding:8px 10px; border-radius:8px 8px 0 0; color:#fff; text-align:center; background:#2563EB; }
        .day-off { background:#e9ecef; color:#6c757d; text-align:center; padding:20px 10px; border-radius:8px; font-size:.85rem; }
        .day-col { min-height: 160px; background:#f8f9fa; }
        .slot-card { border:1px solid #e2e5ee; border-radius:8px; padding:8px 10px; margin-bottom:8px; font-size:.82rem; background:#fff; }
        .slot-card .time { font-weight:600; color:#2563EB; }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:#2563EB;">
        <div class="container">
            <a class="navbar-brand" href="dashboard.php"><i class="fas fa-user-graduate"></i> <?php echo APP_NAME; ?></a>
            <div class="navbar-nav ms-auto">
                <a href="dashboard.php" class="btn btn-light btn-sm me-2">Back to Dashboard</a>
                <a href="logout.php" class="btn btn-outline-light btn-sm">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4 mb-5">
        <h3 class="mb-2"><i class="fas fa-calendar-alt"></i> My Weekly Timetable</h3>
        <p class="text-muted mb-3">
            <?php echo htmlspecialchars($student['department_name'] ?? ''); ?> &middot;
            Semester <?php echo htmlspecialchars($student['semester_name'] ?? '-'); ?> &middot;
            Section <?php echo htmlspecialchars($student['section_name'] ?? '-'); ?>
            &mdash; Monday to Friday only, Saturday &amp; Sunday are always off.
        </p>

        <div class="row g-2">
            <?php foreach (['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'] as $day): ?>
                <?php $is_off = !in_array($day, $working_days); ?>
                <div class="col">
                    <div class="day-head" style="<?php echo $is_off ? 'background:#adb5bd;' : ''; ?>"><?php echo substr($day,0,3); ?></div>
                    <div class="day-col p-1">
                        <?php if ($is_off): ?>
                            <div class="day-off"><i class="fas fa-mug-hot"></i><br>Off</div>
                        <?php else: ?>
                            <?php if (empty($slots_by_day[$day])): ?>
                                <div class="text-muted small text-center p-2">No class</div>
                            <?php else: foreach ($slots_by_day[$day] as $slot): ?>
                                <div class="slot-card">
                                    <div class="time"><?php echo substr($slot['start_time'],0,5) . ' - ' . substr($slot['end_time'],0,5); ?></div>
                                    <div><?php echo htmlspecialchars($slot['subject_code']); ?></div>
                                    <div class="text-muted small"><i class="fas fa-user"></i> <?php echo htmlspecialchars($slot['teacher_name']); ?></div>
                                    <?php if (!empty($slot['room'])): ?><div class="text-muted small"><i class="fas fa-door-open"></i> <?php echo htmlspecialchars($slot['room']); ?></div><?php endif; ?>
                                </div>
                            <?php endforeach; endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<?php include '../includes/floating_chatbot.php'; ?>
</body>
</html>
