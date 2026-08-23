<?php
require_once __DIR__ . '/../includes/functions.php';
$pdo = get_db();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $stmt = $pdo->query("SELECT * FROM stops ORDER BY type, name");
    json_out(['success' => true, 'data' => $stmt->fetchAll()]);
}

require_admin();

if ($method === 'POST') {
    $in = json_in();
    $name = clean_str($in['name'] ?? '');
    $lat = (float)($in['latitude'] ?? 0);
    $lng = (float)($in['longitude'] ?? 0);
    $type = in_array($in['type'] ?? '', ['pickup', 'destination', 'both'], true) ? $in['type'] : 'pickup';

    if (!$name || !$lat || !$lng) json_out(['success' => false, 'error' => 'name, latitude and longitude are required'], 400);

    $stmt = $pdo->prepare("INSERT INTO stops (name, latitude, longitude, type) VALUES (?, ?, ?, ?)");
    $stmt->execute([$name, $lat, $lng, $type]);
    audit_log('admin:' . $_SESSION['admin_id'], 'stop_created', ['name' => $name]);
    json_out(['success' => true, 'id' => (int)$pdo->lastInsertId()], 201);
}

if ($method === 'PUT') {
    $in = json_in();
    $id = (int)($in['id'] ?? 0);
    if (!$id) json_out(['success' => false, 'error' => 'id is required'], 400);
    $stmt = $pdo->prepare("UPDATE stops SET name=?, latitude=?, longitude=?, type=? WHERE id=?");
    $stmt->execute([
        clean_str($in['name'] ?? ''), (float)($in['latitude'] ?? 0), (float)($in['longitude'] ?? 0),
        in_array($in['type'] ?? '', ['pickup', 'destination', 'both'], true) ? $in['type'] : 'pickup', $id,
    ]);
    audit_log('admin:' . $_SESSION['admin_id'], 'stop_updated', ['id' => $id]);
    json_out(['success' => true]);
}

if ($method === 'DELETE') {
    parse_str(file_get_contents('php://input'), $params);
    $id = (int)($_GET['id'] ?? $params['id'] ?? 0);
    if (!$id) json_out(['success' => false, 'error' => 'id is required'], 400);

    // stops -> route_stops cascades on DELETE. Deleting a stop still used
    // by a route used to silently remove it from that route's stop order
    // (shifting distances/ETAs for every student watching that route)
    // with no warning at all.
    if (stop_in_use($pdo, $id)) {
        json_out([
            'success' => false,
            'error' => 'This stop is still used on at least one route and cannot be deleted. Remove it from that route first.',
        ], 409);
    }

    try {
        $stmt = $pdo->prepare("DELETE FROM stops WHERE id = ?");
        $stmt->execute([$id]);
    } catch (PDOException $e) {
        json_out(['success' => false, 'error' => 'Could not delete this stop — still referenced elsewhere.'], 409);
    }
    audit_log('admin:' . $_SESSION['admin_id'], 'stop_deleted', ['id' => $id]);
    json_out(['success' => true]);
}

json_out(['success' => false, 'error' => 'Method not allowed'], 405);
