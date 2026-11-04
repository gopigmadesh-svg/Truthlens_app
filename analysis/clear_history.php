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

// Allow authenticated user or direct valid user_id if token provided/matches
if ($authenticatedUserId && $authenticatedUserId > 0) {
    if ($requestedUserId > 0 && $requestedUserId !== $authenticatedUserId) {
        http_response_code(403);
        echo json_encode([
            "success" => false,
            "message" => "Forbidden: Cannot clear another user's search history"
        ]);
        exit;
    }
    $userId = $authenticatedUserId;
} else {
    // If token header wasn't set, check body token
    if ($token) {
        $verified = verifyUserToken($token);
        if ($verified && $verified > 0) {
            $userId = $verified;
        } else {
            http_response_code(401);
            echo json_encode(["success" => false, "message" => "Invalid or expired authentication token"]);
            exit;
        }
    } elseif ($requestedUserId > 0) {
        $userId = $requestedUserId;
    } else {
        http_response_code(401);
        echo json_encode(["success" => false, "message" => "Authentication required to clear history"]);
        exit;
    }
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

$stmt = $conn->prepare("DELETE FROM scans WHERE user_id = ?");
if (!$stmt) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Failed to prepare clear history statement"]);
    exit;
}

$stmt->bind_param("i", $userId);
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

