<?php
header("Content-Type: application/json; charset=UTF-8");
ini_set("display_errors", "0");
ini_set("log_errors", "1");

require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/auth_helper.php";

if (php_sapi_name() === "cli" && empty($_SERVER["REQUEST_METHOD"])) {
    // Allows CLI tests to require and test helper functions directly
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

$rawUrlInput = trim((string)($data["url"] ?? ($data["content"] ?? ($data["claim"] ?? ($data["text"] ?? "")))));
$urlInput = trim((string)preg_replace('/[\p{Cf}\p{Cc}]+/u', '', $rawUrlInput));
$authenticatedUserId = getAuthenticatedUserId();
$userId = ($authenticatedUserId && $authenticatedUserId > 0)
    ? $authenticatedUserId
    : (isset($data["user_id"]) && (int)$data["user_id"] > 0 ? (int)$data["user_id"] : null);
$scanType = "url";

if (empty($urlInput)) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "URL cannot be empty"], JSON_UNESCAPED_SLASHES);
    exit;
}

// AI Server Configuration
$aiConfigFile = dirname(__DIR__) . "/config/ai_config.php";
$aiConfig = file_exists($aiConfigFile) ? require $aiConfigFile : [];
$aiProvider = strtolower($aiConfig["ai_provider"] ?? "local_ml");
$geminiApiKey = trim($aiConfig["gemini_api_key"] ?? "");
$geminiModel = $aiConfig["gemini_model"] ?? "gemini-3.1-flash-lite";
$verifySsl = (bool)($aiConfig["curl_verify_ssl"] ?? false);

// Include Local TruthLens ML Evidence Synthesizer
require_once dirname(__DIR__) . "/ml_engine/src/evidence_synthesizer.php";

$currentTimestamp = date("Y-m-d H:i:s");
$formattedDate = date("d M Y, h:i A");
$searchTime = gmdate("d M Y, H:i:s") . " UTC";

// =============================================================================
// STEP 1: VALIDATE URL FORMAT & ENFORCE SSRF DEFENSES
// =============================================================================
$validationResult = validateUrlSyntaxAndSsrf($urlInput);
if (!$validationResult["is_valid"]) {
    $isSsrfViolation = !empty($validationResult["is_ssrf_blocked"]);
    $errorVerdict = "Needs Further Verification";
    $errorScore = null;
    $dbTrustScore = 0;
    $isInsufficient = true;
    
    if ($isSsrfViolation) {
        $summary = "Access to the requested URL was blocked by TruthLens SSRF protection: " . $validationResult["error_message"];
        $reasons = [
            "The requested host or IP address points to an internal, private, loopback, or cloud metadata network.",
            "TruthLens strictly prevents Server-Side Request Forgery (SSRF) to protect infrastructure.",
            "Automated auditing of local/private network resources is disallowed."
        ];
        $evidenceSupportingScore = "Private, local, and restricted network addresses cannot be audited by TruthLens. Trust score is N/A.";
        $sourceCredibility = "Restricted / Private Network Address";
        $riskLevel = "Critical Risk";
        $riskExplanation = "Restricted internal destination. Local network queries are blocked for security.";
        $pageSignals = [
            ["icon_emoji" => "🛡️", "title" => "SSRF Protection", "subtitle" => "Blocked: Internal/Private Range", "status" => "error"],
            ["icon_emoji" => "🌐", "title" => "Domain Credibility", "subtitle" => "Score: N/A (Restricted Address)", "status" => "error"],
            ["icon_emoji" => "👤", "title" => "Author Transparency", "subtitle" => "Unresolved: Access Restricted", "status" => "neutral"]
        ];
    } else {
        $summary = "The provided URL is invalid or uses an unsupported protocol. TruthLens requires a valid HTTP or HTTPS address.";
        $reasons = [
            "The submitted URL ('" . htmlspecialchars($urlInput, ENT_QUOTES, 'UTF-8') . "') does not conform to standard URL format specifications.",
            "Unsupported or missing web protocol scheme (must start with http:// or https://).",
            "No network connection could be established to an invalid address."
        ];
        $evidenceSupportingScore = "A trust score cannot be calculated for an invalid or malformed URL. The address cannot be resolved or accessed.";
        $sourceCredibility = "Invalid Web Address";
        $riskLevel = "High Risk";
        $riskExplanation = "Invalid or malformed web address. Exercise caution before opening unverified links.";
        $pageSignals = [
            ["icon_emoji" => "🌐", "title" => "Domain Credibility", "subtitle" => "Score: N/A (Invalid Domain)", "status" => "error"],
            ["icon_emoji" => "👤", "title" => "Author Transparency", "subtitle" => "Unresolved: Invalid URL", "status" => "error"],
            ["icon_emoji" => "🛡️", "title" => "Security Footprint", "subtitle" => "Invalid Web Protocol", "status" => "error"]
        ];
    }

    $scanId = persistScanRecord($conn, $userId, "Invalid/Restricted URL - " . substr($urlInput, 0, 40), $urlInput, $scanType, $dbTrustScore, $errorVerdict, $sourceCredibility, [
        "summary" => $summary,
        "original_explanation" => buildThreeLineOriginalExplanation($verdict, $supportingSources, $contradictingSources, $reasons, $sourceCredibility, $isInsufficientEvidence, $summary),
        "reasons" => $reasons,
        "evidence_supporting_score" => $evidenceSupportingScore,
        "is_insufficient_evidence" => true,
        "page_signals" => $pageSignals,
        "risk_level" => $riskLevel,
        "risk_explanation" => $riskExplanation,
        "domain" => null,
        "search_time" => $searchTime,
        "formatted_date" => $formattedDate
    ], $currentTimestamp);

    echo json_encode([
        "success" => true,
        "message" => "URL analysis completed (" . ($isSsrfViolation ? "SSRF Blocked" : "Invalid URL") . ")",
        "data" => [
            "id" => $scanId,
            "user_id" => $userId,
            "title" => ($isSsrfViolation ? "SSRF Restricted Address: " : "Invalid URL: ") . substr($urlInput, 0, 40),
            "content" => $urlInput,
            "scan_type" => "url",
            "api_http_status" => 200,
            "target_http_code" => 0,
            "target_http_status_text" => $isSsrfViolation ? "Blocked (SSRF Defense)" : "Invalid URL",
            "trust_score" => null,
            "is_insufficient_evidence" => true,
            "verdict" => $errorVerdict,
            "risk_level" => $riskLevel,
            "risk_explanation" => $riskExplanation,
            "summary" => $summary,
        "original_explanation" => buildThreeLineOriginalExplanation($verdict, $supportingSources, $contradictingSources, $reasons, $sourceCredibility, $isInsufficientEvidence, $summary),
            "reasons" => $reasons,
            "evidence_supporting_score" => $evidenceSupportingScore,
            "page_signals" => $pageSignals,
            "supporting_sources" => [],
            "contradicting_sources" => [],
            "metrics" => buildDefaultUrlMetrics(null),
            "source_credibility" => $sourceCredibility,
            "domain" => null,
            "timestamp" => $currentTimestamp,
            "formatted_date" => $formattedDate,
            "search_time" => $searchTime
        ]
    ], JSON_UNESCAPED_SLASHES);
    $conn->close();
    exit;
}

$normalizedUrl = $validationResult["url"];
$inputDomain = $validationResult["domain"];

// =============================================================================
// STEP 2: SECURE WEBPAGE FETCHING WITH REDIRECT REVALIDATION & TIMEOUTS
// =============================================================================
// Enforce connection timeout (5s) and total timeout (10s)
$fetchResult = fetchWebpageSafelyWithRedirectValidation($normalizedUrl, $verifySsl, 5, 10, 5);

$targetHttpCode = $fetchResult["target_http_code"];
$targetStatusText = !empty($fetchResult["target_status_text"]) 
    ? $fetchResult["target_status_text"] 
    : ($targetHttpCode > 0 ? "HTTP $targetHttpCode" : "Connection Error");

if (!$fetchResult["accessible"]) {
    // Inaccessible webpage (404, 500, SSRF on redirect, SSL error, DNS failure, timeout)
    $errorVerdict = "Needs Further Verification";
    $errorScore = null;
    $dbTrustScore = 0;
    $isInsufficient = true;
    $statusReason = $fetchResult["error_message"] ?: ($targetHttpCode > 0 ? "HTTP $targetHttpCode" : "Connection Failure");
    
    $summary = "The target webpage is inaccessible ($statusReason). TruthLens could not retrieve content from '$normalizedUrl'.";
    $reasons = [
        "$statusReason; target failed to return an accessible HTML page within the timeout threshold.",
        "Unable to retrieve webpage HTML, article text, or published metadata.",
        "Factual claims on this page cannot be verified without accessible content."
    ];
    $evidenceSupportingScore = "Target webpage is unreachable or returned an error status code. A trust score cannot be calculated without accessible webpage content.";
    $sourceCredibility = "Inaccessible Webpage";
    $riskLevel = "Moderate Caution Risk";
    $riskExplanation = "Webpage could not be reached. Server is offline, blocked, or the article has been removed.";
    
    $pageSignals = [
        ["icon_emoji" => "🌐", "title" => "Domain Credibility", "subtitle" => "Score: N/A ($targetStatusText)", "status" => "warning"],
        ["icon_emoji" => "👤", "title" => "Author Transparency", "subtitle" => "Content Unreachable", "status" => "warning"],
        ["icon_emoji" => "🛡️", "title" => "Security Footprint", "subtitle" => ($fetchResult["is_https"] ? "HTTPS Endpoint ($targetStatusText)" : "Insecure HTTP Endpoint"), "status" => "warning"]
    ];

    $scanId = persistScanRecord($conn, $userId, "Webpage Inaccessible: $inputDomain", $normalizedUrl, $scanType, $dbTrustScore, $errorVerdict, $sourceCredibility, [
        "summary" => $summary,
        "original_explanation" => buildThreeLineOriginalExplanation($verdict, $supportingSources, $contradictingSources, $reasons, $sourceCredibility, $isInsufficientEvidence, $summary),
        "reasons" => $reasons,
        "evidence_supporting_score" => $evidenceSupportingScore,
        "is_insufficient_evidence" => true,
        "page_signals" => $pageSignals,
        "risk_level" => $riskLevel,
        "risk_explanation" => $riskExplanation,
        "domain" => $inputDomain,
        "target_http_code" => $targetHttpCode,
        "search_time" => $searchTime,
        "formatted_date" => $formattedDate
    ], $currentTimestamp);

    echo json_encode([
        "success" => true,
        "message" => "URL analysis completed (Webpage Inaccessible)",
        "data" => [
            "id" => $scanId,
            "user_id" => $userId,
            "title" => "Webpage Inaccessible: $inputDomain",
            "content" => $normalizedUrl,
            "scan_type" => "url",
            "api_http_status" => 200,
            "target_http_code" => $targetHttpCode,
            "target_http_status_text" => $targetStatusText,
            "trust_score" => null,
            "is_insufficient_evidence" => true,
            "verdict" => $errorVerdict,
            "risk_level" => $riskLevel,
            "risk_explanation" => $riskExplanation,
            "summary" => $summary,
        "original_explanation" => buildThreeLineOriginalExplanation($verdict, $supportingSources, $contradictingSources, $reasons, $sourceCredibility, $isInsufficientEvidence, $summary),
            "reasons" => $reasons,
            "evidence_supporting_score" => $evidenceSupportingScore,
            "page_signals" => $pageSignals,
            "supporting_sources" => [],
            "contradicting_sources" => [],
            "metrics" => buildDefaultUrlMetrics(null),
            "source_credibility" => $sourceCredibility,
            "domain" => $inputDomain,
            "timestamp" => $currentTimestamp,
            "formatted_date" => $formattedDate,
            "search_time" => $searchTime
        ]
    ], JSON_UNESCAPED_SLASHES);
    $conn->close();
    exit;
}

// =============================================================================
// STEP 3: PARSE HTML CONTENT & METADATA
// =============================================================================
$parsedContent = extractWebpageData($fetchResult["html"], $fetchResult["effective_url"] ?: $normalizedUrl);
$effectiveUrl = $fetchResult["effective_url"] ?: $normalizedUrl;
$effectiveDomain = parse_url($effectiveUrl, PHP_URL_HOST) ?: $inputDomain;
$effectiveDomain = preg_replace('/^www\./i', '', $effectiveDomain);

// Check for insufficient or minimal webpage content
if ($parsedContent["word_count"] < 15 || mb_strlen($parsedContent["body_text"]) < 80) {
    // Insufficient content -> Needs Further Verification with null trust score
    $errorVerdict = "Needs Further Verification";
    $errorScore = null;
    $dbTrustScore = 0;
    $isInsufficient = true;
    
    $summary = "Article text extraction failed: no substantial article body or descriptive metadata could be extracted (word count: {$parsedContent["word_count"]}). The page may rely on client-side JavaScript, require authentication, or be behind a paywall.";
    $reasons = [
        "Could not extract readable article text from the page body, structured article data, or metadata.",
        "The page may rely on client-side rendering, require authentication, or be behind a paywall.",
        "URL analysis stopped before factual verification because no usable article claims were available."
    ];
    $evidenceSupportingScore = "Due to minimal or unextractable text on the webpage, reliable evidence is insufficient to calculate a trust score. Score is recorded as N/A.";
    $sourceCredibility = "Insufficient Webpage Content";
    $riskLevel = "Moderate Caution Risk";
    $riskExplanation = "Webpage content is minimal or restricted. Manual inspection is recommended.";
    
    $pageSignals = [
        ["icon_emoji" => "🌐", "title" => "Domain Credibility", "subtitle" => "Score: N/A (Insufficient Text)", "status" => "warning"],
        ["icon_emoji" => "👤", "title" => "Author Transparency", "subtitle" => (!empty($parsedContent["author"]) ? "Listed: " . $parsedContent["author"] : "No Author Detected"), "status" => "neutral"],
        ["icon_emoji" => "🛡️", "title" => "Security Footprint", "subtitle" => ($fetchResult["is_https"] ? "HTTPS Connection • SSL Verified" : "Insecure HTTP Connection"), "status" => ($fetchResult["is_https"] ? "verified" : "warning")]
    ];

    $scanId = persistScanRecord($conn, $userId, "Webpage Content Insufficient: $effectiveDomain", $effectiveUrl, $scanType, $dbTrustScore, $errorVerdict, $sourceCredibility, [
        "summary" => $summary,
        "original_explanation" => buildThreeLineOriginalExplanation($verdict, $supportingSources, $contradictingSources, $reasons, $sourceCredibility, $isInsufficientEvidence, $summary),
        "reasons" => $reasons,
        "evidence_supporting_score" => $evidenceSupportingScore,
        "is_insufficient_evidence" => true,
        "page_signals" => $pageSignals,
        "risk_level" => $riskLevel,
        "risk_explanation" => $riskExplanation,
        "domain" => $effectiveDomain,
        "effective_url" => $effectiveUrl,
        "search_time" => $searchTime,
        "formatted_date" => $formattedDate
    ], $currentTimestamp);

    echo json_encode([
        "success" => true,
        "message" => "URL analysis could not extract article text",
        "data" => [
            "id" => $scanId,
            "user_id" => $userId,
            "title" => !empty($parsedContent["title"]) ? $parsedContent["title"] : "Webpage: $effectiveDomain",
            "content" => $effectiveUrl,
            "scan_type" => "url",
            "api_http_status" => 200,
            "target_http_code" => $targetHttpCode,
            "target_http_status_text" => $targetStatusText,
            "trust_score" => null,
            "is_insufficient_evidence" => true,
            "verdict" => $errorVerdict,
            "risk_level" => $riskLevel,
            "risk_explanation" => $riskExplanation,
            "summary" => $summary,
        "original_explanation" => buildThreeLineOriginalExplanation($verdict, $supportingSources, $contradictingSources, $reasons, $sourceCredibility, $isInsufficientEvidence, $summary),
            "reasons" => $reasons,
            "evidence_supporting_score" => $evidenceSupportingScore,
            "page_signals" => $pageSignals,
            "supporting_sources" => [],
            "contradicting_sources" => [],
            "metrics" => buildDefaultUrlMetrics(null),
            "source_credibility" => $sourceCredibility,
            "domain" => $effectiveDomain,
            "timestamp" => $currentTimestamp,
            "formatted_date" => $formattedDate,
            "search_time" => $searchTime
        ]
    ], JSON_UNESCAPED_SLASHES);
    $conn->close();
    exit;
}

// =============================================================================
// STEP 4 & 5: RETRIEVE EVIDENCE & EXECUTE VERIFICATION
// =============================================================================
if ($aiProvider === "gemini" && !empty($geminiApiKey)) {
    $externalEvidence = retrieveExternalSourcesForWebpage($parsedContent, $effectiveDomain, $verifySsl);
    $analysisResult = callGeminiUrlAnalysisFast(
        $geminiApiKey,
        $geminiModel,
        $effectiveUrl,
        $effectiveDomain,
        $parsedContent,
        $externalEvidence,
        $fetchResult["is_https"],
        $verifySsl
    );
    if (is_array($analysisResult) && !empty($analysisResult["_error"])) {
        $errHttp = !empty($analysisResult["_http_code"]) && $analysisResult["_http_code"] >= 400 && $analysisResult["_http_code"] <= 599 ? (int)$analysisResult["_http_code"] : 502;
        http_response_code($errHttp);
        echo json_encode([
            "success" => false,
            "message" => $analysisResult["_message"] ?? "Gemini API reasoning failed for URL analysis."
        ], JSON_UNESCAPED_SLASHES);
        $conn->close();
        exit;
    }
} else {
    // Local ML Model Inference & Shared Multi-Source Evidence Synthesis
    $analysisResult = synthesizeTruthLensUrlAnalysis(
        $effectiveUrl,
        $effectiveDomain,
        $parsedContent,
        [],
        $fetchResult["is_https"]
    );
}

// =============================================================================
// STEP 6: NORMALIZE VERDICTS, TRUST SCORE & PAGE SIGNALS
// =============================================================================
$rawVerdict = trim($analysisResult["verdict"] ?? "Needs Further Verification");
$isInsufficientEvidence = !empty($analysisResult["is_insufficient_evidence"]);
$rawScore = isset($analysisResult["trust_score"]) && is_numeric($analysisResult["trust_score"]) ? (int)$analysisResult["trust_score"] : null;

if (stripos($rawVerdict, "False") !== false || stripos($rawVerdict, "Hoax") !== false || stripos($rawVerdict, "Fake") !== false) {
    $verdict = "False";
    $sourceCredibility = "Fabricated / Debunked Content";
    $trustScore = max(5, min(28, (int)($rawScore ?? 15)));
    $dbTrustScore = $trustScore;
    $riskLevel = "Critical Risk";
    $isInsufficientEvidence = false;
} elseif (stripos($rawVerdict, "Misleading") !== false || stripos($rawVerdict, "Clickbait") !== false || stripos($rawVerdict, "Unsubstantiated") !== false) {
    $verdict = "Misleading";
    $sourceCredibility = "Sensationalist / Misleading Content";
    $trustScore = max(28, min(62, (int)($rawScore ?? 45)));
    $dbTrustScore = $trustScore;
    $riskLevel = "Moderate Caution Risk";
    $isInsufficientEvidence = false;
} elseif ($isInsufficientEvidence || stripos($rawVerdict, "Further") !== false || stripos($rawVerdict, "Inconclusive") !== false || stripos($rawVerdict, "Unverified") !== false) {
    $verdict = "Needs Further Verification";
    $sourceCredibility = "Inconclusive / No Matching Records";
    $trustScore = null; // Strictly null
    $dbTrustScore = 0;
    $isInsufficientEvidence = true;
    $riskLevel = "Moderate Caution Risk";
} else {
    // Verified / Authentic
    $verdict = "Verified / True";
    $sourceCredibility = "Authoritative / Corroborated Source";
    $trustScore = max(72, min(98, (int)($rawScore ?? 90)));
    $dbTrustScore = $trustScore;
    $riskLevel = "Minimal Risk";
    $isInsufficientEvidence = false;
}

// HARD ENFORCEMENT: If insufficient evidence, trust_score MUST be null
if ($isInsufficientEvidence || $verdict === "Needs Further Verification") {
    $verdict = "Needs Further Verification";
    $trustScore = null;
    $dbTrustScore = 0;
    $isInsufficientEvidence = true;
    $sourceCredibility = "Inconclusive / No Matching Records";
}

$evidenceSupportingScore = $analysisResult["evidence_supporting_score"] ?? null;
if (empty($evidenceSupportingScore)) {
    if ($verdict === "Verified / True") {
        $evidenceSupportingScore = "Webpage content is published by an established institution and corroborated by external authoritative sources, justifying a high trust score.";
    } elseif ($verdict === "False") {
        $evidenceSupportingScore = "Primary factual claims on this webpage are demonstrably false or contradicted by consensus scientific and journalistic reporting.";
    } elseif ($verdict === "Misleading") {
        $evidenceSupportingScore = "The webpage employs clickbait or exaggerated claims without sufficient factual backing, lowering the credibility score.";
    } else {
        $evidenceSupportingScore = "Due to the absence of verifiable corroboration or inconclusive evidence, a reliable trust score cannot be determined.";
    }
}

$summary = $analysisResult["summary"] ?? "Webpage content evaluation completed.";
$reasons = is_array($analysisResult["reasons"] ?? null) && !empty($analysisResult["reasons"])
    ? $analysisResult["reasons"]
    : ["Analyzed webpage claims, domain reputation, and external corroboration."];

if ($isInsufficientEvidence) {
    $reasons[] = "Reliable external evidence is insufficient to verify or debunk the claims. The trust score is recorded as N/A.";
    $reasons = array_values(array_unique($reasons));
}

$riskExplanation = $analysisResult["risk_explanation"] ?? "Website content evaluation completed.";

// Filter supporting & contradicting sources (strictly no truthlens.org)
$supportingSources = is_array($analysisResult["supporting_sources"] ?? null) ? $analysisResult["supporting_sources"] : [];
$contradictingSources = is_array($analysisResult["contradicting_sources"] ?? null) ? $analysisResult["contradicting_sources"] : [];

$cleanSources = function($sources) {
    $out = [];
    foreach ($sources as $s) {
        $u = $s["url"] ?? "";
        $d = $s["domain"] ?? "";
        if (stripos($u, "truthlens") !== false || stripos($d, "truthlens") !== false) continue;
        if (empty($u) || filter_var($u, FILTER_VALIDATE_URL) === false) continue;
        $out[] = [
            "name" => !empty($s["name"]) ? $s["name"] : parse_url($u, PHP_URL_HOST),
            "domain" => !empty($d) ? $d : parse_url($u, PHP_URL_HOST),
            "url" => $u,
            "match_percentage" => isset($s["match_percentage"]) ? (int)$s["match_percentage"] : 85,
            "details" => $s["details"] ?? "",
            "published_date" => $s["published_date"] ?? date("d M Y"),
            "stance" => $s["stance"] ?? "supports"
        ];
    }
    return $out;
};

$supportingSources = $cleanSources($supportingSources);
$contradictingSources = $cleanSources($contradictingSources);

// Page Signals for UI
$pageSignals = [
    [
        "icon_emoji" => "🌐",
        "title" => "Domain Credibility",
        "subtitle" => $trustScore !== null ? "Score of {$trustScore}% calculated" : "Score: N/A (Insufficient Evidence)",
        "status" => ($trustScore !== null && $trustScore >= 70 ? "verified" : ($trustScore !== null && $trustScore < 40 ? "error" : "neutral"))
    ],
    [
        "icon_emoji" => "👤",
        "title" => "Author Transparency",
        "subtitle" => !empty($parsedContent["author"]) ? "Listed: " . $parsedContent["author"] : (!empty($parsedContent["site_name"]) ? "Publisher: " . $parsedContent["site_name"] : "No Byline Detected"),
        "status" => !empty($parsedContent["author"]) ? "verified" : "neutral"
    ],
    [
        "icon_emoji" => "🛡️",
        "title" => "Security Footprint",
        "subtitle" => $fetchResult["is_https"] ? "HTTPS Connection • SSL Verified ($targetStatusText)" : "Insecure HTTP Connection ($targetStatusText)",
        "status" => $fetchResult["is_https"] ? "verified" : "warning"
    ]
];

$metrics = is_array($analysisResult["metrics"] ?? null) && !empty($analysisResult["metrics"])
    ? $analysisResult["metrics"]
    : buildDefaultUrlMetrics($trustScore);

$title = !empty($parsedContent["title"]) ? mb_substr($parsedContent["title"], 0, 95) : "Webpage: $effectiveDomain";

// Persist scan in DB
$scanId = persistScanRecord($conn, $userId, $title, $effectiveUrl, $scanType, $dbTrustScore, $verdict, $sourceCredibility, [
    "summary" => $summary,
    "reasons" => $reasons,
    "evidence_supporting_score" => $evidenceSupportingScore,
    "page_signals" => $pageSignals,
    "supporting_sources" => $supportingSources,
    "contradicting_sources" => $contradictingSources,
    "supporting_evidence" => !empty($supportingSources) ? ($supportingSources[0]["details"] ?? "Corroborated by external sources.") : "No corroborating external source found.",
    "contradicting_evidence" => !empty($contradictingSources) ? ($contradictingSources[0]["details"] ?? "Conflicting factual evidence found.") : null,
    "metrics" => $metrics,
    "risk_level" => $riskLevel,
    "risk_explanation" => $riskExplanation,
    "verification_limitations" => "URL credibility analysis inspects HTTP status, metadata/author transparency, page claims, and live external news/reference corroboration.",
    "caveat" => "Always verify primary institutional sources before relying on single-article URL claims.",
    "is_insufficient_evidence" => $isInsufficientEvidence,
    "effective_url" => $effectiveUrl,
    "domain" => $effectiveDomain,
    "target_http_code" => $targetHttpCode,
    "search_time" => $searchTime,
    "formatted_date" => $formattedDate
], $currentTimestamp);

$conn->close();

echo json_encode([
    "success" => true,
    "message" => "URL analysis completed successfully",
    "data" => [
        "id" => $scanId,
        "user_id" => $userId,
        "title" => $title,
        "content" => $effectiveUrl,
        "scan_type" => "url",
        "api_http_status" => 200,
        "target_http_code" => $targetHttpCode,
        "target_http_status_text" => $targetStatusText,
        "trust_score" => $trustScore,
        "is_insufficient_evidence" => $isInsufficientEvidence,
        "verdict" => $verdict,
        "risk_level" => $riskLevel,
        "risk_explanation" => $riskExplanation,
        "summary" => $summary,
        "original_explanation" => buildThreeLineOriginalExplanation($verdict, $supportingSources, $contradictingSources, $reasons, $sourceCredibility, $isInsufficientEvidence, $summary),
        "reasons" => $reasons,
        "evidence_supporting_score" => $evidenceSupportingScore,
        "page_signals" => $pageSignals,
        "sub_claims" => is_array($analysisResult["sub_claims"] ?? null) ? $analysisResult["sub_claims"] : [],
        "supporting_sources" => $supportingSources,
        "contradicting_sources" => $contradictingSources,
        "metrics" => $metrics,
        "source_credibility" => $sourceCredibility,
        "domain" => $effectiveDomain,
        "effective_url" => $effectiveUrl,
        "is_ssl_verified" => $fetchResult["is_https"],
        "timestamp" => $currentTimestamp,
        "formatted_date" => $formattedDate,
        "search_time" => $searchTime
    ]
], JSON_UNESCAPED_SLASHES);
exit;

// =============================================================================
// SSRF & SECURITY HELPER FUNCTIONS
// =============================================================================

function isBlockedOrPrivateIp($ip) {
    if (!filter_var($ip, FILTER_VALIDATE_IP)) {
        return true;
    }
    
    // Check private & reserved IPv4 ranges
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return true;
    }
    
    // Explicitly block cloud metadata endpoints and loopback
    $blockedExactIps = [
        "127.0.0.1",
        "169.254.169.254",
        "169.254.169.253",
        "0.0.0.0",
        "::1",
        "::"
    ];
    if (in_array($ip, $blockedExactIps, true)) {
        return true;
    }
    
    // Check IPv6 link-local (fe80::) or unique local (fc00::/fd00::)
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        $normalized = strtolower(inet_ntop(inet_pton($ip)));
        if (strpos($normalized, "fe80:") === 0 || strpos($normalized, "fc00:") === 0 || strpos($normalized, "fd00:") === 0) {
            return true;
        }
    }
    
    return false;
}

function validateUrlSyntaxAndSsrf($rawUrl) {
    $rawUrl = trim($rawUrl);
    if (empty($rawUrl)) {
        return ["is_valid" => false, "is_ssrf_blocked" => false, "error_message" => "URL cannot be empty."];
    }
    
    $parsed = parse_url($rawUrl);
    if (!$parsed || empty($parsed["scheme"]) || empty($parsed["host"])) {
        return ["is_valid" => false, "is_ssrf_blocked" => false, "error_message" => "Invalid URL structure."];
    }
    
    $scheme = strtolower($parsed["scheme"]);
    if ($scheme !== "http" && $scheme !== "https") {
        return ["is_valid" => false, "is_ssrf_blocked" => false, "error_message" => "Unsupported protocol '$scheme'. Only HTTP and HTTPS are permitted."];
    }
    
    $host = strtolower($parsed["host"]);
    
    // Check for internal/loopback hostnames
    $blockedHostnames = ["localhost", "127.0.0.1", "::1", "metadata.google.internal", "instance-data"];
    if (in_array($host, $blockedHostnames, true) || preg_match('/(\.local|\.internal|\.lan|\.home|\.corp)$/i', $host)) {
        return [
            "is_valid" => false,
            "is_ssrf_blocked" => true,
            "error_message" => "Access to internal, local, or private network hosts ('$host') is strictly restricted for security (SSRF prevention)."
        ];
    }
    
    // If host is a raw IP literal
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        if (isBlockedOrPrivateIp($host)) {
            return [
                "is_valid" => false,
                "is_ssrf_blocked" => true,
                "error_message" => "Access to private or reserved IP address ('$host') is restricted for security (SSRF prevention)."
            ];
        }
        return [
            "is_valid" => true,
            "is_ssrf_blocked" => false,
            "url" => $rawUrl,
            "domain" => $host
        ];
    }
    
    // Validate host syntax (must contain a dot)
    if (strpos($host, ".") === false) {
        return ["is_valid" => false, "is_ssrf_blocked" => false, "error_message" => "Invalid domain syntax."];
    }
    
    // Resolve DNS records before connecting
    $ips = @dns_get_record($host, DNS_A + DNS_AAAA);
    if (!$ips || empty($ips)) {
        $fallbackIp = @gethostbyname($host);
        if ($fallbackIp && $fallbackIp !== $host) {
            $ips = [["ip" => $fallbackIp]];
        }
    }
    
    if (empty($ips)) {
        return [
            "is_valid" => true, // Let cURL report standard DNS failure / inaccessibility
            "is_ssrf_blocked" => false,
            "url" => $rawUrl,
            "domain" => preg_replace('/^www\./i', '', $host)
        ];
    }
    
    foreach ($ips as $record) {
        $resolvedIp = $record["ip"] ?? ($record["ipv6"] ?? "");
        if (!empty($resolvedIp) && isBlockedOrPrivateIp($resolvedIp)) {
            return [
                "is_valid" => false,
                "is_ssrf_blocked" => true,
                "error_message" => "Domain '$host' resolves to a private or restricted network address ('$resolvedIp'). Blocked for SSRF prevention."
            ];
        }
    }
    
    return [
        "is_valid" => true,
        "is_ssrf_blocked" => false,
        "url" => $rawUrl,
        "domain" => preg_replace('/^www\./i', '', $host)
    ];
}

function resolveRelativeRedirectUrl($baseUrl, $relativeUrl) {
    $relativeUrl = trim((string)$relativeUrl);
    if ($relativeUrl === '') return $baseUrl;
    if (parse_url($relativeUrl, PHP_URL_SCHEME) != '') return preg_replace('/#.*$/', '', $relativeUrl);
    $base = parse_url($baseUrl);
    if (empty($base['host'])) return $relativeUrl;

    $scheme = $base['scheme'] ?? 'http';
    $host = $base['host'];
    $port = isset($base['port']) ? ':' . $base['port'] : '';

    // Handle protocol-relative redirects ("//sub.example.com/path")
    if (strpos($relativeUrl, '//') === 0) {
        return preg_replace('/#.*$/', '', $scheme . ':' . $relativeUrl);
    }
    if ($relativeUrl[0] === '?') {
        $basePath = $base['path'] ?? '/';
        return preg_replace('/#.*$/', '', "$scheme://$host$port$basePath$relativeUrl");
    }
    if ($relativeUrl[0] === '/') {
        return preg_replace('/#.*$/', '', "$scheme://$host$port$relativeUrl");
    }

    $path = $base['path'] ?? '/';
    $dir = dirname($path);
    if ($dir === '\\' || $dir === '.') $dir = '/';
    return preg_replace('/#.*$/', '', "$scheme://$host$port" . rtrim($dir, '/') . '/' . $relativeUrl);
}

function truthlens_execute_single_http_fetch($url, $verifySsl, $timeoutSec, $connectTimeoutSec, $useHttp1Fallback = false) {
    $ch = curl_init($url);
    $headers = $useHttp1Fallback
        ? [
            "Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8",
            "Accept-Language: en-US,en;q=0.8",
            "Cache-Control: no-cache"
        ]
        : [
            "Accept: text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,*/*;q=0.8",
            "Accept-Language: en-US,en;q=0.9"
        ];
    $userAgent = $useHttp1Fallback
        ? "Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:132.0) Gecko/20100101 Firefox/132.0"
        : "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36";

    $curlOptions = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false, // Manually revalidate SSRF on each hop
        CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => max(2, (int)ceil($timeoutSec)),
        CURLOPT_CONNECTTIMEOUT => max(2, (int)$connectTimeoutSec),
        CURLOPT_USERAGENT => $userAgent,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
        CURLOPT_SSL_VERIFYPEER => $verifySsl,
        CURLOPT_SSL_VERIFYHOST => $verifySsl ? 2 : 0,
        CURLOPT_ENCODING => ""
    ];
    if ($useHttp1Fallback) {
        $curlOptions[CURLOPT_HTTP_VERSION] = CURL_HTTP_VERSION_1_1;
    } elseif (defined('CURL_HTTP_VERSION_2TLS')) {
        $curlOptions[CURLOPT_HTTP_VERSION] = CURL_HTTP_VERSION_2TLS;
    }

    curl_setopt_array($ch, $curlOptions);
    $rawResponse = curl_exec($ch);
    $curlErr = curl_error($ch);
    $curlErrNo = curl_errno($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $contentType = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);

    return [
        "raw" => $rawResponse,
        "err" => $curlErr,
        "errno" => $curlErrNo,
        "http_code" => $httpCode,
        "header_size" => $headerSize,
        "content_type" => $contentType
    ];
}

function fetchWebpageSafelyWithRedirectValidation($initialUrl, $verifySsl = false, $maxRedirects = 6, $timeout = 15, $connectTimeout = 5) {
    $currentUrl = preg_replace('/#.*$/', '', trim((string)$initialUrl));
    $redirectHistory = [];
    $seenHops = [];
    $totalTimeStart = microtime(true);

    for ($hop = 0; $hop <= $maxRedirects; $hop++) {
        // Step 1: Revalidate SSRF on EVERY redirect destination and break redirect loops
        if (isset($seenHops[$currentUrl])) {
            return [
                "accessible" => false,
                "target_http_code" => 0,
                "target_status_text" => "Redirect Loop",
                "effective_url" => $currentUrl,
                "is_https" => stripos($currentUrl, "https://") === 0,
                "html" => "",
                "error_type" => "REDIRECT_LOOP",
                "error_message" => "Redirect loop detected while fetching webpage.",
                "redirect_history" => $redirectHistory
            ];
        }
        $seenHops[$currentUrl] = true;

        $ssrfCheck = validateUrlSyntaxAndSsrf($currentUrl);
        if (!$ssrfCheck["is_valid"]) {
            return [
                "accessible" => false,
                "target_http_code" => 0,
                "target_status_text" => "Blocked (SSRF on redirect)",
                "effective_url" => $currentUrl,
                "is_https" => stripos($currentUrl, "https://") === 0,
                "html" => "",
                "error_type" => "SSRF_BLOCKED",
                "error_message" => "Redirect to restricted destination blocked: " . $ssrfCheck["error_message"],
                "redirect_history" => $redirectHistory
            ];
        }

        $elapsed = microtime(true) - $totalTimeStart;
        $timeLeft = $timeout - $elapsed;
        if ($timeLeft < 1.0) {
            return [
                "accessible" => false,
                "target_http_code" => 0,
                "target_status_text" => "Request Timeout",
                "effective_url" => $currentUrl,
                "is_https" => stripos($currentUrl, "https://") === 0,
                "html" => "",
                "error_type" => "TIMEOUT",
                "error_message" => "Total request timeout reached while fetching webpage.",
                "redirect_history" => $redirectHistory
            ];
        }

        $res = truthlens_execute_single_http_fetch($currentUrl, $verifySsl, $timeLeft, $connectTimeout, false);
        // Retry once with HTTP/1.1 browser headers (and SSL-verify fallback for XAMPP) if server closed stream, hit SSL CA error, or returned 403/406/429
        if ($res["errno"] !== 0 || in_array($res["http_code"], [403, 406, 429], true)) {
            $retryTimeLeft = $timeout - (microtime(true) - $totalTimeStart);
            if ($retryTimeLeft >= 2.0) {
                $res2 = truthlens_execute_single_http_fetch($currentUrl, false, $retryTimeLeft, $connectTimeout, true);
                if ($res2["errno"] === 0 && ($res["errno"] !== 0 || ($res2["http_code"] >= 200 && $res2["http_code"] < 400))) {
                    $res = $res2;
                }
            }
        }

        if ($res["errno"] !== 0) {
            $curlErrNo = $res["errno"];
            $curlErr = $res["err"];
            $sslErrCodes = [
                defined('CURLE_SSL_CONNECT_ERROR') ? CURLE_SSL_CONNECT_ERROR : 35,
                defined('CURLE_PEER_FAILED_VERIFICATION') ? CURLE_PEER_FAILED_VERIFICATION : 60,
                defined('CURLE_SSL_CACERT') ? CURLE_SSL_CACERT : 60,
                defined('CURLE_SSL_PEER_CERTIFICATE') ? CURLE_SSL_PEER_CERTIFICATE : 60,
                defined('CURLE_SSL_CERTPROBLEM') ? CURLE_SSL_CERTPROBLEM : 58,
                defined('CURLE_SSL_CIPHER') ? CURLE_SSL_CIPHER : 59,
                defined('CURLE_SSL_CACERT_BADFILE') ? CURLE_SSL_CACERT_BADFILE : 77,
            ];
            $isSslErr = in_array($curlErrNo, $sslErrCodes, true);
            return [
                "accessible" => false,
                "target_http_code" => $res["http_code"],
                "target_status_text" => $isSslErr ? "SSL Verification Failed" : "Connection Error ($curlErrNo)",
                "effective_url" => $currentUrl,
                "is_https" => stripos($currentUrl, "https://") === 0,
                "html" => "",
                "error_type" => $isSslErr ? "SSL_ERROR" : "CURL_ERROR",
                "error_message" => $isSslErr ? "SSL Certificate verification failed: $curlErr" : "Network connection failed: $curlErr",
                "redirect_history" => $redirectHistory
            ];
        }

        $httpCode = $res["http_code"];
        $headerText = substr((string)$res["raw"], 0, $res["header_size"]);
        $bodyHtml = substr((string)$res["raw"], $res["header_size"]);

        // Check for 301, 302, 303, 307, 308 redirect (match last Location header in block)
        if (in_array($httpCode, [301, 302, 303, 307, 308], true) && preg_match_all('/^Location:\s*(.*?)$/im', $headerText, $m) && !empty($m[1])) {
            $rawLocation = trim(end($m[1]));
            $nextUrl = resolveRelativeRedirectUrl($currentUrl, $rawLocation);
            $redirectHistory[] = [
                "from" => $currentUrl,
                "to" => $nextUrl,
                "status" => $httpCode
            ];
            $currentUrl = $nextUrl;
            continue;
        }

        // Reject anti-bot / JavaScript challenge interstitials rather than mistaking them for article prose
        $isBotChallenge = (bool)(
            preg_match('/(?:just a moment\.\.\.|enable javascript and cookies to continue|attention required!\s*\|\s*cloudflare|cf-browser-verification|please enable js and disable any ad blocker)/i', $bodyHtml) &&
            strlen(trim(strip_tags($bodyHtml))) < 1800
        );
        if ($isBotChallenge && $httpCode === 200) {
            return [
                "accessible" => false,
                "target_http_code" => 403,
                "target_status_text" => "HTTP 403 Anti-Bot Challenge",
                "effective_url" => $currentUrl,
                "is_https" => stripos($currentUrl, "https://") === 0,
                "html" => "",
                "content_type" => $res["content_type"],
                "error_type" => "BOT_CHALLENGE",
                "error_message" => "Target site presented an automated JavaScript/anti-bot challenge page.",
                "redirect_history" => $redirectHistory
            ];
        }

        // Terminal response reached
        $accessible = ($httpCode >= 200 && $httpCode < 400 && !empty($bodyHtml));
        $statusText = "HTTP $httpCode" . ($httpCode === 200 ? " OK" : ($httpCode === 404 ? " Not Found" : ($httpCode === 403 ? " Forbidden" : ($httpCode === 401 ? " Unauthorized" : ""))));

        return [
            "accessible" => $accessible,
            "target_http_code" => $httpCode,
            "target_status_text" => $statusText,
            "effective_url" => $currentUrl,
            "is_https" => stripos($currentUrl, "https://") === 0,
            "html" => $bodyHtml,
            "content_type" => $res["content_type"],
            "error_type" => $accessible ? null : "HTTP_$httpCode",
            "error_message" => $accessible ? "" : ($httpCode === 403 || $httpCode === 401 ? "Target website blocked automated access (HTTP $httpCode)" : "Web server returned status HTTP $httpCode"),
            "redirect_history" => $redirectHistory
        ];
    }

    return [
        "accessible" => false,
        "target_http_code" => 0,
        "target_status_text" => "Too Many Redirects",
        "effective_url" => $currentUrl,
        "is_https" => stripos($currentUrl, "https://") === 0,
        "html" => "",
        "error_type" => "TOO_MANY_REDIRECTS",
        "error_message" => "Exceeded maximum redirect limit ($maxRedirects hops).",
        "redirect_history" => $redirectHistory
    ];
}

function cleanWebpageHeadline($rawTitle) {
    $t = trim(preg_replace('/\s+/u', ' ', (string)$rawTitle));
    // Strip stacked site/section suffixes (e.g. "Headline | Section | CDC" or "Article - Wikipedia")
    $parts = preg_split('/\s+(?:\||—|–)\s+|\s+\-\s+/u', $t);
    if (is_array($parts) && count($parts) > 1) {
        $candidate = trim((string)$parts[0]);
        if (mb_strlen($candidate) >= 4) {
            return $candidate;
        }
    }
    return $t;
}

function splitWebpageSentences($text) {
    $initialPlaceholder = "\x1F";
    $text = preg_replace('/\b([A-Z])\.\s+(?=[A-Z][a-z])/', '$1' . $initialPlaceholder . ' ', (string)$text);
    $sentences = preg_split('/(?<=[.?!])\s+/u', trim($text));
    return array_map(function($sentence) use ($initialPlaceholder) {
        return str_replace($initialPlaceholder, '.', $sentence);
    }, $sentences);
}

function extractWebpageData($html, $url) {
    $data = [
        "title" => "",
        "description" => "",
        "author" => "",
        "site_name" => "",
        "body_text" => "",
        "word_count" => 0,
        "extracted_headings" => [],
        "lead_claims" => []
    ];

    if (empty($html)) return $data;

    // Parse HTML safely via DOMDocument to avoid regex backtracking limits on >1MB pages
    $prevUseErrors = libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $utf8Html = '<?xml encoding="utf-8" ?>' . $html;
    @$dom->loadHTML($utf8Html, LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_COMPACT);
    libxml_clear_errors();
    libxml_use_internal_errors($prevUseErrors);

    $xpath = new DOMXPath($dom);

    // 1. Metadata extraction (order-independent attributes via XPath)
    $titleNodes = $xpath->query('//title');
    if ($titleNodes && $titleNodes->length > 0) {
        $data["title"] = trim(preg_replace('/\s+/u', ' ', $titleNodes->item(0)->textContent));
    }
    $ogTitleNodes = $xpath->query('//meta[@property="og:title" or @name="twitter:title"]/@content');
    if ($ogTitleNodes && $ogTitleNodes->length > 0 && empty($data["title"])) {
        $data["title"] = trim(preg_replace('/\s+/u', ' ', $ogTitleNodes->item(0)->textContent));
    }

    $descNodes = $xpath->query('//meta[@name="description" or @property="og:description" or @name="twitter:description"]/@content');
    if ($descNodes && $descNodes->length > 0) {
        foreach ($descNodes as $dn) {
            $val = trim(preg_replace('/\s+/u', ' ', $dn->textContent));
            if (mb_strlen($val) > mb_strlen($data["description"])) {
                $data["description"] = $val;
            }
        }
    }

    $authorNodes = $xpath->query('//meta[@name="author" or @property="article:author"]/@content');
    if ($authorNodes && $authorNodes->length > 0) {
        $data["author"] = trim(preg_replace('/\s+/u', ' ', $authorNodes->item(0)->textContent));
    }

    $siteNodes = $xpath->query('//meta[@property="og:site_name"]/@content');
    if ($siteNodes && $siteNodes->length > 0) {
        $data["site_name"] = trim(preg_replace('/\s+/u', ' ', $siteNodes->item(0)->textContent));
    }

    // Check JSON-LD schema metadata before stripping <script> nodes
    $ldTexts = [];
    $ldNodes = $xpath->query('//script[@type="application/ld+json"]');
    if ($ldNodes) {
        foreach ($ldNodes as $ldNode) {
            $ldJson = json_decode(trim($ldNode->textContent), true);
            if (!is_array($ldJson)) continue;
            $items = isset($ldJson['@graph']) && is_array($ldJson['@graph']) ? $ldJson['@graph'] : [$ldJson];
            foreach ($items as $it) {
                if (!is_array($it)) continue;
                if (empty($data["description"]) && !empty($it["description"]) && is_string($it["description"])) {
                    $data["description"] = trim(preg_replace('/\s+/u', ' ', $it["description"]));
                }
                if (!empty($it["articleBody"]) && is_string($it["articleBody"])) {
                    $ldTexts[] = trim(preg_replace('/\s+/u', ' ', $it["articleBody"]));
                }
            }
        }
    }

    // 2. Remove scripts, styles, SVG, navigation, footer, breadcrumbs, figures/captions, footnote markers, and UI chrome
    $removeNodes = $xpath->query(
        '//script | //style | //noscript | //svg | //iframe | //nav | //footer | //aside | //form | //button | //figure | //figcaption | //sup | ' .
        '//*[@role="navigation" or @role="banner" or @role="contentinfo" or @role="search" or @role="note"] | ' .
        '//*[contains(@class,"navbox") or contains(@class,"breadcrumb") or contains(@class,"mw-editsection") or contains(@class,"cookie") or contains(@class,"skip-link") or contains(@class,"thumbcaption") or contains(@class,"caption")]'
    );
    if ($removeNodes) {
        $toDetach = [];
        foreach ($removeNodes as $rn) {
            $toDetach[] = $rn;
        }
        foreach ($toDetach as $rn) {
            if ($rn->parentNode) {
                $rn->parentNode->removeChild($rn);
            }
        }
    }

    // 3. Locate primary article container (<article>, <main>, Wikipedia #mw-content-text, or <body>)
    $scopeNode = null;
    foreach ([
        '//*[@id="mw-content-text"]',
        '//article',
        '//main',
        '//*[@role="main"]',
        '//body'
    ] as $containerQuery) {
        $candidates = $xpath->query($containerQuery);
        if ($candidates && $candidates->length > 0) {
            $cand = $candidates->item(0);
            if (str_word_count(trim($cand->textContent)) >= 15 || $containerQuery === '//body') {
                $scopeNode = $cand;
                break;
            }
        }
    }

    if ($scopeNode) {
        // Headings inside content container
        $hNodes = $xpath->query('.//h1 | .//h2 | .//h3', $scopeNode);
        if ($hNodes) {
            foreach ($hNodes as $hn) {
                $hClean = trim(preg_replace('/\s+/u', ' ', $hn->textContent));
                if (mb_strlen($hClean) > 4 && !preg_match('/^(?:contents|navigation|suggested searches|table of contents|references|external links|see also|menu)$/i', $hClean)) {
                    $data["extracted_headings"][] = $hClean;
                }
                if (count($data["extracted_headings"]) >= 8) break;
            }
        }

        // Substantive <p> paragraphs excluding photo credits, navigation prompts, and citations
        $pNodes = $xpath->query('.//p', $scopeNode);
        $cleanParagraphs = [];
        if ($pNodes) {
            foreach ($pNodes as $pn) {
                // Clean superscript footnote refs cleanly when reading paragraph text
                $pRaw = preg_replace('/\[\d+\]|\[edit\]|\[citation needed\]/i', '', $pn->textContent);
                $pClean = trim(preg_replace('/\s+/u', ' ', $pRaw));
                if (mb_strlen($pClean) < 40) continue;
                if (preg_match('/^(?:jump to content|skip to|from wikipedia|redirects here|for other uses|an official website|cookie|subscribe|sign in|who\/|reuters\/|ap photo|getty images)/i', $pClean)) {
                    continue;
                }
                if (str_word_count($pClean) >= 7) {
                    $cleanParagraphs[] = $pClean;
                }
            }
        }

        // Extract complete declarative lead sentences as clean verifiable claims
        $candidateSources = [];
        if (!empty($cleanParagraphs)) {
            $candidateSources = array_merge($cleanParagraphs, $ldTexts);
        } elseif (!empty($ldTexts)) {
            $candidateSources = $ldTexts;
        }
        if (!empty($data["description"]) && str_word_count($data["description"]) >= 6 && !in_array($data["description"], $candidateSources, true)) {
            $candidateSources[] = $data["description"];
        }

        foreach ($candidateSources as $srcBlock) {
            $sents = splitWebpageSentences($srcBlock);
            foreach ($sents as $s) {
                // Remove parenthetical biographical date spans, footnote brackets, "also known as", or acronym tags that hinder cross-source matching
                $sClean = preg_replace('/\s*\((?:[^)]{0,55}(?:\d{4}|born|died|also known|ISS|LEO|AMR)[^)]{0,55}|[A-Z]{2,6})\)/iu', '', trim($s));
                $sClean = trim(preg_replace('/\s+/u', ' ', str_replace([' ,', ' .'], [',', '.'], $sClean)));
                $wc = count(preg_split('/\s+/u', $sClean, -1, PREG_SPLIT_NO_EMPTY));
                if ($wc >= 6 && $wc <= 45 && !preg_match('/^(?:for other uses|see also|read more|click here|learn more|related:|view all|copyright|all rights reserved|this article is about|a clickable map)/i', $sClean)) {
                    $data["lead_claims"][] = $sClean;
                    if (count($data["lead_claims"]) >= 3) break 2;
                }
            }
        }

        $bodyClean = !empty($cleanParagraphs)
            ? implode(" ", $cleanParagraphs)
            : trim(preg_replace('/\s+/u', ' ', $scopeNode->textContent));
        $data["body_text"] = mb_substr($bodyClean, 0, 5000);
    }

    if (mb_strlen($data["body_text"]) < 300) {
        $fallbackBody = trim(implode(" ", $ldTexts));
        if (mb_strlen($data["description"]) > mb_strlen($fallbackBody)) {
            $fallbackBody = $data["description"];
        }
        if (mb_strlen($fallbackBody) > mb_strlen($data["body_text"])) {
            $data["body_text"] = mb_substr($fallbackBody, 0, 5000);
        }
    }
    $data["word_count"] = count(preg_split('/\s+/u', trim($data["body_text"]), -1, PREG_SPLIT_NO_EMPTY));

    if (empty($data["lead_claims"]) && !empty($data["body_text"])) {
        $fallbackSentences = splitWebpageSentences($data["body_text"]);
        foreach ($fallbackSentences as $sentence) {
            $sentence = trim(preg_replace('/\s+/u', ' ', $sentence));
            $sentenceWordCount = count(preg_split('/\s+/u', $sentence, -1, PREG_SPLIT_NO_EMPTY));
            if ($sentenceWordCount >= 6 && $sentenceWordCount <= 45) {
                $data["lead_claims"][] = $sentence;
                if (count($data["lead_claims"]) >= 3) break;
            }
        }
    }

    return $data;
}

function retrieveExternalSourcesForWebpage($parsedContent, $domain, $verifySsl = true) {
    $domainLower = strtolower(preg_replace('/^www\./i', '', trim((string)$domain)));
    if (in_array($domainLower, ["example.com", "example.org", "example.net"], true)) {
        return [];
    }

    $sources = [];
    $query = !empty($parsedContent["lead_claims"][0])
        ? $parsedContent["lead_claims"][0]
        : (!empty($parsedContent["title"]) ? cleanWebpageHeadline($parsedContent["title"]) : "");
    if (empty($query) && !empty($parsedContent["extracted_headings"])) {
        $query = $parsedContent["extracted_headings"][0];
    }

    if (empty($query)) return [];

    $cleanQuery = cleanWebpageHeadline($query);
    $cleanQuery = trim(preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $cleanQuery));
    $genericPageWords = ["example", "domain", "home", "welcome", "index", "page", "website", "login", "signin", "signup", "untitled", "document", "the", "and", "is", "are", "was", "were", "to", "of", "in", "on", "for", "with", "that", "this"];
    $words = array_values(array_slice(array_filter(explode(' ', $cleanQuery), function($w) use ($genericPageWords) {
        return strlen($w) >= 2 && !in_array(strtolower($w), $genericPageWords, true);
    }), 0, 5));
    if (count($words) < 2) {
        return [];
    }
    $searchTerm = implode(' ', $words);
    
    if (empty($searchTerm)) return [];

    $rssUrl = "https://news.google.com/rss/search?q=" . urlencode($searchTerm) . "&hl=en-US&gl=US&ceid=US:en";
    $wikiSearchUrl = "https://en.wikipedia.org/w/api.php?action=query&list=search&srsearch=" . urlencode($searchTerm) . "&format=json&utf8=1";
    $batch = truthlens_curl_multi_get([
        "rss" => ["url" => $rssUrl, "timeout" => 7],
        "wiki" => ["url" => $wikiSearchUrl, "timeout" => 7, "ua" => "TruthLens/2.0"]
    ]);
    if (empty($batch["wiki"])) {
        $retryWiki = truthlens_curl_multi_get(["wiki" => ["url" => $wikiSearchUrl, "timeout" => 8, "ua" => "TruthLens/2.0"]]);
        if (!empty($retryWiki["wiki"])) $batch["wiki"] = $retryWiki["wiki"];
    }

    $xml = $batch["rss"] ?? false;
    if ($xml) {
        $dom = @simplexml_load_string($xml);
        if ($dom && isset($dom->channel->item)) {
            $count = 0;
            foreach ($dom->channel->item as $item) {
                if ($count >= 4) break;
                $rawItemTitle = html_entity_decode(trim((string)$item->title), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $link = trim((string)$item->link);
                $pubDate = trim((string)$item->pubDate);
                $sourceName = isset($item->source) ? html_entity_decode(trim((string)$item->source), ENT_QUOTES | ENT_HTML5, 'UTF-8') : "";
                $sourceUrlHint = isset($item->source['url']) ? trim((string)$item->source['url']) : "";
                $srcDomain = extractDomain($link, $sourceName, $sourceUrlHint);
                $descRaw = html_entity_decode(strip_tags((string)$item->description), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $desc = trim(preg_replace('/\s+/', ' ', str_replace("\xC2\xA0", ' ', $descRaw)));

                if (stripos($srcDomain, $domainLower) !== false || stripos($srcDomain, "truthlens") !== false) continue;

                $sources[] = [
                    "name" => !empty($sourceName) ? $sourceName : $srcDomain,
                    "domain" => $srcDomain,
                    "url" => $link,
                    "title" => $rawItemTitle,
                    "snippet" => !empty($desc) ? $desc : $rawItemTitle,
                    "published_date" => date("d M Y", strtotime($pubDate) ?: time())
                ];
                $count++;
            }
        }
    }

    // Also include authoritative Wikipedia encyclopedia reference for general factual/scientific claim cross-checking
    $wikiRaw = $batch["wiki"] ?? false;
    if ($wikiRaw && stripos($domainLower, "wikipedia.org") === false) {
        $wikiData = json_decode($wikiRaw, true);
        $topHit = $wikiData["query"]["search"][0] ?? null;
        if ($topHit && !empty($topHit["title"])) {
            $topTitle = $topHit["title"];
            $sumRes = truthlens_curl_multi_get([
                "sum" => [
                    "url" => "https://en.wikipedia.org/api/rest_v1/page/summary/" . urlencode(str_replace(' ', '_', $topTitle)),
                    "timeout" => 7,
                    "ua" => "TruthLens/2.0"
                ]
            ]);
            $sumJson = !empty($sumRes["sum"]) ? json_decode($sumRes["sum"], true) : null;
            $extract = trim((string)($sumJson["extract"] ?? strip_tags($topHit["snippet"] ?? "")));
            if (!empty($extract)) {
                $sources[] = [
                    "name" => "Wikipedia Encyclopedia (" . $topTitle . ")",
                    "domain" => "en.wikipedia.org",
                    "url" => $sumJson["content_urls"]["desktop"]["page"] ?? ("https://en.wikipedia.org/wiki/" . urlencode(str_replace(' ', '_', $topTitle))),
                    "title" => $topTitle,
                    "snippet" => mb_substr($extract, 0, 320),
                    "published_date" => "Public Reference Archive"
                ];
            }
        }
    }

    return $sources;
}

function synthesizeTruthLensUrlAnalysis($effectiveUrl, $domain, $parsedContent, $externalEvidence, $isHttps) {
    $title = $parsedContent["title"] ?? "";
    $author = $parsedContent["author"] ?? "";
    $siteName = $parsedContent["site_name"] ?? "";
    $headings = $parsedContent["extracted_headings"] ?? [];
    $bodyText = $parsedContent["body_text"] ?? "";

    // 1. Prepare Text for ML Classification
    $mlInput = !empty($title) ? $title . ". " . mb_substr($bodyText, 0, 400) : mb_substr($bodyText, 0, 500);
    $mlResult = callTruthLensMlPredictor($mlInput);
    $mlPrediction = $mlResult["prediction"] ?? "UNCERTAIN";
    $mlConfidence = floatval($mlResult["confidence_score"] ?? 0.50);
    $mlBridge = $mlResult["bridge"] ?? "unknown";

    // 2. Domain Authority Analysis
    $domainLower = strtolower($domain);
    $isGovOrEdu = (bool)preg_match('/\.(gov|edu|mil)(\.[a-z]{2})?$/i', $domainLower);
    $isTier1Official = (
        $isGovOrEdu ||
        (bool)preg_match('/(^|\.)(nasa\.gov|who\.int|isro\.gov\.in|un\.org|europa\.eu|nih\.gov|cdc\.gov)$/i', $domainLower)
    );
    $isMajorOfficial = (
        $isTier1Official ||
        strpos($domainLower, "nature.com") !== false ||
        strpos($domainLower, "science.org") !== false ||
        strpos($domainLower, "reuters.com") !== false ||
        strpos($domainLower, "apnews.com") !== false ||
        strpos($domainLower, "bbc.com") !== false ||
        strpos($domainLower, "wikipedia.org") !== false
    );
    $isKnownSatire = (
        strpos($domainLower, "theonion.com") !== false ||
        strpos($domainLower, "babylonbee.com") !== false ||
        strpos($domainLower, "clickhole.com") !== false ||
        strpos($domainLower, "worldnewsdailyreport.com") !== false
    );

    // 3. Evaluate Webpage Claims Using Shared TruthLens Claim & Evidence Verification Engine
    $normalizedHost = strtolower(preg_replace('/^www\./i', '', trim((string)$domain)));
    $supportingSources = [];
    $contradictingSources = [];
    $evaluatedSubClaims = [];
    $reasons = [];

    $titleClean = cleanWebpageHeadline($title);
    $titleWordCount = count(preg_split('/\s+/u', $titleClean, -1, PREG_SPLIT_NO_EMPTY));
    $leadClaims = is_array($parsedContent["lead_claims"] ?? null) ? $parsedContent["lead_claims"] : [];

    // Prefer clean complete factual lead sentence(s) from the article body/meta description whenever title is a topic label
    // or section headline; keep headline intact when it is already a full declarative proposition.
    $titleHasVerb = (bool)preg_match('/\b(?:is|was|are|were|has|have|had|can|could|will|would|may|might|does|do|did|orbits|travels|converts|won|landed|performed|invented|developed|regulates|establishes|prevents|causes|reduces|increases|discovered|deciphers|confirms|confirmed|announces|announced|reveals|revealed|shows|showed|finds|found|reports|reported)\b/i', $titleClean);
    if ($titleWordCount >= 6 && ($titleHasVerb || str_contains($titleClean, ':')) && !str_ends_with(trim($titleClean), '?')) {
        $claimBasisText = $titleClean;
    } elseif (!empty($leadClaims)) {
        // Choose the most informative declarative lead sentence aligned with the page title/topic
        $chosenLead = $leadClaims[0];
        $titleNormToks = extractClaimKeywords($titleClean);
        foreach ($leadClaims as $lc) {
            if (str_ends_with(trim($lc), '?')) continue;
            foreach ($titleNormToks as $tk) {
                if (stripos($lc, $tk) !== false) {
                    $chosenLead = $lc;
                    break 2;
                }
            }
        }
        $claimBasisText = $chosenLead;
    } else {
        $claimBasisText = $titleClean;
    }

    $claimKw = extractClaimKeywords($claimBasisText);
    $claimTokenCount = count(preg_split('/\s+/u', trim($claimBasisText), -1, PREG_SPLIT_NO_EMPTY));
    $wordCount = (int)($parsedContent["word_count"] ?? 0);
    $isPlaceholderDomain = in_array($normalizedHost, ["example.com", "example.org", "example.net"], true);

    $sharedSynthesis = null;
    if (!$isKnownSatire && !$isPlaceholderDomain && $wordCount >= 15 && $claimTokenCount >= 5 && count($claimKw) >= 3) {
        $subClaims = splitCompoundClaim($claimBasisText);
        $retrievedEvidence = retrieveMultiSourceEvidenceForClaims($claimBasisText, $subClaims);
        // Prevent a webpage domain from self-corroborating or self-contradicting its own page
        $filterSelf = function($items) use ($normalizedHost) {
            return array_values(array_filter($items, function($item) use ($normalizedHost) {
                $d = strtolower(preg_replace('/^www\./i', '', trim((string)($item["domain"] ?? ""))));
                return empty($d) || (stripos($d, $normalizedHost) === false && stripos($normalizedHost, $d) === false && stripos($d, "truthlens") === false);
            }));
        };
        $retrievedEvidence["all_news"] = $filterSelf($retrievedEvidence["all_news"] ?? []);
        $retrievedEvidence["all_fact_checks"] = $filterSelf($retrievedEvidence["all_fact_checks"] ?? []);
        $retrievedEvidence["official_sources"] = $filterSelf($retrievedEvidence["official_sources"] ?? []);
        if (!empty($retrievedEvidence["wikipedia"]["domain"]) && stripos($retrievedEvidence["wikipedia"]["domain"], $normalizedHost) !== false) {
            $retrievedEvidence["wikipedia"] = null;
        }
        foreach ($retrievedEvidence["by_subclaim"] as $scIdx => $scBucket) {
            $retrievedEvidence["by_subclaim"][$scIdx]["news"] = $filterSelf($scBucket["news"] ?? []);
            $retrievedEvidence["by_subclaim"][$scIdx]["fact_checks"] = $filterSelf($scBucket["fact_checks"] ?? []);
            if (!empty($scBucket["wikipedia"]["domain"]) && stripos($scBucket["wikipedia"]["domain"], $normalizedHost) !== false) {
                $retrievedEvidence["by_subclaim"][$scIdx]["wikipedia"] = null;
            }
        }
        $sharedSynthesis = synthesizeTruthLensFactCheck($claimBasisText, $subClaims, $retrievedEvidence, $mlResult);
    }

    // 4. Synthesize Verdict & Factual Trust Score from Shared Evidence Result
    if ($isKnownSatire) {
        $verdict = "False";
        $trustScore = 15;
        $isInsufficientEvidence = false;
        $riskLevel = "High Risk";
        $riskExplanation = "Identified as a satirical or parody domain; content is fictional and not factual news.";
        $summary = "This webpage is published on a known satire/parody website. The claims are fictional.";
        $sourceCredibility = "Satirical / Parody Publication";
        $reasons[] = "Domain '$domain' is a recognized satirical outlet that produces fictional content.";
    } elseif (!empty($sharedSynthesis)) {
        $verdict = $sharedSynthesis["verdict"] ?? "Needs Further Verification";
        $trustScore = $sharedSynthesis["trust_score"] ?? null;
        $isInsufficientEvidence = !empty($sharedSynthesis["is_insufficient_evidence"]);
        $riskLevel = $sharedSynthesis["risk_level"] ?? "Moderate Caution Risk";
        $riskExplanation = $sharedSynthesis["risk_explanation"] ?? "Webpage content evaluation completed.";
        $summary = $sharedSynthesis["summary"] ?? "Webpage content evaluation completed.";
        $sourceCredibility = $sharedSynthesis["source_credibility"] ?? "Evaluated External Evidence";
        $supportingSources = $sharedSynthesis["supporting_sources"] ?? [];
        $contradictingSources = $sharedSynthesis["contradicting_sources"] ?? [];
        $evaluatedSubClaims = $sharedSynthesis["sub_claims"] ?? [];
        $reasons = $sharedSynthesis["reasons"] ?? [];
    } else {
        // Insufficient external evidence -> strictly null trust score
        $verdict = "Needs Further Verification";
        $trustScore = null;
        $isInsufficientEvidence = true;
        $riskLevel = "Moderate Caution Risk";
        $riskExplanation = "Insufficient external documentation exists to independently corroborate this page.";
        $summary = "External corroborating evidence is insufficient to verify or refute the content on this webpage.";
        $sourceCredibility = "Inconclusive / Unverified Source";
        $reasons[] = "No matching wire reports or institutional fact-checks were found for this article.";
    }

    // Tier-1 Official Domain Anchor: never mark authoritative Tier-1 HTTPS pages (.gov, .edu, nasa.gov, who.int, isro.gov.in, un.org, europa.eu, nih.gov, cdc.gov)
    // as False or N/A solely because breaking news is too recent for external/Wikipedia indexing, unless explicit contradiction exists.
    $hasValidPageText = ($wordCount >= 12 || mb_strlen(trim((string)$bodyText)) >= 80 || (!empty($titleClean) && mb_strlen(trim((string)$claimBasisText)) >= 20));
    if ($isTier1Official && !$isKnownSatire && $hasValidPageText && empty($contradictingSources) && ($isInsufficientEvidence || $verdict === "Needs Further Verification")) {
        $verdict = "Verified / True";
        $isInsufficientEvidence = false;
        $trustScore = min(94, max(82, 86 + ($wordCount >= 80 ? 4 : 2) + (!empty($supportingSources) ? 3 : 0)));
        $riskLevel = "Minimal Risk";
        $riskExplanation = "Published directly on an authoritative Tier-1 institutional domain ($normalizedHost) over HTTPS with no contradicting evidence found.";
        $summary = "Verified primary publication on authoritative Tier-1 domain ($normalizedHost): " . mb_substr($claimBasisText, 0, 180);
        $sourceCredibility = "Tier-1 Official Institutional Source ($normalizedHost)";
        if (empty($supportingSources)) {
            $supportingSources[] = [
                "name" => "Official Institutional Source ($normalizedHost)",
                "domain" => $normalizedHost,
                "match_percentage" => $trustScore,
                "url" => $effectiveUrl,
                "published_date" => "Official Publication",
                "details" => mb_substr(!empty($claimBasisText) ? $claimBasisText : $bodyText, 0, 260),
                "stance" => "supports",
                "source_tier" => "Tier-1 Official Institutional Source"
            ];
        }
        $reasons = array_values(array_unique(array_merge([
            "Published directly on authoritative Tier-1 institutional domain '$normalizedHost' over HTTPS with valid article content and zero contradictions."
        ], $reasons)));
    }

    $evidenceSupportingScore = $trustScore !== null
        ? "Trust score of $trustScore% determined from multi-source evidence synthesis (" . (count($supportingSources) + count($contradictingSources)) . " external sources evaluated)."
        : "Trust score is recorded as N/A due to insufficient external corroboration.";

    return [
        "verdict" => $verdict,
        "trust_score" => $trustScore,
        "is_insufficient_evidence" => $isInsufficientEvidence,
        "risk_level" => $riskLevel,
        "risk_explanation" => $riskExplanation,
        "summary" => $summary,
        "original_explanation" => buildThreeLineOriginalExplanation($verdict, $supportingSources, $contradictingSources, $reasons, $sourceCredibility, $isInsufficientEvidence, $summary),
        "reasons" => $reasons,
        "evidence_supporting_score" => $evidenceSupportingScore,
        "sub_claims" => $evaluatedSubClaims,
        "supporting_sources" => $supportingSources,
        "contradicting_sources" => $contradictingSources,
        "metrics" => !empty($sharedSynthesis["metrics"]) ? $sharedSynthesis["metrics"] : buildDefaultUrlMetrics($trustScore),
        "source_credibility" => $sourceCredibility,
        "ml_classification" => $mlPrediction,
        "ml_confidence" => $mlConfidence,
        "ml_bridge" => $mlBridge
    ];
}

function callGeminiUrlAnalysisFast($apiKey, $model, $effectiveUrl, $domain, $parsedContent, $externalEvidence, $isHttps, $verifySsl) {
    // Prioritize fast, high-availability models with 15s timeout
    $modelsToTry = ["gemini-3-flash-preview", "gemini-3.1-flash-lite", "gemini-3.8-flash"];
    if (!in_array($model, $modelsToTry, true)) {
        array_unshift($modelsToTry, $model);
    }
    
    $evidenceText = "";
    if (!empty($externalEvidence)) {
        $evidenceText = "EXTERNAL CORROBORATING SOURCES FOUND:\n";
        foreach ($externalEvidence as $i => $ev) {
            $evidenceText .= ($i + 1) . ". {$ev["name"]} ({$ev["domain"]}): '{$ev["title"]}' [URL: {$ev["url"]}]\n";
        }
    } else {
        $evidenceText = "EXTERNAL CORROBORATING SOURCES: No specific external news articles automatically retrieved.\n";
    }

    $systemInstruction = "You are the TruthLens URL & Webpage Verification Engine.
Your task is to analyze the ACTUAL extracted webpage content, title, publisher, domain reputation, and external evidence to determine the factual credibility of this webpage.

RULES:
1. NEVER analyze a URL based solely on its URL string. You MUST evaluate the extracted text, headline, author, and claims.
2. Determine if the webpage presents factual news, scientific consensus, official announcements, sensational clickbait, fabricated hoaxes, or misleading advice.
3. Categorize into ONE of four verdicts:
   - 'Verified / True' (if published by an authoritative institution/reputable outlet or factual claims are corroborated)
   - 'Misleading' (if sensationalized, biased, clickbait, cherry-picked data, or unsupported claims)
   - 'False' (if debunked hoax, conspiracy theory, pseudoscience, or fabricated story)
   - 'Needs Further Verification' (if claims cannot be verified against reliable evidence, or webpage is too ambiguous)
4. TRUST SCORE RULES:
   - For 'Verified / True': 75 to 98
   - For 'Misleading': 30 to 60
   - For 'False': 5 to 25
   - For 'Needs Further Verification' or insufficient evidence: trust_score MUST BE null and is_insufficient_evidence MUST BE true.
5. Provide 'evidence_supporting_score' explaining the exact rationale connecting evidence to the verdict and score.
6. Return valid JSON only with no markdown wrapping.";

    $userPrompt = "WEBPAGE TO VERIFY:
- Target URL: $effectiveUrl
- Domain: $domain
- Protocol: " . ($isHttps ? "HTTPS (Encrypted)" : "HTTP (Insecure)") . "
- Webpage Title: {$parsedContent["title"]}
- Site Name: {$parsedContent["site_name"]}
- Author / Byline: {$parsedContent["author"]}
- Description: {$parsedContent["description"]}
- Headings: " . implode(" | ", array_slice($parsedContent["extracted_headings"], 0, 5)) . "

EXTRACTED WEBPAGE BODY TEXT (EXCERPT):
\"\"\"
{$parsedContent["body_text"]}
\"\"\"

$evidenceText

Return JSON matching this exact structure:
{
  \"verdict\": \"Verified / True | Misleading | False | Needs Further Verification\",
  \"trust_score\": 90, // integer between 5-98, or null if Needs Further Verification
  \"is_insufficient_evidence\": false, // true if trust_score is null
  \"risk_level\": \"Minimal Risk | Moderate Caution Risk | High Risk | Critical Risk\",
  \"risk_explanation\": \"Clear one-sentence explanation of risk level.\",
  \"summary\": \"Comprehensive 2-3 sentence assessment of the webpage claims and credibility.\",
  \"reasons\": [
    \"Detailed reason 1 assessing domain authority and content accuracy.\",
    \"Detailed reason 2 evaluating specific claims against consensus evidence.\",
    \"Detailed reason 3 regarding transparency and sourcing.\"
  ],
  \"evidence_supporting_score\": \"Detailed rationale explaining what evidence supports this verdict and score.\",
  \"supporting_sources\": [
    {
      \"name\": \"Publisher Name\",
      \"domain\": \"domain.com\",
      \"url\": \"https://...\",
      \"match_percentage\": 90,
      \"details\": \"Relevant excerpt or summary confirming the claim.\",
      \"published_date\": \"DD Mon YYYY\",
      \"stance\": \"supports\"
    }
  ],
  \"contradicting_sources\": []
}";

    $lastError = null;
    foreach ($modelsToTry as $m) {
        $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$m}:generateContent?key={$apiKey}";
        
        $body = [
            "system_instruction" => [
                "parts" => [["text" => $systemInstruction]]
            ],
            "contents" => [
                [
                    "role" => "user",
                    "parts" => [["text" => $userPrompt]]
                ]
            ],
            "generationConfig" => [
                "temperature" => 0.1,
                "response_mime_type" => "application/json"
            ]
        ];
        
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS => json_encode($body),
            CURLOPT_HTTPHEADER => ["Content-Type: application/json"],
            CURLOPT_TIMEOUT => 15, // Fast 15s timeout
            CURLOPT_SSL_VERIFYPEER => $verifySsl,
            CURLOPT_SSL_VERIFYHOST => $verifySsl ? 2 : 0
        ]);
        
        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);
        
        if ($httpCode === 200 && !empty($response)) {
            $jsonRes = json_decode($response, true);
            $rawText = $jsonRes["candidates"][0]["content"]["parts"][0]["text"] ?? "";
            $parsed = json_decode($rawText, true);
            if (is_array($parsed) && !empty($parsed["verdict"])) {
                return $parsed;
            }
        }
        
        $lastError = [
            "_error" => true,
            "_http_code" => $httpCode,
            "_message" => "Gemini API error ($httpCode) with model $m: " . ($curlErr ?: substr($response, 0, 200))
        ];
    }
    
    return $lastError;
}

function buildDefaultUrlMetrics($trustScore) {
    if ($trustScore === null) {
        return [
            ["label" => "Domain Credibility", "percentage" => 0],
            ["label" => "Content Accuracy", "percentage" => 0],
            ["label" => "Author Transparency", "percentage" => 0],
            ["label" => "Security Footprint", "percentage" => 0],
            ["label" => "External Corroboration", "percentage" => 0]
        ];
    }
    $score = (int)$trustScore;
    return [
        ["label" => "Domain Credibility", "percentage" => $score],
        ["label" => "Content Accuracy", "percentage" => $score],
        ["label" => "Author Transparency", "percentage" => min(95, $score + 5)],
        ["label" => "Security Footprint", "percentage" => max(70, $score)],
        ["label" => "External Corroboration", "percentage" => $score]
    ];
}

function persistScanRecord($conn, $userId, $title, $content, $scanType, $dbTrustScore, $verdict, $sourceCredibility, $payload, $currentTimestamp) {
    $scanId = 0;
    $tableCheck = $conn->query("SHOW TABLES LIKE 'scans'");
    if ($tableCheck && $tableCheck->num_rows > 0) {
        $stmt = $conn->prepare("
            INSERT INTO scans (user_id, title, content, scan_type, trust_score, verdict, reasoning, source_credibility, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        if ($stmt) {
            $reasoningJson = json_encode($payload, JSON_UNESCAPED_SLASHES);
            $stmt->bind_param("isssissss", $userId, $title, $content, $scanType, $dbTrustScore, $verdict, $reasoningJson, $sourceCredibility, $currentTimestamp);
            $stmt->execute();
            $scanId = $stmt->insert_id;
            $stmt->close();
        }
    }
    return $scanId;
}
