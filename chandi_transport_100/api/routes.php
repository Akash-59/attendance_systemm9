<?php
require_once __DIR__ . '/../includes/functions.php';
$pdo = get_db();
$method = $_SERVER['REQUEST_METHOD'];

function route_with_stops(PDO $pdo, int $routeId): ?array {
    $stmt = $pdo->prepare("SELECT * FROM routes WHERE id = ?");
    $stmt->execute([$routeId]);
    $route = $stmt->fetch();
    if (!$route) return null;

    $stmt = $pdo->prepare("
        SELECT rs.*, s.name AS stop_name, s.latitude, s.longitude, s.type
        FROM route_stops rs
        JOIN stops s ON s.id = rs.stop_id
        WHERE rs.route_id = ?
        ORDER BY rs.direction, rs.stop_order
    ");
    $stmt->execute([$routeId]);
    $stops = $stmt->fetchAll();

    $route['stops'] = [
        'onward' => array_values(array_filter($stops, fn($s) => $s['direction'] === 'onward')),
        'return' => array_values(array_filter($stops, fn($s) => $s['direction'] === 'return')),
    ];
    return $route;
}

if ($method === 'GET') {
    if (!empty($_GET['id'])) {
        $route = route_with_stops($pdo, (int)$_GET['id']);
        if (!$route) json_out(['success' => false, 'error' => 'Route not found'], 404);
        json_out(['success' => true, 'data' => $route]);
    }
    $stmt = $pdo->query("SELECT * FROM routes ORDER BY route_name");
    $routes = $stmt->fetchAll();
    foreach ($routes as &$r) {
        $r = route_with_stops($pdo, (int)$r['id']);
    }
    json_out(['success' => true, 'data' => $routes]);
}

require_admin();

if ($method === 'POST') {
    $in = json_in();
    $name = clean_str($in['route_name'] ?? '');
    $desc = clean_str($in['description'] ?? '');
    if (!$name) json_out(['success' => false, 'error' => 'route_name is required'], 400);

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("INSERT INTO routes (route_name, description) VALUES (?, ?)");
        $stmt->execute([$name, $desc]);
        $routeId = (int)$pdo->lastInsertId();
        insert_route_stops($pdo, $routeId, $in['stops'] ?? []);
        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        json_out(['success' => false, 'error' => 'Could not create route: ' . $e->getMessage()], 500);
    }
    audit_log('admin:' . $_SESSION['admin_id'], 'route_created', ['route_name' => $name]);
    json_out(['success' => true, 'id' => $routeId], 201);
}

if ($method === 'PUT') {
    $in = json_in();
    $id = (int)($in['id'] ?? 0);
    if (!$id) json_out(['success' => false, 'error' => 'id is required'], 400);

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("UPDATE routes SET route_name=?, description=? WHERE id=?");
        $stmt->execute([clean_str($in['route_name'] ?? ''), clean_str($in['description'] ?? ''), $id]);

        if (isset($in['stops'])) {
            $del = $pdo->prepare("DELETE FROM route_stops WHERE route_id = ?");
            $del->execute([$id]);
            insert_route_stops($pdo, $id, $in['stops']);
        }
        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        json_out(['success' => false, 'error' => 'Could not update route: ' . $e->getMessage()], 500);
    }
    audit_log('admin:' . $_SESSION['admin_id'], 'route_updated', ['id' => $id]);
    json_out(['success' => true]);
}

if ($method === 'DELETE') {
    parse_str(file_get_contents('php://input'), $params);
    $id = (int)($_GET['id'] ?? $params['id'] ?? 0);
    if (!$id) json_out(['success' => false, 'error' => 'id is required'], 400);

    // routes -> schedules/trips -> trip_history all cascade on DELETE. A
    // hard delete here used to silently wipe every past trip ever run on
    // this route. Routes have no status column to deactivate into, so if
    // it has real history we refuse outright rather than invent a
    // half-working soft-delete — the admin can rename/describe it as
    // discontinued via PUT, or remove its schedules first.
    if (route_has_history($pdo, $id)) {
        json_out([
            'success' => false,
            'error' => 'This route has trip history and cannot be deleted (deleting it would erase every past trip run on it). Remove its schedules if you want it to stop being used, or edit its name/description to mark it discontinued.',
        ], 409);
    }

    try {
        $stmt = $pdo->prepare("DELETE FROM routes WHERE id = ?");
        $stmt->execute([$id]);
    } catch (PDOException $e) {
        json_out(['success' => false, 'error' => 'Could not delete this route — still referenced elsewhere.'], 409);
    }
    audit_log('admin:' . $_SESSION['admin_id'], 'route_deleted', ['id' => $id]);
    json_out(['success' => true]);
}

json_out(['success' => false, 'error' => 'Method not allowed'], 405);

/**
 * stops payload shape:
 * [{stop_id, direction, stop_order, distance_from_start_km}, ...]
 */
function insert_route_stops(PDO $pdo, int $routeId, array $stops): void {
    if (!$stops) return;
    $stmt = $pdo->prepare("
        INSERT INTO route_stops (route_id, stop_id, stop_order, direction, distance_from_start_km)
        VALUES (?, ?, ?, ?, ?)
    ");
    foreach ($stops as $s) {
        $stmt->execute([
            $routeId,
            (int)($s['stop_id'] ?? 0),
            (int)($s['stop_order'] ?? 1),
            in_array($s['direction'] ?? '', ['onward', 'return'], true) ? $s['direction'] : 'onward',
            (float)($s['distance_from_start_km'] ?? 0),
        ]);
    }
}
