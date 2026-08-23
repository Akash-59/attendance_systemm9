<?php
require_once __DIR__ . '/../includes/functions.php';
$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_out(['success' => false, 'error' => 'GET required'], 405);
}

$stopId = !empty($_GET['stop_id']) ? (int)$_GET['stop_id'] : null;
$direction = in_array($_GET['direction'] ?? '', ['onward', 'return'], true) ? $_GET['direction'] : null;
$routeId = !empty($_GET['route_id']) ? (int)$_GET['route_id'] : null;

$result = get_live_trips_data($pdo, $stopId, $direction, $routeId);

json_out(['success' => true, 'data' => $result, 'server_time' => date('c')]);
