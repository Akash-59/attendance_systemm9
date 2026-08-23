<?php
// config.php - Main Configuration File with working QR Code
session_start();

// Database Configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'attendance_system');

// Application Configuration
define('APP_NAME', 'Smart Attendance System');
define('APP_URL', 'http://localhost/attendance_system/');
define('APP_TIMEZONE', 'Asia/Karachi');

// ============================================
// WhatsApp Cloud API (Meta) - fill these in to enable auto WhatsApp messages
// on student approve/decline. Get a token + phone_number_id from
// https://developers.facebook.com/docs/whatsapp/cloud-api/get-started
// Until these are filled in, sendWhatsAppMessage() just logs the message
// and does not fail the approve/decline action.
// ============================================
define('WHATSAPP_API_TOKEN', '');       // Permanent/temporary access token
define('WHATSAPP_PHONE_NUMBER_ID', ''); // Sender's phone_number_id from Meta

// Set Timezone
date_default_timezone_set(APP_TIMEZONE);

// Error Reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Database Connection
function getDB() {
    try {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($conn->connect_error) {
            throw new Exception("Connection failed: " . $conn->connect_error);
        }
        return $conn;
    } catch (Exception $e) {
        die("Database Connection Error: " . $e->getMessage());
    }
}

// Helper Functions
function isLoggedIn() {
    return isset($_SESSION['user_id']) && isset($_SESSION['user_type']);
}

function redirect($url) {
    header("Location: " . $url);
    exit();
}

function sanitize($input) {
    return htmlspecialchars(strip_tags(trim($input)));
}

// QR Code Generation Function - Using QR Server API (Working)
function generateQRCode($data, $size = 300) {
    // Use QR Server API (Free, working)
    $qrData = urlencode($data);
    return "https://api.qrserver.com/v1/create-qr-code/?size={$size}x{$size}&data={$qrData}";
}

// Alternative: QR Code using qr-code-generator.com
function generateQRCodeAlt($data, $size = 300) {
    $qrData = urlencode($data);
    return "https://www.qr-code-generator.com/api/qr-code/?data={$qrData}&size={$size}";
}

// Save QR Code to file (if needed)
function generateQRCodeAndSave($data, $size = 300) {
    $tempDir = 'uploads/qr_codes/';
    if (!file_exists($tempDir)) {
        mkdir($tempDir, 0777, true);
    }
    
    $filename = $tempDir . 'qr_' . md5($data . time()) . '.png';
    $qrUrl = generateQRCode($data, $size);
    
    // Download and save the QR code
    $imageData = file_get_contents($qrUrl);
    if ($imageData !== false) {
        file_put_contents($filename, $imageData);
        return APP_URL . $filename;
    }
    
    // If download fails, return URL directly
    return $qrUrl;
}

// Generate QR Code as Base64 (Inline)
function generateQRCodeBase64($data, $size = 300) {
    $qrUrl = generateQRCode($data, $size);
    $imageData = file_get_contents($qrUrl);
    if ($imageData !== false) {
        return 'data:image/png;base64,' . base64_encode($imageData);
    }
    return $qrUrl;
}

// Simple QR Code display (using HTML + JavaScript)
function generateQRCodeHTML($data) {
    return "https://api.qrserver.com/v1/create-qr-code/?size=300x300&data=" . urlencode($data);
}

// Other helper functions...
function getStudentAttendance($student_id, $limit = 10) {
    $db = getDB();
    $query = "SELECT a.*, s.subject_name, t.full_name as teacher_name, 
              sess.session_date, sess.start_time 
              FROM attendance a
              JOIN attendance_sessions sess ON a.session_id = sess.session_id
              JOIN subjects s ON sess.subject_id = s.subject_id
              JOIN teachers t ON sess.teacher_id = t.teacher_id
              WHERE a.student_id = ?
              ORDER BY a.attendance_date DESC, a.attendance_time DESC
              LIMIT ?";
    
    $stmt = $db->prepare($query);
    $stmt->bind_param("ii", $student_id, $limit);
    $stmt->execute();
    return $stmt->get_result();
}

function getTeacherSessions($teacher_id) {
    $db = getDB();
    $query = "SELECT sess.*, s.subject_name, 
              COUNT(a.attendance_id) as total_present
              FROM attendance_sessions sess
              JOIN subjects s ON sess.subject_id = s.subject_id
              LEFT JOIN attendance a ON sess.session_id = a.session_id AND a.status = 'Present'
              WHERE sess.teacher_id = ?
              GROUP BY sess.session_id
              ORDER BY sess.session_date DESC, sess.start_time DESC";
    
    $stmt = $db->prepare($query);
    $stmt->bind_param("i", $teacher_id);
    $stmt->execute();
    return $stmt->get_result();
}

function getStudentCount() {
    $db = getDB();
    $result = $db->query("SELECT COUNT(*) as total FROM students");
    return $result->fetch_assoc()['total'];
}

function getTeacherCount() {
    $db = getDB();
    $result = $db->query("SELECT COUNT(*) as total FROM teachers");
    return $result->fetch_assoc()['total'];
}

function getTodayAttendance() {
    $db = getDB();
    $result = $db->query("SELECT COUNT(*) as total FROM attendance WHERE DATE(attendance_date) = CURDATE()");
    return $result->fetch_assoc()['total'];
}

function authenticateUser($email, $password, $user_type) {
    $db = getDB();
    $table = $user_type . 's';
    
    $query = "SELECT * FROM $table WHERE email = ? AND password = ?";
    $stmt = $db->prepare($query);
    $stmt->bind_param("ss", $email, $password);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 1) {
        return $result->fetch_assoc();
    }
    return false;
}

// ============================================
// Auto semester calculator - batch wise
// ============================================
// Given the batch year (e.g. 2023) works out which semester (1-8)
// a student should currently be in, based on a 6-month semester length
// counted from September of the batch year (standard Fall intake).
// Admin can still move a student manually from Manage Students if a
// particular case needs correcting (repeat semester, late admission, etc).
function calculateCurrentSemester($batch_year) {
    $batch_year = intval($batch_year);
    if ($batch_year <= 0) return 1;

    $intake = new DateTime("$batch_year-09-01");
    $today = new DateTime();

    if ($today < $intake) return 1;

    $diff = $intake->diff($today);
    $months = ($diff->y * 12) + $diff->m;
    $semester = intdiv($months, 6) + 1;

    if ($semester < 1) $semester = 1;
    if ($semester > 8) $semester = 8;

    return $semester;
}

// Look up the semester_id row that matches a semester number (1-8)
function getSemesterIdByNumber($db, $semester_number) {
    $stmt = $db->prepare("SELECT semester_id FROM semesters WHERE semester_name = ?");
    $semester_number = (string) $semester_number;
    $stmt->bind_param("s", $semester_number);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        return (int) $row['semester_id'];
    }
    return 1;
}

// ============================================
// Send a WhatsApp message via Meta's WhatsApp Cloud API.
// Requires WHATSAPP_API_TOKEN + WHATSAPP_PHONE_NUMBER_ID to be set above.
// If they're empty, this just logs to whatsapp_log.txt instead of failing,
// so approve/decline still works even before WhatsApp is configured.
// $phone should be the student's phone number as entered at registration
// (include country code, e.g. 92300xxxxxxx, for best results).
// ============================================
function sendWhatsAppMessage($phone, $message) {
    $phone = preg_replace('/[^0-9]/', '', $phone ?? '');
    if (empty($phone)) {
        return ['success' => false, 'message' => 'No phone number on file for this student'];
    }

    if (empty(WHATSAPP_API_TOKEN) || empty(WHATSAPP_PHONE_NUMBER_ID)) {
        @file_put_contents(
            __DIR__ . '/whatsapp_log.txt',
            date('Y-m-d H:i:s') . " | to: $phone | " . $message . "\n",
            FILE_APPEND
        );
        return ['success' => false, 'message' => 'WhatsApp API not configured yet - message logged instead'];
    }

    $url = "https://graph.facebook.com/v19.0/" . WHATSAPP_PHONE_NUMBER_ID . "/messages";
    $payload = [
        'messaging_product' => 'whatsapp',
        'to' => $phone,
        'type' => 'text',
        'text' => ['body' => $message],
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . WHATSAPP_API_TOKEN,
        'Content-Type: application/json',
    ]);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($http_code >= 200 && $http_code < 300) {
        return ['success' => true, 'message' => 'WhatsApp message sent'];
    }

    return ['success' => false, 'message' => 'WhatsApp API error: ' . $response];
}

// ============================================
// HOD / Dean helpers
// ============================================
// Working days for the auto-generated weekly timetable.
// Saturday and Sunday are intentionally excluded - they are always off.
define('TIMETABLE_WORKING_DAYS', ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday']);

// Must be called at the top of every hod/*.php page.
// Returns the logged-in HOD's department_id, or redirects away.
function requireHOD() {
    if (!isset($_SESSION['viewer_id']) || ($_SESSION['user_type'] ?? '') !== 'hod' || ($_SESSION['viewer_role'] ?? '') !== 'HOD') {
        redirect('../viewer/login.php');
    }
    return (int) $_SESSION['viewer_department_id'];
}

// Must be called at the top of every dean/*.php page.
// Returns the logged-in Dean's faculty_id, or redirects away.
function requireDean() {
    if (!isset($_SESSION['viewer_id']) || ($_SESSION['user_type'] ?? '') !== 'dean' || ($_SESSION['viewer_role'] ?? '') !== 'Dean') {
        redirect('../viewer/login.php');
    }
    return (int) $_SESSION['viewer_faculty_id'];
}

// Must be called at the top of every vc/*.php page.
// VC has no scope restriction - always sees the whole university.
function requireVC() {
    if (!isset($_SESSION['viewer_id']) || ($_SESSION['user_type'] ?? '') !== 'vc' || ($_SESSION['viewer_role'] ?? '') !== 'VC') {
        redirect('../viewer/login.php');
    }
    return true;
}

// Must be called at the top of every registrar/*.php page.
// Registrar is university-wide like VC, but scoped to records/approvals
// rather than performance analytics.
function requireRegistrar() {
    if (!isset($_SESSION['viewer_id']) || ($_SESSION['user_type'] ?? '') !== 'registrar' || ($_SESSION['viewer_role'] ?? '') !== 'Registrar') {
        redirect('../viewer/login.php');
    }
    return true;
}

// Returns all active programs for a department, ordered by name.
// Used by admin/registrar screens that need a Program dropdown.
function getProgramsForDepartment($department_id) {
    $db = getDB();
    $stmt = $db->prepare("SELECT program_id, program_name, program_code, degree_level
                           FROM programs WHERE department_id = ? AND is_active = 1
                           ORDER BY program_name");
    $stmt->bind_param("i", $department_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

// ============================================================
// FEATURE 1: Local-network attendance verification helpers.
// Used only by the attendance-marking endpoints (student/save_attendance.php
// + teacher session creation / QR refresh). Every other feature/page keeps
// working over any internet connection.
// ============================================================

// Best-effort real client IP. We do NOT trust X-Forwarded-For/X-Real-IP by
// default since those can be spoofed by the client, which would defeat the
// whole point of a "same local network" check.
function getClientIp() {
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

// Reduce an IPv4 address to its /24 network prefix (first three octets) -
// what typical classroom Wi-Fi / mobile hotspot subnets use. IPv6 is reduced
// to a /64 prefix. Loopback is normalised so local dev/testing still works.
function getNetworkPrefix($ip) {
    if (empty($ip)) return 'unknown';
    if ($ip === '127.0.0.1' || $ip === '::1') return 'localhost';

    if (strpos($ip, ':') !== false) {
        $parts = explode(':', $ip);
        $parts = array_slice(array_pad($parts, 4, '0'), 0, 4);
        return implode(':', $parts);
    }

    $parts = explode('.', $ip);
    if (count($parts) === 4) {
        return $parts[0] . '.' . $parts[1] . '.' . $parts[2];
    }
    return $ip;
}

// True if two IPs look like they are on the same local network.
function networksMatch($ipA, $ipB) {
    if (empty($ipA) || empty($ipB)) return false;
    return getNetworkPrefix($ipA) === getNetworkPrefix($ipB);
}

// Cryptographically random token for the rotating QR code. Regenerated every
// 30-60s by teacher/refresh_qr_token.php so a screenshotted/shared QR stops
// working almost immediately.
function generateQrToken() {
    return bin2hex(random_bytes(16));
}

// Records every attendance attempt (allowed or blocked) for audit / fraud
// review. Never throws - logging must never block or crash the flow itself.
function logAttendanceAudit($session_id, $student_id, $result, $reason, $student_ip, $student_prefix, $teacher_prefix, $device_identifier) {
    try {
        $db = getDB();
        $stmt = $db->prepare(
            "INSERT INTO attendance_audit_log
             (session_id, student_id, result, reason, student_ip, student_network_prefix, teacher_network_prefix, device_identifier)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param(
            "iissssss",
            $session_id, $student_id, $result, $reason, $student_ip, $student_prefix, $teacher_prefix, $device_identifier
        );
        $stmt->execute();
    } catch (Throwable $e) {
        // swallow - auditing must never break the attendance flow
    }
}

function checkDeviceBinding($student_id, $device_id) {
    $db = getDB();
    $query = "SELECT * FROM student_devices WHERE student_id = ? AND device_identifier = ? AND is_active = 1";
    $stmt = $db->prepare($query);
    $stmt->bind_param("is", $student_id, $device_id);
    $stmt->execute();
    return $stmt->get_result()->num_rows > 0;
}

function bindDevice($student_id, $device_id, $device_name = null) {
    $db = getDB();
    
    $query = "SELECT * FROM student_devices WHERE student_id = ?";
    $stmt = $db->prepare($query);
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $query = "UPDATE student_devices SET device_identifier = ?, device_name = ?, last_used = NOW() WHERE student_id = ?";
        $stmt = $db->prepare($query);
        $stmt->bind_param("ssi", $device_id, $device_name, $student_id);
    } else {
        $query = "INSERT INTO student_devices (student_id, device_identifier, device_name) VALUES (?, ?, ?)";
        $stmt = $db->prepare($query);
        $stmt->bind_param("iss", $student_id, $device_id, $device_name);
    }
    
    return $stmt->execute();
}

// ============================================
// Notifications - used by leave management, attendance correction, and
// anywhere else that needs to tell a student/teacher/hod/admin something.
// Mirrors the INSERT already used in admin/approve_students.php so both
// stay consistent.
// ============================================
function createNotification($user_type, $user_id, $title, $message) {
    $db = getDB();
    $stmt = $db->prepare("INSERT INTO notifications (user_type, user_id, title, message) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("siss", $user_type, $user_id, $title, $message);
    return $stmt->execute();
}

function getUnreadNotificationCount($user_type, $user_id) {
    $db = getDB();
    $stmt = $db->prepare("SELECT COUNT(*) c FROM notifications WHERE user_type = ? AND user_id = ? AND is_read = 0");
    $stmt->bind_param("si", $user_type, $user_id);
    $stmt->execute();
    return (int) $stmt->get_result()->fetch_assoc()['c'];
}

// ============================================
// Generic document upload - used for leave attachments (medical proof, etc.)
// where a PDF or a photo of a document is equally valid, unlike a profile
// photo which must be an image.
// ============================================
function uploadSupportingDocument($file, $subfolder, $owner_id) {
    if (!isset($file) || !isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['success' => true, 'path' => null, 'message' => 'No attachment provided']; // attachments are optional
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'path' => null, 'message' => 'Upload failed (error code ' . $file['error'] . ')'];
    }

    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];
    $max_bytes = 5 * 1024 * 1024; // 5MB

    if ($file['size'] > $max_bytes) {
        return ['success' => false, 'path' => null, 'message' => 'File must be under 5MB'];
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!isset($allowed[$mime])) {
        return ['success' => false, 'path' => null, 'message' => 'Only JPG, PNG or PDF files are allowed'];
    }

    $ext = $allowed[$mime];
    $dir = __DIR__ . "/uploads/{$subfolder}/";
    if (!file_exists($dir)) {
        mkdir($dir, 0777, true);
    }

    $filename = $subfolder . '_' . intval($owner_id) . '_' . time() . '.' . $ext;
    $dest = $dir . $filename;

    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return ['success' => false, 'path' => null, 'message' => 'Could not save the uploaded file'];
    }

    return ['success' => true, 'path' => "uploads/{$subfolder}/{$filename}", 'message' => 'Attachment saved'];
}

function logLogin($user_type, $user_id) {
    $db = getDB();
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
    
    $query = "INSERT INTO login_logs (user_type, user_id, ip_address, user_agent) VALUES (?, ?, ?, ?)";
    $stmt = $db->prepare($query);
    $stmt->bind_param("siss", $user_type, $user_id, $ip, $user_agent);
    return $stmt->execute();
}

// ============================================
// Profile photo upload - shared by student/profile.php and teacher/profile.php
// $subfolder is 'students' or 'teachers'. Returns ['success'=>bool, 'path'=>string|null, 'message'=>string]
// $path returned is relative to the app root (e.g. uploads/profile_pics/students/xyz.jpg)
// so it can be stored directly in the DB and used from any page with the right ../ prefix.
// ============================================
function uploadProfilePhoto($file, $subfolder, $owner_id) {
    if (!isset($file) || !isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['success' => false, 'path' => null, 'message' => 'No file selected'];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'path' => null, 'message' => 'Upload failed (error code ' . $file['error'] . ')'];
    }

    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $max_bytes = 2 * 1024 * 1024; // 2MB

    if ($file['size'] > $max_bytes) {
        return ['success' => false, 'path' => null, 'message' => 'Image must be under 2MB'];
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!isset($allowed[$mime])) {
        return ['success' => false, 'path' => null, 'message' => 'Only JPG, PNG or WEBP images are allowed'];
    }

    $ext = $allowed[$mime];
    $dir = __DIR__ . "/uploads/profile_pics/{$subfolder}/";
    if (!file_exists($dir)) {
        mkdir($dir, 0777, true);
    }

    $filename = $subfolder . '_' . intval($owner_id) . '_' . time() . '.' . $ext;
    $dest = $dir . $filename;

    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return ['success' => false, 'path' => null, 'message' => 'Could not save the uploaded file'];
    }

    return ['success' => true, 'path' => "uploads/profile_pics/{$subfolder}/{$filename}", 'message' => 'Photo updated'];
}
?>