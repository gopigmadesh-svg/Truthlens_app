<?php
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/auth_helper.php";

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

$requestedUserId = isset($data["user_id"]) ? filter_var($data["user_id"], FILTER_VALIDATE_INT) : 0;
$requestedUserId = ($requestedUserId === false) ? 0 : $requestedUserId;
$userId = requireAuthenticatedUser($requestedUserId, $data, "update user settings");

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

$theme = "dark";
$language = "English (US)";
$notifications = 1;
$interests = ["SCIENCE", "TECHNOLOGY", "HEALTH", "CURRENT AFFAIRS"];

$currStmt = $conn->prepare("SELECT theme, notifications_enabled, language, interests FROM user_settings WHERE user_id = ? LIMIT 1");
if ($currStmt) {
    $currStmt->bind_param("i", $userId);
    if ($currStmt->execute()) {
        $currRow = $currStmt->get_result()->fetch_assoc();
        if ($currRow) {
            if (!empty($currRow["theme"])) {
                $theme = $currRow["theme"];
            }
            if (isset($currRow["notifications_enabled"])) {
                $notifications = (int)$currRow["notifications_enabled"];
            }
            if (!empty($currRow["language"])) {
                $language = $currRow["language"];
            }
            if (!empty($currRow["interests"])) {
                $decodedCurr = json_decode($currRow["interests"], true);
                if (is_array($decodedCurr) && !empty($decodedCurr)) {
                    $interests = $decodedCurr;
                }
            }
        }
    }
    $currStmt->close();
}

if (array_key_exists("theme", $data) && $data["theme"] !== null) {
    $themeInput = $data["theme"];
    if (!is_string($themeInput) || trim($themeInput) === "" || strlen(trim($themeInput)) > 20) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Theme must be a non-empty string of 20 characters or fewer"]);
        exit;
    }
    $theme = trim($themeInput);
}

if (array_key_exists("language", $data) && $data["language"] !== null) {
    $langInput = $data["language"];
    if (!is_string($langInput) || trim($langInput) === "" || strlen(trim($langInput)) > 50) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Language must be a non-empty string of 50 characters or fewer"]);
        exit;
    }
    $language = trim($langInput);
}

if (array_key_exists("notifications_enabled", $data) && $data["notifications_enabled"] !== null) {
    $notificationValue = filter_var(
        $data["notifications_enabled"],
        FILTER_VALIDATE_BOOLEAN,
        FILTER_NULL_ON_FAILURE
    );
    if ($notificationValue === null) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "notifications_enabled must be a boolean"]);
        exit;
    }
    $notifications = (int)$notificationValue;
}

if (array_key_exists("interests", $data) && $data["interests"] !== null) {
    $interests = $data["interests"];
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
