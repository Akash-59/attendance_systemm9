<?php
// student/login_process.php - WITH COOKIE CODE CHECK
require_once '../config.php';

header('Content-Type: application/json');

$username = sanitize($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';
$device_id = $_POST['device_id'] ?? '';
$device_type = $_POST['device_type'] ?? 'Unknown';

// ============================================
// READ COOKIE LIKE CHROME SAVES PASSWORD!
// ============================================
$cookie_code = $_COOKIE['device_code'] ?? '';

if (empty($username) || empty($password) || empty($device_id)) {
    echo json_encode(['success' => false, 'message' => 'All fields required']);
    exit;
}

$db = getDB();

// 1. Find the student
$query = "SELECT * FROM students WHERE email = ? OR username = ?";
$stmt = $db->prepare($query);
$stmt->bind_param("ss", $username, $username);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => '❌ Invalid username/email or password']);
    exit;
}

$student = $result->fetch_assoc();

// 2. Check password
if ($password !== $student['password']) {
    echo json_encode(['success' => false, 'message' => '❌ Invalid username/email or password']);
    exit;
}

// 3. Check if student is approved by admin
if ($student['is_approved'] != 1) {
    echo json_encode([
        'success' => false,
        'message' => '⏳ Your account is pending admin approval. Please wait until an admin approves your registration before you can login.'
    ]);
    exit;
}

// ============================================
// 4. CHECK DEVICE CODE FROM COOKIE
// ============================================

// Check if this student has a registered device
$device_check = $db->prepare("SELECT * FROM student_devices WHERE student_id = ?");
$device_check->bind_param("i", $student['student_id']);
$device_check->execute();
$device_result = $device_check->get_result();

if ($device_result->num_rows === 0) {
    // FIRST LOGIN - Register this device with a 4-digit code
    
    function generateDeviceCode($db) {
        for ($i = 0; $i < 100; $i++) {
            $code = str_pad(rand(0, 9999), 4, '0', STR_PAD_LEFT);
            $check = $db->prepare("SELECT device_code FROM student_devices WHERE device_code = ?");
            $check->bind_param("s", $code);
            $check->execute();
            $result = $check->get_result();
            if ($result->num_rows === 0) {
                return $code;
            }
        }
        return str_pad(time() % 10000, 4, '0', STR_PAD_LEFT);
    }
    
    $device_code = generateDeviceCode($db);
    
    $device_query = "INSERT INTO student_devices (student_id, device_identifier, device_name, device_type, device_code, cookie_exists) 
                     VALUES (?, ?, ?, ?, ?, 1)";
    $device_name = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown Device';
    $device_stmt = $db->prepare($device_query);
    $device_stmt->bind_param("issss", 
        $student['student_id'], 
        $device_id, 
        $device_name, 
        $device_type,
        $device_code
    );
    $device_stmt->execute();
    
    // Set cookie like Chrome saves passwords
    setcookie('device_code', $device_code, time() + (365 * 24 * 60 * 60), '/');
    setcookie('device_fingerprint', $device_id, time() + (365 * 24 * 60 * 60), '/');
    setcookie('device_registered', 'true', time() + (365 * 24 * 60 * 60), '/');
    
    $_SESSION['user_id'] = $student['student_id'];
    $_SESSION['user_type'] = 'student';
    $_SESSION['user_name'] = $student['full_name'];
    $_SESSION['student_id'] = $student['student_id'];
    $_SESSION['device_id'] = $device_id;
    $_SESSION['device_code'] = $device_code;
    $_SESSION['login_time'] = time();
    
    echo json_encode([
        'success' => true, 
        'message' => '✅ Login successful! Device registered with code: ' . $device_code,
        'redirect' => 'dashboard.php'
    ]);
    exit;
}

// Student HAS a device - Check if it matches
$device = $device_result->fetch_assoc();

// ============================================
// 5. CHECK COOKIE CODE VS DATABASE CODE
// ============================================

// If cookie exists, verify it
if (!empty($cookie_code)) {
    // Check if cookie code matches database code for this student
    if ($device['device_code'] !== $cookie_code) {
        echo json_encode([
            'success' => false, 
            'message' => '❌ Device code mismatch. This device is not registered for this account. Please login from your registered device.'
        ]);
        exit;
    }
} else {
    // No cookie - this is a new device
    // Check if device ID matches
    if ($device['device_identifier'] !== $device_id) {
        echo json_encode([
            'success' => false, 
            'message' => '❌ This account is registered on a different device. Please login from your registered device.'
        ]);
        exit;
    }
}

// ============================================
// 6. SAME DEVICE - ALLOW LOGIN
// ============================================

// Update last used
$update = $db->prepare("UPDATE student_devices SET last_used = NOW() WHERE device_id = ?");
$update->bind_param("i", $device['device_id']);
$update->execute();

// Make sure cookie is set
if (empty($cookie_code)) {
    setcookie('device_code', $device['device_code'], time() + (365 * 24 * 60 * 60), '/');
    setcookie('device_fingerprint', $device_id, time() + (365 * 24 * 60 * 60), '/');
    setcookie('device_registered', 'true', time() + (365 * 24 * 60 * 60), '/');
}

$_SESSION['user_id'] = $student['student_id'];
$_SESSION['user_type'] = 'student';
$_SESSION['user_name'] = $student['full_name'];
$_SESSION['student_id'] = $student['student_id'];
$_SESSION['device_id'] = $device_id;
$_SESSION['device_code'] = $device['device_code'];
$_SESSION['login_time'] = time();

echo json_encode([
    'success' => true, 
    'message' => '✅ Login successful! Welcome ' . $student['full_name'],
    'redirect' => 'dashboard.php'
]);
?>