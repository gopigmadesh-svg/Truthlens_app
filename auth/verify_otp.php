
<?php
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../config/db.php";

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

$otpRaw = $data["otp"] ?? ($data["code"] ?? "");
$otp = (is_string($otpRaw) || is_numeric($otpRaw))
    ? trim((string)$otpRaw)
    : "";

// Validate email
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Enter a valid email address"
    ]);
    exit;
}

// Validate OTP format
if (!preg_match('/^\d{6}$/', $otp)) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "A valid 6-digit OTP is required"
    ]);
    exit;
}

// Generate a cryptographically secure reset token.
// If secure randomness fails, stop instead of using an insecure fallback.
try {
    $resetToken = bin2hex(random_bytes(32));
} catch (Throwable $e) {
    error_log("TruthLens verify_otp secure token generation failed");
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Verification temporarily unavailable"
    ]);
    exit;
}

$transactionStarted = false;

try {
    $conn->begin_transaction();
    $transactionStarted = true;

    // Lock the latest active OTP record during verification.
    $stmt = $conn->prepare(
        "SELECT id, otp_hash, attempts, max_attempts,
                is_verified, is_used, expires_at
         FROM password_resets
         WHERE LOWER(email) = ? AND is_used = 0
         ORDER BY id DESC
         LIMIT 1
         FOR UPDATE"
    );

    $stmt->bind_param("s", $email);
    $stmt->execute();

    $result = $stmt->get_result();
    $record = $result->fetch_assoc();
    $stmt->close();

    if (!$record) {
        $conn->rollback();
        $transactionStarted = false;

        http_response_code(400);
        echo json_encode([
            "success" => false,
            "message" => "No active OTP request found. Please request a new code."
        ]);
        exit;
    }

    $recordId = (int)$record["id"];
    $attempts = (int)$record["attempts"];
    $maxAttempts = (int)$record["max_attempts"];
    $expiresAt = strtotime($record["expires_at"]);

    // Reject OTP records already verified.
    if ((int)$record["is_verified"] === 1) {
        $conn->rollback();
        $transactionStarted = false;

        http_response_code(409);
        echo json_encode([
            "success" => false,
            "message" => "This OTP has already been verified. Continue with password reset."
        ]);
        exit;
    }

    // Reject exhausted attempt limits.
    if ($maxAttempts <= 0 || $attempts >= $maxAttempts) {
        $lockStmt = $conn->prepare(
            "UPDATE password_resets
             SET is_used = 1
             WHERE id = ?"
        );
        $lockStmt->bind_param("i", $recordId);
        $lockStmt->execute();
        $lockStmt->close();

        $conn->commit();
        $transactionStarted = false;

        http_response_code(429);
        echo json_encode([
            "success" => false,
            "message" => "Too many attempts. Please request a new OTP."
        ]);
        exit;
    }

    // Reject expired OTP.
    if ($expiresAt === false || $expiresAt <= time()) {
        $expStmt = $conn->prepare(
            "UPDATE password_resets
             SET is_used = 1
             WHERE id = ?"
        );
        $expStmt->bind_param("i", $recordId);
        $expStmt->execute();
        $expStmt->close();

        $conn->commit();
        $transactionStarted = false;

        http_response_code(410);
        echo json_encode([
            "success" => false,
            "message" => "OTP expired. Please request a new code."
        ]);
        exit;
    }

    // Verify OTP hash.
    if (!password_verify($otp, $record["otp_hash"])) {
        $newAttempts = $attempts + 1;
        $invalidate = ($newAttempts >= $maxAttempts);

        $updateStmt = $conn->prepare(
            "UPDATE password_resets
             SET attempts = ?, is_used = ?
             WHERE id = ?"
        );

        $usedValue = $invalidate ? 1 : 0;

        $updateStmt->bind_param(
            "iii",
            $newAttempts,
            $usedValue,
            $recordId
        );

        $updateStmt->execute();
        $updateStmt->close();

        $conn->commit();
        $transactionStarted = false;

        http_response_code($invalidate ? 429 : 400);
        echo json_encode([
            "success" => false,
            "message" => $invalidate
                ? "Maximum OTP attempts reached. Please request a new code."
                : "Invalid OTP. Please try again."
        ]);
        exit;
    }

    // OTP is valid. Save verified state and reset token.
    $verifyStmt = $conn->prepare(
        "UPDATE password_resets
         SET is_verified = 1,
             verified_at = NOW(),
             reset_token = ?
         WHERE id = ?
           AND is_used = 0
           AND is_verified = 0"
    );

    $verifyStmt->bind_param("si", $resetToken, $recordId);
    $verifyStmt->execute();

    if ($verifyStmt->affected_rows !== 1) {
        $verifyStmt->close();
        throw new RuntimeException("OTP verification state was not updated");
    }

    $verifyStmt->close();

    $conn->commit();
    $transactionStarted = false;

    http_response_code(200);
    echo json_encode([
        "success" => true,
        "message" => "OTP verified successfully. You may now reset your password.",
        "data" => [
            "email" => $email,
            "reset_token" => $resetToken
        ]
    ], JSON_UNESCAPED_SLASHES);

} catch (Throwable $e) {

    if ($transactionStarted) {
        try {
            $conn->rollback();
        } catch (Throwable $rollbackError) {
            error_log("TruthLens verify_otp rollback failed");
        }
    }

    error_log("TruthLens verify_otp processing failed: " . $e->getMessage());

    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "OTP verification failed. Please try again."
    ]);
}

$conn->close();
?>
