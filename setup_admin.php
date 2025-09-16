<?php
session_start();
include 'includes/db.php';

$stmt = $conn->query("SELECT COUNT(*) FROM users WHERE role = 'admin'");
$admin_count = $stmt->fetch_row()[0];
if ($admin_count > 0) {
    header('Location: index.php');
    exit;
}

$error = '';
$success = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = filter_var($_POST['username'], FILTER_SANITIZE_STRING);
    $email = filter_var($_POST['email'], FILTER_SANITIZE_EMAIL);
    $password = $_POST['password'];
    if (empty($username) || empty($email) || empty($password)) {
        $error = "All fields are required.";
    } elseif (strlen($password) < 8 || !preg_match("/[A-Z]/", $password) || !preg_match("/[0-9]/", $password)) {
        $error = "Password must be 8+ characters with an uppercase letter and a number.";
    } else {
        $password_hashed = password_hash($password, PASSWORD_DEFAULT);
        $role = 'admin';
        $stmt = $conn->prepare("INSERT INTO users (username, email, password, role) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssss", $username, $email, $password_hashed, $role);
        if ($stmt->execute()) {
            $success = "First admin registered successfully! <a href='index.php'>Log in</a>";
        } else {
            $error = $conn->errno === 1062 ? "Username or email already exists." : "Error: " . $stmt->error;
        }
        $stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Setup First Admin</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>
    <div class="container">
        <h2>Setup First Admin</h2>
        <?php if ($error) echo "<div class='error'>" . htmlspecialchars($error) . "</div>"; ?>
        <?php if ($success) echo "<div style='color: green;'>" . $success . "</div>"; ?>
        <?php if (!$success): ?>
            <form method="POST">
                <label>Username:</label>
                <input type="text" name="username" required>
                <label>Email:</label>
                <input type="email" name="email" required>
                <label>Password:</label>
                <input type="password" name="password" required>
                <button type="submit">Register First Admin</button>
            </form>
        <?php endif; ?>
        <p><a href="index.php">Back to Login</a></p>
    </div>
    <?php include 'includes/footer.php'; ?>
</body>
</html>