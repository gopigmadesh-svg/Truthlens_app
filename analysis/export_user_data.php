<?php
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/auth_helper.php";

if ($_SERVER["REQUEST_METHOD"] !== "GET" && $_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "GET or POST method required"]);
    exit;
}

$requestedUserId = isset($_GET["user_id"]) ? (int)$_GET["user_id"] : (isset($_POST["user_id"]) ? (int)$_POST["user_id"] : 0);
$userId = requireAuthenticatedUser($requestedUserId, null, 'export user data');

// 1. Fetch User Profile (Excluding password hashes, auth tokens, sensitive internal credentials)
$userProfile = [];
$userStmt = $conn->prepare("SELECT id, name, email, bio, avatar_url, created_at FROM users WHERE id = ?");
if ($userStmt) {
    $userStmt->bind_param("i", $userId);
    $userStmt->execute();
    $userRes = $userStmt->get_result();
    if ($row = $userRes->fetch_assoc()) {
        $userProfile = [
            "user_id" => (int)$row["id"],
            "name" => $row["name"],
            "email" => $row["email"],
            "bio" => $row["bio"] ?? "",
            "avatar_url" => $row["avatar_url"] ?? "",
            "account_created_at" => $row["created_at"]
        ];
    }
    $userStmt->close();
}

if (empty($userProfile)) {
    http_response_code(404);
    echo json_encode(["success" => false, "message" => "User record not found"]);
    exit;
}

// 2. Fetch User Settings
$userSettings = [];
$settStmt = $conn->prepare("SELECT theme, notifications_enabled, language, interests FROM user_settings WHERE user_id = ?");
if ($settStmt) {
    $settStmt->bind_param("i", $userId);
    $settStmt->execute();
    $settRes = $settStmt->get_result();
    if ($sRow = $settRes->fetch_assoc()) {
        $userSettings = [
            "theme" => $sRow["theme"],
            "notifications_enabled" => (bool)$sRow["notifications_enabled"],
            "language" => $sRow["language"],
            "interests" => json_decode($sRow["interests"] ?? "[]", true)
        ];
    }
    $settStmt->close();
}

// 3. Fetch Full User Scan History
$scansHistory = [];
$scanStmt = $conn->prepare("SELECT id, title, content, scan_type, trust_score, verdict, source_credibility, created_at FROM scans WHERE user_id = ? ORDER BY id DESC");
if ($scanStmt) {
    $scanStmt->bind_param("i", $userId);
    $scanStmt->execute();
    $scanRes = $scanStmt->get_result();
    while ($scRow = $scanRes->fetch_assoc()) {
        $scansHistory[] = [
            "scan_id" => (int)$scRow["id"],
            "title" => $scRow["title"],
            "content" => $scRow["content"],
            "scan_type" => $scRow["scan_type"],
            "trust_score" => $scRow["trust_score"],
            "verdict" => $scRow["verdict"],
            "source_credibility" => $scRow["source_credibility"],
            "scan_date" => $scRow["created_at"]
        ];
    }
    $scanStmt->close();
}

$exportData = [
    "export_metadata" => [
        "app" => "TruthLens Android Application",
        "export_date" => date("c"),
        "total_scans_exported" => count($scansHistory)
    ],
    "user_profile" => $userProfile,
    "user_settings" => $userSettings,
    "scan_history" => $scansHistory
];

echo json_encode([
    "success" => true,
    "message" => "User data exported successfully",
    "data" => $exportData
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

$conn->close();
?>
