<?php
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/auth_helper.php";
require_once __DIR__ . "/_conversations_schema.php";

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "GET method required"]);
    exit;
}

$requestedUserId = isset($_GET["user_id"]) ? (int)$_GET["user_id"] : 0;
$userId = requireAuthenticatedUser($requestedUserId, null, "load AI conversation");

$convUuid = trim((string)($_GET["conversation_id"] ?? ""));
if ($convUuid === "") {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "conversation_id is required"]);
    exit;
}

if (!ensureAiConversationsSchema($conn)) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Failed to initialize AI conversation storage"]);
    exit;
}

$convStmt = $conn->prepare("SELECT id, client_uuid, title, is_custom_title, created_at, updated_at FROM ai_conversations WHERE user_id = ? AND client_uuid = ? LIMIT 1");
if (!$convStmt) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Database error"]);
    exit;
}
$convStmt->bind_param("is", $userId, $convUuid);
$convStmt->execute();
$convRow = $convStmt->get_result()->fetch_assoc();
$convStmt->close();

if (!$convRow) {
    http_response_code(404);
    echo json_encode(["success" => false, "message" => "Conversation not found"]);
    $conn->close();
    exit;
}

$convDbId = (int)$convRow["id"];
$messages = [];
$msgStmt = $conn->prepare("SELECT client_msg_id, role, content, is_error, display_time, created_at FROM ai_messages WHERE conversation_id = ? ORDER BY id ASC");
if ($msgStmt) {
    $msgStmt->bind_param("i", $convDbId);
    $msgStmt->execute();
    $msgRes = $msgStmt->get_result();
    while ($m = $msgRes->fetch_assoc()) {
        $messages[] = [
            "id" => (string)$m["client_msg_id"],
            "text" => (string)$m["content"],
            "is_user" => (strtolower((string)$m["role"]) === "user"),
            "is_error" => ((int)$m["is_error"] === 1),
            "timestamp" => !empty($m["display_time"]) ? (string)$m["display_time"] : (string)$m["created_at"]
        ];
    }
    $msgStmt->close();
}

$conn->close();

echo json_encode([
    "success" => true,
    "message" => "Conversation loaded",
    "data" => [
        "id" => (string)$convRow["client_uuid"],
        "title" => (string)$convRow["title"],
        "is_custom_title" => ((int)$convRow["is_custom_title"] === 1),
        "created_at" => (string)$convRow["created_at"],
        "updated_at" => (string)$convRow["updated_at"],
        "messages" => $messages
    ]
], JSON_UNESCAPED_SLASHES);
?>
