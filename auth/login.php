<?php
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/auth_helper.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "POST method required"]);
    exit;
}

$rawInput = file_get_contents("php://input");
$data = json_decode($rawInput, true);
if (!is_array($data)) {
    $data = $_POST;
}

$email = isset($data["email"]) && is_string($data["email"]) ? strtolower(trim($data["email"])) : "";
$password = $data["password"] ?? null;
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150 || !is_string($password) || $password === "") {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Enter a valid email address and password"]);
    exit;
}

error_log("TruthLens login request received for email: " . $email);

$stmt = $conn->prepare(
    "SELECT id, name, email, password, bio, avatar_url, profile_picture, created_at FROM users WHERE LOWER(TRIM(email)) = ? LIMIT 1"
);
if (!$stmt) {
    error_log("TruthLens login statement failed: " . $conn->error);
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Login failed"]);
    exit;
}

$stmt->bind_param("s", $email);
if (!$stmt->execute()) {
    error_log("TruthLens login query failed: " . $stmt->error);
    $stmt->close();
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Login failed"]);
    exit;
}

$result = $stmt->get_result();
$user = $result ? $result->fetch_assoc() : null;
$stmt->close();

$storedHash = trim($user["password"] ?? "");
$passwordMatches = ($user && $storedHash !== "" && (password_verify($password, $storedHash) || password_verify(trim($password), $storedHash)));

if (!$user || !$passwordMatches) {
    http_response_code(401);
    echo json_encode(["success" => false, "message" => "Invalid email or password"]);
    exit;
}

$avatarUrl = $user["avatar_url"] ?: ($user["profile_picture"] ?? "");
$authToken = generateUserToken((int)$user["id"], $user["email"]);
$recoveryToken = issueDeviceRecoveryToken($conn, $user["email"]);
http_response_code(200);
echo json_encode([
    "success" => true,
    "message" => "Login successful",
    "data" => [
        "id" => (int)$user["id"],
        "name" => $user["name"] ?? "",
        "email" => $user["email"],
        "bio" => $user["bio"] ?? "",
        "avatar_url" => $avatarUrl,
        "profile_picture" => $avatarUrl,
        "token" => $authToken,
        "auth_token" => $authToken,
        "recovery_token" => $recoveryToken,
        "created_at" => $user["created_at"] ?? null
    ]
], JSON_UNESCAPED_SLASHES);

$conn->close();
?>
