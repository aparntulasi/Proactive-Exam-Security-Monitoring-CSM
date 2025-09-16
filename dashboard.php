<?php
session_start();
include '../includes/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'user') {
    header('Location: ../index.php');
    exit;
}

// Fetch username from the database
if (isset($_SESSION['user_id'])) {
    $stmt = $conn->prepare("SELECT username FROM users WHERE id = ?");
    if ($stmt === false) {
        die("Prepare failed: " . $conn->error);
    }
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $_SESSION['username'] = $row['username'];
    } else {
        $_SESSION['username'] = 'User'; // Fallback if user not found
    }
    $stmt->close();
}

$success = $_GET['success'] ?? '';
?>

<!DOCTYPE html>
<html>
<head>
    <title>User Dashboard</title>
    <link rel="stylesheet" href="../assets/css/style.css">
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
        }
        h2, h3 {
            color: #333;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        table, th, td {
            border: 1px solid #ddd;
        }
        th, td {
            padding: 10px;
            text-align: left;
        }
        th {
            background-color: #f2f2f2;
        }
        .success {
            color: green;
            font-weight: bold;
            margin-bottom: 20px;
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
        <h2>Welcome, <?php echo htmlspecialchars($_SESSION['username'] ?? 'User'); ?>!</h2>
        <?php if (!empty($success)): ?>
            <div class="success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        
        <h3>Pending Exams</h3>
        <?php
        $stmt = $conn->prepare("SELECT e.* FROM exams e 
                                LEFT JOIN submissions s ON e.id = s.exam_id AND s.user_id = ? 
                                WHERE e.status = 'active' 
                                AND (e.start_time IS NULL OR e.start_time <= NOW()) 
                                AND (e.end_time IS NULL OR e.end_time >= NOW()) 
                                AND (s.id IS NULL OR s.submitted_at IS NULL)");
        if ($stmt === false) {
            die("Prepare failed for pending exams: " . $conn->error);
        }
        $stmt->bind_param("i", $_SESSION['user_id']);
        $stmt->execute();
        $pending_exams = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        if (empty($pending_exams)) {
            echo "<p>No pending exams available.</p>";
        } else {
            echo "<table>";
            echo "<tr><th>Exam Title</th><th>Duration</th><th>Action</th></tr>";
            foreach ($pending_exams as $exam) {
                $duration = $exam['duration'];
                $hours = floor($duration / 3600);
                $minutes = floor(($duration % 3600) / 60);
                $seconds = $duration % 60;
                $duration_hms = sprintf("%02d:%02d:%02d", $hours, $minutes, $seconds);
                echo "<tr>";
                echo "<td>" . htmlspecialchars($exam['title']) . "</td>";
                echo "<td>" . $duration_hms . "</td>";
                echo "<td><a href='exam.php?exam_id=" . $exam['id'] . "'>Start Exam</a></td>";
                echo "</tr>";
            }
            echo "</table>";
        }
        ?>

        <h3>Completed Exams</h3>
        <?php
        $stmt = $conn->prepare("SELECT e.*, s.submitted_at, s.score 
                                FROM exams e 
                                JOIN submissions s ON e.id = s.exam_id 
                                WHERE s.user_id = ? AND s.submitted_at IS NOT NULL");
        if ($stmt === false) {
            die("Prepare failed for completed exams: " . $conn->error);
        }
        $stmt->bind_param("i", $_SESSION['user_id']);
        $stmt->execute();
        $completed_exams = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        if (empty($completed_exams)) {
            echo "<p>No completed exams.</p>";
        } else {
            echo "<table>";
            echo "<tr><th>Exam Title</th><th>Duration</th><th>Submitted At</th><th>Score</th></tr>";
            foreach ($completed_exams as $exam) {
                $duration = $exam['duration'];
                $hours = floor($duration / 3600);
                $minutes = floor(($duration % 3600) / 60);
                $seconds = $duration % 60;
                $duration_hms = sprintf("%02d:%02d:%02d", $hours, $minutes, $seconds);
                echo "<tr>";
                echo "<td>" . htmlspecialchars($exam['title']) . "</td>";
                echo "<td>" . $duration_hms . "</td>";
                echo "<td>" . htmlspecialchars($exam['submitted_at']) . "</td>";
                echo "<td>" . ($exam['score'] !== null ? $exam['score'] : 'N/A') . "</td>";
                echo "</tr>";
            }
            echo "</table>";
        }
        ?>
    </div>
    <footer>
        <p>© 2025 Exam Portal. All rights reserved.</p>
    </footer>
</body>
</html>