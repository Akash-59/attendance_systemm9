<?php
// student/save_attendance.php - Save Attendance with FULL local-network
// verification (Feature 1). This is the single choke point used by every
// student-facing attendance flow (QR scan, quick 4-digit entry, manual
// entry) so all of them get the same checks with no duplicated logic.
require_once '../config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'student') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true) ?? [];
$session_id = intval($data['session_id'] ?? 0);
$qr_token = trim($data['qr_token'] ?? ''); // only present when submitted via QR scan

if ($session_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid session ID']);
    exit;
}

$student_id = $_SESSION['student_id'];
$db = getDB();

// Current request's network fingerprint - computed once up front so it can
// be logged for both the success and every failure path below.
$student_ip = getClientIp();
$student_prefix = getNetworkPrefix($student_ip);
$device_identifier_for_log = $_COOKIE['device_fingerprint'] ?? ($_COOKIE['device_code'] ?? 'unknown');

// Small helper so every rejection path logs consistently and returns the
// same JSON shape, instead of repeating this five times below.
function denyAttendance($session_id, $student_id, $reason, $student_ip, $student_prefix, $teacher_prefix, $device_identifier) {
    logAttendanceAudit($session_id, $student_id, 'blocked', $reason, $student_ip, $student_prefix, $teacher_prefix, $device_identifier);
    echo json_encode(['success' => false, 'message' => $reason]);
    exit;
}

// ---------------------------------------------------------------
// 1) Attendance session exists
// ---------------------------------------------------------------
$query = "SELECT sess.*, s.subject_name, t.full_name as teacher_name 
          FROM attendance_sessions sess
          JOIN subjects s ON sess.subject_id = s.subject_id
          JOIN teachers t ON sess.teacher_id = t.teacher_id
          WHERE sess.session_id = ?";
$stmt = $db->prepare($query);
$stmt->bind_param("i", $session_id);
$stmt->execute();
$session = $stmt->get_result()->fetch_assoc();

if (!$session) {
    denyAttendance($session_id, $student_id, 'Attendance session does not exist', $student_ip, $student_prefix, null, $device_identifier_for_log);
}

$teacher_prefix = $session['teacher_network_prefix'] ?? null;

// ---------------------------------------------------------------
// 2) Session active + 4) time not expired
// ---------------------------------------------------------------
if ((int)$session['is_active'] !== 1 || ($session['session_status'] ?? 'active') !== 'active') {
    denyAttendance($session_id, $student_id, 'This attendance session has ended', $student_ip, $student_prefix, $teacher_prefix, $device_identifier_for_log);
}

$session_end = strtotime($session['session_date'] . ' ' . $session['end_time']);
if ($session_end !== false && time() > $session_end) {
    denyAttendance($session_id, $student_id, 'This attendance session has expired', $student_ip, $student_prefix, $teacher_prefix, $device_identifier_for_log);
}

// ---------------------------------------------------------------
// 3) QR token valid (only enforced when a token was actually submitted,
//    i.e. the student came in through the QR scanner rather than the
//    4-digit manual code path)
// ---------------------------------------------------------------
if ($qr_token !== '') {
    $token_ok = !empty($session['qr_token']) && hash_equals($session['qr_token'], $qr_token);
    $token_fresh = !empty($session['qr_token_expires_at']) && strtotime($session['qr_token_expires_at']) >= time();
    if (!$token_ok || !$token_fresh) {
        denyAttendance($session_id, $student_id, 'This QR code has expired - please scan the latest one', $student_ip, $student_prefix, $teacher_prefix, $device_identifier_for_log);
    }
}

// ---------------------------------------------------------------
// 5) Student belongs to this class (section / semester / batch match)
// ---------------------------------------------------------------
$stu_stmt = $db->prepare("SELECT semester_id, section_id, batch_id, is_approved FROM students WHERE student_id = ?");
$stu_stmt->bind_param("i", $student_id);
$stu_stmt->execute();
$student_row = $stu_stmt->get_result()->fetch_assoc();

if (!$student_row || (int)($student_row['is_approved'] ?? 0) !== 1) {
    denyAttendance($session_id, $student_id, 'Your account is not approved for attendance yet', $student_ip, $student_prefix, $teacher_prefix, $device_identifier_for_log);
}

$class_matches =
    (empty($session['section_id'])  || (int)$session['section_id']  === (int)$student_row['section_id'])  &&
    (empty($session['semester_id']) || (int)$session['semester_id'] === (int)$student_row['semester_id']) &&
    (empty($session['batch_id'])    || (int)$session['batch_id']    === (int)$student_row['batch_id']);

if (!$class_matches) {
    denyAttendance($session_id, $student_id, 'You are not enrolled in this class/section', $student_ip, $student_prefix, $teacher_prefix, $device_identifier_for_log);
}

// ---------------------------------------------------------------
// 6) Device is registered (one device per student, bound at login)
// ---------------------------------------------------------------
$device_code = $_COOKIE['device_code'] ?? '';
if (empty($device_code)) {
    denyAttendance($session_id, $student_id, 'No registered device found - please log in again on your device', $student_ip, $student_prefix, $teacher_prefix, $device_identifier_for_log);
}

$dev_stmt = $db->prepare("SELECT device_id, is_active, is_locked FROM student_devices WHERE student_id = ? AND device_code = ?");
$dev_stmt->bind_param("is", $student_id, $device_code);
$dev_stmt->execute();
$device_row = $dev_stmt->get_result()->fetch_assoc();

if (!$device_row || (int)$device_row['is_active'] !== 1) {
    denyAttendance($session_id, $student_id, 'This device is not registered to your account', $student_ip, $student_prefix, $teacher_prefix, $device_identifier_for_log);
}
if ((int)($device_row['is_locked'] ?? 0) === 1) {
    denyAttendance($session_id, $student_id, 'This device has been locked - contact admin', $student_ip, $student_prefix, $teacher_prefix, $device_identifier_for_log);
}

// ---------------------------------------------------------------
// 7) Duplicate attendance prevention
// ---------------------------------------------------------------
$check = $db->prepare("SELECT attendance_id FROM attendance WHERE student_id = ? AND session_id = ?");
$check->bind_param("ii", $student_id, $session_id);
$check->execute();
if ($check->get_result()->num_rows > 0) {
    denyAttendance($session_id, $student_id, 'Attendance already marked for this session', $student_ip, $student_prefix, $teacher_prefix, $device_identifier_for_log);
}

// ---------------------------------------------------------------
// 8) FEATURE 1 CORE CHECK: student must be on the same local network
//    (Wi-Fi / hotspot / LAN) as the teacher who started this session.
// ---------------------------------------------------------------
if (empty($teacher_prefix) || !networksMatch($student_ip, $session['teacher_ip'] ?? '')) {
    denyAttendance(
        $session_id,
        $student_id,
        "Attendance can only be marked while connected to the teacher's classroom network.",
        $student_ip,
        $student_prefix,
        $teacher_prefix,
        $device_identifier_for_log
    );
}

// ---------------------------------------------------------------
// All checks passed - mark attendance.
// ---------------------------------------------------------------
$query = "INSERT INTO attendance (student_id, session_id, teacher_id, attendance_date, attendance_time, status, student_ip, network_verified) 
          VALUES (?, ?, ?, CURDATE(), CURTIME(), 'Present', ?, 1)";
$stmt = $db->prepare($query);
$stmt->bind_param("iiis", $student_id, $session_id, $session['teacher_id'], $student_ip);

if ($stmt->execute()) {
    logAttendanceAudit($session_id, $student_id, 'allowed', 'Attendance marked', $student_ip, $student_prefix, $teacher_prefix, $device_identifier_for_log);

    // Update device's last-used network info for future audit reference.
    $touch = $db->prepare("UPDATE student_devices SET last_used = NOW(), ip_address = ? WHERE device_id = ?");
    $touch->bind_param("si", $student_ip, $device_row['device_id']);
    $touch->execute();

    echo json_encode([
        'success' => true,
        'message' => 'Attendance marked successfully',
        'subject' => $session['subject_name'],
        'teacher' => $session['teacher_name'],
        'time' => date('h:i A'),
        'status' => 'Present'
    ]);
} else {
    denyAttendance($session_id, $student_id, 'Failed to mark attendance: ' . $db->error, $student_ip, $student_prefix, $teacher_prefix, $device_identifier_for_log);
}
