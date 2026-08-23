<?php
require_once __DIR__ . '/../includes/functions.php';

if (!empty($_SESSION['admin_id'])) {
    json_out(['success' => true, 'role' => 'admin', 'id' => (int)$_SESSION['admin_id'], 'name' => $_SESSION['admin_name']]);
}
if (!empty($_SESSION['driver_id'])) {
    $pdo = get_db();
    $stmt = $pdo->prepare("SELECT active_device_token, active_device_label FROM drivers WHERE id = ?");
    $stmt->execute([$_SESSION['driver_id']]);
    $row = $stmt->fetch();
    $isActiveDevice = $row && hash_equals((string)$row['active_device_token'], (string)($_SESSION['device_token'] ?? ''));

    json_out([
        'success' => true,
        'role' => 'driver',
        'id' => (int)$_SESSION['driver_id'],
        'name' => $_SESSION['driver_name'],
        'is_active_device' => $isActiveDevice,
        'active_device_label' => $row['active_device_label'] ?? null,
    ]);
}
json_out(['success' => false, 'error' => 'Not authenticated'], 401);
