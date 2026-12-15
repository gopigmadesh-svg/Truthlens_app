<?php
/**
 * Cross-Module Consistency Test across Scan News (analyze_claim.php),
 * Scan URL (analyze_url.php), and Scan Image (analyze_image.php).
 * Verifies shared universal verification logic produces consistent verdicts & Trust Scores.
 */
require_once __DIR__ . '/../config/db.php';

$baseUrl = "http://127.0.0.1/Truthlense_backened/analysis";

function postJson($url, $payload) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ["Content-Type: application/json"],
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_TIMEOUT => 45
    ]);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, json_decode((string)$res, true), $res];
}

function postImageClaim($url, $imgPath, $claimText = "") {
    $fields = ["image" => new CURLFile($imgPath, "image/png", basename($imgPath))];
    if ($claimText !== "") {
        $fields["claim"] = $claimText;
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ["Expect:"],
        CURLOPT_POSTFIELDS => $fields,
        CURLOPT_TIMEOUT => 45
    ]);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    $decoded = json_decode((string)$res, true);
    if (!is_array($decoded)) {
        echo "  [DEBUG Image HTTP=$code err=$err] raw=" . substr((string)$res, 0, 260) . "\n";
    }
    return [$code, $decoded, $res];
}

function createSyntheticClaimImage($path, $text) {
    $w = 480; $h = 240;
    // Generate textured RGB PNG directly via zlib so CLI works even without PHP GD
    $seed = crc32($text);
    $raw = "";
    for ($y = 0; $y < $h; $y++) {
        $raw .= "\x00"; // filter type 0
        for ($x = 0; $x < $w; $x++) {
            $r = (180 + (($x * 3 + $y + $seed) % 55)) & 0xFF;
            $g = (190 + (($x * 2 + $y * 3) % 50)) & 0xFF;
            $b = (200 + (($x + $y * 5) % 45)) & 0xFF;
            $raw .= chr($r) . chr($g) . chr($b);
        }
    }
    $pngChunk = function($type, $data) {
        return pack("N", strlen($data)) . $type . $data . pack("N", crc32($type . $data));
    };
    $ihdr = pack("NNCCCCC", $w, $h, 8, 2, 0, 0, 0);
    $idat = gzcompress($raw, 6);
    $png = "\x89PNG\r\n\x1a\n" . $pngChunk("IHDR", $ihdr) . $pngChunk("IDAT", $idat) . $pngChunk("IEND", "");
    file_put_contents($path, $png);
    return file_exists($path);
}

function normalizeCrossModuleVerdict($v) {
    $low = strtolower(trim((string)$v));
    if ($low === "verified / true" || $low === "verified / authentic" || $low === "true" || $low === "authentic") {
        return "Verified";
    }
    if ($low === "false" || $low === "ai-generated / synthetic" || $low === "manipulated / misleading") {
        return $low === "manipulated / misleading" ? "Misleading" : "False";
    }
    if ($low === "misleading") {
        return "Misleading";
    }
    if ($low === "needs further verification") {
        return "Needs Further Verification";
    }
    return trim((string)$v);
}

$createdIds = [];
echo "=================================================================================\n";
echo "TRUTHLENS CROSS-MODULE CONSISTENCY TEST (SCAN NEWS vs SCAN URL vs SCAN IMAGE)\n";
echo "=================================================================================\n\n";

$pairs = [
    ["expected" => "Verified / True", "claim" => "Mars has two small moons named Phobos and Deimos."],
    ["expected" => "False",           "claim" => "Sydney is the capital of Australia."],
    ["expected" => "Needs Further Verification", "claim" => "Dr. Aurelius Vanceberry won the 2024 International Quantum Origami Prize in Zurich."]
];

$imgPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "truthlens_cross_test.png";
$allMatched = true;
// Documented composite visual+claim score tolerance: analyze_image blends claim_score * 0.88 + 6 + clarity_bonus (up to 4)
$compositeScoreTolerance = 10;

foreach ($pairs as $i => $p) {
    $claim = $p["claim"];
    $exp = $p["expected"];
    $expNorm = normalizeCrossModuleVerdict($exp);
    echo "--- Pair " . ($i + 1) . ": \"{$claim}\" (Expected: {$expNorm}) ---\n";

    // 1. Scan News
    [$cNews, $jNews] = postJson($baseUrl . "/analyze_claim.php", ["text" => $claim]);
    $dNews = $jNews["data"] ?? $jNews;
    $vNews = $dNews["verdict"] ?? "ERR";
    $sNews = $dNews["trust_score"] ?? null;
    if (!empty($dNews["id"])) $createdIds[] = (int)$dNews["id"];
    elseif (!empty($dNews["scan_id"])) $createdIds[] = (int)$dNews["scan_id"];

    // 2. Scan Image (same claim attached to authentic high-res card)
    createSyntheticClaimImage($imgPath, $claim);
    [$cImg, $jImg] = postImageClaim($baseUrl . "/analyze_image.php", $imgPath, $claim);
    $dImg = $jImg["data"] ?? $jImg;
    $vImgRaw = $dImg["verdict"] ?? "ERR";
    $sImgComposite = $dImg["trust_score"] ?? null;
    $vImgClaim = $dImg["claim_verification"]["verdict"] ?? $vImgRaw;
    $sImgClaim = $dImg["claim_verification"]["trust_score"] ?? $sImgComposite;
    if (!empty($dImg["id"])) $createdIds[] = (int)$dImg["id"];
    elseif (!empty($dImg["scan_id"])) $createdIds[] = (int)$dImg["scan_id"];

    $vNewsNorm = normalizeCrossModuleVerdict($vNews);
    $vImgNorm = normalizeCrossModuleVerdict($vImgRaw);
    $vImgClaimNorm = normalizeCrossModuleVerdict($vImgClaim);

    echo "  Scan News : verdict='{$vNews}' [norm={$vNewsNorm}] score=" . ($sNews === null ? "null" : "{$sNews}%") . " (HTTP {$cNews})\n";
    echo "  Scan Image: verdict='{$vImgRaw}' [norm={$vImgNorm}] composite=" . ($sImgComposite === null ? "null" : "{$sImgComposite}%")
       . " | claim_sub=('{$vImgClaim}', " . ($sImgClaim === null ? "null" : "{$sImgClaim}%") . ") (HTTP {$cImg})\n";

    $verdictOk = ($vNewsNorm === $vImgNorm) && ($vImgClaimNorm === $expNorm) && ($vNewsNorm === $expNorm);
    $rawClaimScoreOk = ($sNews === null && $sImgClaim === null) || ($sNews !== null && $sImgClaim !== null && abs($sNews - $sImgClaim) <= 3);
    $compositeScoreOk = ($sNews === null && $sImgComposite === null) || ($sNews !== null && $sImgComposite !== null && abs($sNews - $sImgComposite) <= $compositeScoreTolerance);

    $same = $verdictOk && $rawClaimScoreOk && $compositeScoreOk;
    echo "  Consistency Check: " . ($same ? "PASS" : "FAIL")
       . " (verdict=" . ($verdictOk ? "ok" : "mismatch")
       . ", raw_score=" . ($rawClaimScoreOk ? "ok" : "diff")
       . ", composite_tol<={$compositeScoreTolerance}=" . ($compositeScoreOk ? "ok" : "diff") . ")\n\n";
    if (!$same) $allMatched = false;
}
@unlink($imgPath);

// 3. Scan URL consistency check: submit a real Wikipedia page and compare its extracted claim against Scan News
echo "--- URL vs News Consistency Check ---\n";
$testPageUrl = "https://en.wikipedia.org/wiki/Mount_Everest";
[$cUrl, $jUrl] = postJson($baseUrl . "/analyze_url.php", ["url" => $testPageUrl]);
$dUrl = $jUrl["data"] ?? $jUrl;
$vUrl = $dUrl["verdict"] ?? "ERR";
$sUrl = $dUrl["trust_score"] ?? null;
$extractedHeadline = $dUrl["page_metadata"]["title"] ?? ($dUrl["extracted_claim"] ?? "");
if (!empty($dUrl["scan_id"])) $createdIds[] = (int)$dUrl["scan_id"];
echo "  Scan URL (Mount Everest): verdict='{$vUrl}' score=" . ($sUrl === null ? "null" : "{$sUrl}%") . " (HTTP {$cUrl}) title='{$extractedHeadline}'\n";

[$cUrlBad, $jUrlBad] = postJson($baseUrl . "/analyze_url.php", ["url" => "https://nonexistent.truthlens-invalid-domain-99182.example/post"]);
$dUrlBad = $jUrlBad["data"] ?? $jUrlBad;
$vUrlBad = $dUrlBad["verdict"] ?? "ERR";
$sUrlBad = $dUrlBad["trust_score"] ?? null;
if (!empty($dUrlBad["scan_id"])) $createdIds[] = (int)$dUrlBad["scan_id"];
echo "  Scan URL (Unreachable): verdict='{$vUrlBad}' score=" . ($sUrlBad === null ? "null" : "{$sUrlBad}%") . " (HTTP {$cUrlBad})\n";

$urlOk = ($vUrl !== "ERR" && $vUrlBad === "Needs Further Verification" && $sUrlBad === null);
echo "  URL Checks: " . ($urlOk ? "PASS" : "FAIL") . "\n";

// Cleanup test rows from DB
if (!empty($createdIds) && isset($conn) && $conn) {
    $idList = implode(',', array_map('intval', $createdIds));
    @$conn->query("DELETE FROM scans WHERE id IN ($idList)");
    echo "\nCleaned up " . count($createdIds) . " test DB row(s).\n";
}
echo "\nOVERALL CROSS-MODULE CONSISTENCY: " . (($allMatched && $urlOk) ? "PASS" : "FAIL") . "\n";
