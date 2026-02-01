<?php
session_start();
include("connect.php");

header('Content-Type: application/json');

$response = ['success' => false, 'message' => 'An unknown error occurred.'];

// 1. Security Check: Ensure only an admin can run this.
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    $response['message'] = 'Unauthorized access.';
    http_response_code(403);
    echo json_encode($response);
    exit();
}

try {
    // 2. Fetch Election Winners
    $winners_by_position = [];
    $query = "
        SELECT t1.first_name, t1.last_name, t1.position, t1.votes
        FROM user t1
        INNER JOIN (
            SELECT position, MAX(votes) as max_votes
            FROM user
            WHERE role = 2
            GROUP BY position
        ) t2 ON t1.position = t2.position AND t1.votes = t2.max_votes
        WHERE t1.role = 2 AND t1.votes > 0
        ORDER BY t1.position ASC
    ";
    $result = mysqli_query($connect, $query);
    if (!$result) {
        throw new Exception("Database error fetching winners: " . mysqli_error($connect));
    }
    while ($row = mysqli_fetch_assoc($result)) {
        $winners_by_position[$row['position']][] = $row; // Handle ties
    }

    if (empty($winners_by_position)) {
        throw new Exception("No winners found. Ensure votes have been cast.");
    }

    // 3. Construct the HTML Email Body
    $email_subject = "Official Election Results Announcement";
    $email_body = "<html><body style='font-family: sans-serif; line-height: 1.6;'>";
    $email_body .= "<h2>Election Results Are In!</h2>";
    $email_body .= "<p>The votes have been counted. Here are the official winners for each position:</p>";
    $email_body .= "<table border='1' cellpadding='10' cellspacing='0' style='border-collapse: collapse; width: 100%;'>";
    $email_body .= "<thead style='background-color: #f2f2f2;'><tr><th>Position</th><th>Winner(s)</th><th>Votes</th></tr></thead><tbody>";

    foreach ($winners_by_position as $position => $winners) {
        $winner_names = [];
        foreach ($winners as $winner) {
            $winner_names[] = htmlspecialchars($winner['first_name'] . ' ' . $winner['last_name']);
        }
        
        $position_display = htmlspecialchars($position);
        if (count($winners) > 1) {
            $position_display .= " <span style='color:red; font-weight:bold;'>(TIE)</span>";
        }

        $email_body .= "<tr>";
        $email_body .= "<td><strong>" . $position_display . "</strong></td>";
        $email_body .= "<td>" . implode('<br>', $winner_names) . "</td>";
        $email_body .= "<td>" . htmlspecialchars($winners[0]['votes']) . "</td>";
        $email_body .= "</tr>";
    }

    $email_body .= "</tbody></table>";
    $email_body .= "<p>Thank you to everyone who participated in this election.</p>";
    $email_body .= "</body></html>";

    // 4. Fetch all user emails
    $user_emails = [];
    $email_result = mysqli_query($connect, "SELECT email FROM user WHERE email IS NOT NULL AND email != ''");
    if ($email_result) {
        while ($row = mysqli_fetch_assoc($email_result)) {
            $user_emails[] = $row['email'];
        }
    }

    // 5. Send the email to all users
    $sent_count = 0;
    
    // Locate PHPMailer
    $mail = null;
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

    if ($mail && !empty($user_emails)) {
        // Server settings
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USER;
        $mail->Password   = SMTP_PASS;
        $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;
        $mail->SMTPOptions = array('ssl' => array('verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true));

        $mail->setFrom(SMTP_FROM, SMTP_FROM_NAME);
        $mail->addAddress(SMTP_FROM, 'Admin'); // Send to admin, BCC everyone else
        
        foreach ($user_emails as $email) {
            $mail->addBCC($email);
        }

        $mail->isHTML(true);
        $mail->Subject = $email_subject;
        $mail->Body    = $email_body;

        $mail->send();
        $sent_count = count($user_emails);
    } elseif (!$mail) {
        throw new Exception("PHPMailer library not found.");
    }

    $response['success'] = true;
    $response['message'] = "Emails sent successfully.";
    $response['emails_sent_count'] = $sent_count;

} catch (Exception $e) {
    $response['message'] = $e->getMessage();
    error_log("Email Announcement Failed: " . $e->getMessage());
}

echo json_encode($response);
?>