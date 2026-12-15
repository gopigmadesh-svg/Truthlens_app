<?php
/**
 * TruthLens Scan News 50-Test Evaluation & Regression Suite
 * Evaluates 50 diverse factual, false, misleading, and unverifiable claims
 * including all user-reported regression examples + unseen cross-domain claims.
 * Reports TRUE, FALSE, MISLEADING, and NULL separately, resolved accuracy,
 * NULL rate, and Trust Score range consistency.
 */
require_once __DIR__ . '/../ml_engine/src/evidence_synthesizer.php';

$cases = [
    // --- A. TRUE CLAIMS (20) ---
    ["cat" => "Anatomy/Reported", "expected" => "Verified / True", "claim" => "Human body has 206 bones in adulthood."],
    ["cat" => "Space/Reported",   "expected" => "Verified / True", "claim" => "International Space Station orbits Earth."],
    ["cat" => "History/Reported", "expected" => "Verified / True", "claim" => "Copernicus proposed heliocentrism."],
    ["cat" => "Physics/Reported", "expected" => "Verified / True", "claim" => "C. V. Raman and the Raman Effect."],
    ["cat" => "Physics",          "expected" => "Verified / True", "claim" => "Light travels faster than sound in air."],
    ["cat" => "Biology",          "expected" => "Verified / True", "claim" => "Photosynthesis converts sunlight into chemical energy in plants."],
    ["cat" => "Chemistry",        "expected" => "Verified / True", "claim" => "Gold is a chemical element with the symbol Au."],
    ["cat" => "Geography",        "expected" => "Verified / True", "claim" => "The Nile River flows through Egypt into the Mediterranean Sea."],
    ["cat" => "Space",            "expected" => "Verified / True", "claim" => "Mercury is the closest planet to the Sun."],
    ["cat" => "History",          "expected" => "Verified / True", "claim" => "India gained independence from British rule in 1947."],
    ["cat" => "Technology",       "expected" => "Verified / True", "claim" => "Tim Berners-Lee invented the World Wide Web."],
    ["cat" => "Health",           "expected" => "Verified / True", "claim" => "Insulin is a hormone produced by the pancreas."],
    ["cat" => "Environment",      "expected" => "Verified / True", "claim" => "The ozone layer absorbs most of the Sun's ultraviolet radiation."],
    ["cat" => "Economy",          "expected" => "Verified / True", "claim" => "The Reserve Bank of India is the central bank of India."],
    ["cat" => "Sports",           "expected" => "Verified / True", "claim" => "Cricket matches are governed internationally by the International Cricket Council."],
    ["cat" => "Geography",        "expected" => "Verified / True", "claim" => "Canberra is the capital of Australia."],
    ["cat" => "Science",          "expected" => "Verified / True", "claim" => "DNA carries genetic instructions in living organisms."],
    ["cat" => "Astronomy",        "expected" => "Verified / True", "claim" => "Saturn is surrounded by a prominent system of planetary rings."],
    ["cat" => "Government",       "expected" => "Verified / True", "claim" => "The Constitution of India came into effect on January 26, 1950."],
    ["cat" => "Negation-True",    "expected" => "Verified / True", "claim" => "Antibiotics do not work against viral infections like the common cold."],

    // --- B. FALSE CLAIMS (16) ---
    ["cat" => "Geo/Reported",     "expected" => "False", "claim" => "The Great Wall of China is located in India."],
    ["cat" => "Astronomy",        "expected" => "False", "claim" => "The Moon is larger than the Earth."],
    ["cat" => "Geography",        "expected" => "False", "claim" => "Brazil is the capital of Argentina."],
    ["cat" => "History",          "expected" => "False", "claim" => "World War I ended in 1925."],
    ["cat" => "Chemistry",        "expected" => "False", "claim" => "Pure water freezes at 50 degrees Celsius under standard pressure."],
    ["cat" => "Biology",          "expected" => "False", "claim" => "Bats are cold-blooded reptiles that lay hard-shelled eggs."],
    ["cat" => "Technology",       "expected" => "False", "claim" => "Isaac Newton invented the light bulb in 1879."],
    ["cat" => "Space",            "expected" => "False", "claim" => "Venus is the coldest planet in the Solar System."],
    ["cat" => "History",          "expected" => "False", "claim" => "Mahatma Gandhi was born in London."],
    ["cat" => "Anatomy",          "expected" => "False", "claim" => "Adult humans normally have 500 bones in their skeleton."],
    ["cat" => "Negation-False",   "expected" => "False", "claim" => "Water does not contain oxygen."],
    ["cat" => "Comparative",      "expected" => "False", "claim" => "Sound travels faster than light in a vacuum."],
    ["cat" => "Ordinal",          "expected" => "False", "claim" => "Mars is the closest planet to the Sun."],
    ["cat" => "Science",          "expected" => "False", "claim" => "The Pacific Ocean is the smallest ocean on Earth."],
    ["cat" => "History",          "expected" => "False", "claim" => "Apollo 11 landed humans on Mars in 1969."],
    ["cat" => "Geography",        "expected" => "False", "claim" => "Mount Everest is located in Africa."],

    // --- C. MISLEADING / MIXED CLAIMS (7) ---
    ["cat" => "Compound",         "expected" => "Misleading", "claim" => "Ottawa is the capital of Canada and the Eiffel Tower is located in Berlin."],
    ["cat" => "Compound",         "expected" => "Misleading", "claim" => "Alexander Fleming discovered penicillin in 1928, and Albert Einstein invented the steam engine."],
    ["cat" => "Compound",         "expected" => "Misleading", "claim" => "Jupiter is the largest planet in the Solar System, and Mercury is the farthest planet from the Sun."],
    ["cat" => "Exaggeration",     "expected" => "Misleading", "claim" => "Solar panels work at 100% efficiency even in complete darkness with zero manufacturing emissions."],
    ["cat" => "Health-Exag",      "expected" => "Misleading", "claim" => "Green tea instantly cures all forms of cancer and diabetes."],
    ["cat" => "Compound",         "expected" => "Misleading", "claim" => "Shakespeare wrote Hamlet, and Julius Caesar was the first president of the United States."],
    ["cat" => "Exaggeration",     "expected" => "Misleading", "claim" => "The European Union AI Act completely banned all artificial intelligence research worldwide."],

    // --- D. UNVERIFIABLE / NULL CLAIMS (7) ---
    ["cat" => "Short",            "expected" => "Needs Further Verification", "claim" => "The meeting was yesterday."],
    ["cat" => "Private",          "expected" => "Needs Further Verification", "claim" => "A blue bicycle was parked outside Oakwood Bakery at 7:10 AM."],
    ["cat" => "Fictional",        "expected" => "Needs Further Verification", "claim" => "Professor Barnaby Thistlewood discovered element 199 in his basement lab last week."],
    ["cat" => "Unrecorded",       "expected" => "Needs Further Verification", "claim" => "Silverlake Town Council secretly approved pink streetlamps on Tuesday night."],
    ["cat" => "Compound-Inc",     "expected" => "Needs Further Verification", "claim" => "Rome is the capital of Italy, and the 2031 Zephyr Valley Chess Open will use wooden boards."],
    ["cat" => "Vague",            "expected" => "Needs Further Verification", "claim" => "This new method is completely better."],
    ["cat" => "Partial-Bio",      "expected" => "Needs Further Verification", "claim" => "G. D. Naidu was an Indian inventor and industrialist from Coimbatore."]
];

$total = count($cases);
$resolved = 0;
$resolvedCorrect = 0;
$nullCount = 0;
$scoreConsistentCount = 0;
$countsByPred = ["Verified / True" => 0, "False" => 0, "Misleading" => 0, "Needs Further Verification" => 0];
$countsByExp  = ["Verified / True" => 0, "False" => 0, "Misleading" => 0, "Needs Further Verification" => 0];
$failures = [];
$latencies = [];

echo "=================================================================================\n";
echo "TRUTHLENS SCAN NEWS 50-CASE EVALUATION SUITE\n";
echo "=================================================================================\n\n";

foreach ($cases as $i => $row) {
    $t0 = microtime(true);
    $claim = $row["claim"];
    $exp = $row["expected"];
    $countsByExp[$exp]++;

    $sc = splitCompoundClaim($claim);
    $ev = retrieveMultiSourceEvidenceForClaims($claim, $sc);
    $ml = callTruthLensMlPredictor($claim);
    $syn = synthesizeTruthLensFactCheck($claim, $sc, $ev, $ml);
    $ms = round((microtime(true) - $t0) * 1000);
    $latencies[] = $ms;

    $pred = $syn["verdict"];
    $score = $syn["trust_score"];
    $countsByPred[$pred] = ($countsByPred[$pred] ?? 0) + 1;

    // Trust score consistency rule
    $scoreOk = false;
    if ($pred === "Needs Further Verification") {
        $scoreOk = ($score === null);
        $nullCount++;
    } else {
        $resolved++;
        if ($pred === "Verified / True") $scoreOk = is_int($score) && $score >= 70 && $score <= 98;
        elseif ($pred === "False") $scoreOk = is_int($score) && $score >= 5 && $score <= 35;
        elseif ($pred === "Misleading") $scoreOk = is_int($score) && $score >= 20 && $score <= 60;
    }
    if ($scoreOk) $scoreConsistentCount++;

    $match = ($pred === $exp) && $scoreOk;
    if ($pred !== "Needs Further Verification" && $pred === $exp) {
        $resolvedCorrect++;
    }
    if (!$match) {
        $failures[] = [
            "num" => $i + 1, "cat" => $row["cat"], "claim" => $claim,
            "exp" => $exp, "got" => $pred, "score" => $score
        ];
    }

    $tag = $match ? "PASS" : "FAIL";
    $sStr = $score === null ? "null" : "{$score}%";
    echo sprintf("[%02d][%-16s] %-4s | Exp: %-25s | Got: %-25s (%4s) | %4dms\n",
        $i + 1, $row["cat"], $tag, $exp, $pred, $sStr, $ms);
}

$overallExact = $total - count($failures);
$overallAcc = round(($overallExact / $total) * 100, 2);
$resolvedAcc = $resolved > 0 ? round(($resolvedCorrect / $resolved) * 100, 2) : 0;
$nullRate = round(($nullCount / $total) * 100, 2);
$meanLat = round(array_sum($latencies) / count($latencies));

echo "\n---------------------------------------------------------------------------------\n";
echo "50-TEST SUMMARY\n";
echo "---------------------------------------------------------------------------------\n";
echo "Total Cases              : {$total}\n";
echo "Overall Exact Match      : {$overallExact}/{$total} ({$overallAcc}%)\n";
echo "Resolved Cases           : {$resolved} | Resolved Correct: {$resolvedCorrect}/{$resolved} ({$resolvedAcc}%)\n";
echo "NULL / Unresolved Cases  : {$nullCount}/{$total} (NULL rate: {$nullRate}%)\n";
echo "Trust Score Consistency  : {$scoreConsistentCount}/{$total}\n";
echo "Mean Latency             : {$meanLat} ms\n";
echo "Predicted Breakdown      : TRUE={$countsByPred['Verified / True']} | FALSE={$countsByPred['False']} | MISLEADING={$countsByPred['Misleading']} | NULL={$countsByPred['Needs Further Verification']}\n";
echo "Expected Breakdown       : TRUE={$countsByExp['Verified / True']} | FALSE={$countsByExp['False']} | MISLEADING={$countsByExp['Misleading']} | NULL={$countsByExp['Needs Further Verification']}\n";

if (!empty($failures)) {
    echo "\nMISMATCHES:\n";
    foreach ($failures as $f) {
        $fs = $f["score"] === null ? "null" : "{$f['score']}%";
        echo "  [{$f['num']}][{$f['cat']}] \"{$f['claim']}\" | Exp={$f['exp']} | Got={$f['got']} ({$fs})\n";
    }
}
