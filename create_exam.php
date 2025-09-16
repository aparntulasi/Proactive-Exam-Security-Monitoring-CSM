<?php
session_start();
include '../includes/db.php';

// Only allow admins or super admins
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'super_admin'])) {
    header('Location: ../index.php');
    exit;
}

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = filter_var($_POST['title'] ?? '', FILTER_SANITIZE_STRING);
    $hours = (int)($_POST['duration_hours'] ?? 0);
    $minutes = (int)($_POST['duration_minutes'] ?? 0);
    $seconds = (int)($_POST['duration_seconds'] ?? 0);
    $start_time = $_POST['start_time'] ?? null;
    $end_time = $_POST['end_time'] ?? null;
    $exam_type = $_POST['exam_type'] ?? 'internal';
    $status = $_POST['status'] ?? 'active';
    $link_type = $_POST['link_type'] ?? 'internal';
    $external_link = filter_var($_POST['external_link'] ?? '', FILTER_SANITIZE_URL);

    // Convert duration to total seconds
    $duration = ($hours * 3600) + ($minutes * 60) + $seconds;

    // Validate exam details
    if (empty($title)) {
        $error = "Title is required.";
    } elseif ($duration <= 0) {
        $error = "Duration must be greater than 0.";
    } elseif ($link_type === 'external' && (empty($external_link) || !filter_var($external_link, FILTER_VALIDATE_URL))) {
        $error = "A valid external link is required for external exams.";
    } else {
        // Determine the link based on link_type
        if ($link_type === 'internal') {
            $link = 'exam_' . uniqid();
        } else {
            $link = $external_link;
        }

        // Check for duplicate link
        $stmt1 = $conn->prepare("SELECT id FROM exams WHERE link = ?");
        if (!$stmt1) {
            die("Prepare failed: " . $conn->error);
        }
        $stmt1->bind_param("s", $link);
        $stmt1->execute();
        $result = $stmt1->get_result();
        if ($result->num_rows > 0) {
            $error = "The provided link is already in use. Please use a different link.";
        } else {
            // Insert the exam into the database
            $stmt2 = $conn->prepare("INSERT INTO exams (title, link, duration, start_time, end_time, exam_type, status) VALUES (?, ?, ?, ?, ?, ?, ?)");
            if (!$stmt2) {
                die("Prepare failed: " . $conn->error);
            }
            $stmt2->bind_param("ssissss", $title, $link, $duration, $start_time, $end_time, $exam_type, $status);
            if ($stmt2->execute()) {
                $exam_id = $stmt2->insert_id;
                $stmt2->close();

                // Handle file upload for questions (only for internal exams)
                if ($exam_type === 'internal' && isset($_FILES['question_file']) && $_FILES['question_file']['error'] === UPLOAD_ERR_OK) {
                    $file_tmp = $_FILES['question_file']['tmp_name'];
                    $file_content = file_get_contents($file_tmp);
                    $questions_data = json_decode($file_content, true);

                    if ($questions_data === null || !isset($questions_data['questions'])) {
                        $error = "Invalid JSON format in the uploaded file. Ensure it contains a 'questions' array.";
                    } else {
                        $questions = $questions_data['questions'];
                        if (empty($questions)) {
                            $error = "No questions found in the uploaded file.";
                        } else {
                            $stmt3 = $conn->prepare("INSERT INTO questions (exam_id, question_text, question_type, options, correct_answer) VALUES (?, ?, ?, ?, ?)");
                            if (!$stmt3) {
                                die("Prepare failed: " . $conn->error);
                            }
                            foreach ($questions as $question) {
                                $question_text = filter_var($question['question_text'] ?? '', FILTER_SANITIZE_STRING);
                                $question_type = $question['question_type'] ?? '';
                                $options = $question['options'] ?? null;
                                $correct_answer = filter_var($question['correct_answer'] ?? '', FILTER_SANITIZE_STRING);

                                if (empty($question_text) || empty($question_type) || empty($correct_answer)) {
                                    continue; // Skip invalid questions
                                }

                                $options_json = $options ? json_encode($options) : null;
                                $stmt3->bind_param("issss", $exam_id, $question_text, $question_type, $options_json, $correct_answer);
                                $stmt3->execute();
                            }
                            $stmt3->close();
                        }
                    }
                }

                if (empty($error)) {
                    // Fetch the newly created exam for display
                    $stmt4 = $conn->prepare("SELECT * FROM exams WHERE id = ?");
                    if (!$stmt4) {
                        die("Prepare failed: " . $conn->error);
                    }
                    $stmt4->bind_param("i", $exam_id);
                    $stmt4->execute();
                    $new_exam = $stmt4->get_result()->fetch_assoc();
                    $stmt4->close();

                    // Convert duration to HMS
                    $duration = $new_exam['duration'];
                    $hours = floor($duration / 3600);
                    $minutes = floor(($duration % 3600) / 60);
                    $seconds = $duration % 60;
                    $duration_hms = sprintf("%02d:%02d:%02d", $hours, $minutes, $seconds);

                    // Generate the full exam link for users
                    $exam_link = $link_type === 'internal' ? "http://localhost/exam_portal1/exam.php?exam_id=$exam_id" : $new_exam['link'];

                    // Set success message with detailed exam info, including the link
                    $success = "Exam created successfully!<br>" .
                               "Exam ID: " . $new_exam['id'] . "<br>" .
                               "Title: " . htmlspecialchars($new_exam['title']) . "<br>" .
                               "Link to share with users: <a href='$exam_link' target='_blank'>" . htmlspecialchars($exam_link) . "</a><br>" .
                               "Duration: " . $duration_hms . "<br>" .
                               "Type: " . ucfirst($new_exam['exam_type']) . "<br>" .
                               "Status: " . ucfirst($new_exam['status']);
                    // Redirect after a short delay
                    header('Refresh: 5; URL=dashboard.php');
                }
            } else {
                $error = "Failed to create exam. Please try again.";
            }
        }
        $stmt1->close();
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Create Exam</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .duration-container {
            display: flex;
            gap: 10px;
            align-items: center;
        }
        .duration-container label {
            margin-bottom: 0;
        }
        .duration-container input {
            width: 80px;
        }
        .success {
            color: green;
            font-weight: bold;
            margin-bottom: 20px;
        }
        .error {
            color: red;
            font-weight: bold;
            margin-bottom: 20px;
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
        }
        h2 {
            text-align: center;
            color: #333;
        }
        label {
            display: block;
            margin: 10px 0 5px;
        }
        input, select {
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
    </style>
</head>
<body>
    <header>
        <nav>
            <h1>Exam Portal</h1>
            <div>
                <a href="dashboard.php">Dashboard</a>
                <a href="manage_users.php">Manage Users</a>
                <?php if ($_SESSION['role'] === 'super_admin'): ?>
                    <a href="register_admin.php">Register New Admin</a>
                <?php endif; ?>
                <a href="logout.php" class="logout-btn">Logout</a>
            </div>
        </nav>
    </header>
    <div class="container">
        <h2>Create Exam</h2>
        <?php if (!empty($success)): ?>
            <div class="success"><?php echo $success; ?></div>
            <p>Redirecting to dashboard in 5 seconds... <a href="dashboard.php">Go now</a></p>
        <?php endif; ?>
        <?php if (!empty($error)): ?>
            <div class="error"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        <?php if (empty($success)): ?>
            <form method="POST" enctype="multipart/form-data" onsubmit="return validateForm()">
                <label for="title">Exam Title:</label>
                <input type="text" id="title" name="title" required>
                
                <label>Duration:</label>
                <div class="duration-container">
                    <div>
                        <label for="duration_hours">Hours:</label>
                        <input type="number" id="duration_hours" name="duration_hours" min="0" value="0" required>
                    </div>
                    <div>
                        <label for="duration_minutes">Minutes:</label>
                        <input type="number" id="duration_minutes" name="duration_minutes" min="0" max="59" value="0" required>
                    </div>
                    <div>
                        <label for="duration_seconds">Seconds:</label>
                        <input type="number" id="duration_seconds" name="duration_seconds" min="0" max="59" value="0" required>
                    </div>
                </div>
                
                <label for="start_time">Start Time (optional):</label>
                <input type="datetime-local" id="start_time" name="start_time">
                
                <label for="end_time">End Time (optional):</label>
                <input type="datetime-local" id="end_time" name="end_time">
                
                <label for="exam_type">Exam Type:</label>
                <select id="exam_type" name="exam_type" onchange="toggleLinkField()">
                    <option value="internal">Internal</option>
                    <option value="external">External</option>
                </select>
                
                <label for="link_type">Link Type:</label>
                <select id="link_type" name="link_type" onchange="toggleLinkField()">
                    <option value="internal">Internal (Auto-Generated)</option>
                    <option value="external">External (Provide Link)</option>
                </select>
                
                <div id="external_link_field" style="display: none;">
                    <label for="external_link">External Exam Link:</label>
                    <input type="url" id="external_link" name="external_link" placeholder="https://example.com/exam">
                </div>
                
                <label for="status">Status:
                    <span title="Active: Exam is available for users to take. Inactive: Exam is not available until activated.">
                        ℹ️
                    </span>
                </label>
                <select id="status" name="status">
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </select>
                
                <div id="question_file_field">
                    <label for="question_file">Upload Question File (.json) (Required for Internal Exams):</label>
                    <input type="file" id="question_file" name="question_file" accept=".json">
                </div>
                
                <button type="submit">Create Exam</button>
            </form>
        <?php endif; ?>
    </div>
    <footer>
        <p>© 2025 Exam Portal. All rights reserved.</p>
    </footer>

    <script>
        function toggleLinkField() {
            const linkType = document.getElementById('link_type').value;
            const externalLinkField = document.getElementById('external_link_field');
            const examType = document.getElementById('exam_type').value;
            const questionFileField = document.getElementById('question_file_field');

            if (linkType === 'external') {
                externalLinkField.style.display = 'block';
            } else {
                externalLinkField.style.display = 'none';
            }

            if (examType === 'internal') {
                questionFileField.style.display = 'block';
            } else {
                questionFileField.style.display = 'none';
            }
        }

        function validateForm() {
            const examType = document.getElementById('exam_type').value;
            const linkType = document.getElementById('link_type').value;
            const externalLink = document.getElementById('external_link').value;
            const questionFile = document.getElementById('question_file').files;
            const hours = parseInt(document.getElementById('duration_hours').value) || 0;
            const minutes = parseInt(document.getElementById('duration_minutes').value) || 0;
            const seconds = parseInt(document.getElementById('duration_seconds').value) || 0;

            if (hours === 0 && minutes === 0 && seconds === 0) {
                alert('Duration must be greater than 0.');
                return false;
            }

            if (linkType === 'external' && !externalLink) {
                alert('Please provide a valid external link for external exams.');
                return false;
            }

            if (examType === 'internal' && !questionFile.length) {
                alert('Please upload a question file for internal exams.');
                return false;
            }

            return true;
        }

        window.onload = function() {
            toggleLinkField();
        };
    </script>
</body>
</html>