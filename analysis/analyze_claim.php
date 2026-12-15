<?php
header("Content-Type: application/json; charset=UTF-8");
ini_set("display_errors", "0");
ini_set("log_errors", "1");

require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/auth_helper.php";

if (php_sapi_name() === "cli" && empty($_SERVER["REQUEST_METHOD"])) {
    return;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "POST method required"], JSON_UNESCAPED_SLASHES);
    exit;
}

$rawInput = file_get_contents("php://input");
$data = json_decode($rawInput, true);

if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Invalid JSON payload"], JSON_UNESCAPED_SLASHES);
    exit;
}

$rawContent = trim((string)($data["content"] ?? ($data["text"] ?? ($data["claim"] ?? ""))));
$content = trim((string)preg_replace('/[\p{Cf}\p{Cc}]+/u', '', $rawContent));
$content = str_replace(
    ["\xE2\x80\x93", "\xE2\x80\x94", "\xE2\x80\x92", "\xE2\x80\x95", "\xE2\x88\x92", "\xE2\x80\x98", "\xE2\x80\x99", "\xE2\x80\x9A", "\xE2\x80\x9C", "\xE2\x80\x9D", "\xE2\x80\x9E"],
    ['-', '-', '-', '-', '-', "'", "'", "'", '"', '"', '"'],
    $content
);
if ((str_starts_with($content, '"') && str_ends_with($content, '"')) ||
    (str_starts_with($content, "'") && str_ends_with($content, "'"))) {
    $content = trim(substr($content, 1, -1));
}
$scanType = trim($data["scan_type"] ?? "news");
$authenticatedUserId = getAuthenticatedUserId();
$userId = ($authenticatedUserId && $authenticatedUserId > 0)
    ? $authenticatedUserId
    : (isset($data["user_id"]) && (int)$data["user_id"] > 0 ? (int)$data["user_id"] : null);

if (empty($content)) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Content or claim text cannot be empty"], JSON_UNESCAPED_SLASHES);
    exit;
}

// Preserve Scan URL delegation untouched
if ($scanType === 'url' || preg_match('#^https?://[^\s]+$#i', $content)) {
    require __DIR__ . "/analyze_url.php";
    exit;
}

// Derive a clean title from the user's claim
$firstLine = strtok($content, "\n\r");
$title = trim(mb_substr($firstLine ?: $content, 0, 100));
if (mb_strlen($content) > 100) {
    $title .= "...";
}

// Unified TruthLens ML & Multi-Source Evidence Synthesizer
require_once dirname(__DIR__) . "/ml_engine/src/evidence_synthesizer.php";

$currentTimestamp = date("Y-m-d H:i:s");
$formattedDate = date("d M Y, h:i A");
$searchTime = gmdate("d M Y, H:i:s") . " UTC";

// 1. Deconstruct compound claims into sub-statements
$subClaims = splitCompoundClaim($content);

// 2. Dynamic multi-source evidence retrieval
$retrievedEvidence = retrieveMultiSourceEvidenceForClaims($content, $subClaims);

// 3. Execute local ML stylistic predictor + ground-truth evidence synthesis
$mlResult = callTruthLensMlPredictor($content);
$analysisData = synthesizeTruthLensFactCheck($content, $subClaims, $retrievedEvidence, $mlResult);

if (!$analysisData || !is_array($analysisData) || empty($analysisData["verdict"])) {
    http_response_code(502);
    echo json_encode([
        "success" => false,
        "message" => "Fact-checking engine failed to generate a valid structured verdict."
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

// 4. Standardize Trust Score, Verdicts & Report Details
$isInsufficientEvidence = !empty($analysisData["is_insufficient_evidence"]);
$rawScore = isset($analysisData["trust_score"]) && is_numeric($analysisData["trust_score"]) ? (int)$analysisData["trust_score"] : null;
$rawVerdict = trim($analysisData["verdict"] ?? "Needs Further Verification");

if (stripos($rawVerdict, "False") !== false || stripos($rawVerdict, "Fake") !== false) {
    $verdict = "False";
} elseif (stripos($rawVerdict, "Misleading") !== false || stripos($rawVerdict, "Partial") !== false || stripos($rawVerdict, "Exaggerat") !== false) {
    $verdict = "Misleading";
} elseif ($isInsufficientEvidence || stripos($rawVerdict, "Further") !== false || stripos($rawVerdict, "Unverified") !== false || stripos($rawVerdict, "Insufficient") !== false) {
    $verdict = "Needs Further Verification";
    $isInsufficientEvidence = true;
} else {
    $verdict = "Verified / True";
}

if ($isInsufficientEvidence || $verdict === "Needs Further Verification") {
    $isInsufficientEvidence = true;
    $verdict = "Needs Further Verification";
    $trustScore = null;
    $dbTrustScore = 0;
} else {
    $trustScore = max(5, min(98, (int)($rawScore ?? 50)));
    $dbTrustScore = $trustScore;
}

$riskLevel = $analysisData["risk_level"] ?? mapRiskLevel($verdict, $trustScore, $isInsufficientEvidence);
$riskExplanation = $analysisData["risk_explanation"] ?? mapRiskExplanation($riskLevel);

$summary = $analysisData["summary"] ?? "Automated claim evaluation completed.";
$reasons = is_array($analysisData["reasons"] ?? null) && !empty($analysisData["reasons"])
    ? $analysisData["reasons"]
    : ["Analyzed semantic alignment against news reports and factual registries."];

$evaluatedSubClaims = is_array($analysisData["sub_claims"] ?? null) ? $analysisData["sub_claims"] : [];
$supportingSources = is_array($analysisData["supporting_sources"] ?? null) ? $analysisData["supporting_sources"] : [];
$contradictingSources = is_array($analysisData["contradicting_sources"] ?? null) ? $analysisData["contradicting_sources"] : [];
$metrics = is_array($analysisData["metrics"] ?? null) && !empty($analysisData["metrics"])
    ? $analysisData["metrics"]
    : generateDynamicMetrics($trustScore, $verdict, $isInsufficientEvidence);

$supportingEvidence = $analysisData["supporting_evidence"] ?? "No supporting evidence retrieved.";
$contradictingEvidence = $analysisData["contradicting_evidence"] ?? null;
$verificationLimitations = $analysisData["verification_limitations"] ?? "Information reflects publicly accessible documentation indexed at time of scan.";
$caveat = $analysisData["caveat"] ?? "Always inspect primary official releases when reading breaking or rapidly evolving news.";
$evidenceSupportingScore = $analysisData["evidence_supporting_score"] ?? null;
$sourceCredibility = $analysisData["source_credibility"] ?? ($isInsufficientEvidence ? "Unverified / No Matching Records" : ($trustScore >= 75 ? "Verified Official / Wire Source" : ($verdict === "Misleading" ? "Mixed Credibility / Distorted" : "Debunked / Contradicted Claim")));
$originalExplanation = $analysisData["original_explanation"] ?? buildThreeLineOriginalExplanation($verdict, $supportingSources, $contradictingSources, $reasons, $sourceCredibility, $isInsufficientEvidence, $summary);
$domain = $analysisData["domain"] ?? (!empty($supportingSources[0]["domain"]) ? $supportingSources[0]["domain"] : (!empty($contradictingSources[0]["domain"]) ? $contradictingSources[0]["domain"] : null));

// Prepare full reasoning JSON for database storage
$reasoningPayload = json_encode([
    "summary" => $summary,
    "original_explanation" => $originalExplanation,
    "reasons" => $reasons,
    "evidence_supporting_score" => $evidenceSupportingScore,
    "sub_claims" => $evaluatedSubClaims,
    "supporting_sources" => $supportingSources,
    "contradicting_sources" => $contradictingSources,
    "metrics" => $metrics,
    "supporting_evidence" => $supportingEvidence,
    "contradicting_evidence" => $contradictingEvidence,
    "verification_limitations" => $verificationLimitations,
    "caveat" => $caveat,
    "domain" => $domain,
    "risk_level" => $riskLevel,
    "risk_explanation" => $riskExplanation,
    "is_insufficient_evidence" => $isInsufficientEvidence,
    "ml_classification" => $analysisData["ml_classification"] ?? null,
    "ml_confidence" => $analysisData["ml_confidence"] ?? null,
    "ml_bridge" => $analysisData["ml_bridge"] ?? null,
    "search_time" => $searchTime,
    "formatted_date" => $formattedDate
], JSON_UNESCAPED_SLASHES);

// 5. Persist fresh scan entry in database
$scanId = 0;
$tableCheck = $conn->query("SHOW TABLES LIKE 'scans'");
if ($tableCheck && $tableCheck->num_rows > 0) {
    $stmt = $conn->prepare("
        INSERT INTO scans (user_id, title, content, scan_type, trust_score, verdict, reasoning, source_credibility, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    if ($stmt) {
        $stmt->bind_param("isssissss", $userId, $title, $content, $scanType, $dbTrustScore, $verdict, $reasoningPayload, $sourceCredibility, $currentTimestamp);
        $stmt->execute();
        $scanId = $stmt->insert_id;
        $stmt->close();
    }
}

// 6. Return standardized API response
echo json_encode([
    "success" => true,
    "message" => "Dynamic fact-check analysis completed successfully",
    "data" => [
        "id" => $scanId,
        "user_id" => $userId,
        "title" => $title,
        "content" => $content,
        "trust_score" => $trustScore,
        "is_insufficient_evidence" => $isInsufficientEvidence,
        "verdict" => $verdict,
        "risk_level" => $riskLevel,
        "risk_explanation" => $riskExplanation,
        "summary" => $summary,
        "original_explanation" => $originalExplanation,
        "reasons" => $reasons,
        "evidence_supporting_score" => $evidenceSupportingScore,
        "sub_claims" => $evaluatedSubClaims,
        "supporting_sources" => $supportingSources,
        "contradicting_sources" => $contradictingSources,
        "metrics" => $metrics,
        "supporting_evidence" => $supportingEvidence,
        "contradicting_evidence" => $contradictingEvidence,
        "verification_limitations" => $verificationLimitations,
        "caveat" => $caveat,
        "source_credibility" => $sourceCredibility,
        "domain" => $domain,
        "scan_type" => $scanType,
        "timestamp" => $currentTimestamp,
        "formatted_date" => $formattedDate,
        "search_time" => $searchTime,
        "ml_classification" => $analysisData["ml_classification"] ?? null,
        "ml_confidence" => $analysisData["ml_confidence"] ?? null,
        "ml_bridge" => $analysisData["ml_bridge"] ?? null
    ]
], JSON_UNESCAPED_SLASHES);

$conn->close();
?>
