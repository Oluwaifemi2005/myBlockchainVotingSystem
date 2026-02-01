<?php
session_start();
include("connect.php");

header('Content-Type: application/json');

$response = ['success' => false, 'message' => 'An unknown error occurred.'];

// 1. Security Check: Ensure only an admin can run this.
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    $response['message'] = 'Unauthorized access.';
    http_response_code(403);
    echo json_encode($response);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $response['message'] = 'Invalid request method.';
    echo json_encode($response);
    exit();
}

$action = $_POST['action'] ?? '';

if (!in_array($action, ['start', 'stop', 'restart', 'toggle_registration'])) {
    $response['message'] = 'Invalid action specified.';
    echo json_encode($response);
    exit();
}

try {
    if ($action === 'restart') {
        // This is a highly destructive action, wrap it in a transaction.
        mysqli_begin_transaction($connect);

        // 1. Clear the blockchain
        if (!mysqli_query($connect, "TRUNCATE TABLE vote_blocks")) throw new Exception("Failed to clear blockchain: " . mysqli_error($connect));

        // 2. Clear the individual vote records
        if (!mysqli_query($connect, "TRUNCATE TABLE user_votes")) throw new Exception("Failed to clear vote records: " . mysqli_error($connect));

        // 3. Reset all user statuses to 'not voted'
        if (!mysqli_query($connect, "UPDATE user SET status = 0")) throw new Exception("Failed to reset user statuses: " . mysqli_error($connect));

        // 4. Reset all candidate vote counts to 0
        if (!mysqli_query($connect, "UPDATE user SET votes = 0 WHERE role = 2")) throw new Exception("Failed to reset candidate votes: " . mysqli_error($connect));

        // 5. Set election status to 'stopped'
        if (!mysqli_query($connect, "UPDATE election_settings SET setting_value = 'stopped' WHERE setting_key = 'election_status'")) throw new Exception("Failed to set election status: " . mysqli_error($connect));

        mysqli_commit($connect);

        $response['success'] = true;
        $response['message'] = "Election has been successfully restarted. All votes and records have been cleared.";
        // Reload the page to reflect all changes (cleared results, stopped status)
        $response['reload_page'] = true;

    } elseif ($action === 'toggle_registration') {
        $setting_key = $_POST['setting_key'] ?? '';
        $status = $_POST['status'] ?? '';

        if (!in_array($setting_key, ['candidate_registration_status', 'voter_registration_status']) || !in_array($status, ['open', 'closed'])) {
            throw new Exception("Invalid registration parameters.");
        }

        // Use INSERT ... ON DUPLICATE KEY UPDATE to ensure the setting is created if it doesn't exist
        $stmt = mysqli_prepare($connect, "INSERT INTO election_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        mysqli_stmt_bind_param($stmt, "sss", $setting_key, $status, $status);
        
        if (mysqli_stmt_execute($stmt)) {
            $response['success'] = true;
            $response['message'] = ucfirst(str_replace('_', ' ', $setting_key)) . " is now " . $status . ".";
        } else {
            throw new Exception("Failed to update registration status.");
        }
        mysqli_stmt_close($stmt);
    } else {
        // Handle 'start' and 'stop' actions
        $new_status = ($action === 'start') ? 'running' : 'stopped';
        $setting_key = 'election_status';

        // Use INSERT ... ON DUPLICATE KEY UPDATE here as well
        $stmt = mysqli_prepare($connect, "INSERT INTO election_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        if (!$stmt) {
            throw new Exception("Database prepare statement failed: " . mysqli_error($connect));
        }

        mysqli_stmt_bind_param($stmt, "sss", $setting_key, $new_status, $new_status);
        if (mysqli_stmt_execute($stmt)) {
            $response['success'] = true;
            $response['message'] = "Election has been successfully " . ($new_status === 'running' ? 'started' : 'stopped') . ".";
            $response['new_status'] = $new_status;
        } else {
            throw new Exception("Failed to update election status: " . mysqli_stmt_error($stmt));
        }
        mysqli_stmt_close($stmt);
    }
} catch (Exception $e) {
    // If any part of the restart transaction failed, roll it back.
    if ($action === 'restart') mysqli_rollback($connect);
    $response['message'] = $e->getMessage();
    error_log("Election Management Failed: " . $e->getMessage());
}

echo json_encode($response);
exit();