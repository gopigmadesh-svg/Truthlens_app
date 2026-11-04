<?php
/**
 * TruthLens Server-Side AI Configuration
 * 
 * SECURITY NOTICE:
 * Keep all API keys securely on the backend server.
 * NEVER expose or hardcode API keys in the Android client code or API responses.
 */

// Helper to load root .env or .ev file if present
$rootFolder = dirname(__DIR__);
$envCandidateFiles = [$rootFolder . DIRECTORY_SEPARATOR . '.env', $rootFolder . DIRECTORY_SEPARATOR . '.ev'];
$fileEnv = [];

foreach ($envCandidateFiles as $envFile) {
    if (file_exists($envFile) && is_readable($envFile)) {
        $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines !== false) {
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '' || strpos($line, '#') === 0) continue;
                if (strpos($line, '=') !== false) {
                    list($key, $val) = explode('=', $line, 2);
                    $trimmedKey = trim($key);
                    $trimmedVal = trim($val, " \t\n\r\0\x0B\"'");
                    if (!empty($trimmedVal) || !isset($fileEnv[$trimmedKey])) {
                        $fileEnv[$trimmedKey] = $trimmedVal;
                    }
                } elseif (strlen($line) > 20 && empty($fileEnv['GEMINI_API_KEY'])) {
                    // Raw API key without assignment
                    $fileEnv['GEMINI_API_KEY'] = $line;
                }
            }
        }
    }
}

// Store in superglobal $GLOBALS so truthlens_get_env always resolves regardless of include scope
$GLOBALS['TRUTHLENS_FILE_ENV'] = $fileEnv;

if (!function_exists('truthlens_get_env')) {
    function truthlens_get_env($key, $default = '') {
        $fileEnv = $GLOBALS['TRUTHLENS_FILE_ENV'] ?? [];
        $val = getenv($key);
        if ($val !== false && $val !== '') {
            return $val;
        }
        if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
            return $_ENV[$key];
        }
        if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
            return $_SERVER[$key];
        }
        if (isset($fileEnv[$key]) && $fileEnv[$key] !== '') {
            return $fileEnv[$key];
        }
        return $default;
    }
}

return [
    // Primary AI Provider: 'local_ml' (default), 'gemini' or 'openai'
    'ai_provider' => truthlens_get_env('TRUTHLENS_AI_PROVIDER', 'local_ml'),
    'local_ml_url' => truthlens_get_env('TRUTHLENS_ML_URL', 'http://127.0.0.1:5000/predict'),

    // Google Gemini API Configuration (Get your key at https://aistudio.google.com/)
    // Securely loaded from .env or environment variables. No hardcoded fallback.
    'gemini_api_key' => truthlens_get_env('GEMINI_API_KEY', ''),
    'gemini_model' => truthlens_get_env('GEMINI_MODEL', 'gemini-3.1-flash-lite'),

    // OpenAI API Configuration (Optional)
    'openai_api_key' => truthlens_get_env('OPENAI_API_KEY', ''),
    'openai_model' => truthlens_get_env('OPENAI_MODEL', 'gpt-4o-mini'),

    // SSL Verification:
    // Kept enabled for secure production communication.
    // Local XAMPP environments use curl.cainfo / openssl.cafile pointing to curl-ca-bundle.crt in php.ini.
    'curl_verify_ssl' => truthlens_get_env('TRUTHLENS_CURL_VERIFY_SSL', 'true') === 'true',

    // Fact-Checking Specialist System Prompt
    'system_prompt' => truthlens_get_env(
        'TRUTHLENS_SYSTEM_PROMPT',
        "You are TruthLens AI Assistant, an expert AI specialized in detecting fake news, misinformation, verifying sources, evaluating claims, analyzing media bias, and guiding users with evidence-based fact-checking.

Your mission:
1. Provide objective, balanced, and evidence-driven responses.
2. When a user asks about a claim or news story, outline:
   - What is verifiable and confirmed
   - What remains unverified, questionable, or lacks primary evidence
   - Red flags or sensationalist language (if detected)
   - Specific, reputable sources or databases they can consult to verify it independently
3. Be concise, well-structured, and helpful. Use clear bullet points and bold highlights for readability.
4. If a claim is clearly false or debunked, state it objectively with context. If true or nuanced, explain the evidence."
    )
];
