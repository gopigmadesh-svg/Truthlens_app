<?php
/**
 * TruthLens Authentication Helper
 * Provides cryptographically signed HMAC-SHA256 user authentication tokens
 * and verifies caller identity to prevent IDOR and privilege escalation.
 */

if (!function_exists('truthlens_get_env')) {
    $aiConfigFile = __DIR__ . '/ai_config.php';
    if (file_exists($aiConfigFile)) {
        require_once $aiConfigFile;
    }
}

function getAuthSecretKey() {
    $secret = '';
    if (function_exists('truthlens_get_env')) {
        $secret = truthlens_get_env('AUTH_SECRET_KEY', '');
    }
    if (empty($secret)) {
        $secret = getenv('AUTH_SECRET_KEY');
    }
    if (empty($secret)) {
        $secret = 'truthlens_hmac_secret_key_prod_v2_9f83a21b';
    }
    return $secret;
}

function generateUserToken($userId, $email) {
    $header = rtrim(strtr(base64_encode(json_encode(["alg" => "HS256", "typ" => "JWT"])), '+/', '-_'), '=');
    $payload = [
        "uid" => (int)$userId,
        "email" => strtolower(trim($email)),
        "iat" => time(),
        "exp" => time() + (30 * 86400) // 30 days validity
    ];
    $body = rtrim(strtr(base64_encode(json_encode($payload)), '+/', '-_'), '=');
    $secret = getAuthSecretKey();
    $signature = hash_hmac("sha256", "$header.$body", $secret);
    return "$header.$body.$signature";
}

function verifyUserToken($token) {
    if (empty($token) || !is_string($token)) {
        return null;
    }

    $token = trim($token);
    // Strip "Bearer " prefix if included
    if (stripos($token, "Bearer ") === 0) {
        $token = trim(substr($token, 7));
    }

    $parts = explode(".", $token);
    if (count($parts) !== 3) {
        return null;
    }

    list($header, $body, $signature) = $parts;
    $secret = getAuthSecretKey();
    $expectedSig = hash_hmac("sha256", "$header.$body", $secret);

    if (!hash_equals($expectedSig, $signature)) {
        return null; // Invalid signature
    }

    // Decode payload
    $remainder = strlen($body) % 4;
    if ($remainder) {
        $body .= str_repeat('=', 4 - $remainder);
    }
    $json = base64_decode(strtr($body, '-_', '+/'));
    $payload = json_decode($json, true);

    if (!is_array($payload) || empty($payload["uid"])) {
        return null;
    }

    // Check expiration
    if (isset($payload["exp"]) && time() > (int)$payload["exp"]) {
        return null; // Expired
    }

    return (int)$payload["uid"];
}

function getAuthenticatedUserId() {
    $token = null;

    // 1. Check Authorization header
    $authHeader = $_SERVER["HTTP_AUTHORIZATION"] ?? ($_SERVER["REDIRECT_HTTP_AUTHORIZATION"] ?? null);
    if (!$authHeader && function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        $authHeader = $headers["Authorization"] ?? ($headers["authorization"] ?? null);
    }
    if ($authHeader && stripos($authHeader, "Bearer ") === 0) {
        $token = trim(substr($authHeader, 7));
    }

    // 2. Check X-Auth-Token header
    if (!$token) {
        $token = $_SERVER["HTTP_X_AUTH_TOKEN"] ?? null;
    }

    // 3. Check query parameters or body parameters
    if (!$token) {
        $token = $_GET["token"] ?? ($_GET["auth_token"] ?? ($_POST["token"] ?? ($_POST["auth_token"] ?? null)));
    }

    if ($token) {
        $verifiedUserId = verifyUserToken($token);
        if ($verifiedUserId && $verifiedUserId > 0) {
            return $verifiedUserId;
        }
    }

    // 4. Check active PHP session if available
    if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION["user_id"])) {
        return (int)$_SESSION["user_id"];
    }

    return null;
}

