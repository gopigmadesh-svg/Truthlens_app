<?php
/**
 * Safe Gemini API Connection Diagnostic Script for TruthLens
 * 
 * SECURITY: This script NEVER prints, logs, or displays the API key.
 * Usage: C:\xampp\php\php.exe test_gemini_connection.php
 */

header("Content-Type: text/plain; charset=UTF-8");

echo "========================================================\n";
echo "TruthLens Gemini API Connection Test\n";
echo "========================================================\n\n";

$configFile = __DIR__ . DIRECTORY_SEPARATOR . "config" . DIRECTORY_SEPARATOR . "ai_config.php";
if (!file_exists($configFile)) {
    echo "[FAIL] Configuration file not found at: $configFile\n";
    exit(1);
}

$config = require $configFile;

$apiKey = trim($config["gemini_api_key"] ?? "");
$model = trim($config["gemini_model"] ?? "gemini-1.5-flash");
$verifySsl = (bool)($config["curl_verify_ssl"] ?? false);

echo "1. ENVIRONMENT CONFIGURATION:\n";
$envPath = __DIR__ . DIRECTORY_SEPARATOR . ".env";
if (!file_exists($envPath)) {
    echo "  - .env file: [MISSING] (.env file not found in backend root)\n";
} else {
    echo "  - .env file: [FOUND] at $envPath\n";
}

if (empty($apiKey)) {
    echo "  - GEMINI_API_KEY: [EMPTY] No API key has been set in .env yet.\n\n";
    echo "========================================================\n";
    echo "STATUS: PENDING CONFIGURATION\n";
    echo "ACTION: Open C:\\xampp\\htdocs\\Truthlense_backened\\.env in your editor,\n";
    echo "        paste your Gemini API key after 'GEMINI_API_KEY=', and save.\n";
    echo "        Then re-run this script.\n";
    echo "========================================================\n";
    exit(0);
}

echo "  - GEMINI_API_KEY: [CONFIGURED] (" . strlen($apiKey) . " characters detected)\n";
echo "  - Model: $model\n";
echo "  - SSL Verification: " . ($verifySsl ? "Enabled" : "Disabled (local dev)") . "\n\n";

echo "2. TESTING CONNECTION TO GOOGLE GEMINI API...\n";
$endpoint = "https://generativelanguage.googleapis.com/v1beta/models/" . urlencode($model) . ":generateContent";

$payload = [
    "contents" => [
        [
            "role" => "user",
            "parts" => [
                ["text" => "Ping. Reply with just the word: PONG"]
            ]
        ]
    ],
    "generationConfig" => [
        "temperature" => 0.0,
        "maxOutputTokens" => 100
    ]
];

$ch = curl_init($endpoint);
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        "Content-Type: application/json",
        "x-goog-api-key: " . $apiKey
    ],
    CURLOPT_POSTFIELDS => json_encode($payload),
    CURLOPT_TIMEOUT => 15,
    CURLOPT_SSL_VERIFYPEER => $verifySsl,
    CURLOPT_SSL_VERIFYHOST => $verifySsl ? 2 : 0
]);

$response = curl_exec($ch);
$curlErr = curl_error($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "  - HTTP Status Code: $httpCode\n";

if ($curlErr) {
    echo "  - Network/Transport Error: $curlErr\n\n";
    echo "========================================================\n";
    echo "STATUS: FAILED (Network Transport Error)\n";
    echo "Check your internet connection or proxy settings.\n";
    echo "========================================================\n";
    exit(1);
}

if ($httpCode >= 200 && $httpCode < 300) {
    $resJson = json_decode($response, true);
    $reply = trim($resJson["candidates"][0]["content"]["parts"][0]["text"] ?? "");
    echo "  - Gemini Test Reply: \"$reply\"\n\n";
    echo "========================================================\n";
    echo "STATUS: SUCCESS\n";
    echo "Gemini API is active, authenticated, and fully working!\n";
    echo "========================================================\n";
    exit(0);
}

// Handle error responses safely without leaking secrets
$resJson = json_decode($response, true);
$errorMsg = $resJson["error"]["message"] ?? "Unknown Google API error";
$errorStatus = $resJson["error"]["status"] ?? "ERROR";

echo "  - Error Status: $errorStatus\n";
echo "  - Error Details: $errorMsg\n\n";
echo "========================================================\n";
echo "STATUS: FAILED\n";
if ($httpCode === 400 || $httpCode === 403) {
    echo "Authentication rejected by Google. Verify that the API key in .env\n";
    echo "is copied completely and is active at https://aistudio.google.com/.\n";
} elseif ($httpCode === 429) {
    echo "Rate limit / quota exceeded on this Gemini API key.\n";
} else {
    echo "Gemini returned HTTP code $httpCode.\n";
}
echo "========================================================\n";
exit(1);

