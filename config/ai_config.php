<?php
/**
 * TruthLens Server-Side AI Configuration
 * 
 * LOCAL AI ARCHITECTURE:
 * TruthLens uses purely local trained AI models and on-device/local backends:
 * - Local Python ML Model (Flask microservice on port 5000 / CLI fallback)
 * - Local Qwen 2.5 1.5B SLM Model (Flask microservice on port 5001)
 * - Local Multi-Source Evidence Verification Pipeline
 * - Google ML Kit On-Device OCR (Android Client)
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
    // Primary Local AI Provider: 'local_slm' (default) or 'local_ml'
    'ai_provider' => truthlens_get_env('TRUTHLENS_AI_PROVIDER', 'local_slm'),
    'local_ml_url' => truthlens_get_env('TRUTHLENS_ML_URL', 'http://127.0.0.1:5000/predict'),
    'local_slm_url' => truthlens_get_env('TRUTHLENS_SLM_URL', 'http://127.0.0.1:5001/chat'),
    'local_slm_model' => truthlens_get_env('TRUTHLENS_SLM_MODEL', 'qwen-2.5-1.5b-instruct'),

    // SSL Verification settings
    'curl_verify_ssl' => truthlens_get_env('TRUTHLENS_CURL_VERIFY_SSL', 'true') === 'true',

    // Fact-Checking Specialist System Prompt (concise for fast local CPU prefill while preserving verification rigor)
    'system_prompt' => truthlens_get_env(
        'TRUTHLENS_SYSTEM_PROMPT',
        "You are TruthLens AI, an objective fact-checking assistant. Never invent facts or sources. Summarize what is confirmed vs unverified, note red flags if any, and explain clearly in 2-4 concise bullet points or sentences."
    )
];
