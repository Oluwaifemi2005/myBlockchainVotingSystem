<?php
session_start();
include("API/connect.php");

if (!isset($_SESSION['userdata'])) {
    header('location: ../public/index.html');
    exit();
}

// Include the blockchain API to get secure results
include("API/blockchain.php");
$chain_validity = is_chain_valid($connect);

$userdata = $_SESSION['userdata'];

// Securely calculate results from the blockchain. This is the SINGLE SOURCE OF TRUTH.
$secure_results = get_results_from_blockchain($connect);

// Fetch all candidate information (name, photo, etc.)
$all_candidates = [];
$query = "SELECT id, first_name, last_name, photo, position FROM user WHERE role = 2";
$result = mysqli_query($connect, $query);
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        // Add the secure vote count to each candidate's data. Default to 0 if no votes.
        $row['votes'] = $secure_results[$row['id']] ?? 0;
        $all_candidates[] = $row;
    }
}

// Group candidates by position
$candidates_by_position = [];
foreach ($all_candidates as $candidate) {
    $candidates_by_position[$candidate['position']][] = $candidate;
}

// Sort candidates within each position by their secure vote count
foreach ($candidates_by_position as $position => &$candidates) {
    usort($candidates, function ($a, $b) {
        return $b['votes'] <=> $a['votes'];
    }
    );
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Election Results</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <style>
    body { background: #f5f7fb; }
    .topbar { background: white; border-bottom: 1px solid #e9edf2; }
    .winner-badge { font-size: 0.75rem; font-weight: bold; }
  </style>
</head>
<body>
  <header class="topbar py-3 mb-4">
    <div class="container d-flex align-items-center justify-content-between">
      <a href="dashboard.php" class="text-decoration-none"><h4 class="mb-0">Online Voting System</h4></a>
      <div>
        <span class="text-muted me-3">Welcome, <?php echo htmlspecialchars($userdata['first_name']); ?></span>
        <a href="logout.php" class="btn btn-outline-secondary btn-sm">Logout</a>
      </div>
    </div>
  </header>

  <main class="container">
    <div class="text-center mb-4">
      <h1>Election Results</h1>
      <p class="lead text-muted">Here are the current vote counts for all candidates.</p>
    </div>

    <?php if ($chain_validity !== true): ?>
      <div class="alert alert-danger p-5 text-center" role="alert">
        <i class="bi bi-shield-exclamation" style="font-size: 4rem;"></i>
        <h2 class="alert-heading mt-3">CRITICAL: CHAIN IS INVALID!</h2>
        <p>The blockchain integrity has been compromised. Results cannot be displayed as they cannot be trusted.</p>
      </div>
    <?php elseif (!empty($candidates_by_position)): ?>
    <div class="row g-4">
        <?php foreach ($candidates_by_position as $position => $candidates): 
            $max_votes = $candidates[0]['votes'];
            $is_tie = (count($candidates) > 1 && $candidates[0]['votes'] == $candidates[1]['votes'] && $max_votes > 0);
        ?>
          <div class="col-12">
            <div class="card shadow-sm">
              <div class="card-header bg-light">
                <h5 class="mb-0"><?php echo htmlspecialchars($position); ?>
                <?php if ($is_tie): ?> <span class="badge bg-warning text-dark">TIE</span> <?php endif; ?>
                </h5>
              </div>
              <div class="card-body">
                <ul class="list-group list-group-flush">
                  <?php foreach ($candidates as $index => $candidate): 
                      $is_leading = ($candidate['votes'] == $max_votes && $max_votes > 0);
                  ?>
                    <li class="list-group-item d-flex justify-content-between align-items-center <?php echo $is_leading ? 'list-group-item-success' : ''; ?>">
                      <div class="d-flex align-items-center">
                        <img src="../public/UPLOADS/<?php echo htmlspecialchars($candidate['photo']); ?>" alt="Candidate" class="rounded-circle me-3" width="60" height="60" style="object-fit:cover;">
                        <div>
                          <h6 class="mb-0"><?php echo htmlspecialchars($candidate['first_name'] . ' ' . $candidate['last_name']); ?></h6>
                            <?php if ($is_leading): ?>
                              <span class="badge bg-success winner-badge"><i class="bi bi-trophy-fill"></i> <?php echo $is_tie ? 'TIED FOR LEAD' : 'LEADING'; ?></span>
                            <?php endif; ?>
                        </div>
                      </div>
                      <div class="text-end">
                        <span class="badge bg-primary rounded-pill fs-6">
                          <?php echo htmlspecialchars($candidate['votes']); ?> Votes
                        </span>
                      </div>
                    </li>
                  <?php endforeach; ?>
                </ul>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
    </div>
    <?php else: ?>
        <div class="col-12">
          <div class="alert alert-info">No candidates were found in the system.</div>
        </div>
    <?php endif; ?>
  </main>

  <footer class="text-center py-4 mt-4">
    <a href="dashboard.php" class="btn btn-secondary">Back to Dashboard</a>
  </footer>

</body>
</html>