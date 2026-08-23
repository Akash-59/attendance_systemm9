<?php
// admin/backup_csv.php - Backup Database to CSV (works even without XAMPP later)
//
// WHY CSV: if XAMPP/MySQL ever gets reinstalled, corrupted, or its data
// folder gets wiped, your database is gone unless you have a copy saved
// somewhere OUTSIDE of MySQL. This page exports every important table to
// plain .csv files on disk (Database/backup_csv/<timestamp>/*.csv). CSV
// files aren't touched by a MySQL reset, so they survive even a full
// XAMPP reinstall - restore.php can load them back in once MySQL is
// working again.
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    redirect('../index.php');
}

$db = getDB();

// Tables to back up. Add more here if you add more tables to the system.
$tables_to_backup = [
    'departments', 'faculties', 'batches', 'semesters', 'sections', 'subjects',
    'students', 'teachers', 'viewer_accounts',
    'attendance_sessions', 'attendance', 'student_devices', 'notifications',
    'programs', 'leave_requests', 'attendance_correction_requests',
];

$backup_root = '../Database/backup_csv/';
$message = '';
$message_type = '';
$stamp = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['run_backup'])) {
    $stamp = date('Y-m-d_H-i-s');
    $folder = $backup_root . $stamp . '/';

    if (!file_exists($folder)) {
        mkdir($folder, 0777, true);
    }

    $exported = [];
    $failed = [];

    foreach ($tables_to_backup as $table) {
        $result = @$db->query("SELECT * FROM `$table`");
        if (!$result) {
            $failed[] = $table;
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
        // Still write the header even if the table was empty
        if ($first) {
            $cols_result = $db->query("SHOW COLUMNS FROM `$table`");
            $cols = [];
            while ($c = $cols_result->fetch_assoc()) { $cols[] = $c['Field']; }
            fputcsv($fp, $cols);
        }
        fclose($fp);
        $exported[] = $table;
    }

    // Keep only the most recent 10 backups so disk doesn't fill up forever
    $all_backups = array_filter(glob($backup_root . '*'), 'is_dir');
    rsort($all_backups);
    foreach (array_slice($all_backups, 10) as $old) {
        array_map('unlink', glob($old . '/*.csv'));
        @rmdir($old);
    }

    $message = 'Backup complete: ' . count($exported) . ' table(s) exported to backup_csv/' . $stamp . '/';
    if (!empty($failed)) {
        $message .= ' (failed: ' . implode(', ', $failed) . ')';
    }
    $message_type = empty($failed) ? 'success' : 'warning';
}

// List existing backups
$existing_backups = [];
if (file_exists($backup_root)) {
    $dirs = array_filter(glob($backup_root . '*'), 'is_dir');
    rsort($dirs);
    foreach ($dirs as $dir) {
        $files = glob($dir . '/*.csv');
        $existing_backups[] = [
            'name' => basename($dir),
            'files' => count($files),
            'size' => array_sum(array_map('filesize', $files)),
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Backup Database - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:#123C6D;">
        <div class="container">
            <a class="navbar-brand" href="#"><?php echo APP_NAME; ?></a>
            <div class="navbar-nav ms-auto">
                <a href="dashboard.php" class="btn btn-light btn-sm me-2">Back to Dashboard</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4 mb-5">
        <h3 class="mb-2"><i class="fas fa-database"></i> Backup Database to CSV</h3>
        <p class="text-muted">
            Exports every table (students, teachers, attendance, sessions, subjects, etc.) into plain CSV files
            saved at <code>Database/backup_csv/</code>, then lets you download that backup as a single .zip
            straight to your computer. These files are not stored inside MySQL, so they survive even if XAMPP
            is reinstalled or the MySQL data folder is lost. Only the last 10 backups are kept on the server.
        </p>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>

        <?php if (!empty($stamp) && $message_type !== 'danger'): ?>
            <div class="alert alert-success d-flex justify-content-between align-items-center flex-wrap" style="gap:.5rem;">
                <span><i class="fas fa-check-circle"></i> Backup ready.</span>
                <a href="download_backup.php?stamp=<?php echo urlencode($stamp); ?>" class="btn btn-sm btn-dark">
                    <i class="fas fa-file-archive"></i> Download This Backup (.zip)
                </a>
            </div>
        <?php endif; ?>

        <form method="POST" class="mb-4">
            <button type="submit" name="run_backup" class="btn btn-primary">
                <i class="fas fa-download"></i> Backup Now
            </button>
        </form>

        <div class="alert alert-info">
            <i class="fas fa-info-circle"></i>
            <strong>Want this fully automatic (not just when you click the button)?</strong>
            Browser-based auto-backups only run while this dashboard tab is open. For a real
            "always on" backup, ask your server admin to schedule this file to run on its own:
            <ul class="mb-0 mt-2">
                <li><strong>Windows (XAMPP):</strong> Task Scheduler &rarr; run
                    <code>C:\xampp\php\php.exe C:\xampp\htdocs\attendance_systemm\admin\backup_csv_cli.php</code>
                    every few minutes.</li>
                <li><strong>Linux:</strong> a cron entry running the same PHP file with the CLI.</li>
            </ul>
        </div>

        <div class="card">
            <div class="card-header bg-dark text-white">
                <i class="fas fa-history"></i> Existing Backups
            </div>
            <div class="card-body">
                <?php if (empty($existing_backups)): ?>
                    <p class="text-muted mb-0">No backups yet - click "Backup Now" above.</p>
                <?php else: ?>
                    <table class="table table-sm">
                        <thead><tr><th>Backup</th><th>Files</th><th>Size</th><th>Action</th></tr></thead>
                        <tbody>
                            <?php foreach ($existing_backups as $b): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($b['name']); ?></td>
                                    <td><?php echo $b['files']; ?></td>
                                    <td><?php echo round($b['size'] / 1024, 1); ?> KB</td>
                                    <td>
                                        <a href="download_backup.php?stamp=<?php echo urlencode($b['name']); ?>" class="btn btn-sm btn-outline-dark">
                                            <i class="fas fa-download"></i> Download
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
