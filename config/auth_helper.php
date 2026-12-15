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
        $secretFile = __DIR__ . '/.auth_secret';
        if (file_exists($secretFile)) {
            $secret = trim((string)file_get_contents($secretFile));
        }
        if (empty($secret)) {
            try {
                $secret = bin2hex(random_bytes(32));
                @file_put_contents($secretFile, $secret . "\n", LOCK_EX);
            } catch (Throwable $e) {
                $secret = hash('sha256', __FILE__ . '|' . php_uname('n'));
            }
        }
    }
    return $secret;
}

/**
 * Sanitize HTTP_HOST against Host-header injection and return a safe scheme://host origin.
 */
function truthlens_get_safe_origin() {
    $scheme = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off") ? "https" : "http";
    $rawHost = trim((string)($_SERVER["HTTP_HOST"] ?? "127.0.0.1"));
    if (!preg_match('/^(\[[0-9a-fA-F:]+\]|[a-zA-Z0-9.-]+)(:\d{1,5})?$/', $rawHost, $m)) {
        return $scheme . "://127.0.0.1";
    }

    $hostOnly = strtolower($m[1]);
    $portPart = $m[2] ?? "";
    $allowed = in_array($hostOnly, ["127.0.0.1", "localhost", "[::1]", "10.0.2.2", "10.0.3.2"], true);

    if (!$allowed && filter_var($hostOnly, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        // Allow loopback (127.0.0.0/8) or RFC1918 private LAN IPs used by physical phones on local Wi-Fi
        if (strpos($hostOnly, "127.") === 0 ||
            strpos($hostOnly, "10.") === 0 ||
            strpos($hostOnly, "192.168.") === 0 ||
            preg_match('/^172\.(1[6-9]|2[0-9]|3[0-1])\./', $hostOnly)) {
            $allowed = true;
        }
    }

    if (!$allowed && function_exists('truthlens_get_env')) {
        $extraHosts = array_filter(array_map('trim', explode(',', strtolower((string)truthlens_get_env('TRUTHLENS_ALLOWED_HOSTS', '')))));
        if (in_array($hostOnly, $extraHosts, true)) {
            $allowed = true;
        }
    }

    if (!$allowed) {
        return $scheme . "://127.0.0.1" . $portPart;
    }

    return $scheme . "://" . $hostOnly . $portPart;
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

/**
 * Require a verified authenticated user token (or active session), and reject cross-user access (IDOR).
 * Responds with HTTP 401 or 403 and exits on failure.
 */
function requireAuthenticatedUser($requestedUserId = 0, $bodyData = null, $actionLabel = 'access this resource') {
    $authenticatedUserId = getAuthenticatedUserId();

    if ((!$authenticatedUserId || $authenticatedUserId <= 0) && is_array($bodyData)) {
        $bodyToken = $bodyData["token"] ?? ($bodyData["auth_token"] ?? null);
        if (!empty($bodyToken)) {
            $verified = verifyUserToken($bodyToken);
            if ($verified && $verified > 0) {
                $authenticatedUserId = $verified;
            }
        }
    }

    if (!$authenticatedUserId || $authenticatedUserId <= 0) {
        http_response_code(401);
        echo json_encode([
            "success" => false,
            "message" => "Authentication required to " . $actionLabel
        ]);
        exit;
    }

    $requested = (int)$requestedUserId;
    if ($requested > 0 && $requested !== $authenticatedUserId) {
        http_response_code(403);
        echo json_encode([
            "success" => false,
            "message" => "Forbidden: Cannot " . $actionLabel . " for another user"
        ]);
        exit;
    }

    return $authenticatedUserId;
}

/**
 * Issue a server-side cryptographic recovery token for an authenticated user (signup/login)
 * so the app can authorize Forgot Password on a previously authenticated device without OTP UI.
 * Only the SHA-256 hash is stored in password_resets.reset_token.
 */
function issueDeviceRecoveryToken($conn, $email) {
    $normEmail = strtolower(trim((string)$email));
    if ($normEmail === "" || !$conn) {
        return null;
    }
    try {
        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash("sha256", $rawToken);
    } catch (Throwable $e) {
        error_log("TruthLens device recovery token generation failed: " . $e->getMessage());
        return null;
    }

    $tableCheck = @$conn->query("SHOW TABLES LIKE 'password_resets'");
    if (!$tableCheck || $tableCheck->num_rows === 0) {
        return null;
    }

    $stmt = $conn->prepare(
        "INSERT INTO password_resets (email, otp_hash, reset_token, attempts, max_attempts, is_verified, is_used, expires_at, verified_at)
         VALUES (?, '', ?, 0, 5, 1, 0, DATE_ADD(NOW(), INTERVAL 30 DAY), NOW())"
    );
    if (!$stmt) {
        error_log("TruthLens issueDeviceRecoveryToken prepare failed: " . $conn->error);
        return null;
    }
    $stmt->bind_param("ss", $normEmail, $tokenHash);
    $ok = $stmt->execute();
    $stmt->close();

    return $ok ? $rawToken : null;
}

/**
 * Extract recovery token from X-Recovery-Token header or JSON/form body.
 */
function getRequestRecoveryToken($bodyData = null) {
    $hdr = $_SERVER["HTTP_X_RECOVERY_TOKEN"] ?? null;
    if (!$hdr && function_exists("apache_request_headers")) {
        $headers = apache_request_headers();
        $hdr = $headers["X-Recovery-Token"] ?? ($headers["x-recovery-token"] ?? null);
    }
    if (is_string($hdr) && trim($hdr) !== "") {
        return trim($hdr);
    }
    if (is_array($bodyData)) {
        $cand = $bodyData["recovery_token"] ?? ($bodyData["reset_token"] ?? "");
        if (is_string($cand) && trim($cand) !== "") {
            return trim($cand);
        }
    }
    return "";
}


