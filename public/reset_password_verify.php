<?php
session_start();
include("API/connect.php");

$email = $_GET['email'] ?? '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email']);
    $otp_input = trim($_POST['otp']);

    $stmt = mysqli_prepare($connect, "SELECT ID, otp_hash, otp_expires_at FROM user WHERE email = ?");
    mysqli_stmt_bind_param($stmt, "s", $email);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    if ($result && mysqli_num_rows($result) > 0) {
        $userdata = mysqli_fetch_assoc($result);
        $current_time = date("Y-m-d H:i:s");

        if ($userdata['otp_hash'] && password_verify($otp_input, $userdata['otp_hash'])) {
            if ($userdata['otp_expires_at'] > $current_time) {
                // OTP Valid: Set session flag to allow password change
                $_SESSION['reset_email'] = $email;
                $_SESSION['reset_authorized'] = true;
                header("Location: reset_password.php");
                exit();
            } else {
                $error = "OTP has expired.";
            }
        } else {
            $error = "Invalid OTP.";
        }
    } else {
        $error = "User not found.";
    }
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
        body { display: flex; align-items: center; justify-content: center; height: 100vh; background-color: #f5f7fb; }
        .card { width: 100%; max-width: 400px; padding: 2rem; border-radius: 8px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); }
    </style>
</head>
<body>
    <div class="card bg-white">
        <h3 class="text-center mb-3">Verify OTP</h3>
        <p class="text-muted text-center">Enter the code sent to <strong><?php echo htmlspecialchars($email); ?></strong></p>
        
        <?php if($error): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>

        <form method="POST" action="">
            <input type="hidden" name="email" value="<?php echo htmlspecialchars($email); ?>">
            <div class="mb-3">
                <input type="text" class="form-control text-center fs-4" name="otp" maxlength="6" placeholder="000000" required autofocus>
            </div>
            <button type="submit" class="btn btn-primary w-100">Verify</button>
        </form>
        <div class="text-center mt-3"><a href="forgot_password.html" class="text-decoration-none">Resend / Try Again</a></div>
    </div>
</body>
</html>