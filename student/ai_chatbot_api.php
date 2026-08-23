<?php
// student/ai_chatbot_api.php - AJAX endpoint backing the student AI chatbot
// widget. Scoped strictly to the logged-in student's own data - never
// another student's - via Chatbot::handle('student', $studentId, ...).
require_once '../config.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'student') {
    http_response_code(403);
    echo json_encode(['error' => 'Not authorized']);
    exit;
}
require_once '../ai/ai_config.php';

$input = json_decode(file_get_contents('php://input'), true);
$message = trim($input['message'] ?? '');
if ($message === '') { echo json_encode(['error' => 'Empty message']); exit; }
if (mb_strlen($message) > 500) { echo json_encode(['error' => 'Message too long']); exit; }

$db = getDB();
$ai = AIService::make($db);
$result = $ai->chatbot->handle('student', (int)$_SESSION['student_id'], $message);
echo json_encode($result);
