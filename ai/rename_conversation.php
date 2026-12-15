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
$userId = requireAuthenticatedUser($requestedUserId, $data, "rename AI conversation");

$convUuid = trim((string)($data["conversation_id"] ?? ""));
$newTitle = trim((string)preg_replace('/\s+/u', ' ', (string)($data["title"] ?? "")));

if ($convUuid === "" || $newTitle === "") {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "conversation_id and title are required"]);
    exit;
}

$newTitle = mb_substr($newTitle, 0, 160);
if (!ensureAiConversationsSchema($conn)) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Database initialization failed"]);
    exit;
}

$stmt = $conn->prepare("UPDATE ai_conversations SET title = ?, is_custom_title = 1, updated_at = CURRENT_TIMESTAMP WHERE user_id = ? AND client_uuid = ?");
if (!$stmt) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Failed to rename conversation"]);
    $conn->close();
    exit;
}

$stmt->bind_param("sis", $newTitle, $userId, $convUuid);
$stmt->execute();
$affected = $stmt->affected_rows;
$stmt->close();
$conn->close();

echo json_encode([
    "success" => true,
    "message" => $affected > 0 ? "Conversation renamed" : "Conversation updated",
    "data" => [
        "id" => $convUuid,
        "title" => $newTitle
    ]
], JSON_UNESCAPED_SLASHES);
?>
