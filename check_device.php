<?php
// check_device.php - Check device status
require_once 'config.php';

$db = getDB();

echo "<h1>🔍 Device Status Check</h1>";

// Get all devices with student info
$devices = $db->query("SELECT sd.*, s.full_name, s.email, s.student_id 
                       FROM student_devices sd 
                       LEFT JOIN students s ON sd.student_id = s.student_id 
                       ORDER BY sd.device_id DESC");

echo "<h2>📱 All Device Records:</h2>";
if ($devices && $devices->num_rows > 0) {
    echo "<table border='1' cellpadding='8'>";
    echo "<tr style='background:#333; color:white;'>";
    echo "<th>Device ID</th><th>Student ID</th><th>Student Name</th><th>Email</th><th>Device ID (hash)</th><th>Status</th></tr>";
    while ($row = $devices->fetch_assoc()) {
        $status = $row['is_active'] ? '✅ Active' : '❌ Inactive';
        $student_name = $row['full_name'] ?? '⚠️ DELETED STUDENT';
        echo "<tr>";
        echo "<td>" . $row['device_id'] . "</td>";
        echo "<td>" . ($row['student_id'] ?? 'N/A') . "</td>";
        echo "<td><strong>" . $student_name . "</strong></td>";
        echo "<td>" . ($row['email'] ?? 'N/A') . "</td>";
        echo "<td><code>" . substr($row['device_identifier'], 0, 20) . "...</code></td>";
        echo "<td>" . $status . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    echo "<p><strong>Total:</strong> " . $devices->num_rows . " device(s) registered</p>";
} else {
    echo "<p style='color:green;'>✅ No device records found. System is clean!</p>";
}

// Get students without devices
echo "<h2>👨‍🎓 Students Without Devices:</h2>";
$students = $db->query("SELECT s.* FROM students s 
                        LEFT JOIN student_devices sd ON s.student_id = sd.student_id 
                        WHERE sd.device_id IS NULL");
if ($students && $students->num_rows > 0) {
    echo "<ul>";
    while ($row = $students->fetch_assoc()) {
        echo "<li>" . $row['full_name'] . " (" . $row['email'] . ") - ID: " . $row['student_id'] . "</li>";
    }
    echo "</ul>";
} else {
    echo "<p style='color:green;'>✅ All students have devices registered!</p>";
}

// Clean up orphaned devices
echo "<h2>🧹 Clean Up Orphaned Devices:</h2>";
$orphans = $db->query("SELECT sd.* FROM student_devices sd 
                       LEFT JOIN students s ON sd.student_id = s.student_id 
                       WHERE s.student_id IS NULL");
if ($orphans && $orphans->num_rows > 0) {
    echo "<p style='color:orange;'>⚠️ Found " . $orphans->num_rows . " orphaned device(s) (student deleted but device remains)</p>";
    echo "<form method='POST'>";
    echo "<button type='submit' name='clean_orphans' class='btn btn-danger' onclick='return confirm(\"Delete orphaned devices?\")'>";
    echo "🗑️ Delete Orphaned Devices</button>";
    echo "</form>";
    
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['clean_orphans'])) {
        $db->query("DELETE sd FROM student_devices sd 
                    LEFT JOIN students s ON sd.student_id = s.student_id 
                    WHERE s.student_id IS NULL");
        echo "<p style='color:green;'>✅ Orphaned devices deleted!</p>";
    }
} else {
    echo "<p style='color:green;'>✅ No orphaned devices found!</p>";
}

echo "<br><br>";
echo "<a href='admin/reset_device.php' class='btn btn-warning'>🔧 Manage Devices</a> ";
echo "<a href='student/register.php' class='btn btn-primary'>📝 Register New Student</a> ";
echo "<a href='index.php' class='btn btn-secondary'>🏠 Home</a>";
?>