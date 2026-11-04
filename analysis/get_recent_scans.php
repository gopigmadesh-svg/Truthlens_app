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
$limit = isset($_GET["limit"]) ? min(50, max(1, (int)$_GET["limit"])) : 10;

$tableCheck = $conn->query("SHOW TABLES LIKE 'scans'");
if (!$tableCheck || $tableCheck->num_rows === 0) {
    echo json_encode([
        "success" => true,
        "message" => "No scans found",
        "data" => []
    ]);
    exit;
}

$stmt = $conn->prepare("SELECT id, title, scan_type, trust_score, verdict, source_credibility, created_at FROM scans WHERE user_id = ? ORDER BY id DESC LIMIT ?");
$stmt->bind_param("ii", $userId, $limit);

$stmt->execute();
$result = $stmt->get_result();

$scans = [];
while ($row = $result->fetch_assoc()) {
    $isInsuff = (stripos($row["verdict"], "Further") !== false || stripos($row["verdict"], "Unverified") !== false || stripos($row["verdict"], "Insufficient") !== false);
    $scans[] = [
        "id" => (int)$row["id"],
        "title" => $row["title"],
        "scan_type" => $row["scan_type"] ?? "news",
        "trust_score" => $isInsuff ? null : (int)$row["trust_score"],
        "is_insufficient_evidence" => $isInsuff,
        "verdict" => $row["verdict"],
        "source_credibility" => $row["source_credibility"] ?? "Standard",
        "created_at" => $row["created_at"]
    ];
}

echo json_encode([
    "success" => true,
    "message" => "Recent scans retrieved",
    "data" => $scans
]);

$stmt->close();
$conn->close();
?>

