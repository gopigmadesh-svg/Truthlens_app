<?php
header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . "/config/db.php";

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "GET method required"]);
    exit;
}

$remoteAddress = $_SERVER["REMOTE_ADDR"] ?? "";
if (!in_array($remoteAddress, ["127.0.0.1", "::1"], true)) {
    http_response_code(403);
    echo json_encode(["success" => false, "message" => "Database setup is available only from localhost"]);
    exit;
}

function setupDatabaseFailure($conn)
{
    error_log("TruthLens database setup failed: " . $conn->error);
    $conn->close();
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Database setup failed"]);
    exit;
}

if (!$conn->query("
    CREATE TABLE IF NOT EXISTS `users` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `name` VARCHAR(100) NULL DEFAULT '',
        `email` VARCHAR(191) NOT NULL UNIQUE,
        `password` VARCHAR(255) NOT NULL,
        `bio` TEXT NULL,
        `avatar_url` VARCHAR(255) NULL,
        `profile_picture` VARCHAR(255) NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
")) {
    setupDatabaseFailure($conn);
}

$userColumns = ["name", "bio", "avatar_url", "profile_picture", "created_at"];
foreach ($userColumns as $column) {
    $result = $conn->query("SHOW COLUMNS FROM `users` LIKE '" . $conn->real_escape_string($column) . "'");
    if (!$result) {
        setupDatabaseFailure($conn);
    }
    if ($result->num_rows === 0) {
        $definitions = [
            "name" => "VARCHAR(100) NULL DEFAULT '' AFTER `id`",
            "bio" => "TEXT NULL AFTER `password`",
            "avatar_url" => "VARCHAR(255) NULL AFTER `bio`",
            "profile_picture" => "VARCHAR(255) NULL AFTER `avatar_url`",
            "created_at" => "TIMESTAMP DEFAULT CURRENT_TIMESTAMP"
        ];
        if (!$conn->query("ALTER TABLE `users` ADD COLUMN `" . $column . "` " . $definitions[$column])) {
            setupDatabaseFailure($conn);
        }
    }
}

if (!$conn->query("
    CREATE TABLE IF NOT EXISTS `scans` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `user_id` INT NULL,
        `title` VARCHAR(255) NOT NULL,
        `content` TEXT NOT NULL,
        `scan_type` VARCHAR(50) DEFAULT 'news',
        `trust_score` INT NOT NULL DEFAULT 50,
        `verdict` VARCHAR(50) NOT NULL DEFAULT 'QUESTIONABLE',
        `reasoning` MEDIUMTEXT NULL,
        `source_credibility` VARCHAR(50) NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_scans_user (`user_id`),
        INDEX idx_scans_created (`created_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
")) {
    setupDatabaseFailure($conn);
}

if (!$conn->query("
    CREATE TABLE IF NOT EXISTS `saved_articles` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `user_id` INT NOT NULL,
        `title` VARCHAR(255) NOT NULL,
        `summary` TEXT NULL,
        `source` VARCHAR(100) NULL,
        `url` VARCHAR(500) NULL,
        `trust_score` INT NOT NULL DEFAULT 70,
        `saved_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_saved_user (`user_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
")) {
    setupDatabaseFailure($conn);
}

if (!$conn->query("
    CREATE TABLE IF NOT EXISTS `user_settings` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `user_id` INT NOT NULL UNIQUE,
        `theme` VARCHAR(20) DEFAULT 'dark',
        `notifications_enabled` TINYINT(1) DEFAULT 1,
        `language` VARCHAR(50) DEFAULT 'English (US)',
        `interests` TEXT NULL,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_settings_user (`user_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
")) {
    setupDatabaseFailure($conn);
}

if (!$conn->query("
    CREATE TABLE IF NOT EXISTS `password_resets` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `email` VARCHAR(191) NOT NULL,
        `otp_hash` VARCHAR(255) NOT NULL,
        `reset_token` VARCHAR(64) NULL,
        `attempts` INT NOT NULL DEFAULT 0,
        `max_attempts` INT NOT NULL DEFAULT 5,
        `is_verified` TINYINT(1) NOT NULL DEFAULT 0,
        `is_used` TINYINT(1) NOT NULL DEFAULT 0,
        `expires_at` DATETIME NOT NULL,
        `verified_at` DATETIME NULL,
        `used_at` DATETIME NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_otp_email (`email`),
        INDEX idx_otp_token (`reset_token`),
        INDEX idx_otp_expires (`expires_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
")) {
    setupDatabaseFailure($conn);
}

echo json_encode([
    "success" => true,
    "message" => "TruthLens database schema verified. Existing records were preserved.",
    "tables" => ["users", "scans", "saved_articles", "user_settings", "password_resets"]
]);

$conn->close();
?>
