<?php
// teacher/create_attendance.php - Create Attendance Session
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'teacher') {
    redirect('../index.php');
}

$teacher_id = $_SESSION['teacher_id'];
$db = getDB();

// Get teacher's department
$teacher_query = "SELECT department_id FROM teachers WHERE teacher_id = ?";
$teacher_stmt = $db->prepare($teacher_query);
$teacher_stmt->bind_param("i", $teacher_id);
$teacher_stmt->execute();
$teacher_data = $teacher_stmt->get_result()->fetch_assoc();
$department_id = $teacher_data['department_id'];

$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $subject_id = intval($_POST['subject_id'] ?? 0);
    $semester_id = intval($_POST['semester_id'] ?? 0);
    $batch_id = intval($_POST['batch_id'] ?? 0);
    $shift = ($_POST['shift'] ?? 'Morning') === 'Evening' ? 'Evening' : 'Morning';
    $section_id = intval($_POST['section_id'] ?? 0);
    $session_date = $_POST['session_date'] ?? date('Y-m-d');
    $start_time = $_POST['start_time'] ?? date('H:i');
    $duration_minutes = intval($_POST['duration_minutes'] ?? 5);
    $end_time = date('H:i:s', strtotime("$start_time + $duration_minutes minutes"));
    
    // Generate unique QR code data
    $qr_data = uniqid() . '_' . time();

    // --- FEATURE 1: capture the teacher's local network fingerprint ---
    // This is stored once, when the session starts, and every student
    // submission is compared against it in student/save_attendance.php.
    $teacher_ip = getClientIp();
    $teacher_network_prefix = getNetworkPrefix($teacher_ip);

    // Rotating QR token - regenerated every 30-60s by refresh_qr_token.php.
    // Stored separately from qr_code (which stays the same for the life of
    // the session and is only used as a display/legacy identifier).
    $qr_token = generateQrToken();
    $qr_token_expires_at = date('Y-m-d H:i:s', time() + 45); // 45s validity window

    $query = "INSERT INTO attendance_sessions 
              (teacher_id, subject_id, semester_id, section_id, batch_id, shift,
               session_date, start_time, end_time, duration_minutes, qr_code, is_active,
               teacher_ip, teacher_network_prefix, qr_token, qr_token_expires_at, session_status) 
              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?, 'active')";
    
    $stmt = $db->prepare($query);
    $stmt->bind_param("iiiiissssisssss", 
        $teacher_id, $subject_id, $semester_id, $section_id, $batch_id, $shift,
        $session_date, $start_time, $end_time, $duration_minutes, $qr_data,
        $teacher_ip, $teacher_network_prefix, $qr_token, $qr_token_expires_at
    );
    
    if ($stmt->execute()) {
        $session_id = $db->insert_id;
        $message = 'Attendance session created successfully!';
        $message_type = 'success';
        
        // Redirect to QR generation
        header("Location: generate_qr.php?session_id=$session_id&success=1");
        exit;
    } else {
        $message = 'Failed to create session: ' . $db->error;
        $message_type = 'danger';
    }
}

// Get subjects for dropdown
$subjects_query = "SELECT subject_id, subject_name, subject_code 
                   FROM subjects 
                   WHERE department_id = ? OR department_id IS NULL
                   ORDER BY subject_name";
$subjects_stmt = $db->prepare($subjects_query);
$subjects_stmt->bind_param("i", $department_id);
$subjects_stmt->execute();
$subjects = $subjects_stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Attendance - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/dashboard.css" rel="stylesheet">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-success">
        <div class="container">
            <a class="navbar-brand" href="#"><?php echo APP_NAME; ?></a>
            <div class="navbar-nav ms-auto">
                <a href="dashboard.php" class="btn btn-light btn-sm">Back to Dashboard</a>
            </div>
        </div>
    </nav>
    
    <div class="container mt-4">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header bg-success text-white">
                        <h4 class="mb-0"><i class="fas fa-calendar-plus"></i> Create Attendance Session</h4>
                    </div>
                    <div class="card-body">
                        <?php if ($message): ?>
                            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                                <?php echo $message; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>
                        
                        <form method="POST">
                            <div class="mb-3">
                                <label for="subject_id" class="form-label">Subject</label>
                                <select class="form-select" id="subject_id" name="subject_id" required>
                                    <option value="">Select Subject</option>
                                    <?php while ($subject = $subjects->fetch_assoc()): ?>
                                        <option value="<?php echo $subject['subject_id']; ?>">
                                            <?php echo htmlspecialchars($subject['subject_name'] . ' (' . $subject['subject_code'] . ')'); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="mb-3">
                                        <label for="batch_id" class="form-label">Batch</label>
                                        <select class="form-select" id="batch_id" name="batch_id" required>
                                            <option value="">Select</option>
                                            <?php
                                            $result = $db->query("SELECT batch_id, batch_year FROM batches ORDER BY batch_year DESC");
                                            while ($row = $result->fetch_assoc()):
                                            ?>
                                                <option value="<?php echo $row['batch_id']; ?>"><?php echo $row['batch_year']; ?></option>
                                            <?php endwhile; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="mb-3">
                                        <label for="shift" class="form-label">Shift</label>
                                        <select class="form-select" id="shift" name="shift" required>
                                            <option value="Morning">Morning</option>
                                            <option value="Evening">Evening</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="mb-3">
                                        <label for="semester_id" class="form-label">Semester</label>
                                        <select class="form-select" id="semester_id" name="semester_id" required>
                                            <option value="">Select</option>
                                            <?php
                                            $result = $db->query("SELECT semester_id, semester_name FROM semesters ORDER BY semester_name");
                                            while ($row = $result->fetch_assoc()):
                                            ?>
                                                <option value="<?php echo $row['semester_id']; ?>"><?php echo $row['semester_name']; ?></option>
                                            <?php endwhile; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="mb-3">
                                        <label for="section_id" class="form-label">Section</label>
                                        <select class="form-select" id="section_id" name="section_id" required>
                                            <option value="">Select</option>
                                            <?php
                                            $result = $db->query("SELECT section_id, section_name FROM sections ORDER BY section_name");
                                            while ($row = $result->fetch_assoc()):
                                            ?>
                                                <option value="<?php echo $row['section_id']; ?>"><?php echo $row['section_name']; ?></option>
                                            <?php endwhile; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <small class="text-muted d-block mb-3">Pick the batch, shift and semester first &mdash; the subject list below reloads automatically for that department + semester.</small>
                            
                            <div class="mb-3">
                                <label for="session_date" class="form-label">Date</label>
                                <input type="date" class="form-control" id="session_date" name="session_date" 
                                       value="<?php echo date('Y-m-d'); ?>" required>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label for="start_time" class="form-label">Start Time</label>
                                        <input type="time" class="form-control" id="start_time" name="start_time" 
                                               value="<?php echo date('H:i'); ?>" required>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label for="duration_minutes" class="form-label">Duration (minutes)</label>
                                        <input type="number" class="form-control" id="duration_minutes" name="duration_minutes" 
                                               value="5" min="1" max="60" required>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="d-grid">
                                <button type="submit" class="btn btn-success btn-lg">
                                    <i class="fas fa-check"></i> Create Session
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Reload the subject dropdown for this department whenever the semester changes,
        // so the teacher only ever sees the subjects that belong to that semester.
        document.getElementById('semester_id').addEventListener('change', function () {
            const semesterId = this.value;
            const subjectSelect = document.getElementById('subject_id');

            if (!semesterId) {
                subjectSelect.innerHTML = '<option value="">Select Subject</option>';
                return;
            }

            fetch('get_subjects.php?semester_id=' + encodeURIComponent(semesterId))
                .then(response => response.json())
                .then(subjects => {
                    let options = '<option value="">Select Subject</option>';
                    subjects.forEach(function (s) {
                        options += '<option value="' + s.subject_id + '">' + s.subject_name + ' (' + s.subject_code + ')</option>';
                    });
                    subjectSelect.innerHTML = options;
                })
                .catch(() => {
                    subjectSelect.innerHTML = '<option value="">Could not load subjects</option>';
                });
        });
    </script>
</body>
</html>