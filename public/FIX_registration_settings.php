<?php
include("API/connect.php");

echo "<h2>Fixing Registration Settings...</h2>";

// 1. Ensure election_settings table exists
$table_check = mysqli_query($connect, "SHOW TABLES LIKE 'election_settings'");
if (mysqli_num_rows($table_check) == 0) {
    $sql = "CREATE TABLE IF NOT EXISTS `election_settings` (
      `id` int(11) NOT NULL AUTO_INCREMENT,
      `setting_key` varchar(50) NOT NULL,
      `setting_value` varchar(50) NOT NULL,
      PRIMARY KEY (`id`),
      UNIQUE KEY `setting_key` (`setting_key`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
    if (mysqli_query($connect, $sql)) {
        echo "<p style='color:green'>Created missing table 'election_settings'.</p>";
    } else {
        die("<p style='color:red'>Error creating table: " . mysqli_error($connect) . "</p>");
    }
}

// 2. Update Settings to OPEN
$settings = [
    'candidate_registration_status' => 'open',
    'voter_registration_status' => 'open'
];

foreach ($settings as $key => $value) {
    // Check if exists
    $check_stmt = mysqli_prepare($connect, "SELECT id FROM election_settings WHERE setting_key = ?");
    mysqli_stmt_bind_param($check_stmt, "s", $key);
    mysqli_stmt_execute($check_stmt);
    mysqli_stmt_store_result($check_stmt);
    $exists = mysqli_stmt_num_rows($check_stmt) > 0;
    mysqli_stmt_close($check_stmt);

    if ($exists) {
        $update_stmt = mysqli_prepare($connect, "UPDATE election_settings SET setting_value = ? WHERE setting_key = ?");
        mysqli_stmt_bind_param($update_stmt, "ss", $value, $key);
        mysqli_stmt_execute($update_stmt);
        mysqli_stmt_close($update_stmt);
        echo "<p>Updated '<strong>$key</strong>' to <strong>$value</strong>.</p>";
    } else {
        $insert_stmt = mysqli_prepare($connect, "INSERT INTO election_settings (setting_key, setting_value) VALUES (?, ?)");
        mysqli_stmt_bind_param($insert_stmt, "ss", $key, $value);
        mysqli_stmt_execute($insert_stmt);
        mysqli_stmt_close($insert_stmt);
        echo "<p>Inserted '<strong>$key</strong>' as <strong>$value</strong>.</p>";
    }
}

echo "<h3>Success! Registration is now OPEN.</h3>";
echo "<p>Try registering on your phone again.</p>";
echo "<p style='color:red'><strong>IMPORTANT:</strong> Delete this file (<code>FIX_registration_settings.php</code>) after use.</p>";
?>