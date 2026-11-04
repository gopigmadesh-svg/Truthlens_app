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
$otpRaw = $data["otp"] ?? ($data["code"] ?? "");
$otp = (is_numeric($otpRaw) || is_string($otpRaw)) ? trim((string)$otpRaw) : "";

// Validate input format
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Enter a valid email address (maximum 150 characters)"]);
    exit;
}

if (!preg_match('/^\d{6}$/', $otp)) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "A valid 6-digit numeric OTP is required"]);
    exit;
}

// Fetch the most recent active (unconsumed) OTP record for this email
$stmt = $conn->prepare(
    "SELECT id, email, otp_hash, attempts, max_attempts, is_verified, is_used, expires_at 
     FROM password_resets 
     WHERE LOWER(email) = ? AND is_used = 0 
     ORDER BY id DESC 
     LIMIT 1"
);
if (!$stmt) {
    error_log("TruthLens verify_otp query prep failed: " . $conn->error);
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Verification failed"]);
    exit;
}

$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();
$record = $result ? $result->fetch_assoc() : null;
$stmt->close();

if (!$record) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "No active OTP request found for this email. Please request a new verification code."
    ]);
    exit;
}

$recordId = (int)$record["id"];
$attempts = (int)$record["attempts"];
$maxAttempts = (int)$record["max_attempts"];
$expiresAtTime = strtotime($record["expires_at"]);

// 1. Check attempt limits
if ($attempts >= $maxAttempts) {
    // Invalidate record
    $lockStmt = $conn->prepare("UPDATE password_resets SET is_used = 1 WHERE id = ?");
    if ($lockStmt) {
        $lockStmt->bind_param("i", $recordId);
        $lockStmt->execute();
        $lockStmt->close();
    }
    http_response_code(429);
    echo json_encode([
        "success" => false,
        "message" => "Too many incorrect attempts. This OTP has been invalidated for security. Please request a new verification code."
    ]);
    exit;
}

// 2. Check expiration
if ($expiresAtTime === false || $expiresAtTime < time()) {
    // Invalidate expired record
    $expStmt = $conn->prepare("UPDATE password_resets SET is_used = 1 WHERE id = ?");
    if ($expStmt) {
        $expStmt->bind_param("i", $recordId);
        $expStmt->execute();
        $expStmt->close();
    }
    http_response_code(410);
    echo json_encode([
        "success" => false,
        "message" => "The verification code has expired. Please request a new code."
    ]);
    exit;
}

// 3. Verify OTP hash using password_verify()
if (!password_verify($otp, $record["otp_hash"])) {
    $newAttempts = $attempts + 1;
    $remaining = max(0, $maxAttempts - $newAttempts);

    if ($remaining <= 0) {
        // Exceeded attempts: mark as used / invalidated
        $updateStmt = $conn->prepare("UPDATE password_resets SET attempts = ?, is_used = 1 WHERE id = ?");
        if ($updateStmt) {
            $updateStmt->bind_param("ii", $newAttempts, $recordId);
            $updateStmt->execute();
            $updateStmt->close();
        }
        http_response_code(400);
        echo json_encode([
            "success" => false,
            "message" => "Invalid verification code. You have reached the maximum attempt limit. Please request a new code."
        ]);
    } else {
        $updateStmt = $conn->prepare("UPDATE password_resets SET attempts = ? WHERE id = ?");
        if ($updateStmt) {
            $updateStmt->bind_param("ii", $newAttempts, $recordId);
            $updateStmt->execute();
            $updateStmt->close();
        }
        http_response_code(400);
        echo json_encode([
            "success" => false,
            "message" => "Invalid verification code. You have {$remaining} attempt(s) remaining."
        ]);
    }
    exit;
}

// 4. Verification successful: generate single-use reset token and mark record as verified
try {
    $resetToken = bin2hex(random_bytes(32));
} catch (\Throwable $e) {
    $resetToken = bin2hex(pack('N4', mt_rand(), mt_rand(), mt_rand(), mt_rand()));
}

$verifyStmt = $conn->prepare(
    "UPDATE password_resets SET is_verified = 1, verified_at = NOW(), reset_token = ? WHERE id = ?"
);
if (!$verifyStmt) {
    error_log("TruthLens verify_otp update prep failed: " . $conn->error);
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Failed to update verification status"]);
    exit;
}

$verifyStmt->bind_param("si", $resetToken, $recordId);
if (!$verifyStmt->execute()) {
    error_log("TruthLens verify_otp update failed: " . $verifyStmt->error);
    $verifyStmt->close();
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Failed to update verification status"]);
    exit;
}
$verifyStmt->close();

http_response_code(200);
echo json_encode([
    "success" => true,
    "message" => "OTP verified successfully. You may now reset your password.",
    "data" => [
        "email" => $email,
        "reset_token" => $resetToken
    ]
], JSON_UNESCAPED_SLASHES);

$conn->close();
?>