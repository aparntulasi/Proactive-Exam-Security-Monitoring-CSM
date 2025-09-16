<?php
session_start();
include '../includes/db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'user') {
    echo json_encode(['success' => false, 'error' => 'Unauthorized access']);
    exit;
}

$exam_id = (int)($_POST['exam_id'] ?? 0);
if ($exam_id <= 0) {
    echo json_encode(['success' => false, 'error' => 'Invalid exam ID']);
    exit;
}

// Check if the exam exists and is active
$stmt = $conn->prepare("SELECT * FROM exams WHERE id = ? AND status = 'active'");
$stmt->bind_param("i", $exam_id);
$stmt->execute();
$exam = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$exam) {
    echo json_encode(['success' => false, 'error' => 'Exam not found or not active']);
    exit;
}

// Check if the user has an active attempt
$stmt = $conn->prepare("SELECT * FROM submissions WHERE user_id = ? AND exam_id = ? AND submitted_at IS NULL");
$stmt->bind_param("ii", $_SESSION['user_id'], $exam_id);
$stmt->execute();
$submission = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$submission) {
    // Create a new submission record
    $stmt = $conn->prepare("INSERT INTO submissions (user_id, exam_id, start_time) VALUES (?, ?, NOW())");
    $stmt->bind_param("ii", $_SESSION['user_id'], $exam_id);
    if ($stmt->execute()) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Failed to create new submission: ' . $stmt->error]);
    }
    $stmt->close();
} else {
    echo json_encode(['success' => true]); // Submission already exists
}
?>