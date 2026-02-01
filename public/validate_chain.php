<?php
session_start();
include("API/connect.php");
include("API/blockchain.php");

// Secure this page: check if admin is logged in
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: /public/admin_login.html');
    exit();
}

// Perform the validation
$validation_result = is_chain_valid($connect);

?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Blockchain Validation</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    body { background: #f5f7fb; }
    .topbar { background: white; border-bottom: 1px solid #e9edf2; }
  </style>
</head>
<body>
  <header class="topbar py-3 mb-4">
    <div class="container d-flex align-items-center justify-content-between">
      <h4 class="mb-0">Admin Dashboard</h4>
      <div>
        <a href="admin_dashboard.php" class="btn btn-outline-primary btn-sm me-2">Back to Dashboard</a>
        <a href="logout.php" class="btn btn-outline-secondary btn-sm">Logout</a>
      </div>
    </div>
  </header>

  <main class="container">
    <div class="text-center mb-4">
      <h1>Blockchain Integrity Check</h1>
      <p class="lead text-muted">This page verifies the integrity of the vote ledger by checking the cryptographic chain of all blocks.</p>
    </div>

    <?php if ($validation_result === true): ?>
      <div class="alert alert-success p-5 text-center" role="alert">
        <i class="bi bi-shield-check" style="font-size: 4rem;"></i>
        <h2 class="alert-heading mt-3">Chain is Valid!</h2>
        <p>The blockchain integrity check has passed. All cryptographic links are intact and the data has not been tampered with.</p>
      </div>
    <?php else: ?>
      <div class="alert alert-danger p-5 text-center" role="alert">
        <i class="bi bi-shield-exclamation" style="font-size: 4rem;"></i>
        <h2 class="alert-heading mt-3">CRITICAL: Chain is Invalid!</h2>
        <p class="lead">Reason: <strong><?php echo htmlspecialchars($validation_result); ?></strong></p>
        <p>The blockchain has been broken or the data within a block has been tampered with. The integrity of the vote records is compromised.</p>
        <hr>
        <p class="mb-0">This is a serious security alert. The election results cannot be trusted.</p>
      </div>
    <?php endif; ?>

  </main>
</body>
</html>