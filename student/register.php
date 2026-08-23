<?php
// student/register.php - CHECK COOKIE BEFORE REGISTRATION
require_once '../config.php';

if (isset($_SESSION['user_id'])) {
    redirect('../index.php');
}

// ============================================
// READ COOKIE - Like Chrome saves passwords!
// ============================================
$device_code = $_COOKIE['device_code'] ?? '';
$is_device_registered = false;

if (!empty($device_code)) {
    $db = getDB();
    $check = $db->prepare("SELECT s.full_name FROM student_devices sd JOIN students s ON sd.student_id = s.student_id WHERE sd.device_code = ?");
    $check->bind_param("s", $device_code);
    $check->execute();
    $result = $check->get_result();
    if ($result->num_rows > 0) {
        $is_device_registered = true;
        $data = $result->fetch_assoc();
        $registered_student = $data['full_name'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Student Registration - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500;600&display=swap" rel="stylesheet">
    <style>
        :root,
        [data-theme="light"] {
            --bg: #F5F6FA;
            --bg-grad-1: #EEF1F8;
            --bg-grad-2: #F7F5EE;
            --surface: #FFFFFF;
            --surface-alt: #EEF0F6;
            --border: #E2E5EE;
            --text: #182338;
            --text-muted: #5B6478;
            --primary: #1E3A6D;
            --primary-2: #2E4E8C;
            --accent: #B1802F;
            --accent-soft: #F3E7CE;
            --success: #1E8A5E;
            --success-soft: #E1F4EB;
            --danger: #C13F3F;
            --danger-soft: #FBE9E9;
            --info: #2470B8;
            --info-soft: #E4F0FB;
            --secondary: #5B6478;
            --secondary-soft: #EBECF2;
            --shadow: 0 10px 30px rgba(24, 35, 56, 0.08);
            --shadow-lg: 0 20px 55px rgba(24, 35, 56, 0.18);
            --shadow-sm: 0 2px 8px rgba(24, 35, 56, 0.05);
        }
        [data-theme="dark"] {
            --bg: #0C111D;
            --bg-grad-1: #0F1626;
            --bg-grad-2: #10141F;
            --surface: #161D2E;
            --surface-alt: #1D2540;
            --border: #2A3454;
            --text: #E8EBF3;
            --text-muted: #9CA6BE;
            --primary: #5C86C9;
            --primary-2: #7DA0DD;
            --accent: #D9B370;
            --accent-soft: #372A16;
            --success: #3CBE87;
            --success-soft: #123328;
            --danger: #E3706E;
            --danger-soft: #3A1A1B;
            --info: #5B9AD9;
            --info-soft: #16283A;
            --secondary: #8B94A8;
            --secondary-soft: #232B3A;
            --shadow: 0 10px 30px rgba(0, 0, 0, 0.4);
            --shadow-lg: 0 20px 55px rgba(0, 0, 0, 0.5);
            --shadow-sm: 0 2px 10px rgba(0, 0, 0, 0.3);
        }

        * { transition: background-color .25s ease, border-color .25s ease, color .25s ease, box-shadow .25s ease; }

        body {
            background:
                radial-gradient(1100px 500px at 100% -10%, var(--bg-grad-2), transparent),
                radial-gradient(1100px 500px at -10% 10%, var(--bg-grad-1), transparent),
                var(--bg);
            min-height: 100vh;
            padding: 20px 0;
            font-family: 'Inter', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: var(--text);
        }
        h1, h2, h3, h4, h5, .brand-word { font-family: 'Fraunces', Georgia, serif; }
        .mono { font-family: 'JetBrains Mono', monospace; letter-spacing: .02em; }

        .theme-toggle {
            position: fixed;
            top: 20px; right: 20px;
            width: 42px; height: 42px;
            border-radius: 50%;
            border: 1px solid var(--border);
            background: var(--surface);
            color: var(--text);
            box-shadow: var(--shadow-sm);
            display: flex; align-items: center; justify-content: center;
            cursor: pointer;
            z-index: 20;
        }
        .theme-toggle:hover { transform: translateY(-2px); box-shadow: var(--shadow); }

        .back-link { color: var(--text-muted); font-size: .85rem; text-decoration: none; }
        .back-link:hover { color: var(--primary); }

        .card {
            border-radius: 20px;
            border: 1px solid var(--border);
            background: var(--surface);
            box-shadow: var(--shadow-lg);
        }
        .card-header {
            border-radius: 20px 20px 0 0 !important;
            padding: 28px 25px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-2) 100%);
            border: none;
            text-align: center;
            color: #fff;
            position: relative;
            overflow: hidden;
        }
        .card-header::after {
            content: "";
            position: absolute;
            inset: 0;
            background-image: radial-gradient(rgba(255,255,255,0.12) 1px, transparent 1px);
            background-size: 14px 14px;
            opacity: .4;
            pointer-events: none;
        }
        .card-header .header-icon {
            width: 54px; height: 54px;
            border-radius: 14px;
            background: rgba(255,255,255,0.15);
            display: flex; align-items: center; justify-content: center;
            margin: 0 auto 12px;
            font-size: 1.4rem;
            position: relative;
            z-index: 1;
        }
        .card-header h3 { font-weight: 600; position: relative; z-index: 1; margin-bottom: 4px; }
        .card-header small { position: relative; z-index: 1; color: rgba(255,255,255,0.8); }

        .card-body { padding: 30px; }

        .form-label { font-size: .8rem; font-weight: 600; color: var(--text-muted); text-transform: uppercase; letter-spacing: .04em; }
        .form-control, .form-select {
            border-radius: 10px;
            border: 1.5px solid var(--border);
            padding: 12px 15px;
            background: var(--surface-alt);
            color: var(--text);
        }
        .form-control:focus, .form-select:focus {
            border-color: var(--primary);
            background: var(--surface);
            box-shadow: 0 0 0 0.2rem rgba(30, 58, 109, 0.15);
            color: var(--text);
        }
        .form-control::placeholder { color: var(--text-muted); opacity: .7; }
        .form-control.is-valid { border-color: var(--success); background-image: none; }
        .form-control.is-invalid { border-color: var(--danger); background-image: none; }

        .btn-primary {
            border-radius: 10px;
            padding: 12px;
            font-weight: 600;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-2) 100%);
            border: none;
        }
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 22px rgba(30, 58, 109, 0.3);
        }
        .btn:disabled { opacity: 0.6; cursor: not-allowed; transform: none !important; box-shadow: none !important; }

        #deviceId {
            background-color: var(--surface-alt);
            font-family: 'JetBrains Mono', monospace;
            font-size: 13px;
            color: var(--text-muted);
        }

        .device-status {
            padding: 14px 16px;
            border-radius: 12px;
            margin-bottom: 15px;
            font-weight: 500;
            font-size: .92rem;
        }
        .device-status.free {
            background: var(--success-soft);
            border: 1px solid var(--success);
            border-left-width: 5px;
            color: var(--text);
        }
        .device-status.registered {
            background: var(--danger-soft);
            border: 1px solid var(--danger);
            border-left-width: 5px;
            color: var(--text);
        }

        .device-code-display {
            background: var(--surface-alt);
            border: 1px solid var(--border);
            padding: 6px 15px;
            border-radius: 8px;
            font-family: 'JetBrains Mono', monospace;
            font-size: 16px;
            letter-spacing: 4px;
            display: inline-block;
            color: var(--text);
        }

        .cookie-info {
            background: var(--info-soft);
            border: 1px solid var(--info);
            padding: 10px 14px;
            border-radius: 10px;
            font-size: 12px;
            margin-top: 15px;
            color: var(--text-muted);
        }
        .cookie-info strong { color: var(--info); }

        .divider-links { font-size: .88rem; color: var(--text-muted); }
        .divider-links a { color: var(--primary); font-weight: 600; text-decoration: none; }
        .divider-links a:hover { text-decoration: underline; }

        .section-label {
            font-size: .72rem;
            text-transform: uppercase;
            letter-spacing: .14em;
            color: var(--text-muted);
            font-weight: 600;
            margin: 22px 0 10px;
        }

        #formAlert { border-radius: 10px; font-size: .88rem; }
    </style>
</head>
<body>
    <button type="button" class="theme-toggle" id="themeToggle" title="Toggle light / dark theme" aria-label="Toggle theme">
        <i class="fas fa-moon" id="themeIcon"></i>
    </button>

    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-8 col-lg-6">
                <div class="card">
                    <div class="card-header text-center">
                        <div class="header-icon"><i class="fas fa-user-plus"></i></div>
                        <h3>Student Registration</h3>
                        <small>One device = One student account</small>
                    </div>
                    <div class="card-body">
                        <!-- Device Status -->
                        <div id="deviceStatus" class="device-status <?php echo $is_device_registered ? 'registered' : 'free'; ?>">
                            <?php if ($is_device_registered): ?>
                                <i class="fas fa-times-circle"></i> 
                                <strong>⚠️ This device is already registered.</strong>
                                <br><small>One device can only have ONE student account.</small>
                                <br><small class="text-muted">Device Code: <span class="device-code-display"><?php echo $device_code; ?></span></small>
                            <?php else: ?>
                                <i class="fas fa-check-circle"></i> 
                                <strong>✅ This device is free.</strong>
                                <br><small>You can register a new account.</small>
                            <?php endif; ?>
                        </div>

                        <!-- Cookie Info -->
                        <div class="cookie-info">
                            <i class="fas fa-cookie-bite"></i>
                            <strong>Device Cookie:</strong> 
                            <?php if (!empty($device_code)): ?>
                                Code <span class="device-code-display" style="font-size:13px; letter-spacing:2px;"><?php echo $device_code; ?></span> found in your browser
                            <?php else: ?>
                                No device code found. A new code will be saved in your browser.
                            <?php endif; ?>
                        </div>

                        <form id="registerForm" action="register_process.php" method="POST" enctype="multipart/form-data">
                            <div id="formAlert" class="alert d-none"></div>

                            <div class="section-label">Account</div>
                            <div class="mb-3">
                                <label for="username" class="form-label">Username *</label>
                                <input type="text" class="form-control" id="username" name="username" 
                                       placeholder="Choose a unique username" required>
                            </div>
                            
                            <div class="mb-3">
                                <label for="fullName" class="form-label">Full Name *</label>
                                <input type="text" class="form-control" id="fullName" name="full_name" 
                                       placeholder="Your full name" required>
                            </div>
                            
                            <div class="mb-3">
                                <label for="fatherName" class="form-label">Father Name *</label>
                                <input type="text" class="form-control" id="fatherName" name="father_name"
                                       placeholder="Your father's name" required>
                            </div>

                            <div class="mb-3">
                                <label for="rollNumber" class="form-label">Roll Number *</label>
                                <input type="text" class="form-control" id="rollNumber" name="roll_number" 
                                       placeholder="e.g., 2025-SE-001" required>
                            </div>
                            
                            <div class="mb-3">
                                <label for="email" class="form-label">University Email *</label>
                                <input type="email" class="form-control" id="email" name="email" 
                                       placeholder="your@university.edu" required>
                            </div>
                            
                            <div class="mb-3">
                                <label for="password" class="form-label">Password *</label>
                                <input type="password" class="form-control" id="password" name="password" 
                                       placeholder="Minimum 6 characters" required>
                            </div>
                            
                            <div class="mb-3">
                                <label for="confirmPassword" class="form-label">Confirm Password *</label>
                                <input type="password" class="form-control" id="confirmPassword" name="confirm_password" 
                                       placeholder="Re-enter password" required>
                            </div>

                            <div class="section-label">Academic Details</div>
                            <div class="mb-3">
                                <label for="department" class="form-label">Department *</label>
                                <select class="form-select" id="department" name="department_id" required>
                                    <option value="">Select Department</option>
                                    <?php
                                    $db = getDB();
                                    $result = $db->query("SELECT department_id, department_name FROM departments ORDER BY department_name");
                                    while ($row = $result->fetch_assoc()) {
                                        echo "<option value='{$row['department_id']}'>{$row['department_name']}</option>";
                                    }
                                    ?>
                                </select>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="mb-3">
                                        <label for="batch" class="form-label">Batch *</label>
                                        <select class="form-select" id="batch" name="batch_id" required>
                                            <option value="">Select</option>
                                            <?php
                                            $result = $db->query("SELECT batch_id, batch_year FROM batches ORDER BY batch_year DESC");
                                            while ($row = $result->fetch_assoc()) {
                                                echo "<option value='{$row['batch_id']}'>{$row['batch_year']}</option>";
                                            }
                                            ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="mb-3">
                                        <label for="shift" class="form-label">Shift *</label>
                                        <select class="form-select" id="shift" name="shift" required>
                                            <option value="Morning">Morning</option>
                                            <option value="Evening">Evening</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="mb-3">
                                        <label for="section" class="form-label">Section *</label>
                                        <select class="form-select" id="section" name="section_id" required>
                                            <option value="">Select</option>
                                            <?php
                                            $result = $db->query("SELECT section_id, section_name FROM sections ORDER BY section_name");
                                            while ($row = $result->fetch_assoc()) {
                                                echo "<option value='{$row['section_id']}'>{$row['section_name']}</option>";
                                            }
                                            ?>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div class="section-label">Contact &amp; Device</div>
                            <div class="mb-3">
                                <label for="phone" class="form-label">Phone Number</label>
                                <input type="tel" class="form-control" id="phone" name="phone" 
                                       placeholder="Your phone number (optional)">
                            </div>

                            <div class="mb-3">
                                <label for="profilePic" class="form-label">Passport Size Photo *</label>
                                <input type="file" class="form-control" id="profilePic" name="profile_pic"
                                       accept=".jpg,.jpeg,.png" required>
                                <small class="text-muted">JPG or PNG, clear passport-size photo of yourself.</small>
                            </div>

                            <div class="mb-3">
                                <label for="proofDocument" class="form-label">Proof of Student (Enrollment card / Challan / ID card) *</label>
                                <input type="file" class="form-control" id="proofDocument" name="proof_document"
                                       accept=".jpg,.jpeg,.png,.pdf" required>
                                <small class="text-muted">JPG, PNG or PDF, checked by admin during approval.</small>
                            </div>

                            <div class="mb-3">
                                <div class="cookie-info mb-0">
                                    <i class="fas fa-info-circle"></i>
                                    Your semester is set automatically based on your batch and increases
                                    every semester on its own &mdash; no need to pick it manually.
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label">Device ID (Auto-generated)</label>
                                <input type="text" class="form-control mono" id="deviceId" name="device_id" readonly>
                            </div>
                            
                            <button type="submit" id="registerBtn" class="btn btn-primary w-100" <?php echo $is_device_registered ? 'disabled' : ''; ?>>
                                <?php if ($is_device_registered): ?>
                                    <i class="fas fa-times"></i> Device Already Registered
                                <?php else: ?>
                                    <i class="fas fa-user-plus"></i> Register
                                <?php endif; ?>
                            </button>
                        </form>
                        
                        <div class="text-center mt-3 divider-links">
                            <p>Already have an account? <a href="login.php">Login here</a></p>
                            <p class="mb-0"><a href="../index.php" class="back-link"><i class="fas fa-arrow-left"></i> Back to Home</a></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        // ============================================
        // THEME TOGGLE
        // ============================================
        (function () {
            var root = document.documentElement;
            var toggleBtn = document.getElementById('themeToggle');
            var icon = document.getElementById('themeIcon');

            function applyTheme(theme) {
                root.setAttribute('data-theme', theme);
                icon.className = theme === 'dark' ? 'fas fa-sun' : 'fas fa-moon';
                localStorage.setItem('dashboard-theme', theme);
            }

            var saved = localStorage.getItem('dashboard-theme');
            var prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
            applyTheme(saved || (prefersDark ? 'dark' : 'light'));

            toggleBtn.addEventListener('click', function () {
                var current = root.getAttribute('data-theme');
                applyTheme(current === 'dark' ? 'light' : 'dark');
            });
        })();

        // Generate device ID
        function generateDeviceId() {
            const userAgent = navigator.userAgent;
            const platform = navigator.platform;
            const screenResolution = `${screen.width}x${screen.height}`;
            const timestamp = Date.now();
            const random = Math.random().toString(36).substring(2, 10);
            
            const combined = `${userAgent}|${platform}|${screenResolution}|${timestamp}|${random}`;
            const hash = btoa(combined).substring(0, 32);
            
            document.getElementById('deviceId').value = hash;
            return hash;
        }
        
        // On page load
        $(document).ready(function() {
            generateDeviceId();
        });
        
        // Password validation
        $('#password, #confirmPassword').on('input', function() {
            const password = $('#password').val();
            const confirm = $('#confirmPassword').val();
            
            if (password && confirm) {
                if (password === confirm) {
                    $('#confirmPassword').removeClass('is-invalid').addClass('is-valid');
                } else {
                    $('#confirmPassword').removeClass('is-valid').addClass('is-invalid');
                }
            }
        });
        
        // Form submission
        $('#registerForm').on('submit', function(e) {
            e.preventDefault();
            
            const password = $('#password').val();
            const confirm = $('#confirmPassword').val();
            
            if (password !== confirm) {
                alert('❌ Passwords do not match!');
                return;
            }
            
            if (password.length < 6) {
                alert('❌ Password must be at least 6 characters!');
                return;
            }
            
            $('button[type="submit"]').prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Registering...');
            
            const formData = new FormData(this);

            $.ajax({
                url: $(this).attr('action'),
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        $('#formAlert').removeClass('d-none alert-danger').addClass('alert-success')
                            .html(response.message);
                        setTimeout(() => {
                            window.location.href = 'login.php?registered=1';
                        }, 2000);
                    } else {
                        $('#formAlert').removeClass('d-none alert-success').addClass('alert-danger')
                            .html(response.message);
                        $('button[type="submit"]').prop('disabled', false).html('Register');
                    }
                },
                error: function() {
                    $('#formAlert').removeClass('d-none alert-success').addClass('alert-danger')
                        .html('❌ An error occurred. Please try again.');
                    $('button[type="submit"]').prop('disabled', false).html('Register');
                }
            });
        });
    </script>
</body>
</html>