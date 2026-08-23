<?php
// viewer/login.php - Login for VC / Dean / HOD (view-only accounts, created by Admin)
require_once '../config.php';

if (isset($_SESSION['viewer_id'])) {
    redirect('dashboard.php');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Viewer Login - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #123C6D, #D97706);
            min-height: 100vh;
            display: flex;
            align-items: center;
            font-family: 'Segoe UI', sans-serif;
        }
        .card { border-radius: 16px; border: none; box-shadow: 0 20px 50px rgba(0,0,0,0.25); }
        .card-header { background:#123C6D; color:#fff; border-radius:16px 16px 0 0; text-align:center; padding:25px; }
        .btn-primary { background:#123C6D; border:none; }
        .btn-primary:hover { background:#0d2d51; }
        .btn-go-back {
            border: 1px solid #123C6D;
            color: #123C6D;
            background: transparent;
            font-weight: 600;
        }
        .btn-go-back:hover { background: #123C6D; color: #fff; }
    </style>
</head>
<body>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-5">
                <div class="card">
                    <div class="card-header">
                        <i class="fas fa-user-shield fa-2x mb-2"></i>
                        <h4>VC / Dean / HOD Login</h4>
                        <small>One login - the right dashboard opens automatically for your role</small>
                    </div>
                    <div class="card-body p-4">
                        <div id="formAlert" class="alert d-none"></div>
                        <form id="viewerLoginForm">
                            <div class="mb-3">
                                <label class="form-label">Username</label>
                                <input type="text" class="form-control" name="username" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Password</label>
                                <input type="password" class="form-control" name="password" required>
                            </div>
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="fas fa-sign-in-alt"></i> Login
                            </button>
                            <button type="button" id="goBackBtn" class="btn btn-go-back w-100 mt-2">
                                <i class="fas fa-arrow-left"></i> Go Back
                            </button>
                        </form>
                        <p class="text-center text-muted mt-3 mb-0" style="font-size:.85rem;">
                            Accounts are created by the Admin. Contact admin if you don't have login details.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        $('#viewerLoginForm').on('submit', function (e) {
            e.preventDefault();
            $.ajax({
                url: 'login_process.php',
                type: 'POST',
                data: $(this).serialize(),
                dataType: 'json',
                success: function (response) {
                    if (response.success) {
                        window.location.href = response.redirect || 'dashboard.php';
                    } else {
                        $('#formAlert').removeClass('d-none alert-success').addClass('alert-danger').html(response.message);
                    }
                },
                error: function () {
                    $('#formAlert').removeClass('d-none alert-success').addClass('alert-danger').html('An error occurred. Please try again.');
                }
            });
        });

        $('#goBackBtn').on('click', function () {
            if (document.referrer && document.referrer.indexOf(window.location.host) !== -1) {
                window.history.back();
            } else {
                window.location.href = '../index.php';
            }
        });
    </script>
</body>
</html>