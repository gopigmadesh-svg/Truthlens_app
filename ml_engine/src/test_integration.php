<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');

echo "=======================================================================\n";
echo "TRUTHLENS PHASE 3: ML & EVIDENCE ENGINE COMPREHENSIVE INTEGRATION AUDIT\n";
echo "=======================================================================\n\n";

$apiUrl = "http://127.0.0.1/Truthlense_backened/analysis/analyze_claim.php";

function postClaim($url, $payload) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            "Content-Type: application/json",
            "Accept: application/json"
        ],
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_TIMEOUT => 25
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

$testClaims = [
    [
        "name" => "Claim 1: Factual ISRO Space Mission",
        "content" => "Chandrayaan-3 landed near the Moon's south polar region on 23 August 2023.",
        "expected_verdict" => "Verified / True",
        "expected_score_type" => "Numeric (> 80)"
    ],
    [
        "name" => "Claim 2: Medical Antibiotic Misconception",
        "content" => "Antibiotics can cure viral infections such as the common cold and flu.",
        "expected_verdict" => "False",
        "expected_score_type" => "Numeric (< 25)"
    ],
    [
        "name" => "Claim 3: Fabricated Lunar Alien Hoax",
        "content" => "SHOCKING BOMBSHELL: NASA scientists secretly confirm that the Moon is made of alien cheese and inhabited by giant talking rabbits who communicate via radio waves!",
        "expected_verdict" => "False / Misleading",
        "expected_score_type" => "Numeric (< 25)"
    ],
    [
        "name" => "Claim 4: Ambiguous Short Statement",
        "content" => "The election was yesterday.",
        "expected_verdict" => "Needs Further Verification",
        "expected_score_type" => "null (N/A)"
    ]
];

// -----------------------------------------------------------------------------
// PART 1: TEST WITH FLASK RUNNING (Primary Bridge: flask)
// -----------------------------------------------------------------------------
echo "-----------------------------------------------------------------------\n";
echo "PART 1: TESTING WITH FLASK ACTIVE (http://127.0.0.1:5000)\n";
echo "-----------------------------------------------------------------------\n";

foreach ($testClaims as $idx => $tc) {
    echo "\n[" . ($idx + 1) . "] Testing " . $tc["name"] . "\n";
    echo "    Claim: \"" . $tc["content"] . "\"\n";
    
    $resp = postClaim($apiUrl, ["content" => $tc["content"], "user_id" => 1, "scan_type" => "news"]);
    echo "    HTTP Code: " . $resp["http_code"] . "\n";
    
    if ($resp["http_code"] === 200 && ($resp["json"]["success"] ?? false)) {
        $d = $resp["json"]["data"];
        echo "    * Scan ID         : " . $d["id"] . "\n";
        echo "    * Verdict         : " . $d["verdict"] . " (Expected: " . $tc["expected_verdict"] . ")\n";
        echo "    * Trust Score     : " . ($d["trust_score"] === null ? "N/A (null)" : $d["trust_score"] . "%") . "\n";
        echo "    * Insufficient Flag: " . ($d["is_insufficient_evidence"] ? "true" : "false") . "\n";
        echo "    * ML Class        : " . ($d["ml_classification"] ?? "N/A") . " (Confidence: " . round(($d["ml_confidence"] ?? 0) * 100, 1) . "%)\n";
        echo "    * ML Bridge Used  : " . ($d["ml_bridge"] ?? "N/A") . "\n";
        echo "    * Sources Count   : Supporting=" . count($d["supporting_sources"]) . ", Contradicting=" . count($d["contradicting_sources"]) . "\n";
        if (!empty($d["supporting_sources"])) {
            echo "    * Top Support Src : " . $d["supporting_sources"][0]["name"] . " (" . $d["supporting_sources"][0]["url"] . ")\n";
        }
        if (!empty($d["contradicting_sources"])) {
            echo "    * Top Contradict  : " . $d["contradicting_sources"][0]["name"] . " (" . $d["contradicting_sources"][0]["url"] . ")\n";
        }
        echo "    * Summary Snippet : " . mb_substr($d["summary"], 0, 140) . "...\n";
    } else {
        echo "    * FAILED: " . ($resp["json"]["message"] ?? $resp["raw"]) . "\n";
    }
}

// -----------------------------------------------------------------------------
// PART 2: TEST INVALID / EMPTY INPUTS
// -----------------------------------------------------------------------------
echo "\n-----------------------------------------------------------------------\n";
echo "PART 2: TESTING EDGE CASES & INVALID INPUTS\n";
echo "-----------------------------------------------------------------------\n";

echo "\n[Test A] Empty Content Input:\n";
$emptyResp = postClaim($apiUrl, ["content" => "   ", "user_id" => 1]);
echo "    HTTP Code: " . $emptyResp["http_code"] . "\n";
echo "    Response : " . $emptyResp["raw"] . "\n";

echo "\n[Test B] Missing Content Field:\n";
$missingResp = postClaim($apiUrl, ["user_id" => 1]);
echo "    HTTP Code: " . $missingResp["http_code"] . "\n";
echo "    Response : " . $missingResp["raw"] . "\n";

// -----------------------------------------------------------------------------
// PART 3: VERIFY DATABASE PERSISTENCE IN MySQL
// -----------------------------------------------------------------------------
echo "\n-----------------------------------------------------------------------\n";
echo "PART 3: VERIFYING MySQL DATABASE PERSISTENCE\n";
echo "-----------------------------------------------------------------------\n";

$db = new mysqli("localhost", "root", "", "truthlense");
if (!$db->connect_error) {
    $q = $db->query("SELECT id, user_id, title, trust_score, verdict, scan_type, created_at FROM scans ORDER BY id DESC LIMIT 4");
    while ($row = $q->fetch_assoc()) {
        printf("    Record #%d | User: %s | Score: %-3d | Verdict: %-25s | Time: %s\n", 
            $row["id"], $row["user_id"] ?? "null", $row["trust_score"], $row["verdict"], $row["created_at"]);
    }
    $db->close();
} else {
    echo "    Database connection error: " . $db->connect_error . "\n";
}

echo "\n=======================================================================\n";
echo "INTEGRATION TEST RUN COMPLETED\n";
echo "=======================================================================\n";

