<?php
header("Content-Type: application/json; charset=UTF-8");

function uploadResponse($status, $success, $message, $data = null)
{
    http_response_code($status);
    $response = ["success" => $success, "message" => $message];
    if ($data !== null) {
        $response["data"] = $data;
        if (isset($data["avatar_url"])) {
            $response["profile_picture_url"] = $data["avatar_url"];
        }
    }
    echo json_encode($response, JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    uploadResponse(405, false, "POST method required");
}

require_once __DIR__ . "/config/db.php";

$userId = isset($_POST["user_id"]) ? filter_var($_POST["user_id"], FILTER_VALIDATE_INT) : false;
if ($userId === false || $userId <= 0) {
    if (!empty($_POST["email"]) && is_string($_POST["email"])) {
        $email = trim($_POST["email"]);
        $emailStmt = $conn->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(?) LIMIT 1");
        if ($emailStmt) {
            $emailStmt->bind_param("s", $email);
            $emailStmt->execute();
            $res = $emailStmt->get_result();
            if ($row = $res->fetch_assoc()) {
                $userId = (int)$row["id"];
            }
            $emailStmt->close();
        }
    }
}

if ($userId === false || $userId <= 0) {
    uploadResponse(400, false, "A valid user_id form field is required");
}

if (!isset($_FILES["profile_picture"])) {
    uploadResponse(400, false, "The profile_picture file field is required");
}

$file = $_FILES["profile_picture"];
if ($file["error"] !== UPLOAD_ERR_OK) {
    if ($file["error"] === UPLOAD_ERR_INI_SIZE || $file["error"] === UPLOAD_ERR_FORM_SIZE) {
        uploadResponse(413, false, "The uploaded file exceeds the 5 MB limit or the server upload limit");
    }
    if ($file["error"] === UPLOAD_ERR_NO_FILE) {
        uploadResponse(400, false, "No profile picture was selected");
    }
    uploadResponse(400, false, "The file upload did not complete successfully");
}

$maxBytes = 5 * 1024 * 1024;
if (!isset($file["size"]) || $file["size"] < 1 || $file["size"] > $maxBytes ||
    !is_uploaded_file($file["tmp_name"])) {
    uploadResponse(400, false, "The uploaded file is empty, invalid, or larger than 5 MB");
}

$extension = strtolower(pathinfo($file["name"] ?? "", PATHINFO_EXTENSION));
$extensionMimeTypes = [
    "jpg" => "image/jpeg",
    "jpeg" => "image/jpeg",
    "png" => "image/png",
    "webp" => "image/webp"
];
if (!isset($extensionMimeTypes[$extension])) {
    uploadResponse(400, false, "Only JPEG, PNG, and WEBP image files are allowed");
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$detectedMime = $finfo->file($file["tmp_name"]);
$imageInfo = @getimagesize($file["tmp_name"]);
if ($detectedMime !== $extensionMimeTypes[$extension] ||
    $imageInfo === false ||
    ($imageInfo["mime"] ?? "") !== $extensionMimeTypes[$extension]) {
    uploadResponse(400, false, "The uploaded file content does not match an allowed image type");
}

$userStmt = $conn->prepare("SELECT id FROM users WHERE id = ? LIMIT 1");
if (!$userStmt) {
    error_log("TruthLens upload user query preparation failed: " . $conn->error);
    uploadResponse(500, false, "Profile picture upload failed");
}
$userStmt->bind_param("i", $userId);
if (!$userStmt->execute()) {
    error_log("TruthLens upload user query failed: " . $userStmt->error);
    $userStmt->close();
    uploadResponse(500, false, "Profile picture upload failed");
}
$userResult = $userStmt->get_result();
$userExists = $userResult && $userResult->num_rows === 1;
$userStmt->close();
if (!$userExists) {
    uploadResponse(404, false, "User account not found");
}

$uploadDirectory = __DIR__ . DIRECTORY_SEPARATOR . "uploads" . DIRECTORY_SEPARATOR . "profile_pictures";
if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
    error_log("TruthLens profile picture upload directory could not be created");
    uploadResponse(500, false, "Profile picture storage is unavailable");
}

try {
    $filename = "user_" . $userId . "_" . bin2hex(random_bytes(16)) . "." . $extension;
} catch (Throwable $exception) {
    error_log("TruthLens profile picture filename generation failed");
    uploadResponse(500, false, "Profile picture upload failed");
}

$destination = $uploadDirectory . DIRECTORY_SEPARATOR . $filename;
if (!move_uploaded_file($file["tmp_name"], $destination)) {
    error_log("TruthLens profile picture could not be moved to storage");
    uploadResponse(500, false, "Profile picture could not be stored");
}

$documentRoot = realpath($_SERVER["DOCUMENT_ROOT"] ?? "");
$backendRoot = realpath(__DIR__);
if ($documentRoot === false || $backendRoot === false ||
    strncasecmp($backendRoot, $documentRoot, strlen($documentRoot)) !== 0) {
    unlink($destination);
    error_log("TruthLens backend is not located under the configured document root");
    uploadResponse(500, false, "Profile picture URL could not be generated");
}

$applicationPath = trim(str_replace("\\", "/", substr($backendRoot, strlen($documentRoot))), "/");
$avatarRelUrl = "/" . ($applicationPath !== "" ? $applicationPath . "/" : "") .
    "uploads/profile_pictures/" . $filename;

$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https" : "http";
$host = $_SERVER['HTTP_HOST'] ?? "127.0.0.1";
$fullAvatarUrl = $protocol . "://" . $host . $avatarRelUrl;

$updateStmt = $conn->prepare(
    "UPDATE users SET avatar_url = ?, profile_picture = ? WHERE id = ?"
);
if (!$updateStmt) {
    unlink($destination);
    error_log("TruthLens profile picture update preparation failed: " . $conn->error);
    uploadResponse(500, false, "Profile picture database update failed");
}

$updateStmt->bind_param("ssi", $fullAvatarUrl, $fullAvatarUrl, $userId);
if (!$updateStmt->execute() || $updateStmt->affected_rows !== 1) {
    error_log("TruthLens profile picture database update failed: " . $updateStmt->error);
    $updateStmt->close();
    unlink($destination);
    uploadResponse(500, false, "Profile picture database update failed");
}
$updateStmt->close();
$conn->close();

uploadResponse(200, true, "Profile picture uploaded successfully", [
    "user_id" => (int)$userId,
    "avatar_url" => $fullAvatarUrl,
    "profile_picture_url" => $fullAvatarUrl,
    "relative_path" => $avatarRelUrl,
    "file_name" => $filename
]);
?>