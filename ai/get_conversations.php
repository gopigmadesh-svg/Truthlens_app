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
$userId = requireAuthenticatedUser($requestedUserId, null, "access AI Assistant conversations");

if (!ensureAiConversationsSchema($conn)) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Failed to initialize AI conversation storage"]);
    exit;
}

$limit = isset($_GET["limit"]) ? min(100, max(1, (int)$_GET["limit"])) : 50;

$stmt = $conn->prepare(
    "SELECT c.client_uuid, c.title, c.is_custom_title, c.created_at, c.updated_at,
            COUNT(m.id) AS message_count,
            COALESCE(
                (SELECT m2.content FROM ai_messages m2 WHERE m2.conversation_id = c.id ORDER BY m2.id DESC LIMIT 1),
                ''
            ) AS last_message
     FROM ai_conversations c
     LEFT JOIN ai_messages m ON m.conversation_id = c.id
     WHERE c.user_id = ?
     GROUP BY c.id
     ORDER BY c.updated_at DESC, c.id DESC
     LIMIT ?"
);

$conversations = [];
if ($stmt) {
    $stmt->bind_param("ii", $userId, $limit);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $preview = trim((string)preg_replace('/\s+/u', ' ', (string)($row["last_message"] ?? "")));
        if (mb_strlen($preview) > 100) {
            $preview = rtrim(mb_substr($preview, 0, 97)) . "...";
        }
        $conversations[] = [
            "id" => (string)$row["client_uuid"],
            "title" => (string)$row["title"],
            "is_custom_title" => ((int)$row["is_custom_title"] === 1),
            "message_count" => (int)$row["message_count"],
            "last_message_preview" => $preview,
            "created_at" => (string)$row["created_at"],
            "updated_at" => (string)$row["updated_at"]
        ];
    }
    $stmt->close();
}

$conn->close();

echo json_encode([
    "success" => true,
    "message" => "AI conversations loaded",
    "data" => $conversations
], JSON_UNESCAPED_SLASHES);
?>
