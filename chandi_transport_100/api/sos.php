<?php
require_once __DIR__ . '/../includes/functions.php';
$pdo = get_db();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'POST') {
    $driverId = require_driver();
    $in = json_in();
    $tripId = !empty($in['trip_id']) ? (int)$in['trip_id'] : null;
    $busId = (int)($in['bus_id'] ?? 0);
    $lat = isset($in['latitude']) ? (float)$in['latitude'] : null;
    $lng = isset($in['longitude']) ? (float)$in['longitude'] : null;
    $reason = clean_str($in['reason'] ?? 'other');
    $message = clean_str($in['message'] ?? 'Emergency assistance requested');

    if (!$busId) json_out(['success' => false, 'error' => 'bus_id is required'], 400);

    $stmt = $pdo->prepare("
        INSERT INTO sos_alerts (trip_id, driver_id, reason, bus_id, latitude, longitude, message, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'open')
    ");
    $stmt->execute([$tripId, $driverId, $reason, $busId, $lat, $lng, $message]);
    audit_log('driver:' . $driverId, 'sos_triggered', ['bus_id' => $busId, 'reason' => $reason]);
    json_out(['success' => true, 'id' => (int)$pdo->lastInsertId()], 201);
}

if ($method === 'GET') {
    require_admin();
    $stmt = $pdo->query("
        SELECT sa.*, d.name AS driver_name, d.phone AS driver_phone, b.bus_number
        FROM sos_alerts sa
        JOIN drivers d ON d.id = sa.driver_id
        JOIN buses b ON b.id = sa.bus_id
        ORDER BY sa.status = 'open' DESC, sa.created_at DESC
        LIMIT 100
    ");
    json_out(['success' => true, 'data' => $stmt->fetchAll()]);
}

if ($method === 'PUT') {
    require_admin();
    $in = json_in();
    $id = (int)($in['id'] ?? 0);
    if (!$id) json_out(['success' => false, 'error' => 'id is required'], 400);
    $pdo->prepare("UPDATE sos_alerts SET status='resolved' WHERE id=?")->execute([$id]);
    audit_log('admin:' . $_SESSION['admin_id'], 'sos_resolved', ['id' => $id]);
    json_out(['success' => true]);
}

json_out(['success' => false, 'error' => 'Method not allowed'], 405);
