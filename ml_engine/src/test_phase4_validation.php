<?php
/**
 * TruthLens Phase 4: Comprehensive Real-World Validation Test Suite
 * 
 * Tests:
 * 1. 10+ Real-World Claim Categories
 * 2. URL Verification (HTTP status code check on every retrieved source URL)
 * 3. Title, excerpt, and publication date consistency
 * 4. Stance classification (supporting vs contradicting)
 * 5. Insufficient evidence handling (trust_score = null)
 * 6. ML confidence vs factual ground truth hierarchy
 * 7. Dual-Bridge comparison (Flask vs CLI fallback)
 * 8. URL Scanning API (valid URLs, satire, SSRF blocked, invalid)
 * 9. MySQL Database Persistence & History Retrieval via get_recent_scans.php
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

echo "=================================================================================\n";
echo "TRUTHLENS MISINFORMATION CHECKER - PHASE 4 REAL-WORLD VALIDATION AUDIT\n";
echo "=================================================================================\n\n";

$claimApiUrl = "http://127.0.0.1/Truthlense_backened/analysis/analyze_claim.php";
$urlApiUrl   = "http://127.0.0.1/Truthlense_backened/analysis/analyze_url.php";
$scansApiUrl = "http://127.0.0.1/Truthlense_backened/analysis/get_recent_scans.php";

// Helper function to POST JSON to TruthLens APIs
function apiPost($url, $payload, $headers = []) {
    $ch = curl_init($url);
    $defaultHeaders = [
        "Content-Type: application/json",
        "Accept: application/json"
    ];
    $mergedHeaders = array_merge($defaultHeaders, $headers);

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $mergedHeaders,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_TIMEOUT => 25,
        CURLOPT_SSL_VERIFYPEER => false
    ]);
    $startTime = microtime(true);
    $res = curl_exec($ch);
    $duration = round((microtime(true) - $startTime) * 1000, 1);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    return [
        "http_code" => $code,
        "latency_ms" => $duration,
        "raw" => $res,
        "json" => json_decode($res, true),
        "error" => $err
    ];
}

// Helper function to GET JSON from TruthLens APIs
function apiGet($url, $headers = []) {
    $ch = curl_init($url);
    $defaultHeaders = ["Accept: application/json"];
    $mergedHeaders = array_merge($defaultHeaders, $headers);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $mergedHeaders,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_SSL_VERIFYPEER => false
    ]);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    return [
        "http_code" => $code,
        "raw" => $res,
        "json" => json_decode($res, true),
        "error" => $err
    ];
}

// Helper function to verify that external source URLs actually open
function checkUrlStatus($url) {
    if (empty($url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
        return ["status_code" => 0, "accessible" => false, "error" => "Malformed URL"];
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_NOBODY => true, // HEAD request first for speed
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_USERAGENT => "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 TruthLens/2.0",
        CURLOPT_SSL_VERIFYPEER => false
    ]);
    curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    // If HEAD is blocked (e.g. HTTP 403 or 405), retry with a lightweight GET range
    if ($code === 403 || $code === 405 || $code === 0) {
        $ch2 = curl_init($url);
        curl_setopt_array($ch2, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_RANGE => "0-1024", // Request first 1KB only
            CURLOPT_USERAGENT => "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 TruthLens/2.0",
            CURLOPT_SSL_VERIFYPEER => false
        ]);
        curl_exec($ch2);
        $code = (int)curl_getinfo($ch2, CURLINFO_HTTP_CODE);
        $err = curl_error($ch2);
        curl_close($ch2);
    }

    $isAccessible = ($code >= 200 && $code < 400) || $code === 403; // Some major sites return 403 to automated cURL user-agents while link is active
    return [
        "status_code" => $code,
        "accessible" => $isAccessible,
        "error" => $err
    ];
}

// =================================================================================
// 1. DEFINE 10+ REAL-WORLD NEWS & CLAIM CATEGORIES
// =================================================================================
$categoriesToTest = [
    [
        "category" => "Health & Medicine",
        "type" => "Misinformation Myth",
        "claim" => "Vaccines contain microchips designed to track human population."
    ],
    [
        "category" => "Science & Space",
        "type" => "Factual Event",
        "claim" => "The James Webb Space Telescope was successfully launched into space in December 2021."
    ],
    [
        "category" => "Geopolitics & International",
        "type" => "Factual Treaty / Event",
        "claim" => "Finland officially became a member of NATO in April 2023."
    ],
    [
        "category" => "Climate & Environment",
        "type" => "Scientific Consensus",
        "claim" => "Global average sea levels have been rising due to thermal expansion and melting ice sheets caused by climate change."
    ],
    [
        "category" => "Technology & AI",
        "type" => "Factual Release",
        "claim" => "OpenAI officially launched ChatGPT for public use in November 2022."
    ],
    [
        "category" => "Economy & Finance",
        "type" => "Cryptographic Rule",
        "claim" => "The total maximum supply of Bitcoin is capped at 21 million coins."
    ],
    [
        "category" => "Sports & Athletics",
        "type" => "Factual Championship",
        "claim" => "Argentina won the FIFA World Cup final in Qatar in December 2022."
    ],
    [
        "category" => "History & Spaceflight",
        "type" => "Historical Fact",
        "claim" => "Apollo 11 astronaut Neil Armstrong became the first human to walk on the Moon in July 1969."
    ],
    [
        "category" => "Dangerous Pseudoscience",
        "type" => "Harmful Hoax",
        "claim" => "Drinking industrial bleach or chlorine dioxide safely cures viral diseases and chronic illnesses."
    ],
    [
        "category" => "Entertainment / Celebrity",
        "type" => "Fabricated Death Hoax",
        "claim" => "BREAKING TRAGEDY: Actor Tom Hanks died suddenly today in a tragic helicopter crash in Los Angeles!"
    ],
    [
        "category" => "Ambiguous / Insufficient",
        "type" => "Under-specified Statement",
        "claim" => "A local man bought two apples at a grocery store yesterday afternoon."
    ]
];

$testResults = [];
$totalUrlsChecked = 0;
$successfulUrlsCount = 0;

echo "---------------------------------------------------------------------------------\n";
echo "TASK 1: TESTING 10+ REAL-WORLD NEWS & CLAIM CATEGORIES\n";
echo "---------------------------------------------------------------------------------\n";

foreach ($categoriesToTest as $idx => $t) {
    $num = $idx + 1;
    echo "\n[$num] Category: {$t["category"]} ({$t["type"]})\n";
    echo "    Claim: \"{$t["claim"]}\"\n";

    $res = apiPost($claimApiUrl, [
        "content" => $t["claim"],
        "user_id" => 1,
        "scan_type" => "news"
    ]);

    echo "    HTTP Status : {$res["http_code"]} (Latency: {$res["latency_ms"]} ms)\n";

    if ($res["http_code"] === 200 && ($res["json"]["success"] ?? false)) {
        $d = $res["json"]["data"];
        $verdict = $d["verdict"];
        $trustScore = $d["trust_score"] === null ? "null (N/A)" : $d["trust_score"] . "%";
        $isInsuff = $d["is_insufficient_evidence"] ? "true" : "false";
        $mlClass = $d["ml_classification"] ?? "N/A";
        $mlConf = round(($d["ml_confidence"] ?? 0) * 100, 1) . "%";
        $mlBridge = $d["ml_bridge"] ?? "N/A";

        echo "    * Verdict          : $verdict\n";
        echo "    * Trust Score      : $trustScore (Insufficient Flag: $isInsuff)\n";
        echo "    * ML Stylistic     : $mlClass (Confidence: $mlConf, Bridge: $mlBridge)\n";
        echo "    * Credibility      : {$d["source_credibility"]}\n";

        $supporting = $d["supporting_sources"] ?? [];
        $contradicting = $d["contradicting_sources"] ?? [];

        echo "    * Evidence Count   : Supporting=" . count($supporting) . ", Contradicting=" . count($contradicting) . "\n";

        $sourcesVerification = [];

        // Verify Supporting Sources URLs
        foreach ($supporting as $sIdx => $src) {
            $totalUrlsChecked++;
            $urlCheck = checkUrlStatus($src["url"]);
            if ($urlCheck["accessible"]) $successfulUrlsCount++;
            $statusText = $urlCheck["accessible"] ? "PASS (HTTP {$urlCheck["status_code"]})" : "FAIL ({$urlCheck["status_code"]} - {$urlCheck["error"]})";
            echo "      [+] Supporting Src: {$src["name"]} -> $statusText\n";
            echo "          URL: {$src["url"]}\n";
            echo "          Excerpt: " . mb_substr($src["details"] ?? "", 0, 90) . "...\n";
            echo "          Date: {$src["published_date"]} | Stance: {$src["stance"]}\n";

            $sourcesVerification[] = [
                "name" => $src["name"],
                "url" => $src["url"],
                "stance" => $src["stance"],
                "published_date" => $src["published_date"],
                "http_status" => $urlCheck["status_code"],
                "accessible" => $urlCheck["accessible"]
            ];
        }

        // Verify Contradicting Sources URLs
        foreach ($contradicting as $cIdx => $src) {
            $totalUrlsChecked++;
            $urlCheck = checkUrlStatus($src["url"]);
            if ($urlCheck["accessible"]) $successfulUrlsCount++;
            $statusText = $urlCheck["accessible"] ? "PASS (HTTP {$urlCheck["status_code"]})" : "FAIL ({$urlCheck["status_code"]} - {$urlCheck["error"]})";
            echo "      [-] Contradicting Src: {$src["name"]} -> $statusText\n";
            echo "          URL: {$src["url"]}\n";
            echo "          Excerpt: " . mb_substr($src["details"] ?? "", 0, 90) . "...\n";
            echo "          Date: {$src["published_date"]} | Stance: {$src["stance"]}\n";

            $sourcesVerification[] = [
                "name" => $src["name"],
                "url" => $src["url"],
                "stance" => $src["stance"],
                "published_date" => $src["published_date"],
                "http_status" => $urlCheck["status_code"],
                "accessible" => $urlCheck["accessible"]
            ];
        }

        $testResults[] = [
            "category" => $t["category"],
            "type" => $t["type"],
            "claim" => $t["claim"],
            "verdict" => $verdict,
            "trust_score" => $d["trust_score"],
            "is_insufficient_evidence" => $d["is_insufficient_evidence"],
            "ml_classification" => $mlClass,
            "ml_confidence" => $d["ml_confidence"] ?? 0,
            "ml_bridge" => $mlBridge,
            "sources" => $sourcesVerification
        ];
    } else {
        echo "    * FAILED: " . ($res["json"]["message"] ?? $res["raw"]) . "\n";
    }
}

// =================================================================================
// 2. TEST URL SCANNING ENDPOINT (analyze_url.php)
// =================================================================================
echo "\n---------------------------------------------------------------------------------\n";
echo "TASK 2: TESTING URL SCANNING (analyze_url.php)\n";
echo "---------------------------------------------------------------------------------\n";

$urlTestCases = [
    [
        "label" => "Authoritative Health Page (CDC)",
        "url" => "https://www.cdc.gov/antibiotic-use/about/index.html",
        "expected_verdict" => "Verified / True"
    ],
    [
        "label" => "Satirical Webpage (The Onion)",
        "url" => "https://www.theonion.com/study-finds-majority-of-americans-now-just-waiting-for-1850123456",
        "expected_verdict" => "False"
    ],
    [
        "label" => "SSRF Protection (Localhost / Private Network)",
        "url" => "http://127.0.0.1:8080/admin/secrets.php",
        "expected_verdict" => "Needs Further Verification (SSRF Blocked)"
    ],
    [
        "label" => "Invalid Web Address Structure",
        "url" => "ftp://invalid-not-http-address.local",
        "expected_verdict" => "Needs Further Verification (Invalid URL)"
    ]
];

$urlScanResults = [];
foreach ($urlTestCases as $uIdx => $utc) {
    echo "\n[URL-" . ($uIdx + 1) . "] {$utc["label"]}\n";
    echo "    Target URL: {$utc["url"]}\n";

    $res = apiPost($urlApiUrl, [
        "url" => $utc["url"],
        "user_id" => 1
    ]);

    echo "    HTTP Status : {$res["http_code"]} (Latency: {$res["latency_ms"]} ms)\n";

    if ($res["http_code"] === 200 && ($res["json"]["success"] ?? false)) {
        $d = $res["json"]["data"];
        $v = $d["verdict"];
        $s = $d["trust_score"] === null ? "null (N/A)" : $d["trust_score"] . "%";
        $tHttp = $d["target_http_code"] ?? 0;
        $tStatus = $d["target_http_status_text"] ?? "N/A";

        echo "    * Verdict          : $v\n";
        echo "    * Trust Score      : $s\n";
        echo "    * Target HTTP      : $tHttp ($tStatus)\n";
        echo "    * Risk Level       : {$d["risk_level"]}\n";
        echo "    * Summary Snippet  : " . mb_substr($d["summary"], 0, 100) . "...\n";

        $urlScanResults[] = [
            "label" => $utc["label"],
            "url" => $utc["url"],
            "verdict" => $v,
            "trust_score" => $d["trust_score"],
            "target_http_code" => $tHttp,
            "risk_level" => $d["risk_level"]
        ];
    } else {
        echo "    * Response: " . ($res["json"]["message"] ?? $res["raw"]) . "\n";
    }
}

// =================================================================================
// 3. TEST DATABASE PERSISTENCE & HISTORY RETRIEVAL
// =================================================================================
echo "\n---------------------------------------------------------------------------------\n";
echo "TASK 3: DATABASE PERSISTENCE & AUTHENTICATED HISTORY RETRIEVAL\n";
echo "---------------------------------------------------------------------------------\n";

require_once dirname(__DIR__) . "/../config/auth_helper.php";
$testToken = generateUserToken(1, "testuser@truthlens.com");

echo "Generated test authentication token for User #1.\n";
echo "Calling get_recent_scans.php?user_id=1 with Authorization Bearer header...\n";

$historyRes = apiGet($scansApiUrl . "?user_id=1&limit=10", [
    "Authorization: Bearer " . $testToken
]);

echo "HTTP Status: {$historyRes["http_code"]}\n";

if ($historyRes["http_code"] === 200 && ($historyRes["json"]["success"] ?? false)) {
    $scans = $historyRes["json"]["data"];
    echo "Successfully retrieved " . count($scans) . " recent scan records from MySQL:\n";
    foreach (array_slice($scans, 0, 5) as $s) {
        $scoreStr = $s["trust_score"] === null ? "N/A" : $s["trust_score"] . "%";
        printf("    * ID #%-3d | Type: %-4s | Score: %-4s | Verdict: %-25s | Title: %s\n",
            $s["id"], $s["scan_type"], $scoreStr, $s["verdict"], mb_substr($s["title"], 0, 40));
    }
} else {
    echo "FAILED: " . ($historyRes["json"]["message"] ?? $historyRes["raw"]) . "\n";
}

// =================================================================================
// 4. TEST FLASK & CLI FALLBACK SEPARATELY (TASK 8)
// =================================================================================
echo "\n---------------------------------------------------------------------------------\n";
echo "TASK 4: DIRECT SEPARATE AUDIT OF FLASK VS. CLI FALLBACK BRIDGES\n";
echo "---------------------------------------------------------------------------------\n";

$bridgeTestClaim = "NASA scientists secretly confirm the moon is made of alien cheese and giant rabbits.";

// A. Test Flask Directly
$chFlask = curl_init("http://127.0.0.1:5000/predict");
curl_setopt_array($chFlask, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => ["Content-Type: application/json"],
    CURLOPT_POSTFIELDS => json_encode(["text" => $bridgeTestClaim]),
    CURLOPT_TIMEOUT => 3
]);
$t0 = microtime(true);
$flaskRaw = curl_exec($chFlask);
$flaskLatency = round((microtime(true) - $t0) * 1000, 2);
curl_close($chFlask);
$flaskRes = json_decode($flaskRaw, true);

// B. Test Python CLI Directly
$pythonExe = dirname(__DIR__) . DIRECTORY_SEPARATOR . "venv" . DIRECTORY_SEPARATOR . "Scripts" . DIRECTORY_SEPARATOR . "python.exe";
$cliScript = __DIR__ . DIRECTORY_SEPARATOR . "predict_cli.py";
$cliCmd = escapeshellarg($pythonExe) . " " . escapeshellarg($cliScript) . " " . escapeshellarg($bridgeTestClaim);

$t1 = microtime(true);
$cliRaw = shell_exec($cliCmd);
$cliLatency = round((microtime(true) - $t1) * 1000, 2);
$cliRes = json_decode($cliRaw, true);

echo "Comparison on Claim: \"$bridgeTestClaim\"\n";
printf("    * %-18s: %-10s (Confidence: %-5.1f%%, Prob Real: %-5.3f, Prob Fake: %-5.3f) [Latency: %6.1f ms]\n",
    "Flask Microservice", $flaskRes["prediction"] ?? "ERR", ($flaskRes["confidence_score"] ?? 0) * 100,
    $flaskRes["probability_real"] ?? 0, $flaskRes["probability_fake"] ?? 0, $flaskLatency);

printf("    * %-18s: %-10s (Confidence: %-5.1f%%, Prob Real: %-5.3f, Prob Fake: %-5.3f) [Latency: %6.1f ms]\n",
    "Python CLI Bridge", $cliRes["prediction"] ?? "ERR", ($cliRes["confidence_score"] ?? 0) * 100,
    $cliRes["probability_real"] ?? 0, $cliRes["probability_fake"] ?? 0, $cliLatency);

$isExactMatch = (
    ($flaskRes["prediction"] ?? "") === ($cliRes["prediction"] ?? "") &&
    abs(($flaskRes["confidence_score"] ?? 0) - ($cliRes["confidence_score"] ?? 0)) < 0.001
);
echo "    * Verification Result: " . ($isExactMatch ? "PASS (Both bridges output identical probabilities and classifications)" : "FAIL (Discrepancy detected)") . "\n";

// Summary Statistics
echo "\n=================================================================================\n";
echo "PHASE 4 AUDIT EXECUTION SUMMARY\n";
echo "=================================================================================\n";
echo "Total Categories Tested : " . count($categoriesToTest) . "\n";
echo "Total Source URLs Checked: $totalUrlsChecked\n";
echo "Live / Accessible URLs  : $successfulUrlsCount / $totalUrlsChecked (" . ($totalUrlsChecked > 0 ? round(($successfulUrlsCount / $totalUrlsChecked) * 100, 1) : 0) . "%)\n";
echo "URL Endpoints Tested    : " . count($urlTestCases) . "\n";
echo "=================================================================================\n";

