<?php
// teacher/timetable.php - Teacher views their own weekly schedule, and (optionally)
// the full timetable of their department. Saturday & Sunday are always off.
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'teacher') {
    redirect('../index.php');
}

$teacher_id = $_SESSION['teacher_id'];
$db = getDB();
$working_days = TIMETABLE_WORKING_DAYS;

$stmt = $db->prepare("SELECT t.*, d.department_name FROM teachers t LEFT JOIN departments d ON t.department_id = d.department_id WHERE t.teacher_id = ?");
$stmt->bind_param("i", $teacher_id);
$stmt->execute();
$teacher = $stmt->get_result()->fetch_assoc();

$view_mode = $_GET['view'] ?? 'mine'; // 'mine' or 'department'

$slots_by_day = array_fill_keys($working_days, []);

if ($view_mode === 'department' && !empty($teacher['department_id'])) {
    $q = "SELECT t.*, s.subject_name, s.subject_code, te.full_name as teacher_name, sem.semester_name
          FROM timetable t
          JOIN subjects s ON t.subject_id = s.subject_id
          JOIN teachers te ON t.teacher_id = te.teacher_id
          JOIN semesters sem ON t.semester_id = sem.semester_id
          WHERE t.department_id = ?
          ORDER BY sem.semester_name+0, t.start_time";
    $stmt = $db->prepare($q);
    $stmt->bind_param("i", $teacher['department_id']);
} else {
    $q = "SELECT t.*, s.subject_name, s.subject_code, sem.semester_name, dpt.department_name as dept_name
          FROM timetable t
          JOIN subjects s ON t.subject_id = s.subject_id
          JOIN semesters sem ON t.semester_id = sem.semester_id
          JOIN departments dpt ON t.department_id = dpt.department_id
          WHERE t.teacher_id = ?
          ORDER BY t.start_time";
    $stmt = $db->prepare($q);
    $stmt->bind_param("i", $teacher_id);
}
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $slots_by_day[$row['day_of_week']][] = $row;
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
        .day-head { font-weight:600; padding:8px 10px; border-radius:8px 8px 0 0; color:#fff; text-align:center; background:#059669; }
        .day-off { background:#e9ecef; color:#6c757d; text-align:center; padding:20px 10px; border-radius:8px; font-size:.85rem; }
        .day-col { min-height: 160px; background:#f8f9fa; }
        .slot-card { border:1px solid #e2e5ee; border-radius:8px; padding:8px 10px; margin-bottom:8px; font-size:.82rem; background:#fff; }
        .slot-card .time { font-weight:600; color:#059669; }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:#059669;">
        <div class="container">
            <a class="navbar-brand" href="dashboard.php"><i class="fas fa-chalkboard-teacher"></i> <?php echo APP_NAME; ?></a>
            <div class="navbar-nav ms-auto">
                <a href="dashboard.php" class="btn btn-light btn-sm me-2">Back to Dashboard</a>
                <a href="logout.php" class="btn btn-outline-light btn-sm">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4 mb-5">
        <h3 class="mb-2"><i class="fas fa-calendar-alt"></i> Weekly Timetable</h3>
        <p class="text-muted mb-3">Monday to Friday only &mdash; Saturday and Sunday are always off.</p>

        <div class="btn-group mb-4">
            <a href="?view=mine" class="btn btn-<?php echo $view_mode === 'mine' ? 'success' : 'outline-success'; ?>">
                <i class="fas fa-user"></i> My Schedule
            </a>
            <?php if (!empty($teacher['department_id'])): ?>
                <a href="?view=department" class="btn btn-<?php echo $view_mode === 'department' ? 'success' : 'outline-success'; ?>">
                    <i class="fas fa-building"></i> Full <?php echo htmlspecialchars($teacher['department_name']); ?> Timetable
                </a>
            <?php endif; ?>
        </div>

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
                                    <div class="text-muted small">Sem <?php echo htmlspecialchars($slot['semester_name']); ?></div>
                                    <?php if ($view_mode === 'department'): ?>
                                        <div class="text-muted small"><i class="fas fa-user"></i> <?php echo htmlspecialchars($slot['teacher_name']); ?></div>
                                    <?php elseif (!empty($slot['dept_name']) && $slot['dept_name'] !== ($teacher['department_name'] ?? '')): ?>
                                        <span class="badge bg-secondary" style="font-size:.6rem;"><?php echo htmlspecialchars($slot['dept_name']); ?></span>
                                    <?php endif; ?>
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
