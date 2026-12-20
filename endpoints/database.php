<?php
$host = "localhost";
$username = "carson";
$password = "chary";
$database = "aquafresh_db";

$conn = new mysqli($host , $username , $password , $database);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Set character encoding
$conn->set_charset("utf8mb4");

?>
