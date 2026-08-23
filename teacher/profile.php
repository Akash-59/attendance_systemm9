<?php
// teacher/profile.php - Teacher Profile
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'teacher') {
    redirect('../index.php');
}

$teacher_id = $_SESSION['teacher_id'];
$db = getDB();

$query = "SELECT t.*, d.department_name
          FROM teachers t
          LEFT JOIN departments d ON t.department_id = d.department_id
          WHERE t.teacher_id = ?";
$stmt = $db->prepare($query);
$stmt->bind_param("i", $teacher_id);
$stmt->execute();
$teacher = $stmt->get_result()->fetch_assoc();

$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $phone = sanitize($_POST['phone'] ?? '');

    if (!empty($_FILES['profile_pic']['name'] ?? '')) {
        $upload = uploadProfilePhoto($_FILES['profile_pic'], 'teachers', $teacher_id);
        if ($upload['success']) {
            $pic_stmt = $db->prepare("UPDATE teachers SET profile_pic = ? WHERE teacher_id = ?");
            $pic_stmt->bind_param("si", $upload['path'], $teacher_id);
            $pic_stmt->execute();
        } else {
            $message = $upload['message'];
            $message_type = 'danger';
        }
    }

    $update_stmt = $db->prepare("UPDATE teachers SET phone = ? WHERE teacher_id = ?");
    $update_stmt->bind_param("si", $phone, $teacher_id);

    if ($update_stmt->execute()) {
        if (!$message) {
            $message = 'Profile updated successfully!';
            $message_type = 'success';
        }
        $stmt->execute();
        $teacher = $stmt->get_result()->fetch_assoc();
    } elseif (!$message) {
        $message = 'Failed to update profile.';
        $message_type = 'danger';
    }
}

// Change password - matches the plain-text scheme already used by teacher login
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    $pass_stmt = $db->prepare("SELECT password FROM teachers WHERE teacher_id = ?");
    $pass_stmt->bind_param("i", $teacher_id);
    $pass_stmt->execute();
    $user_data = $pass_stmt->get_result()->fetch_assoc();

    if ($current_password !== $user_data['password']) {
        $message = 'Current password is incorrect.';
        $message_type = 'danger';
    } elseif ($new_password !== $confirm_password) {
        $message = 'New passwords do not match.';
        $message_type = 'danger';
    } elseif (strlen($new_password) < 6) {
        $message = 'New password must be at least 6 characters.';
        $message_type = 'danger';
    } else {
        $update_stmt = $db->prepare("UPDATE teachers SET password = ? WHERE teacher_id = ?");
        $update_stmt->bind_param("si", $new_password, $teacher_id);
        if ($update_stmt->execute()) {
            $message = 'Password changed successfully!';
            $message_type = 'success';
        } else {
            $message = 'Failed to change password.';
            $message_type = 'danger';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body style="background:#F4F6FA;">
    <nav class="navbar navbar-expand-lg navbar-dark" style="background:#1E3A6D;">
        <div class="container">
            <a class="navbar-brand" href="dashboard.php"><i class="fas fa-chalkboard-teacher"></i> <?php echo APP_NAME; ?> &mdash; My Profile</a>
            <div class="navbar-nav ms-auto">
                <a href="dashboard.php" class="btn btn-outline-light btn-sm">
                    <i class="fas fa-arrow-left"></i> Back to Dashboard
                </a>
            </div>
        </div>
    </nav>

    <div class="container mt-4 mb-5">
        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                <?php echo htmlspecialchars($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="row g-4">
            <div class="col-md-4">
                <div class="card">
                    <div class="card-header text-white" style="background:#1E3A6D;">
                        <h5 class="mb-0"><i class="fas fa-user"></i> Profile</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" enctype="multipart/form-data">
                            <div class="mb-3 text-center">
                                <img src="<?php echo !empty($teacher['profile_pic']) ? '../' . htmlspecialchars($teacher['profile_pic']) : 'https://ui-avatars.com/api/?name=' . urlencode($teacher['full_name']) . '&background=1E3A6D&color=fff'; ?>"
                                     alt="Profile photo" class="rounded-circle" style="width:96px;height:96px;object-fit:cover;border:3px solid #E2E5EE;">
                            </div>
                            <div class="mb-3">
                                <label for="profile_pic" class="form-label">Profile Photo</label>
                                <input type="file" class="form-control" id="profile_pic" name="profile_pic" accept="image/jpeg,image/png,image/webp">
                                <div class="form-text">JPG, PNG or WEBP, up to 2MB.</div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Full Name</label>
                                <input type="text" class="form-control" value="<?php echo htmlspecialchars($teacher['full_name']); ?>" disabled>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Email</label>
                                <input type="email" class="form-control" value="<?php echo htmlspecialchars($teacher['email']); ?>" disabled>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Department</label>
                                <input type="text" class="form-control" value="<?php echo htmlspecialchars($teacher['department_name'] ?? 'N/A'); ?>" disabled>
                            </div>
                            <div class="mb-3">
                                <label for="phone" class="form-label">Phone Number</label>
                                <input type="tel" class="form-control" id="phone" name="phone" value="<?php echo htmlspecialchars($teacher['phone'] ?? ''); ?>">
                            </div>
                            <button type="submit" name="update_profile" class="btn text-white w-100" style="background:#1E3A6D;">Update Profile</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-md-8">
                <div class="card">
                    <div class="card-header text-white" style="background:#1E3A6D;">
                        <h5 class="mb-0"><i class="fas fa-lock"></i> Change Password</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <div class="mb-3">
                                <label for="current_password" class="form-label">Current Password</label>
                                <input type="password" class="form-control" id="current_password" name="current_password" required>
                            </div>
                            <div class="mb-3">
                                <label for="new_password" class="form-label">New Password</label>
                                <input type="password" class="form-control" id="new_password" name="new_password" required>
                            </div>
                            <div class="mb-3">
                                <label for="confirm_password" class="form-label">Confirm New Password</label>
                                <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                            </div>
                            <button type="submit" name="change_password" class="btn btn-warning">Change Password</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<?php include '../includes/floating_chatbot.php'; ?>
</body>
</html>
