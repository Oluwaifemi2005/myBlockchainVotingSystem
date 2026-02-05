<?php
session_start();
include("connect.php");

if (!isset($_SESSION['reset_authorized']) || $_SESSION['reset_authorized'] !== true || !isset($_SESSION['reset_email'])) {
    header("Location: ../forgot_password.html");
    exit();
}

$email = $_SESSION['reset_email'];
$password = $_POST['password'];
$cPassword = $_POST['cPassword'];

if ($password !== $cPassword) {
    echo '<script>alert("Passwords do not match!"); window.location = "../reset_password.php";</script>';
    exit();
}

$hashed_password = password_hash($password, PASSWORD_DEFAULT);

// Update password and clear OTP fields
$stmt = mysqli_prepare($connect, "UPDATE user SET password = ?, otp_hash = NULL, otp_expires_at = NULL WHERE email = ?");
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "ss", $hashed_password, $email);
    if (mysqli_stmt_execute($stmt)) {
        // Cleanup session
        unset($_SESSION['reset_authorized']);
        unset($_SESSION['reset_email']);
        
        echo '<script>alert("Password updated successfully! Please login."); window.location = "../index.html";</script>';
    } else {
        echo '<script>alert("Failed to update password."); window.location = "../reset_password.php";</script>';
    }
    mysqli_stmt_close($stmt);
} else {
    echo '<script>alert("Database error."); window.location = "../reset_password.php";</script>';
}
?>