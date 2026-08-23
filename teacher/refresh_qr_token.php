<?php
// teacher/refresh_qr_token.php - Rotates the QR token for a live attendance
// session. Called by generate_qr.php every 30s so a screenshotted or shared
// QR code becomes useless almost immediately (Feature 1 security hardening).
require_once '../config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'teacher') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$teacher_id = $_SESSION['teacher_id'];
$session_id = intval($_POST['session_id'] ?? 0);

if ($session_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid session ID']);
    exit;
}

$db = getDB();

// Only the teacher who owns this session may rotate its token, and only
// while the session is still active.
$check = $db->prepare("SELECT session_id FROM attendance_sessions WHERE session_id = ? AND teacher_id = ? AND is_active = 1");
$check->bind_param("ii", $session_id, $teacher_id);
$check->execute();
if ($check->get_result()->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Session not found or not active']);
    exit;
}

$qr_token = generateQrToken();
$qr_token_expires_at = date('Y-m-d H:i:s', time() + 45); // 45s validity window

$upd = $db->prepare("UPDATE attendance_sessions SET qr_token = ?, qr_token_expires_at = ? WHERE session_id = ?");
$upd->bind_param("ssi", $qr_token, $qr_token_expires_at, $session_id);
$upd->execute();

$qr_data = $session_id . '|' . $qr_token;

echo json_encode([
    'success' => true,
    'qr_data' => $qr_data,
    'qr_image_url' => generateQRCode($qr_data),
    'expires_at' => $qr_token_expires_at,
]);
