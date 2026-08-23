<?php
// admin/manage_devices.php - View all registered devices
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    redirect('../index.php');
}

$db = getDB();

// Get all devices with student info
$devices = $db->query("
    SELECT sd.*, s.full_name, s.email, s.student_id
    FROM student_devices sd
    LEFT JOIN students s ON sd.student_id = s.student_id
    ORDER BY sd.last_used DESC
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Devices - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-danger">
        <div class="container">
            <a class="navbar-brand" href="#"><?php echo APP_NAME; ?> - Admin</a>
            <div class="navbar-nav ms-auto">
                <a href="dashboard.php" class="btn btn-light btn-sm">Back</a>
            </div>
        </div>
    </nav>
    
    <div class="container mt-4">
        <div class="card">
            <div class="card-header bg-danger text-white">
                <h5 class="mb-0"><i class="fas fa-laptop"></i> Registered Devices</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Device ID</th>
                                <th>Device Type</th>
                                <th>IP Address</th>
                                <th>Cookie</th>
                                <th>Last Used</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($devices && $devices->num_rows > 0): ?>
                                <?php while ($device = $devices->fetch_assoc()): ?>
                                    <tr>
                                        <td>
                                            <?php if ($device['full_name']): ?>
                                                <strong><?php echo htmlspecialchars($device['full_name']); ?></strong>
                                                <br><small><?php echo htmlspecialchars($device['email']); ?></small>
                                            <?php else: ?>
                                                <span class="text-danger">⚠️ Deleted Student</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><code><?php echo substr($device['device_identifier'], 0, 20); ?>...</code></td>
                                        <td>
                                            <span class="badge bg-info">
                                                <?php echo htmlspecialchars($device['device_type'] ?? 'Unknown'); ?>
                                            </span>
                                        </td>
                                        <td><code><?php echo htmlspecialchars($device['ip_address'] ?? 'N/A'); ?></code></td>
                                        <td>
                                            <?php if ($device['cookie_exists']): ?>
                                                <span class="badge bg-success">✅ Yes</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger">❌ No</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($device['last_used']): ?>
                                                <?php echo date('d/m/Y h:i A', strtotime($device['last_used'])); ?>
                                            <?php else: ?>
                                                Never
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($device['student_id']): ?>
                                                <a href="reset_device.php?student_id=<?php echo $device['student_id']; ?>" 
                                                   class="btn btn-sm btn-warning"
                                                   onclick="return confirm('Reset device for this student?')">
                                                    <i class="fas fa-sync"></i> Reset
                                                </a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7" class="text-center">No devices registered</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</body>
</html>