<?php
// teacher/generate_qr.php - With 4-Digit Session Code
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'teacher') {
    redirect('../index.php');
}

$session_id = intval($_GET['session_id'] ?? 0);
if ($session_id <= 0) {
    redirect('dashboard.php');
}

$teacher_id = $_SESSION['teacher_id'];
$db = getDB();

// Get session details
$query = "SELECT sess.*, s.subject_name, t.full_name as teacher_name 
          FROM attendance_sessions sess
          JOIN subjects s ON sess.subject_id = s.subject_id
          JOIN teachers t ON sess.teacher_id = t.teacher_id
          WHERE sess.session_id = ? AND sess.teacher_id = ?";
$stmt = $db->prepare($query);
$stmt->bind_param("ii", $session_id, $teacher_id);
$stmt->execute();
$session = $stmt->get_result()->fetch_assoc();

if (!$session) {
    redirect('dashboard.php');
}

// Generate 4-digit session code (e.g., 1234, 5678, etc.)
$session_code = str_pad($session_id, 4, '0', STR_PAD_LEFT);

// --- FEATURE 1: make sure this session has a live rotating QR token ---
// Older sessions created before this patch (or sessions whose token has
// lapsed) get a fresh one here so the QR image below is always valid.
if (empty($session['qr_token']) || empty($session['qr_token_expires_at']) || strtotime($session['qr_token_expires_at']) < time()) {
    $qr_token = generateQrToken();
    $qr_token_expires_at = date('Y-m-d H:i:s', time() + 45);
    $upd = $db->prepare("UPDATE attendance_sessions SET qr_token = ?, qr_token_expires_at = ? WHERE session_id = ?");
    $upd->bind_param("ssi", $qr_token, $qr_token_expires_at, $session_id);
    $upd->execute();
    $session['qr_token'] = $qr_token;
    $session['qr_token_expires_at'] = $qr_token_expires_at;
}

// QR payload now carries the rotating token (not a raw timestamp) so a
// screenshot of the QR code stops working as soon as it rotates.
$qr_data = $session_id . '|' . $session['qr_token'];

// Use working QR API
$qr_image_url = generateQRCode($qr_data);
$qr_base64 = generateQRCodeBase64($qr_data);

// Get statistics
$stats_query = "SELECT 
                COUNT(DISTINCT a.student_id) as marked,
                COUNT(DISTINCT st.student_id) as total
                FROM attendance_sessions sess
                LEFT JOIN students st ON st.semester_id = sess.semester_id 
                  AND st.batch_id = sess.batch_id 
                  AND st.section_id = sess.section_id
                  AND st.is_approved = 1
                LEFT JOIN attendance a ON sess.session_id = a.session_id
                WHERE sess.session_id = ?";
$stats_stmt = $db->prepare($stats_query);
$stats_stmt->bind_param("i", $session_id);
$stats_stmt->execute();
$stats = $stats_stmt->get_result()->fetch_assoc();

// Get attendance list
$attendance_query = "SELECT a.*, s.full_name as student_name, s.roll_number 
                     FROM attendance a
                     JOIN students s ON a.student_id = s.student_id
                     WHERE a.session_id = ?
                     ORDER BY s.roll_number";
$attendance_stmt = $db->prepare($attendance_query);
$attendance_stmt->bind_param("i", $session_id);
$attendance_stmt->execute();
$attendance_list = $attendance_stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Generate QR - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f3f4f9;
        }
        .qr-container {
            max-width: 450px;
            margin: 0 auto;
            padding: 32px;
            background: white;
            border-radius: 18px;
            box-shadow: 0 8px 28px rgba(17, 24, 39, 0.08);
            text-align: center;
            border: 1px solid #eef0f6;
        }
        .qr-container img {
            width: 100%;
            max-width: 300px;
            height: auto;
            border: 2px solid #e5e7eb;
            border-radius: 14px;
            padding: 10px;
            background: white;
        }
        .session-code {
            font-size: 48px;
            font-weight: 800;
            color: #3730a3;
            background: linear-gradient(135deg, #eef2ff 0%, #ede9fe 100%);
            padding: 10px 24px;
            border-radius: 14px;
            display: inline-block;
            margin: 10px 0;
            letter-spacing: 6px;
            font-family: 'Courier New', monospace;
        }
        .session-code-label {
            font-size: 14px;
            color: #64748b;
            margin-bottom: 5px;
            font-weight: 600;
        }
        .qr-info {
            margin-top: 20px;
            padding: 16px;
            background: #f8f9fc;
            border-radius: 12px;
        }
        .timer-badge {
            font-size: 16px;
            padding: 8px 15px;
        }
        .manual-entry-box {
            background: #fffbeb;
            padding: 16px;
            border-radius: 12px;
            margin-top: 15px;
            border: 2px dashed #f59e0b;
        }
        .manual-entry-box .code {
            font-size: 32px;
            font-weight: 800;
            color: #be123c;
            font-family: 'Courier New', monospace;
            letter-spacing: 3px;
        }
        @media print {
            .no-print { display: none !important; }
            .qr-container { box-shadow: none !important; border: 1px solid #ddd; }
        }
        @media (max-width: 576px) {
            .qr-container img { max-width: 200px; }
            .qr-container { padding: 15px; }
            .session-code { font-size: 32px; }
            .manual-entry-box .code { font-size: 24px; }
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-success no-print">
        <div class="container">
            <a class="navbar-brand" href="#">
                <i class="fas fa-qrcode"></i> QR Code Generator
            </a>
            <div class="navbar-nav ms-auto">
                <a href="dashboard.php" class="btn btn-light btn-sm">
                    <i class="fas fa-arrow-left"></i> Back
                </a>
            </div>
        </div>
    </nav>
    
    <div class="container mt-4">
        <div class="row">
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header bg-success text-white">
                        <h4 class="mb-0"><i class="fas fa-qrcode"></i> QR Code</h4>
                    </div>
                    <div class="card-body">
                        <div class="qr-container">
                            <!-- 4-Digit Session Code -->
                            <div class="session-code-label">📋 Session Code (4-digit)</div>
                            <div class="session-code" id="sessionCodeDisplay"><?php echo $session_code; ?></div>
                            
                            <!-- QR Code Image -->
                            <img src="<?php echo $qr_image_url; ?>" 
                                 alt="QR Code" 
                                 id="qrImage"
                                 class="img-fluid mb-3"
                                 onerror="this.src='data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 width=%22300%22 height=%22300%22><rect fill=%22%23f0f0f0%22 width=%22300%22 height=%22300%22/><text x=%2250%%22 y=%2250%%22 font-size=%2220%22 text-anchor=%22middle%22 dy=%22.3em%22 fill=%22%23999%22>QR Code</text></svg>'">
                            
                            <!-- Manual Entry Info -->
                            <div class="manual-entry-box">
                                <p class="mb-1"><strong>📌 Students can enter:</strong></p>
                                <p class="mb-0">
                                    <span class="code" id="sessionCodeCopy"><?php echo $session_code; ?></span>
                                    <br>
                                    <small class="text-muted">4-digit code if QR fails</small>
                                </p>
                            </div>
                            
                            <!-- Hidden QR Data -->
                            <input type="hidden" id="qrData" value="<?php echo htmlspecialchars($qr_data); ?>">
                        </div>
                        
                        <div class="qr-info">
                            <h5><?php echo htmlspecialchars($session['subject_name']); ?></h5>
                            <p class="mb-1">
                                <i class="fas fa-user"></i> 
                                <strong>Teacher:</strong> <?php echo htmlspecialchars($session['teacher_name']); ?>
                            </p>
                            <p class="mb-1">
                                <i class="fas fa-calendar"></i> 
                                <strong>Date:</strong> <?php echo date('d/m/Y', strtotime($session['session_date'])); ?>
                            </p>
                            <p class="mb-1">
                                <i class="fas fa-clock"></i> 
                                <strong>Time:</strong> <?php echo date('h:i A', strtotime($session['start_time'])); ?>
                            </p>
                            <p class="mb-0">
                                <i class="fas fa-hourglass-half"></i> 
                                <strong>Expires:</strong> 
                                <span id="timer" class="badge bg-warning text-dark timer-badge"></span>
                            </p>
                            <p class="mb-0 mt-2">
                                <strong>Session ID:</strong> 
                                <span class="badge bg-secondary"><?php echo $session_id; ?></span>
                                <span class="badge bg-info">Code: <?php echo $session_code; ?></span>
                            </p>
                        </div>
                        
                        <div class="mt-3 no-print">
                            <button onclick="window.print()" class="btn btn-secondary">
                                <i class="fas fa-print"></i> Print
                            </button>
                            <button onclick="refreshQR()" class="btn btn-primary">
                                <i class="fas fa-sync"></i> Refresh
                            </button>
                            <button onclick="copyCode()" class="btn btn-info">
                                <i class="fas fa-copy"></i> Copy Code
                            </button>
                            <a href="live_attendance.php?session_id=<?php echo $session_id; ?>" class="btn btn-success">
                                <i class="fas fa-eye"></i> Live
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header bg-success text-white">
                        <h4 class="mb-0">
                            <i class="fas fa-users"></i> Live Attendance
                            <span class="float-end">
                                <i class="fas fa-sync fa-spin"></i>
                            </span>
                        </h4>
                    </div>
                    <div class="card-body">
                        <div class="row text-center mb-3">
                            <div class="col-6">
                                <div class="alert alert-success">
                                    <h5>Marked</h5>
                                    <h3 id="markedCount"><?php echo $stats['marked'] ?? 0; ?></h3>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="alert alert-secondary">
                                    <h5>Total</h5>
                                    <h3 id="totalCount"><?php echo $stats['total'] ?? 0; ?></h3>
                                </div>
                            </div>
                        </div>
                        
                        <div class="table-responsive" style="max-height: 400px; overflow-y: auto;">
                            <table class="table table-sm table-striped">
                                <thead>
                                    <tr>
                                        <th>Roll</th>
                                        <th>Student</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody id="attendanceBody">
                                    <?php if ($attendance_list->num_rows > 0): ?>
                                        <?php while ($attendance = $attendance_list->fetch_assoc()): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($attendance['roll_number']); ?></td>
                                                <td><?php echo htmlspecialchars($attendance['student_name']); ?></td>
                                                <td>
                                                    <span class="badge bg-<?php echo $attendance['status'] == 'Present' ? 'success' : 'danger'; ?>">
                                                        <?php echo $attendance['status']; ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="3" class="text-center text-muted">
                                                <i class="fas fa-users"></i> Waiting for students...
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const sessionId = <?php echo $session_id; ?>;
        const sessionCode = '<?php echo $session_code; ?>';
        const durationMinutes = <?php echo $session['duration_minutes']; ?>;
        let timerInterval;
        let refreshInterval;
        let qrRotateInterval;

        // --- FEATURE 1: rotate the QR token every 30s so a shared/screenshotted
        // QR code stops working almost immediately. The 4-digit manual code
        // still relies on the local-network check performed server-side. ---
        function rotateQrToken() {
            $.ajax({
                url: 'refresh_qr_token.php',
                type: 'POST',
                data: { session_id: sessionId },
                dataType: 'json',
                success: function (data) {
                    if (data.success) {
                        document.getElementById('qrImage').src = data.qr_image_url;
                        document.getElementById('qrData').value = data.qr_data;
                    }
                }
            });
        }
        qrRotateInterval = setInterval(rotateQrToken, 30000);
        
        // Timer countdown
        function startTimer() {
            const createdTime = <?php echo time(); ?>;
            const expiryTime = createdTime + (durationMinutes * 60);
            
            if (timerInterval) clearInterval(timerInterval);
            
            timerInterval = setInterval(function() {
                const now = Math.floor(Date.now() / 1000);
                const remaining = expiryTime - now;
                
                if (remaining <= 0) {
                    document.getElementById('timer').textContent = '⛔ EXPIRED';
                    document.getElementById('timer').className = 'badge bg-danger timer-badge';
                    clearInterval(timerInterval);
                    return;
                }
                
                const minutes = Math.floor(remaining / 60);
                const seconds = remaining % 60;
                document.getElementById('timer').textContent = `⏱️ ${minutes}m ${seconds}s`;
            }, 1000);
        }
        
        startTimer();
        
        // Auto-refresh attendance
        function refreshAttendance() {
            $.ajax({
                url: 'fetch_live_attendance.php',
                type: 'GET',
                data: { session_id: sessionId },
                dataType: 'json',
                success: function(data) {
                    if (data.success) {
                        let html = '';
                        if (data.attendance && data.attendance.length > 0) {
                            data.attendance.forEach(item => {
                                const badgeClass = item.status === 'Present' ? 'success' : 
                                                 (item.status === 'Late' ? 'warning' : 'danger');
                                html += `<tr>
                                    <td>${item.roll_number}</td>
                                    <td>${item.student_name}</td>
                                    <td><span class="badge bg-${badgeClass}">${item.status}</span></td>
                                </tr>`;
                            });
                        } else {
                            html = `<tr>
                                <td colspan="3" class="text-center text-muted">
                                    <i class="fas fa-users"></i> Waiting for students...
                                </td>
                            </tr>`;
                        }
                        document.getElementById('attendanceBody').innerHTML = html;
                        document.getElementById('markedCount').textContent = data.marked || 0;
                        document.getElementById('totalCount').textContent = data.total || 0;
                    }
                },
                error: function(xhr, status, error) {
                    console.error('Error:', error);
                }
            });
        }
        
        refreshAttendance();
        refreshInterval = setInterval(refreshAttendance, 3000);
        
        function refreshQR() {
            location.reload();
        }
        
        function copyCode() {
            const code = document.getElementById('sessionCodeCopy').textContent;
            navigator.clipboard.writeText(code).then(function() {
                alert('Session Code copied: ' + code);
            }, function() {
                // Fallback
                const textArea = document.createElement('textarea');
                textArea.value = code;
                document.body.appendChild(textArea);
                textArea.select();
                document.execCommand('copy');
                document.body.removeChild(textArea);
                alert('Session Code copied: ' + code);
            });
        }
    </script>
</body>
</html>