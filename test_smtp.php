<?php

require_once __DIR__ . "/config/mail.php";

try {
    if (!truthlens_is_smtp_configured()) {
        exit("SMTP CONFIGURATION MISSING");
    }

    $mail = truthlens_create_mailer();
    $mail->SMTPDebug = 0;

    if ($mail->smtpConnect()) {
        echo "SMTP CONNECTION SUCCESS";
        $mail->smtpClose();
    } else {
        echo "SMTP CONNECTION FAILED";
    }

} catch (Throwable $e) {
    echo "SMTP ERROR: " . $e->getMessage();
}