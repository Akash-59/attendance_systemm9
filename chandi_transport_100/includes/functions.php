<?php
/**
 * Shared helper functions used across all API endpoints.
 */

// Set explicitly so PHP never has to guess (and never emits an "It is not
// safe to rely on the system's timezone settings" warning — on gps_stream.php
// that warning text would get printed straight into the live event-stream
// output and corrupt it, which looks to the browser like a broken/failed
// update). This does NOT need to match MySQL's timezone: every place that
// compares "how long ago" now uses MySQL's own TIMESTAMPDIFF() instead of
// PHP's clock, precisely so the two servers' timezone settings never need
// to agree.
date_default_timezone_set('UTC');

require_once __DIR__ . '/../config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

/** Send a JSON response and stop execution. */
function json_out($data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data);
    exit;
}

/** Read JSON body of the current request as an associative array. */
function json_in(): array {
    $raw = file_get_contents('php://input');
    if (!$raw) return [];
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

/** Require an authenticated admin session, else respond 401. */
function require_admin(): int {
    if (empty($_SESSION['admin_id'])) {
        json_out(['success' => false, 'error' => 'Admin authentication required'], 401);
    }
    return (int)$_SESSION['admin_id'];
}

/** Require an authenticated driver session, else respond 401. */
function require_driver(): int {
    if (empty($_SESSION['driver_id'])) {
        json_out(['success' => false, 'error' => 'Driver authentication required'], 401);
    }
    return (int)$_SESSION['driver_id'];
}

/** Generate a fresh random device token for a new driver login. */
function generate_device_token(): string {
    return bin2hex(random_bytes(24));
}

/**
 * Require an authenticated driver AND verify this browser/session is
 * still that driver's active device (i.e. no newer login on another
 * phone has taken over). If the same driver account logs in on a new
 * phone, the previous phone's session fails this check and can no
 * longer push GPS updates or control trips — "newest login wins".
 */
function require_driver_device(): int {
    $driverId = require_driver();
    $pdo = get_db();
    $stmt = $pdo->prepare("SELECT active_device_token FROM drivers WHERE id = ?");
    $stmt->execute([$driverId]);
    $row = $stmt->fetch();
    $sessionToken = $_SESSION['device_token'] ?? null;

    if (!$row || !$sessionToken || !hash_equals((string)$row['active_device_token'], (string)$sessionToken)) {
        json_out([
            'success' => false,
            'error' => 'This driver account is now active on another device. Please log in again on this phone.',
            'device_superseded' => true,
        ], 409);
    }
    return $driverId;
}

/** Basic input sanitiser for strings coming from clients. */
function clean_str($v): string {
    return trim(strip_tags((string)$v));
}

/**
 * Haversine great-circle distance between two lat/lng points, in km.
 */
function haversine_km(float $lat1, float $lon1, float $lat2, float $lon2): float {
    $earthRadius = 6371; // km
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    return $earthRadius * $c;
}

/**
 * Rough ETA in minutes given distance (km) and current speed (km/h).
 * Falls back to an assumed average city/road speed if the bus is
 * stationary or speed data is missing, so the ETA doesn't show as infinite.
 */
function eta_minutes(float $distanceKm, float $speedKmh, float $fallbackSpeed = 25.0): int {
    $speed = $speedKmh > 3 ? $speedKmh : $fallbackSpeed;
    if ($speed <= 0) $speed = $fallbackSpeed;
    return (int)round(($distanceKm / $speed) * 60);
}

/** Audit log to a simple file (kept lightweight — swap for a DB table if preferred). */
function audit_log(string $actor, string $action, array $context = []): void {
    $line = sprintf(
        "[%s] actor=%s action=%s context=%s\n",
        date('Y-m-d H:i:s'),
        $actor,
        $action,
        json_encode($context)
    );
    @file_put_contents(__DIR__ . '/../logs/audit.log', $line, FILE_APPEND | LOCK_EX);
}

/**
 * Radius (km) within which the bus is considered "AT" a stop rather than
 * "between" two stops. ~90m — comfortably inside the 80-100m the spec asks
 * for, and a real-world GPS-accuracy-sized margin around a stop's pin.
 */
const STOP_ARRIVAL_RADIUS_KM = 0.09;

/**
 * Build the full stop-by-stop progress model for one trip, from real,
 * currently-known GPS only (last reported lat/lng + each stop's fixed
 * coordinates). Every number here is a haversine distance or a plain
 * distance/speed division — nothing simulated, predicted, or interpolated
 * beyond "where is the bus right now vs. these fixed stop coordinates".
 *
 * Returns null when the bus has no live position yet (never invents one).
 */
function build_route_progress(array $routeStops, ?float $lat, ?float $lng, float $speedKmh, bool $isOnline): ?array {
    if ($lat === null || $lng === null || empty($routeStops)) return null;

    // Distance from the bus's last-known position to every stop on the route.
    $withDist = [];
    foreach ($routeStops as $rs) {
        $d = haversine_km($lat, $lng, (float)$rs['latitude'], (float)$rs['longitude']);
        $withDist[] = $rs + ['dist_km' => $d];
    }

    // The stop physically nearest the bus right now.
    $nearestIdx = 0;
    foreach ($withDist as $i => $rs) {
        if ($rs['dist_km'] < $withDist[$nearestIdx]['dist_km']) $nearestIdx = $i;
    }
    $nearest = $withDist[$nearestIdx];
    $atStop = $nearest['dist_km'] <= STOP_ARRIVAL_RADIUS_KM;

    // Decide which two consecutive stops currently "bracket" the bus, using
    // only real geometry (which neighbour of the nearest stop is the bus
    // closer to) — never assumed direction of travel.
    $prevIdx = $nearestIdx > 0 ? $nearestIdx - 1 : null;
    $nextIdx = $nearestIdx < count($withDist) - 1 ? $nearestIdx + 1 : null;

    $fromIdx = $nearestIdx;
    $toIdx = $nearestIdx;
    if (!$atStop) {
        $prevDist = $prevIdx !== null ? $withDist[$prevIdx]['dist_km'] : INF;
        $nextDist = $nextIdx !== null ? $withDist[$nextIdx]['dist_km'] : INF;
        if ($prevDist < $nextDist) {
            $fromIdx = $prevIdx; $toIdx = $nearestIdx;
        } else {
            $fromIdx = $nearestIdx; $toIdx = $nextIdx ?? $nearestIdx;
        }
    }

    // Progress along the route in km, using each stop's known
    // distance_from_start_km, interpolated proportionally between the two
    // bracketing stops by real straight-line distance (not simulated).
    $fromKm = (float)$withDist[$fromIdx]['distance_from_start_km'];
    $toKm = (float)$withDist[$toIdx]['distance_from_start_km'];
    $segTotalKm = $toKm - $fromKm;
    $progressKm = $fromKm;
    if ($segTotalKm > 0.001 && $fromIdx !== $toIdx) {
        $legTotal = $withDist[$fromIdx]['dist_km'] + $withDist[$toIdx]['dist_km'];
        $frac = $legTotal > 0 ? $withDist[$fromIdx]['dist_km'] / $legTotal : 0;
        $progressKm = $fromKm + max(0, min(1, $frac)) * $segTotalKm;
    } elseif ($atStop) {
        $progressKm = (float)$nearest['distance_from_start_km'];
    }
    $lastStopRow = end($withDist);
    $routeTotalKm = (float)$lastStopRow['distance_from_start_km'];
    $percent = $routeTotalKm > 0 ? round(max(0, min(100, ($progressKm / $routeTotalKm) * 100)), 1) : 0;

    $statusText = null;
    if (!$isOnline) {
        $statusText = 'Signal lost — last seen at ' . $nearest['stop_name'];
    } elseif ($atStop) {
        $statusText = 'At ' . $nearest['stop_name'];
    } elseif ($fromIdx !== $toIdx) {
        $statusText = 'Between ' . $withDist[$fromIdx]['stop_name'] . ' and ' . $withDist[$toIdx]['stop_name'];
    } else {
        $statusText = 'Approaching ' . $nearest['stop_name'];
    }

    // "Passed" = every stop at or before the bus's current bracket-start;
    // the bracket's leading stop is "current"; everything after is "upcoming".
    $currentOrder = (int)$withDist[$toIdx]['stop_order'];
    $stops = [];
    foreach ($withDist as $rs) {
        $order = (int)$rs['stop_order'];
        if ($order < $currentOrder || ($atStop && $order === $currentOrder)) {
            $status = 'passed';
        } elseif ($order === $currentOrder) {
            $status = 'current';
        } else {
            $status = 'upcoming';
        }
        $etaMin = $status === 'upcoming' || $status === 'current'
            ? eta_minutes($rs['dist_km'], $speedKmh)
            : null;
        $stops[] = [
            'stop_id' => (int)$rs['stop_id'],
            'name' => $rs['stop_name'],
            'order' => $order,
            'status' => $status,
            'distance_km' => round($rs['dist_km'], 2),
            'eta_minutes' => $etaMin,
        ];
    }

    return [
        'status_text' => $statusText,
        'at_stop' => $atStop,
        'nearest_stop_id' => (int)$nearest['stop_id'],
        'percent_complete' => $percent,
        'stops' => $stops,
    ];
}

/**
 * Build the live-trips payload (bus positions + ETA + route shape) for a
 * given stop/direction/route filter. Shared by gps_live.php (single JSON
 * response) and gps_stream.php (pushed repeatedly over SSE) so both stay
 * in sync with exactly one implementation of "what counts as live".
 */
function get_live_trips_data(PDO $pdo, ?int $stopId, ?string $direction, ?int $routeId): array {
    $where = ["t.trip_date = CURDATE()", "t.status IN ('running','paused','delayed','emergency')"];
    $params = [];

    if ($routeId) { $where[] = "t.route_id = ?"; $params[] = $routeId; }
    if ($direction) { $where[] = "t.direction = ?"; $params[] = $direction; }

    if ($stopId) {
        $where[] = "t.route_id IN (SELECT route_id FROM route_stops WHERE stop_id = ?" . ($direction ? " AND direction = ?" : "") . ")";
        $params[] = $stopId;
        if ($direction) $params[] = $direction;
    }

    $sql = "
        SELECT t.*, b.bus_number, b.status AS bus_status, r.route_name,
               d.name AS driver_name, d.active_device_label,
               TIMESTAMPDIFF(SECOND, t.last_update, NOW()) AS seconds_since_update
        FROM trips t
        JOIN buses b ON b.id = t.bus_id
        JOIN routes r ON r.id = t.route_id
        LEFT JOIN drivers d ON d.id = t.driver_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY t.last_update DESC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $trips = $stmt->fetchAll();

    $result = [];
    foreach ($trips as $t) {
        $stmt2 = $pdo->prepare("
            SELECT rs.*, s.name AS stop_name, s.latitude, s.longitude
            FROM route_stops rs JOIN stops s ON s.id = rs.stop_id
            WHERE rs.route_id = ? AND rs.direction = ?
            ORDER BY rs.stop_order
        ");
        $stmt2->execute([$t['route_id'], $t['direction']]);
        $routeStops = $stmt2->fetchAll();

        $lastOrder = null;
        foreach ($routeStops as $rs) {
            if ((int)$rs['stop_id'] === (int)$t['last_stop_id']) { $lastOrder = (int)$rs['stop_order']; break; }
        }

        $targetStop = null;
        $targetOrder = null;
        if ($stopId) {
            foreach ($routeStops as $rs) {
                if ((int)$rs['stop_id'] === $stopId) { $targetStop = $rs; $targetOrder = (int)$rs['stop_order']; break; }
            }
        }

        $nextStop = null;
        $remainingStops = null;
        if ($lastOrder !== null) {
            foreach ($routeStops as $rs) {
                if ((int)$rs['stop_order'] > $lastOrder) { $nextStop = $rs['stop_name']; break; }
            }
            $remainingStops = count(array_filter($routeStops, fn($rs) => (int)$rs['stop_order'] > $lastOrder));
        }

        $distanceKm = null; $etaMin = null; $hasPassed = null;
        if ($targetStop && $t['current_lat'] !== null) {
            $distanceKm = round(haversine_km((float)$t['current_lat'], (float)$t['current_lng'], (float)$targetStop['latitude'], (float)$targetStop['longitude']), 2);
            $etaMin = eta_minutes($distanceKm, (float)$t['current_speed']);
            $hasPassed = ($lastOrder !== null && $targetOrder !== null) ? ($lastOrder >= $targetOrder) : false;
        }

        // Online means a real GPS ping arrived recently — not assumed or simulated.
        // Threshold is a small multiple of the ~2s phone ping interval to allow
        // for brief network hiccups without flipping to "offline" too eagerly.
        // Computed as TIMESTAMPDIFF() inside the SQL above (not PHP's time()/
        // strtotime() against a MySQL NOW() value) deliberately — comparing
        // PHP's clock to a MySQL timestamp string breaks the instant the two
        // servers' configured timezones disagree, which silently makes every
        // bus look offline (or online) regardless of real GPS activity.
        $secondsSince = $t['seconds_since_update'];
        $isOnline = ($secondsSince !== null && $secondsSince <= 12);

        $lat = $t['current_lat'] !== null ? (float)$t['current_lat'] : null;
        $lng = $t['current_lng'] !== null ? (float)$t['current_lng'] : null;

        // Motion status — a plain classification of the real, already-stored
        // GPS speed. No new sensor data and nothing simulated: it's the same
        // current_speed value gps_update.php wrote from the driver's phone.
        // Honest limit vs. a strict "stopped for 15s" state machine: doing
        // that properly needs a persisted "since when has speed been under
        // 1 km/h" timestamp, which this schema doesn't carry yet. This gives
        // the four states the spec calls for (moving / slow / stopped /
        // offline) from data we actually have; add a `speed_below_1_since`
        // column on `trips` later if the exact 15s dwell time matters.
        $motionStatus = 'offline';
        if ($isOnline) {
            $speed = (float)$t['current_speed'];
            if ($speed > 5) $motionStatus = 'moving';
            elseif ($speed >= 1) $motionStatus = 'slow';
            else $motionStatus = 'stopped';
        }

        // Full stop-by-stop progress + per-stop ETA, computed live from the
        // same real GPS fix and the same haversine helper used everywhere
        // else — see build_route_progress() for the exact honesty rules.
        $routeProgress = build_route_progress($routeStops, $lat, $lng, (float)$t['current_speed'], $isOnline);

        $result[] = [
            'trip_id' => (int)$t['id'],
            'route_id' => (int)$t['route_id'],
            'bus_number' => $t['bus_number'],
            'route_name' => $t['route_name'],
            'direction' => $t['direction'],
            'status' => $t['status'],
            'pause_reason' => $t['pause_reason'] ?? null,
            'driver_name' => $t['driver_name'],
            'active_device' => $t['active_device_label'],
            'is_online' => $isOnline,
            'motion_status' => $motionStatus,
            'latitude' => $lat,
            'longitude' => $lng,
            'speed' => (float)$t['current_speed'],
            'heading' => (float)$t['current_heading'],
            'gps_accuracy_m' => $t['gps_accuracy_m'] !== null ? (float)$t['gps_accuracy_m'] : null,
            'last_update' => $t['last_update'],
            'next_stop' => $nextStop,
            'remaining_stops' => $remainingStops,
            'distance_to_pickup_km' => $distanceKm,
            'eta_minutes' => $etaMin,
            'has_passed_pickup' => $hasPassed,
            'route_progress' => $routeProgress,
            'route_path' => array_map(fn($rs) => ['name' => $rs['stop_name'], 'lat' => (float)$rs['latitude'], 'lng' => (float)$rs['longitude']], $routeStops),
        ];
    }

    return $result;
}

/* =========================================================================
 * Delete-safety guards (audit fix — 2026-08)
 * -------------------------------------------------------------------------
 * buses/routes/drivers/stops all sit under `trips`/`trip_history` with
 * ON DELETE CASCADE. A plain DELETE on any of them used to silently wipe
 * every past trip, GPS breadcrumb, and (for drivers) every SOS alert tied
 * to that row — with no warning. These helpers let each DELETE endpoint
 * check "does real history exist?" first and refuse the hard delete in
 * favour of deactivating the row (buses/drivers already have a `status`
 * column for exactly this; routes/stops get a plain refusal since they
 * have no status column to deactivate into).
 * ========================================================================= */

function bus_has_history(PDO $pdo, int $busId): bool {
    $stmt = $pdo->prepare("SELECT 1 FROM trip_history WHERE bus_id = ? LIMIT 1");
    $stmt->execute([$busId]);
    return (bool)$stmt->fetchColumn();
}

function route_has_history(PDO $pdo, int $routeId): bool {
    $stmt = $pdo->prepare("SELECT 1 FROM trip_history WHERE route_id = ? LIMIT 1");
    $stmt->execute([$routeId]);
    return (bool)$stmt->fetchColumn();
}

function driver_has_history(PDO $pdo, int $driverId): bool {
    $stmt = $pdo->prepare("SELECT 1 FROM trip_history WHERE driver_id = ? LIMIT 1");
    $stmt->execute([$driverId]);
    if ($stmt->fetchColumn()) return true;
    $stmt = $pdo->prepare("SELECT 1 FROM sos_alerts WHERE driver_id = ? LIMIT 1");
    $stmt->execute([$driverId]);
    return (bool)$stmt->fetchColumn();
}

function stop_in_use(PDO $pdo, int $stopId): bool {
    $stmt = $pdo->prepare("SELECT 1 FROM route_stops WHERE stop_id = ? LIMIT 1");
    $stmt->execute([$stopId]);
    return (bool)$stmt->fetchColumn();
}

/* =========================================================================
 * Abandoned-trip closeout (audit fix — 2026-08)
 * -------------------------------------------------------------------------
 * If a driver's phone dies, loses power, or the app is force-closed mid
 * route without pressing "End Trip", the trip row stayed 'running' (or
 * 'paused'/'emergency') forever: it never reached trip_history, so it was
 * invisible to analytics, and it just accumulated in `trips` indefinitely.
 *
 * There's no cron/queue infrastructure in this project (deliberately —
 * see the SSE note in gps_stream.php), so this runs as a lazy sweep: any
 * admin-facing endpoint that's already polled every few seconds
 * (dashboard_stats.php, the admin trip listing in trips.php) calls this
 * first. A trip is considered abandoned when either:
 *   - it's left over from a previous day and never got a final status, or
 *   - today's trip has had no GPS ping for 3+ hours (well beyond any
 *     legitimate pause/emergency/traffic delay).
 * Closed trips are filed into trip_history with final_status='cancelled'
 * so they're visible in driver trip history and admin analytics as what
 * they are — not silently deleted, not left dangling as fake "live" buses.
 * Returns how many trips were closed (0 on a normal, healthy poll).
 * ========================================================================= */
function close_abandoned_trips(PDO $pdo): int {
    $stmt = $pdo->query("
        SELECT * FROM trips
        WHERE status IN ('running','paused','delayed','emergency')
          AND (
                trip_date < CURDATE()
                OR (last_update IS NOT NULL AND TIMESTAMPDIFF(MINUTE, last_update, NOW()) > 180)
                OR (last_update IS NULL AND started_at IS NOT NULL AND TIMESTAMPDIFF(MINUTE, started_at, NOW()) > 180)
              )
    ");
    $stale = $stmt->fetchAll();
    if (!$stale) return 0;

    $closed = 0;
    foreach ($stale as $trip) {
        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE trips SET status='cancelled', ended_at=COALESCE(ended_at, NOW()) WHERE id=?")
                ->execute([$trip['id']]);

            $countStmt = $pdo->prepare("SELECT COUNT(*) c FROM gps_logs WHERE trip_id = ?");
            $countStmt->execute([$trip['id']]);
            $count = (int)$countStmt->fetch()['c'];

            $pdo->prepare("
                INSERT INTO trip_history (trip_id, bus_id, driver_id, route_id, direction, trip_date, started_at, ended_at, total_gps_points, final_status)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?, 'cancelled')
            ")->execute([$trip['id'], $trip['bus_id'], $trip['driver_id'], $trip['route_id'], $trip['direction'], $trip['trip_date'], $trip['started_at'], $count]);

            $pdo->commit();
            $closed++;
            audit_log('system', 'trip_auto_closed_abandoned', ['trip_id' => $trip['id'], 'trip_date' => $trip['trip_date']]);
        } catch (Exception $e) {
            $pdo->rollBack();
        }
    }
    return $closed;
}
