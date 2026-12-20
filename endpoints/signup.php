<?php

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: http://127.0.0.1:5500 ");
header("Access-Control-Allow-Headers: Content-Type");
header("Access-Control-Allow-Methods: POST, OPTIONS");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once "database.php"; // imports database connection file

// Receive JSON data
$data = json_decode(file_get_contents("php://input"), true);

// Extract registration details
$fullname = trim($data['name'] ?? $data['full_name'] ?? $data['fullname'] ?? $data['username'] ?? '');
$email = trim($data['email'] ?? '');
$number = trim($data['phone'] ?? $data['number'] ?? '');
$password = $data['password'] ?? '';

// Validate fields
if (empty($fullname) || empty($email) || empty($password)) {
    echo json_encode([
        "code" => 0,
        "success" => false,
        "message" => "ERROR! All fields are required."
    ]);
    exit;
}

// Validate email
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode([
        "code" => 0,
        "success" => false,
        "message" => "Invalid email address."
    ]);
    exit;
}

// Hash password
$hashedPassword = password_hash($password, PASSWORD_DEFAULT);
error_log("Value being inserted: " . $hashedPassword);


// Prepare SQL statement
$sql = "INSERT INTO users (fullname, email, number, password, role) VALUES (?, ?, ?, ?, 'customer')";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ssss", $fullname, $email, $number, $hashedPassword);

// Execute query
if ($stmt->execute()) {
    echo json_encode([
        "code" => 1,
        "success" => true,
        "message" => "Registration successful. You can now log in!"
    ]);
} else {
    if ($stmt->errno == 1062) {
        $message = "Email is already registered. Please login or use a different email.";
    } else {
        $message = "Registration failed. Please try again.";
    }

    echo json_encode([
        "code" => 0,
        "success" => false,
        "message" => $message
    ]);
}


$stmt->close();
$conn->close();
?>
