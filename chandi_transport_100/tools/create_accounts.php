<?php
/**
 * seed.sql now ships with working password hashes already, so you do
 * NOT need to run this script for the demo accounts below to log in.
 *
 * Use this script only if you want to RESET the demo accounts back to
 * their default passwords later. Run via browser
 * (http://localhost/chandi_transport/tools/create_accounts.php)
 * or CLI (php tools/create_accounts.php).
 *
 * DELETE OR PASSWORD-PROTECT THIS FILE before deploying to production.
 */
require_once __DIR__ . '/../config/db.php';
$pdo = get_db();

$accounts = [
    ['table' => 'admins',  'username' => 'admin',   'password' => 'Admin@123'],
    ['table' => 'drivers', 'username' => 'driver1', 'password' => 'Driver@123'],
    ['table' => 'drivers', 'username' => 'driver2', 'password' => 'Driver@123'],
    ['table' => 'drivers', 'username' => 'driver3', 'password' => 'Driver@123'],
];

$isCli = php_sapi_name() === 'cli';
$out = [];

foreach ($accounts as $acc) {
    $hash = password_hash($acc['password'], PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("UPDATE {$acc['table']} SET password_hash = ? WHERE username = ?");
    $stmt->execute([$hash, $acc['username']]);
    $out[] = "{$acc['table']}: {$acc['username']} / {$acc['password']} — updated ({$stmt->rowCount()} row)";
}

if ($isCli) {
    echo "Demo account passwords set:\n" . implode("\n", $out) . "\n";
    echo "\nIMPORTANT: change these passwords and delete this file before production use.\n";
} else {
    header('Content-Type: text/plain');
    echo "Demo account passwords set:\n" . implode("\n", $out) . "\n";
    echo "\nIMPORTANT: change these passwords and delete this file before production use.\n";
}
