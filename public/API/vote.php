<?php
session_start();
include('connect.php'); // Assuming this path is correct for vote.php
include('blockchain.php'); // Include the new blockchain logic

// Set header for JSON response
header('Content-Type: application/json');

$response = [
    'success' => false,
    'message' => 'An unknown error occurred.',
    'new_votes_data' => [], // To store new vote counts for each position
    'user_status_updated' => false,
];

// Check election status first
$election_status = get_election_status($connect);
if ($election_status !== 'running') {
    $response['message'] = 'The election is not currently active. Voting is closed.';
    echo json_encode($response);
    exit();
}

// Check if user is logged in
if (!isset($_SESSION['userdata'])) {
    $response['message'] = 'You must be logged in to vote.';
    echo json_encode($response);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $response['message'] = 'Invalid request method.';
    echo json_encode($response);
    exit();
}

$uid = $_SESSION['userdata']['ID'];
$selectedVotes = isset($_POST['votes']) ? $_POST['votes'] : []; // This will be an array like ['President' => '1', 'VP' => '5']

if (!is_array($selectedVotes) || empty($selectedVotes)) {
    $response['message'] = 'No votes selected or invalid format.';
    echo json_encode($response);
    exit();
}

// Start a transaction for atomicity
mysqli_begin_transaction($connect);
$all_votes_successful = true;
$voted_positions_in_this_batch = []; // Track positions voted for in this request
$original_user_status = $_SESSION['userdata']['status'];
$blockchain_transactions = []; // Array to hold all transactions for this one block

try {
    foreach ($selectedVotes as $position_name => $candidate_id_str) {
        $candidate_id = (int)$candidate_id_str;
        $position_name = trim($position_name);

        if ($candidate_id === 0 || empty($position_name)) {
            // Log this specific invalid vote, but try to continue with others if transaction allows
            error_log("Invalid candidate ID ($candidate_id) or position ('$position_name') received for user $uid.");
            $all_votes_successful = false; // Mark overall transaction as failed
            throw new Exception("Invalid vote data for position: " . htmlspecialchars($position_name)); // Throw to rollback
        }

        // --- Pre-check: Has this user already voted for this specific position? ---
        $check_vote_query = "SELECT COUNT(*) FROM user_votes WHERE user_id = ? AND position = ?";
        $stmt_check_vote = mysqli_prepare($connect, $check_vote_query);
        if ($stmt_check_vote) {
            mysqli_stmt_bind_param($stmt_check_vote, "is", $uid, $position_name);
            mysqli_stmt_execute($stmt_check_vote);
            $check_result = mysqli_stmt_get_result($stmt_check_vote);
            $row = mysqli_fetch_row($check_result);
            $already_voted_for_position = $row[0];
            mysqli_stmt_close($stmt_check_vote);

            if ($already_voted_for_position > 0) {
                // If user already voted for this position, skip this specific vote
                error_log("User $uid already voted for position '$position_name'. Skipping.");
                $response['message'] .= " You already voted for " . htmlspecialchars($position_name) . ".";
                continue; // Skip to the next vote in the batch
            }
        } else {
            throw new Exception('Database error during vote check for position ' . htmlspecialchars($position_name) . ': ' . mysqli_error($connect));
        }

        // 1. Get current votes for candidate to increment
        $get_current_votes_query = "SELECT votes FROM user WHERE ID = ?";
        $stmt_get_votes = mysqli_prepare($connect, $get_current_votes_query);
        if ($stmt_get_votes) {
            mysqli_stmt_bind_param($stmt_get_votes, "i", $candidate_id);
            mysqli_stmt_execute($stmt_get_votes);
            $result_get_votes = mysqli_stmt_get_result($stmt_get_votes);
            if ($row_votes = mysqli_fetch_assoc($result_get_votes)) {
                $current_gvotes = $row_votes['votes'];
            } else {
                throw new Exception('Candidate not found for ID: ' . $candidate_id);
            }
            mysqli_stmt_close($stmt_get_votes);
        } else {
            throw new Exception('Error preparing get current votes query: ' . mysqli_error($connect));
        }


        // 2. Update candidate's votes count
        $new_gvotes = $current_gvotes + 1;
        $update_candidate_query = "UPDATE user SET votes = ? WHERE ID = ?";
        $stmt_candidate = mysqli_prepare($connect, $update_candidate_query);
        if ($stmt_candidate) {
            mysqli_stmt_bind_param($stmt_candidate, "ii", $new_gvotes, $candidate_id);
            if (!mysqli_stmt_execute($stmt_candidate)) {
                throw new Exception('Failed to update candidate votes for ' . htmlspecialchars($position_name) . ': ' . mysqli_stmt_error($stmt_candidate));
            }
            mysqli_stmt_close($stmt_candidate);
        } else {
            throw new Exception('Error preparing update candidate query for ' . htmlspecialchars($position_name) . ': ' . mysqli_error($connect));
        }

        // 3. Insert a record into the user_votes pivot table
        // ANONYMITY: We store 0 for candidate_id to break the link between voter and candidate in this table.
        $anonymized_candidate_id = 0; 
        $insert_vote_query = "INSERT INTO user_votes (user_id, candidate_id, position) VALUES (?, ?, ?)";
        $stmt_insert_vote = mysqli_prepare($connect, $insert_vote_query);
        if ($stmt_insert_vote) {
            mysqli_stmt_bind_param($stmt_insert_vote, "iis", $uid, $anonymized_candidate_id, $position_name);
            if (!mysqli_stmt_execute($stmt_insert_vote)) {
                throw new Exception('Failed to insert vote record for ' . htmlspecialchars($position_name) . ': ' . mysqli_stmt_error($stmt_insert_vote));
            }
            mysqli_stmt_close($stmt_insert_vote);
        } else {
            throw new Exception('Error preparing insert vote query for ' . htmlspecialchars($position_name) . ': ' . mysqli_error($connect));
        }

        // 4. Prepare the transaction data for this vote and add it to our collection
        $blockchain_transactions[] = [
            'vote_id' => mysqli_insert_id($connect), // The ID from the user_votes table
            // 'voter_id' => $uid, // REMOVED FOR ANONYMITY
            'candidate_id' => $candidate_id,
            'position' => $position_name,
            'timestamp' => date('c') // ISO 8601 format timestamp
        ];

        // Record the successfully cast vote for the response
        $response['new_votes_data'][htmlspecialchars($position_name)] = [
            'candidate_id' => $candidate_id,
            'new_votes_count' => $new_gvotes
        ];
        $voted_positions_in_this_batch[] = $position_name;

        // Update session data for immediate UI reflection
        // We no longer update voted_candidate_ids with the specific candidate to maintain session anonymity as well

        if (!isset($_SESSION['voted_positions'])) {
            $_SESSION['voted_positions'] = [];
        }
        if (!in_array($position_name, $_SESSION['voted_positions'])) {
            $_SESSION['voted_positions'][] = $position_name;
        }
    } // End foreach ($selectedVotes)

    // 5. If there were new votes, add them all as a single block to the blockchain
    if (!empty($blockchain_transactions)) {
        if (!add_block($connect, $blockchain_transactions)) {
            // If adding the block fails, we must roll back everything.
            throw new Exception('Failed to record vote batch in the blockchain ledger.');
        }
    }

    // 6. Update voter's status to 1 IF it's their first vote in this session AND there were new votes cast
    if ($original_user_status == 0 && !empty($voted_positions_in_this_batch)) {
        $update_voter_status_query = "UPDATE user SET status = 1 WHERE ID = ? AND status = 0";
        $stmt_voter_status = mysqli_prepare($connect, $update_voter_status_query);
        if ($stmt_voter_status) {
            mysqli_stmt_bind_param($stmt_voter_status, "i", $uid);
            if (!mysqli_stmt_execute($stmt_voter_status)) {
                throw new Exception('Failed to update voter status: ' . mysqli_stmt_error($stmt_voter_status));
            }
            $rows_affected_by_status_update = mysqli_stmt_affected_rows($stmt_voter_status);
            mysqli_stmt_close($stmt_voter_status);

            if ($rows_affected_by_status_update > 0) {
                $_SESSION['userdata']['status'] = 1;
                $response['user_status_updated'] = true;
            }
        } else {
            throw new Exception('Error preparing update voter status query: ' . mysqli_error($connect));
        }
    }


    mysqli_commit($connect); // Commit transaction if all successful

    $response['success'] = true;
    if (empty($response['message'])) { // If no specific skips occurred
        $response['message'] = 'Votes cast successfully!';
    } else {
        $response['message'] = 'Some votes were skipped. ' . trim($response['message']);
    }


} catch (Exception $e) {
    mysqli_rollback($connect); // Rollback on any error
    $response['message'] = 'Voting failed: ' . $e->getMessage();
    error_log("Voting failed for user $uid: " . $e->getMessage());
}

echo json_encode($response);
exit();
?>