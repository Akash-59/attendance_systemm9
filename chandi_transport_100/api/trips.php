<?php
require_once __DIR__ . '/../includes/functions.php';
$pdo = get_db();
$method = $_SERVER['REQUEST_METHOD'];

$SELECT = "
    SELECT t.*, b.bus_number, r.route_name, d.name AS driver_name, d.phone AS driver_phone
    FROM trips t
    JOIN buses b ON b.id = t.bus_id
    JOIN routes r ON r.id = t.route_id
    LEFT JOIN drivers d ON d.id = t.driver_id
";

// -------------------------------------------------------------------
// GET: list trips. Supports ?status=running,paused / ?route_id= / ?driver_today=1
// -------------------------------------------------------------------
if ($method === 'GET') {

    if (!empty($_GET['driver_today'])) {
        $driverId = require_driver();
        $today = date('Y-m-d');
        $dow = date('D'); // Mon, Tue, ...
        $stmt = $pdo->prepare("
            SELECT sc.*, b.bus_number, r.id AS route_id, r.route_name,
                   tr.id AS trip_id, tr.status AS trip_status, tr.pause_reason, tr.started_at, tr.ended_at,
                   tr.current_lat, tr.current_lng, tr.current_speed, tr.current_heading, tr.last_stop_id,
                   tr.last_update, tr.battery_percent, tr.gps_accuracy_m
            FROM schedules sc
            JOIN buses b ON b.id = sc.bus_id
            JOIN routes r ON r.id = sc.route_id
            LEFT JOIN trips tr ON tr.schedule_id = sc.id AND tr.trip_date = ?
            WHERE sc.driver_id = ? AND sc.status = 'active' AND FIND_IN_SET(?, sc.days_active)
            ORDER BY sc.departure_time
        ");
        $stmt->execute([$today, $driverId, $dow]);
        json_out(['success' => true, 'data' => $stmt->fetchAll()]);
    }

    // Same lazy sweep as dashboard_stats.php — this listing is what the
    // admin dashboard polls every few seconds, so it's a reliable place to
    // catch and close trips a driver's phone abandoned mid-route.
    close_abandoned_trips($pdo);

    $where = [];
    $params = [];

    if (!empty($_GET['status'])) {
        $statuses = array_map('trim', explode(',', $_GET['status']));
        $placeholders = implode(',', array_fill(0, count($statuses), '?'));
        $where[] = "t.status IN ($placeholders)";
        $params = array_merge($params, $statuses);
    }
    if (!empty($_GET['route_id'])) {
        $where[] = "t.route_id = ?";
        $params[] = (int)$_GET['route_id'];
    }
    if (!empty($_GET['trip_date'])) {
        $where[] = "t.trip_date = ?";
        $params[] = $_GET['trip_date'];
    } else {
        $where[] = "t.trip_date = ?";
        $params[] = date('Y-m-d');
    }

    $sql = $SELECT . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY t.last_update DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    json_out(['success' => true, 'data' => $stmt->fetchAll()]);
}

// -------------------------------------------------------------------
// POST: trip lifecycle actions performed by the logged-in driver
// body: { action: 'start'|'pause'|'resume'|'end', schedule_id?, trip_id? }
// -------------------------------------------------------------------
if ($method === 'POST') {
    $driverId = require_driver_device();
    $in = json_in();
    $action = clean_str($in['action'] ?? '');

    if ($action === 'start') {
        $scheduleId = (int)($in['schedule_id'] ?? 0);
        if (!$scheduleId) json_out(['success' => false, 'error' => 'schedule_id is required'], 400);

        $stmt = $pdo->prepare("SELECT * FROM schedules WHERE id = ? AND driver_id = ?");
        $stmt->execute([$scheduleId, $driverId]);
        $sched = $stmt->fetch();
        if (!$sched) json_out(['success' => false, 'error' => 'Schedule not found for this driver'], 404);

        $today = date('Y-m-d');
        $stmt = $pdo->prepare("SELECT * FROM trips WHERE schedule_id = ? AND trip_date = ?");
        $stmt->execute([$scheduleId, $today]);
        $existing = $stmt->fetch();

        // --- Duplicate-active-trip guard (audit fix) ------------------
        // The previous check only looked at this exact schedule_id, so
        // the SAME physical bus assigned to two different schedules (e.g.
        // a "Morning" and an "Evening" run reusing BUS-01) could be
        // started twice at once, producing two live GPS trails for one
        // bus and confusing/duplicating its marker on both dashboards.
        // We now also block starting a *different* schedule's trip for a
        // bus that already has a running/paused/delayed/emergency trip
        // today, regardless of which schedule that trip came from.
        if (!$existing) {
            $busBusyStmt = $pdo->prepare("
                SELECT id, schedule_id FROM trips
                WHERE bus_id = ? AND trip_date = ? AND status IN ('running','paused','delayed','emergency')
                LIMIT 1
            ");
            $busBusyStmt->execute([$sched['bus_id'], $today]);
            $busBusy = $busBusyStmt->fetch();
            if ($busBusy) {
                json_out([
                    'success' => false,
                    'error' => 'This bus already has an active trip in progress today (trip #' . $busBusy['id'] . '). End that trip before starting another one on the same bus.',
                ], 409);
            }
        }

        if ($existing) {
            if (in_array($existing['status'], ['running', 'paused', 'delayed', 'emergency'], true)) {
                // Already active — re-issuing "start" is a no-op, not a duplicate trip.
                json_out(['success' => true, 'trip_id' => $existing['id']]);
            }
            $stmt = $pdo->prepare("UPDATE trips SET status='running', started_at=COALESCE(started_at, NOW()) WHERE id=?");
            $stmt->execute([$existing['id']]);
            $tripId = $existing['id'];
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO trips (schedule_id, bus_id, driver_id, route_id, direction, trip_date, status, started_at)
                VALUES (?, ?, ?, ?, ?, ?, 'running', NOW())
            ");
            $stmt->execute([$scheduleId, $sched['bus_id'], $driverId, $sched['route_id'], $sched['direction'], $today]);
            $tripId = (int)$pdo->lastInsertId();
        }
        audit_log('driver:' . $driverId, 'trip_started', ['trip_id' => $tripId]);
        json_out(['success' => true, 'trip_id' => $tripId]);
    }

    if (in_array($action, ['pause', 'resume', 'end', 'emergency_start', 'emergency_clear'], true)) {
        $tripId = (int)($in['trip_id'] ?? 0);
        if (!$tripId) json_out(['success' => false, 'error' => 'trip_id is required'], 400);

        $stmt = $pdo->prepare("SELECT * FROM trips WHERE id = ? AND driver_id = ?");
        $stmt->execute([$tripId, $driverId]);
        $trip = $stmt->fetch();
        if (!$trip) json_out(['success' => false, 'error' => 'Trip not found for this driver'], 404);

        if ($action === 'pause') {
            $reason = clean_str($in['reason'] ?? 'Other');
            $pdo->prepare("UPDATE trips SET status='paused', pause_reason=? WHERE id=?")->execute([$reason, $tripId]);
        } elseif ($action === 'resume') {
            $pdo->prepare("UPDATE trips SET status='running', pause_reason=NULL WHERE id=?")->execute([$tripId]);
        } elseif ($action === 'emergency_start') {
            $reason = clean_str($in['reason'] ?? 'Emergency');
            $pdo->prepare("UPDATE trips SET status='emergency', pause_reason=? WHERE id=?")->execute([$reason, $tripId]);
        } elseif ($action === 'emergency_clear') {
            // Return to running (GPS was still updating throughout) so the
            // driver can carry on the trip after the situation is resolved.
            $pdo->prepare("UPDATE trips SET status='running', pause_reason=NULL WHERE id=?")->execute([$tripId]);
        } elseif ($action === 'end') {
            $pdo->prepare("UPDATE trips SET status='completed', ended_at=NOW() WHERE id=?")->execute([$tripId]);

            $countStmt = $pdo->prepare("SELECT COUNT(*) c FROM gps_logs WHERE trip_id = ?");
            $countStmt->execute([$tripId]);
            $count = (int)$countStmt->fetch()['c'];

            $pdo->prepare("
                INSERT INTO trip_history (trip_id, bus_id, driver_id, route_id, direction, trip_date, started_at, ended_at, total_gps_points, final_status)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?, 'completed')
            ")->execute([$tripId, $trip['bus_id'], $trip['driver_id'], $trip['route_id'], $trip['direction'], $trip['trip_date'], $trip['started_at'], $count]);
        }
        audit_log('driver:' . $driverId, 'trip_' . $action, ['trip_id' => $tripId]);
        json_out(['success' => true]);
    }

    json_out(['success' => false, 'error' => 'Unknown action'], 400);
}

json_out(['success' => false, 'error' => 'Method not allowed'], 405);
