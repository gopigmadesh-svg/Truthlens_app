<?php
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/auth_helper.php";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "message" => "POST method required"
    ]);
    exit;
}

$rawInput = file_get_contents("php://input");
$data = json_decode($rawInput, true);

if (!is_array($data)) {
    $data = $_POST;
}

$email = isset($data["email"]) && is_string($data["email"])
    ? strtolower(trim($data["email"]))
    : "";

$newPassword = $data["new_password"]
    ?? ($data["newPassword"] ?? ($data["password"] ?? null));

$confirmPassword = $data["confirm_password"]
    ?? ($data["confirmPassword"] ?? null);

$rawToken = getRequestRecoveryToken($data);
$authenticatedUserId = getAuthenticatedUserId();
if ((!$authenticatedUserId || $authenticatedUserId <= 0) && is_array($data)) {
    $bodyAuthToken = $data["token"] ?? ($data["auth_token"] ?? null);
    if (is_string($bodyAuthToken) && trim($bodyAuthToken) !== "") {
        $authenticatedUserId = verifyUserToken($bodyAuthToken);
    }
}

// Validate email
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Enter a valid email address"
    ]);
    exit;
}

$hasValidTokenFormat = preg_match('/^[a-f0-9]{64}$/', $rawToken) === 1;
$hasAuthSession = ($authenticatedUserId !== null && $authenticatedUserId > 0);

// Strictly forbid password resets based solely on knowing an email address
if (!$hasValidTokenFormat && !$hasAuthSession) {
    http_response_code(401);
    echo json_encode([
        "success" => false,
        "message" => "Unauthorized: Password reset requires an active account session or a verified device recovery authorization."
    ]);
    exit;
}

// Validate password
if (!is_string($newPassword) || strlen($newPassword) < 8 || strlen($newPassword) > 72) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Password must contain 8 to 72 bytes"
    ]);
    exit;
}

// Confirm password
if (!is_string($confirmPassword) || $newPassword !== $confirmPassword) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Passwords do not match"
    ]);
    exit;
}

// Hash password before transaction
$passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);

if (!is_string($passwordHash)) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Failed to process new password"
    ]);
    exit;
}

$transactionStarted = false;

try {
    $conn->begin_transaction();
    $transactionStarted = true;

    // Confirm that the account exists and lock its row.
    $userStmt = $conn->prepare(
        "SELECT id FROM users WHERE LOWER(TRIM(email)) = ? LIMIT 1 FOR UPDATE"
    );

    $userStmt->bind_param("s", $email);
    $userStmt->execute();

    $userResult = $userStmt->get_result();
    $user = $userResult->fetch_assoc();
    $userStmt->close();

    if (!$user) {
        $conn->rollback();
        $transactionStarted = false;

        http_response_code(403);
        echo json_encode([
            "success" => false,
            "message" => "Password reset authorization is invalid or expired"
        ]);
        exit;
    }

    $userId = (int)$user["id"];
    $authorizedBySession = ($hasAuthSession && $authenticatedUserId === $userId);
    $authorizedByToken = false;
    $matchedRecordId = null;

    if (!$authorizedBySession && $hasValidTokenFormat) {
        $tokenHash = hash("sha256", $rawToken);
        $stmt = $conn->prepare(
            "SELECT id, expires_at
             FROM password_resets
             WHERE LOWER(TRIM(email)) = ?
               AND (reset_token = ? OR reset_token = ?)
               AND is_verified = 1
               AND is_used = 0
             ORDER BY id DESC
             LIMIT 1
             FOR UPDATE"
        );
        $stmt->bind_param("sss", $email, $tokenHash, $rawToken);
        $stmt->execute();
        $result = $stmt->get_result();
        $record = $result->fetch_assoc();
        $stmt->close();

        if ($record) {
            $expiry = strtotime($record["expires_at"]);
            if ($expiry === false || $expiry <= time()) {
                $conn->rollback();
                $transactionStarted = false;

                http_response_code(410);
                echo json_encode([
                    "success" => false,
                    "message" => "Password recovery authorization has expired. Please sign in again on this device."
                ]);
                exit;
            }
            $authorizedByToken = true;
            $matchedRecordId = (int)$record["id"];
        }
    }

    if (!$authorizedBySession && !$authorizedByToken) {
        $conn->rollback();
        $transactionStarted = false;

        http_response_code(403);
        echo json_encode([
            "success" => false,
            "message" => $hasAuthSession
                ? "Forbidden: Authenticated account does not match the submitted email address"
                : "Password reset authorization is invalid or missing for this device"
        ]);
        exit;
    }

    // Update password.
    $updateStmt = $conn->prepare(
        "UPDATE users SET password = ? WHERE id = ?"
    );
    $updateStmt->bind_param("si", $passwordHash, $userId);
    $updateStmt->execute();
    $updateStmt->close();

    // Consume all active recovery/reset records for this email so tokens are single-use.
    $cleanupStmt = $conn->prepare(
        "UPDATE password_resets
         SET is_used = 1, used_at = NOW()
         WHERE LOWER(TRIM(email)) = ?
           AND is_used = 0"
    );
    $cleanupStmt->bind_param("s", $email);
    $cleanupStmt->execute();
    $cleanupStmt->close();

    $conn->commit();
    $transactionStarted = false;

    http_response_code(200);
    echo json_encode([
        "success" => true,
        "message" => "Password has been reset successfully. You can now log in with your new password."
    ]);

} catch (Throwable $e) {

    if ($transactionStarted) {
        try {
            $conn->rollback();
        } catch (Throwable $rollbackError) {
            error_log("TruthLens reset_password rollback failed");
        }
    }

    error_log("TruthLens reset_password processing failed: " . $e->getMessage());

    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Password reset failed. Please try again."
    ]);
}

$conn->close();
?>
