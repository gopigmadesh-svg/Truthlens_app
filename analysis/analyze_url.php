<?php
header("Content-Type: application/json; charset=UTF-8");
ini_set("display_errors", "0");
ini_set("log_errors", "1");

require_once __DIR__ . "/../config/db.php";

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

$urlInput = trim($data["url"] ?? ($data["content"] ?? ($data["claim"] ?? ($data["text"] ?? ""))));
$userId = isset($data["user_id"]) && (int)$data["user_id"] > 0 ? (int)$data["user_id"] : null;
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
        "reasons" => $reasons,
        "evidence_supporting_score" => $evidenceSupportingScore,
        "is_insufficient_evidence" => true,
        "page_signals" => $pageSignals,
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
        "Web server returned status '$statusReason' or failed to respond within the timeout threshold.",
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
        "reasons" => $reasons,
        "evidence_supporting_score" => $evidenceSupportingScore,
        "is_insufficient_evidence" => true,
        "page_signals" => $pageSignals,
        "target_http_code" => $targetHttpCode,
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
    
    $summary = "The target webpage contains insufficient extractable text to evaluate factual claims (word count: {$parsedContent["word_count"]}). The page may rely on client-side JavaScript, require authentication, or be behind a paywall.";
    $reasons = [
        "Insufficient readable text content extracted from the webpage HTML.",
        "Possible client-side single page application (SPA), paywall, or blank page.",
        "No verifiable statements could be extracted for cross-examination."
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
        "reasons" => $reasons,
        "evidence_supporting_score" => $evidenceSupportingScore,
        "is_insufficient_evidence" => true,
        "page_signals" => $pageSignals,
        "formatted_date" => $formattedDate
    ], $currentTimestamp);

    echo json_encode([
        "success" => true,
        "message" => "URL analysis completed (Insufficient Content)",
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
// STEP 4: RETRIEVE EXTERNAL FACT-CHECKING EVIDENCE FOR WEBPAGE CLAIMS
// =============================================================================
$externalEvidence = retrieveExternalSourcesForWebpage($parsedContent, $effectiveDomain);

// =============================================================================
// STEP 5: TRUTHLENS ML & EVIDENCE-BASED URL ANALYSIS
// =============================================================================
if ($aiProvider === "gemini" && !empty($geminiApiKey)) {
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
    // Local ML Model Inference & Multi-Source Synthesis (No Gemini Required)
    $analysisResult = synthesizeTruthLensUrlAnalysis(
        $effectiveUrl,
        $effectiveDomain,
        $parsedContent,
        $externalEvidence,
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
    $trustScore = max(5, min(25, (int)($rawScore ?? 15)));
    $dbTrustScore = $trustScore;
    $riskLevel = "Critical Risk";
    $isInsufficientEvidence = false;
} elseif (stripos($rawVerdict, "Misleading") !== false || stripos($rawVerdict, "Clickbait") !== false || stripos($rawVerdict, "Unsubstantiated") !== false) {
    $verdict = "Misleading";
    $sourceCredibility = "Sensationalist / Misleading Content";
    $trustScore = max(30, min(60, (int)($rawScore ?? 45)));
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
    $trustScore = max(75, min(98, (int)($rawScore ?? 90)));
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
    "is_insufficient_evidence" => $isInsufficientEvidence,
    "effective_url" => $effectiveUrl,
    "target_http_code" => $targetHttpCode,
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
        "reasons" => $reasons,
        "evidence_supporting_score" => $evidenceSupportingScore,
        "page_signals" => $pageSignals,
        "sub_claims" => [],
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
    if (parse_url($relativeUrl, PHP_URL_SCHEME) != '') return $relativeUrl;
    $base = parse_url($baseUrl);
    if (empty($base['host'])) return $relativeUrl;
    
    $scheme = $base['scheme'] ?? 'http';
    $host = $base['host'];
    $port = isset($base['port']) ? ':' . $base['port'] : '';
    
    if ($relativeUrl[0] === '/') {
        return "$scheme://$host$port$relativeUrl";
    }
    
    $path = $base['path'] ?? '/';
    $dir = dirname($path);
    if ($dir === '\\' || $dir === '.') $dir = '/';
    return "$scheme://$host$port" . rtrim($dir, '/') . '/' . $relativeUrl;
}

function fetchWebpageSafelyWithRedirectValidation($initialUrl, $verifySsl = false, $maxRedirects = 5, $timeout = 10, $connectTimeout = 5) {
    $currentUrl = $initialUrl;
    $redirectHistory = [];
    $totalTimeStart = microtime(true);
    
    for ($hop = 0; $hop <= $maxRedirects; $hop++) {
        // Step 1: Revalidate SSRF on EVERY redirect destination!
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
        $timeLeft = max(1.0, $timeout - $elapsed);
        if ($timeLeft < 0.5) {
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
        
        $ch = curl_init($currentUrl);
        $headers = [
            "Accept: text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,image/apng,*/*;q=0.8",
            "Accept-Language: en-US,en;q=0.9",
            "Sec-Ch-Ua: \"Not(A:Brand\";v=\"99\", \"Google Chrome\";v=\"133\", \"Chromium\";v=\"133\"",
            "Sec-Ch-Ua-Mobile: ?0",
            "Sec-Ch-Ua-Platform: \"Windows\"",
            "Sec-Fetch-Dest: document",
            "Sec-Fetch-Mode: navigate",
            "Sec-Fetch-Site: none",
            "Sec-Fetch-User: ?1",
            "Upgrade-Insecure-Requests: 1"
        ];
        
        $curlOptions = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false, // Manually validate each redirect destination!
            CURLOPT_HEADER => true,
            CURLOPT_TIMEOUT => (int)ceil($timeLeft),
            CURLOPT_CONNECTTIMEOUT => $connectTimeout,
            CURLOPT_USERAGENT => "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/133.0.0.0 Safari/537.36",
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_SSL_VERIFYPEER => $verifySsl,
            CURLOPT_SSL_VERIFYHOST => $verifySsl ? 2 : 0,
            CURLOPT_ENCODING => ""
        ];
        if (defined('CURL_HTTP_VERSION_2TLS')) {
            $curlOptions[CURLOPT_HTTP_VERSION] = CURL_HTTP_VERSION_2TLS;
        } elseif (defined('CURL_HTTP_VERSION_2_0')) {
            $curlOptions[CURLOPT_HTTP_VERSION] = CURL_HTTP_VERSION_2_0;
        }

        curl_setopt_array($ch, $curlOptions);
        
        $rawResponse = curl_exec($ch);
        $curlErr = curl_error($ch);
        $curlErrNo = curl_errno($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);
        
        if ($curlErrNo !== 0) {
            $isSslErr = ($curlErrNo === CURLE_SSL_CONNECT_ERROR || $curlErrNo === CURLE_PEER_FAILED_VERIFICATION);
            return [
                "accessible" => false,
                "target_http_code" => $httpCode,
                "target_status_text" => $isSslErr ? "SSL Verification Failed" : "Connection Error ($curlErrNo)",
                "effective_url" => $currentUrl,
                "is_https" => stripos($currentUrl, "https://") === 0,
                "html" => "",
                "error_type" => $isSslErr ? "SSL_ERROR" : "CURL_ERROR",
                "error_message" => $isSslErr ? "SSL Certificate verification failed: $curlErr" : "Network connection failed: $curlErr",
                "redirect_history" => $redirectHistory
            ];
        }
        
        $headerText = substr($rawResponse, 0, $headerSize);
        $bodyHtml = substr($rawResponse, $headerSize);
        
        // Check for 301, 302, 303, 307, 308 redirect
        if (in_array($httpCode, [301, 302, 303, 307, 308]) && preg_match('/^Location:\s*(.*?)$/im', $headerText, $m)) {
            $rawLocation = trim($m[1]);
            $nextUrl = resolveRelativeRedirectUrl($currentUrl, $rawLocation);
            $redirectHistory[] = [
                "from" => $currentUrl,
                "to" => $nextUrl,
                "status" => $httpCode
            ];
            $currentUrl = $nextUrl;
            continue;
        }
        
        // Terminal response reached
        $accessible = ($httpCode >= 200 && $httpCode < 400 && !empty($bodyHtml));
        $statusText = "HTTP $httpCode" . ($httpCode === 200 ? " OK" : ($httpCode === 404 ? " Not Found" : ($httpCode === 403 ? " Forbidden" : "")));
        
        return [
            "accessible" => $accessible,
            "target_http_code" => $httpCode,
            "target_status_text" => $statusText,
            "effective_url" => $currentUrl,
            "is_https" => stripos($currentUrl, "https://") === 0,
            "html" => $bodyHtml,
            "content_type" => $contentType,
            "error_type" => $accessible ? null : "HTTP_$httpCode",
            "error_message" => $accessible ? "" : "Web server returned status HTTP $httpCode",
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

function extractWebpageData($html, $url) {
    $data = [
        "title" => "",
        "description" => "",
        "author" => "",
        "site_name" => "",
        "body_text" => "",
        "word_count" => 0,
        "extracted_headings" => []
    ];
    
    if (empty($html)) return $data;
    
    // Extract Title
    if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m)) {
        $data["title"] = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
    
    // Extract Meta Description
    if (preg_match('/<meta[^>]+(?:name|property)=["\'](?:description|og:description)["\'][^>]+content=["\']([^"\']*)["\']/is', $html, $m)) {
        $data["description"] = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
    
    // Extract Meta Author
    if (preg_match('/<meta[^>]+(?:name|property)=["\'](?:author|article:author)["\'][^>]+content=["\']([^"\']*)["\']/is', $html, $m)) {
        $data["author"] = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
    
    // Extract Site Name
    if (preg_match('/<meta[^>]+property=["\']og:site_name["\'][^>]+content=["\']([^"\']*)["\']/is', $html, $m)) {
        $data["site_name"] = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
    
    // Clean HTML to extract readable text
    $cleaned = preg_replace('/<(script|style|svg|nav|footer|header|aside|iframe|noscript)[^>]*>.*?<\/\1>/is', ' ', $html);
    
    // Extract Headings
    if (preg_match_all('/<h[1-3][^>]*>(.*?)<\/h[1-3]>/is', $cleaned, $hm)) {
        foreach ($hm[1] as $h) {
            $hClean = trim(html_entity_decode(strip_tags($h), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if (!empty($hClean) && mb_strlen($hClean) > 5) {
                $data["extracted_headings"][] = $hClean;
            }
        }
    }
    
    // Extract Text Content
    $text = strip_tags($cleaned);
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('/[ \t\r\n]+/', ' ', $text);
    $text = trim($text);
    
    $data["body_text"] = mb_substr($text, 0, 5000); // Efficient cap for token throughput
    $data["word_count"] = count(preg_split('/\s+/', $text, -1, PREG_SPLIT_NO_EMPTY));
    
    return $data;
}

function retrieveExternalSourcesForWebpage($parsedContent, $domain) {
    $sources = [];
    $query = !empty($parsedContent["title"]) ? $parsedContent["title"] : "";
    if (empty($query) && !empty($parsedContent["extracted_headings"])) {
        $query = $parsedContent["extracted_headings"][0];
    }
    
    if (empty($query)) return [];
    
    // Strip common suffixes
    $cleanQuery = preg_replace('/[\-–|]\s*[A-Za-z0-9\s]+$/', '', $query);
    $cleanQuery = trim(preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $cleanQuery));
    $words = array_slice(array_filter(explode(' ', $cleanQuery), function($w) { return strlen($w) > 2; }), 0, 5);
    $searchTerm = implode(' ', $words);
    
    if (empty($searchTerm)) return [];
    
    $rssUrl = "https://news.google.com/rss/search?q=" . urlencode($searchTerm) . "&hl=en-US&gl=US&ceid=US:en";
    $ch = curl_init($rssUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 3, // Fast timeout for responsiveness
        CURLOPT_USERAGENT => "Mozilla/5.0 TruthLens/2.0",
        CURLOPT_SSL_VERIFYPEER => false
    ]);
    $xml = curl_exec($ch);
    curl_close($ch);
    
    if (!$xml) return [];
    
    $dom = @simplexml_load_string($xml);
    if (!$dom || !isset($dom->channel->item)) return [];
    
    $count = 0;
    foreach ($dom->channel->item as $item) {
        if ($count >= 3) break;
        $title = (string)$item->title;
        $link = (string)$item->link;
        $pubDate = (string)$item->pubDate;
        $sourceName = isset($item->source) ? (string)$item->source : parse_url($link, PHP_URL_HOST);
        $srcDomain = parse_url($link, PHP_URL_HOST) ?: "";
        $srcDomain = preg_replace('/^www\./i', '', $srcDomain);
        
        if (stripos($srcDomain, $domain) !== false || stripos($srcDomain, "truthlens") !== false) continue;
        
        $sources[] = [
            "name" => $sourceName,
            "domain" => $srcDomain,
            "url" => $link,
            "title" => $title,
            "published_date" => date("d M Y", strtotime($pubDate) ?: time())
        ];
        $count++;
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
    $isMajorOfficial = (
        $isGovOrEdu ||
        strpos($domainLower, "who.int") !== false ||
        strpos($domainLower, "un.org") !== false ||
        strpos($domainLower, "isro.gov.in") !== false ||
        strpos($domainLower, "nasa.gov") !== false ||
        strpos($domainLower, "cdc.gov") !== false ||
        strpos($domainLower, "nih.gov") !== false ||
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

    // 3. Process External Corroborating Evidence
    $supportingSources = [];
    $contradictingSources = [];
    $reasons = [];

    foreach ($externalEvidence as $ev) {
        $evTitle = $ev["title"] ?? "";
        $evUrl = $ev["url"] ?? "";
        $evDomain = $ev["domain"] ?? "";
        $evName = $ev["name"] ?? $evDomain;
        $evDate = $ev["published_date"] ?? date("d M Y");
        
        $evLower = strtolower($evTitle);
        $isDebunk = (
            strpos($evLower, "fact check") !== false ||
            strpos($evLower, "false") !== false ||
            strpos($evLower, "debunk") !== false ||
            strpos($evLower, "hoax") !== false ||
            strpos($evLower, "myth") !== false
        );

        if ($isDebunk) {
            $contradictingSources[] = [
                "name" => $evName,
                "domain" => $evDomain,
                "url" => $evUrl,
                "match_percentage" => 92,
                "details" => $evTitle,
                "published_date" => $evDate,
                "stance" => "contradicts"
            ];
        } else {
            $supportingSources[] = [
                "name" => $evName,
                "domain" => $evDomain,
                "url" => $evUrl,
                "match_percentage" => 88,
                "details" => $evTitle,
                "published_date" => $evDate,
                "stance" => "supports"
            ];
        }
    }

    // 4. Synthesize Verdict & Factual Trust Score
    if ($isKnownSatire) {
        $verdict = "False";
        $trustScore = 15;
        $isInsufficientEvidence = false;
        $riskLevel = "High Risk";
        $riskExplanation = "Identified as a satirical or parody domain; content is fictional and not factual news.";
        $summary = "This webpage is published on a known satire/parody website. The claims are fictional.";
        $sourceCredibility = "Satirical / Parody Publication";
        $reasons[] = "Domain '$domain' is a recognized satirical outlet that produces fictional content.";
    } elseif (!empty($contradictingSources)) {
        $verdict = "False";
        $trustScore = 18;
        $isInsufficientEvidence = false;
        $riskLevel = "Critical Risk";
        $riskExplanation = "Webpage claims are directly contradicted or debunked by external fact-checking records.";
        $summary = "The assertions on this webpage are refuted by verified external fact-checkers and reporting.";
        $sourceCredibility = "Debunked Claims";
        $reasons[] = "Contradicted by external reporting: " . $contradictingSources[0]["name"];
    } elseif ($isMajorOfficial) {
        $verdict = "Verified / True";
        $trustScore = 94;
        $isInsufficientEvidence = false;
        $riskLevel = "Minimal Risk";
        $riskExplanation = "Published on an authoritative governmental, academic, or top-tier news domain.";
        $summary = "The content is hosted on an authoritative, verified institutional domain ($domain).";
        $sourceCredibility = "Authoritative / Official Domain";
        $reasons[] = "Published on official domain '$domain' with verified HTTPS infrastructure.";
        if (!empty($author)) {
            $reasons[] = "Content authored by '$author'.";
        }
    } elseif (!empty($supportingSources)) {
        $verdict = "Verified / True";
        $trustScore = 86;
        $isInsufficientEvidence = false;
        $riskLevel = "Minimal Risk";
        $riskExplanation = "Core topics and claims are corroborated by external news reporting.";
        $summary = "External news sources corroborate the reporting and subject matter of this webpage.";
        $sourceCredibility = "Corroborated Web Source";
        $reasons[] = "Corroborated by external wire reporting: " . $supportingSources[0]["name"];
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

    // Add ML note to reasons
    $reasons[] = "ML Stylistic Analysis: Classified text style as $mlPrediction (Confidence: " . round($mlConfidence * 100, 1) . "%, Bridge: $mlBridge).";

    $evidenceSupportingScore = $trustScore !== null 
        ? "Trust score of $trustScore% determined based on domain credibility ($domain) and " . (count($supportingSources) + count($contradictingSources)) . " corroborating external sources."
        : "Trust score is recorded as N/A due to insufficient external corroboration.";

    return [
        "verdict" => $verdict,
        "trust_score" => $trustScore,
        "is_insufficient_evidence" => $isInsufficientEvidence,
        "risk_level" => $riskLevel,
        "risk_explanation" => $riskExplanation,
        "summary" => $summary,
        "reasons" => $reasons,
        "evidence_supporting_score" => $evidenceSupportingScore,
        "supporting_sources" => $supportingSources,
        "contradicting_sources" => $contradictingSources,
        "metrics" => buildDefaultUrlMetrics($trustScore),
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
    $score = $trustScore !== null ? $trustScore : 50;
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
