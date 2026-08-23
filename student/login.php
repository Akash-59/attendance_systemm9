<?php
// student/login.php - SIMPLIFIED: No IP check
require_once '../config.php';

if (isset($_SESSION['user_id']) && $_SESSION['user_type'] === 'student') {
    redirect('dashboard.php');
}

// Check if device cookie exists
$device_cookie = $_COOKIE['device_fingerprint'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Student Login - <?php echo APP_NAME; ?></title>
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
            display: flex;
            align-items: center;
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

        .back-link {
            color: var(--text-muted);
            font-size: .85rem;
            text-decoration: none;
        }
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

        .form-label { font-size: .82rem; font-weight: 600; color: var(--text-muted); text-transform: uppercase; letter-spacing: .04em; }
        .form-control {
            border-radius: 10px;
            padding: 12px 15px;
            border: 1.5px solid var(--border);
            background: var(--surface-alt);
            color: var(--text);
        }
        .form-control:focus {
            border-color: var(--primary);
            background: var(--surface);
            box-shadow: 0 0 0 0.2rem rgba(30, 58, 109, 0.15);
            color: var(--text);
        }
        .form-control::placeholder { color: var(--text-muted); opacity: .7; }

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
        .btn-primary:disabled { opacity: .75; transform: none; }

        .form-check-input:checked {
            background-color: var(--primary);
            border-color: var(--primary);
        }
        .form-check-label { font-size: .88rem; color: var(--text-muted); }

        /* ---------- Device info panel ---------- */
        .device-info {
            background: var(--surface-alt);
            border: 1px solid var(--border);
            padding: 14px 16px;
            border-radius: 14px;
            font-size: 12px;
            color: var(--text-muted);
        }
        .device-info .di-title {
            font-size: .78rem;
            font-weight: 600;
            color: var(--text);
        }
        .fingerprint-box {
            background: var(--info-soft);
            border: 1px solid var(--info);
            color: var(--text);
            padding: 8px 12px;
            border-radius: 8px;
            font-size: 11px;
            margin-top: 10px;
            word-break: break-all;
        }
        .cookie-status {
            padding: 4px 11px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 600;
            display: inline-block;
        }
        .cookie-status.exists { background: var(--success-soft); color: var(--success); border: 1px solid var(--success); }
        .cookie-status.not-exists { background: var(--danger-soft); color: var(--danger); border: 1px solid var(--danger); }
        .device-type {
            background: var(--surface);
            border: 1px solid var(--border);
            color: var(--text-muted);
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 11px;
        }

        .divider-links { font-size: .88rem; color: var(--text-muted); }
        .divider-links a { color: var(--primary); font-weight: 600; text-decoration: none; }
        .divider-links a:hover { text-decoration: underline; }

        #formAlert { border-radius: 10px; font-size: .88rem; }
    </style>
</head>
<body>
    <button type="button" class="theme-toggle" id="themeToggle" title="Toggle light / dark theme" aria-label="Toggle theme">
        <i class="fas fa-moon" id="themeIcon"></i>
    </button>

    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-6 col-lg-5">
                <div class="card">
                    <div class="card-header text-center">
                        <div class="header-icon"><i class="fas fa-user-graduate"></i></div>
                        <h3>Student Login</h3>
                        <small>Secure device-based authentication</small>
                    </div>
                    <div class="card-body">
                        <?php if (isset($_GET['registered'])): ?>
                        <div class="alert alert-info">
                            <i class="fas fa-clock"></i>
                            Registration submitted! Your account is <strong>pending admin approval</strong>.
                            You'll be able to login once an admin approves your account.
                        </div>
                        <?php endif; ?>
                        <div id="formAlert" class="alert d-none"></div>
                        
                        <!-- Device Info Display -->
                        <div class="device-info">
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="di-title"><i class="fas fa-info-circle"></i> Device Status</span>
                                <span id="deviceStatus" class="cookie-status <?php echo !empty($device_cookie) ? 'exists' : 'not-exists'; ?>">
                                    <?php echo !empty($device_cookie) ? '✅ Known Device' : '⚠️ New Device'; ?>
                                </span>
                            </div>
                            <div class="mt-2">
                                <span class="device-type" id="deviceType">Detecting...</span>
                            </div>
                            <div class="fingerprint-box mono">
                                <strong>Device ID:</strong> <span id="deviceIdDisplay"><?php echo !empty($device_cookie) ? substr($device_cookie, 0, 32) : 'Generating...'; ?></span>
                            </div>
                        </div>
                        
                        <form id="loginForm" action="login_process.php" method="POST">
                            <div class="mb-3 mt-4">
                                <label for="username" class="form-label">Email or Username</label>
                                <input type="text" class="form-control" id="username" name="username" 
                                       placeholder="Enter email or username" required>
                            </div>
                            
                            <div class="mb-3">
                                <label for="password" class="form-label">Password</label>
                                <input type="password" class="form-control" id="password" name="password" 
                                       placeholder="Enter your password" required>
                            </div>
                            
                            <div class="mb-3 form-check">
                                <input type="checkbox" class="form-check-input" id="rememberDevice" name="remember_device" checked>
                                <label class="form-check-label" for="rememberDevice">Remember this device (cookie)</label>
                            </div>
                            
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="fas fa-sign-in-alt"></i> Login
                            </button>
                        </form>
                        
                        <div class="text-center mt-3 divider-links">
                            <p>Don't have an account? <a href="register.php">Register here</a></p>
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

        // ============================================
        // GENERATE DEVICE FINGERPRINT
        // ============================================
        
        function generateDeviceFingerprint() {
            const components = [
                navigator.userAgent,
                navigator.platform,
                navigator.language,
                screen.width + 'x' + screen.height,
                screen.colorDepth,
                new Date().getTimezoneOffset(),
                navigator.hardwareConcurrency || 'unknown',
                navigator.deviceMemory || 'unknown'
            ];
            
            // Get WebGL info
            try {
                const canvas = document.createElement('canvas');
                const gl = canvas.getContext('webgl') || canvas.getContext('experimental-webgl');
                if (gl) {
                    const debugInfo = gl.getExtension('WEBGL_debug_renderer_info');
                    if (debugInfo) {
                        components.push(gl.getParameter(debugInfo.UNMASKED_VENDOR_WEBGL));
                        components.push(gl.getParameter(debugInfo.UNMASKED_RENDERER_WEBGL));
                    }
                }
            } catch(e) {}
            
            // Get Canvas fingerprint
            try {
                const canvas = document.createElement('canvas');
                canvas.width = 200;
                canvas.height = 50;
                const ctx = canvas.getContext('2d');
                ctx.textBaseline = 'top';
                ctx.font = '14px Arial';
                ctx.fillStyle = '#f60';
                ctx.fillRect(0, 0, 200, 50);
                ctx.fillStyle = '#069';
                ctx.fillText('Device Fingerprint', 10, 15);
                components.push(canvas.toDataURL().substring(0, 50));
            } catch(e) {}
            
            // Generate hash
            const combined = components.join('|');
            let hash = 0;
            for (let i = 0; i < combined.length; i++) {
                const char = combined.charCodeAt(i);
                hash = ((hash << 5) - hash) + char;
                hash = hash & hash;
            }
            return Math.abs(hash).toString(16).padStart(8, '0') + 
                   Math.abs(hash * 7).toString(16).padStart(8, '0');
        }
        
        // ============================================
        // DETECT DEVICE TYPE
        // ============================================
        
        function detectDeviceType() {
            const ua = navigator.userAgent;
            if (/Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini|Mobile/i.test(ua)) {
                if (/iPad|Android(?!.*Mobile)/i.test(ua)) {
                    return 'Tablet';
                }
                return 'Mobile Phone';
            }
            return 'Desktop';
        }
        
        // ============================================
        // GET COOKIE
        // ============================================
        
        function getCookie(name) {
            const value = '; ' + document.cookie;
            const parts = value.split('; ' + name + '=');
            if (parts.length === 2) {
                return parts.pop().split(';').shift();
            }
            return null;
        }
        
        // ============================================
        // INITIALIZE
        // ============================================
        
        function initDeviceFingerprint() {
            // Check for existing cookie
            let deviceId = getCookie('device_fingerprint');
            const isNewDevice = !deviceId;
            
            if (isNewDevice) {
                deviceId = generateDeviceFingerprint();
            }
            
            // Display device ID
            document.getElementById('deviceIdDisplay').textContent = deviceId.substring(0, 32);
            
            // Detect device type
            const deviceType = detectDeviceType();
            document.getElementById('deviceType').textContent = deviceType;
            
            // Update status
            const statusEl = document.getElementById('deviceStatus');
            if (!isNewDevice) {
                statusEl.className = 'cookie-status exists';
                statusEl.textContent = '✅ Known Device (Cookie)';
            } else {
                statusEl.className = 'cookie-status not-exists';
                statusEl.textContent = '⚠️ New Device (Cookie created)';
            }
            
            // Add hidden fields to form
            const form = document.getElementById('loginForm');
            
            // Device ID
            let input1 = document.createElement('input');
            input1.type = 'hidden';
            input1.name = 'device_id';
            input1.value = deviceId;
            form.appendChild(input1);
            
            // Device type
            let input2 = document.createElement('input');
            input2.type = 'hidden';
            input2.name = 'device_type';
            input2.value = deviceType;
            form.appendChild(input2);
            
            // Cookie exists
            let input3 = document.createElement('input');
            input3.type = 'hidden';
            input3.name = 'cookie_exists';
            input3.value = isNewDevice ? '0' : '1';
            form.appendChild(input3);
        }
        
        // ============================================
        // FORM SUBMISSION
        // ============================================
        
        $('#loginForm').on('submit', function(e) {
            e.preventDefault();
            
            $('#formAlert').addClass('d-none');
            $('button[type="submit"]').prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Logging in...');
            
            $.ajax({
                url: $(this).attr('action'),
                type: 'POST',
                data: $(this).serialize(),
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        $('#formAlert').removeClass('d-none alert-danger').addClass('alert-success')
                            .text(response.message);
                        
                        if (response.redirect) {
                            setTimeout(function() {
                                window.location.href = response.redirect;
                            }, 1500);
                        }
                    } else {
                        $('#formAlert').removeClass('d-none alert-success').addClass('alert-danger')
                            .text(response.message);
                        $('button[type="submit"]').prop('disabled', false).html('Login');
                    }
                },
                error: function() {
                    $('#formAlert').removeClass('d-none alert-success').addClass('alert-danger')
                        .text('An error occurred. Please try again.');
                    $('button[type="submit"]').prop('disabled', false).html('Login');
                }
            });
        });
        
        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            initDeviceFingerprint();
        });
    </script>
</body>
</html>