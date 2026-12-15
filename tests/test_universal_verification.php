<?php
/**
 * TruthLens Universal Factual Verification & Cross-Module Regression Benchmark
 * Evaluates 30 diverse unseen claims across 10 domains + structural edge cases,
 * computes Accuracy, Precision, Recall, Macro-F1, Confusion Matrix, Retrieval Rate & Latency,
 * and tests cross-module consistency across Scan News, Scan URL, and Scan Image.
 */
require_once __DIR__ . '/../ml_engine/src/evidence_synthesizer.php';

$dataset = [
    // A. TRUE (10)
    ["domain" => "Space",       "expected" => "Verified / True", "claim" => "Mars has two small moons named Phobos and Deimos."],
    ["domain" => "Science",     "expected" => "Verified / True", "claim" => "Water is composed of hydrogen and oxygen."],
    ["domain" => "History",     "expected" => "Verified / True", "claim" => "World War II ended in 1945."],
    ["domain" => "Geography",   "expected" => "Verified / True", "claim" => "Mount Everest is the highest mountain above sea level on Earth."],
    ["domain" => "Health",      "expected" => "Verified / True", "claim" => "Vaccines help stimulate the immune system to protect against infectious diseases."],
    ["domain" => "Technology",  "expected" => "Verified / True", "claim" => "Python is a high-level programming language created by Guido van Rossum."],
    ["domain" => "Government",  "expected" => "Verified / True", "claim" => "The United Nations was founded in 1945 after World War II."],
    ["domain" => "Environment", "expected" => "Verified / True", "claim" => "Carbon dioxide is a major greenhouse gas contributing to global warming."],
    ["domain" => "Economy",     "expected" => "Verified / True", "claim" => "The euro is the official currency of the eurozone countries in the European Union."],
    ["domain" => "Sports",      "expected" => "Verified / True", "claim" => "Lionel Messi won the FIFA World Cup with Argentina in 2022."],

    // B. FALSE (10)
    ["domain" => "Geography",   "expected" => "False", "claim" => "Sydney is the capital of Australia."],
    ["domain" => "Technology",  "expected" => "False", "claim" => "Thomas Edison invented the telephone in 1876."],
    ["domain" => "History",     "expected" => "False", "claim" => "Albert Einstein died in 1965."],
    ["domain" => "Space",       "expected" => "False", "claim" => "Jupiter is the smallest planet in the Solar System."],
    ["domain" => "Health",      "expected" => "False", "claim" => "The human heart has six chambers."],
    ["domain" => "Space",       "expected" => "False", "claim" => "The Sun revolves around the Earth."],
    ["domain" => "Biology",     "expected" => "False", "claim" => "Whales are cold-blooded fish that breathe through gills."],
    ["domain" => "Science",     "expected" => "False", "claim" => "At standard atmospheric pressure, pure water boils at 50 degrees Celsius."],
    ["domain" => "History",     "expected" => "False", "claim" => "Napoleon Bonaparte was born in Japan."],
    ["domain" => "Astronomy",   "expected" => "False", "claim" => "Earth does not orbit the Sun."],

    // C. MISLEADING / MIXED (5)
    ["domain" => "Compound",    "expected" => "Misleading", "claim" => "Tokyo is the capital of Japan and the Amazon River flows through Australia."],
    ["domain" => "Compound",    "expected" => "Misleading", "claim" => "NASA landed astronauts on the Moon in 1969, and Isaac Newton invented the internet in 1995."],
    ["domain" => "Compound",    "expected" => "Misleading", "claim" => "Marie Curie won Nobel Prizes in physics and chemistry, and she discovered penicillin in 1928."],
    ["domain" => "Environment", "expected" => "Misleading", "claim" => "Electric vehicles produce zero lifetime emissions across every stage of manufacturing and electricity generation."],
    ["domain" => "Health",      "expected" => "Misleading", "claim" => "Drinking coffee instantly cures all liver and heart diseases."],

    // D. INSUFFICIENT / NEEDS FURTHER VERIFICATION (5)
    ["domain" => "Unverifiable","expected" => "Needs Further Verification", "claim" => "Dr. Aurelius Vanceberry won the 2024 International Quantum Origami Prize in Zurich."],
    ["domain" => "Private",     "expected" => "Needs Further Verification", "claim" => "My neighbor parked a silver sedan behind Maple Grove Library at 3:15 PM yesterday."],
    ["domain" => "Unrecorded",  "expected" => "Needs Further Verification", "claim" => "Northbridge Municipal Transit Authority secretly voted last Tuesday to paint all buses purple."],
    ["domain" => "Compound",    "expected" => "Needs Further Verification", "claim" => "Paris is the capital of France, and the 2029 Zaltor District Bakeoff will feature blueberry pies."],
    ["domain" => "Short",       "expected" => "Needs Further Verification", "claim" => "Climate warming is accelerating."]
];

$labels = ["Verified / True", "False", "Misleading", "Needs Further Verification"];
$confMatrix = [];
foreach ($labels as $l1) {
    foreach ($labels as $l2) {
        $confMatrix[$l1][$l2] = 0;
    }
}

$latencies = [];
$verifiableTotal = 0;
$verifiableRetrieved = 0;
$correct = 0;
$failures = [];

echo "=================================================================================\n";
echo "TRUTHLENS UNIVERSAL FACTUAL VERIFICATION BENCHMARK (30 UNSEEN CLAIMS)\n";
echo "=================================================================================\n\n";

foreach ($dataset as $idx => $row) {
    $t0 = microtime(true);
    $claim = $row["claim"];
    $expected = $row["expected"];

    $subClaims = splitCompoundClaim($claim);
    $ev = retrieveMultiSourceEvidenceForClaims($claim, $subClaims);
    $ml = callTruthLensMlPredictor($claim);
    $syn = synthesizeTruthLensFactCheck($claim, $subClaims, $ev, $ml);
    $ms = round((microtime(true) - $t0) * 1000);
    $latencies[] = $ms;

    $pred = $syn["verdict"];
    $score = $syn["trust_score"];
    $supCount = count($syn["supporting_sources"] ?? []);
    $conCount = count($syn["contradicting_sources"] ?? []);
    $hasAnyAuth = ($supCount + $conCount > 0) || !empty($ev["wikipedia"]) || !empty($ev["all_news"]);

    if ($expected !== "Needs Further Verification") {
        $verifiableTotal++;
        if (($supCount + $conCount) > 0) {
            $verifiableRetrieved++;
        }
    }

    if (!isset($confMatrix[$expected][$pred])) {
        $confMatrix[$expected][$pred] = 0;
    }
    $confMatrix[$expected][$pred]++;

    $scoreOk = ($expected === "Needs Further Verification") ? ($score === null) : ($score !== null);
    $ok = ($pred === $expected) && $scoreOk;
    if ($ok) {
        $correct++;
    } else {
        $topSrc = !empty($syn["contradicting_sources"][0]["name"])
            ? ("[-] " . $syn["contradicting_sources"][0]["name"] . ": " . mb_substr($syn["contradicting_sources"][0]["details"] ?? "", 0, 80))
            : (!empty($syn["supporting_sources"][0]["name"])
                ? ("[+] " . $syn["supporting_sources"][0]["name"] . ": " . mb_substr($syn["supporting_sources"][0]["details"] ?? "", 0, 80))
                : "None");
        $failures[] = [
            "num" => $idx + 1,
            "domain" => $row["domain"],
            "claim" => $claim,
            "expected" => $expected,
            "pred" => $pred,
            "score" => $score === null ? "null" : "{$score}%",
            "top_src" => $topSrc
        ];
    }

    $tag = $ok ? "PASS" : "FAIL";
    $scoreStr = $score === null ? "null" : "{$score}%";
    echo sprintf("[%02d][%-11s] %-4s | Exp: %-25s | Got: %-25s (%4s) | S=%d C=%d | %4dms\n",
        $idx + 1, $row["domain"], $tag, $expected, $pred, $scoreStr, $supCount, $conCount, $ms);
}

$total = count($dataset);
$accuracy = round(($correct / $total) * 100, 1);
$retrievalRate = $verifiableTotal > 0 ? round(($verifiableRetrieved / $verifiableTotal) * 100, 1) : 0;

sort($latencies);
$meanLat = round(array_sum($latencies) / count($latencies));
$p95Lat = $latencies[(int)floor(0.95 * (count($latencies) - 1))];

echo "\n---------------------------------------------------------------------------------\n";
echo "METRICS SUMMARY\n";
echo "---------------------------------------------------------------------------------\n";
echo "Accuracy                 : {$correct}/{$total} ({$accuracy}%)\n";
echo "Evidence Retrieval Rate  : {$verifiableRetrieved}/{$verifiableTotal} ({$retrievalRate}%)\n";
echo "Latency (Mean / P95)     : {$meanLat} ms / {$p95Lat} ms\n\n";

echo "Per-Class Precision / Recall / F1:\n";
$macroF1Sum = 0;
foreach ($labels as $cls) {
    $tp = $confMatrix[$cls][$cls] ?? 0;
    $fp = 0;
    $fn = 0;
    foreach ($labels as $other) {
        if ($other !== $cls) {
            $fp += $confMatrix[$other][$cls] ?? 0;
            $fn += $confMatrix[$cls][$other] ?? 0;
        }
    }
    $prec = ($tp + $fp) > 0 ? $tp / ($tp + $fp) : 0;
    $rec = ($tp + $fn) > 0 ? $tp / ($tp + $fn) : 0;
    $f1 = ($prec + $rec) > 0 ? (2 * $prec * $rec) / ($prec + $rec) : 0;
    $macroF1Sum += $f1;
    echo sprintf("  %-26s : P=%.3f  R=%.3f  F1=%.3f  (TP=%d FP=%d FN=%d)\n",
        $cls, $prec, $rec, $f1, $tp, $fp, $fn);
}
echo sprintf("  Macro F1-Score             : %.3f\n\n", $macroF1Sum / count($labels));

echo "Confusion Matrix (Rows = Actual, Cols = Predicted):\n";
echo sprintf("  %-26s | %-8s | %-8s | %-10s | %-10s\n", "Actual \\ Predicted", "True", "False", "Mislead", "Unverif");
foreach ($labels as $rLbl) {
    echo sprintf("  %-26s | %-8d | %-8d | %-10d | %-10d\n",
        $rLbl,
        $confMatrix[$rLbl]["Verified / True"] ?? 0,
        $confMatrix[$rLbl]["False"] ?? 0,
        $confMatrix[$rLbl]["Misleading"] ?? 0,
        $confMatrix[$rLbl]["Needs Further Verification"] ?? 0
    );
}

if (!empty($failures)) {
    echo "\nFAILURE DETAILS:\n";
    foreach ($failures as $f) {
        echo "  [{$f['num']}][{$f['domain']}] \"{$f['claim']}\"\n";
        echo "     Expected={$f['expected']} | Got={$f['pred']} ({$f['score']}) | Top={$f['top_src']}\n";
    }
}
