<?php
/**
 * Shared schema & persistence helpers for dedicated AI Assistant conversation storage.
 * Completely isolated from the `scans` table (main Scan History).
 */

function ensureAiConversationsSchema($conn) {
    if (!$conn) {
        return false;
    }

    $sqlConv = "CREATE TABLE IF NOT EXISTS ai_conversations (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        client_uuid VARCHAR(64) NOT NULL,
        user_id INT NOT NULL,
        title VARCHAR(180) NOT NULL DEFAULT 'New Chat',
        is_custom_title TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_ai_user_conv (user_id, client_uuid),
        INDEX idx_ai_user_updated (user_id, updated_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    if (!$conn->query($sqlConv)) {
        error_log("TruthLens ai_conversations table creation error: " . $conn->error);
        return false;
    }

    $sqlMsg = "CREATE TABLE IF NOT EXISTS ai_messages (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        conversation_id BIGINT UNSIGNED NOT NULL,
        client_msg_id VARCHAR(64) NOT NULL,
        role VARCHAR(16) NOT NULL,
        content LONGTEXT NOT NULL,
        is_error TINYINT(1) NOT NULL DEFAULT 0,
        display_time VARCHAR(32) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_ai_conv_msg (conversation_id, client_msg_id),
        INDEX idx_ai_conv_id (conversation_id, id),
        CONSTRAINT fk_ai_messages_conv FOREIGN KEY (conversation_id)
            REFERENCES ai_conversations(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    if (!$conn->query($sqlMsg)) {
        error_log("TruthLens ai_messages table creation error: " . $conn->error);
        return false;
    }

    return true;
}

function normalizeAiClientId($raw, $fallbackPrefix = "id") {
    $val = is_string($raw) ? trim($raw) : "";
    if ($val !== "" && preg_match('/^[a-zA-Z0-9_\-]{4,64}$/', $val)) {
        return $val;
    }
    try {
        return $fallbackPrefix . "_" . bin2hex(random_bytes(8));
    } catch (Throwable $e) {
        return $fallbackPrefix . "_" . uniqid();
    }
}

function deriveAiConversationTitle($text) {
    $clean = trim((string)preg_replace('/^\[Focus:\s*[^\]]+\]\s*/i', '', (string)$text));
    $clean = trim((string)preg_replace('/\s+/u', ' ', $clean));
    if ($clean === "") {
        return "New Chat";
    }
    if (mb_strlen($clean) > 56) {
        return rtrim(mb_substr($clean, 0, 53)) . "...";
    }
    return $clean;
}

function persistAiConversationTurn(
    $conn,
    $userId,
    $clientUuid,
    $customTitle,
    $userMsgId,
    $userText,
    $assistantMsgId,
    $assistantText,
    $displayTimeUser = "",
    $displayTimeAssistant = ""
) {
    if (!$conn || (int)$userId <= 0 || trim((string)$userText) === "") {
        return null;
    }
    if (!ensureAiConversationsSchema($conn)) {
        return null;
    }

    $convUuid = normalizeAiClientId($clientUuid, "conv");
    $uMsgId = normalizeAiClientId($userMsgId, "u");
    $aMsgId = normalizeAiClientId($assistantMsgId, "a");

    // Look up existing conversation owned by this user
    $convDbId = 0;
    $resolvedTitle = "";
    $findStmt = $conn->prepare("SELECT id, title, is_custom_title FROM ai_conversations WHERE user_id = ? AND client_uuid = ? LIMIT 1");
    if ($findStmt) {
        $findStmt->bind_param("is", $userId, $convUuid);
        $findStmt->execute();
        $res = $findStmt->get_result();
        if ($row = $res->fetch_assoc()) {
            $convDbId = (int)$row["id"];
            $resolvedTitle = (string)$row["title"];
        }
        $findStmt->close();
    }

    if ($convDbId <= 0) {
        $resolvedTitle = (is_string($customTitle) && trim($customTitle) !== "" && trim($customTitle) !== "New Chat")
            ? mb_substr(trim($customTitle), 0, 160)
            : deriveAiConversationTitle($userText);
        $isCustom = (is_string($customTitle) && trim($customTitle) !== "" && trim($customTitle) !== "New Chat") ? 1 : 0;
        $insConv = $conn->prepare("INSERT INTO ai_conversations (client_uuid, user_id, title, is_custom_title) VALUES (?, ?, ?, ?)");
        if (!$insConv) {
            return null;
        }
        $insConv->bind_param("sisi", $convUuid, $userId, $resolvedTitle, $isCustom);
        if ($insConv->execute()) {
            $convDbId = (int)$insConv->insert_id;
        }
        $insConv->close();
    } else {
        $touchStmt = $conn->prepare("UPDATE ai_conversations SET updated_at = CURRENT_TIMESTAMP WHERE id = ?");
        if ($touchStmt) {
            $touchStmt->bind_param("i", $convDbId);
            $touchStmt->execute();
            $touchStmt->close();
        }
    }

    if ($convDbId <= 0) {
        return null;
    }

    // Save user prompt turn
    $roleUser = "user";
    $errFlagZero = 0;
    $dispU = mb_substr(trim((string)$displayTimeUser), 0, 32);
    $insMsg = $conn->prepare(
        "INSERT INTO ai_messages (conversation_id, client_msg_id, role, content, is_error, display_time)
         VALUES (?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE content = VALUES(content)"
    );
    if ($insMsg) {
        $insMsg->bind_param("isssis", $convDbId, $uMsgId, $roleUser, $userText, $errFlagZero, $dispU);
        $insMsg->execute();
        $insMsg->close();
    }

    // Save assistant reply turn
    if (trim((string)$assistantText) !== "") {
        $roleAi = "assistant";
        $dispA = mb_substr(trim((string)$displayTimeAssistant), 0, 32);
        $insReply = $conn->prepare(
            "INSERT INTO ai_messages (conversation_id, client_msg_id, role, content, is_error, display_time)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE content = VALUES(content)"
        );
        if ($insReply) {
            $insReply->bind_param("isssis", $convDbId, $aMsgId, $roleAi, $assistantText, $errFlagZero, $dispA);
            $insReply->execute();
            $insReply->close();
        }
    }

    return [
        "conversation_id" => $convUuid,
        "title" => $resolvedTitle
    ];
}
?>
