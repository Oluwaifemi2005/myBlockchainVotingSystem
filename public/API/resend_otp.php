<?php
session_start();
include("connect.php");

$email = $_POST['email'] ?? '';

if (empty($email)) {
    header("Location: ../verify_otp.php?error=Email required");
    exit();
}

// Check if user exists
$stmt = mysqli_prepare($connect, "SELECT ID FROM user WHERE email = ?");
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "s", $email);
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

        // --- Send Email (Using PHPMailer logic from login.php) ---
        $mail = null;
        // Try to locate PHPMailer using absolute paths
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
                $mail->Host       = SMTP_HOST;
                $mail->SMTPAuth   = true;
                $mail->Username   = SMTP_USER; 
                $mail->Password   = SMTP_PASS;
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
                $mail->Subject = 'Resent Login OTP';
                $mail->Body    = "Your new One-Time Password (OTP) is: <b>$otp</b><br><br>This code expires in 5 minutes.";
                
                $mail->send();
            } catch (Exception $e) {
                error_log("Message could not be sent. Mailer Error: {$mail->ErrorInfo}");
                error_log("Resent OTP for user " . $email . ": " . $otp);
                die("<h3>Email Error:</h3> " . $mail->ErrorInfo . "<br><br>If the error is 'SMTP connect() failed', try changing the port to 465 in the code.");
            }
        } else {
            error_log("PHPMailer not found. Searched paths: " . implode(", ", $possible_dirs));
            error_log("Resent OTP for user " . $email . ": " . $otp);
            die("<h3>Error: PHPMailer not found.</h3><p>The system could not find the PHPMailer library. Please ensure you have uploaded the 'PHPMailer' (or 'PHPMailer-master') folder into the 'public/API/' directory on your server.</p>");
        }

        header("Location: ../verify_otp.php?email=" . urlencode($email) . "&msg=resent");
        exit();
    }
    mysqli_stmt_close($stmt);
}

// If user not found or error
header("Location: ../verify_otp.php?email=" . urlencode($email));
exit();
?>