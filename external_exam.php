<?php
session_start();
include '../includes/db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'user') {
    header('Location: ../index.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$exam_id = isset($_GET['exam_id']) ? (int)$_GET['exam_id'] : 0;

// Fetch exam details
$stmt = $conn->prepare("SELECT title, duration, link AS external_link FROM exams WHERE id = ? AND exam_type = 'external'");
$stmt->bind_param("i", $exam_id);
$stmt->execute();
$exam = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$exam || empty($exam['external_link'])) {
    header('Location: dashboard.php');
    exit;
}

// Check if the user has an active submission
$stmt = $conn->prepare("SELECT * FROM submissions WHERE user_id = ? AND exam_id = ? AND submitted_at IS NULL");
$stmt->bind_param("ii", $user_id, $exam_id);
$stmt->execute();
$submission = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$submission) {
    // Create a new submission record
    $stmt = $conn->prepare("INSERT INTO submissions (user_id, exam_id, start_time) VALUES (?, ?, NOW())");
    $stmt->bind_param("ii", $user_id, $exam_id);
    $stmt->execute();
    $stmt->close();
}

$_SESSION['proctoring_exam_id'] = $exam_id;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $feedback = $_POST['feedback'] ?? '';
    if (strlen($feedback) < 25) {
        $error = "Feedback must be at least 25 characters long.";
    } else {
        // Update submission
        $stmt = $conn->prepare("UPDATE submissions SET submitted_at = NOW(), feedback = ? WHERE user_id = ? AND exam_id = ? AND submitted_at IS NULL");
        $stmt->bind_param("sii", $feedback, $user_id, $exam_id);
        $stmt->execute();
        $stmt->close();

        header('Location: dashboard.php?success=External exam submitted successfully');
        exit;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>External Exam - Exam Portal</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <script src="../assets/js/face-api.min.js"></script>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 0;
            background: #f4f4f4;
        }
        .container {
            max-width: 1200px;
            margin: 20px auto;
            padding: 20px;
            background: white;
            border-radius: 10px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }
        h2 {
            text-align: center;
        }
        #timer {
            font-size: 24px;
            font-weight: bold;
            text-align: center;
            margin-bottom: 20px;
            color: #d9534f;
        }
        .exam-frame {
            width: 100%;
            height: 500px;
            border: 1px solid #ddd;
            border-radius: 5px;
            margin-bottom: 20px;
        }
        .error {
            color: red;
        }
        textarea {
            width: 100%;
            padding: 8px;
            margin-bottom: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
        }
        button {
            padding: 10px 20px;
            background-color: #007bff;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
        }
        button:hover {
            background-color: #0056b3;
        }
        #webcam {
            margin-top: 20px;
        }
        #webcam video {
            width: 100%;
            border: 1px solid #ddd;
            border-radius: 5px;
        }
        .proctoring-message {
            display: none;
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background: white;
            padding: 20px;
            border: 1px solid #ddd;
            border-radius: 5px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }
        .backdrop {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
        }
    </style>
</head>
<body>
    <div class="container">
        <h2><?php echo htmlspecialchars($exam['title']); ?></h2>
        <div id="timer"></div>

        <?php if (isset($error)): ?>
            <p class="error"><?php echo htmlspecialchars($error); ?></p>
        <?php endif; ?>

        <iframe src="<?php echo htmlspecialchars($exam['external_link']); ?>" class="exam-frame" sandbox="allow-same-origin allow-scripts allow-forms" title="External Exam Content"></iframe>

        <form id="examForm" method="POST">
            <div class="question">
                <h4>Feedback</h4>
                <textarea name="feedback" id="feedback" rows="3" placeholder="Please provide your feedback about the exam (minimum 25 characters)" required></textarea>
                <p id="feedbackError" class="error" style="display: none;">Feedback must be at least 25 characters long.</p>
            </div>

            <div class="button-container">
                <button type="submit" id="submitBtn">Submit Exam</button>
            </div>
        </form>

        <div id="webcam"><video id="proctoring-video" autoplay playsinline></video></div>
        <div id="proctoring-message" class="proctoring-message">
            <p>Warning: Suspicious activity detected!</p>
            <button onclick="closeProctoringMessage()">OK</button>
        </div>
        <div class="backdrop"></div>
    </div>

    <script>
        let stream = null;
        let duration = <?php echo $exam['duration']; ?>;

        // Full-screen mode
        document.addEventListener('DOMContentLoaded', () => {
            document.documentElement.requestFullscreen().catch(err => {
                console.error('Error attempting to enable full-screen mode:', err);
            });
            startProctoring();
        });

        // Timer
        let timeLeft = duration;
        const timerElement = document.getElementById('timer');
        function updateTimer() {
            const hours = Math.floor(timeLeft / 3600);
            const minutes = Math.floor((timeLeft % 3600) / 60);
            const seconds = timeLeft % 60;
            timerElement.textContent = `Time Left: ${hours}h ${minutes}m ${seconds}s`;
            if (timeLeft <= 0) {
                document.getElementById('examForm').submit();
            } else {
                timeLeft--;
                setTimeout(updateTimer, 1000);
            }
        }
        updateTimer();

        // Feedback validation
        document.getElementById('examForm').addEventListener('submit', (e) => {
            const feedback = document.getElementById('feedback').value;
            const feedbackError = document.getElementById('feedbackError');
            const submitBtn = document.getElementById('submitBtn');
            if (feedback.length < 25) {
                feedbackError.style.display = 'block';
                e.preventDefault();
            } else {
                feedbackError.style.display = 'none';
                stopProctoring();
            }
        });

        // Proctoring
        async function startProctoring() {
            try {
                stream = await navigator.mediaDevices.getUserMedia({ video: true, audio: true });
                const video = document.getElementById('proctoring-video');
                video.srcObject = stream;

                // Face detection
                Promise.all([
                    faceapi.nets.tinyFaceDetector.loadFromUri('../assets/models')
                ]).then(() => {
                    setInterval(async () => {
                        const detections = await faceapi.detectAllFaces(video, new faceapi.TinyFaceDetectorOptions());
                        if (detections.length > 1) {
                            logProctoringEvent('multiple_faces', `Detected ${detections.length} faces in video`);
                            showProctoringMessage('Multiple faces detected!');
                        } else if (detections.length === 0) {
                            logProctoringEvent('no_face', 'No face detected in video');
                            showProctoringMessage('No face detected!');
                        }
                    }, 5000);
                });

                // Audio monitoring
                const audioContext = new (window.AudioContext || window.webkitAudioContext)();
                const analyser = audioContext.createAnalyser();
                const microphone = audioContext.createMediaStreamSource(stream);
                microphone.connect(analyser);
                analyser.fftSize = 256;
                const bufferLength = analyser.frequencyBinCount;
                const dataArray = new Uint8Array(bufferLength);

                setInterval(() => {
                    analyser.getByteFrequencyData(dataArray);
                    const average = dataArray.reduce((a, b) => a + b) / bufferLength;
                    if (average > 50) {
                        logProctoringEvent('loud_noise', `Detected loud noise (level: ${average})`);
                        showProctoringMessage('Loud noise detected!');
                    }
                }, 1000);
            } catch (err) {
                console.error('Proctoring setup failed:', err);
                alert('Failed to start proctoring: ' + err.message);
            }
        }

        function stopProctoring() {
            if (stream) {
                stream.getTracks().forEach(track => track.stop());
            }
        }

        function logProctoringEvent(eventType, details = '') {
            fetch('log_proctoring.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `exam_id=<?php echo $exam_id; ?>&event_type=${eventType}&event_details=${encodeURIComponent(details)}`
            })
            .then(response => response.json())
            .then(data => {
                if (!data.success) {
                    console.error('Failed to log proctoring event:', data.error);
                }
            })
            .catch(error => {
                console.error('Error logging proctoring event:', error);
            });
        }

        function showProctoringMessage(message) {
            const messageDiv = document.getElementById('proctoring-message');
            messageDiv.querySelector('p').textContent = `Warning: ${message}`;
            messageDiv.style.display = 'block';
            document.querySelector('.backdrop').style.display = 'block';
        }

        function closeProctoringMessage() {
            document.getElementById('proctoring-message').style.display = 'none';
            document.querySelector('.backdrop').style.display = 'none';
        }

        // Proctoring: Detect tab switching
        document.addEventListener('visibilitychange', function () {
            if (document.hidden) {
                logProctoringEvent('tab_switch', 'User switched tabs');
                showProctoringMessage('Tab switching detected!');
            }
        });

        // Proctoring: Detect exit full-screen
        document.addEventListener('fullscreenchange', function () {
            if (!document.fullscreenElement) {
                logProctoringEvent('exit_fullscreen', 'User exited full-screen mode');
                showProctoringMessage('You must remain in full-screen mode!');
                document.documentElement.requestFullscreen();
            }
        });
    </script>
</body>
</html>