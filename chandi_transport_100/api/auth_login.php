<?php
require_once __DIR__ . '/../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['success' => false, 'error' => 'POST required'], 405);
}

$in = json_in();
$role = clean_str($in['role'] ?? '');       // 'admin' | 'driver'
$username = clean_str($in['username'] ?? '');
$password = (string)($in['password'] ?? '');
$deviceLabel = clean_str($in['device_label'] ?? '') ?: 'Unknown device';

if (!$username || !$password || !in_array($role, ['admin', 'driver'], true)) {
    json_out(['success' => false, 'error' => 'role, username and password are required'], 400);
}

$pdo = get_db();
$table = $role === 'admin' ? 'admins' : 'drivers';

$stmt = $pdo->prepare("SELECT * FROM {$table} WHERE username = ? LIMIT 1");
$stmt->execute([$username]);
$user = $stmt->fetch();

if (!$user || !password_verify($password, $user['password_hash'])) {
    json_out(['success' => false, 'error' => 'Invalid credentials'], 401);
}

if ($role === 'driver' && $user['status'] !== 'active') {
    json_out(['success' => false, 'error' => 'Driver account is inactive'], 403);
}

session_regenerate_id(true);
if ($role === 'admin') {
    $_SESSION['admin_id'] = $user['id'];
    $_SESSION['admin_name'] = $user['full_name'];
    unset($_SESSION['driver_id'], $_SESSION['device_token']);
} else {
    $deviceToken = generate_device_token();
    $_SESSION['driver_id'] = $user['id'];
    $_SESSION['driver_name'] = $user['name'];
    $_SESSION['device_token'] = $deviceToken;
    unset($_SESSION['admin_id']);

    // This login becomes the sole active GPS device for this driver.
    // Any other phone still logged in with this account will fail
    // require_driver_device() on its next GPS ping or trip action.
    $pdo->prepare("UPDATE drivers SET active_device_token = ?, active_device_label = ?, device_logged_in_at = NOW() WHERE id = ?")
        ->execute([$deviceToken, $deviceLabel, $user['id']]);
}

audit_log($role . ':' . $username, 'login_success', $role === 'driver' ? ['device' => $deviceLabel] : []);

json_out([
    'success' => true,
    'role' => $role,
    'id' => (int)$user['id'],
    'name' => $role === 'admin' ? $user['full_name'] : $user['name'],
]);
