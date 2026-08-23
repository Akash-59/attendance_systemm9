<?php
// student/entry_fast.php - Fast Manual Entry (100% Working)
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'student') {
    redirect('../index.php');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Quick Entry - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .card {
            border-radius: 20px;
            border: none;
            box-shadow: 0 15px 50px rgba(0,0,0,0.3);
            background: rgba(255,255,255,0.98);
        }
        .card-header {
            border-radius: 20px 20px 0 0 !important;
            padding: 25px;
        }
        .code-input {
            font-size: 48px;
            text-align: center;
            font-family: 'Courier New', monospace;
            letter-spacing: 15px;
            border: 3px solid #e0e0e0;
            border-radius: 15px;
            padding: 20px;
            background: #f8f9fa;
            width: 100%;
            max-width: 300px;
            margin: 0 auto;
        }
        .code-input:focus {
            border-color: #4f46e5;
            box-shadow: 0 0 0 0.2rem rgba(79, 70, 229, 0.2);
        }
        .number-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
            max-width: 300px;
            margin: 20px auto;
        }
        .number-grid .btn {
            padding: 20px;
            font-size: 28px;
            font-weight: 700;
            border-radius: 12px;
            background: #f3f4f9;
            border: 2px solid #e5e7eb;
            color: #1e293b;
            transition: all 0.2s;
        }
        .number-grid .btn:active {
            transform: scale(0.95);
            background: #e5e7eb;
        }
        .number-grid .btn-clear {
            background: #f43f5e;
            color: white;
            border-color: #f43f5e;
        }
        .number-grid .btn-clear:active {
            background: #be123c;
        }
        .number-grid .btn-submit {
            background: #059669;
            color: white;
            border-color: #059669;
            grid-column: span 2;
        }
        .number-grid .btn-submit:active {
            background: #047857;
        }
        .result-box {
            max-width: 400px;
            margin: 15px auto;
        }
        .btn-primary {
            background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%);
            border: none;
        }
        .btn-success {
            background: linear-gradient(135deg, #059669 0%, #22c55e 100%);
            border: none;
        }
        .btn-warning {
            background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);
            border: none;
            color: #1e293b;
        }
        @media (max-width: 576px) {
            .code-input { font-size: 32px; letter-spacing: 10px; padding: 15px; }
            .number-grid .btn { padding: 15px; font-size: 22px; }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-6 col-lg-5">
                <div class="card">
                    <div class="card-header bg-primary text-white text-center">
                        <h4 class="mb-0"><i class="fas fa-keyboard"></i> Quick Attendance</h4>
                        <small>Enter the 4-digit code from your teacher</small>
                    </div>
                    <div class="card-body text-center">
                        <div class="mb-3">
                            <span class="badge bg-success">✅ No Camera Required</span>
                            <span class="badge bg-info">4-Digit Code</span>
                        </div>
                        
                        <form id="attendanceForm">
                            <div class="mb-4">
                                <input type="text" id="sessionCode" 
                                       class="code-input" 
                                       placeholder="____" 
                                       maxlength="4" 
                                       autocomplete="off" 
                                       readonly>
                            </div>
                            
                            <div class="number-grid">
                                <button type="button" class="btn" onclick="addNumber('1')">1</button>
                                <button type="button" class="btn" onclick="addNumber('2')">2</button>
                                <button type="button" class="btn" onclick="addNumber('3')">3</button>
                                <button type="button" class="btn" onclick="addNumber('4')">4</button>
                                <button type="button" class="btn" onclick="addNumber('5')">5</button>
                                <button type="button" class="btn" onclick="addNumber('6')">6</button>
                                <button type="button" class="btn" onclick="addNumber('7')">7</button>
                                <button type="button" class="btn" onclick="addNumber('8')">8</button>
                                <button type="button" class="btn" onclick="addNumber('9')">9</button>
                                <button type="button" class="btn btn-clear" onclick="clearNumber()">⌫</button>
                                <button type="button" class="btn" onclick="addNumber('0')">0</button>
                                <button type="submit" class="btn btn-submit">✓ Submit</button>
                            </div>
                        </form>
                        
                        <div id="result" class="result-box"></div>
                        
                        <div class="mt-3">
                            <small>
                                <i class="fas fa-info-circle"></i> 
                                Ask your teacher for the 4-digit session code
                            </small>
                            <br>
                            <small>
                                <a href="dashboard.php" class="text-decoration-none">← Back to Dashboard</a>
                                &nbsp;|&nbsp;
                                <a href="scan_qr_enhanced.php" class="text-decoration-none">Try QR Scanner</a>
                            </small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let code = '';
        
        function addNumber(num) {
            if (code.length < 4) {
                code += num;
                document.getElementById('sessionCode').value = code;
                
                if (code.length === 4) {
                    setTimeout(() => {
                        document.getElementById('attendanceForm').dispatchEvent(new Event('submit'));
                    }, 400);
                }
            }
        }
        
        function clearNumber() {
            code = code.slice(0, -1);
            document.getElementById('sessionCode').value = code;
        }
        
        // Keyboard support
        document.addEventListener('keydown', function(e) {
            if (e.key >= '0' && e.key <= '9' && code.length < 4) {
                addNumber(e.key);
            } else if (e.key === 'Backspace') {
                clearNumber();
            } else if (e.key === 'Enter' && code.length === 4) {
                document.getElementById('attendanceForm').dispatchEvent(new Event('submit'));
            }
        });
        
        $('#attendanceForm').on('submit', function(e) {
            e.preventDefault();
            
            if (code.length !== 4) {
                $('#result').html(`
                    <div class="alert alert-warning">Please enter all 4 digits</div>
                `);
                return;
            }
            
            const sessionId = parseInt(code, 10);
            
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
                                <h5><i class="fas fa-check-circle"></i> ✅ Attendance Recorded!</h5>
                                <p><strong>Subject:</strong> ${data.subject}</p>
                                <p><strong>Teacher:</strong> ${data.teacher}</p>
                                <p><strong>Time:</strong> ${data.time}</p>
                            </div>
                        `);
                        code = '';
                        document.getElementById('sessionCode').value = '';
                        $('button[type="submit"]').prop('disabled', false);
                        setTimeout(() => {
                            window.location.href = 'dashboard.php?attendance=success';
                        }, 2000);
                    } else {
                        $('#result').html(`
                            <div class="alert alert-danger">
                                <i class="fas fa-exclamation-circle"></i> ❌ ${data.message}
                            </div>
                        `);
                        code = '';
                        document.getElementById('sessionCode').value = '';
                        $('button[type="submit"]').prop('disabled', false);
                    }
                },
                error: function() {
                    $('#result').html(`
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-circle"></i> ❌ Network error. Try again.
                        </div>
                    `);
                    code = '';
                    document.getElementById('sessionCode').value = '';
                    $('button[type="submit"]').prop('disabled', false);
                }
            });
        });
    </script>
<?php include '../includes/floating_chatbot.php'; ?>
</body>
</html>