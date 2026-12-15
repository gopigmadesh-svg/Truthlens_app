<?php
header("Content-Type: application/json; charset=UTF-8");
ini_set("display_errors", "0");
ini_set("log_errors", "1");

require_once __DIR__ . "/config/db.php";
require_once __DIR__ . "/config/auth_helper.php";
require_once __DIR__ . "/ai/_conversations_schema.php";

$requestStartTime = microtime(true);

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

$rawPrompt = trim($data["prompt"] ?? ($data["message"] ?? ($data["content"] ?? "")));
if (empty($rawPrompt)) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Prompt cannot be empty",
        "reply" => "Please type a question or news claim to analyze."
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

// Separate optional UI focus tag from user query for clean history persistence & concise SLM prompting
$focusTag = "";
if (preg_match('/^\[Focus:\s*([^\]]+)\]\s*(.*)$/is', $rawPrompt, $fm)) {
    $focusTag = trim($fm[1]);
    $cleanUserQuery = trim($fm[2]);
} else {
    $cleanUserQuery = $rawPrompt;
}
$cleanUserQuery = trim((string)preg_replace('/\s+/u', ' ', $cleanUserQuery));
$prompt = $rawPrompt;

// Trim incoming conversation history cleanly (keep last 2 turns, bounded per turn for fast CPU prefill)
$rawHistory = is_array($data["history"] ?? null) ? array_slice($data["history"], -2) : [];
$history = [];
foreach ($rawHistory as $turn) {
    if (!is_array($turn)) continue;
    $tRole = $turn["role"] ?? "user";
    $tText = trim((string)($turn["text"] ?? ($turn["content"] ?? "")));
    if ($tText !== "") {
        $cap = ($tRole === "user" || $tRole === "human") ? 160 : 180;
        if (mb_strlen($tText) > $cap) {
            $tText = mb_substr($tText, 0, $cap) . "...";
        }
        $history[] = ["role" => $tRole, "text" => $tText];
    }
}

// Load server-side AI configuration
$aiConfig = file_exists(__DIR__ . "/config/ai_config.php") ? require __DIR__ . "/config/ai_config.php" : [];

$configuredProvider = strtolower($aiConfig["ai_provider"] ?? "local_slm");
$requestedProvider = strtolower(trim($data["provider"] ?? ""));
$selectedProvider = !empty($requestedProvider) ? $requestedProvider : $configuredProvider;

$systemPrompt = "You are TruthLens AI Assistant, a helpful and accurate conversational AI. Directly answer the user's question or solve their problem with clear, concise explanations or step-by-step solutions. Do not output fact-check verdict labels, trust scores, or risk ratings.";
$slmEndpoint = $aiConfig["local_slm_url"] ?? "http://127.0.0.1:5001/chat";

$requestedModel = trim($data["model"] ?? "");

$aiReply = null;
$actualModelUsed = "";
$isLiveModel = false;
$apiErrorMessage = "";

// Detect instant conversational greetings for zero-latency reply
$isGreetingQuery = (bool)preg_match('/^(hi|hello|hey|greetings|good\s+(morning|afternoon|evening)|who\s+are\s+you|what\s+can\s+you\s+do|help|what\s+is\s+truthlens)[\.!\?]?$/i', $cleanUserQuery);

if ($isGreetingQuery) {
    $aiReply = "Hello! 👋 I am **TruthLens AI Assistant**, powered locally by **Qwen 2.5 1.5B**.\n\n" .
               "Ask me any question, problem, or topic and I will give you a direct, clear answer or step-by-step solution.";
    $actualModelUsed = "TruthLens AI (Local SLM Qwen 2.5 1.5B)";
    $selectedProvider = "local_slm";
    $isLiveModel = true;
}

// Route directly to Local SLM (Qwen 2.5 1.5B Instruct on Port 5001) without claim-verification overhead
if (empty($aiReply)) {
    $slmResult = callTruthLensLocalSlmBackend($cleanUserQuery, $history, $systemPrompt, $slmEndpoint);
    if (!empty($slmResult["reply"])) {
        $aiReply = trim((string)$slmResult["reply"]);
        $actualModelUsed = "TruthLens AI (Local SLM Qwen 2.5 1.5B)";
        $selectedProvider = "local_slm";
        $isLiveModel = true;
    } else {
        $apiErrorMessage = $slmResult["error"] ?? "Local SLM microservice unavailable";
    }
}

// Clean error handling if local SLM is unavailable (no verdict/score fabrication)
if (empty($aiReply)) {
    $errCode = 502;
    if (empty($apiErrorMessage)) {
        $apiErrorMessage = "TruthLens AI Assistant could not process the request.";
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

$elapsedSec = round(microtime(true) - $requestStartTime, 3);
$savedConversation = null;

// Persist AI Assistant conversation ONLY in dedicated ai_conversations / ai_messages tables (completely separate from `scans`)
$authenticatedUserId = getAuthenticatedUserId();
if ($authenticatedUserId && $authenticatedUserId > 0 && !empty($cleanUserQuery)) {
    try {
        $reqConvId = isset($data["conversation_id"]) ? (string)$data["conversation_id"] : "";
        $reqConvTitle = isset($data["conversation_title"]) ? (string)$data["conversation_title"] : "";
        $reqUserMsgId = isset($data["user_msg_id"]) ? (string)$data["user_msg_id"] : "";
        $reqAssistantMsgId = isset($data["assistant_msg_id"]) ? (string)$data["assistant_msg_id"] : "";
        $reqUserTime = isset($data["user_timestamp"]) ? (string)$data["user_timestamp"] : date("g:i A");
        $reqAssistantTime = date("g:i A");

        $savedConversation = persistAiConversationTurn(
            $conn,
            $authenticatedUserId,
            $reqConvId,
            $reqConvTitle,
            $reqUserMsgId,
            $cleanUserQuery,
            $reqAssistantMsgId,
            $aiReply,
            $reqUserTime,
            $reqAssistantTime
        );
    } catch (Throwable $dbEx) {
        error_log("TruthLens AI conversation save warning: " . $dbEx->getMessage());
    }
}
$conn->close();

// Return unified, standardized JSON response
echo json_encode([
    "success" => true,
    "message" => "AI response generated successfully",
    "reply" => $aiReply,
    "data" => [
        "reply" => $aiReply,
        "provider" => $selectedProvider,
        "model" => $actualModelUsed,
        "is_live_model" => true,
        "response_time_sec" => $elapsedSec,
        "conversation_id" => $savedConversation["conversation_id"] ?? null,
        "conversation_title" => $savedConversation["title"] ?? null
    ],
    "timestamp" => date("Y-m-d H:i:s")
], JSON_UNESCAPED_SLASHES);

/**
 * Call Local TruthLens SLM Microservice (Qwen 2.5 1.5B GGUF running on Port 5001)
 */
function callTruthLensLocalSlmBackend($prompt, $history = [], $systemPrompt = "", $slmEndpoint = "http://127.0.0.1:5001/chat") {
    $payload = json_encode([
        "prompt" => trim($prompt),
        "history" => is_array($history) ? $history : [],
        "system_prompt" => !empty($systemPrompt) ? $systemPrompt : "You are TruthLens AI Assistant, a helpful and accurate conversational AI.",
        "max_tokens" => 260,
        "temperature" => 0.35
    ], JSON_UNESCAPED_SLASHES);

    $ch = curl_init($slmEndpoint);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ["Content-Type: application/json", "Connection: keep-alive"],
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_CONNECTTIMEOUT => 1
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($httpCode === 200 && !empty($response)) {
        $json = json_decode($response, true);
        if (!empty($json["success"]) && !empty($json["reply"])) {
            return [
                "reply" => $json["reply"],
                "model" => $json["model"] ?? "Qwen2.5-1.5B-Instruct-GGUF-Q4_K_M",
                "metrics" => $json["metrics"] ?? null
            ];
        }
    }

    error_log("TruthLens SLM Microservice error ($httpCode): " . $curlErr);
    return ["reply" => null, "error" => "SLM microservice on port 5001 unavailable ($curlErr)"];
}

/**
 * Intelligent TruthLens Fact-Checking Reasoning & Knowledge Engine
 */
function generateTruthLensAiReply($prompt) {
    $lower = strtolower($prompt);

    if (preg_match('/\b(what\s+is\s+ai|artificial\s+intelligence|machine\s+learning|nlp|what\s+is\s+an\s+ai|how\s+ai\s+works)\b/i', $prompt)) {
        return "🤖 **Artificial Intelligence (AI) Overview:**\n\n" .
               "**Artificial Intelligence (AI)** refers to computing systems engineered to simulate human intelligence—including pattern recognition, natural language comprehension, data synthesis, and problem solving.\n\n" .
               "### How TruthLens Employs AI:\n" .
               "1. **Natural Language Processing (NLP):** Analyzes linguistic cues, clickbait triggers, and sensationalist rhetoric to detect potential misinformation patterns.\n" .
               "2. **Real-Time Evidence Cross-Examination:** Gathers verified reporting from primary journalistic wires, official government records, and peer-reviewed databases.\n" .
               "3. **Transparent Trust Scoring:** Calculates objective factual confidence scores based on multi-source evidence corroboration.\n\n" .
               "💡 *Try submitting a news headline or claim to see TruthLens AI in action!*";
    }

    if (preg_match('/\b(deepfakes?|misinformation|disinformation|fake\s*news|clickbait)\b/i', $prompt)) {
        return "🛡️ **Understanding Digital Misinformation:**\n\n" .
               "• **Misinformation:** Inaccurate or false information shared without harmful intent.\n" .
               "• **Disinformation:** Knowingly fabricated content deliberately spread to manipulate public opinion or cause harm.\n" .
               "• **Deepfakes:** Synthetic media generated by neural networks to falsely depict real individuals.\n" .
               "• **Clickbait:** Sensationalized or exaggerated headlines designed to provoke emotional reactions.\n\n" .
               "💡 *Fact-Checking Tip:* Cross-reference breaking stories across at least three independent Tier-1 journalistic sources before sharing.";
    }

    if (strpos($lower, "health") !== false || strpos($lower, "cure") !== false || strpos($lower, "doctor") !== false || strpos($lower, "vaccine") !== false || strpos($lower, "medical") !== false) {
        return "🏥 **TruthLens AI Health Claim Verification Guide:**\n\n1. **Check Primary Clinical Repositories:** Cross-examine health claims against PubMed, NIH, CDC, or WHO databases rather than social media posts.\n2. **Identify Peer-Reviewed Studies:** Look for randomized controlled trials (RCTs) rather than unverified testimonials or personal blogs.\n3. **Watch for Sensational Buzzwords:** Terms like 'miracle cure', 'secret remedy', or 'doctors don't want you to know' are classic disinformation indicators.";
    } elseif (strpos($lower, "election") !== false || strpos($lower, "politic") !== false || strpos($lower, "vote") !== false || strpos($lower, "government") !== false) {
        return "🏛️ **TruthLens AI Electoral & Political Fact-Check Guide:**\n\n1. **Verify Official Records:** Confirm statements using direct government transcripts, legislative records, or official gazettes.\n2. **Consult Non-Partisan Aggregators:** Cross-reference with FactCheck.org, PolitiFact, and Reuters Fact Check.\n3. **Examine Media Timestamps:** Viral political clips are frequently recycled from past years or different regions to fabricate false narratives.";
    } elseif (strpos($lower, "image") !== false || strpos($lower, "photo") !== false || strpos($lower, "picture") !== false || strpos($lower, "video") !== false) {
        return "🖼️ **TruthLens AI Visual & Deepfake Verification Guide:**\n\n1. **Perform Reverse Image Search:** Search the image on Google Lens, TinEye, or Yandex Images to find its earliest original appearance.\n2. **Inspect AI Artifacts:** Check lighting consistency, ear shapes, hand anatomy, and background distortion.\n3. **Examine Metadata:** Authentic press photos maintain camera EXIF data and timestamps.";
    } elseif (strpos($lower, "fake") !== false || strpos($lower, "spot") !== false || strpos($lower, "how") !== false || strpos($lower, "verify") !== false || strpos($lower, "check") !== false) {
        return "🔍 **TruthLens 5-Step Fact-Checking Protocol:**\n\n1. **Inspect Domain URLs:** Look for spoofed top-level domains (e.g., .co or slight misspellings).\n2. **Check Author Disclosures:** Verified news outlets list reporter credentials and editorial guidelines.\n3. **Cross-Search Outlets:** Ensure multiple independent news organizations confirm the event before sharing.\n4. **Read Beyond Headlines:** Clickbait titles frequently sensationalize or distort the actual story.\n5. **Pause Before Sharing:** Misinformation thrives on emotional reactions and urgency.";
    } else {
        return "✨ **TruthLens Fact-Checking Analysis:**\n\nAnalyzing: \"$prompt\"\n\n1. **Identify the Core Claim:** Separate verifiable empirical assertions from subjective commentary.\n2. **Primary Citation Inspection:** Look for direct links to primary documents, legal filings, or peer-reviewed scientific sources.\n3. **Independent Fact-Checker Databases:** Check whether established fact-checkers (Snopes, AP Fact Check, PolitiFact) have previously flagged this narrative.";
    }
}

/**
 * Local TruthLens AI Assistant: handles greetings, knowledge queries, and live evidence synthesis
 */
function callTruthLensLocalAiAssistant($prompt, $history = [], $systemPrompt = "") {
    $cleanPrompt = preg_replace('/^\[Focus:[^\]]+\]\s*/i', '', trim($prompt));
    $cleanPrompt = preg_replace('/^(?:please\s+)?(?:verify\s+(?:if|whether|that)|check\s+(?:if|whether|that)|is\s+it\s+true\s+that|fact[\-\s]?check\s*:?)\s+/i', '', trim($cleanPrompt));
    
    if (empty($cleanPrompt)) {
        return ["reply" => "Please enter a claim or question for TruthLens to analyze."];
    }

    if (preg_match('/^(hi|hello|hey|greetings|good\s+(morning|afternoon|evening)|who\s+are\s+you|what\s+can\s+you\s+do|help|what\s+is\s+truthlens)[\.!\?]?$/i', $cleanPrompt)) {
        $reply = "Hello! 👋 I am your **TruthLens AI Assistant**.\n\n" .
                 "I am an intelligent fact-checking assistant powered by the TruthLens Local ML Engine and live evidence retrieval. Here is how I can help:\n\n" .
                 "• 🔍 **Fact-Check Claims:** Paste any headline, viral statement, or rumor to verify it against authoritative databases.\n" .
                 "• ⚖️ **Tone & Bias Analysis:** Detect clickbait, sensationalist language, and emotional manipulation.\n" .
                 "• 📊 **Evidence Synthesis:** View verifiable supporting and contradicting sources with clear Trust Scores.\n\n" .
                 "Ask me anything about news verification or submit a claim to analyze!";
        return ["reply" => $reply];
    }

    $lower = strtolower($cleanPrompt);
    if (
        preg_match('/\b(what\s+is\s+ai|artificial\s+intelligence|machine\s+learning|nlp|what\s+is\s+an\s+ai|deepfakes?|misinformation|disinformation|fake\s*news|clickbait)\b/i', $cleanPrompt) ||
        strpos($lower, "how to") !== false || strpos($lower, "how do i") !== false || strpos($lower, "tips") !== false || strpos($lower, "guide") !== false
    ) {
        $guideReply = generateTruthLensAiReply($cleanPrompt);
        return ["reply" => $guideReply];
    }

    $evidenceSynthesizerFile = __DIR__ . "/ml_engine/src/evidence_synthesizer.php";

    if (file_exists($evidenceSynthesizerFile)) {
        require_once $evidenceSynthesizerFile;

        if (!function_exists("splitCompoundClaim")) {
            function splitCompoundClaim($text) {
                $clauses = preg_split('/(?:\s*,\s*and\s+|\s+and\s+|\s*;\s*|\s+whereas\s+|\s+while\s+|\s+but\s+|\s+however\s+)/i', trim($text));
                $subClaims = [];
                foreach ($clauses as $clause) {
                    $clause = trim($clause, " \t\n\r\0\x0B.,;\"");
                    if (mb_strlen($clause) >= 15 && count(explode(' ', $clause)) >= 3) {
                        $subClaims[] = $clause;
                    }
                }
                return !empty($subClaims) ? $subClaims : [trim($text)];
            }
        }

        $subClaims = splitCompoundClaim($cleanPrompt);
        $retrievedEvidence = function_exists("retrieveMultiSourceEvidenceForClaims") ? retrieveMultiSourceEvidenceForClaims($cleanPrompt, $subClaims) : [];
        $mlResult = function_exists("callTruthLensMlPredictor") ? callTruthLensMlPredictor($cleanPrompt) : null;
        $synthesis = function_exists("synthesizeTruthLensFactCheck") ? synthesizeTruthLensFactCheck($cleanPrompt, $subClaims, $retrievedEvidence, $mlResult) : null;

        if (is_array($synthesis)) {
            $verdict = $synthesis["verdict"] ?? "Needs Further Verification";
            $trustScore = $synthesis["trust_score"] ?? null;
            $isInsufficient = !empty($synthesis["is_insufficient_evidence"]) || $trustScore === null;

            $reply = "### 🛡️ TruthLens Fact-Check Summary\n\n";
            $reply .= "**Verdict:** " . $verdict . "  \n";
            if ($isInsufficient || $trustScore === null) {
                $reply .= "**Trust Score:** N/A *(Insufficient verified evidence to calculate numerical score)*\n\n";
            } else {
                $reply .= "**Trust Score:** **{$trustScore}%**\n\n";
            }

            $supporting = $synthesis["supporting_sources"] ?? [];
            $contradicting = $synthesis["contradicting_sources"] ?? [];

            if (!empty($supporting)) {
                $reply .= "#### 🟢 Supporting Evidence\n";
                foreach ($supporting as $src) {
                    $title = htmlspecialchars($src["name"] ?? ($src["title"] ?? "Verified Source"));
                    $pub = $src["domain"] ?? ($src["source"] ?? "Journalistic Wire / Official");
                    $reply .= "- **{$title}** *({$pub})*\n";
                    $excerpt = trim((string)($src["details"] ?? ($src["excerpt"] ?? "")));
                    if ($excerpt !== "") {
                        $reply .= "  > \"" . $excerpt . "\"\n";
                    }
                }
                $reply .= "\n";
            }

            if (!empty($contradicting)) {
                $reply .= "#### 🔴 Contradicting Evidence\n";
                foreach ($contradicting as $src) {
                    $title = htmlspecialchars($src["name"] ?? ($src["title"] ?? "Refuting Source"));
                    $pub = $src["domain"] ?? ($src["source"] ?? "Fact-Check / Official Wire");
                    $reply .= "- **{$title}** *({$pub})*\n";
                    $excerpt = trim((string)($src["details"] ?? ($src["excerpt"] ?? "")));
                    if ($excerpt !== "") {
                        $reply .= "  > \"" . $excerpt . "\"\n";
                    }
                }
                $reply .= "\n";
            }

            if (empty($supporting) && empty($contradicting)) {
                $reply .= "ℹ️ **Notice:** No independent Tier 1–3 journalistic or official sources could definitively corroborate or contradict this statement in real time. We recommend verifying through official databases or reputable news wires.\n\n";
            }

            $mlLabel = $mlResult["prediction"] ?? ($mlResult["label"] ?? "");
            if (!empty($mlLabel)) {
                $label = ucfirst(strtolower((string)$mlLabel));
                $conf = round(($mlResult["confidence_score"] ?? ($mlResult["confidence"] ?? 0)) * 100, 1);
                $reply .= "#### 🧠 Linguistic & Stylistic Analysis\n";
                $reply .= "- **Tone Pattern:** {$label} ({$conf}% confidence)\n";
                $reply .= "- *Note: ML confidence indicates stylistic patterns (e.g. sensationalism or clickbait phrasing); factual veracity is strictly determined by verified evidence above.*\n";
            }

            return ["reply" => $reply];
        }
    }

    return ["reply" => generateTruthLensAiReply($cleanPrompt)];
}
?>
