<?php
// admin/db_health_check.php - tiny endpoint the dashboard polls every 5 seconds
// to detect if MySQL / XAMPP has gone down. Deliberately does not use the
// normal config.php die()-on-failure connection, so it can report the
// problem as JSON instead of crashing the page.
header('Content-Type: application/json');

$host = 'localhost';
$user = 'root';
$pass = '';
$name = 'attendance_system';

// Reuse the same credentials as config.php if it's readable
$config_path = '../config.php';
if (file_exists($config_path)) {
    $config_contents = file_get_contents($config_path);
    if (preg_match("/define\('DB_HOST',\s*'([^']*)'\)/", $config_contents, $m)) $host = $m[1];
    if (preg_match("/define\('DB_USER',\s*'([^']*)'\)/", $config_contents, $m)) $user = $m[1];
    if (preg_match("/define\('DB_PASS',\s*'([^']*)'\)/", $config_contents, $m)) $pass = $m[1];
    if (preg_match("/define\('DB_NAME',\s*'([^']*)'\)/", $config_contents, $m)) $name = $m[1];
}

mysqli_report(MYSQLI_REPORT_OFF);
$link = @mysqli_connect($host, $user, $pass, $name);

if (!$link) {
    echo json_encode([
        'status' => 'down',
        'message' => 'Cannot reach the database (' . mysqli_connect_error() . '). Check that XAMPP / MySQL is running.',
        'checked_at' => date('H:i:s'),
    ]);
    exit;
}

mysqli_close($link);
echo json_encode([
    'status' => 'up',
    'message' => 'Database connection OK',
    'checked_at' => date('H:i:s'),
]);
