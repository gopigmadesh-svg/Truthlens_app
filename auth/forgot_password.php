<?php
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/mail.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "POST method required"]);
    exit;
}

$rawInput = file_get_contents("php://input");
$data = json_decode($rawInput, true);
if (!is_array($data)) {
    $data = $_POST;
}

$email = isset($data["email"]) && is_string($data["email"]) ? strtolower(trim($data["email"])) : "";

// Validate email format
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Enter a valid email address (maximum 150 characters)"]);
    exit;
}

// Check if user exists in the registered users table
$userStmt = $conn->prepare("SELECT id, name, email FROM users WHERE LOWER(email) = ? LIMIT 1");
if (!$userStmt) {
    error_log("TruthLens forgot_password user check prep failed: " . $conn->error);
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Failed to process request"]);
    exit;
}

$userStmt->bind_param("s", $email);
$userStmt->execute();
$userResult = $userStmt->get_result();
$user = $userResult ? $userResult->fetch_assoc() : null;
$userStmt->close();

if (!$user) {
    http_response_code(404);
    echo json_encode(["success" => false, "message" => "No account found registered with this email address"]);
    exit;
}

// Verify that SMTP credentials are configured before issuing OTP
if (!truthlens_is_smtp_configured()) {
    http_response_code(503);
    echo json_encode([
        "success" => false,
        "message" => "OTP delivery is unavailable because SMTP credentials are not configured. Please set TRUTHLENS_SMTP_HOST, TRUTHLENS_SMTP_USER, and TRUTHLENS_SMTP_PASS in your environment or .env file."
    ]);
    exit;
}

$mailConfig = truthlens_get_smtp_config();
$expiryMinutes = $mailConfig["expiry_minutes"];
$maxAttempts = $mailConfig["max_attempts"];

// Generate cryptographically secure 6-digit OTP using random_int()
try {
    $otp = (string)random_int(100000, 999999);
} catch (\Throwable $e) {
    error_log("TruthLens random_int failed: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Failed to generate security code"]);
    exit;
}

// Store ONLY a securely hashed OTP in the database (plain OTP is never stored)
$otpHash = password_hash($otp, PASSWORD_DEFAULT);
if (!is_string($otpHash)) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Failed to secure verification code"]);
    exit;
}

$expiresAt = date("Y-m-d H:i:s", time() + ($expiryMinutes * 60));

// Invalidate previous unconsumed OTPs for this email to prevent reuse
$invalidateStmt = $conn->prepare("UPDATE password_resets SET is_used = 1 WHERE LOWER(email) = ? AND is_used = 0");
if ($invalidateStmt) {
    $invalidateStmt->bind_param("s", $email);
    $invalidateStmt->execute();
    $invalidateStmt->close();
}

// Insert the new hashed OTP record with expiry and verification status
$insertStmt = $conn->prepare(
    "INSERT INTO password_resets (email, otp_hash, expires_at, attempts, max_attempts, is_verified, is_used) VALUES (?, ?, ?, 0, ?, 0, 0)"
);
if (!$insertStmt) {
    error_log("TruthLens forgot_password insert prep failed: " . $conn->error);
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Failed to initiate password reset"]);
    exit;
}

$insertStmt->bind_param("sssi", $email, $otpHash, $expiresAt, $maxAttempts);
if (!$insertStmt->execute()) {
    error_log("TruthLens forgot_password insert execute failed: " . $insertStmt->error);
    $insertStmt->close();
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Failed to initiate password reset"]);
    exit;
}

$recordId = (int)$insertStmt->insert_id;
$insertStmt->close();

// Send OTP to registered user's email address via PHPMailer
$userName = $user["name"] ?? "";
try {
    truthlens_send_otp_email($email, $userName, $otp, $expiryMinutes);
} catch (\Throwable $e) {
    error_log("TruthLens email delivery failed: " . $e->getMessage());

    // Invalidate the record since delivery failed
    $rollbackStmt = $conn->prepare("UPDATE password_resets SET is_used = 1 WHERE id = ?");
    if ($rollbackStmt) {
        $rollbackStmt->bind_param("i", $recordId);
        $rollbackStmt->execute();
        $rollbackStmt->close();
    }

    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Failed to send verification email. Please verify your email configuration and try again."
    ]);
    exit;
}

http_response_code(200);
echo json_encode([
    "success" => true,
    "message" => "Verification OTP has been sent to your registered email address.",
    "data" => [
        "email" => $email,
        "expires_in_minutes" => $expiryMinutes
    ]
], JSON_UNESCAPED_SLASHES);

$conn->close();
?>