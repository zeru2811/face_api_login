<?php
session_start();
require 'db_config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    $faceData = $input['face_data'];
    
    // Get all users' face data for comparison
    $stmt = $pdo->query("SELECT id, username, face_data FROM users");
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $matchedUser = null;
    $minDistance = PHP_FLOAT_MAX;
    $threshold = 0.6; // Adjust this threshold based on your needs
    
    foreach ($users as $user) {
        $storedFaceData = json_decode($user['face_data'], true);
        
        // Verify both arrays have same length
        if (count($faceData) !== count($storedFaceData)) {
            continue;
        }
        
        // Calculate Euclidean distance between face descriptors
        $distance = 0;
        for ($i = 0; $i < count($faceData); $i++) {
            $distance += pow($faceData[$i] - $storedFaceData[$i], 2);
        }
        $distance = sqrt($distance);
        
        if ($distance < $threshold && $distance < $minDistance) {
            $minDistance = $distance;
            $matchedUser = $user;
        }
    }
    
    header('Content-Type: application/json');
    if ($matchedUser) {
        $_SESSION['user_id'] = $matchedUser['id'];
        $_SESSION['username'] = $matchedUser['username'];
        echo json_encode([
            'success' => true, 
            'username' => $matchedUser['username'],
            'distance' => $minDistance
        ]);
    } else {
        echo json_encode([
            'success' => false, 
            'message' => 'No matching user found.',
            'nearest_distance' => $minDistance
        ]);
    }
    exit;
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Face Login</title>
    <script src="https://cdn.jsdelivr.net/npm/face-api.js@0.22.2/dist/face-api.min.js"></script>
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 800px;
            margin: 0 auto;
            padding: 20px;
        }
        .container {
            position: relative;
            width: 640px;
            height: 480px;
            margin: 20px auto;
            border: 2px solid #ddd;
            border-radius: 8px;
            overflow: hidden;
        }
        #video, #canvas {
            position: absolute;
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        #video {
            transform: scaleX(-1); /* Mirror effect */
            z-index: 1;
        }
        #canvas {
            transform: scaleX(-1); /* Mirror effect */
            z-index: 2;
        }
        #loginBtn {
            display: block;
            width: 200px;
            margin: 20px auto;
            padding: 12px;
            background-color: #4CAF50;
            color: white;
            border: none;
            border-radius: 4px;
            font-size: 16px;
            cursor: pointer;
        }
        #loginBtn:disabled {
            background-color: #cccccc;
            cursor: not-allowed;
        }
        #loginStatus {
            text-align: center;
            margin: 20px 0;
            padding: 10px;
            border-radius: 4px;
        }
        .success {
            background-color: #dff0d8;
            color: #3c763d;
        }
        .error {
            background-color: #f2dede;
            color: #a94442;
        }
        .links {
            text-align: center;
            margin-top: 20px;
        }
    </style>
</head>
<body>
    <h1>Face Login _ Test</h1>
    <div class="container">
        <video id="video" width="640" height="480" autoplay muted playsinline></video>
        <canvas id="canvas" width="640" height="480"></canvas>
    </div>
    <button id="loginBtn">Login with Face</button>
    <div id="loginStatus"></div>
    
    <div class="links">
        <p>Don't have an account? <a href="register.php">Register here</a></p>
        <p>Or <a href="traditional_login.php">login with username/password</a></p>
    </div>

    <script>
        // Configuration
        const MODEL_URL = './models';// Change to CDN if needed: 'https://justadudewhohacks.github.io/face-api.js/models'
        let modelsLoaded = false;
        let videoStream = null;

        // DOM Elements
        const video = document.getElementById('video');
        const canvas = document.getElementById('canvas');
        const loginBtn = document.getElementById('loginBtn');
        const loginStatus = document.getElementById('loginStatus');

        // Load models with error handling
        async function loadModels() {
            try {
                loginStatus.textContent = "Loading face recognition models...";
                loginStatus.className = "";
                
                await Promise.all([
                    faceapi.nets.tinyFaceDetector.loadFromUri(MODEL_URL),
                    faceapi.nets.faceLandmark68Net.loadFromUri(MODEL_URL),
                    faceapi.nets.faceRecognitionNet.loadFromUri(MODEL_URL)
                ]);
                
                modelsLoaded = true;
                loginStatus.textContent = "Models loaded. Ready for face detection.";
                loginStatus.className = "success";
                loginBtn.disabled = false;
                
            } catch (error) {
                console.error("Model loading error:", error);
                loginStatus.textContent = "Failed to load models. Please refresh the page.";
                loginStatus.className = "error";
            }
        }

        // Start video stream with error handling
        async function startVideo() {
            try {
                const constraints = {
                    video: { 
                        width: { ideal: 640 },
                        height: { ideal: 480 },
                        facingMode: 'user'
                    },
                    audio: false
                };
                
                videoStream = await navigator.mediaDevices.getUserMedia(constraints);
                video.srcObject = videoStream;
            } catch (error) {
                console.error("Camera error:", error);
                loginStatus.textContent = "Could not access camera. Please enable permissions.";
                loginStatus.className = "error";
                loginBtn.disabled = true;
            }
        }

        // Handle login
        async function handleLogin() {
            if (!modelsLoaded) {
                loginStatus.textContent = "Models not ready yet. Please wait...";
                loginStatus.className = "error";
                return;
            }
            
            loginBtn.disabled = true;
            loginStatus.textContent = "Detecting face...";
            loginStatus.className = "";
            
            try {
                // Detect face with landmarks and descriptor
                const detection = await faceapi.detectSingleFace(
                    video, 
                    new faceapi.TinyFaceDetectorOptions()
                ).withFaceLandmarks().withFaceDescriptor();
                
                if (!detection) {
                    throw new Error("No face detected");
                }
                
                // Draw detection
                faceapi.draw.drawDetections(canvas, detection);
                faceapi.draw.drawFaceLandmarks(canvas, detection);
                
                loginStatus.textContent = "Authenticating...";
                
                // Send to server
                const response = await fetch('login.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ 
                        face_data: Array.from(detection.descriptor) 
                    })
                });
                
                const result = await response.json();
                
                if (result.success) {
                    loginStatus.textContent = `Welcome ${result.username}! Redirecting...`;
                    loginStatus.className = "success";
                    setTimeout(() => {
                        window.location.href = 'dashboard.php';
                    }, 1500);
                } else {
                    loginStatus.textContent = result.message || "Authentication failed. Distance: " + result.nearest_distance.toFixed(4);
                    loginStatus.className = "error";
                }
                
            } catch (error) {
                console.error("Login error:", error);
                loginStatus.textContent = error.message || "Login failed. Please try again.";
                loginStatus.className = "error";
            } finally {
                loginBtn.disabled = false;
            }
        }

        // Initialize
        async function init() {
            loginBtn.disabled = true;
            await loadModels();
            await startVideo();
            
            // Set up event listeners
            loginBtn.addEventListener('click', handleLogin);
            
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