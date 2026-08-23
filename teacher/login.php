<?php
// teacher/login.php - Teacher Login Page
require_once '../config.php';

if (isset($_SESSION['user_id']) && $_SESSION['user_type'] === 'teacher') {
    redirect('dashboard.php');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teacher Login - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/login.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500;600&display=swap" rel="stylesheet">
    <style>
        :root,
        [data-theme="light"] {
            --bg: #F5F7F6;
            --bg-grad-1: #EEF6F1;
            --bg-grad-2: #F7F5EE;
            --surface: #FFFFFF;
            --surface-alt: #EEF3F0;
            --border: #E1E8E4;
            --text: #17241E;
            --text-muted: #5C6B63;
            --primary: #1E6B4F;
            --primary-2: #2E8C68;
            --accent: #B1802F;
            --accent-soft: #F3E7CE;
            --shadow: 0 10px 30px rgba(23, 36, 30, 0.08);
            --shadow-lg: 0 20px 55px rgba(23, 36, 30, 0.18);
            --shadow-sm: 0 2px 8px rgba(23, 36, 30, 0.05);
        }
        [data-theme="dark"] {
            --bg: #0C1512;
            --bg-grad-1: #0F1C17;
            --bg-grad-2: #10171F;
            --surface: #151F1A;
            --surface-alt: #1C2922;
            --border: #2A3B33;
            --text: #E7EFEA;
            --text-muted: #9CAFA5;
            --primary: #4FAE83;
            --primary-2: #6FC49E;
            --accent: #D9B370;
            --accent-soft: #372A16;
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
            box-shadow: 0 0 0 0.2rem rgba(30, 107, 79, 0.15);
            color: var(--text);
        }
        .form-control::placeholder { color: var(--text-muted); opacity: .7; }
        .form-text, small.text-muted { color: var(--text-muted) !important; font-size: .78rem; }

        .btn-success {
            border-radius: 10px;
            padding: 12px;
            font-weight: 600;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-2) 100%);
            border: none;
        }
        .btn-success:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 22px rgba(30, 107, 79, 0.3);
        }

        .back-link { color: var(--text-muted); font-size: .85rem; text-decoration: none; }
        .back-link:hover { color: var(--primary); }

        #formAlert { border-radius: 10px; font-size: .88rem; }
    </style>
</head>
<body>
    <button type="button" class="theme-toggle" id="themeToggle" title="Toggle light / dark theme" aria-label="Toggle theme">
        <i class="fas fa-moon" id="themeIcon"></i>
    </button>

    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-6 col-lg-4">
                <div class="card mt-5">
                    <div class="card-header text-center">
                        <div class="header-icon"><i class="fas fa-chalkboard-teacher"></i></div>
                        <h3>Teacher Login</h3>
                        <small>Use your email or username</small>
                    </div>
                    <div class="card-body">
                        <form id="loginForm" action="login_process.php" method="POST">
                            <div id="formAlert" class="alert d-none"></div>
                            
                            <div class="mb-3">
                                <label for="username" class="form-label">Email or Username</label>
                                <input type="text" class="form-control" id="username" name="username" 
                                       placeholder="Enter email or username" required>
                                <small class="text-muted">Try: teacher@university.edu or teacher</small>
                            </div>
                            
                            <div class="mb-3">
                                <label for="password" class="form-label">Password</label>
                                <input type="password" class="form-control" id="password" name="password" 
                                       placeholder="Enter your password" required>
                                <small class="text-muted">Default password: admin123</small>
                            </div>
                            
                            <button type="submit" class="btn btn-success w-100">
                                <i class="fas fa-sign-in-alt"></i> Login
                            </button>
                        </form>
                        
                        <div class="text-center mt-3">
                            <p class="mb-0"><a href="../index.php" class="back-link"><i class="fas fa-arrow-left"></i> Back to Home</a></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/login.js"></script>
    <script>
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
    </script>
</body>
</html>