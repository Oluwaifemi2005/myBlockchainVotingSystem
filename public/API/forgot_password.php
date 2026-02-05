<?php
session_start();
include("connect.php");

$matricNo = trim($_POST['matric_number'] ?? '');
$email = trim($_POST['email'] ?? '');

if (empty($matricNo) || empty($email)) {
    echo '<script>alert("Please enter both your Matric Number and Email Address."); window.location = "../forgot_password.html";</script>';
    exit();
}

// Check if user exists with matching matric number AND email
$stmt = mysqli_prepare($connect, "SELECT ID FROM user WHERE matric_number = ? AND email = ?");
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "ss", $matricNo, $email);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    if ($row = mysqli_fetch_assoc($result)) {
        $userId = $row['ID'];
        
        // --- OTP GENERATION ---
        $otp = rand(100000, 999999);
        $otp_hash = password_hash((string)$otp, PASSWORD_DEFAULT);
        $otp_expires_at = date("Y-m-d H:i:s", strtotime("+5 minutes"));

        // Update DB
        $update_stmt = mysqli_prepare($connect, "UPDATE user SET otp_hash = ?, otp_expires_at = ? WHERE ID = ?");
        mysqli_stmt_bind_param($update_stmt, "ssi", $otp_hash, $otp_expires_at, $userId);
        mysqli_stmt_execute($update_stmt);
        mysqli_stmt_close($update_stmt);

        // --- Send Email (Using PHPMailer) ---
        // Standardized PHPMailer loading.
        // It's best to rename the 'PHPMailer-master' folder to 'PHPMailer'.
        $phpmailer_dir_simple = __DIR__ . '/PHPMailer/';
        $phpmailer_dir_master = __DIR__ . '/PHPMailer-master/';
        $phpmailer_dir = '';

        if (file_exists($phpmailer_dir_simple . 'src/PHPMailer.php')) {
            $phpmailer_dir = $phpmailer_dir_simple;
        } elseif (file_exists($phpmailer_dir_master . 'src/PHPMailer.php')) {
            $phpmailer_dir = $phpmailer_dir_master;
        }

        if ($phpmailer_dir !== '') {
            require_once $phpmailer_dir . 'src/Exception.php';
            require_once $phpmailer_dir . 'src/PHPMailer.php';
            require_once $phpmailer_dir . 'src/SMTP.php';
            $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        } else {
            $mail = null;
        }

        if ($mail) {
            try {
                $mail->isSMTP();
                $mail->Host       = SMTP_HOST;
                $mail->SMTPAuth   = true;
                $mail->Username   = SMTP_USER;
                $mail->Password   = SMTP_PASS;
                $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port       = 587;
                $mail->SMTPOptions = array('ssl' => array('verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true));

                $mail->setFrom(SMTP_FROM, SMTP_FROM_NAME);
                $mail->addAddress($email);

                $mail->isHTML(true);
                $mail->Subject = 'Password Reset OTP';
                $mail->Body    = "Your OTP to reset your password is: <b>$otp</b><br><br>Expires in 5 minutes.";
                
                $mail->send();
            } catch (Exception $e) {
                error_log("Mailer Error: {$mail->ErrorInfo}");
                echo '<script>alert("Error sending email. Please try again later."); window.location = "../forgot_password.html";</script>';
                exit();
            }
        } else {
            $error_message = "System Error: Email service is not configured correctly (PHPMailer not found).";
            error_log($error_message . " Searched in " . $phpmailer_dir_simple . " and " . $phpmailer_dir_master);
            echo '<script>alert("' . $error_message . ' Please contact the administrator."); window.location = "../forgot_password.html";</script>';
            exit();
        }

        // Redirect to verification
        header("Location: ../reset_password_verify.php?email=" . urlencode($email));
        exit();
    } else {
        echo '<script>alert("No account found with that Matric Number and Email combination."); window.location = "../forgot_password.html";</script>';
        exit();
    }
    mysqli_stmt_close($stmt);
} else {
    echo '<script>alert("Database error."); window.location = "../forgot_password.html";</script>';
}
?>