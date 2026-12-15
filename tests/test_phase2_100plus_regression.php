<?php
/**
 * TruthLens Phase 3: 105-Case Universal Factual Verification Regression Suite
 * Routes end-to-end through analysis/analyze_claim.php (Scan News API -> evidence_synthesizer.php -> Flask /verify on port 5001).
 * Outputs Confusion Matrix, Accuracy, Precision, Recall, Macro F1-Score, Mean Latency, and cleans up test DB rows.
 */

@set_time_limit(0);

$claimApiUrl = "http://127.0.0.1/Truthlense_backened/analysis/analyze_claim.php";

function postJson($url, $payload) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ["Content-Type: application/json"],
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_TIMEOUT => 45,
        CURLOPT_CONNECTTIMEOUT => 5,
    ]);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [
        "http_code" => $code,
        "raw" => $raw,
        "json" => $raw ? json_decode($raw, true) : null,
    ];
}

function mapVerdictToClass($verdict, $isInsufficient = false) {
    $v = strtoupper(trim((string)$verdict));
    if ($isInsufficient || $v === 'NEEDS FURTHER VERIFICATION' || $v === 'NULL' || $v === '') {
        return 'NULL';
    }
    if (strpos($v, 'TRUE') !== false || strpos($v, 'VERIFIED') !== false || strpos($v, 'AUTHENTIC') !== false) {
        return 'TRUE';
    }
    if (strpos($v, 'FALSE') !== false || strpos($v, 'CONTRADICT') !== false || strpos($v, 'FAKE') !== false) {
        return 'FALSE';
    }
    if (strpos($v, 'MISLEADING') !== false) {
        return 'MISLEADING';
    }
    return 'NULL';
}

$cases = [
    // === 1. SCIENCE & ASTRONOMY (15) ===
    ['cat' => 'Science', 'expected' => 'TRUE',  'claim' => 'Water boils at 100 degrees Celsius at standard atmospheric pressure.'],
    ['cat' => 'Science', 'expected' => 'TRUE',  'claim' => 'The Earth revolves around the Sun.'],
    ['cat' => 'Science', 'expected' => 'TRUE',  'claim' => 'The adult human body has 206 bones.'],
    ['cat' => 'Science', 'expected' => 'TRUE',  'claim' => 'Photosynthesis is the process by which green plants convert sunlight into chemical energy.'],
    ['cat' => 'Science', 'expected' => 'TRUE',  'claim' => 'The International Space Station orbits the Earth.'],
    ['cat' => 'Science', 'expected' => 'TRUE',  'claim' => 'Sound cannot travel through a vacuum because it requires a medium.'],
    ['cat' => 'Science', 'expected' => 'TRUE',  'claim' => 'Diamond is made of carbon atoms arranged in a crystal structure.'],
    ['cat' => 'Science', 'expected' => 'TRUE',  'claim' => 'Mars is the fourth planet from the Sun in the Solar System.'],
    ['cat' => 'Science', 'expected' => 'FALSE', 'claim' => 'The Sun revolves around the Earth.'],
    ['cat' => 'Science', 'expected' => 'FALSE', 'claim' => 'Humans only use 10 percent of their brains.'],
    ['cat' => 'Science', 'expected' => 'FALSE', 'claim' => 'Venus is the closest planet to the Sun.'],
    ['cat' => 'Science', 'expected' => 'FALSE', 'claim' => 'Sharks are mammals that give birth and nurse with milk.'],
    ['cat' => 'Science', 'expected' => 'FALSE', 'claim' => 'Lightning never strikes the same place twice.'],
    ['cat' => 'Science', 'expected' => 'FALSE', 'claim' => 'Goldfish only have a three-second memory.'],
    ['cat' => 'Science', 'expected' => 'FALSE', 'claim' => 'Jupiter is smaller in mass than Earth.'],

    // === 2. PERSONALITIES, INVENTORS & AUTHORS (15) ===
    ['cat' => 'Personalities', 'expected' => 'TRUE',  'claim' => 'C. V. Raman won the Nobel Prize in Physics in 1930 for the discovery of the Raman Effect.'],
    ['cat' => 'Personalities', 'expected' => 'TRUE',  'claim' => 'Alexander Graham Bell was awarded the first US patent for the telephone in 1876.'],
    ['cat' => 'Personalities', 'expected' => 'TRUE',  'claim' => 'Marie Curie was the first woman to win a Nobel Prize.'],
    ['cat' => 'Personalities', 'expected' => 'TRUE',  'claim' => 'Nicolaus Copernicus formulated a model of the universe that placed the Sun at the center.'],
    ['cat' => 'Personalities', 'expected' => 'TRUE',  'claim' => 'G. D. Naidu was an Indian inventor and engineer from Coimbatore.'],
    ['cat' => 'Personalities', 'expected' => 'TRUE',  'claim' => 'Ada Lovelace is widely recognized as the first computer programmer.'],
    ['cat' => 'Personalities', 'expected' => 'TRUE',  'claim' => 'Rabindranath Tagore won the Nobel Prize in Literature in 1913.'],
    ['cat' => 'Personalities', 'expected' => 'TRUE',  'claim' => 'Tim Berners-Lee invented the World Wide Web in 1989.'],
    ['cat' => 'Personalities', 'expected' => 'FALSE', 'claim' => 'Albert Einstein invented the telephone in 1876.'],
    ['cat' => 'Personalities', 'expected' => 'FALSE', 'claim' => 'Thomas Edison founded Microsoft in 1975.'],
    ['cat' => 'Personalities', 'expected' => 'FALSE', 'claim' => 'Isaac Newton wrote the novel Pride and Prejudice.'],
    ['cat' => 'Personalities', 'expected' => 'FALSE', 'claim' => 'William Shakespeare was born in Paris, France.'],
    ['cat' => 'Personalities', 'expected' => 'FALSE', 'claim' => 'Nikola Tesla won the Nobel Prize in Chemistry in 1921.'],
    ['cat' => 'Personalities', 'expected' => 'FALSE', 'claim' => 'Galileo Galilei was the first person to walk on the Moon.'],
    ['cat' => 'Personalities', 'expected' => 'FALSE', 'claim' => 'Charles Darwin composed the Fifth Symphony.'],

    // === 3. FILMS, AWARDS & ACHIEVEMENT-QUALIFIER PAIRS (15) ===
    ['cat' => 'Films_Awards', 'expected' => 'TRUE',  'claim' => 'Suriya won the National Film Award for Best Actor for Soorarai Pottru.'],
    ['cat' => 'Films_Awards', 'expected' => 'TRUE',  'claim' => 'Cillian Murphy won the Academy Award for Best Actor for Oppenheimer.'],
    ['cat' => 'Films_Awards', 'expected' => 'TRUE',  'claim' => 'Michelle Yeoh won the Academy Award for Best Actress for Everything Everywhere All at Once.'],
    ['cat' => 'Films_Awards', 'expected' => 'TRUE',  'claim' => 'A. R. Rahman won two Academy Awards for Slumdog Millionaire.'],
    ['cat' => 'Films_Awards', 'expected' => 'TRUE',  'claim' => 'Parasite became the first non-English language film to win the Academy Award for Best Picture.'],
    ['cat' => 'Films_Awards', 'expected' => 'TRUE',  'claim' => 'Leonardo DiCaprio won the Academy Award for Best Actor for The Revenant.'],
    ['cat' => 'Films_Awards', 'expected' => 'TRUE',  'claim' => 'Naatu Naatu from the film RRR won the Academy Award for Best Original Song.'],
    ['cat' => 'Films_Awards', 'expected' => 'FALSE', 'claim' => 'Suriya won the National Film Award for Best Actor for Jai Bhim.'],
    ['cat' => 'Films_Awards', 'expected' => 'FALSE', 'claim' => 'Leonardo DiCaprio won the Academy Award for Best Actor for Titanic.'],
    ['cat' => 'Films_Awards', 'expected' => 'FALSE', 'claim' => 'Cillian Murphy won the Academy Award for Best Actor for Inception.'],
    ['cat' => 'Films_Awards', 'expected' => 'FALSE', 'claim' => 'A. R. Rahman won the Academy Award for Best Original Song for Lagaan.'],
    ['cat' => 'Films_Awards', 'expected' => 'FALSE', 'claim' => 'Emma Stone won the Academy Award for Best Actress for Barbie.'],
    ['cat' => 'Films_Awards', 'expected' => 'FALSE', 'claim' => 'Christopher Nolan directed the film Titanic released in 1997.'],
    ['cat' => 'Films_Awards', 'expected' => 'FALSE', 'claim' => 'Satyajit Ray directed the 2022 film RRR.'],
    ['cat' => 'Films_Awards', 'expected' => 'FALSE', 'claim' => 'Avengers Endgame won the Academy Award for Best Picture in 2020.'],

    // === 4. HISTORY & GEOGRAPHY (15) ===
    ['cat' => 'History_Geo', 'expected' => 'TRUE',  'claim' => 'India gained independence from British rule on August 15, 1947.'],
    ['cat' => 'History_Geo', 'expected' => 'TRUE',  'claim' => 'Apollo 11 landed the first humans on the Moon in July 1969.'],
    ['cat' => 'History_Geo', 'expected' => 'TRUE',  'claim' => 'The Great Wall of China is located in northern China.'],
    ['cat' => 'History_Geo', 'expected' => 'TRUE',  'claim' => 'Mount Everest is the highest mountain above sea level on Earth.'],
    ['cat' => 'History_Geo', 'expected' => 'TRUE',  'claim' => 'Canberra is the capital city of Australia.'],
    ['cat' => 'History_Geo', 'expected' => 'TRUE',  'claim' => 'The Titanic sank in the North Atlantic Ocean in April 1912.'],
    ['cat' => 'History_Geo', 'expected' => 'TRUE',  'claim' => 'The Berlin Wall fell in November 1989.'],
    ['cat' => 'History_Geo', 'expected' => 'TRUE',  'claim' => 'Tokyo is the capital city of Japan.'],
    ['cat' => 'History_Geo', 'expected' => 'FALSE', 'claim' => 'The Great Wall of China is located in India.'],
    ['cat' => 'History_Geo', 'expected' => 'FALSE', 'claim' => 'Sydney is the capital city of Australia.'],
    ['cat' => 'History_Geo', 'expected' => 'FALSE', 'claim' => 'World War II ended in 1939.'],
    ['cat' => 'History_Geo', 'expected' => 'FALSE', 'claim' => 'The Eiffel Tower is located in Rome, Italy.'],
    ['cat' => 'History_Geo', 'expected' => 'FALSE', 'claim' => 'The Amazon River is located in Europe.'],
    ['cat' => 'History_Geo', 'expected' => 'FALSE', 'claim' => 'India gained independence in 1965.'],
    ['cat' => 'History_Geo', 'expected' => 'FALSE', 'claim' => 'Cairo is the capital city of Brazil.'],

    // === 5. GOVERNMENT, POLITICS & POLICIES (10) ===
    ['cat' => 'Gov_Politics', 'expected' => 'TRUE',  'claim' => 'The European Union AI Act entered into force in August 2024.'],
    ['cat' => 'Gov_Politics', 'expected' => 'TRUE',  'claim' => 'The United Nations was founded in 1945 after World War II.'],
    ['cat' => 'Gov_Politics', 'expected' => 'TRUE',  'claim' => 'The Constitution of India came into effect on January 26, 1950.'],
    ['cat' => 'Gov_Politics', 'expected' => 'TRUE',  'claim' => 'Donald Trump won the 2024 United States presidential election.'],
    ['cat' => 'Gov_Politics', 'expected' => 'TRUE',  'claim' => 'The Supreme Court of the United States is the highest federal court in the country.'],
    ['cat' => 'Gov_Politics', 'expected' => 'FALSE', 'claim' => 'The United Nations was founded in 1820.'],
    ['cat' => 'Gov_Politics', 'expected' => 'FALSE', 'claim' => 'India is a permanent member of the United Nations Security Council with veto power.'],
    ['cat' => 'Gov_Politics', 'expected' => 'FALSE', 'claim' => 'The United Kingdom joined the European Union in 2020.'],
    ['cat' => 'Gov_Politics', 'expected' => 'FALSE', 'claim' => 'The Constitution of India came into effect in 1995.'],
    ['cat' => 'Gov_Politics', 'expected' => 'FALSE', 'claim' => 'Switzerland is a member state of the European Union.'],

    // === 6. CURRENT AFFAIRS & TECHNOLOGY (10) ===
    ['cat' => 'Tech_Affairs', 'expected' => 'TRUE',  'claim' => 'OpenAI officially launched ChatGPT for public use in November 2022.'],
    ['cat' => 'Tech_Affairs', 'expected' => 'TRUE',  'claim' => 'India successfully landed Chandrayaan-3 near the lunar south pole in August 2023.'],
    ['cat' => 'Tech_Affairs', 'expected' => 'TRUE',  'claim' => 'Python is a high-level programming language created by Guido van Rossum.'],
    ['cat' => 'Tech_Affairs', 'expected' => 'TRUE',  'claim' => 'NASA launched the James Webb Space Telescope in December 2021.'],
    ['cat' => 'Tech_Affairs', 'expected' => 'TRUE',  'claim' => 'Linux is an open-source operating system kernel originally created by Linus Torvalds.'],
    ['cat' => 'Tech_Affairs', 'expected' => 'FALSE', 'claim' => 'Apple released the first iPhone in 1995.'],
    ['cat' => 'Tech_Affairs', 'expected' => 'FALSE', 'claim' => 'OpenAI launched ChatGPT in 2015.'],
    ['cat' => 'Tech_Affairs', 'expected' => 'FALSE', 'claim' => 'Chandrayaan-3 landed on Mars in 2023.'],
    ['cat' => 'Tech_Affairs', 'expected' => 'FALSE', 'claim' => 'Python was created by Elon Musk in 2010.'],
    ['cat' => 'Tech_Affairs', 'expected' => 'FALSE', 'claim' => 'The James Webb Space Telescope was launched in 1990.'],

    // === 7. SPORTS (10) ===
    ['cat' => 'Sports', 'expected' => 'TRUE',  'claim' => 'Lionel Messi won the FIFA World Cup with Argentina in 2022.'],
    ['cat' => 'Sports', 'expected' => 'TRUE',  'claim' => 'India won the 2011 ICC Cricket World Cup final against Sri Lanka.'],
    ['cat' => 'Sports', 'expected' => 'TRUE',  'claim' => 'Usain Bolt holds the men 100 meters world record of 9.58 seconds.'],
    ['cat' => 'Sports', 'expected' => 'TRUE',  'claim' => 'Neeraj Chopra won a gold medal in javelin throw at the 2020 Tokyo Olympics.'],
    ['cat' => 'Sports', 'expected' => 'TRUE',  'claim' => 'The 2024 Summer Olympics were hosted in Paris, France.'],
    ['cat' => 'Sports', 'expected' => 'FALSE', 'claim' => 'Brazil won the 2022 FIFA World Cup in Qatar.'],
    ['cat' => 'Sports', 'expected' => 'FALSE', 'claim' => 'The 2024 Summer Olympics were held in Tokyo, Japan.'],
    ['cat' => 'Sports', 'expected' => 'FALSE', 'claim' => 'Cristiano Ronaldo won the 2022 FIFA World Cup with Portugal.'],
    ['cat' => 'Sports', 'expected' => 'FALSE', 'claim' => 'Cricket is played with a spherical leather ball and a rectangular goal net of 11 basketball players.'],
    ['cat' => 'Sports', 'expected' => 'FALSE', 'claim' => 'Australia won the 2011 ICC Cricket World Cup final.'],

    // === 8. HEALTH & MEDICINE (10) ===
    ['cat' => 'Health', 'expected' => 'TRUE',  'claim' => 'Antibiotics treat bacterial infections and are not effective against viral infections.'],
    ['cat' => 'Health', 'expected' => 'TRUE',  'claim' => 'Vitamin D helps the human body absorb calcium for bone health.'],
    ['cat' => 'Health', 'expected' => 'TRUE',  'claim' => 'Insulin is a hormone produced by the pancreas that regulates blood glucose levels.'],
    ['cat' => 'Health', 'expected' => 'TRUE',  'claim' => 'Vaccines help protect against infectious diseases by stimulating the immune system.'],
    ['cat' => 'Health', 'expected' => 'TRUE',  'claim' => 'Malaria is transmitted to humans primarily through the bite of infected Anopheles mosquitoes.'],
    ['cat' => 'Health', 'expected' => 'FALSE', 'claim' => 'Antibiotics can cure viral infections such as the common cold and flu.'],
    ['cat' => 'Health', 'expected' => 'FALSE', 'claim' => 'Drinking bleach cures viral and bacterial diseases in humans.'],
    ['cat' => 'Health', 'expected' => 'FALSE', 'claim' => 'Diabetes is a contagious airborne viral infection.'],
    ['cat' => 'Health', 'expected' => 'FALSE', 'claim' => 'Smoking cigarettes reduces the risk of lung cancer.'],
    ['cat' => 'Health', 'expected' => 'FALSE', 'claim' => 'The human heart has only one chamber.'],

    // === 9. INSUFFICIENT / UNVERIFIABLE / FICTIONAL (5) ===
    ['cat' => 'Insufficient', 'expected' => 'NULL', 'claim' => 'Zorblattian researchers on Planet Krelon discovered purple gravity crystals in sector 94.'],
    ['cat' => 'Insufficient', 'expected' => 'NULL', 'claim' => 'A private citizen named R. K. Varmendra in Tirupattur ate three mangoes on Tuesday afternoon.'],
    ['cat' => 'Insufficient', 'expected' => 'NULL', 'claim' => 'The secret underground library beneath Mount Meru contains 4,312 golden scrolls written in 3000 BC.'],
    ['cat' => 'Insufficient', 'expected' => 'NULL', 'claim' => 'By the year 2095, every household in Antarctica will use fusion-powered bicycles.'],
    ['cat' => 'Insufficient', 'expected' => 'NULL', 'claim' => 'An undisclosed committee in Xylar City approved bylaw 77B-994 yesterday evening.'],
];

$total = count($cases);
echo "=================================================================\n";
echo "TRUTHLENS PHASE 3: {$total}-CASE REGRESSION BENCHMARK\n";
echo "=================================================================\n\n";

$classes = ['TRUE', 'FALSE', 'NULL'];
$confusion = [];
foreach ($classes as $e) {
    $confusion[$e] = ['TRUE' => 0, 'FALSE' => 0, 'NULL' => 0, 'MISLEADING' => 0];
}

$passed = 0;
$failedCases = [];
$latencies = [];
$insertedIds = [];

foreach ($cases as $idx => $c) {
    $num = $idx + 1;
    $t0 = microtime(true);
    $httpRes = postJson($claimApiUrl, ["content" => $c['claim'], "user_id" => 1]);
    $dt = microtime(true) - $t0;
    $latencies[] = $dt;

    $res = ($httpRes['http_code'] === 200 && !empty($httpRes['json']['success'])) ? ($httpRes['json']['data'] ?? []) : [];
    if (!empty($res['id'])) {
        $insertedIds[] = (int)$res['id'];
    }
    $rawVerdict = $res['verdict'] ?? 'Needs Further Verification';
    $isInsuff = !empty($res['is_insufficient_evidence']);
    $score = $res['trust_score'] ?? null;
    $actual = mapVerdictToClass($rawVerdict, $isInsuff);
    $expected = $c['expected'];

    // For FALSE claims, MISLEADING is also treated as a non-TRUE false/misleading catch only if expected is MISLEADING; here we check exact match or record in confusion matrix
    $confusion[$expected][$actual] = ($confusion[$expected][$actual] ?? 0) + 1;

    $ok = ($actual === $expected);
    if ($ok) {
        $passed++;
    } else {
        $failedCases[] = [
            'num' => $num,
            'cat' => $c['cat'],
            'claim' => $c['claim'],
            'expected' => $expected,
            'actual' => $actual,
            'raw_verdict' => $rawVerdict,
            'score' => $score,
            'latency' => round($dt, 2),
        ];
    }

    $tag = $ok ? 'PASS' : 'FAIL';
    $scoreStr = $score === null ? 'N/A' : ($score . '%');
    echo sprintf("[%3d/%3d] [%s] %-13s | Exp:%-5s Got:%-10s (%s) | %.2fs | %s\n",
        $num, $total, $tag, $c['cat'], $expected, $actual, $scoreStr, $dt, mb_substr($c['claim'], 0, 58));
}

echo "\n=================================================================\n";
echo "CONFUSION MATRIX (Rows = Expected, Cols = Predicted)\n";
echo "=================================================================\n";
echo sprintf("%-10s | %-6s | %-6s | %-6s | %-10s\n", "Expected", "TRUE", "FALSE", "NULL", "MISLEADING");
echo str_repeat("-", 50) . "\n";
foreach ($classes as $e) {
    echo sprintf("%-10s | %-6d | %-6d | %-6d | %-10d\n",
        $e, $confusion[$e]['TRUE'], $confusion[$e]['FALSE'], $confusion[$e]['NULL'], $confusion[$e]['MISLEADING']);
}

$f1List = [];
echo "\n=================================================================\n";
echo "PER-CLASS METRICS\n";
echo "=================================================================\n";
foreach ($classes as $cls) {
    $tp = $confusion[$cls][$cls];
    $fp = 0;
    foreach ($classes as $e) {
        if ($e !== $cls) $fp += $confusion[$e][$cls];
    }
    $fn = 0;
    foreach (['TRUE', 'FALSE', 'NULL', 'MISLEADING'] as $p) {
        if ($p !== $cls) $fn += $confusion[$cls][$p];
    }
    $prec = ($tp + $fp) > 0 ? $tp / ($tp + $fp) : 0.0;
    $rec  = ($tp + $fn) > 0 ? $tp / ($tp + $fn) : 0.0;
    $f1   = ($prec + $rec) > 0 ? (2 * $prec * $rec) / ($prec + $rec) : 0.0;
    $f1List[] = $f1;
    echo sprintf("%-6s -> Precision: %.3f | Recall: %.3f | F1: %.3f (TP=%d, FP=%d, FN=%d)\n",
        $cls, $prec, $rec, $f1, $tp, $fp, $fn);
}

$accuracy = ($total > 0) ? ($passed / $total) * 100.0 : 0.0;
$macroF1 = count($f1List) > 0 ? array_sum($f1List) / count($f1List) : 0.0;
$meanLat = count($latencies) > 0 ? array_sum($latencies) / count($latencies) : 0.0;

echo "\n=================================================================\n";
echo sprintf("OVERALL SUMMARY: %d/%d PASSED | Accuracy: %.2f%% | Macro F1: %.3f | Mean Latency: %.2fs\n",
    $passed, $total, $accuracy, $macroF1, $meanLat);
echo "=================================================================\n";

if (!empty($failedCases)) {
    echo "\nFAILURE LOG (" . count($failedCases) . " cases):\n";
    foreach ($failedCases as $fc) {
        echo sprintf("  #%d [%s] Exp=%s Got=%s (%s, %s) | %s\n",
            $fc['num'], $fc['cat'], $fc['expected'], $fc['actual'], $fc['raw_verdict'],
            $fc['score'] === null ? 'N/A' : $fc['score'] . '%', $fc['claim']);
    }
}

if (!empty($insertedIds)) {
    require_once __DIR__ . '/../config/db.php';
    if (isset($conn) && $conn) {
        $idList = implode(',', array_map('intval', $insertedIds));
        $conn->query("DELETE FROM scan_history WHERE id IN ($idList)");
        echo "\nCleaned up " . count($insertedIds) . " test DB row(s) from scan_history.\n";
        $conn->close();
    }
}
