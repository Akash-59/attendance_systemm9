<?php
require_once __DIR__ . '/../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['success' => false, 'error' => 'POST required'], 405);
}

$driverId = require_driver_device();
$pdo = get_db();
$in = json_in();

$tripId = (int)($in['trip_id'] ?? 0);
$lat = isset($in['latitude']) ? (float)$in['latitude'] : null;
$lng = isset($in['longitude']) ? (float)$in['longitude'] : null;
$speed = (float)($in['speed'] ?? 0);       // km/h
$heading = (float)($in['heading'] ?? 0);   // degrees 0-360
$battery = isset($in['battery_percent']) && $in['battery_percent'] !== '' ? max(0, min(100, (int)$in['battery_percent'])) : null;
$accuracy = isset($in['accuracy']) && $in['accuracy'] !== '' ? (float)$in['accuracy'] : null;

if (!$tripId || $lat === null || $lng === null) {
    json_out(['success' => false, 'error' => 'trip_id, latitude and longitude are required'], 400);
}

// Verify this trip belongs to the authenticated driver and is active.
// 'paused' and 'emergency' still accept pings — per spec, GPS keeps
// updating while paused/in an emergency, only the displayed status
// differs. We simply must not let a background ping silently flip a
// paused/emergency trip back to 'running'.
$stmt = $pdo->prepare("SELECT *, TIMESTAMPDIFF(SECOND, last_update, NOW()) AS seconds_since_update FROM trips WHERE id = ? AND driver_id = ?");
$stmt->execute([$tripId, $driverId]);
$trip = $stmt->fetch();
if (!$trip) json_out(['success' => false, 'error' => 'Trip not found for this driver'], 404);
if (!in_array($trip['status'], ['running', 'delayed', 'paused', 'emergency'], true)) {
    json_out(['success' => false, 'error' => 'Trip is not currently active (status: ' . $trip['status'] . ')'], 409);
}
// Keep the trip's own status as-is unless it's currently 'delayed', in
// which case a fresh ping clears the delay back to 'running'. Never
// downgrade 'paused' or 'emergency' just because a ping arrived.
$statusToWrite = in_array($trip['status'], ['paused', 'emergency'], true) ? $trip['status'] : 'running';

// Find nearest stop on this route/direction to report "last stop passed" / "next stop"
$stmt = $pdo->prepare("
    SELECT rs.*, s.name AS stop_name, s.latitude, s.longitude
    FROM route_stops rs JOIN stops s ON s.id = rs.stop_id
    WHERE rs.route_id = ? AND rs.direction = ?
    ORDER BY rs.stop_order
");
$stmt->execute([$trip['route_id'], $trip['direction']]);
$stops = $stmt->fetchAll();

$nearestStopId = null;
$minDist = null;
foreach ($stops as $s) {
    $d = haversine_km($lat, $lng, (float)$s['latitude'], (float)$s['longitude']);
    if ($minDist === null || $d < $minDist) {
        $minDist = $d;
        $nearestStopId = $s['stop_id'];
    }
}

// ---------------------------------------------------------------------
// GPS quality filtering. Every accepted point is still 100% real device
// GPS — nothing here estimates or invents a position. This only decides
// whether to (a) throttle a too-frequent ping, (b) drop a physically
// impossible jump (classic GPS glitch, e.g. a multipath reflection), or
// (c) treat a near-zero movement while parked as sensor jitter rather
// than genuine motion — the pin should not visibly shake while the bus
// is standing still at a signal.
// ---------------------------------------------------------------------
$prevLat = $trip['current_lat'] !== null ? (float)$trip['current_lat'] : null;
$prevLng = $trip['current_lng'] !== null ? (float)$trip['current_lng'] : null;
// From MySQL's own clock (TIMESTAMPDIFF in the SELECT above), never from
// PHP's time()/strtotime() against a MySQL NOW() value. Mixing those two
// clocks breaks the instant the PHP and MySQL servers' timezones disagree
// (very common on shared hosting) — a negative/bogus elapsed value here
// used to make the throttle below reject *every* ping after the first as
// "too frequent," freezing the bus's position forever even while it was
// genuinely moving.
$secsSincePrev = $trip['seconds_since_update'];

// Throttle: never accept two pings from the same trip under 1s apart.
// Real phone GPS itself rarely reports faster than that anyway — this
// only protects against a runaway client retry loop.
if ($secsSincePrev !== null && $secsSincePrev < 1) {
    json_out(['success' => true, 'skipped' => 'too_frequent', 'nearest_stop_id' => $nearestStopId]);
}

$distM = null;
$impliedSpeedKmh = null;
if ($prevLat !== null && $prevLng !== null) {
    $distM = haversine_km($prevLat, $prevLng, $lat, $lng) * 1000;
    if ($secsSincePrev && $secsSincePrev > 0) {
        $impliedSpeedKmh = ($distM / 1000) / ($secsSincePrev / 3600);
    }
}

// Drop implausible teleports (a shuttle bus cannot exceed ~120 km/h) —
// this is bad GPS data, not a real bus movement, so we never show it.
if ($impliedSpeedKmh !== null && $impliedSpeedKmh > 120) {
    audit_log('driver:' . $driverId, 'gps_rejected_jump', [
        'trip_id' => $tripId, 'implied_kmh' => round($impliedSpeedKmh, 1), 'dist_m' => round($distM, 1),
    ]);
    json_out(['success' => true, 'skipped' => 'implausible_jump', 'nearest_stop_id' => $nearestStopId]);
}

// Sub-3m "movement" while reported speed is ~0 is GPS jitter, not real
// motion — keep the bus pinned at its last known point but still refresh
// last_update so it correctly stays "online", and skip writing a new
// breadcrumb row so gps_logs doesn't fill up with noise.
$isJitter = ($distM !== null && $distM < 3 && $speed < 1);

$pdo->beginTransaction();
try {
    if ($isJitter) {
        $pdo->prepare("
            UPDATE trips
            SET current_speed=?, battery_percent=COALESCE(?, battery_percent), gps_accuracy_m=COALESCE(?, gps_accuracy_m), last_update=NOW(), status=?
            WHERE id=?
        ")->execute([$speed, $battery, $accuracy, $statusToWrite, $tripId]);
    } else {
        $pdo->prepare("
            UPDATE trips
            SET current_lat=?, current_lng=?, current_speed=?, current_heading=?, last_stop_id=?,
                battery_percent=COALESCE(?, battery_percent), gps_accuracy_m=COALESCE(?, gps_accuracy_m), last_update=NOW(), status=?
            WHERE id=?
        ")->execute([$lat, $lng, $speed, $heading, $nearestStopId, $battery, $accuracy, $statusToWrite, $tripId]);

        $pdo->prepare("
            INSERT INTO gps_logs (trip_id, bus_id, latitude, longitude, speed, heading)
            VALUES (?, ?, ?, ?, ?, ?)
        ")->execute([$tripId, $trip['bus_id'], $lat, $lng, $speed, $heading]);
    }

    $pdo->commit();
} catch (Exception $e) {
    $pdo->rollBack();
    json_out(['success' => false, 'error' => 'Failed to save GPS ping'], 500);
}

json_out(['success' => true, 'nearest_stop_id' => $nearestStopId, 'jitter_filtered' => $isJitter]);
