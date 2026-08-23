<?php
/**
 * Nearest-Bus Finder
 * --------------------------------
 * Ranks buses serving the student's chosen pickup point using ONLY live
 * GPS positions (haversine distance) and each bus's current real speed.
 * There is no prediction, interpolation, or simulated movement here —
 * every distance/ETA number is derived from the driver phone's most
 * recent real GPS ping (see api/gps_update.php).
 */
require_once __DIR__ . '/../includes/functions.php';
$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_out(['success' => false, 'error' => 'GET required'], 405);
}

$stopId = (int)($_GET['stop_id'] ?? 0);
$direction = in_array($_GET['direction'] ?? '', ['onward', 'return'], true) ? $_GET['direction'] : 'onward';
if (!$stopId) json_out(['success' => false, 'error' => 'stop_id is required'], 400);

$stmt = $pdo->prepare("SELECT * FROM stops WHERE id = ?");
$stmt->execute([$stopId]);
$stop = $stmt->fetch();
if (!$stop) json_out(['success' => false, 'error' => 'Stop not found'], 404);

$stmt = $pdo->prepare("
    SELECT t.*, b.bus_number, r.route_name
    FROM trips t
    JOIN buses b ON b.id = t.bus_id
    JOIN routes r ON r.id = t.route_id
    WHERE t.trip_date = CURDATE()
      AND t.direction = ?
      AND t.status IN ('running','paused','delayed')
      AND t.route_id IN (SELECT route_id FROM route_stops WHERE stop_id = ? AND direction = ?)
");
$stmt->execute([$direction, $stopId, $direction]);
$trips = $stmt->fetchAll();

$candidates = [];
foreach ($trips as $t) {
    $stmt2 = $pdo->prepare("
        SELECT rs.*, s.name AS stop_name FROM route_stops rs JOIN stops s ON s.id = rs.stop_id
        WHERE rs.route_id = ? AND rs.direction = ? ORDER BY rs.stop_order
    ");
    $stmt2->execute([$t['route_id'], $direction]);
    $routeStops = $stmt2->fetchAll();

    $targetOrder = null; $lastOrder = null;
    foreach ($routeStops as $rs) {
        if ((int)$rs['stop_id'] === $stopId) $targetOrder = (int)$rs['stop_order'];
        if ((int)$rs['stop_id'] === (int)$t['last_stop_id']) $lastOrder = (int)$rs['stop_order'];
    }

    $hasPassed = ($lastOrder !== null && $targetOrder !== null) ? ($lastOrder >= $targetOrder) : false;

    $distanceKm = null; $etaMin = null;
    if ($t['current_lat'] !== null) {
        $distanceKm = round(haversine_km((float)$t['current_lat'], (float)$t['current_lng'], (float)$stop['latitude'], (float)$stop['longitude']), 2);
        $etaMin = eta_minutes($distanceKm, (float)$t['current_speed']);
    }

    $candidates[] = [
        'trip_id' => (int)$t['id'],
        'bus_number' => $t['bus_number'],
        'route_name' => $t['route_name'],
        'status' => $t['status'],
        'distance_km' => $distanceKm,
        'eta_minutes' => $etaMin,
        'speed' => (float)$t['current_speed'],
        'has_passed_pickup' => $hasPassed,
        'delayed' => $t['status'] === 'delayed',
    ];
}

// Split into viable (not yet passed, has a live position) vs others
$viable = array_values(array_filter($candidates, fn($c) => !$c['has_passed_pickup'] && $c['eta_minutes'] !== null));
$passed = array_values(array_filter($candidates, fn($c) => $c['has_passed_pickup']));
$noSignal = array_values(array_filter($candidates, fn($c) => $c['eta_minutes'] === null && !$c['has_passed_pickup']));

usort($viable, fn($a, $b) => $a['eta_minutes'] <=> $b['eta_minutes']);
$nearest = $viable[0] ?? null;

$byDistance = $viable;
usort($byDistance, fn($a, $b) => $a['distance_km'] <=> $b['distance_km']);
$closestByDistance = $byDistance[0] ?? null;

$delayedBuses = array_values(array_filter($candidates, fn($c) => $c['delayed']));

json_out([
    'success' => true,
    'pickup_point' => $stop['name'],
    'direction' => $direction,
    'best_option' => $nearest,
    'nearest_by_distance' => $closestByDistance,
    'all_upcoming' => $viable,
    'already_passed' => $passed,
    'delayed' => $delayedBuses,
    'no_gps_signal' => $noSignal,
    'message' => $nearest
        ? "{$nearest['bus_number']} on {$nearest['route_name']} is arriving in about {$nearest['eta_minutes']} min ({$nearest['distance_km']} km away)."
        : 'No buses currently en route to this stop. Check the schedule or try again shortly.',
]);
