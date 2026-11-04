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
$newPassword = $data["new_password"] ?? ($data["newPassword"] ?? ($data["password"] ?? null));
$confirmPassword = $data["confirm_password"] ?? ($data["confirmPassword"] ?? null);
$resetToken = isset($data["reset_token"]) && is_string($data["reset_token"]) ? trim($data["reset_token"]) : "";
$otpRaw = $data["otp"] ?? ($data["code"] ?? null);
$otp = ($otpRaw !== null) ? trim((string)$otpRaw) : "";

// Validate email format
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Enter a valid email address (maximum 150 characters)"]);
    exit;
}

// Validate new password
if (!is_string($newPassword) || strlen($newPassword) < 8) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Password must contain at least 8 characters"]);
    exit;
}

// Validate password confirmation
if ($newPassword !== $confirmPassword) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Passwords do not match"]);
    exit;
}

// Check user existence
$userStmt = $conn->prepare("SELECT id FROM users WHERE LOWER(email) = ? LIMIT 1");
if (!$userStmt) {
    error_log("TruthLens reset_password user query prep failed: " . $conn->error);
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Password reset failed"]);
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

// Check for verified, unconsumed OTP record
if ($resetToken !== "") {
    $stmt = $conn->prepare(
        "SELECT id, email, otp_hash, is_verified, is_used, expires_at, verified_at 
         FROM password_resets 
         WHERE LOWER(email) = ? AND reset_token = ? AND is_verified = 1 AND is_used = 0 
         ORDER BY id DESC 
         LIMIT 1"
    );
    $stmt->bind_param("ss", $email, $resetToken);
} else {
    $stmt = $conn->prepare(
        "SELECT id, email, otp_hash, is_verified, is_used, expires_at, verified_at 
         FROM password_resets 
         WHERE LOWER(email) = ? AND is_verified = 1 AND is_used = 0 
         ORDER BY id DESC 
         LIMIT 1"
    );
    $stmt->bind_param("s", $email);
}

if (!$stmt) {
    error_log("TruthLens reset_password check prep failed: " . $conn->error);
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Password reset failed"]);
    exit;
}

$stmt->execute();
$result = $stmt->get_result();
$record = $result ? $result->fetch_assoc() : null;
$stmt->close();

if (!$record) {
    http_response_code(403);
    echo json_encode([
        "success" => false,
        "message" => "Password reset unauthorized. You must verify your OTP before resetting your password."
    ]);
    exit;
}

$recordId = (int)$record["id"];

// Check if verification session has expired (allowed within 15 minutes of verification)
$verifiedTime = !empty($record["verified_at"]) ? strtotime($record["verified_at"]) : 0;
if ($verifiedTime === 0 || (time() - $verifiedTime) > 900) {
    $expStmt = $conn->prepare("UPDATE password_resets SET is_used = 1 WHERE id = ?");
    if ($expStmt) {
        $expStmt->bind_param("i", $recordId);
        $expStmt->execute();
        $expStmt->close();
    }
    http_response_code(410);
    echo json_encode([
        "success" => false,
        "message" => "Verification session has expired. Please verify your OTP again."
    ]);
    exit;
}

// If an OTP was provided in the reset request, verify it matches
if ($otp !== "") {
    if (!password_verify($otp, $record["otp_hash"])) {
        http_response_code(400);
        echo json_encode([
            "success" => false,
            "message" => "Invalid OTP code provided for password reset"
        ]);
        exit;
    }
}

// Securely hash the new password using password_hash()
$passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
if (!is_string($passwordHash)) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Failed to process new password"]);
    exit;
}

// Begin database transaction for safe atomic update
if (!$conn->begin_transaction()) {
    error_log("TruthLens reset_password transaction failed: " . $conn->error);
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Password reset failed"]);
    exit;
}

// 1. Update user password
$updateUserStmt = $conn->prepare("UPDATE users SET password = ? WHERE LOWER(email) = ?");
if (!$updateUserStmt) {
    error_log("TruthLens reset_password user update prep failed: " . $conn->error);
    $conn->rollback();
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Password reset failed"]);
    exit;
}

$updateUserStmt->bind_param("ss", $passwordHash, $email);
if (!$updateUserStmt->execute()) {
    error_log("TruthLens reset_password user update failed: " . $updateUserStmt->error);
    $updateUserStmt->close();
    $conn->rollback();
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Password reset failed"]);
    exit;
}
$updateUserStmt->close();

// 2. Consume OTP record (set is_used = 1, single-use enforcement)
$consumeStmt = $conn->prepare("UPDATE password_resets SET is_used = 1, used_at = NOW() WHERE id = ?");
if ($consumeStmt) {
    $consumeStmt->bind_param("i", $recordId);
    $consumeStmt->execute();
    $consumeStmt->close();
}

// Invalidate any other active reset records for this email
$cleanupStmt = $conn->prepare("UPDATE password_resets SET is_used = 1 WHERE LOWER(email) = ? AND is_used = 0");
if ($cleanupStmt) {
    $cleanupStmt->bind_param("s", $email);
    $cleanupStmt->execute();
    $cleanupStmt->close();
}

if (!$conn->commit()) {
    error_log("TruthLens reset_password commit failed: " . $conn->error);
    $conn->rollback();
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Password reset failed"]);
    exit;
}

http_response_code(200);
echo json_encode([
    "success" => true,
    "message" => "Password has been reset successfully. You can now log in with your new password."
]);

$conn->close();
?>