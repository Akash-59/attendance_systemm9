<?php
// student/manual_entry.php - Manual Entry with 4-Digit Code
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'student') {
    redirect('../index.php');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manual Entry - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
        }
        .card {
            border-radius: 20px;
            border: none;
            box-shadow: 0 15px 50px rgba(0,0,0,0.3);
        }
        .card-header {
            border-radius: 20px 20px 0 0 !important;
            padding: 20px;
        }
        .form-control {
            border-radius: 12px;
            padding: 15px;
            font-size: 24px;
            border: 2px solid #e0e0e0;
            text-align: center;
            font-family: 'Courier New', monospace;
            letter-spacing: 5px;
        }
        .form-control:focus {
            border-color: #4f46e5;
            box-shadow: 0 0 0 0.2rem rgba(79, 70, 229, 0.2);
        }
        .btn-primary {
            border-radius: 12px;
            padding: 15px;
            font-size: 18px;
            font-weight: 600;
            background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%);
            border: none;
        }
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(79, 70, 229, 0.35);
        }
        .alert {
            border-radius: 12px;
        }
        .code-example {
            font-size: 32px;
            font-weight: 700;
            color: #be123c;
            font-family: 'Courier New', monospace;
            letter-spacing: 3px;
            background: #f8f9fa;
            padding: 10px;
            border-radius: 10px;
            display: inline-block;
        }
        .example-box {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 10px;
            margin-top: 15px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-6 col-lg-5">
                <div class="card">
                    <div class="card-header bg-primary text-white text-center">
                        <h4 class="mb-0"><i class="fas fa-keyboard"></i> Manual Attendance</h4>
                        <small>Enter the 4-digit Session Code</small>
                    </div>
                    <div class="card-body">
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle"></i>
                            <strong>How to find Session Code:</strong>
                            <ul class="mb-0 mt-2">
                                <li>Ask your teacher for the 4-digit code</li>
                                <li>It's displayed on the teacher's screen</li>
                                <li>Example: <span class="code-example">1234</span></li>
                            </ul>
                        </div>
                        
                        <form id="manualForm">
                            <div class="mb-3">
                                <label for="session_code" class="form-label fw-bold">Enter 4-Digit Session Code</label>
                                <input type="text" class="form-control" id="session_code" 
                                       placeholder="1234" maxlength="4" required
                                       pattern="[0-9]{4}" title="Please enter 4 digits">
                                <small class="text-muted">Enter the 4-digit code shown on teacher's screen</small>
                            </div>
                            
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="fas fa-check"></i> Submit Attendance
                            </button>
                        </form>
                        
                        <div id="result" class="mt-3"></div>
                        
                        <div class="example-box">
                            <p class="text-center mb-0">
                                <i class="fas fa-lightbulb text-warning"></i>
                                <strong>Tip:</strong> The code is 4 digits (e.g., 0001, 1234, 9999)
                            </p>
                        </div>
                        
                        <hr>
                        
                        <div class="d-grid gap-2">
                            <a href="scan_qr_simple.php" class="btn btn-outline-primary">
                                <i class="fas fa-qrcode"></i> Try QR Scan Instead
                            </a>
                            <a href="dashboard.php" class="btn btn-outline-secondary">
                                <i class="fas fa-arrow-left"></i> Back to Dashboard
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        // Auto-format: Only allow numbers, max 4 digits
        $('#session_code').on('input', function() {
            this.value = this.value.replace(/[^0-9]/g, '').slice(0, 4);
        });
        
        $('#manualForm').on('submit', function(e) {
            e.preventDefault();
            
            const sessionCode = $('#session_code').val();
            if (!sessionCode || sessionCode.length !== 4) {
                alert('Please enter a valid 4-digit session code');
                return;
            }
            
            // Convert 4-digit code to session ID (remove leading zeros)
            const sessionId = parseInt(sessionCode, 10);
            
            $('#result').html(`
                <div class="alert alert-info">
                    <i class="fas fa-spinner fa-spin"></i> Processing...
                </div>
            `);
            $('button[type="submit"]').prop('disabled', true);
            
            $.ajax({
                url: 'save_attendance.php',
                type: 'POST',
                contentType: 'application/json',
                data: JSON.stringify({ session_id: sessionId }),
                dataType: 'json',
                success: function(data) {
                    if (data.success) {
                        $('#result').html(`
                            <div class="alert alert-success">
                                <h5><i class="fas fa-check-circle"></i> ✅ Attendance Successful!</h5>
                                <p><strong>Subject:</strong> ${data.subject}</p>
                                <p><strong>Teacher:</strong> ${data.teacher}</p>
                                <p><strong>Time:</strong> ${data.time}</p>
                                <p><strong>Status:</strong> <span class="badge bg-success">Present</span></p>
                            </div>
                        `);
                        $('#session_code').val('');
                        setTimeout(() => {
                            window.location.href = 'dashboard.php?attendance=success';
                        }, 3000);
                    } else {
                        $('#result').html(`
                            <div class="alert alert-danger">
                                <i class="fas fa-exclamation-circle"></i> ❌ ${data.message}
                            </div>
                        `);
                        $('button[type="submit"]').prop('disabled', false);
                    }
                },
                error: function() {
                    $('#result').html(`
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-circle"></i> ❌ Network error. Please try again.
                        </div>
                    `);
                    $('button[type="submit"]').prop('disabled', false);
                }
            });
        });
    </script>
<?php include '../includes/floating_chatbot.php'; ?>
</body>
</html>