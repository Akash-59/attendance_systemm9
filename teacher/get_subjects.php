<?php
// teacher/get_subjects.php - AJAX: subjects for teacher's dept + a given semester
require_once '../config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'teacher') {
    echo json_encode([]);
    exit;
}

$teacher_id = $_SESSION['teacher_id'];
$semester_id = intval($_GET['semester_id'] ?? 0);

$db = getDB();

$teacher_stmt = $db->prepare("SELECT department_id FROM teachers WHERE teacher_id = ?");
$teacher_stmt->bind_param("i", $teacher_id);
$teacher_stmt->execute();
$teacher_data = $teacher_stmt->get_result()->fetch_assoc();
$department_id = $teacher_data['department_id'] ?? 0;

$subjects_query = "SELECT subject_id, subject_name, subject_code
                    FROM subjects
                    WHERE (department_id = ? OR department_id IS NULL)
                      AND semester_id = ?
                    ORDER BY subject_name";
$stmt = $db->prepare($subjects_query);
$stmt->bind_param("ii", $department_id, $semester_id);
$stmt->execute();
$result = $stmt->get_result();

$subjects = [];
while ($row = $result->fetch_assoc()) {
    $subjects[] = $row;
}

echo json_encode($subjects);
