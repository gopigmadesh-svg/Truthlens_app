<?php
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/auth_helper.php";
require_once __DIR__ . "/_conversations_schema.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "POST method required"]);
    exit;
}

$data = json_decode(file_get_contents("php://input"), true);
if (!is_array($data)) {
    $data = $_POST;
}

$requestedUserId = isset($data["user_id"]) ? (int)$data["user_id"] : 0;
$userId = requireAuthenticatedUser($requestedUserId, $data, "delete AI conversation");

$convUuid = trim((string)($data["conversation_id"] ?? ""));
if ($convUuid === "") {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "conversation_id is required"]);
    exit;
}

if (!ensureAiConversationsSchema($conn)) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Database initialization failed"]);
    exit;
}

// Deletes ONLY from isolated ai_conversations/ai_messages; never touches `scans`
$stmt = $conn->prepare("DELETE FROM ai_conversations WHERE user_id = ? AND client_uuid = ?");
if (!$stmt) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Failed to delete conversation"]);
    $conn->close();
    exit;
}

$stmt->bind_param("is", $userId, $convUuid);
$stmt->execute();
$deleted = $stmt->affected_rows;
$stmt->close();
$conn->close();

echo json_encode([
    "success" => true,
    "message" => $deleted > 0 ? "Conversation deleted" : "Conversation removed",
    "data" => [
        "id" => $convUuid,
        "deleted" => ($deleted > 0)
    ]
], JSON_UNESCAPED_SLASHES);
?>
