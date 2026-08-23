<?php
// viewer/login_process.php
require_once '../config.php';

header('Content-Type: application/json');

$username = sanitize($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';

if (empty($username) || empty($password)) {
    echo json_encode(['success' => false, 'message' => 'Username and password are required']);
    exit;
}

$db = getDB();
$stmt = $db->prepare("SELECT * FROM viewer_accounts WHERE username = ?");
$stmt->bind_param("s", $username);
$stmt->execute();
$viewer = $stmt->get_result()->fetch_assoc();

if (!$viewer || !password_verify($password, $viewer['password'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid username or password']);
    exit;
}

$_SESSION['viewer_id'] = $viewer['viewer_id'];
$_SESSION['viewer_role'] = $viewer['role'];
$_SESSION['viewer_name'] = $viewer['full_name'];
$_SESSION['viewer_faculty_id'] = $viewer['faculty_id'];
$_SESSION['viewer_department_id'] = $viewer['department_id'];

// Every role now gets its own dedicated dashboard.
if ($viewer['role'] === 'HOD') {
    $_SESSION['user_type'] = 'hod';
    $redirect = '../hod/dashboard.php';
} elseif ($viewer['role'] === 'Dean') {
    $_SESSION['user_type'] = 'dean';
    $redirect = '../dean/dashboard.php';
} elseif ($viewer['role'] === 'VC') {
    $_SESSION['user_type'] = 'vc';
    $redirect = '../vc/dashboard.php';
} elseif ($viewer['role'] === 'Registrar') {
    $_SESSION['user_type'] = 'registrar';
    $redirect = '../registrar/dashboard.php';
} else {
    $_SESSION['user_type'] = 'viewer';
    $redirect = 'dashboard.php';
}

echo json_encode(['success' => true, 'message' => 'Login successful', 'redirect' => $redirect]);
