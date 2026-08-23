<?php
require_once __DIR__ . '/../includes/functions.php';
require_admin();
$pdo = get_db();

// Lazy sweep: close out any trip nobody ever pressed "End Trip" on (dead
// phone, force-closed app, etc.) before counting today's stats, so a
// months-old stuck 'running' trip never distorts the fleet counts below.
// See close_abandoned_trips() in includes/functions.php for the exact rule.
close_abandoned_trips($pdo);

$totalBuses = (int)$pdo->query("SELECT COUNT(*) c FROM buses")->fetch()['c'];
$activeBuses = (int)$pdo->query("SELECT COUNT(*) c FROM buses WHERE status='active'")->fetch()['c'];
$maintenanceBuses = (int)$pdo->query("SELECT COUNT(*) c FROM buses WHERE status='maintenance'")->fetch()['c'];

$running = (int)$pdo->query("SELECT COUNT(*) c FROM trips WHERE trip_date=CURDATE() AND status='running'")->fetch()['c'];
$paused = (int)$pdo->query("SELECT COUNT(*) c FROM trips WHERE trip_date=CURDATE() AND status='paused'")->fetch()['c'];
$delayed = (int)$pdo->query("SELECT COUNT(*) c FROM trips WHERE trip_date=CURDATE() AND status='delayed'")->fetch()['c'];
$completed = (int)$pdo->query("SELECT COUNT(*) c FROM trips WHERE trip_date=CURDATE() AND status='completed'")->fetch()['c'];
$emergency = (int)$pdo->query("SELECT COUNT(*) c FROM trips WHERE trip_date=CURDATE() AND status='emergency'")->fetch()['c'];

// A bus counts as "offline" today if it has an active schedule for today but no trip row / no GPS update in the last 3 minutes while supposed to be running
$offline = (int)$pdo->query("
    SELECT COUNT(*) c FROM trips
    WHERE trip_date = CURDATE() AND status = 'running'
      AND (last_update IS NULL OR last_update < DATE_SUB(NOW(), INTERVAL 3 MINUTE))
")->fetch()['c'];

$openSos = (int)$pdo->query("SELECT COUNT(*) c FROM sos_alerts WHERE status='open'")->fetch()['c'];

$scheduledToday = (int)$pdo->query("
    SELECT COUNT(*) c FROM schedules WHERE status='active' AND FIND_IN_SET(DATE_FORMAT(CURDATE(),'%a'), days_active)
")->fetch()['c'];

json_out([
    'success' => true,
    'data' => [
        'total_buses' => $totalBuses,
        'active_buses' => $activeBuses,
        'maintenance_buses' => $maintenanceBuses,
        'running_trips' => $running,
        'paused_trips' => $paused,
        'delayed_trips' => $delayed,
        'completed_trips_today' => $completed,
        'emergency_trips' => $emergency,
        'offline_trips' => $offline,
        'open_sos_alerts' => $openSos,
        'scheduled_trips_today' => $scheduledToday,
    ],
]);
