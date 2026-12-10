<?php
$host = '127.0.0.1';
$port = 3306;
$user = 'root';
$pass = ''; 
$db   = 'tutorconnect_pekan';

$conn = new mysqli($host, $user, $pass, $db, $port);

if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}
$conn->set_charset("utf8mb4");
?>