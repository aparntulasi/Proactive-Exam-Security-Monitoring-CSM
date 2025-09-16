<?php
session_start();
include '../includes/db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'user') {
    echo json_encode(['success' => false, 'error' => 'Unauthorized access']);
    exit;
}

$exam_id = (int)($_POST['exam_id'] ?? 0);
$event_type = $_POST['event_type'] ?? '';
$event_details = $_POST['event_details'] ?? '';

if ($exam_id <= 0 || empty($event_type)) {
    echo json_encode(['success' => false, 'error' => 'Invalid exam ID or event type']);
    exit;
}

$stmt = $conn->prepare("INSERT INTO proctoring_logs (user_id, exam_id, event_type, event_details, event_time) VALUES (?, ?, ?, ?, NOW())");
$stmt->bind_param("iiss", $_SESSION['user_id'], $exam_id, $event_type, $event_details);
if ($stmt->execute()) {
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'error' => 'Failed to log proctoring event']);
}
$stmt->close();
?>