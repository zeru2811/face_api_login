<?php
require 'db_config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'];
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $faceData = $_POST['face_data'];
    
    // Validate inputs
    if (empty($username) || empty($password) || empty($faceData)) {
        echo json_encode(['success' => false, 'message' => 'All fields are required']);
        exit;
    }
    
    // Check if username exists
    $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
    $stmt->execute([$username]);
    if ($stmt->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Username already exists']);
        exit;
    }
    
    // Insert new user
    $stmt = $pdo->prepare("INSERT INTO users (username, password, face_data) VALUES (?, ?, ?)");
    if ($stmt->execute([$username, $password, $faceData])) {
        echo json_encode(['success' => true, 'message' => 'Registration successful!']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Registration failed']);
    }
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Face Registration</title>
    <script src="https://cdn.jsdelivr.net/npm/face-api.js@0.22.2/dist/face-api.min.js"></script>
    <style>
        body {
            font-family: 'Arial', sans-serif;
            background-color: #f5f5f5;
            margin: 0;
            padding: 20px;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
        }
        .registration-container {
            background-color: white;
            border-radius: 10px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            padding: 30px;
            width: 100%;
            max-width: 600px;
        }
        h1 {
            color: #333;
            text-align: center;
            margin-bottom: 30px;
        }
        .form-group {
            margin-bottom: 20px;
        }
        label {
            display: block;
            margin-bottom: 8px;
            font-weight: bold;
            color: #555;
        }
        input[type="text"],
        input[type="password"] {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 16px;
            box-sizing: border-box;
        }
        .video-container {
            position: relative;
            width: 100%;
            height: 450px;
            margin: 20px 0;
            border: 2px dashed #ccc;
            border-radius: 5px;
            overflow: hidden;
            background-color: #000;
        }
        #video {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transform: scaleX(-1); /* Mirror effect */
        }
        #canvas {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            transform: scaleX(-1); /* Mirror effect */
        }
        .button-group {
            display: flex;
            justify-content: space-between;
            margin-top: 20px;
            gap: 10px;
        }
        button {
            flex: 1;
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 5px;
            cursor: pointer;
            font-size: 16px;
            transition: all 0.3s;
        }
        #captureBtn {
            background-color: #2196F3;
        }
        #captureBtn:hover {
            background-color: #0b7dda;
        }
        #registerBtn {
            background-color: #4CAF50;
        }
        #registerBtn:hover {
            background-color: #45a049;
        }
        #registerBtn:disabled {
            background-color: #cccccc;
            cursor: not-allowed;
        }
        .status-message {
            margin-top: 15px;
            padding: 10px;
            border-radius: 5px;
            text-align: center;
            display: none;
        }
        .success {
            background-color: #dff0d8;
            color: #3c763d;
            display: block;
        }
        .error {
            background-color: #f2dede;
            color: #a94442;
            display: block;
        }
        .loading {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid rgba(255,255,255,.3);
            border-radius: 50%;
            border-top-color: #fff;
            animation: spin 1s ease-in-out infinite;
            margin-right: 10px;
        }
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
    </style>
</head>
<body>
    <div class="registration-container">
        <h1>Face Registration</h1>
        <form id="registerForm">
            <div class="form-group">
                <label for="username">Username:</label>
                <input type="text" id="username" name="username" required>
            </div>
            <div class="form-group">
                <label for="password">Password:</label>
                <input type="password" id="password" name="password" required>
            </div>
            <div class="video-container">
                <video id="video" width="600" height="450" autoplay muted playsinline></video>
                <canvas id="canvas" width="600" height="450"></canvas>
            </div>
            <div class="button-group">
                <button type="button" id="captureBtn">Capture Face</button>
                <button type="submit" id="registerBtn" disabled>Register</button>
            </div>
            <input type="hidden" name="face_data" id="faceData">
            <div id="statusMessage" class="status-message"></div>
        </form>
    </div>

    <script>
        // Configuration
        const MODEL_URL = 'https://justadudewhohacks.github.io/face-api.js/models'; // Change to CDN if needed: 'https://justadudewhohacks.github.io/face-api.js/models'
        const VIDEO_SIZE = { width: 600, height: 450 };
        let faceDescriptor = null;
        let videoStream = null;
        let modelsLoaded = false;

        // DOM Elements
        const video = document.getElementById('video');
        const canvas = document.getElementById('canvas');
        const captureBtn = document.getElementById('captureBtn');
        const registerBtn = document.getElementById('registerBtn');
        const registerForm = document.getElementById('registerForm');
        const faceDataInput = document.getElementById('faceData');
        const statusMessage = document.getElementById('statusMessage');

        // Load face recognition models
        async function loadModels() {
            showStatus('Loading face recognition models...', 'success');
            
            try {
                // Load required models
                await faceapi.nets.tinyFaceDetector.loadFromUri(MODEL_URL);
                await faceapi.nets.faceLandmark68Net.loadFromUri(MODEL_URL);
                await faceapi.nets.faceRecognitionNet.loadFromUri(MODEL_URL);
                
                modelsLoaded = true;
                showStatus('Models loaded successfully! Ready to capture face.', 'success');
                return true;
            } catch (error) {
                console.error('Error loading models:', error);
                showStatus('Failed to load face recognition models', 'error');
                return false;
            }
        }

        // Start camera stream
        async function startVideo() {
            showStatus('Starting camera...', 'success');
            
            try {
                const constraints = {
                    video: {
                        width: { ideal: VIDEO_SIZE.width },
                        height: { ideal: VIDEO_SIZE.height },
                        facingMode: 'user'
                    },
                    audio: false
                };

                videoStream = await navigator.mediaDevices.getUserMedia(constraints);
                video.srcObject = videoStream;
                showStatus('Camera ready', 'success');
            } catch (error) {
                console.error('Camera error:', error);
                let message = 'Camera access denied';
                if (error.name === 'NotFoundError') {
                    message = 'No camera found';
                } else if (error.name === 'NotAllowedError') {
                    message = 'Camera permission denied. Please allow access.';
                }
                showStatus(message, 'error');
                return false;
            }
            return true;
        }

        // Capture face data
        async function captureFace() {
            if (!modelsLoaded) {
                showStatus('Models not loaded yet. Please wait...', 'error');
                return;
            }
            
            showStatus('Detecting face...', 'success');
            captureBtn.disabled = true;
            
            try {
                // Detect face with landmarks and descriptor
                const detection = await faceapi.detectSingleFace(
                    video, 
                    new faceapi.TinyFaceDetectorOptions()
                ).withFaceLandmarks().withFaceDescriptor();
                
                if (detection) {
                    // Draw face landmarks
                    faceapi.matchDimensions(canvas, VIDEO_SIZE);
                    faceapi.draw.drawDetections(canvas, detection);
                    faceapi.draw.drawFaceLandmarks(canvas, detection);
                    
                    // Store face descriptor
                    faceDescriptor = detection.descriptor;
                    faceDataInput.value = JSON.stringify(Array.from(faceDescriptor));
                    
                    // Enable registration
                    registerBtn.disabled = false;
                    showStatus('Face captured successfully!', 'success');
                } else {
                    showStatus('No face detected. Please try again.', 'error');
                }
            } catch (error) {
                console.error('Face detection error:', error);
                showStatus('Error detecting face: ' + error.message, 'error');
            } finally {
                captureBtn.disabled = false;
            }
        }

        // Handle form submission
        async function handleSubmit(e) {
            e.preventDefault();
            
            if (!faceDescriptor) {
                showStatus('Please capture your face first', 'error');
                return;
            }
            
            const username = document.getElementById('username').value;
            const password = document.getElementById('password').value;
            
            if (!username || !password) {
                showStatus('Please fill in all fields', 'error');
                return;
            }
            
            showStatus('Registering...', 'success');
            registerBtn.disabled = true;
            registerBtn.innerHTML = '<span class="loading"></span> Processing...';
            
            try {
                const formData = new FormData(registerForm);
                const response = await fetch('register.php', {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.success) {
                    showStatus(result.message, 'success');
                    // Stop camera stream
                    if (videoStream) {
                        videoStream.getTracks().forEach(track => track.stop());
                    }
                    // Redirect to login after delay
                    setTimeout(() => {
                        window.location.href = 'login.php';
                    }, 2000);
                } else {
                    showStatus(result.message, 'error');
                    registerBtn.disabled = false;
                    registerBtn.innerHTML = 'Register';
                }
            } catch (error) {
                console.error('Registration error:', error);
                showStatus('Registration failed. Please try again.', 'error');
                registerBtn.disabled = false;
                registerBtn.innerHTML = 'Register';
            }
        }

        // Show status message
        function showStatus(message, type) {
            statusMessage.textContent = message;
            statusMessage.className = `status-message ${type}`;
            
            // Auto-hide success messages after 5 seconds
            if (type === 'success' && !message.includes('Detecting')) {
                setTimeout(() => {
                    statusMessage.style.display = 'none';
                }, 5000);
            }
        }

        // Initialize the application
        async function init() {
            // First load models
            await loadModels();
            
            // Then start camera
            await startVideo();
            
            // Set up event listeners
            captureBtn.addEventListener('click', captureFace);
            registerForm.addEventListener('submit', handleSubmit);
            
            // Clean up on page exit
            window.addEventListener('beforeunload', () => {
                if (videoStream) {
                    videoStream.getTracks().forEach(track => track.stop());
                }
            });
        }

        // Start the application
        document.addEventListener('DOMContentLoaded', init);
    </script>
</body>
</html>