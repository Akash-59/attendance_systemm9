<?php
// admin/timetable.php - Timetable module (Phase 2)
require_once '../config.php';
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') { redirect('../index.php'); }
$db = getDB();

if (isset($_POST['add_slot'])) {
    $stmt = $db->prepare(
        "INSERT INTO timetable (subject_id, teacher_id, department_id, semester_id, section_id, day_of_week, start_time, end_time, room)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $stmt->bind_param('iiiiissss',
        $_POST['subject_id'], $_POST['teacher_id'], $_POST['department_id'], $_POST['semester_id'], $_POST['section_id'],
        $_POST['day_of_week'], $_POST['start_time'], $_POST['end_time'], $_POST['room']
    );
    $stmt->execute();
    $msg = "Timetable slot added.";
}
if (isset($_POST['delete_slot'])) {
    $db->query("DELETE FROM timetable WHERE timetable_id = " . (int)$_POST['timetable_id']);
    $msg = "Slot removed.";
}

$slots = $db->query(
    "SELECT tt.*, sub.subject_name, t.full_name as teacher_name, sec.section_name
     FROM timetable tt
     LEFT JOIN subjects sub ON sub.subject_id = tt.subject_id
     LEFT JOIN teachers t ON t.teacher_id = tt.teacher_id
     LEFT JOIN sections sec ON sec.section_id = tt.section_id
     ORDER BY FIELD(day_of_week,'Mon','Tue','Wed','Thu','Fri','Sat','Sun'), start_time"
)->fetch_all(MYSQLI_ASSOC);
$subjects = $db->query("SELECT subject_id, subject_name FROM subjects ORDER BY subject_name")->fetch_all(MYSQLI_ASSOC);
$teachers = $db->query("SELECT teacher_id, full_name FROM teachers ORDER BY full_name")->fetch_all(MYSQLI_ASSOC);
$departments = $db->query("SELECT department_id, department_name FROM departments ORDER BY department_name")->fetch_all(MYSQLI_ASSOC);
$semesters = $db->query("SELECT semester_id, semester_name FROM semesters ORDER BY semester_id")->fetch_all(MYSQLI_ASSOC);
$sections = $db->query("SELECT section_id, section_name FROM sections ORDER BY section_name")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Timetable';
require_once '../includes/admin_ai_header.php';
?>
<h3><i class="fas fa-clock"></i> Timetable</h3>
<?php if (!empty($msg)): ?><div class="alert alert-success"><?php echo $msg; ?></div><?php endif; ?>

<form method="post" class="metric-card mb-4 row g-2">
    <div class="col-md-2"><label class="form-label">Subject</label><select name="subject_id" class="form-select" required><?php foreach ($subjects as $s): ?><option value="<?php echo $s['subject_id']; ?>"><?php echo htmlspecialchars($s['subject_name']); ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><label class="form-label">Teacher</label><select name="teacher_id" class="form-select" required><?php foreach ($teachers as $t): ?><option value="<?php echo $t['teacher_id']; ?>"><?php echo htmlspecialchars($t['full_name']); ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><label class="form-label">Department</label><select name="department_id" class="form-select"><?php foreach ($departments as $d): ?><option value="<?php echo $d['department_id']; ?>"><?php echo htmlspecialchars($d['department_name']); ?></option><?php endforeach; ?></select></div>
    <div class="col-md-1"><label class="form-label">Semester</label><select name="semester_id" class="form-select"><?php foreach ($semesters as $s): ?><option value="<?php echo $s['semester_id']; ?>"><?php echo htmlspecialchars($s['semester_name']); ?></option><?php endforeach; ?></select></div>
    <div class="col-md-1"><label class="form-label">Section</label><select name="section_id" class="form-select"><?php foreach ($sections as $s): ?><option value="<?php echo $s['section_id']; ?>"><?php echo htmlspecialchars($s['section_name']); ?></option><?php endforeach; ?></select></div>
    <div class="col-md-1"><label class="form-label">Day</label><select name="day_of_week" class="form-select"><?php foreach (['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $d): ?><option value="<?php echo $d; ?>"><?php echo $d; ?></option><?php endforeach; ?></select></div>
    <div class="col-md-1"><label class="form-label">Start</label><input type="time" name="start_time" class="form-control" required></div>
    <div class="col-md-1"><label class="form-label">End</label><input type="time" name="end_time" class="form-control" required></div>
    <div class="col-md-1"><label class="form-label">Room</label><input name="room" class="form-control" placeholder="Rm 101"></div>
    <div class="col-12"><button class="btn btn-primary mt-2" name="add_slot" value="1">Add Slot</button></div>
</form>

<div class="table-responsive metric-card">
    <table class="table table-sm align-middle mb-0">
        <thead><tr><th>Day</th><th>Time</th><th>Subject</th><th>Teacher</th><th>Section</th><th>Room</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($slots as $s): ?>
        <tr>
            <td><?php echo $s['day_of_week']; ?></td>
            <td><?php echo substr($s['start_time'],0,5); ?>-<?php echo substr($s['end_time'],0,5); ?></td>
            <td><?php echo htmlspecialchars($s['subject_name'] ?? '—'); ?></td>
            <td><?php echo htmlspecialchars($s['teacher_name'] ?? '—'); ?></td>
            <td><?php echo htmlspecialchars($s['section_name'] ?? '—'); ?></td>
            <td><?php echo htmlspecialchars($s['room'] ?? '—'); ?></td>
            <td><form method="post"><input type="hidden" name="timetable_id" value="<?php echo $s['timetable_id']; ?>"><button class="btn btn-sm btn-outline-danger" name="delete_slot" value="1">✕</button></form></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require_once '../includes/admin_ai_footer.php'; ?>
