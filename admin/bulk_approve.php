<?php
// admin/bulk_approve.php - Approve every pending student in one go
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    redirect('../index.php');
}

$db = getDB();

$count_query = $db->query("SELECT COUNT(*) as total FROM students WHERE is_approved = 0");
$pending_count = $count_query ? $count_query->fetch_assoc()['total'] : 0;

if ($pending_count > 0) {
    $db->query("UPDATE students SET is_approved = 1, approved_at = NOW() WHERE is_approved = 0");
    $_SESSION['flash_success'] = "Bulk approved $pending_count pending student(s).";
} else {
    $_SESSION['flash_info'] = "There were no pending students to approve.";
}

redirect('dashboard.php');
?>
