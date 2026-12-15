<?php
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/auth_helper.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "POST method required"]);
    exit;
}

$data = json_decode(file_get_contents("php://input"), true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Invalid JSON data"]);
    exit;
}

$requestedUserId = (int)($data["user_id"] ?? 0);
$userId = requireAuthenticatedUser($requestedUserId, $data, "save articles");
$title = trim($data["title"] ?? "");
$summary = trim($data["summary"] ?? "");
$source = trim($data["source"] ?? "");
$url = trim($data["url"] ?? "");
$trustScore = isset($data["trust_score"]) ? (int)$data["trust_score"] : 75;

if (empty($title)) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "title is required"]);
    exit;
}

$stmt = $conn->prepare("INSERT INTO saved_articles (user_id, title, summary, source, url, trust_score) VALUES (?, ?, ?, ?, ?, ?)");
if (!$stmt) {
    error_log("TruthLens article save preparation failed: " . $conn->error);
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Article could not be saved"]);
    exit;
}

$stmt->bind_param("issssi", $userId, $title, $summary, $source, $url, $trustScore);

if ($stmt->execute()) {
    http_response_code(201);
    echo json_encode([
        "success" => true,
        "message" => "Article saved successfully",
        "data" => [
            "id" => $stmt->insert_id,
            "title" => $title,
            "trust_score" => $trustScore
        ]
    ]);
} else {
    error_log("TruthLens article save failed: " . $stmt->error);
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Article could not be saved"]);
}

$stmt->close();
$conn->close();
?>
