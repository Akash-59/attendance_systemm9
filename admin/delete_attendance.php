<?php
// admin/delete_attendance.php - Delete a single attendance record
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    redirect('../index.php');
}

$attendance_id = intval($_GET['id'] ?? 0);

if ($attendance_id > 0) {
    $db = getDB();
    $stmt = $db->prepare("DELETE FROM attendance WHERE attendance_id = ?");
    $stmt->bind_param("i", $attendance_id);
    if ($stmt->execute()) {
        $_SESSION['flash_success'] = 'Attendance record deleted.';
    } else {
        $_SESSION['flash_error'] = 'Failed to delete attendance record.';
    }
}

redirect('dashboard.php');
?>
