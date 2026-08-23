<?php
// admin/add_student.php - Quick-add a student from the dashboard modal
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    redirect('../index.php');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('dashboard.php');
}

$db = getDB();

$full_name = sanitize($_POST['full_name'] ?? '');
$email = sanitize($_POST['email'] ?? '');
$department_id = intval($_POST['department_id'] ?? 0);
$semester_id = intval($_POST['semester_id'] ?? 0);

if (empty($full_name) || empty($email) || empty($department_id) || empty($semester_id)) {
    $_SESSION['flash_error'] = 'All fields are required to quick-add a student.';
    redirect('dashboard.php');
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $_SESSION['flash_error'] = 'Please enter a valid email address.';
    redirect('dashboard.php');
}

$check = $db->prepare("SELECT student_id FROM students WHERE email = ?");
$check->bind_param("s", $email);
$check->execute();
if ($check->get_result()->num_rows > 0) {
    $_SESSION['flash_error'] = 'A student with that email already exists.';
    redirect('dashboard.php');
}

// Generate a placeholder username/roll number/password the admin can share with the student
$username = 'stu' . substr(preg_replace('/[^a-zA-Z0-9]/', '', $email), 0, 6) . rand(100, 999);
$roll_number = 'TEMP-' . rand(10000, 99999);
$temp_password = substr(bin2hex(random_bytes(4)), 0, 8);

$query = "INSERT INTO students (username, full_name, roll_number, email, password, department_id, semester_id, is_approved) 
          VALUES (?, ?, ?, ?, ?, ?, ?, 1)";
$stmt = $db->prepare($query);
$stmt->bind_param("sssssii", $username, $full_name, $roll_number, $email, $temp_password, $department_id, $semester_id);

if ($stmt->execute()) {
    $_SESSION['flash_success'] = "Student added. Temporary username: $username / password: $temp_password (share these with the student; they can update details after logging in).";
} else {
    $_SESSION['flash_error'] = 'Failed to add student: ' . $db->error;
}

redirect('dashboard.php');
?>
