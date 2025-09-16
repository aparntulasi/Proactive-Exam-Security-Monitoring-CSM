<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="/exam_portal1/assets/css/style.css">
</head>
<body>
    <header>
        <nav>
            <h1>Exam Portal</h1>
            <?php if (isset($_SESSION['role'])): ?>
                <a href="<?php echo $_SESSION['role'] === 'admin' ? '/exam_portal1/admin/dashboard.php' : '/exam_portal1/user/dashboard.php'; ?>">Dashboard</a>
                <a href="/exam_portal1/admin/logout.php">Logout</a>
            <?php endif; ?>
        </nav>
    </header>