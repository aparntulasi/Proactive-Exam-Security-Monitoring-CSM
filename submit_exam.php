<?php
session_start();
include '../includes/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'user') {
    header('Location: ../index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    die("Invalid request method.");
}

$exam_id = (int)($_POST['exam_id'] ?? 0);
$timeout = isset($_GET['timeout']) && $_GET['timeout'] == 1;
if ($exam_id <= 0) {
    die("Invalid exam ID.");
}

// Check if the exam exists
$stmt = $conn->prepare("SELECT * FROM exams WHERE id = ?");
$stmt->bind_param("i", $exam_id);
$stmt->execute();
$exam = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$exam) {
    die("Exam not found.");
}

// Check if the user has an active submission
$stmt = $conn->prepare("SELECT * FROM submissions WHERE user_id = ? AND exam_id = ? AND submitted_at IS NULL");
$stmt->bind_param("ii", $_SESSION['user_id'], $exam_id);
$stmt->execute();
$submission = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$submission) {
    die("No active submission found. You may have already submitted this exam.");
}

// Process feedback
$feedback = $_POST['feedback'] ?? '';
if (!$timeout && strlen($feedback) < 25) {
    die("Feedback must be at least 25 characters long.");
}

// Process answers (only for internal exams)
if ($exam['exam_type'] === 'internal' && !$timeout) {
    $answers = $_POST['answers'] ?? [];
    $score = 0;
    $total_questions = 0;

    foreach ($answers as $question_id => $user_answer) {
        // Fetch the correct answer
        $stmt = $conn->prepare("SELECT correct_answer FROM questions WHERE id = ? AND exam_id = ?");
        $stmt->bind_param("ii", $question_id, $exam_id);
        $stmt->execute();
        $question = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$question) {
            continue;
        }

        $total_questions++;
        $is_correct = (trim($user_answer) === trim($question['correct_answer'])) ? 1 : 0;
        if ($is_correct) {
            $score++;
        }

        // Save the user's answer
        $stmt = $conn->prepare("INSERT INTO user_answers (user_id, exam_id, question_id, answer, is_correct) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("iissi", $_SESSION['user_id'], $exam_id, $question_id, $user_answer, $is_correct);
        $stmt->execute();
        $stmt->close();
    }

    // Update the submission with the score and feedback
    $stmt = $conn->prepare("UPDATE submissions SET submitted_at = NOW(), score = ?, feedback = ? WHERE user_id = ? AND exam_id = ? AND submitted_at IS NULL");
    $stmt->bind_param("dsii", $score, $feedback, $_SESSION['user_id'], $exam_id);
    $stmt->execute();
    $stmt->close();
} else {
    // For external exams or timeout, just mark as submitted
    $stmt = $conn->prepare("UPDATE submissions SET submitted_at = NOW(), feedback = ? WHERE user_id = ? AND exam_id = ? AND submitted_at IS NULL");
    $stmt->bind_param("sii", $feedback, $_SESSION['user_id'], $exam_id);
    $stmt->execute();
    $stmt->close();
}

header('Location: dashboard.php?success=Exam submitted successfully');
exit;
?>