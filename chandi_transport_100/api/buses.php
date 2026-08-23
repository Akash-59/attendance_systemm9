<?php
require_once __DIR__ . '/../includes/functions.php';
$pdo = get_db();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $stmt = $pdo->query("
        SELECT b.*, d.name AS driver_name
        FROM buses b
        LEFT JOIN drivers d ON d.id = b.driver_id
        ORDER BY b.bus_number
    ");
    json_out(['success' => true, 'data' => $stmt->fetchAll()]);
}

// All write operations require an admin session
require_admin();

if ($method === 'POST') {
    $in = json_in();
    $bus_number = clean_str($in['bus_number'] ?? '');
    $plate_number = clean_str($in['plate_number'] ?? '');
    $capacity = (int)($in['capacity'] ?? 45);
    $driver_id = !empty($in['driver_id']) ? (int)$in['driver_id'] : null;
    $status = in_array($in['status'] ?? '', ['active', 'inactive', 'maintenance'], true) ? $in['status'] : 'active';

    if (!$bus_number) json_out(['success' => false, 'error' => 'bus_number is required'], 400);

    $stmt = $pdo->prepare("INSERT INTO buses (bus_number, plate_number, capacity, driver_id, status) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$bus_number, $plate_number, $capacity, $driver_id, $status]);
    audit_log('admin:' . $_SESSION['admin_id'], 'bus_created', ['bus_number' => $bus_number]);
    json_out(['success' => true, 'id' => (int)$pdo->lastInsertId()], 201);
}

if ($method === 'PUT') {
    $in = json_in();
    $id = (int)($in['id'] ?? 0);
    if (!$id) json_out(['success' => false, 'error' => 'id is required'], 400);

    $stmt = $pdo->prepare("
        UPDATE buses SET bus_number = ?, plate_number = ?, capacity = ?, driver_id = ?, status = ?
        WHERE id = ?
    ");
    $stmt->execute([
        clean_str($in['bus_number'] ?? ''),
        clean_str($in['plate_number'] ?? ''),
        (int)($in['capacity'] ?? 45),
        !empty($in['driver_id']) ? (int)$in['driver_id'] : null,
        in_array($in['status'] ?? '', ['active', 'inactive', 'maintenance'], true) ? $in['status'] : 'active',
        $id,
    ]);
    audit_log('admin:' . $_SESSION['admin_id'], 'bus_updated', ['id' => $id]);
    json_out(['success' => true]);
}

if ($method === 'DELETE') {
    parse_str(file_get_contents('php://input'), $params);
    $id = (int)($_GET['id'] ?? $params['id'] ?? 0);
    if (!$id) json_out(['success' => false, 'error' => 'id is required'], 400);

    // buses -> trips -> trip_history/gps_logs cascade on DELETE. A hard
    // delete here used to silently wipe every past trip and GPS breadcrumb
    // for this bus. If it has real history, deactivate it instead so the
    // record (and its history) survives; only allow a hard delete for a
    // bus that never actually ran.
    if (bus_has_history($pdo, $id)) {
        $pdo->prepare("UPDATE buses SET status='inactive' WHERE id=?")->execute([$id]);
        audit_log('admin:' . $_SESSION['admin_id'], 'bus_deactivated_instead_of_deleted', ['id' => $id]);
        json_out([
            'success' => true,
            'deactivated_instead' => true,
            'message' => 'This bus has trip history, so it was set to Inactive instead of being deleted — deleting it would have erased all its past trips and GPS records.',
        ]);
    }

    try {
        $stmt = $pdo->prepare("DELETE FROM buses WHERE id = ?");
        $stmt->execute([$id]);
    } catch (PDOException $e) {
        json_out(['success' => false, 'error' => 'Could not delete this bus — it is still referenced elsewhere (e.g. a schedule). Set it to Inactive instead.'], 409);
    }
    audit_log('admin:' . $_SESSION['admin_id'], 'bus_deleted', ['id' => $id]);
    json_out(['success' => true]);
}

json_out(['success' => false, 'error' => 'Method not allowed'], 405);
