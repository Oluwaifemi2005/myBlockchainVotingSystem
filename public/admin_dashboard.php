<?php
session_start();
include("API/connect.php");

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: admin_login.html');
    exit();
}

// Include the blockchain API to get secure results
include("API/blockchain.php");

// Get current election status
$election_status = get_election_status($connect);
$chain_validity = is_chain_valid($connect);

// Get Registration Statuses
$reg_query = mysqli_query($connect, "SELECT setting_key, setting_value FROM election_settings WHERE setting_key IN ('candidate_registration_status', 'voter_registration_status')");
$reg_settings = [];
while ($row = mysqli_fetch_assoc($reg_query)) {
    $reg_settings[$row['setting_key']] = $row['setting_value'];
}
$candidate_reg_status = $reg_settings['candidate_registration_status'] ?? 'closed';
$voter_reg_status = $reg_settings['voter_registration_status'] ?? 'closed';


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

$server_env = (strpos($_SERVER['HTTP_HOST'], 'localhost') !== false || strpos($_SERVER['HTTP_HOST'], '127.0.0.1') !== false) ? 'Localhost (Offline)' : 'Live Server (Online)';
$env_badge_class = ($server_env === 'Live Server (Online)') ? 'bg-primary' : 'bg-warning text-dark';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Admin Dashboard - Election Winners</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <style>
    body { background: #f5f7fb; }
    .topbar { background: white; border-bottom: 1px solid #e9edf2; }
    .winner-card { border-left: 5px solid #198754; }
  </style>
</head>
<body>
  <header class="topbar py-3 mb-4">
    <div class="container d-flex align-items-center justify-content-between">
      <div class="d-flex align-items-center gap-3">
        <h4 class="mb-0">Admin Dashboard</h4>
        <span class="badge <?php echo $env_badge_class; ?>"><?php echo $server_env; ?></span>
      </div>
      <div>
        <a href="validate_chain.php" class="btn btn-outline-warning btn-sm me-2"><i class="bi bi-shield-check"></i> Validate Chain</a>
        <a href="logout.php" class="btn btn-outline-secondary btn-sm">Logout</a>
      </div>
    </div>
  </header>

  <main class="container">
    <!-- Election Control Panel -->
    <div class="card shadow-sm mb-4">
      <div class="card-header">
        <h5 class="mb-0">Election Control</h5>
      </div>
      <div class="card-body d-flex justify-content-between align-items-center">
        <div>
          Current Status:
          <?php if ($election_status === 'running'): ?>
            <span class="badge bg-success fs-6">RUNNING</span>
          <?php else: ?>
            <span class="badge bg-danger fs-6">STOPPED</span>
          <?php endif; ?>
        </div>
        <div>
          <button id="startElectionBtn" class="btn btn-success" <?php echo ($election_status === 'running') ? 'style="display:none;"' : ''; ?>><i class="bi bi-play-circle-fill"></i> Start Election</button>
          <button id="stopElectionBtn" class="btn btn-danger" <?php echo ($election_status !== 'running') ? 'style="display:none;"' : ''; ?>><i class="bi bi-stop-circle-fill"></i> Stop Election</button>
        </div>
      </div>
      
      <!-- Registration Controls -->
      <div class="card-body border-top d-flex justify-content-between align-items-center">
        <div>
            <strong>Candidate Registration:</strong> 
            <span id="candRegBadge" class="badge <?php echo ($candidate_reg_status === 'open') ? 'bg-success' : 'bg-secondary'; ?>"><?php echo strtoupper($candidate_reg_status); ?></span>
        </div>
        <div>
            <button class="btn btn-sm btn-outline-success toggle-reg-btn" data-type="candidate" data-status="open" <?php echo ($candidate_reg_status === 'open') ? 'style="display:none;"' : ''; ?>>Open</button>
            <button class="btn btn-sm btn-outline-danger toggle-reg-btn" data-type="candidate" data-status="closed" <?php echo ($candidate_reg_status !== 'open') ? 'style="display:none;"' : ''; ?>>Close</button>
        </div>
      </div>
      <div class="card-body border-top d-flex justify-content-between align-items-center">
        <div>
            <strong>Voter Registration:</strong> 
            <span id="voterRegBadge" class="badge <?php echo ($voter_reg_status === 'open') ? 'bg-success' : 'bg-secondary'; ?>"><?php echo strtoupper($voter_reg_status); ?></span>
        </div>
        <div>
            <button class="btn btn-sm btn-outline-success toggle-reg-btn" data-type="voter" data-status="open" <?php echo ($voter_reg_status === 'open') ? 'style="display:none;"' : ''; ?>>Open</button>
            <button class="btn btn-sm btn-outline-danger toggle-reg-btn" data-type="voter" data-status="closed" <?php echo ($voter_reg_status !== 'open') ? 'style="display:none;"' : ''; ?>>Close</button>
        </div>
      </div>

      <div class="card-footer bg-light">
        <div class="d-flex justify-content-between align-items-center">
          <div>
            <h6 class="mb-1 text-danger">Danger Zone</h6>
            <small class="text-muted">This will permanently delete all votes and reset the election.</small>
          </div>
          <button id="restartElectionBtn" class="btn btn-outline-danger"><i class="bi bi-arrow-counterclockwise"></i> Restart Election</button>
        </div>
      </div>
    </div>

    <?php if (isset($_SESSION['admin_role']) && $_SESSION['admin_role'] === 'superadmin'): ?>
    <!-- Admin Management Panel (Superadmin Only) -->
    <div class="card shadow-sm mb-4">
      <div class="card-header">
        <h5 class="mb-0"><i class="bi bi-person-plus-fill"></i> Admin Management</h5>
      </div>
      <div class="card-body">
        <form id="createAdminForm">
          <div class="row g-3 align-items-end">
            <div class="col-md-4">
              <label for="newAdminUsername" class="form-label">New Admin Username</label>
              <input type="text" class="form-control" id="newAdminUsername" name="username" required>
            </div>
            <div class="col-md-4">
              <label for="newAdminPassword" class="form-label">Password</label>
              <input type="password" class="form-control" id="newAdminPassword" name="password" required>
            </div>
            <div class="col-md-2">
              <label for="newAdminRole" class="form-label">Role</label>
              <select id="newAdminRole" name="role" class="form-select">
                <option value="admin" selected>Admin</option>
                <option value="superadmin">Super Admin</option>
              </select>
            </div>
            <div class="col-md-2">
              <button type="submit" class="btn btn-primary w-100">Create Admin</button>
            </div>
          </div>
        </form>
        <div id="createAdminMessage" class="mt-3"></div>
      </div>
    </div>
    <?php endif; ?>

    <div class="text-center mb-4">
      <h1>Election Winners</h1>
      <p class="lead text-muted">This panel shows the candidate with the most votes for each position.</p>
    </div>

    <?php if ($chain_validity !== true): ?>
      <div class="alert alert-danger p-5 text-center" role="alert">
        <i class="bi bi-shield-exclamation" style="font-size: 4rem;"></i>
        <h2 class="alert-heading mt-3">CRITICAL: CHAIN IS INVALID!</h2>
        <p class="lead">Reason: <strong><?php echo htmlspecialchars($chain_validity); ?></strong></p>
        <hr>
        <p class="mb-0">Results cannot be displayed as they cannot be trusted.</p>
      </div>
    <?php elseif (!empty($candidates_by_position)): ?>
    <div class="row g-4">
        <?php foreach ($candidates_by_position as $position => $candidates):
            $max_votes = $candidates[0]['votes'];
            $is_tie = false;
            if (count($candidates) > 1 && $candidates[0]['votes'] == $candidates[1]['votes'] && $max_votes > 0) {
                $is_tie = true;
            }
            $chart_labels = [];
            $chart_data = [];
            foreach ($candidates as $candidate) {
                $chart_labels[] = $candidate['first_name'] . ' ' . $candidate['last_name'];
                $chart_data[] = $candidate['votes'];
            }
        ?>
          <div class="col-12">
            <div class="card shadow-sm">
              <div class="card-header bg-primary text-white">
                <h5 class="mb-0">Results for: <?php echo htmlspecialchars($position); ?>
                <?php if ($is_tie): ?>
                    <span class="badge bg-warning text-dark ms-2">TIE</span>
                <?php endif; ?>
                </h5>
              </div>
              <div class="card-body p-4">
                <div class="row g-4 align-items-center">
                  <div class="col-md-5 col-lg-4">
                    <h6 class="text-center text-muted mb-3">Vote Distribution</h6>
                    <canvas id="chart-<?php echo htmlspecialchars(str_replace(' ', '-', $position)); ?>"></canvas>
                  </div>
                  <div class="col-md-7 col-lg-8">
                    <h6 class="text-muted mb-3">Candidate Breakdown</h6>
                    <ul class="list-group">
                      <?php foreach ($candidates as $candidate): ?>
                        <?php $is_winner = ($candidate['votes'] == $max_votes && $max_votes > 0); ?>
                        <li class="list-group-item d-flex justify-content-between align-items-center <?php echo $is_winner ? 'list-group-item-success' : ''; ?>">
                          <div class="d-flex align-items-center">
                            <img src="../public/UPLOADS/<?php echo htmlspecialchars($candidate['photo']); ?>" alt="Candidate" class="rounded-circle me-3" width="50" height="50" style="object-fit:cover;">
                            <div>
                              <div class="fw-bold"><?php echo htmlspecialchars($candidate['first_name'] . ' ' . $candidate['last_name']); ?></div>
                              <?php if ($is_winner): ?>
                                <span class="badge bg-success small"><i class="bi bi-trophy-fill"></i> <?php echo $is_tie ? 'Co-Winner' : 'Winner'; ?></span>
                              <?php endif; ?>
                            </div>
                          </div>
                          <span class="badge bg-primary rounded-pill fs-6"><?php echo htmlspecialchars($candidate['votes']); ?> Votes</span>
                        </li>
                      <?php endforeach; ?>
                    </ul>
                  </div>
                </div>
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
    <button id="announceWinnersBtn" class="btn btn-success btn-lg">
      <i class="bi bi-megaphone-fill"></i> Announce Winners
    </button>
  </footer>

  <script src="https://ajax.googleapis.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
  <script>
    document.addEventListener('DOMContentLoaded', function() {
      // --- Chart.js Logic ---
      <?php if (!empty($candidates_by_position)): ?>
        <?php foreach ($candidates_by_position as $position => $candidates):
            $chart_labels = [];
            $chart_data = [];
            foreach ($candidates as $candidate) {
                $chart_labels[] = $candidate['first_name'] . ' ' . $candidate['last_name'];
                $chart_data[] = $candidate['votes'];
            }
        ?>
          new Chart(document.getElementById('chart-<?php echo htmlspecialchars(str_replace(' ', '-', $position)); ?>'), {
            type: 'pie',
            data: {
              labels: <?php echo json_encode($chart_labels); ?>,
              datasets: [{
                label: 'Votes',
                data: <?php echo json_encode($chart_data); ?>,
                backgroundColor: [
                  'rgba(54, 162, 235, 0.8)',
                  'rgba(255, 99, 132, 0.8)',
                  'rgba(255, 206, 86, 0.8)',
                  'rgba(75, 192, 192, 0.8)',
                  'rgba(153, 102, 255, 0.8)',
                  'rgba(255, 159, 64, 0.8)'
                ],
                borderColor: 'rgba(255, 255, 255, 0.7)',
                borderWidth: 2
              }]
            },
            options: {
              responsive: true,
              plugins: { legend: { position: 'bottom', labels: { padding: 15 } } }
            }
          });
        <?php endforeach; ?>
      <?php endif; ?>
    });

    // --- Announce Winners AJAX Logic ---
    $('#announceWinnersBtn').on('click', function() {
        if (!confirm('Are you sure you want to announce the winners and send an email to all users? This action cannot be undone.')) {
            return;
        }

        var btn = $(this);
        var originalHtml = btn.html();
        btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Sending Emails...');

        $.ajax({
            url: 'API/send_results_email.php',
            type: 'POST',
            dataType: 'json'
        }).done(function(resp) {
            if (resp.success) {
                alert('Successfully sent ' + resp.emails_sent_count + ' emails with the election results.');
                btn.removeClass('btn-success').addClass('btn-secondary').text('Winners Announced');
            } else {
                alert('An error occurred: ' + resp.message);
                btn.prop('disabled', false).html(originalHtml);
            }
        }).fail(function() {
            alert('A network or server error occurred. Please check the server logs.');
            btn.prop('disabled', false).html(originalHtml);
        });
    });

    // --- Election Control AJAX Logic ---
    function handleElectionAction(action, confirmMessage) {
        if (!confirm(confirmMessage)) {
            return;
        }

        var startBtn = $('#startElectionBtn');
        var stopBtn = $('#stopElectionBtn');
        var statusBadge = $('.badge.bg-success, .badge.bg-danger').first();

        // Disable both buttons during request
        startBtn.prop('disabled', true);
        stopBtn.prop('disabled', true);

        $.ajax({
            url: 'API/manage_election.php',
            type: 'POST',
            data: { action: action },
            dataType: 'json'
        }).done(function(resp) {
            if (resp.success) {
                alert(resp.message);
                // If the server signals a page reload (for restart action)
                if (resp.reload_page) {
                    window.location.reload();
                    return;
                }
                // Update UI based on new status
                if (resp.new_status === 'running') {
                    startBtn.hide();
                    stopBtn.show().prop('disabled', false);
                    statusBadge.removeClass('bg-danger').addClass('bg-success').text('RUNNING');
                } else {
                    stopBtn.hide();
                    startBtn.show().prop('disabled', false);
                    statusBadge.removeClass('bg-success').addClass('bg-danger').text('STOPPED');
                }
            } else {
                alert('Error: ' + resp.message);
                startBtn.prop('disabled', false); // Re-enable buttons on failure
                stopBtn.prop('disabled', false);
            }
        }).fail(function() {
            alert('A network or server error occurred.');
            startBtn.prop('disabled', false);
            stopBtn.prop('disabled', false);
        });
    }

    $('#startElectionBtn').on('click', function() {
        handleElectionAction('start', 'Are you sure you want to start the election? Users will be able to vote.');
    });

    $('#stopElectionBtn').on('click', function() {
        handleElectionAction('stop', 'Are you sure you want to stop the election? Voting will be disabled.');
    });

    $('#restartElectionBtn').on('click', function() {
        handleElectionAction('restart', 'DANGER: Are you absolutely sure you want to restart the election?\n\nThis will PERMANENTLY DELETE:\n- All cast votes\n- All blockchain records\n- All voter statuses\n\nThis action cannot be undone.');
    });

    // --- Registration Toggle Logic ---
    $('.toggle-reg-btn').on('click', function() {
        var btn = $(this);
        var type = btn.data('type'); // 'candidate' or 'voter'
        var status = btn.data('status'); // 'open' or 'closed'
        var settingKey = type + '_registration_status';
        
        btn.prop('disabled', true);

        $.ajax({
            url: 'API/manage_election.php',
            type: 'POST',
            data: { action: 'toggle_registration', setting_key: settingKey, status: status },
            dataType: 'json'
        }).done(function(resp) {
            if (resp.success) {
                alert(resp.message);
                window.location.reload(); // Reload to update UI state easily
            } else {
                alert('Error: ' + resp.message);
                btn.prop('disabled', false);
            }
        }).fail(function() {
            alert('Network error.');
            btn.prop('disabled', false);
        });
    });


    // --- Create Admin AJAX Logic (for Superadmin) ---
    $('#createAdminForm').on('submit', function(e) {
        e.preventDefault();

        var form = $(this);
        var btn = form.find('button[type="submit"]');
        var messageDiv = $('#createAdminMessage');
        var originalBtnText = btn.text();

        btn.prop('disabled', true).text('Creating...');
        messageDiv.html(''); // Clear previous messages

        $.ajax({
            url: 'API/create_admin.php',
            type: 'POST',
            data: form.serialize(),
            dataType: 'json'
        }).done(function(resp) {
            if (resp.success) {
                messageDiv.html('<div class="alert alert-success">' + resp.message + '</div>');
                form.trigger('reset'); // Clear the form on success
            } else {
                messageDiv.html('<div class="alert alert-danger">' + resp.message + '</div>');
            }
        }).fail(function() {
            messageDiv.html('<div class="alert alert-danger">A network or server error occurred.</div>');
        }).always(function() {
            // Re-enable the button and restore its text
            btn.prop('disabled', false).text(originalBtnText);
        });
    });

  </script>
</body>
</html>