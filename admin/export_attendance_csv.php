<?php
// admin/export_attendance_csv.php - Export attendance rows as a CSV download
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    redirect('../index.php');
}

$db = getDB();

// scope=recent -> same 10 rows shown on the dashboard; scope=all -> full attendance table
$scope = $_GET['scope'] ?? 'recent';
$filter_date = $_GET['filter_date'] ?? '';

$query = "SELECT a.attendance_date, a.attendance_time, s.full_name as student_name, s.roll_number,
                 sub.subject_name, sub.subject_code, t.full_name as teacher_name, a.status
          FROM attendance a
          JOIN students s ON a.student_id = s.student_id
          JOIN attendance_sessions sess ON a.session_id = sess.session_id
          JOIN subjects sub ON sess.subject_id = sub.subject_id
          JOIN teachers t ON sess.teacher_id = t.teacher_id";

$conditions = [];
if ($filter_date) {
    $filter_date_esc = $db->real_escape_string($filter_date);
    $conditions[] = "a.attendance_date = '$filter_date_esc'";
}

if ($conditions) {
    $query .= " WHERE " . implode(' AND ', $conditions);
}

$query .= " ORDER BY a.attendance_date DESC, a.attendance_time DESC";

if ($scope === 'recent') {
    $query .= " LIMIT 10";
}

$result = $db->query($query);

$filename = 'attendance_export_' . date('Y-m-d_H-i-s') . '.csv';
header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$out = fopen('php://output', 'w');
fputcsv($out, ['Date', 'Time', 'Student Name', 'Roll Number', 'Subject', 'Subject Code', 'Teacher', 'Status']);

if ($result) {
    while ($row = $result->fetch_assoc()) {
        fputcsv($out, [
            $row['attendance_date'],
            $row['attendance_time'],
            $row['student_name'],
            $row['roll_number'],
            $row['subject_name'],
            $row['subject_code'],
            $row['teacher_name'],
            $row['status'],
        ]);
    }
}

fclose($out);
exit;
?>
