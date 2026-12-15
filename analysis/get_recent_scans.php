<?php
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/auth_helper.php";

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "GET method required"]);
    exit;
}

// 1. Verify authenticated user identity via secure cryptographic token or session
$authenticatedUserId = getAuthenticatedUserId();
if (!$authenticatedUserId || $authenticatedUserId <= 0) {
    http_response_code(401);
    echo json_encode([
        "success" => false,
        "message" => "Unauthorized: Valid authentication token or session required to access scan history"
    ]);
    exit;
}

// 2. Prevent IDOR: If client attempts to specify a different user_id, deny access
$requestedUserId = isset($_GET["user_id"]) ? (int)$_GET["user_id"] : $authenticatedUserId;
if ($requestedUserId > 0 && $requestedUserId !== $authenticatedUserId) {
    http_response_code(403);
    echo json_encode([
        "success" => false,
        "message" => "Forbidden: Access denied to other users' scan records"
    ]);
    exit;
}

// 3. Derive user_id strictly from verified authenticated identity
$userId = $authenticatedUserId;
$limit = isset($_GET["limit"]) ? min(100, max(1, (int)$_GET["limit"])) : 50;
$retentionDays = isset($_GET["retention_days"]) ? max(1, min(30, (int)$_GET["retention_days"])) : 14;
$scanTypeFilter = isset($_GET["scan_type"]) ? strtolower(trim((string)$_GET["scan_type"])) : "";
$includeAi = isset($_GET["include_ai"]) && ($_GET["include_ai"] === "1" || strtolower(trim((string)$_GET["include_ai"])) === "true");

$tableCheck = $conn->query("SHOW TABLES LIKE 'scans'");
if (!$tableCheck || $tableCheck->num_rows === 0) {
    echo json_encode([
        "success" => true,
        "message" => "No scans found",
        "data" => []
    ]);
    exit;
}

// 4. AUTOMATIC 14-DAY RETENTION POLICY PURGE
$purgeStmt = $conn->prepare("DELETE FROM scans WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)");
if ($purgeStmt) {
    $purgeStmt->bind_param("i", $retentionDays);
    $purgeStmt->execute();
    $purgeStmt->close();
}

// 5. Retrieve active scan records within 14-day retention window
// AI Assistant conversations live strictly in ai_conversations/ai_messages; exclude any legacy ai_chat rows from Scan History
if ($scanTypeFilter !== "" && $scanTypeFilter !== "ai_chat") {
    $stmt = $conn->prepare("SELECT id, title, scan_type, trust_score, verdict, reasoning, source_credibility, created_at FROM scans WHERE user_id = ? AND LOWER(COALESCE(scan_type, 'news')) = ? AND LOWER(COALESCE(scan_type, 'news')) <> 'ai_chat' AND created_at >= DATE_SUB(NOW(), INTERVAL ? DAY) ORDER BY id DESC LIMIT ?");
    $stmt->bind_param("isii", $userId, $scanTypeFilter, $retentionDays, $limit);
} else {
    $stmt = $conn->prepare("SELECT id, title, scan_type, trust_score, verdict, reasoning, source_credibility, created_at FROM scans WHERE user_id = ? AND LOWER(COALESCE(scan_type, 'news')) <> 'ai_chat' AND created_at >= DATE_SUB(NOW(), INTERVAL ? DAY) ORDER BY id DESC LIMIT ?");
    $stmt->bind_param("iii", $userId, $retentionDays, $limit);
}

$stmt->execute();
$result = $stmt->get_result();

$scans = [];
while ($row = $result->fetch_assoc()) {
    $isInsuff = (stripos($row["verdict"], "Further") !== false || stripos($row["verdict"], "Unverified") !== false || stripos($row["verdict"], "Insufficient") !== false);

    $imageUrl = null;
    if (!empty($row["reasoning"])) {
        $reasoningData = json_decode($row["reasoning"], true);
        if (is_array($reasoningData) && !empty($reasoningData["image_url"])) {
            $imageUrl = $reasoningData["image_url"];
        }
    }

    $scans[] = [
        "id" => (int)$row["id"],
        "title" => $row["title"],
        "scan_type" => $row["scan_type"] ?? "news",
        "trust_score" => $isInsuff ? null : (int)$row["trust_score"],
        "is_insufficient_evidence" => $isInsuff,
        "verdict" => $row["verdict"],
        "reasoning" => $row["reasoning"] ?? null,
        "image_url" => $imageUrl,
        "source_credibility" => $row["source_credibility"] ?? "Standard",
        "created_at" => $row["created_at"]
    ];
}

echo json_encode([
    "success" => true,
    "message" => "Recent scans retrieved (14-day retention enforced)",
    "data" => $scans,
    "retention_days" => $retentionDays
]);

$stmt->close();
$conn->close();
?>
