<?php
session_start();
include("connect.php");

$matricNo = trim($_POST['matric_number'] ?? '');
$email = trim($_POST['email'] ?? '');
$password = trim($_POST['password'] ?? '');
$role = trim($_POST['role'] ?? ''); // Assuming 'role' is also a user input for login

if (empty($matricNo) || empty($email) || empty($password) || empty($role)) {
    echo '
        <script>
            alert("Please fill in all the required fields.");
            window.location = "../";
        </script>
    ';
    exit();
}

// Ensure 'role' is an integer if stored as such, or escape if string
$role = (int)$role;

// Prepare statement to fetch user data including ID, HASHED password, and status
// IMPORTANT: Add 'ID' to the SELECT list!
$stmt = mysqli_prepare($connect, "SELECT ID, matric_number, email, password, role, photo, first_name, last_name, status FROM user WHERE matric_number = ? AND email = ? AND role = ?");

if ($stmt === false) {
    echo '
        <script>
            alert("Database error: Unable to prepare statement. Please try again later.");
            window.location = "../";
        </script>
    ';
    exit();
}

mysqli_stmt_bind_param($stmt, "ssi", $matricNo, $email, $role);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

if ($result && mysqli_num_rows($result) > 0) {
    $userdata = mysqli_fetch_assoc($result);

    if (password_verify($password, $userdata['password'])) {
        // Password matches! Login successful.

        // --- OTP GENERATION ---
        $otp = rand(100000, 999999);
        $otp_hash = password_hash((string)$otp, PASSWORD_DEFAULT);
        $otp_expires_at = date("Y-m-d H:i:s", strtotime("+5 minutes"));

        // Store OTP hash and expiry in database
        $update_otp_stmt = mysqli_prepare($connect, "UPDATE user SET otp_hash = ?, otp_expires_at = ? WHERE ID = ?");
        mysqli_stmt_bind_param($update_otp_stmt, "ssi", $otp_hash, $otp_expires_at, $userdata['ID']);
        mysqli_stmt_execute($update_otp_stmt);
        mysqli_stmt_close($update_otp_stmt);

        // --- Send OTP via Email (Using PHPMailer) ---
        // NOTE: You must download PHPMailer and place it in public/API/PHPMailer/
        
        $mail = null;
        // Try to locate PHPMailer using absolute paths to avoid "path not found" errors
        $possible_dirs = [
            __DIR__ . '/PHPMailer/',
            __DIR__ . '/PHPMailer-master/',
            __DIR__ . '/../PHPMailer/',
            __DIR__ . '/../PHPMailer-master/',
            __DIR__ . '/phpmailer/',
            __DIR__ . '/../phpmailer/',
            __DIR__ . '/PHPMailer-master/PHPMailer-master/',
            __DIR__ . '/PHPMailer/PHPMailer/'
        ];

        foreach ($possible_dirs as $dir) {
            if (file_exists($dir . 'src/PHPMailer.php')) {
                require_once $dir . 'src/Exception.php';
                require_once $dir . 'src/PHPMailer.php';
                require_once $dir . 'src/SMTP.php';
                $mail = new PHPMailer\PHPMailer\PHPMailer(true);
                break;
            }
        }

        if ($mail) {
            try {
                // Server settings
                $mail->isSMTP();
                $mail->Host       = SMTP_HOST;                     // Set the SMTP server to send through
                $mail->SMTPAuth   = true;                                   // Enable SMTP authentication
                $mail->Username   = SMTP_USER;         // SMTP username
                $mail->Password   = SMTP_PASS;              // SMTP password (use App Password)
                $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port       = 587;
                
                // Fix for XAMPP SSL certificate issues
                $mail->SMTPOptions = array(
                    'ssl' => array(
                        'verify_peer' => false,
                        'verify_peer_name' => false,
                        'allow_self_signed' => true
                    )
                );

                // Recipients
                $mail->setFrom(SMTP_FROM, SMTP_FROM_NAME);
                $mail->addAddress($email);

                // Content
                $mail->isHTML(true);
                $mail->Subject = 'Your Login OTP';
                $mail->Body    = "Your One-Time Password (OTP) for login is: <b>$otp</b><br><br>This code expires in 5 minutes.";
                
                $mail->send();
            } catch (Exception $e) {
                error_log("Message could not be sent. Mailer Error: {$mail->ErrorInfo}");
                error_log("OTP for user " . $email . ": " . $otp); // Fallback log
            }
        } else {
            // PHPMailer not found, fallback to logs
            error_log("PHPMailer not found in API directory. Searched paths: " . implode(", ", $possible_dirs));
            error_log("OTP for user " . $email . ": " . $otp); // Log OTP for testing purposes
        }

        // Redirect to OTP verification page
        header("location: ../verify_otp.php?email=" . urlencode($email));
        exit();

    } else {
        // Password does NOT match
        echo '
            <script>
                alert("Invalid credentials. Please check your password.");
                window.location = "../";
            </script>
        ';
        exit();
    }
} else {
    // No user found with the given matricNo, email, and role
    echo '
        <script>
            alert("Invalid credentials. User not found with that Matric Number, Email, and Role.");
            window.location = "../";
        </script>
    ';
    exit();
}

mysqli_stmt_close($stmt); // Close the main login statement
mysqli_close($connect); // Close the database connection
?>