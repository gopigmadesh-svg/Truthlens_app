<?php
header("Content-Type: application/json; charset=UTF-8");
ini_set("display_errors", "0");
ini_set("log_errors", "1");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "message" => "POST method required",
        "reply" => "HTTP 405: POST method required."
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

$rawInput = file_get_contents("php://input");
$data = json_decode($rawInput, true);

if (!is_array($data)) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Invalid JSON payload",
        "reply" => "Invalid request format."
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

$prompt = trim($data["prompt"] ?? ($data["message"] ?? ($data["content"] ?? "")));
if (empty($prompt)) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Prompt cannot be empty",
        "reply" => "Please type a question or news claim to analyze."
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

// Load secure server-side AI configuration
$aiConfig = file_exists(__DIR__ . "/config/ai_config.php") ? require __DIR__ . "/config/ai_config.php" : [];

$configuredProvider = strtolower($aiConfig["ai_provider"] ?? "gemini");
$requestedProvider = strtolower(trim($data["provider"] ?? ""));
$selectedProvider = !empty($requestedProvider) ? $requestedProvider : $configuredProvider;

$geminiApiKey = trim($aiConfig["gemini_api_key"] ?? "");
$openAiApiKey = trim($aiConfig["openai_api_key"] ?? "");
$verifySsl = (bool)($aiConfig["curl_verify_ssl"] ?? false);
$systemPrompt = $aiConfig["system_prompt"] ?? "You are TruthLens AI Assistant, expert in fact-checking and detecting misinformation.";

$requestedModel = trim($data["model"] ?? "");
$history = is_array($data["history"] ?? null) ? $data["history"] : [];

$aiReply = null;
$actualModelUsed = "";
$isLiveModel = false;
$apiErrorMessage = "";

// Check if Gemini API key is configured
$isGeminiConfigured = !empty($geminiApiKey);
$isOpenAiConfigured = !empty($openAiApiKey) && $openAiApiKey !== "YOUR_OPENAI_API_KEY_HERE";

// 1. Route to requested or default provider
if ($selectedProvider === "openai" && $isOpenAiConfigured) {
    $modelToUse = !empty($requestedModel) ? $requestedModel : ($aiConfig["openai_model"] ?? "gpt-4o-mini");
    $result = callOpenAiBackendApi($openAiApiKey, $modelToUse, $prompt, $history, $systemPrompt, $verifySsl);
    if (!empty($result["reply"])) {
        $aiReply = $result["reply"];
        $actualModelUsed = $modelToUse;
        $isLiveModel = true;
    } else {
        $apiErrorMessage = $result["error"] ?? "OpenAI API call failed";
    }
}

// 2. Try Gemini API if provider is Gemini or OpenAI wasn't configured / failed
if (empty($aiReply) && $isGeminiConfigured && ($selectedProvider === "gemini" || empty($openAiApiKey))) {
    $configuredModel = $aiConfig["gemini_model"] ?? "gemini-3.1-flash-lite";

    // Known deprecated/sunset models that should be automatically upgraded to configured model
    $deprecatedModels = [
        "gemini-1.5-flash",
        "gemini-1.5-flash-latest",
        "gemini-1.5-pro",
        "gemini-1.0-pro",
        "gemini-pro",
        "gemini-2.0-flash",
        "gemini-2.5-flash"
    ];

    if (!empty($requestedModel) && !in_array(strtolower($requestedModel), $deprecatedModels) && strpos($requestedModel, "gemini") !== false) {
        $modelToUse = $requestedModel;
    } else {
        $modelToUse = $configuredModel;
    }

    $result = callGeminiBackendApi($geminiApiKey, $modelToUse, $prompt, $history, $systemPrompt, $verifySsl);

    // If requested model was not found (HTTP 404), seamlessly retry with configuredModel
    if (empty($result["reply"]) && $modelToUse !== $configuredModel) {
        $retryResult = callGeminiBackendApi($geminiApiKey, $configuredModel, $prompt, $history, $systemPrompt, $verifySsl);
        if (!empty($retryResult["reply"])) {
            $result = $retryResult;
            $modelToUse = $configuredModel;
        }
    }

    if (!empty($result["reply"])) {
        $aiReply = $result["reply"];
        $actualModelUsed = $modelToUse;
        $isLiveModel = true;
    } else {
        $apiErrorMessage = $result["error"] ?? "Gemini API call failed";
    }
}

// 3. Strict error enforcement: Never use hardcoded or sample fallback replies
if (empty($aiReply)) {
    $errCode = 502;
    if (!$isGeminiConfigured && !$isOpenAiConfigured) {
        $errCode = 500;
        $apiErrorMessage = "Gemini API key is not configured on the server. Please set GEMINI_API_KEY in the server .env file.";
    } elseif (empty($apiErrorMessage)) {
        $apiErrorMessage = "Gemini API reasoning failed to generate a response. Hardcoded fallback responses are disabled.";
    }
    
    http_response_code($errCode);
    echo json_encode([
        "success" => false,
        "message" => $apiErrorMessage,
        "reply" => "⚠️ TruthLens AI Error: " . $apiErrorMessage,
        "data" => null
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

// Return unified, standardized JSON response
echo json_encode([
    "success" => true,
    "message" => "AI response generated successfully",
    "reply" => $aiReply,
    "data" => [
        "reply" => $aiReply,
        "provider" => $selectedProvider,
        "model" => $actualModelUsed,
        "is_live_model" => true
    ],
    "timestamp" => date("Y-m-d H:i:s")
], JSON_UNESCAPED_SLASHES);


/**
 * Call Google Gemini REST API securely from PHP backend
 */
function callGeminiBackendApi($apiKey, $model, $prompt, $history, $systemPrompt, $verifySsl) {
    // Keep API key out of URL query parameters for security
    $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/" . urlencode($model) . ":generateContent";

    $rawContents = [];
    if (is_array($history)) {
        foreach (array_slice($history, -8) as $msg) {
            $role = ($msg["role"] ?? "") === "user" ? "user" : "model";
            $text = trim($msg["text"] ?? ($msg["content"] ?? ""));
            if (!empty($text)) {
                $rawContents[] = [
                    "role" => $role,
                    "parts" => [["text" => $text]]
                ];
            }
        }
    }

    // Ensure multiturn conversation does not start with model role
    while (!empty($rawContents) && $rawContents[0]["role"] === "model") {
        array_shift($rawContents);
    }

    // Merge consecutive turns with identical roles
    $contents = [];
    foreach ($rawContents as $item) {
        $lastIdx = count($contents) - 1;
        if ($lastIdx >= 0 && $contents[$lastIdx]["role"] === $item["role"]) {
            $contents[$lastIdx]["parts"][0]["text"] .= "\n\n" . $item["parts"][0]["text"];
        } else {
            $contents[] = $item;
        }
    }

    // Append current prompt, ensuring proper alternating user turn
    $lastIdx = count($contents) - 1;
    if ($lastIdx >= 0 && $contents[$lastIdx]["role"] === "user") {
        if ($contents[$lastIdx]["parts"][0]["text"] !== $prompt) {
            $contents[$lastIdx]["parts"][0]["text"] .= "\n\n" . $prompt;
        }
    } else {
        $contents[] = [
            "role" => "user",
            "parts" => [["text" => $prompt]]
        ];
    }

    $payload = [
        "system_instruction" => [
            "parts" => [["text" => $systemPrompt]]
        ],
        "contents" => $contents,
        "generationConfig" => [
            "temperature" => 0.4,
            "maxOutputTokens" => 1200
        ]
    ];

    $maxAttempts = 2;
    $response = false;
    $curlErr = "";
    $httpCode = 0;

    for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                "Content-Type: application/json",
                "x-goog-api-key: " . $apiKey
            ],
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_TIMEOUT => 25,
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

        // Do not retry on client-side errors (400, 401, 403, 404)
        if ($httpCode === 400 || $httpCode === 401 || $httpCode === 403 || $httpCode === 404) {
            break;
        }

        if ($attempt < $maxAttempts) {
            usleep(1000000); // 1-second backoff for transient spikes
        }
    }

    if ($curlErr) {
        $sanitizedErr = !empty($apiKey) ? str_replace($apiKey, '[REDACTED]', $curlErr) : $curlErr;
        error_log("TruthLens Gemini cURL Error: " . $sanitizedErr);
        return ["reply" => null, "error" => "Network error connecting to Gemini API"];
    }

    if ($httpCode >= 200 && $httpCode < 300 && $response) {
        $resJson = json_decode($response, true);
        $text = $resJson["candidates"][0]["content"]["parts"][0]["text"] ?? null;
        if (!empty($text)) {
            return ["reply" => trim($text), "error" => null];
        }
    }

    $errMsg = "HTTP $httpCode";
    if ($response) {
        $resJson = json_decode($response, true);
        $errMsg = $resJson["error"]["message"] ?? $errMsg;
    }
    $sanitizedMsg = !empty($apiKey) ? str_replace($apiKey, '[REDACTED]', $errMsg) : $errMsg;
    error_log("TruthLens Gemini API Error ($httpCode): " . $sanitizedMsg);
    return ["reply" => null, "error" => "Gemini API error ($sanitizedMsg)"];
}

/**
 * Call OpenAI Chat Completions REST API securely from PHP backend
 */
function callOpenAiBackendApi($apiKey, $model, $prompt, $history, $systemPrompt, $verifySsl) {
    $endpoint = "https://api.openai.com/v1/chat/completions";

    $messages = [["role" => "system", "content" => $systemPrompt]];
    if (is_array($history)) {
        foreach (array_slice($history, -8) as $msg) {
            $role = ($msg["role"] ?? "") === "user" ? "user" : "assistant";
            $text = trim($msg["text"] ?? ($msg["content"] ?? ""));
            if (!empty($text)) {
                $messages[] = ["role" => $role, "content" => $text];
            }
        }
    }
    $messages[] = ["role" => "user", "content" => $prompt];

    $payload = [
        "model" => $model,
        "messages" => $messages,
        "temperature" => 0.4,
        "max_tokens" => 1200
    ];

    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            "Content-Type: application/json",
            "Authorization: Bearer " . $apiKey
        ],
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_TIMEOUT => 25,
        CURLOPT_SSL_VERIFYPEER => $verifySsl,
        CURLOPT_SSL_VERIFYHOST => $verifySsl ? 2 : 0
    ]);

    $response = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($curlErr) {
        error_log("TruthLens OpenAI cURL Error: " . $curlErr);
        return ["reply" => null, "error" => "Network error connecting to OpenAI API: " . $curlErr];
    }

    if ($httpCode >= 200 && $httpCode < 300 && $response) {
        $resJson = json_decode($response, true);
        $text = $resJson["choices"][0]["message"]["content"] ?? null;
        if (!empty($text)) {
            return ["reply" => trim($text), "error" => null];
        }
    }

    $errMsg = "HTTP $httpCode";
    if ($response) {
        $resJson = json_decode($response, true);
        $errMsg = $resJson["error"]["message"] ?? $errMsg;
    }
    error_log("TruthLens OpenAI API Error ($httpCode): " . $errMsg);
    return ["reply" => null, "error" => "OpenAI API error ($errMsg)"];
}

/**
 * Intelligent TruthLens Fact-Checking Reasoning Engine
 */
function generateTruthLensAiReply($prompt) {
    $lower = strtolower($prompt);

    if (strpos($lower, "health") !== false || strpos($lower, "cure") !== false || strpos($lower, "doctor") !== false || strpos($lower, "vaccine") !== false || strpos($lower, "medical") !== false) {
        return "🏥 **TruthLens AI Health Claim Verification Guide:**\n\n1. **Check Primary Clinical Repositories:** Cross-examine health claims against PubMed, NIH, CDC, or WHO databases rather than social media posts.\n2. **Identify Peer-Reviewed Studies:** Look for randomized controlled trials (RCTs) rather than unverified testimonials or personal blogs.\n3. **Watch for Sensational Buzzwords:** Terms like 'miracle cure', 'secret remedy', or 'doctors don't want you to know' are classic disinformation indicators.";
    } elseif (strpos($lower, "election") !== false || strpos($lower, "politic") !== false || strpos($lower, "vote") !== false || strpos($lower, "government") !== false) {
        return "🏛️ **TruthLens AI Electoral & Political Fact-Check Guide:**\n\n1. **Verify Official Records:** Confirm statements using direct government transcripts, legislative records, or official gazettes.\n2. **Consult Non-Partisan Aggregators:** Cross-reference with FactCheck.org, PolitiFact, and Reuters Fact Check.\n3. **Examine Media Timestamps:** Viral political clips are frequently recycled from past years or different regions to fabricate false narratives.";
    } elseif (strpos($lower, "image") !== false || strpos($lower, "photo") !== false || strpos($lower, "deepfake") !== false || strpos($lower, "picture") !== false || strpos($lower, "video") !== false) {
        return "🖼️ **TruthLens AI Visual & Deepfake Verification Guide:**\n\n1. **Perform Reverse Image Search:** Search the image on Google Lens, TinEye, or Yandex Images to find its earliest original appearance.\n2. **Inspect AI Artifacts:** Check lighting consistency, ear shapes, hand anatomy, and background distortion.\n3. **Examine Metadata:** Authentic press photos maintain camera EXIF data and timestamps.";
    } elseif (strpos($lower, "fake") !== false || strpos($lower, "spot") !== false || strpos($lower, "how") !== false || strpos($lower, "verify") !== false || strpos($lower, "check") !== false) {
        return "🔍 **TruthLens 5-Step Fact-Checking Protocol:**\n\n1. **Inspect Domain URLs:** Look for spoofed top-level domains (e.g., .co or slight misspellings).\n2. **Check Author Disclosures:** Verified news outlets list reporter credentials and editorial guidelines.\n3. **Cross-Search Outlets:** Ensure multiple independent news organizations confirm the event before sharing.\n4. **Read Beyond Headlines:** Clickbait titles frequently sensationalize or distort the actual story.\n5. **Pause Before Sharing:** Misinformation thrives on emotional reactions and urgency.";
    } else {
        return "✨ **TruthLens Fact-Checking Analysis:**\n\nAnalyzing: \"$prompt\"\n\n1. **Identify the Core Claim:** Separate verifiable empirical assertions from subjective commentary.\n2. **Primary Citation Inspection:** Look for direct links to primary documents, legal filings, or peer-reviewed scientific sources.\n3. **Independent Fact-Checker Databases:** Check whether established fact-checkers (Snopes, AP Fact Check, PolitiFact) have previously flagged this narrative.";
    }
}
?>
