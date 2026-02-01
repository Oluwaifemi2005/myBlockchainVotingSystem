<?php
session_start();
include("API/connect.php");

if (!isset($_SESSION['userdata'])) {
    header('location: ../public/login.html');
    exit();
}

$userdata = $_SESSION['userdata'];
$groupsdata_by_position = $_SESSION['groupsdata'] ?? [];
$voted_positions = $_SESSION['voted_positions'] ?? [];

$status_badge = ($userdata['status'] == 0)
    ? '<span class="badge bg-danger">Not Voted</span>'
    : '<span class="badge bg-success">Voted</span>';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Dashboard</title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    body { font-family: 'Inter', system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial; background: #f5f7fb; }
    .topbar { background: white; border-bottom: 1px solid #e9edf2; }
    .profile-card { min-height: 260px; }
    .candidate-card { background: white; border: 1px solid #eef1f6; border-radius: 8px; padding: 14px; margin-bottom: 12px; }
    .candidate-img { width:84px; height:84px; object-fit:cover; border-radius:8px; }
    .position-header { display:flex; justify-content:space-between; align-items:center; gap:12px; }
    .small-muted { color:#6c757d; font-size:0.9rem; }
    #submitAllVotesBtn { min-width: 220px; }
    .vote-count { font-weight:600; color:#0d6efd; }
    .badge-position { background:#eef6ff; color:#0d6efd; padding:6px 10px; border-radius:999px; font-weight:600; }
    @media (max-width: 991px) { .profile-card { margin-bottom: 20px; } }
  </style>
</head>
<body>
  <header class="topbar py-3 mb-4">
    <div class="container d-flex align-items-center justify-content-between">
      <a href="../" class="text-decoration-none"><h4 class="mb-0">Online Voting System</h4></a>
      <div>
        <a href="logout.php" class="btn btn-outline-secondary btn-sm">Logout</a>
      </div>
    </div>
  </header>

  <main class="container">
    <div class="row g-4">
      <div class="col-lg-4">
        <div class="card profile-card p-3 shadow-sm">
          <div class="text-center">
            <img src="../public/UPLOADS/<?php echo htmlspecialchars($userdata['photo']); ?>"
                 alt="Profile" class="rounded-circle mb-3" width="120" height="120" style="object-fit:cover;">
            <h5 class="mb-0"><?php echo htmlspecialchars($userdata['first_name'] . ' ' . $userdata['last_name']); ?></h5>
            <p class="small-muted mb-1"><?php echo htmlspecialchars($userdata['matric_number']); ?></p>
            <p class="small-muted mb-2"><?php echo htmlspecialchars($userdata['email']); ?></p>
            <div><?php echo $status_badge; ?></div>
          </div>
          <hr>
          <div class="small-muted">Tip: Choose one candidate per position and click "Submit Selected Votes".</div>
        </div>
      </div>

      <div class="col-lg-8">
        <div class="card p-3 shadow-sm">
          <h5 class="mb-3">Candidates</h5>

          <div id="positions-list">
            <?php if (!empty($groupsdata_by_position)): ?>
              <?php
                $all_positions_voted = true;
                foreach ($groupsdata_by_position as $position_name => $candidates_in_position):
                  $user_voted_position = in_array($position_name, $voted_positions);
                  if (!$user_voted_position) $all_positions_voted = false;
              ?>
                <section class="mb-4 position-section" data-position="<?php echo htmlspecialchars($position_name); ?>">
                  <div class="position-header mb-2">
                    <div>
                      <span class="badge-position me-2"><?php echo strtoupper(htmlspecialchars($position_name)); ?></span>
                      <span class="small-muted">Candidates</span>
                    </div>
                    <?php if ($user_voted_position): ?>
                      <div><span class="badge bg-light text-success">Already Voted</span></div>
                    <?php endif; ?>
                  </div>

                  <?php foreach ($candidates_in_position as $candidate_data):
                    $cid = $candidate_data['ID'];
                  ?>
                    <div class="candidate-card d-flex align-items-center" data-candidate-id="<?php echo htmlspecialchars($cid); ?>" data-position-name="<?php echo htmlspecialchars($position_name); ?>">
                      <img src="../public/UPLOADS/<?php echo htmlspecialchars($candidate_data['photo']); ?>" class="candidate-img me-3" alt="Candidate">
                      <div class="flex-grow-1">
                        <div class="d-flex justify-content-between align-items-center">
                          <div>
                            <div class="fw-semibold"><?php echo htmlspecialchars($candidate_data['first_name'] . ' ' . $candidate_data['last_name']); ?></div>
                            <div class="small-muted">For <?php echo htmlspecialchars($candidate_data['position']); ?></div>
                          </div>
                          <div class="text-end" style="display: none;">
                            <div class="vote-count" id="votes-<?php echo htmlspecialchars($cid); ?>"></div>
                            <div class="small-muted">votes</div>
                          </div>
                        </div>
                        <div class="mt-2">
                          <?php if ($user_voted_position): ?>
                             <button class="btn btn-sm btn-outline-secondary" disabled>Already Voted</button>
                          <?php else: ?>
                            <div class="form-check form-check-inline">
                              <input class="form-check-input candidate-radio" type="radio"
                                     name="vote_for_<?php echo htmlspecialchars(str_replace(' ', '_', $position_name)); ?>"
                                     id="candidate_<?php echo htmlspecialchars($cid); ?>"
                                     value="<?php echo htmlspecialchars($cid); ?>"
                                     data-position-name="<?php echo htmlspecialchars($position_name); ?>">
                              <label class="form-check-label small-muted" for="candidate_<?php echo htmlspecialchars($cid); ?>">Select</label>
                            </div>
                          <?php endif; ?>
                        </div>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </section>
              <?php endforeach; ?>
            <?php else: ?>
              <p class="small-muted">No candidates available. Please ensure there are users with role = 2 and a position assigned.</p>
            <?php endif; ?>
          </div>

          <div class="d-flex justify-content-end mt-3">
            <?php if (!empty($groupsdata_by_position) && !$all_positions_voted): ?>
              <button id="submitAllVotesBtn" class="btn btn-primary">Submit Selected Votes</button>
            <?php else: ?>
              <div class="small-muted">You have voted in all available positions or there are no positions.</div>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </main>

  <script src="https://ajax.googleapis.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
  <script>
    $(function() {
      $('#submitAllVotesBtn').on('click', function() {
        var selectedVotes = {};
        var missing = false;

        // gather selected radios — only validate sections that have radios (i.e. not already-voted)
        $('.position-section').each(function() {
          var pos = $(this).data('position');
          var radios = $(this).find('.candidate-radio');

          // skip positions where there are no radio inputs (user already voted for that position)
          if (radios.length === 0) {
            return true; // continue
          }

          var checked = radios.filter(':checked');
          if (checked.length === 0) {
            missing = true;
            // continue iterating to collect other issues (but we already know it's invalid)
            return true;
          }

          selectedVotes[pos] = checked.val();
        });

        if (Object.keys(selectedVotes).length === 0) {
          alert('Please select at least one candidate to vote.');
          return;
        }
        if (missing) {
          alert('Please choose a candidate for every available position before submitting.');
          return;
        }

        var btn = $(this);
        btn.prop('disabled', true).text('Submitting...');

        $.ajax({
          url: 'API/vote.php',
          type: 'POST',
          data: { votes: selectedVotes },
          dataType: 'json'
        }).done(function(resp) {
          // Treat server success as success regardless of its message text
          if (resp.success) {
            // Log original server message for debugging if it mentions skipped votes
            if (resp.message && /skip|skipp|skipped/i.test(resp.message)) {
              console.warn('Server reported skipped votes:', resp.message);
            }

            // Normalize user-facing message
            var userMessage = 'Votes submitted successfully.';
            if (!resp.new_votes_data || Object.keys(resp.new_votes_data).length === 0) {
              // fallback to server message if no updated vote data returned
              userMessage = resp.message || userMessage;
            }

            // Redirect to the thank you page
            window.location.href = 'thank_you.php';

            // update UI per response.new_votes_data
            if (resp.new_votes_data) {
              for (var pos in resp.new_votes_data) {
                if (!resp.new_votes_data.hasOwnProperty(pos)) continue;
                var info = resp.new_votes_data[pos];
                var cid = info.candidate_id;
                var newCount = info.new_votes_count;
                $('#votes-' + cid).text(newCount);

                // replace radios in that position with badges/buttons
                $('.position-section[data-position="' + pos + '"]').find('.candidate-card').each(function() {
                  var curCid = $(this).data('candidate-id');
                  // replace any form control (radio / form-check) with final states
                  $(this).find('.form-check, .candidate-radio, .form-check-input').first().replaceWith('<button class="btn btn-sm btn-outline-secondary" disabled>Already Voted</button>');
                });
              }
            }

            if (resp.user_status_updated) {
              // update profile status badge
              $('.profile-card').find('.badge').first().remove();
              $('.profile-card .text-center').append('<div class="mt-2"><span class="badge bg-success">Voted</span></div>');
            }

            // hide submit if no radios left
            if ($('.candidate-radio').length === 0) {
              btn.hide();
            } else {
              btn.prop('disabled', false).text('Submit Selected Votes');
            }
          } else {
            // server reported failure
            alert(resp.message || 'Voting failed. Please try again.');
            btn.prop('disabled', false).text('Submit Selected Votes');
          }
        }).fail(function() {
          alert('Network error. Please try again.');
          btn.prop('disabled', false).text('Submit Selected Votes');
        });
      });
    });
  </script>
</body>
</html>