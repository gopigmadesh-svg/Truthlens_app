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

$scanId = isset($bodyData["scan_id"]) ? (int)$bodyData["scan_id"] : (isset($_POST["scan_id"]) ? (int)$_POST["scan_id"] : 0);
$requestedUserId = isset($bodyData["user_id"]) ? (int)$bodyData["user_id"] : (isset($_POST["user_id"]) ? (int)$_POST["user_id"] : 0);
$userId = requireAuthenticatedUser($requestedUserId, is_array($bodyData) ? $bodyData : null, 'delete scan record');

if ($scanId <= 0) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Valid scan_id required"]);
    exit;
}

$stmt = $conn->prepare("DELETE FROM scans WHERE id = ? AND user_id = ?");
if ($stmt) {
    $stmt->bind_param("ii", $scanId, $userId);
    $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();

    echo json_encode([
        "success" => true,
        "message" => "Scan record deleted successfully",
        "data" => ["deleted_id" => $scanId, "affected_rows" => $affected]
    ]);
} else {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Failed to prepare delete statement"]);
}

$conn->close();
?>
