<?php
session_start();
include '../includes/db.php';

// Only allow logged-in users
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'user') {
    header('Location: ../index.php');
    exit;
}

$exam_id = (int)($_GET['exam_id'] ?? 0);
if ($exam_id <= 0) {
    die("Invalid exam ID.");
}

// Fetch exam details
$stmt = $conn->prepare("SELECT * FROM exams WHERE id = ? AND status = 'active'");
$stmt->bind_param("i", $exam_id);
$stmt->execute();
$exam = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$exam) {
    die("Exam not found or not active.");
}

// Check if the exam has a start time and if it's in the future
if ($exam['start_time'] && strtotime($exam['start_time']) > time()) {
    die("This exam has not yet started. Start time: " . $exam['start_time']);
}

// Check if the user has an active submission
$stmt = $conn->prepare("SELECT * FROM submissions WHERE user_id = ? AND exam_id = ? AND submitted_at IS NULL");
$stmt->bind_param("ii", $_SESSION['user_id'], $exam_id);
$stmt->execute();
$submission = $stmt->get_result()->fetch_assoc();
$stmt->close();

// If there's an active submission, calculate remaining time
$exam_started = $submission !== null;
$remaining_time = $exam['duration'];
if ($exam_started) {
    $start_time = strtotime($submission['start_time']);
    $elapsed_time = time() - $start_time;
    $remaining_time = max(0, $exam['duration'] - $elapsed_time);
    if ($remaining_time <= 0) {
        // Time is up, redirect to submission
        header('Location: submit_exam.php?exam_id=' . $exam_id . '&timeout=1');
        exit;
    }
}

// Fetch questions (only for internal exams)
$questions = [];
if ($exam['exam_type'] === 'internal') {
    $stmt = $conn->prepare("SELECT * FROM questions WHERE exam_id = ?");
    $stmt->bind_param("i", $exam_id);
    $stmt->execute();
    $questions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Take Exam - <?php echo htmlspecialchars($exam['title']); ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <script src="../assets/js/face-api.min.js"></script>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 0;
            background: #f4f4f4;
        }
        nav {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: linear-gradient(to right, #1e3c72, #2a5298);
            padding: 10px 20px;
            color: white;
        }
        nav h1 {
            margin: 0;
            font-size: 24px;
        }
        nav a {
            margin-left: 15px;
            text-decoration: none;
            color: white;
            font-weight: 500;
        }
        nav a:hover {
            text-decoration: underline;
        }
        .logout-btn {
            color: red;
        }
        .container {
            max-width: 1200px;
            margin: 20px auto;
            padding: 20px;
            background: white;
            border-radius: 10px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
            display: flex;
            flex-direction: row;
        }
        .exam-content {
            flex: 3;
            padding-right: 20px;
        }
        .proctoring-panel {
            flex: 1;
            padding: 10px;
            border-left: 1px solid #ddd;
        }
        h2, h3 {
            text-align: center;
            color: #333;
        }
        #timer {
            font-size: 24px;
            font-weight: bold;
            text-align: center;
            margin-bottom: 20px;
            color: #d9534f;
        }
        .question {
            margin-bottom: 20px;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
        }
        label {
            display: block;
            margin: 5px 0;
        }
        input[type="text"], textarea {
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
        #start-exam-btn {
            display: block;
            margin: 20px auto;
            background-color: #28a745;
        }
        #start-exam-btn:hover {
            background-color: #218838;
        }
        #exam-form {
            display: none;
        }
        .exam-started #exam-form {
            display: block;
        }
        .exam-started #start-exam-btn {
            display: none;
        }
        #proctoring-video {
            width: 100%;
            border: 1px solid #ddd;
            border-radius: 5px;
        }
        #proctoring-status {
            margin-top: 10px;
            font-weight: bold;
        }
        #feedback-section {
            margin-top: 20px;
        }
        #feedback {
            width: 100%;
            padding: 8px;
            margin-bottom: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
        }
        .error {
            color: red;
            display: none;
        }
    </style>
</head>
<body>
    <header>
        <nav>
            <h1>Exam Portal</h1>
            <div>
                <a href="dashboard.php">Dashboard</a>
                <a href="logout.php" class="logout-btn">Logout</a>
            </div>
        </nav>
    </header>
    <div class="container">
        <div class="exam-content">
            <h2><?php echo htmlspecialchars($exam['title']); ?></h2>
            <?php if (!$exam_started): ?>
                <button id="start-exam-btn" onclick="startExam()">Begin Exam</button>
            <?php endif; ?>
            <form id="exam-form" method="POST" action="submit_exam.php">
                <input type="hidden" name="exam_id" value="<?php echo $exam_id; ?>">
                <div id="timer"><?php
                    $minutes = floor($remaining_time / 60);
                    $seconds = $remaining_time % 60;
                    echo sprintf("%02d:%02d", $minutes, $seconds);
                ?></div>
                <?php if ($exam['exam_type'] === 'internal'): ?>
                    <?php if (empty($questions)): ?>
                        <p>No questions available for this exam.</p>
                    <?php else: ?>
                        <?php foreach ($questions as $index => $question): ?>
                            <div class="question">
                                <p><strong>Question <?php echo $index + 1; ?>:</strong> <?php echo htmlspecialchars($question['question_text']); ?></p>
                                <?php if ($question['question_type'] === 'multiple_choice' || $question['question_type'] === 'true_false'): ?>
                                    <?php $options = json_decode($question['options'], true); ?>
                                    <?php if ($options): ?>
                                        <?php foreach ($options as $option): ?>
                                            <label>
                                                <input type="radio" name="answers[<?php echo $question['id']; ?>]" value="<?php echo htmlspecialchars($option); ?>" required>
                                                <?php echo htmlspecialchars($option); ?>
                                            </label>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <p>No options available for this question.</p>
                                    <?php endif; ?>
                                <?php elseif ($question['question_type'] === 'short_answer' || $question['question_type'] === 'coding'): ?>
                                    <textarea name="answers[<?php echo $question['id']; ?>]" rows="4" required></textarea>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        <div id="feedback-section">
                            <h3>Feedback</h3>
                            <textarea id="feedback" name="feedback" rows="3" placeholder="Please provide your feedback about the exam (minimum 25 characters)" required></textarea>
                            <p id="feedback-error" class="error">Feedback must be at least 25 characters long.</p>
                        </div>
                        <button type="submit" id="submit-btn">Submit Exam</button>
                    <?php endif; ?>
                <?php else: ?>
                    <p>This is an external exam. Please visit the following link to take the exam:</p>
                    <a href="<?php echo htmlspecialchars($exam['link']); ?>" target="_blank"><?php echo htmlspecialchars($exam['link']); ?></a>
                <?php endif; ?>
            </form>
        </div>
        <div class="proctoring-panel">
            <h3>Proctoring</h3>
            <video id="proctoring-video" autoplay playsinline></video>
            <div id="proctoring-status">Proctoring not started</div>
        </div>
    </div>
    <footer>
        <p>© 2025 Exam Portal. All rights reserved.</p>
    </footer>

    <script>
        let examStarted = <?php echo $exam_started ? 'true' : 'false'; ?>;
        let duration = <?php echo $remaining_time; ?>;
        let timerInterval;
        let stream = null;

        // Load face-api.js models
        Promise.all([
            faceapi.nets.tinyFaceDetector.loadFromUri('../assets/models')
        ]).then(() => {
            console.log('Face detection models loaded');
        }).catch(err => {
            console.error('Failed to load face detection models:', err);
        });

        async function startProctoring() {
            try {
                // Access webcam and microphone
                stream = await navigator.mediaDevices.getUserMedia({ video: true, audio: true });
                const video = document.getElementById('proctoring-video');
                video.srcObject = stream;
                document.getElementById('proctoring-status').textContent = 'Proctoring active';

                // Start face detection
                setInterval(async () => {
                    const detections = await faceapi.detectAllFaces(video, new faceapi.TinyFaceDetectorOptions());
                    if (detections.length > 1) {
                        logProctoringEvent('multiple_faces', `Detected ${detections.length} faces in video`);
                        alert('Warning: Multiple faces detected! This action has been logged.');
                    } else if (detections.length === 0) {
                        logProctoringEvent('no_face', 'No face detected in video');
                        alert('Warning: No face detected! Please ensure you are visible.');
                    }
                }, 5000);

                // Start audio monitoring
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
                    if (average > 50) { // Adjust threshold as needed
                        logProctoringEvent('loud_noise', `Detected loud noise (level: ${average})`);
                        alert('Warning: Loud noise detected! This action has been logged.');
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
                document.getElementById('proctoring-status').textContent = 'Proctoring stopped';
            }
        }

        function startTimer() {
            let timer = duration;
            let minutes, seconds;
            const display = document.getElementById('timer');

            timerInterval = setInterval(function () {
                minutes = parseInt(timer / 60, 10);
                seconds = parseInt(timer % 60, 10);

                minutes = minutes < 10 ? "0" + minutes : minutes;
                seconds = seconds < 10 ? "0" + seconds : seconds;

                display.textContent = minutes + ":" + seconds;

                if (--timer < 0) {
                    clearInterval(timerInterval);
                    if (confirm("Time is up! The exam will be submitted automatically. Proceed?")) {
                        document.getElementById('exam-form').submit();
                    } else {
                        logProctoringEvent('timer_expired_without_submission', 'User did not submit after timer expired');
                        stopProctoring();
                    }
                }
            }, 1000);
        }

        function startExam() {
            if (confirm("Are you ready to start the exam? Once started, the timer will begin, and proctoring will be enabled.")) {
                fetch('start_exam.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'exam_id=<?php echo $exam_id; ?>'
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        examStarted = true;
                        document.querySelector('.container').classList.add('exam-started');
                        startTimer();
                        startProctoring();
                        logProctoringEvent('exam_start', 'Exam started');
                        document.documentElement.requestFullscreen();
                    } else {
                        alert('Failed to start the exam: ' + data.error);
                    }
                })
                .catch(error => {
                    console.error('Error starting exam:', error);
                    alert('An error occurred while starting the exam.');
                });
            }
        }

        if (examStarted) {
            startTimer();
            startProctoring();
            document.documentElement.requestFullscreen();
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

        // Proctoring: Detect tab switching
        document.addEventListener('visibilitychange', function () {
            if (document.hidden) {
                alert("Warning: Tab switching detected! This action has been logged.");
                logProctoringEvent('tab_switch', 'User switched tabs');
            }
        });

        // Proctoring: Detect exit full-screen
        document.addEventListener('fullscreenchange', function () {
            if (!document.fullscreenElement && examStarted) {
                alert("Warning: You must remain in full-screen mode during the exam!");
                logProctoringEvent('exit_fullscreen', 'User exited full-screen mode');
                document.documentElement.requestFullscreen();
            }
        });

        // Feedback validation
        document.getElementById('exam-form').addEventListener('submit', function (e) {
            const feedback = document.getElementById('feedback').value;
            const feedbackError = document.getElementById('feedback-error');
            if (feedback.length < 25) {
                feedbackError.style.display = 'block';
                e.preventDefault();
            } else {
                feedbackError.style.display = 'none';
                stopProctoring();
            }
        });
    </script>
</body>
</html>