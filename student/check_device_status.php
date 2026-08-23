<?php
// student/check_device_status.php - REAL-TIME CHECK
require_once '../config.php';

header('Content-Type: application/json');

$device_id = $_POST['device_id'] ?? '';

if (empty($device_id)) {
    echo json_encode(['registered' => false, 'message' => 'No device ID']);
    exit;
}

$db = getDB();

// Check if device exists in student_devices
$query = "SELECT sd.device_id, sd.student_id, s.student_id as s_exists 
          FROM student_devices sd 
          LEFT JOIN students s ON sd.student_id = s.student_id 
          WHERE sd.device_identifier = ?";
$stmt = $db->prepare($query);
$stmt->bind_param("s", $device_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $data = $result->fetch_assoc();
    
    // Check if the student still exists
    if ($data['s_exists'] !== null) {
        // Device is registered to an existing student
        echo json_encode(['registered' => true]);
        exit;
    } else {
        // Student was deleted - clean up orphaned device
        $clean = $db->prepare("DELETE FROM student_devices WHERE device_id = ?");
        $clean->bind_param("i", $data['device_id']);
        $clean->execute();
        echo json_encode(['registered' => false]);
        exit;
    }
} else {
    // Device is free
    echo json_encode(['registered' => false]);
    exit;
}
?>