<?php
session_start();
include("connect.php");

$username = trim($_POST['username'] ?? '');
$password = trim($_POST['password'] ?? '');

if (empty($username) || empty($password)) {
    echo '<script>alert("Username and password are required."); window.location = "/public/admin_login.html";</script>';
    exit();
}

$stmt = mysqli_prepare($connect, "SELECT id, username, password, role FROM admins WHERE username = ?");
if (!$stmt) {
    error_log("Admin login prepare failed: " . mysqli_error($connect));
    echo '<script>alert("A database error occurred. Please try again later."); window.location = "/public/admin_login.html";</script>';
    exit();
}

mysqli_stmt_bind_param($stmt, "s", $username);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

if ($result && mysqli_num_rows($result) > 0) {
    $admin_data = mysqli_fetch_assoc($result);

    // Verify the password against the stored hash
    if (password_verify($password, $admin_data['password'])) {
        // Password is correct, set session variables
        $_SESSION['admin_logged_in'] = true;
        $_SESSION['admin_username'] = $admin_data['username'];
        $_SESSION['admin_role'] = $admin_data['role']; // Store the role ('admin' or 'superadmin')

        header("Location: /public/admin_dashboard.php");
        exit();
    }
}

// If we reach here, it means the username was not found or the password was incorrect.
// We use a generic message to avoid revealing which one was wrong (user enumeration).
echo '
    <script>
        alert("Invalid credentials. Please try again.");
        window.location = "/public/admin_login.html";
    </script>
';

mysqli_stmt_close($stmt);
mysqli_close($connect);
?>