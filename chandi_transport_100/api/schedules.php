<?php
require_once __DIR__ . '/../includes/functions.php';
$pdo = get_db();
$method = $_SERVER['REQUEST_METHOD'];

$SELECT = "
    SELECT sc.*, b.bus_number, r.route_name, d.name AS driver_name
    FROM schedules sc
    JOIN buses b ON b.id = sc.bus_id
    JOIN routes r ON r.id = sc.route_id
    LEFT JOIN drivers d ON d.id = sc.driver_id
";

if ($method === 'GET') {
    if (!empty($_GET['id'])) {
        $stmt = $pdo->prepare($SELECT . " WHERE sc.id = ?");
        $stmt->execute([(int)$_GET['id']]);
        $row = $stmt->fetch();
        if (!$row) json_out(['success' => false, 'error' => 'Not found'], 404);
        json_out(['success' => true, 'data' => $row]);
    }
    $stmt = $pdo->query($SELECT . " ORDER BY sc.departure_time");
    json_out(['success' => true, 'data' => $stmt->fetchAll()]);
}

require_admin();

if ($method === 'POST') {
    $in = json_in();
    $bus_id = (int)($in['bus_id'] ?? 0);
    $route_id = (int)($in['route_id'] ?? 0);
    $driver_id = !empty($in['driver_id']) ? (int)$in['driver_id'] : null;
    $trip_label = clean_str($in['trip_label'] ?? 'Trip');
    $direction = ($in['direction'] ?? 'onward') === 'return' ? 'return' : 'onward';
    $departure_time = clean_str($in['departure_time'] ?? '');
    $days_active = clean_str($in['days_active'] ?? 'Mon,Tue,Wed,Thu,Fri,Sat');
    $status = ($in['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

    if (!$bus_id || !$route_id || !$departure_time) {
        json_out(['success' => false, 'error' => 'bus_id, route_id and departure_time are required'], 400);
    }

    $stmt = $pdo->prepare("
        INSERT INTO schedules (bus_id, route_id, driver_id, trip_label, direction, departure_time, days_active, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([$bus_id, $route_id, $driver_id, $trip_label, $direction, $departure_time, $days_active, $status]);
    audit_log('admin:' . $_SESSION['admin_id'], 'schedule_created', ['bus_id' => $bus_id, 'route_id' => $route_id]);
    json_out(['success' => true, 'id' => (int)$pdo->lastInsertId()], 201);
}

if ($method === 'PUT') {
    $in = json_in();
    $id = (int)($in['id'] ?? 0);
    if (!$id) json_out(['success' => false, 'error' => 'id is required'], 400);

    $stmt = $pdo->prepare("
        UPDATE schedules SET bus_id=?, route_id=?, driver_id=?, trip_label=?, direction=?, departure_time=?, days_active=?, status=?
        WHERE id=?
    ");
    $stmt->execute([
        (int)($in['bus_id'] ?? 0),
        (int)($in['route_id'] ?? 0),
        !empty($in['driver_id']) ? (int)$in['driver_id'] : null,
        clean_str($in['trip_label'] ?? 'Trip'),
        ($in['direction'] ?? 'onward') === 'return' ? 'return' : 'onward',
        clean_str($in['departure_time'] ?? ''),
        clean_str($in['days_active'] ?? 'Mon,Tue,Wed,Thu,Fri,Sat'),
        ($in['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active',
        $id,
    ]);
    audit_log('admin:' . $_SESSION['admin_id'], 'schedule_updated', ['id' => $id]);
    json_out(['success' => true]);
}

if ($method === 'DELETE') {
    parse_str(file_get_contents('php://input'), $params);
    $id = (int)($_GET['id'] ?? $params['id'] ?? 0);
    if (!$id) json_out(['success' => false, 'error' => 'id is required'], 400);
    $stmt = $pdo->prepare("DELETE FROM schedules WHERE id = ?");
    $stmt->execute([$id]);
    audit_log('admin:' . $_SESSION['admin_id'], 'schedule_deleted', ['id' => $id]);
    json_out(['success' => true]);
}

json_out(['success' => false, 'error' => 'Method not allowed'], 405);
