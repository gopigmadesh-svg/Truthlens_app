<?php
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../config/db.php";

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "GET method required"]);
    exit;
}

$userId = isset($_GET["user_id"]) ? filter_var($_GET["user_id"], FILTER_VALIDATE_INT) : false;
$email = isset($_GET["email"]) && is_string($_GET["email"]) ? trim($_GET["email"]) : "";
if (($userId === false || $userId <= 0) && ($email === "" || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "A valid user_id or email is required"]);
    exit;
}

if ($userId !== false && $userId > 0) {
    $stmt = $conn->prepare(
        "SELECT id, name, email, bio, avatar_url, profile_picture, created_at FROM users WHERE id = ? LIMIT 1"
    );
    if ($stmt) {
        $stmt->bind_param("i", $userId);
    }
} else {
    $stmt = $conn->prepare(
        "SELECT id, name, email, bio, avatar_url, profile_picture, created_at FROM users WHERE email = ? LIMIT 1"
    );
    if ($stmt) {
        $stmt->bind_param("s", $email);
    }
}

if (!$stmt) {
    error_log("TruthLens profile query preparation failed: " . $conn->error);
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Profile lookup failed"]);
    exit;
}

if (!$stmt->execute()) {
    error_log("TruthLens profile query failed: " . $stmt->error);
    $stmt->close();
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Profile lookup failed"]);
    exit;
}

$result = $stmt->get_result();
$user = $result ? $result->fetch_assoc() : null;
$stmt->close();
if (!$user) {
    http_response_code(404);
    echo json_encode(["success" => false, "message" => "User account not found"]);
    exit;
}

$resolvedUserId = (int)$user["id"];
$scanStmt = $conn->prepare("SELECT COUNT(*) AS total FROM scans WHERE user_id = ?");
$savedStmt = $conn->prepare("SELECT COUNT(*) AS total FROM saved_articles WHERE user_id = ?");
$settingsStmt = $conn->prepare(
    "SELECT theme, notifications_enabled, language, interests FROM user_settings WHERE user_id = ? LIMIT 1"
);
if (!$scanStmt || !$savedStmt || !$settingsStmt) {
    error_log("TruthLens profile details query preparation failed: " . $conn->error);
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Profile lookup failed"]);
    exit;
}

$scanStmt->bind_param("i", $resolvedUserId);
$savedStmt->bind_param("i", $resolvedUserId);
$settingsStmt->bind_param("i", $resolvedUserId);
if (!$scanStmt->execute()) {
    error_log("TruthLens profile scan count failed: " . $scanStmt->error);
    $scanStmt->close();
    $savedStmt->close();
    $settingsStmt->close();
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Profile lookup failed"]);
    exit;
}
$scanResult = $scanStmt->get_result();
$checksCount = (int)($scanResult->fetch_assoc()["total"] ?? 0);
$scanStmt->close();

if (!$savedStmt->execute()) {
    error_log("TruthLens profile saved-article count failed: " . $savedStmt->error);
    $savedStmt->close();
    $settingsStmt->close();
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Profile lookup failed"]);
    exit;
}
$savedResult = $savedStmt->get_result();
$savedCount = (int)($savedResult->fetch_assoc()["total"] ?? 0);
$savedStmt->close();

if (!$settingsStmt->execute()) {
    error_log("TruthLens profile settings query failed: " . $settingsStmt->error);
    $settingsStmt->close();
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Profile lookup failed"]);
    exit;
}
$settingsResult = $settingsStmt->get_result();
$settings = $settingsResult->fetch_assoc() ?: [];
$settingsStmt->close();

$defaultInterests = ["SCIENCE", "TECHNOLOGY", "HEALTH", "CURRENT AFFAIRS"];
$interests = $defaultInterests;
if (!empty($settings["interests"])) {
    $decodedInterests = json_decode($settings["interests"], true);
    if (is_array($decodedInterests)) {
        $interests = $decodedInterests;
    }
}

$avatarUrl = $user["avatar_url"] ?: ($user["profile_picture"] ?? "");
if (!empty($avatarUrl)) {
    $protocol = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off") ? "https" : "http";
    $host = $_SERVER["HTTP_HOST"] ?? "127.0.0.1";
    if (preg_match('/^https?:\/\/[^\/]+(\/.*)$/i', $avatarUrl, $matches)) {
        $avatarUrl = $protocol . "://" . $host . $matches[1];
    } elseif (!preg_match('/^https?:\/\//i', $avatarUrl)) {
        $avatarUrl = $protocol . "://" . $host . "/" . ltrim($avatarUrl, "/");
    }
}
$conn->close();

echo json_encode([
    "success" => true,
    "message" => "Profile retrieved successfully",
    "data" => [
        "id" => $resolvedUserId,
        "name" => $user["name"] ?? "",
        "email" => $user["email"],
        "bio" => $user["bio"] ?? "",
        "avatar_url" => $avatarUrl,
        "profile_picture" => $avatarUrl,
        "account_type" => "Standard Account • Active",
        "checks_count" => $checksCount,
        "saved_count" => $savedCount,
        "topics_count" => count($interests),
        "interests" => $interests,
        "language" => $settings["language"] ?? "English (US)",
        "notifications_enabled" => (bool)($settings["notifications_enabled"] ?? true),
        "created_at" => $user["created_at"] ?? null
    ]
], JSON_UNESCAPED_SLASHES);
?>
