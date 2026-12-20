<?php

header("Content-Type: application/json");

require_once "database.php";
echo("Connected");

// Receive JSON data
$data = json_decode(file_get_contents("php://input"), true);

// Extract authentication token
$token = $data['token'] ?? '';

if (empty($token)) {
    echo json_encode([
        "status" => false,
        "message" => "Authentication token is required"
    ]);
    exit;
}

// Hash the received token
$hashedToken = hash("sha256", $token);

//prepared statement
$sql = "SELECT user_id, expires_at FROM auth_tokens WHERE token_hash = ?"; //asking MySql to retrieve user ID and token expiry date for a matching token hash
$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $hashedToken);
$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode([
        "status" => false,
        "message" => "Invalid authentication token"
    ]);
    exit;
}

$tokenData = $result->fetch_assoc();

// Check whether token has expired
if (strtotime($tokenData['expires_at']) < time()) {
    echo json_encode([
        "status" => false,
        "message" => "Authentication token has expired"
    ]);
    exit;
}
// Authentication successful
echo json_encode([
    "status" => true,
    "message" => "Authentication successful",
    "user_id" => $tokenData['user_id']
]);

$stmt->close();
$conn->close();
?>