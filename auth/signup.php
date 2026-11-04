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

$nameValue = $data["name"] ?? ($data["fullName"] ?? "");
$name = is_string($nameValue) ? trim($nameValue) : "";
$email = isset($data["email"]) && is_string($data["email"]) ? strtolower(trim($data["email"])) : "";
$password = $data["password"] ?? null;

if ($name === "" || strlen($name) > 100) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Name is required and must be 100 characters or fewer"]);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Enter a valid email address (maximum 150 characters)"]);
    exit;
}

if (!is_string($password) || strlen($password) < 8) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Password must contain at least 8 characters"]);
    exit;
}

$passwordHash = password_hash($password, PASSWORD_DEFAULT);
if (!is_string($passwordHash)) {
    error_log("TruthLens password hashing failed during signup");
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Signup failed"]);
    exit;
}

if (!$conn->begin_transaction()) {
    error_log("TruthLens signup transaction failed: " . $conn->error);
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Signup failed"]);
    exit;
}

$stmt = $conn->prepare("INSERT INTO users (name, email, password) VALUES (?, ?, ?)");
if (!$stmt) {
    error_log("TruthLens signup statement failed: " . $conn->error);
    $conn->rollback();
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Signup failed"]);
    exit;
}

$stmt->bind_param("sss", $name, $email, $passwordHash);
if (!$stmt->execute()) {
    $duplicateEmail = $stmt->errno === 1062;
    if (!$duplicateEmail) {
        error_log("TruthLens signup insert failed: " . $stmt->error);
    }
    $stmt->close();
    $conn->rollback();
    if ($duplicateEmail) {
        http_response_code(409);
        echo json_encode(["success" => false, "message" => "Email is already registered"]);
    } else {
        http_response_code(500);
        echo json_encode(["success" => false, "message" => "Signup failed"]);
    }
    exit;
}

$newId = (int)$stmt->insert_id;
$stmt->close();

$settingsTable = $conn->query("SHOW TABLES LIKE 'user_settings'");
if ($settingsTable === false) {
    error_log("TruthLens signup settings check failed: " . $conn->error);
    $conn->rollback();
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Signup failed"]);
    exit;
}

if ($settingsTable->num_rows > 0) {
    $interests = json_encode(["SCIENCE", "TECHNOLOGY", "HEALTH", "CURRENT AFFAIRS"]);
    $settingsStmt = $conn->prepare(
        "INSERT INTO user_settings (user_id, theme, notifications_enabled, language, interests) VALUES (?, 'dark', 1, 'English (US)', ?)"
    );
    if (!$settingsStmt) {
        error_log("TruthLens default settings statement failed: " . $conn->error);
        $conn->rollback();
        http_response_code(500);
        echo json_encode(["success" => false, "message" => "Signup failed"]);
        exit;
    }
    $settingsStmt->bind_param("is", $newId, $interests);
    if (!$settingsStmt->execute()) {
        error_log("TruthLens default settings insert failed: " . $settingsStmt->error);
        $settingsStmt->close();
        $conn->rollback();
        http_response_code(500);
        echo json_encode(["success" => false, "message" => "Signup failed"]);
        exit;
    }
    $settingsStmt->close();
}

if (!$conn->commit()) {
    error_log("TruthLens signup commit failed: " . $conn->error);
    $conn->rollback();
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Signup failed"]);
    exit;
}

http_response_code(201);
echo json_encode([
    "success" => true,
    "message" => "Signup successful",
    "data" => [
        "id" => $newId,
        "name" => $name,
        "email" => $email,
        "bio" => "",
        "avatar_url" => "",
        "profile_picture" => "",
        "token" => generateUserToken($newId, $email),
        "auth_token" => generateUserToken($newId, $email)
    ]
], JSON_UNESCAPED_SLASHES);

$conn->close();
?>
