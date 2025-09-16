<?php
session_start();
include '../includes/db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../index.php');
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $exam_id = (int)($_POST['exam_id'] ?? 0);

    if ($exam_id <= 0) {
        $error = "Invalid exam selected.";
    } else {
        // Fetch all students
        $stmt = $conn->prepare("SELECT id FROM users WHERE role = 'student'");
        $stmt->execute();
        $result = $stmt->get_result();
        $students = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        if (empty($students)) {
            $error = "No students found to assign the exam to.";
        } else {
            $stmt = $conn->prepare("INSERT IGNORE INTO exam_assignments (exam_id, user_id) VALUES (?, ?)");
            if ($stmt === false) {
                $error = "Failed to prepare the assignment statement: " . $conn->error;
            } else {
                foreach ($students as $student) {
                    $stmt->bind_param("ii", $exam_id, $student['id']);
                    $stmt->execute();
                }
                $stmt->close();
                $success = "Exam assigned to all students successfully!";
            }
        }
    }
}

// Fetch all exams
$stmt = $conn->prepare("SELECT id, title FROM exams WHERE status = 'active'");
$stmt->execute();
$result = $stmt->get_result();
$exams = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assign Exam - Exam Portal</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    <div class="container">
        <h2>Assign Exam to Students</h2>
        <?php if (!empty($error)): ?>
            <p class="error"><?php echo htmlspecialchars($error); ?></p>
        <?php endif; ?>
        <?php if (!empty($success)): ?>
            <p class="success"><?php echo htmlspecialchars($success); ?></p>
        <?php endif; ?>
        <form method="POST">
            <div class="form-group">
                <label for="exam_id">Select Exam:</label>
                <select id="exam_id" name="exam_id" required>
                    <option value="">-- Select Exam --</option>
                    <?php foreach ($exams as $exam): ?>
                        <option value="<?php echo $exam['id']; ?>"><?php echo htmlspecialchars($exam['title']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="button-container">
                <button type="submit">Assign to All Students</button>
                <a href="dashboard.php" class="btn secondary">Back</a>
            </div>
        </form>
    </div>
    <?php include '../includes/footer.php'; ?>
</body>
</html>