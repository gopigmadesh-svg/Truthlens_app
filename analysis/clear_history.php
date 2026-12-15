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
$bodyData = json_decode($rawInput, true);

// 1. Resolve token from Authorization header or body
$token = null;
if (is_array($bodyData) && !empty($bodyData["token"])) {
    $token = $bodyData["token"];
}

$authenticatedUserId = getAuthenticatedUserId();
$requestedUserId = 0;
if (is_array($bodyData) && isset($bodyData["user_id"])) {
    $requestedUserId = (int)$bodyData["user_id"];
} elseif (isset($_POST["user_id"])) {
    $requestedUserId = (int)$_POST["user_id"];
}

$userId = requireAuthenticatedUser($requestedUserId, is_array($bodyData) ? $bodyData : null, 'clear search history');
$scanTypeFilter = "";
if (is_array($bodyData) && !empty($bodyData["scan_type"])) {
    $scanTypeFilter = strtolower(trim((string)$bodyData["scan_type"]));
} elseif (!empty($_POST["scan_type"])) {
    $scanTypeFilter = strtolower(trim((string)$_POST["scan_type"]));
}

$tableCheck = $conn->query("SHOW TABLES LIKE 'scans'");
if (!$tableCheck || $tableCheck->num_rows === 0) {
    echo json_encode([
        "success" => true,
        "message" => "Search history is already empty",
        "data" => ["deleted_count" => 0]
    ]);
    exit;
}

if ($scanTypeFilter !== "") {
    if (!preg_match('/^[a-z0-9_]{1,32}$/', $scanTypeFilter)) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Invalid scan_type filter"]);
        exit;
    }
    $stmt = $conn->prepare("DELETE FROM scans WHERE user_id = ? AND LOWER(COALESCE(scan_type, 'news')) = ?");
    if (!$stmt) {
        http_response_code(500);
        echo json_encode(["success" => false, "message" => "Failed to prepare clear history statement"]);
        exit;
    }
    $stmt->bind_param("is", $userId, $scanTypeFilter);
} else {
    $stmt = $conn->prepare("DELETE FROM scans WHERE user_id = ?");
    if (!$stmt) {
        http_response_code(500);
        echo json_encode(["success" => false, "message" => "Failed to prepare clear history statement"]);
        exit;
    }
    $stmt->bind_param("i", $userId);
}
$stmt->execute();
$deletedCount = $stmt->affected_rows;
$stmt->close();
$conn->close();

echo json_encode([
    "success" => true,
    "message" => "Search history cleared successfully",
    "data" => [
        "deleted_count" => max(0, $deletedCount)
    ]
]);
?>

