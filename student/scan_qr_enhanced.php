<?php
// student/scan_qr_enhanced.php - Enhanced QR Scanner for Mobile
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
    <title>QR Scanner - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/theme.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <!-- Using a different QR library that works better on mobile -->
    <script src="https://unpkg.com/html5-qrcode"></script>
    <style>
        body {
            background: #000;
            color: white;
            min-height: 100vh;
        }
        .navbar {
            background: rgba(0,0,0,0.9) !important;
        }
        .navbar-brand, .navbar .btn-light {
            color: #fff !important;
        }
        .scanner-container {
            position: relative;
            width: 100%;
            max-width: 500px;
            margin: 0 auto;
            background: #000;
            border-radius: 15px;
            overflow: hidden;
            min-height: 400px;
        }
        #reader {
            width: 100%;
            min-height: 400px;
            background: #000;
        }
        #reader video {
            width: 100% !important;
            height: auto !important;
            min-height: 400px;
            object-fit: cover;
        }
        #reader .html5-qrcode-element {
            display: none !important;
        }
        .scan-frame {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 220px;
            height: 220px;
            border: 3px solid #00ff00;
            border-radius: 15px;
            box-shadow: 0 0 50px rgba(0,255,0,0.2);
            animation: pulse 2s ease-in-out infinite;
            pointer-events: none;
        }
        @keyframes pulse {
            0%, 100% { box-shadow: 0 0 50px rgba(0,255,0,0.2); }
            50% { box-shadow: 0 0 100px rgba(0,255,0,0.4); }
        }
        .scan-frame .corner {
            position: absolute;
            width: 25px;
            height: 25px;
            border-color: #00ff00;
            border-style: solid;
            border-width: 0;
        }
        .scan-frame .corner-tl { top: -3px; left: -3px; border-top-width: 4px; border-left-width: 4px; border-radius: 5px 0 0 0; }
        .scan-frame .corner-tr { top: -3px; right: -3px; border-top-width: 4px; border-right-width: 4px; border-radius: 0 5px 0 0; }
        .scan-frame .corner-bl { bottom: -3px; left: -3px; border-bottom-width: 4px; border-left-width: 4px; border-radius: 0 0 0 5px; }
        .scan-frame .corner-br { bottom: -3px; right: -3px; border-bottom-width: 4px; border-right-width: 4px; border-radius: 0 0 5px 0; }
        .scan-line {
            position: absolute;
            top: 20%;
            left: 10%;
            right: 10%;
            height: 2px;
            background: linear-gradient(to right, transparent, #00ff00, transparent);
            animation: scanLine 2s ease-in-out infinite;
            box-shadow: 0 0 20px rgba(0,255,0,0.5);
            pointer-events: none;
        }
        @keyframes scanLine {
            0% { top: 20%; opacity: 0; }
            50% { top: 80%; opacity: 1; }
            100% { top: 20%; opacity: 0; }
        }
        .controls {
            position: fixed;
            bottom: 30px;
            left: 0;
            right: 0;
            z-index: 100;
            display: flex;
            justify-content: center;
            gap: 10px;
            padding: 0 15px;
            flex-wrap: wrap;
        }
        .controls .btn {
            padding: 12px 20px;
            border-radius: 50px;
            font-weight: 600;
            min-width: 90px;
            border: none;
            box-shadow: 0 4px 15px rgba(0,0,0,0.3);
        }
        .btn-start {
            background: linear-gradient(135deg, #059669, #22c55e);
            color: white;
        }
        .btn-stop {
            background: linear-gradient(135deg, #f43f5e, #be123c);
            color: white;
        }
        .btn-switch {
            background: linear-gradient(135deg, #8b5cf6, #a29bfe);
            color: white;
        }
        .btn-manual {
            background: linear-gradient(135deg, #fbbf24, #f39c12);
            color: #1e293b;
        }
        .status {
            position: fixed;
            top: 80px;
            left: 50%;
            transform: translateX(-50%);
            z-index: 100;
            padding: 10px 20px;
            border-radius: 10px;
            background: rgba(0,0,0,0.85);
            color: white;
            max-width: 90%;
            text-align: center;
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,0.1);
        }
        .status.success { border-color: #059669; color: #059669; }
        .status.error { border-color: #f43f5e; color: #f43f5e; }
        .status.info { border-color: #8b5cf6; color: #8b5cf6; }
        .result-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.9);
            z-index: 200;
            display: none;
            justify-content: center;
            align-items: center;
            backdrop-filter: blur(10px);
        }
        .result-overlay.show { display: flex; }
        .result-card {
            background: white;
            padding: 30px;
            border-radius: 20px;
            max-width: 400px;
            width: 90%;
            text-align: center;
            color: #1e293b;
            animation: slideUp 0.5s ease;
        }
        @keyframes slideUp {
            from { transform: translateY(50px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }
        .result-card .icon { font-size: 50px; margin-bottom: 10px; }
        .result-card .icon.success { color: #059669; }
        .result-card .icon.error { color: #f43f5e; }
        .result-card .details {
            background: #f8f9fa;
            padding: 12px;
            border-radius: 10px;
            margin: 12px 0;
            text-align: left;
        }
        .permission-banner {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.9);
            z-index: 50;
            display: none;
            justify-content: center;
            align-items: center;
            flex-direction: column;
            padding: 30px;
        }
        .permission-banner.show { display: flex; }
        .permission-banner .icon { font-size: 60px; color: #fbbf24; margin-bottom: 15px; }
        .permission-banner .btn { margin-top: 15px; padding: 12px 30px; }
        @media (max-width: 576px) {
            #reader { min-height: 300px; }
            #reader video { min-height: 300px; }
            .scan-frame { width: 170px; height: 170px; }
            .controls .btn { padding: 10px 15px; font-size: 13px; min-width: 70px; }
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark fixed-top">
        <div class="container">
            <a class="navbar-brand" href="#"><i class="fas fa-qrcode"></i> QR Scanner</a>
            <a href="dashboard.php" class="btn btn-light btn-sm">Back</a>
        </div>
    </nav>

    <div id="status" class="status info">
        <i class="fas fa-info-circle"></i> Tap "Start Camera" to begin
    </div>

    <div class="container mt-5 pt-4">
        <div class="row justify-content-center">
            <div class="col-12">
                <div class="scanner-container" style="position:relative;">
                    <div id="reader"></div>
                    <div class="scan-frame">
                        <div class="corner corner-tl"></div>
                        <div class="corner corner-tr"></div>
                        <div class="corner corner-bl"></div>
                        <div class="corner corner-br"></div>
                    </div>
                    <div class="scan-line"></div>
                </div>
            </div>
        </div>
    </div>

    <div class="controls">
        <button id="startBtn" class="btn btn-start" onclick="startScanner()">
            <i class="fas fa-play"></i> Start
        </button>
        <button id="stopBtn" class="btn btn-stop d-none" onclick="stopScanner()">
            <i class="fas fa-stop"></i> Stop
        </button>
        <button id="switchBtn" class="btn btn-switch d-none" onclick="switchCamera()">
            <i class="fas fa-sync"></i> Switch
        </button>
        <a href="entry_fast.php" class="btn btn-manual">
            <i class="fas fa-keyboard"></i> Manual Entry
        </a>
    </div>

    <div class="permission-banner" id="permissionBanner">
        <div class="icon"><i class="fas fa-camera"></i></div>
        <h4>Camera Access Required</h4>
        <p class="text-muted text-center">Please allow camera access to scan QR codes</p>
        <button onclick="requestPermission()" class="btn btn-primary btn-lg">
            <i class="fas fa-camera"></i> Allow Camera
        </button>
        <br>
        <a href="entry_fast.php" class="btn btn-warning">
            <i class="fas fa-keyboard"></i> Or Use Manual Entry
        </a>
    </div>

    <div class="result-overlay" id="resultOverlay">
        <div class="result-card">
            <div id="resultIcon" class="icon success"><i class="fas fa-check-circle"></i></div>
            <h4 id="resultTitle">Success!</h4>
            <div id="resultDetails" class="details"></div>
            <button onclick="closeResult()" class="btn btn-primary w-100">OK</button>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        let html5QrCode = null;
        let isScanning = false;
        let isProcessing = false;
        let cameras = [];
        let currentCameraIndex = 0;
        let autoStarted = false;

        function setStatus(message, type = 'info') {
            const el = document.getElementById('status');
            el.className = `status ${type}`;
            el.innerHTML = message;
        }

        function requestPermission() {
            document.getElementById('permissionBanner').classList.remove('show');
            setStatus('Requesting camera permission...', 'info');
            
            navigator.mediaDevices.getUserMedia({ video: true, audio: false })
                .then(stream => {
                    stream.getTracks().forEach(t => t.stop());
                    setStatus('✅ Permission granted! Starting...', 'success');
                    setTimeout(startScanner, 500);
                })
                .catch(err => {
                    setStatus('❌ Permission denied. Use Manual Entry.', 'error');
                    document.getElementById('permissionBanner').classList.add('show');
                });
        }

        function startScanner() {
            if (isScanning) {
                setStatus('Already scanning', 'info');
                return;
            }

            document.getElementById('startBtn').classList.add('d-none');
            document.getElementById('stopBtn').classList.remove('d-none');
            document.getElementById('permissionBanner').classList.remove('show');
            
            setStatus('Starting camera...', 'info');

            // Clear previous reader
            if (html5QrCode) {
                try {
                    html5QrCode.clear();
                } catch(e) {}
                html5QrCode = null;
            }

            html5QrCode = new Html5Qrcode("reader");
            
            const config = {
                fps: 15,
                qrbox: { width: 220, height: 220 },
                aspectRatio: 1.0
            };

            // Try with back camera first
            html5QrCode.start(
                { facingMode: "environment" },
                config,
                onScanSuccess,
                onScanError
            ).then(() => {
                isScanning = true;
                setStatus('✅ Camera ready! Point at QR code.', 'success');
                document.getElementById('switchBtn').classList.remove('d-none');
            }).catch(err => {
                console.error('Camera error:', err);
                // Try with any camera
                html5QrCode.start(
                    { facingMode: "user" },
                    config,
                    onScanSuccess,
                    onScanError
                ).then(() => {
                    isScanning = true;
                    setStatus('✅ Camera ready! (front camera)', 'success');
                    document.getElementById('switchBtn').classList.remove('d-none');
                }).catch(err2 => {
                    console.error('All camera attempts failed:', err2);
                    setStatus('❌ Camera error. Use Manual Entry.', 'error');
                    document.getElementById('startBtn').classList.remove('d-none');
                    document.getElementById('stopBtn').classList.add('d-none');
                    document.getElementById('permissionBanner').classList.add('show');
                });
            });
        }

        function stopScanner() {
            if (html5QrCode && isScanning) {
                html5QrCode.stop().then(() => {
                    isScanning = false;
                    document.getElementById('startBtn').classList.remove('d-none');
                    document.getElementById('stopBtn').classList.add('d-none');
                    document.getElementById('switchBtn').classList.add('d-none');
                    setStatus('Camera stopped.', 'info');
                }).catch(err => {
                    console.error('Stop error:', err);
                });
            }
        }

        function switchCamera() {
            if (!isScanning) {
                setStatus('Start camera first to switch', 'info');
                return;
            }

            // Stop and restart with different camera
            stopScanner();
            setTimeout(() => {
                // Toggle between environment and user
                const facing = document.getElementById('switchBtn').dataset.facing || 'environment';
                const newFacing = facing === 'environment' ? 'user' : 'environment';
                document.getElementById('switchBtn').dataset.facing = newFacing;
                
                html5QrCode = new Html5Qrcode("reader");
                const config = {
                    fps: 15,
                    qrbox: { width: 220, height: 220 },
                    aspectRatio: 1.0
                };
                
                html5QrCode.start(
                    { facingMode: newFacing },
                    config,
                    onScanSuccess,
                    onScanError
                ).then(() => {
                    isScanning = true;
                    setStatus(`✅ Switched to ${newFacing} camera`, 'success');
                }).catch(err => {
                    setStatus('Failed to switch camera', 'error');
                });
            }, 500);
        }

        function onScanSuccess(decodedText) {
            if (isProcessing) return;
            isProcessing = true;

            console.log('QR detected:', decodedText);
            
            if (navigator.vibrate) {
                navigator.vibrate(300);
            }

            // Play beep
            try {
                const audioContext = new (window.AudioContext || window.webkitAudioContext)();
                const oscillator = audioContext.createOscillator();
                const gainNode = audioContext.createGain();
                oscillator.connect(gainNode);
                gainNode.connect(audioContext.destination);
                oscillator.frequency.value = 880;
                gainNode.gain.value = 0.3;
                oscillator.start();
                setTimeout(() => oscillator.stop(), 200);
            } catch(e) {}

            // Stop scanning temporarily
            if (html5QrCode && isScanning) {
                html5QrCode.pause();
            }

            processQRCode(decodedText);
        }

        function onScanError(errorMessage) {
            // Silent
        }

        function processQRCode(qrData) {
            setStatus('Processing QR code...', 'info');

            const parts = qrData.split('|');
            if (parts.length < 2) {
                setStatus('Invalid QR code format', 'error');
                isProcessing = false;
                if (html5QrCode && isScanning) {
                    html5QrCode.resume();
                }
                return;
            }

            const sessionId = parts[0];
            // parts[1] is now a rotating QR token (Feature 1) rather than a raw
            // timestamp - the server validates its freshness (and the local
            // network match) authoritatively, since a client-side clock can't
            // be trusted for that.
            const qrToken = parts[1];

            fetch('save_attendance.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ session_id: sessionId, qr_token: qrToken })
            })
            .then(response => response.json())
            .then(data => {
                isProcessing = false;
                if (data.success) {
                    showResult(true, data);
                } else {
                    setStatus('❌ ' + data.message, 'error');
                    if (html5QrCode && isScanning) {
                        html5QrCode.resume();
                    }
                }
            })
            .catch(() => {
                isProcessing = false;
                setStatus('Network error. Try again.', 'error');
                if (html5QrCode && isScanning) {
                    html5QrCode.resume();
                }
            });
        }

        function showResult(success, data) {
            const overlay = document.getElementById('resultOverlay');
            const icon = document.getElementById('resultIcon');
            const title = document.getElementById('resultTitle');
            const details = document.getElementById('resultDetails');

            if (success) {
                icon.className = 'icon success';
                icon.innerHTML = '<i class="fas fa-check-circle"></i>';
                title.textContent = '✅ Attendance Recorded!';
                details.innerHTML = `
                    <p><strong>Subject:</strong> ${data.subject || 'N/A'}</p>
                    <p><strong>Teacher:</strong> ${data.teacher || 'N/A'}</p>
                    <p><strong>Time:</strong> ${data.time || new Date().toLocaleTimeString()}</p>
                    <p><strong>Status:</strong> <span class="badge bg-success">Present</span></p>
                `;
            } else {
                icon.className = 'icon error';
                icon.innerHTML = '<i class="fas fa-times-circle"></i>';
                title.textContent = '❌ Failed';
                details.innerHTML = `<p>${data.message || 'Unknown error'}</p>`;
            }

            overlay.classList.add('show');
            if (success) {
                setTimeout(() => {
                    closeResult();
                    window.location.href = 'dashboard.php?attendance=success';
                }, 3000);
            }
        }

        function closeResult() {
            document.getElementById('resultOverlay').classList.remove('show');
            isProcessing = false;
            if (html5QrCode && isScanning) {
                html5QrCode.resume();
            }
        }

        // Initialize
        function init() {
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                setStatus('📱 Camera not supported. Use Manual Entry.', 'error');
                document.getElementById('startBtn').disabled = true;
                document.getElementById('permissionBanner').classList.add('show');
                document.getElementById('permissionBanner').querySelector('h4').textContent = 'Camera Not Supported';
                document.getElementById('permissionBanner').querySelector('p').textContent = 'Your browser does not support camera. Use Manual Entry instead.';
                return;
            }

            // Auto-start after delay
            setTimeout(() => {
                if (!autoStarted) {
                    autoStarted = true;
                    startScanner();
                }
            }, 1500);
        }

        // Clean up
        window.addEventListener('beforeunload', function() {
            if (html5QrCode && isScanning) {
                html5QrCode.stop();
            }
        });

        init();
    </script>
<?php include '../includes/floating_chatbot.php'; ?>
</body>
</html>