<?php
session_start();
include("API/connect.php");

$email = $_GET['email'] ?? '';
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email']);
    $otp_input = trim($_POST['otp']);

    if (empty($email) || empty($otp_input)) {
        $error = "Please enter the OTP sent to your email.";
    } else {
        // Fetch user OTP data
        $stmt = mysqli_prepare($connect, "SELECT ID, matric_number, email, password, role, photo, first_name, last_name, status, otp_hash, otp_expires_at FROM user WHERE email = ?");
        mysqli_stmt_bind_param($stmt, "s", $email);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        if ($result && mysqli_num_rows($result) > 0) {
            $userdata = mysqli_fetch_assoc($result);
            $current_time = date("Y-m-d H:i:s");

            // Verify OTP and Expiry
            if ($userdata['otp_hash'] && password_verify($otp_input, $userdata['otp_hash'])) {
                if ($userdata['otp_expires_at'] > $current_time) {
                    // --- OTP VALID: PROCEED TO LOGIN ---
                    
                    // Clear OTP to prevent reuse
                    mysqli_query($connect, "UPDATE user SET otp_hash = NULL, otp_expires_at = NULL WHERE ID = {$userdata['ID']}");

                    $_SESSION['userdata'] = $userdata;

                    // --- Fetch Candidates Data ---
                    $groups_stmt = mysqli_prepare($connect, "SELECT ID, photo, first_name, last_name, votes, position FROM user WHERE role = 2");
                    if ($groups_stmt) {
                        mysqli_stmt_execute($groups_stmt);
                        $groups_result = mysqli_stmt_get_result($groups_stmt);
                        $raw_groupsdata = mysqli_fetch_all($groups_result, MYSQLI_ASSOC);
                        mysqli_stmt_close($groups_stmt);

                        $grouped_groupsdata = [];
                        foreach ($raw_groupsdata as $candidate) {
                            $position = $candidate['position'];
                            if (!isset($grouped_groupsdata[$position])) {
                                $grouped_groupsdata[$position] = [];
                            }
                            $grouped_groupsdata[$position][] = $candidate;
                        }
                        $_SESSION['groupsdata'] = $grouped_groupsdata;
                    }

                    // --- Fetch Voted Positions (ANONYMOUS MODE) ---
                    // We only track WHICH positions they voted for, not WHO they voted for.
                    $loggedInUserId = $userdata['ID'];
                    $voted_positions_query = "SELECT DISTINCT position FROM user_votes WHERE user_id = ?";
                    $stmt_voted_positions = mysqli_prepare($connect, $voted_positions_query);
                    if ($stmt_voted_positions) {
                        mysqli_stmt_bind_param($stmt_voted_positions, "i", $loggedInUserId);
                        mysqli_stmt_execute($stmt_voted_positions);
                        $voted_result_positions = mysqli_stmt_get_result($stmt_voted_positions);

                        $voted_positions = [];
                        while ($row = mysqli_fetch_assoc($voted_result_positions)) {
                            $voted_positions[] = $row['position'];
                        }
                        mysqli_stmt_close($stmt_voted_positions);
                        $_SESSION['voted_positions'] = $voted_positions;
                    }
                    
                    // Initialize empty voted_candidate_ids because we are anonymizing
                    $_SESSION['voted_candidate_ids'] = []; 

                    header("location: dashboard.php");
                    exit();
                } else {
                    $error = "OTP has expired. Please login again.";
                }
            } else {
                $error = "Invalid OTP.";
            }
        } else {
            $error = "User not found.";
        }
    }
}

if (isset($_GET['msg']) && $_GET['msg'] === 'resent') {
    $success = "A new OTP has been sent to your email.";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify OTP</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            display: flex;
            align-items: center;
            justify-content: center;
            height: 100vh;
            background-color: #f5f7fb;
        }
        .otp-card {
            width: 100%;
            max-width: 400px;
            padding: 2rem;
            background: white;
            border-radius: 8px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
    </style>
</head>
<body>
    <div class="otp-card">
        <h3 class="text-center mb-4">Two-Factor Authentication</h3>
        <p class="text-muted text-center mb-4">Please enter the OTP sent to <strong><?php echo htmlspecialchars($email); ?></strong></p>
        
        <?php if($error): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>
        <?php if($success): ?>
            <div class="alert alert-success"><?php echo $success; ?></div>
        <?php endif; ?>

        <form method="POST" action="">
            <input type="hidden" name="email" value="<?php echo htmlspecialchars($email); ?>">
            <div class="mb-3">
                <label for="otp" class="form-label">One-Time Password</label>
                <input type="text" class="form-control text-center fs-4" id="otp" name="otp" maxlength="6" placeholder="000000" required autofocus>
            </div>
            <button type="submit" class="btn btn-primary w-100 py-2">Verify & Login</button>
        </form>
        <form action="API/resend_otp.php" method="POST" class="text-center mt-3">
            <input type="hidden" name="email" value="<?php echo htmlspecialchars($email); ?>">
            <button type="submit" class="btn btn-link text-decoration-none">Resend OTP</button>
        </form>
        <div class="text-center mt-3">
            <a href="index.html" class="text-decoration-none small">Back to Login</a>
        </div>
    </div>
</body>
</html>