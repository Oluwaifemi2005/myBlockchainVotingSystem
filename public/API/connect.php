<?php
// Load configuration
if (file_exists(__DIR__ . '/config.php')) {
    include_once __DIR__ . '/config.php';
} else {
    die("Configuration file not found. Please rename config.sample.php to config.php and update credentials.");
}

$connect = mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME) or die("connection failed!");

if (!$connect) { // Check if connection FAILED
    die("Error connecting to database: " . mysqli_connect_error()); // Exit and show error if connection fails
}
// No echo "connected"; here

?>