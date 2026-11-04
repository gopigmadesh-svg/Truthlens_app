<?php
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../config/db.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "POST method required"]);
    exit;
}

$data = json_decode(file_get_contents("php://input"), true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Invalid JSON data"]);
    exit;
}

$userId = isset($data["user_id"]) ? filter_var($data["user_id"], FILTER_VALIDATE_INT) : false;
if ($userId === false || $userId <= 0) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Valid user_id required"]);
    exit;
}

$userStmt = $conn->prepare("SELECT id FROM users WHERE id = ? LIMIT 1");
if (!$userStmt) {
    error_log("TruthLens settings user query preparation failed: " . $conn->error);
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Settings update failed"]);
    exit;
}
$userStmt->bind_param("i", $userId);
if (!$userStmt->execute()) {
    error_log("TruthLens settings user query failed: " . $userStmt->error);
    $userStmt->close();
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Settings update failed"]);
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

$theme = $data["theme"] ?? "dark";
$language = $data["language"] ?? "English (US)";
if (!is_string($theme) || trim($theme) === "" || strlen(trim($theme)) > 20 ||
    !is_string($language) || trim($language) === "" || strlen(trim($language)) > 50) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Theme and language must be non-empty strings within their allowed lengths"]);
    exit;
}
$theme = trim($theme);
$language = trim($language);

$notificationValue = filter_var(
    $data["notifications_enabled"] ?? true,
    FILTER_VALIDATE_BOOLEAN,
    FILTER_NULL_ON_FAILURE
);
if ($notificationValue === null) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "notifications_enabled must be a boolean"]);
    exit;
}
$notifications = (int)$notificationValue;

$interests = $data["interests"] ?? ["SCIENCE", "TECHNOLOGY", "HEALTH", "CURRENT AFFAIRS"];
if (is_string($interests)) {
    $decodedInterests = json_decode($interests, true);
    $interests = is_array($decodedInterests)
        ? $decodedInterests
        : array_map("trim", explode(",", $interests));
}
if (!is_array($interests) || count($interests) > 20) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "interests must be an array of at most 20 strings"]);
    exit;
}
$normalizedInterests = [];
foreach ($interests as $interest) {
    if (!is_string($interest) || trim($interest) === "" || strlen(trim($interest)) > 50) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Each interest must be a non-empty string of 50 characters or fewer"]);
        exit;
    }
    $normalizedInterests[] = trim($interest);
}
$interestsJson = json_encode(array_values($normalizedInterests));
if ($interestsJson === false) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Interests could not be encoded"]);
    exit;
}

$stmt = $conn->prepare("
    INSERT INTO user_settings (user_id, theme, notifications_enabled, language, interests)
    VALUES (?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE
        theme = VALUES(theme),
        notifications_enabled = VALUES(notifications_enabled),
        language = VALUES(language),
        interests = VALUES(interests)
");

if (!$stmt) {
    error_log("TruthLens settings update preparation failed: " . $conn->error);
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Settings update failed"]);
    exit;
}

$stmt->bind_param("isiss", $userId, $theme, $notifications, $language, $interestsJson);

if ($stmt->execute()) {
    echo json_encode([
        "success" => true,
        "message" => "Settings updated successfully",
        "data" => [
            "theme" => $theme,
            "notifications_enabled" => (bool)$notifications,
            "language" => $language,
            "interests" => json_decode($interestsJson, true)
        ]
    ]);
} else {
    error_log("TruthLens settings update failed: " . $stmt->error);
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Settings update failed"]);
}

$stmt->close();
$conn->close();
?>
