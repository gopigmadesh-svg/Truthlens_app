
<?php
header("Content-Type: application/json; charset=UTF-8");
ini_set("display_errors", "0");
ini_set("log_errors", "1");

require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/auth_helper.php";
require_once dirname(__DIR__) . "/ml_engine/src/evidence_synthesizer.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "POST method required"], JSON_UNESCAPED_SLASHES);
    exit;
}

// 1. Authenticate caller
$authenticatedUserId = getAuthenticatedUserId();

// 2. Extract Image Data & Optional Claim/OCR Text (application/json or multipart/form-data)
$imageData = null;
$mimeType = null;
$clientClaimText = "";
$clientOcrText = "";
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

    $clientClaimText = trim((string)($data["claim"] ?? ($data["content"] ?? "")));
    $clientOcrText = trim((string)($data["ocr_text"] ?? ""));
    $rawBase64 = trim((string)($data["image"] ?? ($data["image_base64"] ?? ($data["data"] ?? ""))));
    $mimeType = trim((string)($data["mime_type"] ?? ""));

    if (!empty($rawBase64)) {
        if (preg_match('/^data:(image\/[a-zA-Z0-9\+\-\.]+);base64,(.+)$/', $rawBase64, $matches)) {
            $mimeType = strtolower($matches[1]);
            $imageData = base64_decode($matches[2]);
        } else {
            $imageData = base64_decode($rawBase64);
        }
    }
} else {
    $clientClaimText = trim((string)($_POST["claim"] ?? ($_POST["content"] ?? "")));
    $clientOcrText = trim((string)($_POST["ocr_text"] ?? ""));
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

// 3. Validate Uploaded Image
if (empty($imageData)) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "No image provided. Please select or capture an image to analyze."
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

$maxSizeBytes = 10 * 1024 * 1024;
$imageByteCount = strlen($imageData);
if ($imageByteCount > $maxSizeBytes) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Image file size exceeds the 10MB limit. Please choose a smaller image."
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

$allowedMimes = [
    "image/jpeg" => "jpg",
    "image/jpg" => "jpg",
    "image/png" => "png",
    "image/webp" => "webp"
];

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

// 4. Persist uploaded image locally for forensics & reference
$ext = $allowedMimes[$mimeType] ?? "jpg";
$extUpper = strtoupper($ext);
$uploadDir = dirname(__DIR__) . "/uploads/scanned_images";
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0755, true);
}
$filename = "scan_" . time() . "_" . bin2hex(random_bytes(6)) . "." . $ext;
$targetPath = $uploadDir . "/" . $filename;
@file_put_contents($targetPath, $imageData);
$publicImageUrl = "uploads/scanned_images/" . $filename;

// Strip legacy client OCR placeholder strings
$cleanPlaceholder = function($txt) {
    $t = trim((string)$txt);
    if (empty($t)) return "";
    $ignore = ["No readable text", "Text recognition failed", "Could not read image file", "Uploaded visual media scan", "Visual Media Forensic Scan"];
    foreach ($ignore as $ph) {
        if (stripos($t, $ph) !== false) return "";
    }
    return $t;
};
function isMeaningfulImageClaimText($text) {
    $normalized = trim(preg_replace('/\s+/', ' ', (string)$text));
    if (empty($normalized)) {
        return false;
    }

    preg_match_all('/[\p{L}\p{N}]+(?:[\'\x{2019}\-][\p{L}\p{N}]+)*/u', $normalized, $matches);
    $tokens = $matches[0] ?? [];
    if (count($tokens) < 4) {
        return false;
    }

    preg_match_all('/\p{L}/u', $normalized, $letterMatches);
    if (count($letterMatches[0] ?? []) < 15) {
        return false;
    }

    $substantiveWords = 0;
    foreach ($tokens as $tok) {
        preg_match_all('/\p{L}/u', $tok, $tokLetters);
        if (count($tokLetters[0] ?? []) < 2) {
            continue;
        }
        if (preg_match('/[aeiouyAEIOUY]/', $tok) || preg_match('/[^\x00-\x7F]/', $tok)) {
            $substantiveWords++;
        }
    }

    return $substantiveWords >= 3 && ($substantiveWords * 2) >= count($tokens);
}

function isIdentificationQuestionOrPrompt($text) {
    $normalized = trim(preg_replace('/\s+/', ' ', (string)$text));
    if (empty($normalized)) {
        return false;
    }
    return (bool)preg_match(
        '/\b(who\s+(?:is|was)\s+(?:this|that|he|she|the\s+person|the\s+man|the\s+woman)|what\s+is\s+(?:this|in\s+this\s+(?:image|photo|picture))|identify\s+(?:him|her|them|this|the\s+person|this\s+image)|tell\s+me\s+who\s+this|provide\s+verified\s+facts\s+about\s+(?:his|her|this))\b/i',
        $normalized
    );
}

$cleanUserClaimRaw = $cleanPlaceholder($clientClaimText);
$cleanClientOcrRaw = $cleanPlaceholder($clientOcrText);

if (isIdentificationQuestionOrPrompt($cleanUserClaimRaw)) {
    $conn->close();
    http_response_code(422);
    echo json_encode([
        "success" => false,
        "error_code" => "VISION_IDENTIFICATION_UNSUPPORTED",
        "message" => "Visual face or object identification questions (such as 'Who is this person?') are not supported because TruthLens does not include a face-recognition vision model. Please enter a factual statement naming the subject (for example: 'MS Dhoni captained India to win the 2011 Cricket World Cup') to verify it.",
        "data" => null
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

// 5. Run Real Pixel-Level Forensics & Server-Side WinRT OCR
$forensics = runLocalImageForensics($targetPath);
$imageSizeInfo = @getimagesizefromstring($imageData);
$width = $forensics["width"] ?? ($imageSizeInfo[0] ?? 0);
$height = $forensics["height"] ?? ($imageSizeInfo[1] ?? 0);
$sizeKb = round($imageByteCount / 1024, 1);

$serverOcrRaw = trim((string)($forensics["ocr_text"] ?? ""));
$serverOcrNormalized = preg_replace('/[^\p{L}\p{N}\s\.\,\:\-\'\"!?\/%$&()]/u', ' ', $serverOcrRaw);
$serverOcrNormalized = trim(preg_replace('/\s+/', ' ', $serverOcrNormalized));

$serverOcrClean = isMeaningfulImageClaimText($serverOcrNormalized) ? $serverOcrNormalized : "";
$cleanClientOcr = isMeaningfulImageClaimText($cleanClientOcrRaw) ? $cleanClientOcrRaw : "";
$cleanUserClaim = isMeaningfulImageClaimText($cleanUserClaimRaw) ? $cleanUserClaimRaw : "";

$hadRejectedInvalidOcr = (!empty($serverOcrNormalized) && empty($serverOcrClean)) ||
    (!empty($cleanClientOcrRaw) && empty($cleanClientOcr));

// Combine valid client OCR + server OCR cleanly
$ocrCombined = "";
if (!empty($serverOcrClean) && !empty($cleanClientOcr)) {
    $serverWords = count(preg_split('/\s+/', $serverOcrClean, -1, PREG_SPLIT_NO_EMPTY));
    $clientWords = count(preg_split('/\s+/', $cleanClientOcr, -1, PREG_SPLIT_NO_EMPTY));
    $ocrCombined = ($serverWords > $clientWords || ($serverWords === $clientWords && mb_strlen($serverOcrClean) >= mb_strlen($cleanClientOcr)))
        ? $serverOcrClean
        : $cleanClientOcr;
} elseif (!empty($serverOcrClean)) {
    $ocrCombined = $serverOcrClean;
} else {
    $ocrCombined = $cleanClientOcr;
}

// 6. Inspect Embedded EXIF / XMP / Binary Chunks (Provenance & Software Signatures)
$metaAudit = inspectImageProvenanceMetadata($targetPath, $imageData);

// 7. Build Image Forensics Signals
$imageSignals = [];

// Signal 1: Clarity & Pixel Information
$stdLum = floatval($forensics["std_lum"] ?? 0);
$meanLap = floatval($forensics["mean_laplacian"] ?? 0);
$flatPct = floatval($forensics["flat_pct"] ?? 0);
$monoPct = floatval($forensics["mono_pct"] ?? 0);
$solidGraphicPct = floatval($forensics["solid_graphic_pct"] ?? 0);
$bannerSatPct = floatval($forensics["banner_sat_pct"] ?? 0);
$synthBlocks = intval($forensics["synth_blocks"] ?? 0);
$elaRatio = floatval($forensics["ela_ratio"] ?? 1.0);
$maxBlockEla = floatval($forensics["max_block_ela"] ?? 0.0);
$edgeNoiseRatio = floatval($forensics["edge_noise_ratio"] ?? 0.0);
$checkerPeriodicity = floatval($forensics["checker_periodicity"] ?? 0.0);
$dhash = $forensics["dhash"] ?? "";

$isLowDetailOrBlurry = ($forensics["success"] ?? false) && ($meanLap < 2.5 || $stdLum < 10.0 || $flatPct > 90.0 || $width < 64 || $height < 64);

if ($isLowDetailOrBlurry) {
    $imageSignals[] = [
        "label" => "Visual Clarity & Content Detail",
        "status" => "warning",
        "description" => "Low visual detail / severe blur detected ({$width}x{$height}px, sharpness={$meanLap}, contrast={$stdLum}, flat={$flatPct}%). Subject is visually ambiguous."
    ];
} else {
    $colorMode = ($monoPct > 85.0) ? "Monochrome/grayscale scene" : "Full-color visual scene";
    $imageSignals[] = [
        "label" => "Visual Clarity & Content Analysis",
        "status" => "normal",
        "description" => "{$colorMode} ({$width}x{$height}px {$extUpper}, {$sizeKb} KB). Edge sharpness={$meanLap}, luminance contrast={$stdLum}."
    ];
}

// Signal 2: ELA & Spliced Graphic / Banner Tampering Inspection
$hasGraphicOverlayTampering = (
    ($solidGraphicPct >= 10.0 && $bannerSatPct >= 20.0 && $synthBlocks >= 4 && $elaRatio >= 1.9) ||
    ($elaRatio >= 2.2 && $bannerSatPct >= 25.0 && $synthBlocks >= 5) ||
    (!empty($metaAudit["editing_software"]) && $elaRatio >= 2.2)
);

if ($hasGraphicOverlayTampering) {
    $imageSignals[] = [
        "label" => "ELA & Spliced Overlay Forensics",
        "status" => "danger",
        "description" => "Detected localized Error Level Analysis discrepancy (ELA ratio={$elaRatio}x, max block={$maxBlockEla}) and synthetic graphic/banner regions ({$solidGraphicPct}% solid saturated patches, {$bannerSatPct}% edge-strip banner)."
    ];
} else {
    $imageSignals[] = [
        "label" => "ELA & Compression Uniformity",
        "status" => "normal",
        "description" => "Regional JPEG recompression residuals appear consistent (ELA ratio={$elaRatio}x, max block={$maxBlockEla}). No pasted solid banner strips detected."
    ];
}

// Signal 3: Metadata & AI-Generation Provenance
$isDiffusionDim = in_array("{$width}x{$height}", [
    "512x512", "768x768", "1024x1024", "512x768", "768x512",
    "1024x1792", "1792x1024", "896x1152", "1152x896",
    "1344x768", "768x1344", "1408x768", "768x1408", "1600x900", "900x1600", "1280x768", "768x1280"
], true);
$claimMentionsSynthetic = (bool)preg_match('/\b(synthetic|ai[\s\-]generated|stable\s+diffusion|dall[\-\s]?e|midjourney|generated\s+by\s+ai|deepfake)\b/i', $cleanUserClaim . " " . $ocrCombined);
$hasAiMetadata = !empty($metaAudit["ai_signatures"]);
$hasDiffusionPixelSignature = ($edgeNoiseRatio >= 3.8 || $checkerPeriodicity >= 0.035);

if ($hasAiMetadata) {
    $imageSignals[] = [
        "label" => "AI Generation Signature",
        "status" => "danger",
        "description" => "Embedded metadata contains synthetic generation markers: " . implode(", ", $metaAudit["ai_signatures"]) . "."
    ];
} elseif ($isDiffusionDim && !$metaAudit["has_camera_exif"]) {
    $imageSignals[] = [
        "label" => "Generative Canvas & EXIF Check",
        "status" => "warning",
        "description" => "Image has standard generative diffusion dimensions ({$width}x{$height}px) with absent camera EXIF (Make/Model)."
    ];
} elseif ($metaAudit["has_camera_exif"]) {
    $imageSignals[] = [
        "label" => "Camera EXIF Provenance",
        "status" => "normal",
        "description" => "Authentic camera metadata detected (" . trim($metaAudit["camera_label"]) . (!empty($metaAudit["datetime"]) ? ", captured {$metaAudit["datetime"]}" : "") . ")."
    ];
} else {
    $imageSignals[] = [
        "label" => "Metadata & Provenance Check",
        "status" => "warning",
        "description" => "No camera EXIF Make/Model or C2PA provenance header present (commonly stripped by social platforms or web exports)."
    ];
}

// Signal 4: OCR Text Extraction
if (!empty($ocrCombined)) {
    $imageSignals[] = [
        "label" => "Text Overlay (OCR)",
        "status" => (stripos($ocrCombined, "BREAKING NEWS") !== false || stripos($ocrCombined, "ALIEN") !== false) ? "warning" : "normal",
        "description" => "Extracted embedded image text: \"" . mb_substr($ocrCombined, 0, 120) . (mb_strlen($ocrCombined) > 120 ? "..." : "") . "\""
    ];
} elseif ($hadRejectedInvalidOcr) {
    $imageSignals[] = [
        "label" => "Text Overlay (OCR)",
        "status" => "normal",
        "description" => "Ignored incomplete or unreadable image text fragments (insufficient for a factual claim)."
    ];
} else {
    $imageSignals[] = [
        "label" => "Text Overlay (OCR)",
        "status" => "normal",
        "description" => "No readable text overlay detected inside image pixels."
    ];
}

// 8. Discover Original Image Source via Open Archives (NASA Images API + Wikimedia Commons) & Fact-Check Claims
$discoveryQueryParts = array_filter([
    $ocrCombined,
    $cleanUserClaim,
    $metaAudit["description"] ?? ""
]);
$combinedDiscoveryQuery = trim(implode(" ", $discoveryQueryParts));

$archiveMatch = discoverOriginalImageArchive($targetPath, $dhash, $combinedDiscoveryQuery);

// Run Evidence Verification on Claim / OCR text only if meaningful text exists
// Prioritize an explicit user-entered claim so longer background OCR text never overrides what the user asked to verify
if (!empty($cleanUserClaim)) {
    $textForFactCheck = $cleanUserClaim;
} else {
    $textForFactCheck = $ocrCombined;
}
$textForFactCheck = trim($textForFactCheck);
$hasValidClaimText = isMeaningfulImageClaimText($textForFactCheck);
$factCheckWordCount = $hasValidClaimText ? count(preg_split('/\s+/', $textForFactCheck, -1, PREG_SPLIT_NO_EMPTY)) : 0;
$claimSynthesis = null;
$mlResult = null;

if ($hasValidClaimText) {
    $subClaims = splitCompoundClaim($textForFactCheck);
    $retrievedEvidence = retrieveMultiSourceEvidenceForClaims($textForFactCheck, $subClaims);
    $mlResult = callTruthLensMlPredictor($textForFactCheck);
    $claimSynthesis = synthesizeTruthLensFactCheck($textForFactCheck, $subClaims, $retrievedEvidence, $mlResult);
}

// 9. Synthesize Final Evidence-Based Verdict, Trust Score, and Sources
$searchTime = gmdate("d M Y, H:i:s") . " UTC";
$formattedDate = date("d M Y, h:i A");

$supportingSources = $claimSynthesis["supporting_sources"] ?? [];
$contradictingSources = $claimSynthesis["contradicting_sources"] ?? [];
$reasons = [];
$subClaimsList = $claimSynthesis["sub_claims"] ?? [];
$claimVerdict = $claimSynthesis["verdict"] ?? null;

// Attach verified original archive match (NASA / Wikimedia Commons) when found
$hasVerifiedArchiveSource = false;
if (!empty($archiveMatch["source"])) {
    $archSrc = $archiveMatch["source"];
    $isVisualMatch = !empty($archiveMatch["visual_match"]);
    $hasVerifiedArchiveSource = true;

    if ($hasGraphicOverlayTampering || $claimVerdict === "False") {
        // Original image was located, showing the uploaded image was altered or miscaptioned relative to original
        if (!sourceDomainExists($contradictingSources, $archSrc["domain"])) {
            $contradictingSources[] = [
                "name" => $archSrc["name"],
                "domain" => $archSrc["domain"],
                "match_percentage" => $archSrc["match_percentage"],
                "url" => $archSrc["url"],
                "published_date" => $archSrc["published_date"],
                "details" => "Original source located (" . ($isVisualMatch ? "Perceptual dHash Hamming distance={$archiveMatch['hamming_distance']}/64" : "Archive text match") . "): " . $archSrc["details"],
                "stance" => "contradicts"
            ];
        }
        $reasons[] = "Original image located in " . $archSrc["name"] . " (" . $archSrc["url"] . ")" . ($isVisualMatch ? " via perceptual hash match (distance {$archiveMatch['hamming_distance']}/64)" : "") . ", showing added overlays or false framing.";
    } else {
        if (!sourceDomainExists($supportingSources, $archSrc["domain"])) {
            array_unshift($supportingSources, $archSrc);
        }
        $reasons[] = "Original image source discovered and verified in " . $archSrc["name"] . ($isVisualMatch ? " (perceptual visual match, Hamming distance={$archiveMatch['hamming_distance']}/64)." : ".");
    }
}

// Determine AI-Generated verdict criteria (supports both raw C2PA/PNG metadata and stripped-metadata diffusion exports)
$isAiGenerated = $hasAiMetadata || (
    $isDiffusionDim &&
    !$metaAudit["has_camera_exif"] &&
    empty($archiveMatch["source"]) &&
    ($claimMentionsSynthetic || $hasDiffusionPixelSignature)
);

$title = !empty($cleanUserClaim)
    ? mb_substr($cleanUserClaim, 0, 90)
    : (!empty($ocrCombined) ? mb_substr($ocrCombined, 0, 90) : "Visual Media Scan - " . date("M d, Y"));
$content = !empty($textForFactCheck) ? $textForFactCheck : "Visual Media Forensic Scan";

if ($hasGraphicOverlayTampering) {
    $verdict = "Manipulated / Misleading";
    $anomalySeverity = min(20, (int)round(($elaRatio - 1.5) * 6 + ($bannerSatPct * 0.25) + ($synthBlocks * 1.2)));
    $trustScore = max(12, min(34, 34 - $anomalySeverity));
    $isInsufficientEvidence = false;
    $riskLevel = "High Risk";
    $riskExplanation = "Pixel-level Error Level Analysis and synthetic graphic inspection detected altered overlays or spliced banner elements.";
    $summary = "Visual forensics detected signs of digital manipulation or spliced graphic/banner overlays (ELA ratio={$elaRatio}x, {$solidGraphicPct}% solid graphic patches" . (!empty($ocrCombined) ? ", overlaid text: \"" . mb_substr($ocrCombined, 0, 70) . "\"" : "") . ").";
    $reasons[] = "Pixel Forensics: Localized compression mismatch (ELA ratio={$elaRatio}x) and synthetic overlay/banner regions ({$bannerSatPct}% banner strip saturation) indicate post-capture editing.";
    if (!empty($contradictingSources)) {
        $reasons[] = "Claim & Source Check: Overlaid or accompanying claim lacks corroboration or conflicts with verified archive records.";
    }
    $sourceCredibility = "Manipulated / Altered Media";
    $evidenceSupportingScore = "Low Trust Score ({$trustScore}%) based on measurable ELA compression anomalies, synthetic overlay detection, and unsubstantiated/contradicted visual claims.";
} elseif ($isAiGenerated) {
    $verdict = "AI-Generated";
    $trustScore = ($hasAiMetadata || $hasDiffusionPixelSignature) ? 16 : 24;
    $isInsufficientEvidence = false;
    $riskLevel = "High Risk";
    $riskExplanation = "Synthetic generation indicators detected; image does not represent verified authentic camera photography.";
    $summary = "Forensic inspection indicates synthetic / AI-generated media (" . ($hasAiMetadata ? "embedded AI generator metadata detected" : "diffusion canvas {$width}x{$height}px, absent camera EXIF, and synthetic context") . ").";
    if ($hasAiMetadata) {
        $reasons[] = "Metadata Forensics: Found generative tool signature (" . implode(", ", $metaAudit["ai_signatures"]) . ").";
    } else {
        $reasons[] = "Visual & Metadata Forensics: Exact generative resolution ({$width}x{$height}px), zero camera EXIF provenance, and synthetic context indicators align with AI generation.";
    }
    $sourceCredibility = "Synthetic / AI-Generated Media";
    $evidenceSupportingScore = "Trust Score ({$trustScore}%) reflects identified AI-generation provenance and absence of authentic camera/editorial origin.";
} elseif ($claimVerdict === "False") {
    $verdict = "False";
    $trustScore = $claimSynthesis["trust_score"] ?? 18;
    $isInsufficientEvidence = false;
    $riskLevel = "Critical Misinformation Risk";
    $riskExplanation = "While image pixels do not show severe splicing, the accompanying or embedded claim is contradicted by verified sources.";
    $summary = "Claim verification contradicts the statement associated with this image. " . ($claimSynthesis["summary"] ?? "");
    $reasons = array_merge($reasons, $claimSynthesis["reasons"] ?? []);
    $sourceCredibility = "Misattributed / False Claim";
    $evidenceSupportingScore = $claimSynthesis["evidence_supporting_score"] ?? "Score ({$trustScore}%) derived from contradicting external fact-checks.";
} elseif ($claimVerdict === "Misleading") {
    $verdict = "Misleading";
    $trustScore = $claimSynthesis["trust_score"] ?? 42;
    $isInsufficientEvidence = false;
    $riskLevel = "High Risk";
    $riskExplanation = "Image context or embedded text mixes verified elements with false or unverified assertions.";
    $summary = $claimSynthesis["summary"] ?? "Mixed verification results on image claim.";
    $reasons = array_merge($reasons, $claimSynthesis["reasons"] ?? []);
    $sourceCredibility = "Mixed Credibility / Distorted Context";
    $evidenceSupportingScore = $claimSynthesis["evidence_supporting_score"] ?? "Score ({$trustScore}%) derived from mixed evidence.";
} elseif (!$hasGraphicOverlayTampering && !$isAiGenerated && !$hasVerifiedArchiveSource && !$hasValidClaimText) {
    // Reject plain/blurry photographs or incomplete OCR without generating fake verdicts or bogus N/A DB rows
    $friendlyMessage = $hadRejectedInvalidOcr
        ? "Only incomplete or unreadable text was detected in this image. Please upload an image with clearer factual text, or enter a claim related to the image to verify it."
        : "No verifiable factual claim was detected in this photograph. Please enter a claim related to the image to verify it.";
    $conn->close();
    http_response_code(422);
    echo json_encode([
        "success" => false,
        "error_code" => $hadRejectedInvalidOcr ? "INVALID_OCR_TEXT" : "NO_VERIFIABLE_CLAIM",
        "message" => $friendlyMessage,
        "data" => null
    ], JSON_UNESCAPED_SLASHES);
    exit;
} elseif ($isLowDetailOrBlurry && !$hasVerifiedArchiveSource && $claimVerdict !== "Verified / True") {
    $verdict = "Needs Further Verification";
    $trustScore = null;
    $isInsufficientEvidence = true;
    $riskLevel = "Moderate Caution Risk";
    $riskExplanation = "Image lacks sufficient visual clarity/detail and has no discoverable original online source.";
    $summary = "Image content analysis completed, but the image has very low visual detail/sharpness (sharpness={$meanLap}, contrast={$stdLum}, flat={$flatPct}%) and no verifiable online source was found. Trust score is N/A.";
    $reasons[] = "Pixel Clarity Check: Insufficient visual texture or severe blur prevents reliable authentication.";
    $reasons[] = "Source Discovery: Original publisher or archive record could not be located.";
    $sourceCredibility = "Insufficient Visual / Source Evidence";
    $evidenceSupportingScore = "Trust Score is N/A because visual detail is ambiguous and no external provenance could be verified.";
} elseif (($claimVerdict === "Verified / True" && !empty($supportingSources)) || ($hasVerifiedArchiveSource && !$hasValidClaimText)) {
    $verdict = "Verified / Authentic";
    $clarityScore = min(10, (int)round($meanLap / 3.0));
    $archiveBonus = $hasVerifiedArchiveSource ? 6 : 0;
    $baseTrust = $claimSynthesis["trust_score"] ?? 84;
    $trustScore = max(74, min(96, (int)round(($baseTrust * 0.88) + 6 + $archiveBonus + ($clarityScore * 0.4))));
    $isInsufficientEvidence = false;
    $riskLevel = "Minimal Risk";
    $riskExplanation = "Visual forensics show consistent compression without tampering, and genuine external documentation corroborates the image source/claim.";
    $summary = "Visual pixel forensics passed (consistent ELA={$elaRatio}x, sharpness={$meanLap}), and genuine source verification corroborated this media" . ($hasVerifiedArchiveSource ? " via " . $archiveMatch["source"]["name"] . "." : ".");
    if (!empty($claimSynthesis["reasons"])) {
        $reasons = array_merge($reasons, $claimSynthesis["reasons"]);
    }
    $reasons[] = "Pixel Forensics: Valid {$extUpper} visual content ({$width}x{$height}px) with consistent compression and no synthetic overlay tampering.";
    $sourceCredibility = $hasVerifiedArchiveSource ? "Verified Original Archive Source" : "Corroborated Visual & Claim Record";
    $evidenceSupportingScore = "Trust Score ({$trustScore}%) combines clean visual forensics (ELA ratio={$elaRatio}x) with " . count($supportingSources) . " verified corroborating source(s).";
} else {
    // Clean pixels, NO tampering/AI found, valid claim extracted/entered, BUT original online source is unavailable & no corroborated claim exists
    $verdict = "Needs Further Verification";
    $trustScore = null;
    $isInsufficientEvidence = true;
    $riskLevel = "Moderate Caution Risk";
    $riskExplanation = "Visual integrity checks passed, but original online provenance and factual context could not be independently verified.";
    $summary = "Image analysis completed ({$width}x{$height}px {$extUpper}, sharpness={$meanLap}, ELA ratio={$elaRatio}x). No digital splicing or AI generator signatures were detected, however no matching original online source or corroborated claim was found. Trust score is N/A.";
    $reasons[] = "Visual Forensics Passed: Pixel clarity (sharpness={$meanLap}) and JPEG ELA uniformity (ratio={$elaRatio}x) show no signs of spliced overlays or banner tampering.";
    $reasons[] = "Original Source Unavailable: No matching record was found in open image archives (NASA/Wikimedia) or active news feeds" . ($metaAudit["has_camera_exif"] ? ", though local camera EXIF (" . $metaAudit["camera_label"] . ") is intact." : ", and camera EXIF provenance is absent.");
    if (!empty($ocrCombined)) {
        $reasons[] = "OCR Extracted Text: \"" . mb_substr($ocrCombined, 0, 90) . "\" — could not be independently confirmed or refuted in news archives.";
    }
    if ($isDiffusionDim && !$metaAudit["has_camera_exif"]) {
        $reasons[] = "Note: Dimensions ({$width}x{$height}px) match common square/generative presets with no camera EXIF; confirm origin independently.";
    }
    $sourceCredibility = $metaAudit["has_camera_exif"] ? "Unindexed Camera Photo (Origin Unverified)" : "Unverified Original Source";
    $evidenceSupportingScore = "Trust Score is N/A because original online source and factual context could not be verified, even though local pixel forensics passed.";
}

if ($isInsufficientEvidence || $verdict === "Needs Further Verification") {
    $isInsufficientEvidence = true;
    $verdict = "Needs Further Verification";
    $trustScore = null;
    $dbTrustScore = 0;
} else {
    $dbTrustScore = (int)$trustScore;
}

$metrics = generateImageForensicMetrics(
    $trustScore,
    $verdict,
    $isInsufficientEvidence,
    $elaRatio,
    $meanLap,
    $hasVerifiedArchiveSource || !empty($supportingSources) || !empty($contradictingSources),
    $mlResult["confidence_score"] ?? null
);

$primaryDomain = !empty($supportingSources[0]["domain"])
    ? $supportingSources[0]["domain"]
    : (!empty($contradictingSources[0]["domain"]) ? $contradictingSources[0]["domain"] : null);

$verificationLimitations = "Local visual forensics evaluate pixel clarity, Error Level Analysis (ELA), synthetic overlay/banner regions, EXIF/chunk provenance, and WinRT/ML-Kit OCR. " .
    ($hasVerifiedArchiveSource
        ? "Original image provenance was matched against open institutional archives."
        : "Original image source could not be discovered in open NASA/Wikimedia/news archives; global reverse-image pixel search across the open web requires an external reverse-image API key.");

// 10. Persist Scan Record
$currentTimestamp = date("Y-m-d H:i:s");
$scanId = 0;

$reasoningPayload = json_encode([
    "summary" => $summary,
    "reasons" => array_values(array_unique($reasons)),
    "evidence_supporting_score" => $evidenceSupportingScore,
    "image_signals" => $imageSignals,
    "image_url" => $publicImageUrl,
    "sub_claims" => $subClaimsList,
    "supporting_sources" => $supportingSources,
    "contradicting_sources" => $contradictingSources,
    "supporting_evidence" => !empty($supportingSources) ? ($supportingSources[0]["details"] ?? "Corroborated via archive/news sources.") : "No verified supporting external source discovered.",
    "contradicting_evidence" => !empty($contradictingSources) ? ($contradictingSources[0]["details"] ?? "Conflicting forensic or source evidence detected.") : null,
    "metrics" => $metrics,
    "risk_level" => $riskLevel,
    "risk_explanation" => $riskExplanation,
    "verification_limitations" => $verificationLimitations,
    "caveat" => "Always inspect original publisher context before trusting uncredited images on social media.",
    "is_insufficient_evidence" => $isInsufficientEvidence,
    "domain" => $primaryDomain,
    "forensic_telemetry" => [
        "dimensions" => "{$width}x{$height}",
        "ela_ratio" => $elaRatio,
        "sharpness_laplacian" => $meanLap,
        "solid_graphic_pct" => $solidGraphicPct,
        "banner_sat_pct" => $bannerSatPct,
        "dhash" => $dhash,
        "server_ocr" => $serverOcrClean
    ],
    "search_time" => $searchTime,
    "formatted_date" => $formattedDate
], JSON_UNESCAPED_SLASHES);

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

// 11. Return Unified JSON Response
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
        "trust_score" => $trustScore,
        "is_insufficient_evidence" => $isInsufficientEvidence,
        "verdict" => $verdict,
        "risk_level" => $riskLevel,
        "risk_explanation" => $riskExplanation,
        "summary" => $summary,
        "original_explanation" => buildThreeLineOriginalExplanation($verdict, $supportingSources, $contradictingSources, $reasons, $sourceCredibility, $isInsufficientEvidence, $summary),
        "reasons" => array_values(array_unique($reasons)),
        "evidence_supporting_score" => $evidenceSupportingScore,
        "image_signals" => $imageSignals,
        "sub_claims" => $subClaimsList,
        "supporting_sources" => $supportingSources,
        "contradicting_sources" => $contradictingSources,
        "metrics" => $metrics,
        "supporting_evidence" => !empty($supportingSources) ? ($supportingSources[0]["details"] ?? "Corroborated via archive/news sources.") : "No verified supporting external source discovered.",
        "contradicting_evidence" => !empty($contradictingSources) ? ($contradictingSources[0]["details"] ?? "Conflicting forensic or source evidence detected.") : null,
        "verification_limitations" => $verificationLimitations,
        "caveat" => "Always inspect original publisher context before trusting uncredited images on social media.",
        "source_credibility" => $sourceCredibility,
        "domain" => $primaryDomain,
        "claim_verification" => $claimSynthesis ? [
            "verdict" => $claimSynthesis["verdict"] ?? $claimVerdict,
            "trust_score" => $claimSynthesis["trust_score"] ?? null,
            "is_insufficient_evidence" => $claimSynthesis["is_insufficient_evidence"] ?? true
        ] : null,
        "search_time" => $searchTime,
        "formatted_date" => $formattedDate
    ]
], JSON_UNESCAPED_SLASHES);

$conn->close();

// =============================================================================
// IMAGE FORENSICS, PROVENANCE & SOURCE DISCOVERY HELPERS
// =============================================================================

function runLocalImageForensics($imagePath, $comparePath = "") {
    $scriptPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . "ml_engine" . DIRECTORY_SEPARATOR . "src" . DIRECTORY_SEPARATOR . "image_forensics.ps1";
    if (!file_exists($scriptPath) || !file_exists($imagePath)) {
        return ["success" => false];
    }

    $cmd = "powershell -NoProfile -ExecutionPolicy Bypass -File " . escapeshellarg($scriptPath) . " -ImagePath " . escapeshellarg($imagePath);
    if (!empty($comparePath) && file_exists($comparePath)) {
        $cmd .= " -ComparePath " . escapeshellarg($comparePath);
    }

    $out = shell_exec($cmd);
    if (!$out) return ["success" => false];

    $parsed = json_decode(trim($out), true);
    return is_array($parsed) ? $parsed : ["success" => false];
}

function inspectImageProvenanceMetadata($filePath, $rawBytes) {
    $aiSignatures = [];
    $editingSoftware = "";
    $hasCameraExif = false;
    $cameraLabel = "";
    $datetime = "";
    $description = "";

    $ex = @exif_read_data($filePath);
    if (is_array($ex)) {
        $make = trim((string)($ex["Make"] ?? ""));
        $model = trim((string)($ex["Model"] ?? ""));
        $sw = trim((string)($ex["Software"] ?? ""));
        $datetime = trim((string)($ex["DateTimeOriginal"] ?? ($ex["DateTime"] ?? "")));
        $description = trim((string)($ex["ImageDescription"] ?? ""));

        if (!empty($make) && !empty($model)) {
            $hasCameraExif = true;
            $cameraLabel = $make . " " . $model;
        }
        if (!empty($sw)) {
            foreach (["photoshop", "gimp", "picsart", "snapseed", "canva", "photopea", "pixelmator"] as $ed) {
                if (stripos($sw, $ed) !== false) $editingSoftware = $sw;
            }
            foreach (["stable diffusion", "dall-e", "midjourney", "comfyui", "automatic1111", "firefly", "dreamstudio"] as $ai) {
                if (stripos($sw, $ai) !== false) $aiSignatures[] = $sw;
            }
        }
    }

    // Check raw binary headers/XMP/PNG tEXt chunks (first 64KB + last 32KB to keep scan fast)
    $head = substr($rawBytes, 0, 65536);
    $tail = strlen($rawBytes) > 65536 ? substr($rawBytes, -32768) : "";
    $scanChunk = $head . "\n" . $tail;

    foreach (["Stable Diffusion", "AUTOMATIC1111", "ComfyUI", "Midjourney", "DALL-E", "Adobe Firefly", "DreamStudio", "c2pa"] as $sig) {
        if (stripos($scanChunk, $sig) !== false) {
            $aiSignatures[] = $sig;
        }
    }
    // Check PNG "parameters\0" diffusion prompt chunk
    if (strpos($head, "parameters\x00") !== false && (stripos($head, "Steps:") !== false || stripos($head, "Sampler:") !== false)) {
        $aiSignatures[] = "Diffusion Prompt Chunk";
    }

    return [
        "has_camera_exif" => $hasCameraExif,
        "camera_label" => $cameraLabel,
        "datetime" => $datetime,
        "description" => $description,
        "editing_software" => $editingSoftware,
        "ai_signatures" => array_values(array_unique($aiSignatures))
    ];
}

function discoverOriginalImageArchive($localImagePath, $localDhash, $queryText) {
    $cleanQ = trim(preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $queryText));
    if (empty($cleanQ)) return ["source" => null, "visual_match" => false, "hamming_distance" => null];

    $kw = extractClaimKeywords($cleanQ);
    $anchors = extractAnchorEntities($cleanQ);
    $terms = array_values(array_unique(array_merge($anchors, $kw)));
    $searchTerm = implode(' ', array_slice($terms, 0, 5));
    if (empty($searchTerm)) return ["source" => null, "visual_match" => false, "hamming_distance" => null];

    $lowerQ = strtolower($cleanQ);

    // 1. Check NASA Images & Video Library API for space/aerospace/Mars/planetary imagery
    $isSpaceTopic = (
        strpos($lowerQ, "mars") !== false || strpos($lowerQ, "nasa") !== false ||
        strpos($lowerQ, "perseverance") !== false || strpos($lowerQ, "jezero") !== false ||
        strpos($lowerQ, "octavia") !== false || strpos($lowerQ, "butler") !== false ||
        strpos($lowerQ, "moon") !== false || strpos($lowerQ, "lunar") !== false ||
        strpos($lowerQ, "webb") !== false || strpos($lowerQ, "hubble") !== false
    );

    if ($isSpaceTopic) {
        // Use clean OCR/subject query (remove hoax words like "alien", "ufo", "cnn" so original photo can be found)
        $cleanSpaceTerms = array_values(array_diff($terms, ["alien", "aliens", "ufo", "extraterrestrial", "spacecraft", "hovering", "cnn", "breaking", "news", "confirmed"]));
        $nasaQuery = implode(' ', array_slice($cleanSpaceTerms, 0, 4));
        if (!empty($nasaQuery)) {
            $nasaApiUrl = "https://images-api.nasa.gov/search?q=" . urlencode($nasaQuery) . "&media_type=image";
            $ch = curl_init($nasaApiUrl);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 5,
                CURLOPT_USERAGENT => "TruthLens/2.0",
                CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
                CURLOPT_SSL_VERIFYPEER => true
            ]);
            $res = curl_exec($ch);
            curl_close($ch);

            $json = json_decode($res, true);
            $items = $json["collection"]["items"] ?? [];
            foreach (array_slice($items, 0, 3) as $item) {
                $meta = $item["data"][0] ?? null;
                $links = $item["links"] ?? [];
                if (!$meta) continue;

                $thumbUrl = null;
                foreach ($links as $lnk) {
                    if (!empty($lnk["href"]) && ($lnk["rel"] === "preview" || $lnk["rel"] === "alternate")) {
                        $thumbUrl = $lnk["href"];
                        break;
                    }
                }

                $hamming = 64;
                if ($thumbUrl && !empty($localDhash)) {
                    $hamming = compareRemoteImageDhash($localImagePath, $thumbUrl);
                }

                // Accept if strict visual perceptual hash matches (<= 10 bits)
                if ($hamming <= 10) {
                    $nasaId = $meta["nasa_id"] ?? "";
                    $pageUrl = !empty($nasaId) ? ("https://images.nasa.gov/details/" . urlencode($nasaId)) : ($thumbUrl ?: "https://images.nasa.gov");
                    $pubDate = !empty($meta["date_created"]) ? date("d M Y", strtotime($meta["date_created"])) : "NASA Archive";
                    return [
                        "visual_match" => true,
                        "hamming_distance" => $hamming,
                        "source" => [
                            "name" => "NASA Image & Video Library (" . ($nasaId ?: "Official") . ")",
                            "domain" => "images.nasa.gov",
                            "match_percentage" => max(75, min(98, (int)round(100 - ($hamming * 1.4)))),
                            "url" => $pageUrl,
                            "published_date" => $pubDate,
                            "details" => mb_substr($meta["description_508"] ?? ($meta["description"] ?? ($meta["title"] ?? "")), 0, 220),
                            "stance" => "supports"
                        ]
                    ];
                }
            }
        }
    }

    // 2. Check Wikimedia Commons File API
    $wikiCommonsTerms = array_values(array_diff($terms, ["breaking", "news", "cnn", "synthetic", "visual"]));
    $wcQuery = implode(' ', array_slice($wikiCommonsTerms, 0, 4));
    if (!empty($wcQuery)) {
        $wcUrl = "https://commons.wikimedia.org/w/api.php?action=query&generator=search&gsrnamespace=6&gsrsearch=" . urlencode($wcQuery) . "&gsrlimit=2&prop=imageinfo&iiprop=url|extmetadata&iiurlwidth=320&format=json";
        $ch = curl_init($wcUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_USERAGENT => "TruthLens/2.0",
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_SSL_VERIFYPEER => true
        ]);
        $wcRes = curl_exec($ch);
        curl_close($ch);

        $wcJson = json_decode($wcRes, true);
        $pages = $wcJson["query"]["pages"] ?? [];
        foreach ($pages as $page) {
            $ii = $page["imageinfo"][0] ?? null;
            if (!$ii) continue;
            $thumbUrl = $ii["thumburl"] ?? ($ii["url"] ?? null);
            $descUrl = $ii["descriptionurl"] ?? ("https://commons.wikimedia.org/wiki/" . urlencode(str_replace(' ', '_', $page["title"] ?? "")));
            $hamming = ($thumbUrl && !empty($localDhash)) ? compareRemoteImageDhash($localImagePath, $thumbUrl) : 64;

            if ($hamming <= 10) {
                $descRaw = strip_tags($ii["extmetadata"]["ImageDescription"]["value"] ?? ($page["title"] ?? ""));
                return [
                    "visual_match" => true,
                    "hamming_distance" => $hamming,
                    "source" => [
                        "name" => "Wikimedia Commons (" . str_replace("File:", "", $page["title"] ?? "Archive") . ")",
                        "domain" => "commons.wikimedia.org",
                        "match_percentage" => max(75, min(98, (int)round(100 - ($hamming * 1.4)))),
                        "url" => $descUrl,
                        "published_date" => strip_tags($ii["extmetadata"]["DateTimeOriginal"]["value"] ?? "Wikimedia Archive"),
                        "details" => mb_substr(trim($descRaw), 0, 220),
                        "stance" => "supports"
                    ]
                ];
            }
        }
    }

    return ["source" => null, "visual_match" => false, "hamming_distance" => null];
}

function compareRemoteImageDhash($localPath, $remoteUrl) {
    $ch = curl_init($remoteUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 4,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERAGENT => "TruthLens/2.0",
        CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
        CURLOPT_SSL_VERIFYPEER => true
    ]);
    $bytes = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code !== 200 || empty($bytes)) return 64;

    $tmpFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "tl_cmp_" . bin2hex(random_bytes(5)) . ".jpg";
    file_put_contents($tmpFile, $bytes);
    $res = runLocalImageForensics($localPath, $tmpFile);
    @unlink($tmpFile);

    return isset($res["compare_hamming"]) && is_numeric($res["compare_hamming"]) ? (int)$res["compare_hamming"] : 64;
}

function generateImageForensicMetrics($score, $verdict, $isInsufficient, $elaRatio, $sharpness, $hasExternalSource, $mlConf = null) {
    $elaScore = max(10, min(96, (int)round(100 - max(0, $elaRatio - 1.2) * 35)));
    $clarityScore = max(10, min(96, (int)round(min(96, $sharpness * 3.5))));
    $sourceScore = $hasExternalSource ? ($score ?? 75) : 0;

    if ($isInsufficient || $score === null) {
        return [
            ["label" => "Visual Clarity", "percentage" => $clarityScore],
            ["label" => "Compression Uniformity (ELA)", "percentage" => $elaScore],
            ["label" => "Original Source Verification", "percentage" => $sourceScore],
            ["label" => "Overall Evidence Score", "percentage" => 0]
        ];
    }

    return [
        ["label" => "Visual Clarity", "percentage" => $clarityScore],
        ["label" => "Compression Uniformity (ELA)", "percentage" => $elaScore],
        ["label" => "Original Source Verification", "percentage" => $sourceScore],
        ["label" => "Overall Evidence Score", "percentage" => (int)$score]
    ];
}
?>
