<?php
// admin/backup_csv_cli.php - same backup as backup_csv.php but meant to be
// run from Task Scheduler / cron via: php backup_csv_cli.php
// (no login required, since a scheduled task has no browser session)
require_once __DIR__ . '/../config.php';

$db = getDB();

$tables_to_backup = [
    'departments', 'faculties', 'batches', 'semesters', 'sections', 'subjects',
    'students', 'teachers', 'viewer_accounts',
    'attendance_sessions', 'attendance', 'student_devices', 'notifications',
    'programs', 'leave_requests', 'attendance_correction_requests',
];

$backup_root = __DIR__ . '/../Database/backup_csv/';
$stamp = date('Y-m-d_H-i-s');
$folder = $backup_root . $stamp . '/';

if (!file_exists($folder)) {
    mkdir($folder, 0777, true);
}

foreach ($tables_to_backup as $table) {
    $result = @$db->query("SELECT * FROM `$table`");
    if (!$result) {
        continue;
    }

    $fp = fopen($folder . $table . '.csv', 'w');
    $first = true;
    while ($row = $result->fetch_assoc()) {
        if ($first) {
            fputcsv($fp, array_keys($row));
            $first = false;
        }
        fputcsv($fp, $row);
    }
    fclose($fp);
}

// Keep only the last 10 backups
$all_backups = array_filter(glob($backup_root . '*'), 'is_dir');
rsort($all_backups);
foreach (array_slice($all_backups, 10) as $old) {
    array_map('unlink', glob($old . '/*.csv'));
    @rmdir($old);
}

echo "Backup complete: $stamp\n";
