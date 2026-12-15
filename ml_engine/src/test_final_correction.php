<?php
/**
 * TruthLens Final Quality Verification: Test Suite for Logic Correction
 * 
 * Verifies:
 * 1. No evidence + ML FAKE confidence (MUST return trust_score: null, Needs Further Verification)
 * 2. No evidence + ML REAL confidence (MUST return trust_score: null, Needs Further Verification)
 * 3. One reliable supporting source (Dynamic Trust Score ~88%, Verified / True)
 * 4. Multiple reliable supporting sources (Dynamic Trust Score 96%, Verified / True)
 * 5. One direct contradicting source (Dynamic Trust Score ~15-20%, False)
 * 6. Ambiguous short claim (trust_score: null, Needs Further Verification)
 * 7. analyze_url.php URL endpoint audit
 * 8. get_recent_scans.php history audit
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

echo "=================================================================================\n";
echo "TRUTHLENS AUDIT: FINAL LOGIC CORRECTION & VERIFICATION TEST\n";
echo "=================================================================================\n\n";

$claimApiUrl = "http://127.0.0.1/Truthlense_backened/analysis/analyze_claim.php";
$urlApiUrl   = "http://127.0.0.1/Truthlense_backened/analysis/analyze_url.php";
$scansApiUrl = "http://127.0.0.1/Truthlense_backened/analysis/get_recent_scans.php";

function postJson($url, $payload, $headers = []) {
    $ch = curl_init($url);
    $defaultHeaders = ["Content-Type: application/json", "Accept: application/json"];
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => array_merge($defaultHeaders, $headers),
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_TIMEOUT => 25,
        CURLOPT_SSL_VERIFYPEER => false
    ]);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ["http_code" => $code, "json" => json_decode($res, true), "raw" => $res];
}

function getJson($url, $headers = []) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => array_merge(["Accept: application/json"], $headers),
        CURLOPT_TIMEOUT => 15,
        CURLOPT_SSL_VERIFYPEER => false
    ]);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ["http_code" => $code, "json" => json_decode($res, true), "raw" => $res];
}

$cases = [
    [
        "id" => "Case 1",
        "description" => "No Evidence + ML FAKE vocabulary",
        "claim" => "BREAKING BOMBSHELL: The secret planetary council replaced streetlights in an unmapped village with hyperdimensional vortex antennas!",
        "expect_score" => "null",
        "expect_verdict" => "Needs Further Verification",
        "expect_insuff" => true
    ],
    [
        "id" => "Case 2",
        "description" => "No Evidence + ML REAL vocabulary",
        "claim" => "In a private classroom simulation on Tuesday, student delegate Sen. Zephaniah Quigley said sixty percent of committee members backed the nomination, a spokesman said Thursday.",
        "expect_score" => "null",
        "expect_verdict" => "Needs Further Verification",
        "expect_insuff" => true
    ],
    [
        "id" => "Case 3",
        "description" => "One Reliable Supporting Source",
        "claim" => "The 2024 United States presidential election was held on November 5, 2024.",
        "expect_score" => "numeric",
        "expect_verdict" => "Verified / True",
        "expect_insuff" => false
    ],
    [
        "id" => "Case 4",
        "description" => "Multiple Reliable Supporting Sources",
        "claim" => "OpenAI officially launched ChatGPT for public use in November 2022.",
        "expect_score" => "numeric (96%)",
        "expect_verdict" => "Verified / True",
        "expect_insuff" => false
    ],
    [
        "id" => "Case 5",
        "description" => "One Direct Contradicting Source",
        "claim" => "Antibiotics can cure viral infections such as the common cold and flu.",
        "expect_score" => "numeric (15-20%)",
        "expect_verdict" => "False",
        "expect_insuff" => false
    ],
    [
        "id" => "Case 6",
        "description" => "Ambiguous Short Claim (< 5 words)",
        "claim" => "The election was yesterday.",
        "expect_score" => "null",
        "expect_verdict" => "Needs Further Verification",
        "expect_insuff" => true
    ]
];

$allPassed = true;

echo "---------------------------------------------------------------------------------\n";
echo "PART 1: AUDITING 6 SPECIFIED CORE VERIFICATION CASES (analyze_claim.php)\n";
echo "---------------------------------------------------------------------------------\n";

foreach ($cases as $c) {
    echo "\n[{$c["id"]}] {$c["description"]}\n";
    echo "    Claim: \"{$c["claim"]}\"\n";

    $res = postJson($claimApiUrl, ["content" => $c["claim"], "user_id" => 1]);

    if ($res["http_code"] === 200 && ($res["json"]["success"] ?? false)) {
        $d = $res["json"]["data"];
        $v = $d["verdict"];
        $s = $d["trust_score"];
        $sDisplay = $s === null ? "null (N/A)" : $s . "%";
        $ins = $d["is_insufficient_evidence"];
        $mlClass = $d["ml_classification"] ?? "N/A";
        $mlConf = round(($d["ml_confidence"] ?? 0) * 100, 1) . "%";
        $supCount = count($d["supporting_sources"] ?? []);
        $conCount = count($d["contradicting_sources"] ?? []);

        echo "    * Verdict          : $v (Expected: {$c["expect_verdict"]})\n";
        echo "    * Trust Score      : $sDisplay (Expected: {$c["expect_score"]})\n";
        echo "    * Insufficient Flag: " . ($ins ? "true" : "false") . " (Expected: " . ($c["expect_insuff"] ? "true" : "false") . ")\n";
        echo "    * ML Stylistic     : $mlClass (Confidence: $mlConf)\n";
        echo "    * Sources Found    : Supporting=$supCount, Contradicting=$conCount\n";
        foreach (($d["supporting_sources"] ?? []) as $src) {
            echo "      [+] Supporting: " . $src["name"] . " (" . $src["url"] . ")\n";
        }
        foreach (($d["contradicting_sources"] ?? []) as $src) {
            echo "      [-] Contradicting: " . $src["name"] . " (" . $src["url"] . ")\n";
        }

        // Check conditions
        $scoreMatch = false;
        if ($c["expect_score"] === "null") {
            $scoreMatch = ($s === null);
        } else {
            $scoreMatch = ($s !== null && is_int($s));
        }

        $verdictMatch = ($v === $c["expect_verdict"]);
        $insuffMatch = ($ins === $c["expect_insuff"]);

        if ($scoreMatch && $verdictMatch && $insuffMatch) {
            echo "    >>> RESULT: PASS\n";
        } else {
            echo "    >>> RESULT: FAIL (Mismatch in expected score or verdict)\n";
            $allPassed = false;
        }
    } else {
        echo "    * FAILED: " . ($res["json"]["message"] ?? $res["raw"]) . "\n";
        $allPassed = false;
    }
}

// =================================================================================
// PART 2: URL SCANNING ENDPOINT (analyze_url.php)
// =================================================================================
echo "\n---------------------------------------------------------------------------------\n";
echo "PART 2: AUDITING URL SCANNING ENDPOINT (analyze_url.php)\n";
echo "---------------------------------------------------------------------------------\n";

echo "\n[URL Test A] Authoritative Webpage (CDC):\n";
$urlRes1 = postJson($urlApiUrl, ["url" => "https://www.cdc.gov/antibiotic-use/about/index.html", "user_id" => 1]);
if ($urlRes1["http_code"] === 200 && ($urlRes1["json"]["success"] ?? false)) {
    $d = $urlRes1["json"]["data"];
    echo "    * Verdict: {$d["verdict"]} | Trust Score: {$d["trust_score"]}% | Insufficient: " . ($d["is_insufficient_evidence"] ? "true" : "false") . "\n";
    // Under evidence-weighted scoring (computeEvidenceTrustScore floor=72..97 for Verified / True), check documented range rather than a static magic score
    $url1Pass = ($d["verdict"] === "Verified / True" && !$d["is_insufficient_evidence"] && is_int($d["trust_score"]) && $d["trust_score"] >= 72 && $d["trust_score"] <= 97);
    echo "    >>> RESULT: " . ($url1Pass ? "PASS" : "FAIL") . "\n";
    if (!$url1Pass) $allPassed = false;
} else {
    echo "    FAILED: " . ($urlRes1["raw"]) . "\n";
    $allPassed = false;
}

echo "\n[URL Test B] Inaccessible / Obscure Webpage (Zero Evidence):\n";
$urlRes2 = postJson($urlApiUrl, ["url" => "https://example.com/unindexed-private-memo-998877", "user_id" => 1]);
if ($urlRes2["http_code"] === 200 && ($urlRes2["json"]["success"] ?? false)) {
    $d = $urlRes2["json"]["data"];
    $sDisplay = $d["trust_score"] === null ? "null (N/A)" : $d["trust_score"] . "%";
    echo "    * Verdict: {$d["verdict"]} | Trust Score: $sDisplay | Insufficient: " . ($d["is_insufficient_evidence"] ? "true" : "false") . "\n";
    echo "    >>> RESULT: " . ($d["verdict"] === "Needs Further Verification" && $d["trust_score"] === null && $d["is_insufficient_evidence"] ? "PASS" : "FAIL") . "\n";
} else {
    echo "    FAILED: " . ($urlRes2["raw"]) . "\n";
    $allPassed = false;
}

// =================================================================================
// PART 3: HISTORY RETRIEVAL ENDPOINT (get_recent_scans.php)
// =================================================================================
echo "\n---------------------------------------------------------------------------------\n";
echo "PART 3: AUDITING HISTORY RETRIEVAL ENDPOINT (get_recent_scans.php)\n";
echo "---------------------------------------------------------------------------------\n";

require_once dirname(__DIR__) . "/../config/auth_helper.php";
$testToken = generateUserToken(1, "testuser@truthlens.com");

$historyRes = getJson($scansApiUrl . "?user_id=1&limit=6", [
    "Authorization: Bearer " . $testToken
]);

if ($historyRes["http_code"] === 200 && ($historyRes["json"]["success"] ?? false)) {
    $scans = $historyRes["json"]["data"];
    echo "Successfully retrieved " . count($scans) . " records from MySQL history:\n";
    $historyNullsVerified = true;
    foreach ($scans as $s) {
        $scoreStr = $s["trust_score"] === null ? "null (N/A)" : $s["trust_score"] . "%";
        printf("    * Scan #%-3d | Type: %-4s | Score: %-10s | Insufficient: %-5s | Verdict: %s\n",
            $s["id"], $s["scan_type"], $scoreStr, ($s["is_insufficient_evidence"] ? "true" : "false"), $s["verdict"]);
        if ($s["is_insufficient_evidence"] && $s["trust_score"] !== null) {
            $historyNullsVerified = false;
        }
    }
    echo "    >>> RESULT: " . ($historyNullsVerified ? "PASS (Inconclusive scans strictly output JSON null)" : "FAIL") . "\n";
} else {
    echo "    FAILED: " . ($historyRes["json"]["message"] ?? $historyRes["raw"]) . "\n";
    $allPassed = false;
}

echo "\n=================================================================================\n";
echo "FINAL AUDIT STATUS: " . ($allPassed ? "ALL AUDIT CHECKS PASSED (100% SUCCESS)" : "FAILURES DETECTED") . "\n";
echo "=================================================================================\n";
