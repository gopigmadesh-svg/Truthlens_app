<?php
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/auth_helper.php";

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "GET method required"]);
    exit;
}

$requestedUserId = isset($_GET["user_id"]) ? filter_var($_GET["user_id"], FILTER_VALIDATE_INT) : 0;
$requestedUserId = ($requestedUserId === false) ? 0 : $requestedUserId;
$userId = requireAuthenticatedUser($requestedUserId, null, "view user settings");

$userStmt = $conn->prepare("SELECT id FROM users WHERE id = ? LIMIT 1");
if (!$userStmt) {
    error_log("TruthLens settings user query preparation failed: " . $conn->error);
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Settings lookup failed"]);
    exit;
}
$userStmt->bind_param("i", $userId);
if (!$userStmt->execute()) {
    error_log("TruthLens settings user query failed: " . $userStmt->error);
    $userStmt->close();
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Settings lookup failed"]);
    exit;
}
$userResult = $userStmt->get_result();
$userExists = $userResult && $userResult->num_rows === 1;
$userStmt->close();
if (!$userExists) {
    http_response_code(404);
    echo json_encode(["success" => false, "message" => "User account not found"]);
    exit;
}

$stmt = $conn->prepare("SELECT theme, notifications_enabled, language, interests FROM user_settings WHERE user_id = ?");
if (!$stmt) {
    error_log("TruthLens settings query preparation failed: " . $conn->error);
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Settings lookup failed"]);
    exit;
}
$stmt->bind_param("i", $userId);
if (!$stmt->execute()) {
    error_log("TruthLens settings query failed: " . $stmt->error);
    $stmt->close();
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Settings lookup failed"]);
    exit;
}
$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    $interests = !empty($row["interests"]) ? json_decode($row["interests"], true) : ["SCIENCE", "TECHNOLOGY", "HEALTH"];
    echo json_encode([
        "success" => true,
        "message" => "Settings retrieved",
        "data" => [
            "theme" => $row["theme"] ?? "dark",
            "notifications_enabled" => (bool)$row["notifications_enabled"],
            "language" => $row["language"] ?? "English (US)",
            "interests" => is_array($interests) ? $interests : ["SCIENCE", "TECHNOLOGY", "HEALTH"]
        ]
    ]);
} else {
    // Return default settings
    echo json_encode([
        "success" => true,
        "message" => "Default settings returned",
        "data" => [
            "theme" => "dark",
            "notifications_enabled" => true,
            "language" => "English (US)",
            "interests" => ["SCIENCE", "TECHNOLOGY", "HEALTH", "CURRENT AFFAIRS"]
        ]
    ]);
}

$stmt->close();
$conn->close();
?>
