<?php
// admin/download_backup.php - Zip a backup folder on the fly and send it to the browser as a download
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    redirect('../index.php');
}

$stamp = $_GET['stamp'] ?? '';

// Only allow safe folder names (matches the Y-m-d_H-i-s format backup_csv.php creates)
if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}_[0-9]{2}-[0-9]{2}-[0-9]{2}$/', $stamp)) {
    http_response_code(400);
    echo 'Invalid backup name.';
    exit;
}

$backup_root = realpath('../Database/backup_csv/');
$folder = $backup_root . DIRECTORY_SEPARATOR . $stamp;

if (!$backup_root || !is_dir($folder)) {
    http_response_code(404);
    echo 'Backup not found.';
    exit;
}

if (!class_exists('ZipArchive')) {
    http_response_code(500);
    echo 'The PHP zip extension is not enabled on this server, so backups cannot be downloaded as a single .zip. '
       . 'You can still open the individual CSV files directly from Database/backup_csv/' . htmlspecialchars($stamp) . '/ on the server.';
    exit;
}

$zip_path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'attendance_backup_' . $stamp . '.zip';

$zip = new ZipArchive();
if ($zip->open($zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    http_response_code(500);
    echo 'Could not create the zip file for download.';
    exit;
}

foreach (glob($folder . DIRECTORY_SEPARATOR . '*.csv') as $csv_file) {
    $zip->addFile($csv_file, basename($csv_file));
}
$zip->close();

$download_name = 'attendance_backup_' . $stamp . '.zip';

header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $download_name . '"');
header('Content-Length: ' . filesize($zip_path));
readfile($zip_path);

// Clean up the temp zip after sending it
@unlink($zip_path);
exit;
?>
