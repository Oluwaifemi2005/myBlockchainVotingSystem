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

$stmt = mysqli_prepare($connect, "UPDATE admins SET password = ? WHERE username = ?");

if ($stmt) {
    mysqli_stmt_bind_param($stmt, "ss", $hashed_password, $admin_username);
    mysqli_stmt_execute($stmt);

    if (mysqli_stmt_affected_rows($stmt) > 0) {
        echo "<h2>Success!</h2>";
        echo "<p>The password for user '<strong>" . htmlspecialchars($admin_username) . "</strong>' has been reset.</p>";
        echo "<p>You can now log in with the password: <strong>" . htmlspecialchars($new_password) . "</strong></p>";
        echo "<p style='color:red;'><strong>IMPORTANT:</strong> For security, please delete this file (<code>FIX_admin_password.php</code>) now.</p>";
    } else {
        echo "<h2>Warning:</h2> <p>The user '<strong>" . htmlspecialchars($admin_username) . "</strong>' was not found in the database. The password was not reset. Please ensure the user exists in the 'admins' table.</p>";
    }
    mysqli_stmt_close($stmt);
} else {
    echo "<h2>Database Error:</h2> <p>Could not prepare the SQL statement. Error: " . mysqli_error($connect) . "</p>";
}

mysqli_close($connect);
?>