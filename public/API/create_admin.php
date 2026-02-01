<?php
session_start();
include("connect.php");

header('Content-Type: application/json');

$response = ['success' => false, 'message' => 'An unknown error occurred.'];

// 1. Security Check: Ensure only a SUPERADMIN can run this.
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true || !isset($_SESSION['admin_role']) || $_SESSION['admin_role'] !== 'superadmin') {
    $response['message'] = 'Unauthorized: You do not have permission to perform this action.';
    http_response_code(403);
    echo json_encode($response);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $response['message'] = 'Invalid request method.';
    echo json_encode($response);
    exit();
}

$username = trim($_POST['username'] ?? '');
$password = trim($_POST['password'] ?? '');
$role = trim($_POST['role'] ?? 'admin');

// 2. Validation
if (empty($username) || empty($password)) {
    $response['message'] = 'Username and password cannot be empty.';
    echo json_encode($response);
    exit();
}
if (strlen($password) < 8) {
    $response['message'] = 'Password must be at least 8 characters long.';
    echo json_encode($response);
    exit();
}
if (!in_array($role, ['admin', 'superadmin'])) {
    $response['message'] = 'Invalid role specified.';
    echo json_encode($response);
    exit();
}

// 3. Hash the password securely
$hashed_password = password_hash($password, PASSWORD_DEFAULT);

// 4. Insert into database using prepared statements
try {
    $stmt = mysqli_prepare($connect, "INSERT INTO admins (username, password, role) VALUES (?, ?, ?)");
    mysqli_stmt_bind_param($stmt, "sss", $username, $hashed_password, $role);

    if (mysqli_stmt_execute($stmt)) {
        $response['success'] = true;
        $response['message'] = "Admin '{$username}' created successfully.";
    } else {
        // Check for duplicate username error (MySQL error code 1062)
        if (mysqli_errno($connect) == 1062) {
            throw new Exception("Username '{$username}' already exists.");
        }
        throw new Exception("Database error: " . mysqli_stmt_error($stmt));
    }
    mysqli_stmt_close($stmt);
} catch (Exception $e) {
    $response['message'] = $e->getMessage();
    error_log("Admin Creation Failed: " . $e->getMessage());
}

echo json_encode($response);
?>