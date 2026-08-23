<?php
// admin/update_attendance.php - Update a single attendance record's status
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    redirect('../index.php');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('dashboard.php');
}

$db = getDB();

$attendance_id = intval($_POST['attendance_id'] ?? 0);
$status = $_POST['status'] ?? '';

if (!in_array($status, ['Present', 'Absent', 'Late'])) {
    $_SESSION['flash_error'] = 'Invalid attendance status.';
    redirect('dashboard.php');
}

$stmt = $db->prepare("UPDATE attendance SET status = ? WHERE attendance_id = ?");
$stmt->bind_param("si", $status, $attendance_id);

if ($stmt->execute()) {
    $_SESSION['flash_success'] = 'Attendance record updated.';
} else {
    $_SESSION['flash_error'] = 'Failed to update attendance record.';
}

redirect('dashboard.php');
?>
