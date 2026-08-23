<?php
require_once __DIR__ . '/../includes/functions.php';
$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_out(['success' => false, 'error' => 'GET required'], 405);
}

$driverId = require_driver();

// ?range= today | yesterday | 7days | month  (default: 7days)
$range = clean_str($_GET['range'] ?? '7days');
$params = [$driverId];
$dateWhere = '';
if ($range === 'today') {
    $dateWhere = 'AND th.trip_date = CURDATE()';
} elseif ($range === 'yesterday') {
    $dateWhere = 'AND th.trip_date = CURDATE() - INTERVAL 1 DAY';
} elseif ($range === 'month') {
    $dateWhere = 'AND th.trip_date >= CURDATE() - INTERVAL 30 DAY';
} else {
    $dateWhere = 'AND th.trip_date >= CURDATE() - INTERVAL 7 DAY';
}

$stmt = $pdo->prepare("
    SELECT th.*, b.bus_number, r.route_name,
           TIMESTAMPDIFF(MINUTE, th.started_at, th.ended_at) AS duration_min
    FROM trip_history th
    JOIN buses b ON b.id = th.bus_id
    JOIN routes r ON r.id = th.route_id
    WHERE th.driver_id = ? $dateWhere
    ORDER BY th.trip_date DESC, th.started_at DESC
    LIMIT 100
");
$stmt->execute($params);
json_out(['success' => true, 'data' => $stmt->fetchAll()]);
