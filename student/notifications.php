<?php
// student/notifications.php - Notification Center for students
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'student') {
    redirect('../index.php');
}

$student_id = $_SESSION['student_id'];
$db = getDB();

if (isset($_GET['mark_read']) && is_numeric($_GET['mark_read'])) {
    $stmt = $db->prepare("UPDATE notifications SET is_read = 1 WHERE notification_id = ? AND user_type = 'student' AND user_id = ?");
    $stmt->bind_param("ii", $_GET['mark_read'], $student_id);
    $stmt->execute();
    redirect('notifications.php');
}
if (isset($_GET['mark_all_read'])) {
    $stmt = $db->prepare("UPDATE notifications SET is_read = 1 WHERE user_type = 'student' AND user_id = ?");
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    redirect('notifications.php');
}

$stmt = $db->prepare("SELECT * FROM notifications WHERE user_type = 'student' AND user_id = ? ORDER BY created_at DESC LIMIT 100");
$stmt->bind_param("i", $student_id);
$stmt->execute();
$notifications = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        .notif-item { border-left: 4px solid #E2E5EE; padding: 12px 16px; border-radius: 8px; background: #fff; margin-bottom: 10px; }
        .notif-item.unread { border-left-color: #1E3A6D; background: #EEF1F8; }
    </style>
</head>
<body style="background:#F4F6FA;">
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:#1E3A6D;">
        <div class="container">
            <a class="navbar-brand" href="dashboard.php"><i class="fas fa-bell"></i> Notifications</a>
            <div class="ms-auto d-flex gap-2">
                <a href="?mark_all_read=1" class="btn btn-outline-light btn-sm">Mark all as read</a>
                <a href="dashboard.php" class="btn btn-outline-light btn-sm"><i class="fas fa-arrow-left"></i> Back</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4 mb-5" style="max-width:760px;">
        <?php if ($notifications->num_rows > 0): while ($n = $notifications->fetch_assoc()): ?>
            <div class="notif-item <?php echo $n['is_read'] ? '' : 'unread'; ?>">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="fw-semibold"><?php echo htmlspecialchars($n['title']); ?></div>
                        <div class="text-muted small"><?php echo htmlspecialchars($n['message']); ?></div>
                        <div class="text-muted" style="font-size:.72rem;"><?php echo date('d M Y, h:i A', strtotime($n['created_at'])); ?></div>
                    </div>
                    <?php if (!$n['is_read']): ?>
                        <a href="?mark_read=<?php echo $n['notification_id']; ?>" class="btn btn-sm btn-outline-secondary">Mark read</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endwhile; else: ?>
            <div class="text-center text-muted py-5">No notifications yet.</div>
        <?php endif; ?>
    </div>
<?php include '../includes/floating_chatbot.php'; ?>
</body>
</html>
