<?php
// config.php
define('DB_SERVER', 'localhost');
define('DB_USERNAME', 'root');    
define('DB_PASSWORD', 'root1');        // Use your MySQL password, often ''
define('DB_NAME', 'health_tracker_db'); 

$conn = new mysqli(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);

if ($conn->connect_error) {
    die("ERROR: Could not connect to database. " . $conn->connect_error);
}
?>