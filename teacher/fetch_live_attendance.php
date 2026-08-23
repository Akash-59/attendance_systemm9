<?php
// teacher/fetch_live_attendance.php - Fetch Live Attendance (AJAX)
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'teacher') {
    echo json_encode(['success' => false]);
    exit;
}

$session_id = intval($_GET['session_id'] ?? 0);
$teacher_id = $_SESSION['teacher_id'];
$db = getDB();

// Verify teacher owns this session
$verify_query = "SELECT teacher_id FROM attendance_sessions WHERE session_id = ?";
$verify_stmt = $db->prepare($verify_query);
$verify_stmt->bind_param("i", $session_id);
$verify_stmt->execute();
$verify_result = $verify_stmt->get_result();
$session = $verify_result->fetch_assoc();

if (!$session || $session['teacher_id'] != $teacher_id) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// Get attendance with student details
$query = "SELECT a.*, s.full_name as student_name, s.roll_number, sd.device_identifier
          FROM attendance a
          JOIN students s ON a.student_id = s.student_id
          LEFT JOIN student_devices sd ON a.device_id = sd.device_id
          WHERE a.session_id = ?
          ORDER BY s.roll_number";
$stmt = $db->prepare($query);
$stmt->bind_param("i", $session_id);
$stmt->execute();
$result = $stmt->get_result();

$attendance = [];
while ($row = $result->fetch_assoc()) {
    $attendance[] = [
        'roll_number' => $row['roll_number'],
        'student_name' => $row['student_name'],
        'status' => $row['status'],
        'time' => date('h:i A', strtotime($row['attendance_time'])),
        'device_id' => $row['device_identifier'] ?? ''
    ];
}

// Get total students
$total_query = "SELECT COUNT(*) as total 
                FROM students 
                WHERE semester_id = (SELECT semester_id FROM attendance_sessions WHERE session_id = ?)
                AND batch_id = (SELECT batch_id FROM attendance_sessions WHERE session_id = ?)
                AND section_id = (SELECT section_id FROM attendance_sessions WHERE session_id = ?)";
$total_stmt = $db->prepare($total_query);
$total_stmt->bind_param("iii", $session_id, $session_id, $session_id);
$total_stmt->execute();
$total = $total_stmt->get_result()->fetch_assoc()['total'] ?? 0;

echo json_encode([
    'success' => true,
    'attendance' => $attendance,
    'marked' => count($attendance),
    'total' => $total
]);
?>