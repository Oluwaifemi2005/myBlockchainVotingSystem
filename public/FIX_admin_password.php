<?php
include("API/connect.php");

/**
 * This is a one-time use script to securely reset the superadmin password.
 * After running this script successfully, you should delete it from your server.
 */

$admin_username = 'superadmin';
$new_password   = 'ChangeMe123!'; // Changed for security before deployment

// Securely hash the new password
$hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

if (!$hashed_password) {
    die("<h2>Error:</h2> <p>Could not hash the password. Please check your PHP installation.</p>");
}

// Check if the user exists first
$check_stmt = mysqli_prepare($connect, "SELECT id FROM admins WHERE username = ?");
mysqli_stmt_bind_param($check_stmt, "s", $admin_username);
mysqli_stmt_execute($check_stmt);
mysqli_stmt_store_result($check_stmt);
$user_exists = mysqli_stmt_num_rows($check_stmt) > 0;
mysqli_stmt_close($check_stmt);

if ($user_exists) {
    // Update existing user
    $stmt = mysqli_prepare($connect, "UPDATE admins SET password = ? WHERE username = ?");
    mysqli_stmt_bind_param($stmt, "ss", $hashed_password, $admin_username);
} else {
    // Create new user
    $stmt = mysqli_prepare($connect, "INSERT INTO admins (username, password, role) VALUES (?, ?, 'superadmin')");
    mysqli_stmt_bind_param($stmt, "ss", $admin_username, $hashed_password);
}

if ($stmt && mysqli_stmt_execute($stmt)) {
        echo "<h2>Success!</h2>";
        echo "<p>The account for '<strong>" . htmlspecialchars($admin_username) . "</strong>' has been " . ($user_exists ? "updated" : "created") . ".</p>";
        echo "<p>You can now log in with the password: <strong>" . htmlspecialchars($new_password) . "</strong></p>";
        echo "<p style='color:red;'><strong>IMPORTANT:</strong> For security, please delete this file (<code>FIX_admin_password.php</code>) now.</p>";
    mysqli_stmt_close($stmt);
} else {
    echo "<h2>Error:</h2> <p>Database operation failed: " . mysqli_error($connect) . "</p>";
}

mysqli_close($connect);
?>