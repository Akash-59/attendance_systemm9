<?php
require_once __DIR__ . '/../includes/functions.php';
$pdo = get_db();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $stmt = $pdo->query("SELECT id, name, phone, license_no, username, status, active_device_label, device_logged_in_at, created_at FROM drivers ORDER BY name");
    json_out(['success' => true, 'data' => $stmt->fetchAll()]);
}

require_admin();

if ($method === 'POST') {
    $in = json_in();
    $name = clean_str($in['name'] ?? '');
    $phone = clean_str($in['phone'] ?? '');
    $license_no = clean_str($in['license_no'] ?? '');
    $username = clean_str($in['username'] ?? '');
    $password = (string)($in['password'] ?? '');
    $status = ($in['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

    if (!$name || !$username || strlen($password) < 6) {
        json_out(['success' => false, 'error' => 'name, username and a password (min 6 chars) are required'], 400);
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    try {
        $stmt = $pdo->prepare("INSERT INTO drivers (name, phone, license_no, username, password_hash, status) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$name, $phone, $license_no, $username, $hash, $status]);
    } catch (PDOException $e) {
        json_out(['success' => false, 'error' => 'Username already exists'], 409);
    }
    audit_log('admin:' . $_SESSION['admin_id'], 'driver_created', ['username' => $username]);
    json_out(['success' => true, 'id' => (int)$pdo->lastInsertId()], 201);
}

if ($method === 'PUT') {
    $in = json_in();
    $id = (int)($in['id'] ?? 0);
    if (!$id) json_out(['success' => false, 'error' => 'id is required'], 400);

    if (!empty($in['password'])) {
        $hash = password_hash((string)$in['password'], PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE drivers SET name=?, phone=?, license_no=?, status=?, password_hash=? WHERE id=?");
        $stmt->execute([
            clean_str($in['name'] ?? ''), clean_str($in['phone'] ?? ''), clean_str($in['license_no'] ?? ''),
            ($in['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active', $hash, $id,
        ]);
    } else {
        $stmt = $pdo->prepare("UPDATE drivers SET name=?, phone=?, license_no=?, status=? WHERE id=?");
        $stmt->execute([
            clean_str($in['name'] ?? ''), clean_str($in['phone'] ?? ''), clean_str($in['license_no'] ?? ''),
            ($in['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active', $id,
        ]);
    }
    audit_log('admin:' . $_SESSION['admin_id'], 'driver_updated', ['id' => $id]);
    json_out(['success' => true]);
}

if ($method === 'DELETE') {
    parse_str(file_get_contents('php://input'), $params);
    $id = (int)($_GET['id'] ?? $params['id'] ?? 0);
    if (!$id) json_out(['success' => false, 'error' => 'id is required'], 400);

    // drivers -> sos_alerts cascades on DELETE (trips/schedules just null
    // out the driver_id, which is fine). A hard delete here used to
    // silently erase a driver's entire SOS/incident history along with
    // their account. If they have trip or SOS history, deactivate instead.
    if (driver_has_history($pdo, $id)) {
        $pdo->prepare("UPDATE drivers SET status='inactive' WHERE id=?")->execute([$id]);
        audit_log('admin:' . $_SESSION['admin_id'], 'driver_deactivated_instead_of_deleted', ['id' => $id]);
        json_out([
            'success' => true,
            'deactivated_instead' => true,
            'message' => 'This driver has trip or SOS history, so their account was set to Inactive instead of being deleted — deleting it would have erased their incident/safety history.',
        ]);
    }

    try {
        $stmt = $pdo->prepare("DELETE FROM drivers WHERE id = ?");
        $stmt->execute([$id]);
    } catch (PDOException $e) {
        json_out(['success' => false, 'error' => 'Could not delete this driver — still referenced elsewhere. Set them to Inactive instead.'], 409);
    }
    audit_log('admin:' . $_SESSION['admin_id'], 'driver_deleted', ['id' => $id]);
    json_out(['success' => true]);
}

json_out(['success' => false, 'error' => 'Method not allowed'], 405);
