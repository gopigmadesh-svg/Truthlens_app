<?php
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/auth_helper.php";

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "GET method required"], JSON_UNESCAPED_SLASHES);
    exit;
}

$authenticatedUserId = getAuthenticatedUserId();
if (!$authenticatedUserId || $authenticatedUserId <= 0) {
    http_response_code(401);
    echo json_encode([
        "success" => false,
        "message" => "Unauthorized: Valid authentication token or session required"
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

$requestedUserId = isset($_GET["user_id"]) ? (int)$_GET["user_id"] : $authenticatedUserId;
if ($requestedUserId > 0 && $requestedUserId !== $authenticatedUserId) {
    http_response_code(403);
    echo json_encode([
        "success" => false,
        "message" => "Forbidden: Access denied"
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

$userId = $authenticatedUserId;
$retentionDays = 14;

$tableCheck = $conn->query("SHOW TABLES LIKE 'scans'");
if (!$tableCheck || $tableCheck->num_rows === 0) {
    echo json_encode([
        "success" => true,
        "message" => "No scans available for insights",
        "data" => [
            "most_checked_topic" => "No Topics Yet",
            "most_checked_count" => 0,
            "total_checks" => 0,
            "average_trust_score" => null,
            "topic_breakdown" => [],
            "trending_claims" => [],
            "updated_at" => date("c"),
            "retention_days" => $retentionDays
        ]
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

function classifyTruthLensTopic(string $text): string {
    $lower = strtolower($text);
    if (preg_match('/\b(vaccine|vitamin|health|doctor|medical|virus|disease|covid|cancer|hospital|medicine|cure|diet|clinic|who|cdc|fda)\b/i', $lower)) {
        return "Health";
    }
    if (preg_match('/\b(ai|deepfake|software|tech|apple|google|meta|microsoft|phone|battery|cyber|robot|crypto|internet|app|smartphone|algorithm)\b/i', $lower)) {
        return "Technology";
    }
    if (preg_match('/\b(nasa|space|moon|mars|planet|climate|solar|earth|physics|science|study|research|galaxy|james webb|asteroid|ocean)\b/i', $lower)) {
        return "Science";
    }
    if (preg_match('/\b(election|president|prime minister|government|vote|parliament|congress|senate|law|policy|minister|tax|treaty|court)\b/i', $lower)) {
        return "Politics";
    }
    if (preg_match('/\b(bank|economy|inflation|stock|market|gdp|currency|fed|interest rate|trade|oil|price|rupee|dollar)\b/i', $lower)) {
        return "Economy";
    }
    return "General News";
}

$stmt = $conn->prepare(
    "SELECT id, title, scan_type, trust_score, verdict, created_at
     FROM scans
     WHERE user_id = ? AND LOWER(COALESCE(scan_type, 'news')) <> 'ai_chat'
       AND created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
     ORDER BY id DESC
     LIMIT 100"
);

$scans = [];
if ($stmt) {
    $stmt->bind_param("ii", $userId, $retentionDays);
    if ($stmt->execute()) {
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $scans[] = $row;
        }
    }
    $stmt->close();
}
$conn->close();

$totalChecks = count($scans);
$topicCounts = [];
$topicScoreSums = [];
$topicScoreCounts = [];
$overallScoreSum = 0;
$overallScoreCount = 0;
$trendingClaims = [];
$seenTitles = [];

foreach ($scans as $row) {
    $title = trim((string)($row["title"] ?? ""));
    if ($title === "") continue;

    $verdict = trim((string)($row["verdict"] ?? "Needs Further Verification"));
    $isInsuff = (
        stripos($verdict, "Further") !== false ||
        stripos($verdict, "Unverified") !== false ||
        stripos($verdict, "Insufficient") !== false
    );
    $score = $isInsuff ? null : (is_numeric($row["trust_score"]) ? (int)$row["trust_score"] : null);

    $topic = classifyTruthLensTopic($title);
    $topicCounts[$topic] = ($topicCounts[$topic] ?? 0) + 1;
    if (!isset($topicScoreSums[$topic])) {
        $topicScoreSums[$topic] = 0;
        $topicScoreCounts[$topic] = 0;
    }

    if ($score !== null) {
        $topicScoreSums[$topic] += $score;
        $topicScoreCounts[$topic] += 1;
        $overallScoreSum += $score;
        $overallScoreCount += 1;
    }

    $normKey = strtolower(preg_replace('/\s+/', ' ', $title));
    if (!isset($seenTitles[$normKey]) && count($trendingClaims) < 6) {
        $seenTitles[$normKey] = true;
        $trendingClaims[] = [
            "id" => (int)$row["id"],
            "title" => $title,
            "topic" => $topic,
            "scan_type" => $row["scan_type"] ?? "news",
            "verdict" => $verdict,
            "trust_score" => $score,
            "is_insufficient_evidence" => $isInsuff,
            "created_at" => $row["created_at"] ?? ""
        ];
    }
}

arsort($topicCounts);
$mostCheckedTopic = "No Topics Yet";
$mostCheckedCount = 0;
$topicBreakdown = [];

foreach ($topicCounts as $topic => $count) {
    if ($mostCheckedCount === 0) {
        $mostCheckedTopic = $topic;
        $mostCheckedCount = $count;
    }
    $pct = $totalChecks > 0 ? (int)round(($count / $totalChecks) * 100) : 0;
    $avgScore = ($topicScoreCounts[$topic] ?? 0) > 0
        ? (int)round($topicScoreSums[$topic] / $topicScoreCounts[$topic])
        : null;
    $topicBreakdown[] = [
        "topic" => $topic,
        "count" => $count,
        "percentage" => $pct,
        "avg_trust_score" => $avgScore
    ];
}

$avgTrustScore = $overallScoreCount > 0 ? (int)round($overallScoreSum / $overallScoreCount) : null;

echo json_encode([
    "success" => true,
    "message" => "Trend insights calculated",
    "data" => [
        "most_checked_topic" => $mostCheckedTopic,
        "most_checked_count" => $mostCheckedCount,
        "total_checks" => $totalChecks,
        "average_trust_score" => $avgTrustScore,
        "topic_breakdown" => $topicBreakdown,
        "trending_claims" => $trendingClaims,
        "updated_at" => date("c"),
        "retention_days" => $retentionDays
    ]
], JSON_UNESCAPED_SLASHES);
?>
