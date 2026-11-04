

<?php
/**
 * TruthLens SMTP Mailer & Environment Configuration
 */

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

// Require PHPMailer classes
$phpMailerDir = __DIR__ . "/../libs/PHPMailer/src";
if (file_exists($phpMailerDir . "/PHPMailer.php")) {
    require_once $phpMailerDir . "/Exception.php";
    require_once $phpMailerDir . "/PHPMailer.php";
    require_once $phpMailerDir . "/SMTP.php";
}

/**
 * Load environment variables from .env file if it exists
 */
function truthlens_load_env()
{
    static $loaded = false;
    if ($loaded) {
        return;
    }
    $loaded = true;

    $envPath = __DIR__ . "/../.env";
    if (!file_exists($envPath) || !is_readable($envPath)) {
        return;
    }

    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === "" || strpos($line, "#") === 0) {
            continue;
        }

        $pos = strpos($line, "=");
        if ($pos === false) {
            continue;
        }

        $key = trim(substr($line, 0, $pos));
        $val = trim(substr($line, $pos + 1));

        // Strip surrounding quotes
        if (
            (strlen($val) >= 2 && $val[0] === '"' && $val[strlen($val) - 1] === '"') ||
            (strlen($val) >= 2 && $val[0] === "'" && $val[strlen($val) - 1] === "'")
        ) {
            $val = substr($val, 1, -1);
        }

        if ($key !== "") {
            if (getenv($key) === false) {
                putenv("{$key}={$val}");
            }
            if (!isset($_ENV[$key])) {
                $_ENV[$key] = $val;
            }
            if (!isset($_SERVER[$key])) {
                $_SERVER[$key] = $val;
            }
        }
    }
}

// Load .env automatically
truthlens_load_env();

/**
 * Retrieve SMTP configuration array
 *
 * @return array
 */
function truthlens_get_smtp_config()
{
    truthlens_load_env();

    $host = getenv("TRUTHLENS_SMTP_HOST") ?: (getenv("SMTP_HOST") ?: "");
    $port = (int)(getenv("TRUTHLENS_SMTP_PORT") ?: (getenv("SMTP_PORT") ?: 587));
    $user = getenv("TRUTHLENS_SMTP_USER") ?: (getenv("SMTP_USER") ?: (getenv("TRUTHLENS_SMTP_USERNAME") ?: (getenv("SMTP_USERNAME") ?: "")));
    $pass = getenv("TRUTHLENS_SMTP_PASS") ?: (getenv("SMTP_PASS") ?: (getenv("TRUTHLENS_SMTP_PASSWORD") ?: (getenv("SMTP_PASSWORD") ?: "")));
    $secure = getenv("TRUTHLENS_SMTP_SECURE") ?: (getenv("SMTP_SECURE") ?: "");
    $fromEmail = getenv("TRUTHLENS_SMTP_FROM_EMAIL") ?: (getenv("SMTP_FROM_EMAIL") ?: $user);
    $fromName = getenv("TRUTHLENS_SMTP_FROM_NAME") ?: (getenv("SMTP_FROM_NAME") ?: "TruthLens Misinformation Checker");
    $expiryMinutes = (int)(getenv("TRUTHLENS_OTP_EXPIRY_MINUTES") ?: 10);
    $maxAttempts = (int)(getenv("TRUTHLENS_OTP_MAX_ATTEMPTS") ?: 5);

    if ($secure === "") {
        if ($port === 465) {
            $secure = "ssl";
        } elseif ($port === 587 || $port === 25) {
            $secure = "tls";
        }
    }

    return [
        "host" => trim($host),
        "port" => $port,
        "username" => trim($user),
        "password" => $pass,
        "secure" => strtolower(trim($secure)),
        "from_email" => trim($fromEmail),
        "from_name" => trim($fromName),
        "expiry_minutes" => $expiryMinutes > 0 ? $expiryMinutes : 10,
        "max_attempts" => $maxAttempts > 0 ? $maxAttempts : 5,
    ];
}

/**
 * Check if SMTP is configured
 *
 * @return bool
 */
function truthlens_is_smtp_configured()
{
    $config = truthlens_get_smtp_config();
    return $config["host"] !== "" && $config["username"] !== "" && $config["password"] !== "";
}

/**
 * Instantiate and configure PHPMailer
 *
 * @return PHPMailer
 * @throws Exception
 */
function truthlens_create_mailer()
{
    if (!class_exists("PHPMailer\\PHPMailer\\PHPMailer")) {
        throw new Exception("PHPMailer library is not installed or loaded.");
    }

    $config = truthlens_get_smtp_config();
    if (!truthlens_is_smtp_configured()) {
        throw new Exception(
            "SMTP email credentials are not configured. Set TRUTHLENS_SMTP_HOST, TRUTHLENS_SMTP_USER, and TRUTHLENS_SMTP_PASS in your environment or .env file."
        );
    }

    $mail = new PHPMailer(true);

    // Server settings
    $mail->isSMTP();
    $mail->Host = $config["host"];
    $mail->SMTPAuth = true;
    $mail->Username = $config["username"];
    $mail->Password = $config["password"];
    $mail->Port = $config["port"];
    $mail->CharSet = "UTF-8";
    $mail->Timeout = 15;

    if ($config["secure"] === "ssl" || $config["port"] === 465) {
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
    } else {
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    }

    // Sender
    $fromEmail = filter_var($config["from_email"], FILTER_VALIDATE_EMAIL) ? $config["from_email"] : $config["username"];
    $mail->setFrom($fromEmail, $config["from_name"]);

    return $mail;
}

/**
 * Send OTP Verification Email
 *
 * @param string $toEmail Recipient email address
 * @param string $toName Recipient name
 * @param string $otp 6-digit OTP code
 * @param int $expiryMinutes Validity period in minutes
 * @return bool
 * @throws Exception
 */
function truthlens_send_otp_email($toEmail, $toName, $otp, $expiryMinutes = 10)
{
    $mail = truthlens_create_mailer();
    $config = truthlens_get_smtp_config();

    $mail->addAddress($toEmail, $toName ?: "TruthLens User");
    $mail->isHTML(true);
    $mail->Subject = "TruthLens Verification Code: {$otp}";

    $safeName = htmlspecialchars($toName ?: "TruthLens User", ENT_QUOTES, "UTF-8");
    $safeOtp = htmlspecialchars($otp, ENT_QUOTES, "UTF-8");
    $safeMinutes = (int)$expiryMinutes;

    $htmlContent = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>TruthLens Verification Code</title>
</head>
<body style="margin: 0; padding: 0; background-color: #0f172a; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color: #f8fafc;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color: #0f172a; padding: 40px 20px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" style="max-width: 520px; background-color: #1e293b; border: 1px solid #334155; border-radius: 12px; overflow: hidden; padding: 32px; box-shadow: 0 10px 25px rgba(0,0,0,0.5);">
          <tr>
            <td align="center" style="padding-bottom: 24px;">
              <div style="font-size: 26px; font-weight: 700; color: #38bdf8; letter-spacing: -0.5px;">
                &#128269; TruthLens
              </div>
              <div style="font-size: 13px; color: #94a3b8; margin-top: 4px; text-transform: uppercase; letter-spacing: 1px;">
                Misinformation Checker &amp; Fact Verification
              </div>
            </td>
          </tr>
          <tr>
            <td style="padding-bottom: 16px;">
              <h2 style="margin: 0; font-size: 20px; font-weight: 600; color: #ffffff;">Password Reset Verification</h2>
              <p style="margin: 12px 0 0 0; font-size: 15px; line-height: 1.6; color: #cbd5e1;">
                Hello <strong>{$safeName}</strong>,
              </p>
              <p style="margin: 8px 0 0 0; font-size: 15px; line-height: 1.6; color: #cbd5e1;">
                You requested a password reset for your TruthLens account. Use the verification code below to verify your identity:
              </p>
            </td>
          </tr>
          <tr>
            <td align="center" style="padding: 24px 0;">
              <div style="display: inline-block; background-color: #0f172a; border: 2px solid #0284c7; border-radius: 8px; padding: 16px 36px; letter-spacing: 8px; font-size: 32px; font-weight: 700; color: #38bdf8; font-family: 'Courier New', Courier, monospace;">
                {$safeOtp}
              </div>
            </td>
          </tr>
          <tr>
            <td style="padding-bottom: 24px;">
              <div style="background-color: #0b1329; border-left: 4px solid #f59e0b; padding: 12px 16px; border-radius: 4px; font-size: 13px; color: #fde68a;">
                &#9200; <strong>Expires in {$safeMinutes} minutes.</strong> For your security, this code can only be used once. Never share this code with anyone.
              </div>
              <p style="margin: 16px 0 0 0; font-size: 13px; line-height: 1.6; color: #94a3b8;">
                If you did not request a password reset, you can safely ignore this email. Your password will remain unchanged.
              </p>
            </td>
          </tr>
          <tr>
            <td style="border-top: 1px solid #334155; padding-top: 20px; font-size: 12px; color: #64748b; text-align: center;">
              &copy; TruthLens Misinformation Checker &bull; Automated Security Service
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;

    $plainContent = "TruthLens Misinformation Checker - Password Reset Verification\n\n"
        . "Hello {$toName},\n\n"
        . "Your TruthLens password reset verification code is:\n\n"
        . "    {$otp}\n\n"
        . "This code will expire in {$expiryMinutes} minutes and can only be used once.\n"
        . "If you did not request this code, please ignore this email.\n";

    $mail->Body = $htmlContent;
    $mail->AltBody = $plainContent;

    return $mail->send();
}

