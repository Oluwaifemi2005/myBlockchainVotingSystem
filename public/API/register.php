<?php
session_start(); // Good practice to start session for potential future use (e.g., flash messages)
 include("connect.php");
$fName = trim($_POST['first_name']); // Also good practice for other inputs
$lName = trim($_POST['last_name']);
$matricNo = trim($_POST['matric_number']);
$phoneNo = trim($_POST['phone_number']);
$email = trim($_POST['email']);
$password = trim($_POST['password']);
$cPassword = trim($_POST['cPassword']);
$hashed_password = password_hash($password, PASSWORD_DEFAULT);
$photo = $_FILES['photo']['name'];
$tmp_name = $_FILES['photo']['tmp_name'];
$role = trim($_POST['role']);
// Safely get the position. If role is not '2' (Candidate), or if position is not set, default to an empty string.
$position = ($role == '2' && isset($_POST['position'])) ? trim($_POST['position']) : '';

// --- Check Registration Status ---
$setting_key = ($role == '2') ? 'candidate_registration_status' : 'voter_registration_status';
$reg_stmt = mysqli_prepare($connect, "SELECT setting_value FROM election_settings WHERE setting_key = ?");
if ($reg_stmt) {
    mysqli_stmt_bind_param($reg_stmt, "s", $setting_key);
    mysqli_stmt_execute($reg_stmt);
    $reg_result = mysqli_stmt_get_result($reg_stmt);
    $reg_row = mysqli_fetch_assoc($reg_result);
    $reg_status = $reg_row['setting_value'] ?? 'closed';
    mysqli_stmt_close($reg_stmt);

    if ($reg_status !== 'open') {
        $roleName = ($role == '2') ? 'Candidate' : 'Voter';
        echo '
            <script>
                alert("' . $roleName . ' registration is currently CLOSED by the admin.");
                window.location = "../registration.html";
            </script>
        ';
        exit();
    }
}

if ($password !== $cPassword) {
   echo '
      <script>
         alert("Password does not match!");
         window.location = "../registration.html";
      </script>
   ';
   exit();
 }

// --- Check for existing Matric Number ---
$check_stmt = mysqli_prepare($connect, "SELECT matric_number, email FROM user WHERE matric_number = ? OR email = ?");
if (!$check_stmt) {
    error_log("Prepare failed: (" . mysqli_errno($connect) . ") " . mysqli_error($connect));
    die("Database error. Please try again later.");
}

mysqli_stmt_bind_param($check_stmt, "ss", $matricNo, $email);
mysqli_stmt_execute($check_stmt);
$result = mysqli_stmt_get_result($check_stmt);

if (mysqli_num_rows($result) > 0) {
    $existing = mysqli_fetch_assoc($result);
    if ($existing['matric_number'] === $matricNo) {
        $errorMsg = "This Matriculation Number is already registered.";
    } else {
        $errorMsg = "This Email Address is already registered.";
    }
    echo '
        <script>
            alert("' . $errorMsg . ' Please use a different one or log in.");
            window.location = "../registration.html";
        </script>
    ';
    mysqli_stmt_close($check_stmt);
    exit();
}
mysqli_stmt_close($check_stmt);

// --- Proceed with registration using prepared statements ---
if (move_uploaded_file($tmp_name, "../UPLOADS/$photo")) {
    $insert_stmt = mysqli_prepare($connect, "INSERT INTO user(first_name, last_name, matric_number, phone_number, email, password, photo, role, status, votes, position) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 0, ?)");

    if (!$insert_stmt) {
        error_log("Prepare failed for insert: (" . mysqli_errno($connect) . ") " . mysqli_error($connect));
        die("Database error during registration. Please try again later.");
    }

    mysqli_stmt_bind_param($insert_stmt, "sssssssis", $fName, $lName, $matricNo, $phoneNo, $email, $hashed_password, $photo, $role, $position);

    if (mysqli_stmt_execute($insert_stmt)) {
        echo '
            <script>
                alert("Registration Successful!");
                window.location = "../";
            </script>
        ';
    } else {
        error_log("Execute failed for insert: " . mysqli_stmt_error($insert_stmt));
        echo '
            <script>
                alert("An error occurred during registration. Please check the details and try again.");
                window.location = "../registration.html";
            </script>
        ';
    }
    mysqli_stmt_close($insert_stmt);
} else {
    echo '<script>alert("Failed to upload photo."); window.location = "../registration.html";</script>';
}

mysqli_close($connect);
?>