<?php
// student/camera_test.php - Complete Camera Test with Debug
require_once '../config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'student') {
    redirect('../index.php');
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Camera Test - <?php echo APP_NAME; ?></title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { 
            background: linear-gradient(160deg, #111827 0%, #1e1b4b 100%); 
            color: white; 
            font-family: Arial, sans-serif; 
            padding: 20px; 
            min-height: 100vh;
        }
        .container { max-width: 500px; margin: 0 auto; }
        h2 { text-align: center; margin-bottom: 20px; color: #6366f1; }
        .video-wrapper {
            background: #000;
            border-radius: 15px;
            overflow: hidden;
            border: 3px solid #6366f1;
            margin: 15px 0;
            position: relative;
            min-height: 300px;
        }
        video {
            width: 100%;
            display: block;
            background: #000;
            min-height: 300px;
            object-fit: cover;
        }
        .video-placeholder {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            text-align: center;
            color: #666;
            pointer-events: none;
        }
        .video-placeholder i { font-size: 50px; display: block; margin-bottom: 10px; }
        .status {
            padding: 12px 20px;
            border-radius: 10px;
            margin: 10px 0;
            text-align: center;
            font-weight: 500;
        }
        .status.success { background: #22c55e; color: white; }
        .status.error { background: #f43f5e; color: white; }
        .status.info { background: #8b5cf6; color: white; }
        .status.loading { background: #f59e0b; color: #1e293b; }
        .btn-group {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            justify-content: center;
            margin: 15px 0;
        }
        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            min-width: 120px;
        }
        .btn:active { transform: scale(0.95); }
        .btn-back { background: #6366f1; color: white; }
        .btn-front { background: #8b5cf6; color: white; }
        .btn-stop { background: #f43f5e; color: white; }
        .btn-home { background: #f59e0b; color: #1e293b; }
        .btn-scanner { background: #0ea5e9; color: white; }
        .btn-manual { background: #f43f5e; color: white; }
        .btn-refresh { background: #14b8a6; color: white; }
        .btn:hover { opacity: 0.85; transform: translateY(-2px); }
        .debug-box {
            background: rgba(255,255,255,0.1);
            padding: 15px;
            border-radius: 10px;
            margin-top: 15px;
            font-size: 13px;
            font-family: monospace;
            max-height: 200px;
            overflow-y: auto;
        }
        .debug-box p { margin: 3px 0; }
        .debug-box .green { color: #22c55e; }
        .debug-box .red { color: #f43f5e; }
        .debug-box .yellow { color: #f59e0b; }
        .permission-box {
            background: rgba(255,255,255,0.1);
            padding: 20px;
            border-radius: 10px;
            text-align: center;
            margin: 10px 0;
        }
        .permission-box .icon { font-size: 40px; margin-bottom: 10px; }
        .permission-box .btn { margin-top: 10px; }
        @media (max-width: 576px) {
            .btn { padding: 10px 15px; font-size: 14px; min-width: 80px; }
            video { min-height: 200px; }
            .video-wrapper { min-height: 200px; }
        }
    </style>
</head>
<body>
    <div class="container">
        <h2>📷 Camera Test & Debug</h2>
        
        <div class="video-wrapper">
            <video id="video" autoplay playsinline></video>
            <div class="video-placeholder" id="placeholder">
                <i>📷</i>
                <p>Camera preview will appear here</p>
            </div>
        </div>
        
        <div id="status" class="status info">Click a button below to test camera</div>
        
        <div class="btn-group">
            <button class="btn btn-back" onclick="startCamera('environment')">📷 Back</button>
            <button class="btn btn-front" onclick="startCamera('user')">🤳 Front</button>
            <button class="btn btn-stop" onclick="stopCamera()">⏹️ Stop</button>
            <button class="btn btn-refresh" onclick="refreshCamera()">🔄 Refresh</button>
        </div>
        
        <div class="btn-group">
            <button class="btn btn-scanner" onclick="location.href='scan_qr_simple.php'">📱 QR Scanner</button>
            <button class="btn btn-manual" onclick="location.href='manual_entry.php'">⌨️ Manual Entry</button>
            <button class="btn btn-home" onclick="location.href='dashboard.php'">🏠 Dashboard</button>
        </div>
        
        <!-- Permission Request Box -->
        <div class="permission-box" id="permissionBox" style="display:none;">
            <div class="icon">🔒</div>
            <h4>Camera Permission Required</h4>
            <p>Please allow camera access to use QR scanning.</p>
            <button class="btn btn-back" onclick="requestPermission()">📷 Allow Camera</button>
        </div>
        
        <!-- Debug Info -->
        <div class="debug-box" id="debugBox">
            <p class="yellow">🔍 Debug Information:</p>
            <p id="debugStatus">Waiting for action...</p>
        </div>
    </div>

    <script>
        let stream = null;
        const video = document.getElementById('video');
        const status = document.getElementById('status');
        const placeholder = document.getElementById('placeholder');
        const debugStatus = document.getElementById('debugStatus');
        const permissionBox = document.getElementById('permissionBox');

        function logDebug(msg, type = 'info') {
            const colors = {
                success: 'green',
                error: 'red',
                info: 'yellow'
            };
            debugStatus.innerHTML += `<br><span class="${colors[type] || 'yellow'}">${msg}</span>`;
            debugStatus.scrollTop = debugStatus.scrollHeight;
            console.log(msg);
        }

        function setStatus(msg, type = 'info') {
            status.className = `status ${type}`;
            status.textContent = msg;
            logDebug(`Status: ${msg}`, type);
        }

        function hidePlaceholder() {
            placeholder.style.display = 'none';
        }

        function showPlaceholder() {
            placeholder.style.display = 'block';
        }

        function requestPermission() {
            permissionBox.style.display = 'none';
            setStatus('Requesting camera permission...', 'loading');
            logDebug('Requesting camera permission...', 'info');
            
            navigator.mediaDevices.getUserMedia({ video: true, audio: false })
                .then(stream => {
                    stream.getTracks().forEach(t => t.stop());
                    setStatus('✅ Camera permission granted!', 'success');
                    logDebug('✅ Permission granted!', 'success');
                    setTimeout(() => startCamera('environment'), 500);
                })
                .catch(err => {
                    setStatus('❌ Permission denied: ' + err.message, 'error');
                    logDebug('❌ Permission denied: ' + err.message, 'error');
                    permissionBox.style.display = 'block';
                });
        }

        function startCamera(facing) {
            stopCamera();
            setStatus('Starting camera (' + facing + ')...', 'loading');
            logDebug('Starting camera with facing: ' + facing, 'info');
            showPlaceholder();

            // Check if mediaDevices is supported
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                setStatus('❌ Camera API not supported on this browser', 'error');
                logDebug('❌ getUserMedia not supported', 'error');
                return;
            }

            const constraints = {
                video: {
                    facingMode: facing,
                    width: { ideal: 640 },
                    height: { ideal: 480 }
                },
                audio: false
            };

            logDebug('Constraints: ' + JSON.stringify(constraints), 'info');

            navigator.mediaDevices.getUserMedia(constraints)
                .then(s => {
                    stream = s;
                    video.srcObject = s;
                    video.play();
                    hidePlaceholder();
                    setStatus('✅ Camera working! (' + facing + ')', 'success');
                    logDebug('✅ Camera started successfully!', 'success');
                    
                    // Get camera info
                    const track = stream.getVideoTracks()[0];
                    if (track) {
                        const settings = track.getSettings();
                        logDebug('📷 Camera: ' + track.label, 'info');
                        logDebug('📐 Resolution: ' + settings.width + 'x' + settings.height, 'info');
                        logDebug('🎯 Facing: ' + (settings.facingMode || 'unknown'), 'info');
                    }
                })
                .catch(err => {
                    console.error('Camera error:', err);
                    setStatus('❌ Error: ' + err.message, 'error');
                    logDebug('❌ Error: ' + err.message, 'error');
                    showPlaceholder();
                    
                    // Try fallback without facing mode
                    if (facing === 'environment' || facing === 'user') {
                        logDebug('Trying fallback without facing mode...', 'info');
                        navigator.mediaDevices.getUserMedia({ video: true, audio: false })
                            .then(s => {
                                stream = s;
                                video.srcObject = s;
                                video.play();
                                hidePlaceholder();
                                setStatus('✅ Camera working (fallback)', 'success');
                                logDebug('✅ Fallback camera started!', 'success');
                            })
                            .catch(err2 => {
                                setStatus('❌ No camera found: ' + err2.message, 'error');
                                logDebug('❌ Fallback failed: ' + err2.message, 'error');
                                permissionBox.style.display = 'block';
                            });
                    }
                });
        }

        function stopCamera() {
            if (stream) {
                stream.getTracks().forEach(t => t.stop());
                stream = null;
                video.srcObject = null;
                showPlaceholder();
                setStatus('Camera stopped', 'info');
                logDebug('Camera stopped', 'info');
            }
        }

        function refreshCamera() {
            stopCamera();
            setTimeout(() => startCamera('environment'), 500);
        }

        // Check if camera is available on load
        function checkCameraSupport() {
            logDebug('🔍 Checking camera support...', 'info');
            
            if (!navigator.mediaDevices) {
                setStatus('❌ MediaDevices API not available', 'error');
                logDebug('❌ navigator.mediaDevices not found', 'error');
                permissionBox.style.display = 'block';
                return;
            }
            
            if (!navigator.mediaDevices.enumerateDevices) {
                setStatus('❌ enumerateDevices not available', 'error');
                logDebug('❌ enumerateDevices not found', 'error');
                return;
            }
            
            // List all devices
            navigator.mediaDevices.enumerateDevices()
                .then(devices => {
                    const cameras = devices.filter(d => d.kind === 'videoinput');
                    logDebug('📷 Found ' + cameras.length + ' camera(s):', 'info');
                    cameras.forEach((cam, i) => {
                        logDebug('  ' + (i+1) + '. ' + (cam.label || 'Unnamed Camera'), 'info');
                    });
                    
                    if (cameras.length === 0) {
                        setStatus('⚠️ No cameras detected', 'error');
                        logDebug('⚠️ No cameras found on this device', 'error');
                        permissionBox.style.display = 'block';
                    } else {
                        setStatus('✅ ' + cameras.length + ' camera(s) detected. Click a button to start.', 'info');
                        logDebug('✅ ' + cameras.length + ' camera(s) available', 'success');
                    }
                })
                .catch(err => {
                    logDebug('❌ enumerateDevices error: ' + err.message, 'error');
                });
        }

        // Auto-start on load
        setTimeout(() => {
            checkCameraSupport();
            // Auto-start back camera after 1 second
            setTimeout(() => startCamera('environment'), 1500);
        }, 500);

        // Clean up
        window.addEventListener('beforeunload', stopCamera);
    </script>
<?php include '../includes/floating_chatbot.php'; ?>
</body>
</html>