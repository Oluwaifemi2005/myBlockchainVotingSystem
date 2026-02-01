<?php
session_start();
// Optional: You might want to unset some session variables here if the user is truly done.
// For now, we'll just check if they were logged in.

if (!isset($_SESSION['userdata'])) {
    // If not logged in, redirect to home or login page
    header('location: index.html');
    exit();
}

$userName = htmlspecialchars($_SESSION['userdata']['first_name'] ?? 'Voter');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Thank You for Voting!</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    body {
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      min-height: 100vh;
      background: linear-gradient(to right, #e0eafc, #cfdef3);
      text-align: center;
    }
  </style>
</head>
<body>
  <div class="card shadow-lg p-5" style="max-width: 500px;">
    <i class="bi bi-check-circle-fill text-success mb-3" style="font-size: 4rem;"></i>
    <h1 class="card-title mb-3">Thank You, <?php echo $userName; ?>!</h1>
    <p class="lead mb-4">Your vote has been successfully recorded.</p>
    <a href="logout.php" class="btn btn-primary btn-lg">Logout</a>
  </div>
</body>
</html>