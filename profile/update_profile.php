<?php
/**
 * TruthLens Misinformation Checker Backend
 * Endpoint: POST /profile/update_profile.php
 * Description: Updates user profile information (name, bio, avatar, language, interests, notifications)
 *              and returns the complete updated profile data.
 */

header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/auth_helper.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "POST method required"]);
    exit;
}

// 1. Parse JSON or Form POST payload
$rawInput = file_get_contents("php://input");
$jsonData = json_decode($rawInput, true);

if (is_array($jsonData)) {
    $data = $jsonData;
} else {
    $data = $_POST;
}

$requestedUserId = isset($data["user_id"]) ? filter_var($data["user_id"], FILTER_VALIDATE_INT) : 0;
$requestedUserId = $requestedUserId === false ? 0 : $requestedUserId;
$email = isset($data["email"]) && is_string($data["email"]) ? trim($data["email"]) : "";

if ((isset($data["email"]) && !is_string($data["email"])) ||
    ($email !== "" && !filter_var($email, FILTER_VALIDATE_EMAIL))) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Invalid email parameter"]);
    exit;
}

$userId = requireAuthenticatedUser($requestedUserId, $data, "update profile");

if (isset($data["name"]) &&
    (!is_string($data["name"]) || trim($data["name"]) === "" || strlen(trim($data["name"])) > 100)) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Name must be a non-empty string of 100 characters or fewer"]);
    exit;
}

if (isset($data["bio"]) && (!is_string($data["bio"]) || strlen(trim($data["bio"])) > 2000)) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Bio must be a string of 2000 characters or fewer"]);
    exit;
}

$avatarVal = $data["avatar_url"] ?? ($data["profile_picture"] ?? null);
if ($avatarVal !== null) {
    $cleanAvatar = is_string($avatarVal) ? trim($avatarVal) : "";
    $isHttpUrl = $cleanAvatar !== "" &&
        preg_match('/^https?:\/\//i', $cleanAvatar) &&
        filter_var($cleanAvatar, FILTER_VALIDATE_URL) !== false;
    $isRelativePath = $cleanAvatar !== "" &&
        preg_match('/^(?:\/(?!\/)|[A-Za-z0-9])[A-Za-z0-9._\/-]*$/', $cleanAvatar) &&
        !preg_match('/(?:^|\/)\.\.(?:\/|$)/', $cleanAvatar);
    if (!is_string($avatarVal) || strlen($cleanAvatar) > 255 ||
        preg_match('/[\r\n]/', $cleanAvatar) ||
        ($cleanAvatar !== "" && !$isHttpUrl && !$isRelativePath)) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "avatar_url must be a valid URL or relative image path"]);
        exit;
    }
}

if (isset($data["theme"]) &&
    (!is_string($data["theme"]) || trim($data["theme"]) === "" || strlen(trim($data["theme"])) > 20)) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Theme must be a non-empty string of 20 characters or fewer"]);
    exit;
}

if (isset($data["language"]) &&
    (!is_string($data["language"]) || trim($data["language"]) === "" || strlen(trim($data["language"])) > 50)) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Language must be a non-empty string of 50 characters or fewer"]);
    exit;
}

if (isset($data["notifications_enabled"]) &&
    filter_var($data["notifications_enabled"], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === null) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "notifications_enabled must be a boolean"]);
    exit;
}

if (isset($data["interests"])) {
    $interestValues = $data["interests"];
    if (is_string($interestValues)) {
        $decodedInterestValues = json_decode($interestValues, true);
        $interestValues = is_array($decodedInterestValues)
            ? $decodedInterestValues
            : array_map("trim", explode(",", $interestValues));
    }
    if (!is_array($interestValues) || count($interestValues) > 20) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Interests must be an array of at most 20 strings"]);
        exit;
    }
    foreach ($interestValues as $interestValue) {
        if (!is_string($interestValue) || trim($interestValue) === "" || strlen(trim($interestValue)) > 50) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Each interest must be a non-empty string of 50 characters or fewer"]);
            exit;
        }
    }
    $data["interests"] = $interestValues;
}

// 2. Identify and verify user
$colAvatarCheck = $conn->query("SHOW COLUMNS FROM `users` LIKE 'avatar_url'");
$hasAvatarCol = ($colAvatarCheck && $colAvatarCheck->num_rows > 0);

$colPicCheck = $conn->query("SHOW COLUMNS FROM `users` LIKE 'profile_picture'");
$hasPicCol = ($colPicCheck && $colPicCheck->num_rows > 0);

$colBioCheck = $conn->query("SHOW COLUMNS FROM `users` LIKE 'bio'");
$hasBioCol = ($colBioCheck && $colBioCheck->num_rows > 0);

$colNameCheck = $conn->query("SHOW COLUMNS FROM `users` LIKE 'name'");
$hasNameCol = ($colNameCheck && $colNameCheck->num_rows > 0);

$findQuery = ($userId > 0)
    ? "SELECT id, email FROM users WHERE id = ? LIMIT 1"
    : "SELECT id, email FROM users WHERE email = ? LIMIT 1";

$findStmt = $conn->prepare($findQuery);
if (!$findStmt) {
    error_log("TruthLens profile update user query preparation failed: " . $conn->error);
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Profile update failed"]);
    exit;
}
if ($userId > 0) {
    $findStmt->bind_param("i", $userId);
} else {
    $findStmt->bind_param("s", $email);
}
if (!$findStmt->execute()) {
    error_log("TruthLens profile update user query failed: " . $findStmt->error);
    $findStmt->close();
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Profile update failed"]);
    exit;
}
$findRes = $findStmt->get_result();

if (!$findRes || $findRes->num_rows === 0) {
    $findStmt->close();
    $conn->close();
    http_response_code(404);
    echo json_encode(["success" => false, "message" => "User account not found"]);
    exit;
}

$userRow = $findRes->fetch_assoc();
$resolvedUserId = (int)$userRow["id"];
$findStmt->close();

if ($email !== "" && strcasecmp((string)($userRow["email"] ?? ""), $email) !== 0) {
    $conn->close();
    http_response_code(403);
    echo json_encode(["success" => false, "message" => "Forbidden: Cannot update another user's profile"]);
    exit;
}

// 3. Update `users` table if name, bio, or avatar provided
$userUpdateFields = [];
$userParams = [];
$userTypes = "";

if (isset($data["name"]) && $hasNameCol) {
    $userUpdateFields[] = "`name` = ?";
    $userParams[] = trim((string)$data["name"]);
    $userTypes .= "s";
}
if (isset($data["name"]) && !$hasNameCol) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "User profile schema is missing the name column"]);
    exit;
}

if (isset($data["bio"]) && $hasBioCol) {
    $userUpdateFields[] = "`bio` = ?";
    $userParams[] = trim((string)$data["bio"]);
    $userTypes .= "s";
}
if (isset($data["bio"]) && !$hasBioCol) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "User profile schema is missing the bio column"]);
    exit;
}

if ($avatarVal !== null) {
    $avatarClean = trim((string)$avatarVal);
    if ($hasAvatarCol) {
        $userUpdateFields[] = "`avatar_url` = ?";
        $userParams[] = $avatarClean;
        $userTypes .= "s";
    }
    if ($hasPicCol) {
        $userUpdateFields[] = "`profile_picture` = ?";
        $userParams[] = $avatarClean;
        $userTypes .= "s";
    }
    if (!$hasAvatarCol && !$hasPicCol) {
        http_response_code(500);
        echo json_encode(["success" => false, "message" => "User profile schema is missing the avatar column"]);
        exit;
    }
}

if (!empty($userUpdateFields)) {
    $userParams[] = $resolvedUserId;
    $userTypes .= "i";
    $sql = "UPDATE `users` SET " . implode(", ", $userUpdateFields) . " WHERE `id` = ?";
    $uStmt = $conn->prepare($sql);
    if (!$uStmt) {
        error_log("TruthLens profile update statement preparation failed: " . $conn->error);
        http_response_code(500);
        echo json_encode(["success" => false, "message" => "Profile update failed"]);
        exit;
    }
    $uStmt->bind_param($userTypes, ...$userParams);
    if (!$uStmt->execute()) {
        error_log("TruthLens profile update statement failed: " . $uStmt->error);
        $uStmt->close();
        http_response_code(500);
        echo json_encode(["success" => false, "message" => "Profile update failed"]);
        exit;
    }
    $uStmt->close();
}

// 4. Update `user_settings` table if language, interests, or notifications provided
$hasSettingsUpdate = (isset($data["language"]) || isset($data["interests"]) || isset($data["notifications_enabled"]) || isset($data["theme"]));

if ($hasSettingsUpdate) {
    // Ensure table exists
    $tableSettings = $conn->query("SHOW TABLES LIKE 'user_settings'");
    if ($tableSettings === false) {
        error_log("TruthLens profile settings check failed: " . $conn->error);
        http_response_code(500);
        echo json_encode(["success" => false, "message" => "Profile update failed"]);
        exit;
    }
    if ($tableSettings->num_rows > 0) {
        // Fetch current settings
        $currStmt = $conn->prepare("SELECT theme, notifications_enabled, language, interests FROM user_settings WHERE user_id = ? LIMIT 1");
        $currTheme = "dark";
        $currNotif = 1;
        $currLang = "English (US)";
        $currInterests = json_encode(["SCIENCE", "TECHNOLOGY", "HEALTH", "CURRENT AFFAIRS"]);

        if (!$currStmt) {
            error_log("TruthLens current settings query preparation failed: " . $conn->error);
            http_response_code(500);
            echo json_encode(["success" => false, "message" => "Profile update failed"]);
            exit;
        }
        $currStmt->bind_param("i", $resolvedUserId);
        if (!$currStmt->execute()) {
            error_log("TruthLens current settings query failed: " . $currStmt->error);
            $currStmt->close();
            http_response_code(500);
            echo json_encode(["success" => false, "message" => "Profile update failed"]);
            exit;
        }
        $currRes = $currStmt->get_result()->fetch_assoc();
        if ($currRes) {
            $currTheme = $currRes["theme"] ?? "dark";
            $currNotif = isset($currRes["notifications_enabled"]) ? (int)$currRes["notifications_enabled"] : 1;
            $currLang = $currRes["language"] ?? "English (US)";
            $currInterests = $currRes["interests"] ?? $currInterests;
        }
        $currStmt->close();

        if (isset($data["theme"])) {
            $currTheme = trim((string)$data["theme"]);
        }
        if (isset($data["notifications_enabled"])) {
            $currNotif = (int)filter_var($data["notifications_enabled"], FILTER_VALIDATE_BOOLEAN);
        }
        if (isset($data["language"])) {
            $currLang = trim((string)$data["language"]);
        }
        if (isset($data["interests"])) {
            $currInterests = json_encode(array_values($data["interests"]));
        }

        $insStmt = $conn->prepare("
            INSERT INTO user_settings (user_id, theme, notifications_enabled, language, interests)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                theme = VALUES(theme),
                notifications_enabled = VALUES(notifications_enabled),
                language = VALUES(language),
                interests = VALUES(interests)
        ");
        if (!$insStmt) {
            error_log("TruthLens profile settings update preparation failed: " . $conn->error);
            http_response_code(500);
            echo json_encode(["success" => false, "message" => "Profile update failed"]);
            exit;
        }
        $insStmt->bind_param("isiss", $resolvedUserId, $currTheme, $currNotif, $currLang, $currInterests);
        if (!$insStmt->execute()) {
            error_log("TruthLens profile settings update failed: " . $insStmt->error);
            $insStmt->close();
            http_response_code(500);
            echo json_encode(["success" => false, "message" => "Profile update failed"]);
            exit;
        }
        $insStmt->close();
    } else {
        http_response_code(500);
        echo json_encode(["success" => false, "message" => "User settings schema is unavailable"]);
        exit;
    }
}

// 5. Query Full Updated Profile Data for Response
$selectFields = "id, name, email, bio, created_at";
if ($hasAvatarCol) $selectFields .= ", avatar_url";
if ($hasPicCol) $selectFields .= ", profile_picture";

$stmt = $conn->prepare("SELECT $selectFields FROM users WHERE id = ? LIMIT 1");
if (!$stmt) {
    error_log("TruthLens updated profile query preparation failed: " . $conn->error);
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Profile update failed"]);
    exit;
}
$stmt->bind_param("i", $resolvedUserId);
if (!$stmt->execute()) {
    error_log("TruthLens updated profile query failed: " . $stmt->error);
    $stmt->close();
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Profile update failed"]);
    exit;
}
$fullUser = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$fullUser) {
    http_response_code(404);
    echo json_encode(["success" => false, "message" => "User account not found"]);
    exit;
}

$finalAvatarUrl = $fullUser["avatar_url"] ?? ($fullUser["profile_picture"] ?? "");
if (!empty($finalAvatarUrl)) {
    $safeOrigin = truthlens_get_safe_origin();
    if (preg_match('/^https?:\/\/[^\/]+(\/.*)$/i', $finalAvatarUrl, $matches)) {
        $finalAvatarUrl = $safeOrigin . $matches[1];
    } elseif (!preg_match('/^https?:\/\//i', $finalAvatarUrl)) {
        $finalAvatarUrl = $safeOrigin . "/" . ltrim($finalAvatarUrl, "/");
    }
}
if (empty($finalAvatarUrl)) {
    $finalAvatarUrl = $fullUser["profile_picture"] ?? "";
}

// Counts from scans and saved_articles
$checksCount = 0;
$tableScans = $conn->query("SHOW TABLES LIKE 'scans'");
if ($tableScans === false) {
    error_log("TruthLens updated profile scan table check failed: " . $conn->error);
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Profile update failed"]);
    exit;
}
if ($tableScans->num_rows > 0) {
    $scanStmt = $conn->prepare("SELECT COUNT(*) AS total_checks FROM scans WHERE user_id = ?");
    if (!$scanStmt) {
        error_log("TruthLens updated profile scan count preparation failed: " . $conn->error);
        http_response_code(500);
        echo json_encode(["success" => false, "message" => "Profile update failed"]);
        exit;
    }
    $scanStmt->bind_param("i", $resolvedUserId);
    if (!$scanStmt->execute()) {
        error_log("TruthLens updated profile scan count failed: " . $scanStmt->error);
        $scanStmt->close();
        http_response_code(500);
        echo json_encode(["success" => false, "message" => "Profile update failed"]);
        exit;
    }
    $scanRes = $scanStmt->get_result()->fetch_assoc();
    $checksCount = (int)($scanRes["total_checks"] ?? 0);
    $scanStmt->close();
}

$savedCount = 0;
$tableSaved = $conn->query("SHOW TABLES LIKE 'saved_articles'");
if ($tableSaved === false) {
    error_log("TruthLens updated profile saved-article table check failed: " . $conn->error);
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Profile update failed"]);
    exit;
}
if ($tableSaved->num_rows > 0) {
    $savedStmt = $conn->prepare("SELECT COUNT(*) AS total_saved FROM saved_articles WHERE user_id = ?");
    if (!$savedStmt) {
        error_log("TruthLens updated profile saved-article count preparation failed: " . $conn->error);
        http_response_code(500);
        echo json_encode(["success" => false, "message" => "Profile update failed"]);
        exit;
    }
    $savedStmt->bind_param("i", $resolvedUserId);
    if (!$savedStmt->execute()) {
        error_log("TruthLens updated profile saved-article count failed: " . $savedStmt->error);
        $savedStmt->close();
        http_response_code(500);
        echo json_encode(["success" => false, "message" => "Profile update failed"]);
        exit;
    }
    $savedRes = $savedStmt->get_result()->fetch_assoc();
    $savedCount = (int)($savedRes["total_saved"] ?? 0);
    $savedStmt->close();
}

// User settings
$interests = ["SCIENCE", "TECHNOLOGY", "HEALTH", "CURRENT AFFAIRS"];
$language = "English (US)";
$notificationsEnabled = true;

$tableSettings = $conn->query("SHOW TABLES LIKE 'user_settings'");
if ($tableSettings === false) {
    error_log("TruthLens updated profile settings table check failed: " . $conn->error);
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Profile update failed"]);
    exit;
}
if ($tableSettings->num_rows > 0) {
    $setStmt = $conn->prepare("SELECT theme, notifications_enabled, language, interests FROM user_settings WHERE user_id = ? LIMIT 1");
    if (!$setStmt) {
        error_log("TruthLens updated profile settings query preparation failed: " . $conn->error);
        http_response_code(500);
        echo json_encode(["success" => false, "message" => "Profile update failed"]);
        exit;
    }
    $setStmt->bind_param("i", $resolvedUserId);
    if (!$setStmt->execute()) {
        error_log("TruthLens updated profile settings query failed: " . $setStmt->error);
        $setStmt->close();
        http_response_code(500);
        echo json_encode(["success" => false, "message" => "Profile update failed"]);
        exit;
    }
    $setRes = $setStmt->get_result()->fetch_assoc();
    if ($setRes) {
        $language = !empty($setRes["language"]) ? $setRes["language"] : "English (US)";
        $notificationsEnabled = (bool)($setRes["notifications_enabled"] ?? 1);
        if (!empty($setRes["interests"])) {
            $decoded = json_decode($setRes["interests"], true);
            if (is_array($decoded) && !empty($decoded)) {
                $interests = $decoded;
            }
        }
    }
    $setStmt->close();
}

$conn->close();

http_response_code(200);
echo json_encode([
    "success" => true,
    "message" => "Profile updated successfully",
    "data" => [
        "id" => $resolvedUserId,
        "name" => $fullUser["name"] ?? "",
        "email" => $fullUser["email"],
        "bio" => $fullUser["bio"] ?? "",
        "avatar_url" => $finalAvatarUrl,
        "profile_picture" => $finalAvatarUrl,
        "account_type" => "Standard Account • Active",
        "checks_count" => $checksCount,
        "saved_count" => $savedCount,
        "topics_count" => count($interests),
        "interests" => $interests,
        "language" => $language,
        "notifications_enabled" => $notificationsEnabled,
        "created_at" => $fullUser["created_at"] ?? null
    ]
], JSON_UNESCAPED_SLASHES);
?>
