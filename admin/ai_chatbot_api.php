<?php
// admin/ai_chatbot_api.php - AJAX endpoint backing the AI Chatbot widget
require_once '../config.php';
header('Content-Type: application/json');
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['error' => 'Not authorized']);
    exit;
}
require_once '../ai/ai_config.php';

$input = json_decode(file_get_contents('php://input'), true);
$message = trim($input['message'] ?? '');
if ($message === '') { echo json_encode(['error' => 'Empty message']); exit; }

$db = getDB();
$ai = AIService::make($db);
$result = $ai->chatbot->handle('admin', (int)$_SESSION['user_id'], $message);
echo json_encode($result);
