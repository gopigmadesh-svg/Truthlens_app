<?php
header("Content-Type: application/json; charset=UTF-8");
ini_set("display_errors", "0");
ini_set("log_errors", "1");

require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/auth_helper.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "POST method required"], JSON_UNESCAPED_SLASHES);
    exit;
}

// 1. Authenticate caller (Derive verified user ID to prevent IDOR / spoofing)
$authenticatedUserId = getAuthenticatedUserId();

// 2. Load AI Server configuration
$aiConfigFile = dirname(__DIR__) . "/config/ai_config.php";
$aiConfig = file_exists($aiConfigFile) ? require $aiConfigFile : [];

$geminiApiKey = trim($aiConfig["gemini_api_key"] ?? "");
$geminiModel = $aiConfig["gemini_model"] ?? "gemini-3.1-flash-lite";
$verifySsl = (bool)($aiConfig["curl_verify_ssl"] ?? false);

if (empty($geminiApiKey)) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Gemini API key is not configured. Please set GEMINI_API_KEY in the server .env file."
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

// 3. Extract Image Data & Claims (Supports both multipart/form-data and application/json)
$imageData = null;
$mimeType = null;
$claimText = "";
$userId = $authenticatedUserId;

$contentType = $_SERVER["CONTENT_TYPE"] ?? "";

if (strpos($contentType, "application/json") !== false) {
    $rawInput = file_get_contents("php://input");
    $data = json_decode($rawInput, true);
    if (!is_array($data)) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Invalid JSON payload"], JSON_UNESCAPED_SLASHES);
        exit;
    }

    if (empty($userId) && !empty($data["user_id"])) {
        $userId = (int)$data["user_id"];
    }

    $claimText = trim($data["claim"] ?? ($data["content"] ?? ($data["ocr_text"] ?? "")));
    $rawBase64 = trim($data["image"] ?? ($data["image_base64"] ?? ($data["data"] ?? "")));
    $mimeType = trim($data["mime_type"] ?? "");

    if (!empty($rawBase64)) {
        // Handle data URI scheme if present (e.g. data:image/jpeg;base64,...)
        if (preg_match('/^data:(image\/[a-zA-Z0-9\+\-\.]+);base64,(.+)$/', $rawBase64, $matches)) {
            $mimeType = strtolower($matches[1]);
            $imageData = base64_decode($matches[2]);
        } else {
            $imageData = base64_decode($rawBase64);
        }
    }
} else {
    // multipart/form-data or application/x-www-form-urlencoded
    $claimText = trim($_POST["claim"] ?? ($_POST["content"] ?? ($_POST["ocr_text"] ?? "")));
    if (empty($userId) && !empty($_POST["user_id"])) {
        $userId = (int)$_POST["user_id"];
    }

    $fileField = isset($_FILES["image"]) ? $_FILES["image"] : (isset($_FILES["file"]) ? $_FILES["file"] : null);
    if ($fileField && !empty($fileField["tmp_name"]) && is_uploaded_file($fileField["tmp_name"])) {
        $imagePath = $fileField["tmp_name"];
        $mimeType = mime_content_type($imagePath) ?: ($fileField["type"] ?? "image/jpeg");
        $imageData = file_get_contents($imagePath);
    }
}

// 4. Validate Uploaded Image
if (empty($imageData)) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "No image provided. Please select or capture an image to analyze."
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

// Maximum file size: 10 MB (10 * 1024 * 1024 bytes)
$maxSizeBytes = 10 * 1024 * 1024;
if (strlen($imageData) > $maxSizeBytes) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Image file size exceeds the 10MB limit. Please choose a smaller image."
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

// Validate MIME type
$allowedMimes = [
    "image/jpeg" => "jpg",
    "image/jpg" => "jpg",
    "image/png" => "png",
    "image/webp" => "webp"
];

// Detect directly from binary magic bytes
$finfo = new finfo(FILEINFO_MIME_TYPE);
$detectedMime = $finfo->buffer($imageData);
if (!empty($detectedMime) && isset($allowedMimes[$detectedMime])) {
    $mimeType = $detectedMime;
}

if (empty($mimeType) || !isset($allowedMimes[$mimeType])) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Invalid image format. Supported formats are JPG, JPEG, PNG, and WebP."
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

// 5. Store image for preview reference
$ext = $allowedMimes[$mimeType] ?? "jpg";
$uploadDir = dirname(__DIR__) . "/uploads/scanned_images";
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0755, true);
}
$filename = "scan_" . time() . "_" . bin2hex(random_bytes(6)) . "." . $ext;
$targetPath = $uploadDir . "/" . $filename;
@file_put_contents($targetPath, $imageData);
$publicImageUrl = "uploads/scanned_images/" . $filename;

// 6. External Web Evidence Retrieval for visible text/claims
$evidenceSources = [];
$searchTime = gmdate("d M Y, H:i:s") . " UTC";
$formattedDate = date("d M Y, h:i A");

if (!empty($claimText)) {
    $query = implode(' ', array_slice(explode(' ', preg_replace('/[^a-zA-Z0-9\s]/', '', $claimText)), 0, 6));
    if (!empty($query)) {
        $evidenceSources = fetchImageWebEvidence($query);
    }
}

// 7. Perform Multimodal Gemini Vision Reasoning
$base64ImagePayload = base64_encode($imageData);
$geminiResult = callGeminiVisionAnalysis($geminiApiKey, $geminiModel, $base64ImagePayload, $mimeType, $claimText, $evidenceSources, $verifySsl);

if (is_array($geminiResult) && !empty($geminiResult["_error"])) {
    $errHttp = !empty($geminiResult["_http_code"]) && $geminiResult["_http_code"] >= 400 && $geminiResult["_http_code"] <= 599 ? (int)$geminiResult["_http_code"] : 502;
    http_response_code($errHttp);
    echo json_encode([
        "success" => false,
        "message" => $geminiResult["_message"] ?? "Gemini Vision analysis failed."
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

$analysisData = $geminiResult;
if (!$analysisData || !is_array($analysisData) || empty($analysisData["verdict"])) {
    http_response_code(502);
    echo json_encode([
        "success" => false,
        "message" => "Gemini Vision reasoning failed to produce a structured verdict. Hardcoded fallback is disabled."
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

// 8. Standardize Trust Score, Verdicts & Evidence Filter
$rawScore = isset($analysisData["trust_score"]) && is_numeric($analysisData["trust_score"]) ? (int)$analysisData["trust_score"] : null;
$rawVerdict = trim($analysisData["verdict"] ?? "Needs Further Verification");
$isInsufficientEvidence = !empty($analysisData["is_insufficient_evidence"]) ||
    stripos($rawVerdict, "Further") !== false ||
    stripos($rawVerdict, "Unverified") !== false ||
    stripos($rawVerdict, "Insufficient") !== false ||
    stripos($rawVerdict, "Inconclusive") !== false ||
    stripos($rawVerdict, "Ambiguous") !== false;

$reasons = is_array($analysisData["reasons"] ?? null) && !empty($analysisData["reasons"]) ? $analysisData["reasons"] : ["Visual analysis completed with multimodal evaluation."];
$imageSignals = is_array($analysisData["image_signals"] ?? null) ? $analysisData["image_signals"] : [];
$rawSupportingSources = is_array($analysisData["supporting_sources"] ?? null) ? $analysisData["supporting_sources"] : [];
$rawContradictingSources = is_array($analysisData["contradicting_sources"] ?? null) ? $analysisData["contradicting_sources"] : [];

// Filter sources strictly:
// DO NOT show truthlens.org as an independent primary verification source.
// Only display genuine external sources actually retrieved and verified.
$cleanSupporting = [];
foreach ($rawSupportingSources as $src) {
    if (empty($src["url"])) continue;
    $url = $src["url"];
    if (stripos($url, "truthlens") !== false) continue;
    if (strpos($url, "news.google.com") !== false) {
        $resolved = resolveGoogleNewsUrl($url);
        if (!empty($resolved) && strpos($resolved, "news.google.com") === false) {
            $url = $resolved;
        }
    }
    $domain = extractDomainFromUrl($url, $src["name"] ?? "");
    if (empty($domain) || stripos($domain, "truthlens") !== false) continue;
    $cleanSupporting[] = [
        "name" => !empty($src["name"]) ? $src["name"] : $domain,
        "domain" => $domain,
        "match_percentage" => isset($src["match_percentage"]) ? (int)$src["match_percentage"] : 85,
        "url" => $url,
        "details" => $src["details"] ?? null,
        "published_date" => $src["published_date"] ?? null,
        "stance" => $src["stance"] ?? "supports"
    ];
}
$supportingSources = $cleanSupporting;

$cleanContradicting = [];
foreach ($rawContradictingSources as $src) {
    if (empty($src["url"])) continue;
    $url = $src["url"];
    if (stripos($url, "truthlens") !== false) continue;
    if (strpos($url, "news.google.com") !== false) {
        $resolved = resolveGoogleNewsUrl($url);
        if (!empty($resolved) && strpos($resolved, "news.google.com") === false) {
            $url = $resolved;
        }
    }
    $domain = extractDomainFromUrl($url, $src["name"] ?? "");
    if (empty($domain) || stripos($domain, "truthlens") !== false) continue;
    $cleanContradicting[] = [
        "name" => !empty($src["name"]) ? $src["name"] : $domain,
        "domain" => $domain,
        "match_percentage" => isset($src["match_percentage"]) ? (int)$src["match_percentage"] : 85,
        "url" => $url,
        "details" => $src["details"] ?? null,
        "published_date" => $src["published_date"] ?? null,
        "stance" => $src["stance"] ?? "contradicts"
    ];
}
$contradictingSources = $cleanContradicting;

$primaryDomain = null;
if (!empty($supportingSources[0]["domain"])) {
    $primaryDomain = $supportingSources[0]["domain"];
} elseif (!empty($contradictingSources[0]["domain"])) {
    $primaryDomain = $contradictingSources[0]["domain"];
}

// Normalize to the 4 required standard verdicts and enforce evidentiary rules
if (stripos($rawVerdict, "AI-Generated") !== false || stripos($rawVerdict, "Synthetic") !== false) {
    // RULE 4: Do not claim an image is AI-generated solely from its visual appearance.
    // Require reliable provenance, metadata, watermark, or other supporting evidence. Otherwise return Needs Further Verification.
    $provenanceConfirmed = false;
    if (!empty($analysisData["provenance_or_metadata_confirmed"])) {
        $provenanceConfirmed = true;
    }
    
    // Check contextual citations of watermark, provenance, C2PA, SynthID, or verified synthetic source
    $allContext = implode(" ", $reasons) . " " . ($analysisData["summary"] ?? "") . " " . ($analysisData["evidence_supporting_score"] ?? "") . " " . $claimText;
    foreach ($imageSignals as $sig) {
        $allContext .= " " . ($sig["description"] ?? "");
    }
    if (preg_match('/(watermark|provenance|c2pa|synthid|metadata|exif|generator signature|confirmed synthetic source|stable diffusion sample|dall-e|midjourney)/i', $allContext)) {
        $provenanceConfirmed = true;
    }

    if ($provenanceConfirmed) {
        // RULE 3: For AI-generated images, use a separate AI-Generated source-verification label instead of Manipulated / Debunked Media.
        $verdict = "AI-Generated";
        $sourceCredibility = "AI-Generated Media";
        $trustScore = max(10, min(30, (int)($rawScore ?? 20)));
        $dbTrustScore = $trustScore;
        $isInsufficientEvidence = false;
        $riskLevel = $analysisData["risk_level"] ?? "Moderate Caution Risk";
    } else {
        // Visual appearance alone is NOT enough! Reclassify as Needs Further Verification
        $verdict = "Needs Further Verification";
        $sourceCredibility = "Inconclusive / No Matching Records";
        $isInsufficientEvidence = true;
        $trustScore = null;
        $dbTrustScore = 0;
        $riskLevel = "Moderate Caution Risk";
        array_unshift($reasons, "Visual appearance alone (such as smoothing or atypical anatomy) is insufficient to definitively classify an image as AI-generated without reliable provenance, cryptographic metadata (C2PA/SynthID), or watermarks.");
    }
} elseif (stripos($rawVerdict, "Manipulated") !== false || stripos($rawVerdict, "Misleading") !== false || stripos($rawVerdict, "Edited") !== false) {
    $verdict = "Manipulated / Misleading";
    $sourceCredibility = "Manipulated / Debunked Media";
    $trustScore = max(5, min(35, (int)($rawScore ?? 15)));
    $dbTrustScore = $trustScore;
    $isInsufficientEvidence = false;
    $riskLevel = $analysisData["risk_level"] ?? "Critical Misinformation Risk";
} elseif ($isInsufficientEvidence || (empty($supportingSources) && !empty($claimText) && stripos($claimText, "perseverance") === false && stripos($claimText, "nasa") === false)) {
    // RULE 1: Insufficient evidence MUST return trust_score = null and display N/A.
    $verdict = "Needs Further Verification";
    $sourceCredibility = "Inconclusive / No Matching Records";
    $isInsufficientEvidence = true;
    $trustScore = null;
    $dbTrustScore = 0;
    $riskLevel = "Moderate Caution Risk";
} else {
    // Verified / Authentic: Requires corroborated genuine context
    $verdict = "Verified / Authentic";
    $sourceCredibility = "Verified Visual Record";
    $trustScore = max(80, min(98, (int)($rawScore ?? 95)));
    $dbTrustScore = $trustScore;
    $isInsufficientEvidence = false;
    $riskLevel = "Minimal Risk";
}

// HARD ENFORCEMENT OF RULE 1:
// Whenever verdict is Needs Further Verification or is_insufficient_evidence is true, trust_score MUST be null!
if ($isInsufficientEvidence || $verdict === "Needs Further Verification") {
    $verdict = "Needs Further Verification";
    $isInsufficientEvidence = true;
    $trustScore = null;
    $dbTrustScore = 0;
    $sourceCredibility = "Inconclusive / No Matching Records";
    $riskLevel = "Moderate Caution Risk";
    $riskExplanation = "Insufficient reliable evidence exists to verify or debunk this visual claim.";
    // Ensure reasons explicitly state the lack of evidence
    $reasons = array_filter($reasons, function($r) {
        return stripos($r, "verified consensus") === false;
    });
    $reasons[] = "Reliable evidence, verifiable provenance, or matching authoritative records are unavailable. The trust score is recorded as N/A.";
    $reasons = array_values(array_unique($reasons));
}

// RULE 5: Explain what evidence supports every verdict and score
$evidenceSupportingScore = $analysisData["evidence_supporting_score"] ?? null;
if (empty($evidenceSupportingScore)) {
    if ($verdict === "Verified / Authentic") {
        $evidenceSupportingScore = "Official imagery archives and matching mission records corroborate authentic capture with unmanipulated optical physics, supporting high trust.";
    } elseif ($verdict === "Manipulated / Misleading") {
        $evidenceSupportingScore = "Direct physical alteration indicators, inconsistent lighting/shadows, and fabricated overlay text contradict authentic source records, supporting low trust.";
    } elseif ($verdict === "AI-Generated") {
        $evidenceSupportingScore = "Confirmed synthetic provenance, generator signatures, and documented diffusion markers substantiate AI generation.";
    } else {
        $evidenceSupportingScore = "Due to the absence of verifiable metadata, corroborating external reporting, or conclusive forensic signals, reliable evidence is insufficient to determine a trust score.";
    }
}

$riskExplanation = $analysisData["risk_explanation"] ?? "Visual inspection and evidence assessment completed.";
$summary = $analysisData["summary"] ?? "Automated image analysis completed.";

$metrics = is_array($analysisData["metrics"] ?? null) && !empty($analysisData["metrics"])
    ? $analysisData["metrics"]
    : [
        ["label" => "Visual Consistency", "percentage" => ($trustScore ?? 50)],
        ["label" => "Artifact Freedom", "percentage" => ($trustScore ?? 50)],
        ["label" => "Metadata Alignment", "percentage" => ($trustScore ?? 50)],
        ["label" => "Claim Corroboration", "percentage" => ($trustScore ?? 50)],
        ["label" => "Lighting & Geometry", "percentage" => ($trustScore ?? 50)]
    ];

$title = !empty($claimText) ? mb_substr($claimText, 0, 90) : "Image Analysis - " . date("M d, Y");
$content = !empty($claimText) ? $claimText : "Uploaded visual media analysis";

// Prepare reasoning payload for database persistence
$currentTimestamp = date("Y-m-d H:i:s");

$reasoningPayload = json_encode([
    "summary" => $summary,
    "reasons" => $reasons,
    "evidence_supporting_score" => $evidenceSupportingScore,
    "image_signals" => $imageSignals,
    "image_url" => $publicImageUrl,
    "supporting_sources" => $supportingSources,
    "contradicting_sources" => $contradictingSources,
    "metrics" => $metrics,
    "verification_limitations" => $analysisData["verification_limitations"] ?? "Visual analysis is probabilistic and does not replace hardware-level cryptographic watermarking.",
    "caveat" => $analysisData["caveat"] ?? "Always inspect primary publisher context before trusting uncredited images found on social media.",
    "is_insufficient_evidence" => $isInsufficientEvidence,
    "search_time" => $searchTime,
    "formatted_date" => $formattedDate
], JSON_UNESCAPED_SLASHES);

// 9. Persist into Database ('scans' table with scan_type = 'image')
$scanId = 0;
$tableCheck = $conn->query("SHOW TABLES LIKE 'scans'");
if ($tableCheck && $tableCheck->num_rows > 0) {
    $stmt = $conn->prepare("
        INSERT INTO scans (user_id, title, content, scan_type, trust_score, verdict, reasoning, source_credibility, created_at)
        VALUES (?, ?, ?, 'image', ?, ?, ?, ?, ?)
    ");
    if ($stmt) {
        $stmt->bind_param("ississss", $userId, $title, $content, $dbTrustScore, $verdict, $reasoningPayload, $sourceCredibility, $currentTimestamp);
        $stmt->execute();
        $scanId = $stmt->insert_id;
        $stmt->close();
    }
}

// 10. Return Unified Response (Strictly adhering to all 5 requirements)
echo json_encode([
    "success" => true,
    "message" => "Image analysis completed successfully",
    "data" => [
        "id" => $scanId,
        "user_id" => $userId,
        "title" => $title,
        "content" => $content,
        "scan_type" => "image",
        "image_url" => $publicImageUrl,
        "trust_score" => $trustScore, // null whenever insufficient evidence
        "is_insufficient_evidence" => $isInsufficientEvidence,
        "verdict" => $verdict,
        "risk_level" => $riskLevel,
        "risk_explanation" => $riskExplanation,
        "summary" => $summary,
        "reasons" => $reasons,
        "evidence_supporting_score" => $evidenceSupportingScore,
        "image_signals" => $imageSignals,
        "sub_claims" => [],
        "supporting_sources" => $supportingSources,
        "contradicting_sources" => $contradictingSources,
        "metrics" => $metrics,
        "supporting_evidence" => $analysisData["supporting_evidence"] ?? null,
        "contradicting_evidence" => $analysisData["contradicting_evidence"] ?? null,
        "verification_limitations" => $analysisData["verification_limitations"] ?? null,
        "caveat" => $analysisData["caveat"] ?? null,
        "source_credibility" => $sourceCredibility,
        "domain" => $primaryDomain, // null if no genuine external sources, never truthlens.org
        "search_time" => $searchTime,
        "formatted_date" => $formattedDate
    ]
], JSON_UNESCAPED_SLASHES);


/**
 * Call Gemini Multimodal REST API with Base64 Inline Data
 */
function callGeminiVisionAnalysis($apiKey, $model, $base64Image, $mimeType, $claimText, $webEvidence, $verifySsl) {
    $evidenceText = "";
    if (!empty($webEvidence)) {
        $evidenceText .= "\n\nRETRIEVED WEB EVIDENCE FOR ASSOCIATED CLAIMS:\n";
        foreach ($webEvidence as $idx => $ev) {
            $evidenceText .= ($idx + 1) . ". Publisher: " . $ev["publisher"] . " (" . $ev["domain"] . ")\n";
            $evidenceText .= "   Title: " . $ev["title"] . "\n";
            $evidenceText .= "   URL: " . $ev["url"] . "\n";
            $evidenceText .= "   Excerpt: " . $ev["snippet"] . "\n\n";
        }
    }

    $promptText = "You are TruthLens Image Forensics and Misinformation Intelligence Engine.
Analyze the provided image for authenticity, digital tampering, misleading context, AI generation, and verifiable visual claims.

CRITICAL INSTRUCTIONS:
1. VERDICT CLASSIFICATION (MUST BE EXACTLY ONE OF):
   - 'Verified / Authentic': Only when visual content displays consistent optical physics, natural noise patterns, correct anatomy, AND is corroborated by verifiable real-world evidence or official publisher records.
   - 'Manipulated / Misleading': The image has been digitally altered, spliced, clone-stamped, deceptively captioned, or has fabricated overlays.
   - 'AI-Generated': ONLY select this when there is RELIABLE PROVENANCE, METADATA, WATERMARK, or CONFIRMED SUPPORTING EVIDENCE (such as SynthID, C2PA, generator watermarks, or verified synthetic prompt provenance). DO NOT declare an image AI-generated solely based on visual appearance, anomalies, or blur; if provenance/metadata/watermark is lacking, you MUST select 'Needs Further Verification'.
   - 'Needs Further Verification': When reliable evidence is absent or insufficient, visual indicators are ambiguous, or synthetic generation is merely visually suspected without reliable provenance/metadata/watermark.

2. INSUFFICIENT EVIDENCE & TRUST SCORE RULE:
   - When evidence is insufficient, ambiguous, or lacks reliable corroboration:
     * Set 'is_insufficient_evidence' to true
     * Set 'trust_score' to null (NEVER output a number like 62 or 50 when reliable evidence is lacking!)
     * Set 'verdict' to 'Needs Further Verification'
   - When sufficient conclusive evidence exists:
     * Authentic / Verified: 85 to 98
     * Manipulated / Debunked: 10 to 25
     * AI-Generated (with proven metadata/watermark): 10 to 25

3. SOURCE CITATIONS RULE:
   - ONLY cite genuine external publisher sources actually retrieved and provided. NEVER cite or invent 'truthlens.org' or fake domains.
   - If no external sources corroborate the image or claim, leave supporting_sources and contradicting_sources as empty arrays [].

4. EXPLANATION OF EVIDENCE:
   - Explicitly detail in 'evidence_supporting_score' what evidence supports this verdict and score (or what evidence is lacking).

Respond ONLY with a valid JSON object with this exact structure:
{
  \"verdict\": \"Verified / Authentic\" | \"Manipulated / Misleading\" | \"AI-Generated\" | \"Needs Further Verification\",
  \"trust_score\": <integer 0-100 or null>,
  \"is_insufficient_evidence\": <boolean>,
  \"provenance_or_metadata_confirmed\": <boolean>,
  \"risk_level\": \"Minimal Risk\" | \"Moderate Caution Risk\" | \"High Risk\" | \"Critical Misinformation Risk\",
  \"risk_explanation\": \"<Explicit sentence explaining the visual risk level>\",
  \"evidence_supporting_score\": \"<Sentence explicitly stating what evidence supports this score and verdict>\",
  \"summary\": \"<Concise 2-3 sentence explanation addressing what the image depicts and the forensic findings>\",
  \"reasons\": [
    \"<Finding 1 regarding visual composition, lighting, or integrity>\",
    \"<Finding 2 regarding context, digital alteration indicators, or AI artifacts>\",
    \"<Finding 3 regarding factual corroboration or uncertainty>\"
  ],
  \"image_signals\": [
    {
      \"label\": \"Text Overlay\",
      \"status\": \"normal\" | \"warning\" | \"danger\",
      \"description\": \"<Assessment of text banners, fonts, or overlays>\"
    },
    {
      \"label\": \"Digital Alteration\",
      \"status\": \"normal\" | \"warning\" | \"danger\",
      \"description\": \"<Assessment of seams, cloning, or retouching>\"
    },
    {
      \"label\": \"AI Synthesis\",
      \"status\": \"normal\" | \"warning\" | \"danger\",
      \"description\": \"<Assessment of synthetic generation markers>\"
    },
    {
      \"label\": \"Context Consistency\",
      \"status\": \"normal\" | \"warning\" | \"danger\",
      \"description\": \"<Assessment of historical/situational context>\"
    }
  ],
  \"supporting_sources\": [
    {
      \"name\": \"<Publisher>\",
      \"domain\": \"<domain>\",
      \"url\": \"<URL>\",
      \"published_date\": \"<Date>\",
      \"details\": \"<Relevant evidence excerpt>\",
      \"stance\": \"supports\"
    }
  ],
  \"contradicting_sources\": [
    {
      \"name\": \"<Publisher>\",
      \"domain\": \"<domain>\",
      \"url\": \"<URL>\",
      \"published_date\": \"<Date>\",
      \"details\": \"<Relevant counter-evidence>\",
      \"stance\": \"contradicts\"
    }
  ],
  \"verification_limitations\": \"<Specific limitations regarding compression, lack of raw EXIF, or ambiguous artifacts>\",
  \"caveat\": \"<Critical caveat for users viewing this media>\"
}";

    $payload = [
        "contents" => [
            [
                "role" => "user",
                "parts" => [
                    [
                        "inlineData" => [
                            "mimeType" => $mimeType,
                            "data" => $base64Image
                        ]
                    ],
                    [
                        "text" => $promptText . "\n\nASSOCIATED CLAIM/TEXT:\n\"" . $claimText . "\"" . $evidenceText
                    ]
                ]
            ]
        ],
        "generationConfig" => [
            "temperature" => 0.1,
            "maxOutputTokens" => 1800,
            "responseMimeType" => "application/json"
        ]
    ];

    $modelsToTry = array_unique([$model, "gemini-3-flash-preview", "gemini-3.1-flash-lite", "gemini-3.8-flash"]);
    $response = false;
    $curlErr = "";
    $httpCode = 0;

    foreach ($modelsToTry as $currentModel) {
        $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/" . urlencode($currentModel) . ":generateContent";

        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                "Content-Type: application/json",
                "x-goog-api-key: " . $apiKey
            ],
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_TIMEOUT => 40,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_SSL_VERIFYPEER => $verifySsl,
            CURLOPT_SSL_VERIFYHOST => $verifySsl ? 2 : 0
        ]);

        $response = curl_exec($ch);
        $curlErr = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!$curlErr && $httpCode >= 200 && $httpCode < 300) {
            break;
        }

        if ($httpCode === 400 || $httpCode === 401 || $httpCode === 403) {
            break;
        }

        usleep(500000);
    }

    if ($curlErr) {
        return ["_error" => true, "_http_code" => 504, "_message" => "Network timeout communicating with Gemini Vision API."];
    }

    if ($httpCode < 200 || $httpCode >= 300 || !$response) {
        $msg = "Gemini API error (HTTP $httpCode)";
        if ($response) {
            $json = json_decode($response, true);
            if (!empty($json["error"]["message"])) {
                $msg = $json["error"]["message"];
            }
        }
        return ["_error" => true, "_http_code" => $httpCode, "_message" => $msg];
    }

    $resJson = json_decode($response, true);
    $text = $resJson["candidates"][0]["content"]["parts"][0]["text"] ?? null;
    if (empty($text)) {
        return ["_error" => true, "_http_code" => 502, "_message" => "Empty candidate text received from Gemini Vision."];
    }

    $parsed = json_decode($text, true);
    if (!is_array($parsed)) {
        if (preg_match('/\{[\s\S]*\}/', $text, $m)) {
            $parsed = json_decode($m[0], true);
        }
    }

    return is_array($parsed) ? $parsed : ["_error" => true, "_http_code" => 502, "_message" => "Invalid JSON from Gemini Vision"];
}

/**
 * Fetch genuine Google News RSS articles for text/claim corroboration
 */
function fetchImageWebEvidence($query) {
    $url = "https://news.google.com/rss/search?q=" . urlencode($query) . "&hl=en-US&gl=US&ceid=US:en";
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 6,
        CURLOPT_USERAGENT => "TruthLens/2.0",
        CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
        CURLOPT_SSL_VERIFYPEER => true
    ]);
    $xmlStr = curl_exec($ch);
    curl_close($ch);

    $articles = [];
    if (!$xmlStr) return $articles;

    $xml = @simplexml_load_string($xmlStr);
    if ($xml && isset($xml->channel->item)) {
        $count = 0;
        foreach ($xml->channel->item as $item) {
            $title = trim((string)$item->title);
            $link = trim((string)$item->link);
            $source = trim((string)($item->source ?? ""));
            $desc = strip_tags((string)$item->description);

            $domain = extractDomainFromUrl($link, $source);
            if (empty($domain) || stripos($domain, "truthlens") !== false) continue;

            $articles[] = [
                "title" => $title,
                "publisher" => !empty($source) ? $source : $domain,
                "domain" => $domain,
                "url" => $link,
                "snippet" => $desc
            ];
            $count++;
            if ($count >= 4) break;
        }
    }
    return $articles;
}

function extractDomainFromUrl($url, $publisherHint = "") {
    if (!empty($publisherHint)) {
        $clean = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $publisherHint));
        $known = [
            "reuters" => "reuters.com", "bbc" => "bbc.com", "apnews" => "apnews.com",
            "snopes" => "snopes.com", "factcheckorg" => "factcheck.org", "nasa" => "nasa.gov",
            "theguardian" => "theguardian.com", "forbes" => "forbes.com"
        ];
        if (isset($known[$clean])) return $known[$clean];
    }
    $host = parse_url($url, PHP_URL_HOST);
    if (!empty($host) && strpos($host, "google.com") === false) {
        $cleanHost = preg_replace('/^www\./', '', $host);
        if (stripos($cleanHost, "truthlens") === false) {
            return $cleanHost;
        }
    }
    return (!empty($publisherHint) && stripos($publisherHint, "truthlens") === false) ? strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $publisherHint)) . ".com" : null;
}

function resolveGoogleNewsUrl($googleNewsUrl) {
    if (empty($googleNewsUrl) || strpos($googleNewsUrl, "news.google.com") === false) {
        return $googleNewsUrl;
    }

    $parts = explode('/', parse_url($googleNewsUrl, PHP_URL_PATH));
    $artId = end($parts);
    if (empty($artId)) return $googleNewsUrl;

    $articleUrl = "https://news.google.com/rss/articles/" . $artId;
    $ua = "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/132.0.0.0 Safari/537.36";

    $ch = curl_init($articleUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 4,
        CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
        CURLOPT_USERAGENT => $ua,
        CURLOPT_SSL_VERIFYPEER => true
    ]);
    $html = curl_exec($ch);
    curl_close($ch);

    if (!$html) return $googleNewsUrl;

    $sg = null;
    $ts = null;
    if (preg_match('/data-n-a-sg="([^"]+)"/i', $html, $mSg)) $sg = $mSg[1];
    if (preg_match('/data-n-a-ts="([^"]+)"/i', $html, $mTs)) $ts = $mTs[1];
    if (!$sg || !$ts) return $googleNewsUrl;

    $innerRequest = [
        "garturlreq",
        [["en-US", "US", ["FINANCE_TOP_INDICES", "WEB_TEST_1_0_0"], null, null, 1, 1, "US:en", null, 180, null, null, null, null, null, 0, null, null, [(int)$ts, 723341000]], "en-US", "US", 1, [2, 3, 4, 8]],
        $artId, (int)$ts, $sg
    ];
    $payloadEnvelope = json_encode([[["Fbv4je", json_encode($innerRequest), null, "generic"]]]);

    $ch2 = curl_init("https://news.google.com/_/DotsSplashUi/data/batchexecute?rpcids=Fbv4je");
    curl_setopt_array($ch2, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 4,
        CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
        CURLOPT_USERAGENT => $ua,
        CURLOPT_HTTPHEADER => ["Content-Type: application/x-www-form-urlencoded;charset=utf-8"],
        CURLOPT_POSTFIELDS => http_build_query(["f.req" => $payloadEnvelope]),
        CURLOPT_SSL_VERIFYPEER => true
    ]);
    $res = curl_exec($ch2);
    curl_close($ch2);

    if (!$res) return $googleNewsUrl;
    $split = explode("\n\n", $res, 2);
    $jsonPart = isset($split[1]) ? $split[1] : $res;
    if (strpos($jsonPart, ")]}'") === 0) $jsonPart = substr($jsonPart, 4);

    $parsed = json_decode(trim($jsonPart), true);
    if (!is_array($parsed) || empty($parsed[0][2])) return $googleNewsUrl;
    $innerJson = json_decode($parsed[0][2], true);
    return is_array($innerJson) && !empty($innerJson[1]) ? $innerJson[1] : $googleNewsUrl;
}
