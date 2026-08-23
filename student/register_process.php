<?php
// student/register_process.php - WITH COOKIE STORAGE
require_once '../config.php';

header('Content-Type: application/json');

// Get and sanitize input
$full_name = sanitize($_POST['full_name'] ?? '');
$father_name = sanitize($_POST['father_name'] ?? '');
$username = sanitize($_POST['username'] ?? '');
$roll_number = sanitize($_POST['roll_number'] ?? '');
$email = sanitize($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';
$confirm_password = $_POST['confirm_password'] ?? '';
$department_id = intval($_POST['department_id'] ?? 0);
$batch_id = intval($_POST['batch_id'] ?? 0);
$shift = ($_POST['shift'] ?? 'Morning') === 'Evening' ? 'Evening' : 'Morning';
$section_id = intval($_POST['section_id'] ?? 0);
$phone = sanitize($_POST['phone'] ?? '');
$device_id = sanitize($_POST['device_id'] ?? '');
$device_type = $_POST['device_type'] ?? 'Unknown';

// Validation
if (empty($full_name) || empty($father_name) || empty($username) || empty($roll_number) || empty($email) || empty($password)) {
    echo json_encode(['success' => false, 'message' => 'All required fields must be filled']);
    exit;
}

if (empty($department_id) || empty($batch_id) || empty($section_id)) {
    echo json_encode(['success' => false, 'message' => 'Please select department, batch and section']);
    exit;
}

if (!isset($_FILES['profile_pic']) || $_FILES['profile_pic']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'message' => 'Passport size photo is required']);
    exit;
}

if (!isset($_FILES['proof_document']) || $_FILES['proof_document']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'message' => 'Proof of student (enrollment card / challan / ID card) is required']);
    exit;
}

if ($password !== $confirm_password) {
    echo json_encode(['success' => false, 'message' => 'Passwords do not match']);
    exit;
}

if (strlen($password) < 6) {
    echo json_encode(['success' => false, 'message' => 'Password must be at least 6 characters']);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'message' => 'Invalid email format']);
    exit;
}

if (empty($device_id)) {
    echo json_encode(['success' => false, 'message' => 'Device ID is required']);
    exit;
}

$db = getDB();

// ============================================
// STEP 1: CHECK COOKIE FOR 4-DIGIT CODE
// ============================================

$cookie_code = $_COOKIE['device_code'] ?? '';

if (!empty($cookie_code)) {
    // Check if this code exists in database
    $code_check = $db->prepare("SELECT sd.*, s.full_name 
                                FROM student_devices sd 
                                JOIN students s ON sd.student_id = s.student_id 
                                WHERE sd.device_code = ?");
    $code_check->bind_param("s", $cookie_code);
    $code_check->execute();
    $code_result = $code_check->get_result();
    
    if ($code_result->num_rows > 0) {
        $existing = $code_result->fetch_assoc();
        echo json_encode([
            'success' => false, 
            'message' => '❌ This device already has a registered account (Student: ' . $existing['full_name'] . '). You cannot register another account on this device.'
        ]);
        exit;
    }
}

// ============================================
// STEP 2: GENERATE UNIQUE 4-DIGIT CODE
// ============================================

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

// ============================================
// STEP 2b: AUTO-CALCULATE SEMESTER FROM BATCH (no manual pick)
// ============================================

$batch_row_stmt = $db->prepare("SELECT batch_year FROM batches WHERE batch_id = ?");
$batch_row_stmt->bind_param("i", $batch_id);
$batch_row_stmt->execute();
$batch_row = $batch_row_stmt->get_result()->fetch_assoc();

if (!$batch_row) {
    echo json_encode(['success' => false, 'message' => 'Invalid batch selected']);
    exit;
}

$current_semester_number = calculateCurrentSemester($batch_row['batch_year']);
$semester_id = getSemesterIdByNumber($db, $current_semester_number);

// ============================================
// STEP 2c: SAVE PROOF DOCUMENT
// ============================================

$proof_dir = '../uploads/proofs/';
if (!file_exists($proof_dir)) {
    mkdir($proof_dir, 0777, true);
}

$proof_ext = strtolower(pathinfo($_FILES['proof_document']['name'], PATHINFO_EXTENSION));
$allowed_ext = ['jpg', 'jpeg', 'png', 'pdf'];
if (!in_array($proof_ext, $allowed_ext)) {
    echo json_encode(['success' => false, 'message' => 'Proof document must be JPG, PNG or PDF']);
    exit;
}

$proof_filename = 'proof_' . uniqid() . '_' . time() . '.' . $proof_ext;
$proof_path = $proof_dir . $proof_filename;

if (!move_uploaded_file($_FILES['proof_document']['tmp_name'], $proof_path)) {
    echo json_encode(['success' => false, 'message' => 'Failed to upload proof document, please try again']);
    exit;
}

$proof_document = 'uploads/proofs/' . $proof_filename;

// ============================================
// STEP 2d: SAVE PASSPORT SIZE PHOTO
// ============================================

$pic_dir = '../uploads/profile_pics/';
if (!file_exists($pic_dir)) {
    mkdir($pic_dir, 0777, true);
}

$pic_ext = strtolower(pathinfo($_FILES['profile_pic']['name'], PATHINFO_EXTENSION));
$allowed_pic_ext = ['jpg', 'jpeg', 'png'];
if (!in_array($pic_ext, $allowed_pic_ext)) {
    echo json_encode(['success' => false, 'message' => 'Photo must be JPG or PNG']);
    exit;
}

$pic_filename = 'photo_' . uniqid() . '_' . time() . '.' . $pic_ext;
$pic_path = $pic_dir . $pic_filename;

if (!move_uploaded_file($_FILES['profile_pic']['tmp_name'], $pic_path)) {
    echo json_encode(['success' => false, 'message' => 'Failed to upload photo, please try again']);
    exit;
}

$profile_pic = 'uploads/profile_pics/' . $pic_filename;

// ============================================
// STEP 3: CHECK DUPLICATES
// ============================================

$check = $db->prepare("SELECT student_id FROM students WHERE username = ? OR email = ? OR roll_number = ?");
$check->bind_param("sss", $username, $email, $roll_number);
$check->execute();
$result = $check->get_result();

if ($result->num_rows > 0) {
    $row = $result->fetch_assoc();
    $dup_check = $db->prepare("SELECT username, email, roll_number FROM students WHERE student_id = ?");
    $dup_check->bind_param("i", $row['student_id']);
    $dup_check->execute();
    $dup_data = $dup_check->get_result()->fetch_assoc();
    
    $message = '';
    if ($dup_data['username'] === $username) {
        $message = 'Username already exists. Please choose another.';
    } elseif ($dup_data['email'] === $email) {
        $message = 'Email already registered. Please use another email.';
    } elseif ($dup_data['roll_number'] === $roll_number) {
        $message = 'Roll number already exists. Please check your roll number.';
    }
    
    echo json_encode(['success' => false, 'message' => $message]);
    exit;
}

// ============================================
// STEP 4: INSERT STUDENT
// ============================================

$query = "INSERT INTO students (username, full_name, father_name, roll_number, email, password, department_id, batch_id, shift, semester_id, section_id, phone, proof_document, profile_pic, is_approved) 
          VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)";
$stmt = $db->prepare($query);
$stmt->bind_param("ssssssiisiisss", $username, $full_name, $father_name, $roll_number, $email, $password, $department_id, $batch_id, $shift, $semester_id, $section_id, $phone, $proof_document, $profile_pic);

if ($stmt->execute()) {
    $student_id = $db->insert_id;
    
    // ============================================
    // STEP 5: SAVE DEVICE WITH 4-DIGIT CODE
    // ============================================
    
    $device_query = "INSERT INTO student_devices (student_id, device_identifier, device_name, device_type, device_code, cookie_exists) 
                     VALUES (?, ?, ?, ?, ?, 1)";
    $device_name = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown Device';
    $device_stmt = $db->prepare($device_query);
    $device_stmt->bind_param("issss", 
        $student_id, 
        $device_id, 
        $device_name, 
        $device_type,
        $device_code
    );
    $device_stmt->execute();
    
    // ============================================
    // STEP 6: SET COOKIE WITH 4-DIGIT CODE (Like Chrome saves passwords!)
    // ============================================
    
    // Set cookie that expires in 1 year
    setcookie('device_code', $device_code, time() + (365 * 24 * 60 * 60), '/');
    setcookie('device_fingerprint', $device_id, time() + (365 * 24 * 60 * 60), '/');
    setcookie('device_registered', 'true', time() + (365 * 24 * 60 * 60), '/');
    
    echo json_encode([
        'success' => true, 
        'message' => '✅ Registration submitted! Your account is pending admin approval. Device code: ' . $device_code,
        'device_code' => $device_code
    ]);
} else {
    echo json_encode(['success' => false, 'message' => 'Registration failed: ' . $db->error]);
}
?>