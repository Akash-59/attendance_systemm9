<?php
// admin/restore_csv.php - Restore tables from a CSV backup (use this after
// reinstalling XAMPP / recreating an empty database, once MySQL is back up)
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    redirect('../index.php');
}

$db = getDB();
$backup_root = '../Database/backup_csv/';
$message = '';
$message_type = '';

// List available backups
$backups = [];
if (file_exists($backup_root)) {
    $dirs = array_filter(glob($backup_root . '*'), 'is_dir');
    rsort($dirs);
    foreach ($dirs as $dir) {
        $backups[] = basename($dir);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['restore_backup'])) {
    $backup_name = basename($_POST['backup_name'] ?? ''); // basename() blocks path traversal
    $folder = $backup_root . $backup_name . '/';

    if (!in_array($backup_name, $backups) || !file_exists($folder)) {
        $message = 'That backup was not found.';
        $message_type = 'danger';
    } else {
        $csv_files = glob($folder . '*.csv');
        $restored = [];
        $failed = [];

        foreach ($csv_files as $csv_file) {
            $table = basename($csv_file, '.csv');
            $fp = fopen($csv_file, 'r');
            $header = fgetcsv($fp);

            if (!$header) {
                fclose($fp);
                continue;
            }

            // Wipe existing rows, then load the CSV back in (this table only)
            @$db->query("DELETE FROM `$table`");

            $placeholders = implode(',', array_fill(0, count($header), '?'));
            $columns = '`' . implode('`,`', $header) . '`';
            $stmt = $db->prepare("INSERT INTO `$table` ($columns) VALUES ($placeholders)");

            if (!$stmt) {
                $failed[] = $table;
                fclose($fp);
                continue;
            }

            $types = str_repeat('s', count($header));
            $row_count = 0;
            while (($row = fgetcsv($fp)) !== false) {
                if (count($row) !== count($header)) continue;
                $stmt->bind_param($types, ...$row);
                if ($stmt->execute()) $row_count++;
            }
            fclose($fp);
            $restored[] = "$table ($row_count rows)";
        }

        $message = 'Restored: ' . implode(', ', $restored);
        if (!empty($failed)) {
            $message .= ' | Failed: ' . implode(', ', $failed);
        }
        $message_type = empty($failed) ? 'success' : 'warning';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Restore Database - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:#123C6D;">
        <div class="container">
            <a class="navbar-brand" href="#"><?php echo APP_NAME; ?></a>
            <div class="navbar-nav ms-auto">
                <a href="dashboard.php" class="btn btn-light btn-sm me-2">Back to Dashboard</a>
                <a href="backup_csv.php" class="btn btn-outline-light btn-sm">Backups</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4 mb-5">
        <h3 class="mb-2"><i class="fas fa-undo"></i> Restore Database from CSV Backup</h3>
        <p class="text-muted">
            Use this after reinstalling XAMPP or recreating an empty database. Restoring a backup
            <strong>replaces all current data</strong> in each table found in that backup with the CSV contents.
        </p>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>

        <?php if (empty($backups)): ?>
            <div class="alert alert-warning">No backups found yet. Go to Backups and click "Backup Now" first.</div>
        <?php else: ?>
            <form method="POST" onsubmit="return confirm('This will REPLACE current data with the selected backup. Continue?');">
                <div class="mb-3">
                    <label class="form-label">Choose a backup to restore</label>
                    <select name="backup_name" class="form-select" required>
                        <?php foreach ($backups as $b): ?>
                            <option value="<?php echo htmlspecialchars($b); ?>"><?php echo htmlspecialchars($b); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" name="restore_backup" class="btn btn-danger text-white">
                    <i class="fas fa-undo"></i> Restore This Backup
                </button>
            </form>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
