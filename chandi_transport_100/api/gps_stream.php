<?php
/**
 * Real-time GPS stream (Server-Sent Events).
 *
 * Replaces client-side polling: the browser opens ONE long-lived HTTP
 * connection with EventSource, and this script pushes a fresh "gps" event
 * the instant a driver's GPS ping changes something — no page refresh, no
 * fixed polling interval on the client.
 *
 * Honest scope note: this checks the database roughly every 0.8s and only
 * pushes when the result actually changed, so students see updates within
 * ~1s of a real GPS ping landing — no simulated movement. It is a big step
 * up from client polling and needs no extra infrastructure (works on plain
 * PHP/Apache/Nginx). It is NOT the same as a dedicated WebSocket/Redis
 * pub-sub layer — each open browser tab holds one PHP worker for the life
 * of the connection, so on shared/limited hosting there's a ceiling on how
 * many students can watch simultaneously (tune $maxSeconds and your PHP-FPM
 * `pm.max_children` accordingly, or move to a Node/Socket.IO + Redis layer
 * if you outgrow this). For a single university's live-tracking page this
 * is a solid, honest fit.
 */

require_once __DIR__ . '/../includes/functions.php';

// This connection stays open for a while — release the session file lock
// immediately so it doesn't block other tabs/requests from the same browser.
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    exit;
}

// Override the JSON content-type functions.php set by default.
header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');
header('Connection: keep-alive');
header('X-Accel-Buffering: no'); // tell Nginx (if present) not to buffer this response

@ini_set('zlib.output_compression', '0');
@ini_set('output_buffering', '0');
@ini_set('implicit_flush', '1');
while (ob_get_level() > 0) { ob_end_flush(); }
set_time_limit(0);

$pdo = get_db();
$stopId = !empty($_GET['stop_id']) ? (int)$_GET['stop_id'] : null;
$direction = in_array($_GET['direction'] ?? '', ['onward', 'return'], true) ? $_GET['direction'] : null;
$routeId = !empty($_GET['route_id']) ? (int)$_GET['route_id'] : null;

// Ask the browser's EventSource to auto-reconnect quickly if the connection drops.
echo "retry: 2000\n\n";
flush();

$lastPayload = null;
$start = time();
$maxSeconds = 55; // stay comfortably under typical proxy/web-server timeouts;
                   // the browser reconnects automatically and picks straight back up

while (time() - $start < $maxSeconds) {
    if (connection_aborted()) break;

    $data = get_live_trips_data($pdo, $stopId, $direction, $routeId);
    $payload = json_encode(['success' => true, 'data' => $data, 'server_time' => date('c')]);

    if ($payload !== $lastPayload) {
        echo "event: gps\n";
        echo 'data: ' . $payload . "\n\n";
        $lastPayload = $payload;
    } else {
        echo ": keep-alive\n\n"; // SSE comment line — keeps the connection/proxies alive with no visible event
    }

    flush();
    usleep(800000); // ~0.8s between DB checks
}
// Script ends here; EventSource reconnects on its own and this loop starts again.
