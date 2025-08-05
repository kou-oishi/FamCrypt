<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/vendor/autoload.php';

// mail_auth.php
// Utility functions for email verification flow

// Directory to store temporary tokens
define('MAIL_AUTH_TMPDIR', __DIR__ . '/tmp_email_changes');

// Ensure tmp dir exists
if (!is_dir(MAIL_AUTH_TMPDIR)) {
    mkdir(MAIL_AUTH_TMPDIR, 0700, true);
}

/**
 * Generate and store a token with associated data
 * @param array $data associative array to save (e.g. username, email)
 * @return string token
 */
function mail_auth_generate_token(array $data): string {
    $token = bin2hex(random_bytes(16));
    $data['created'] = time();
    file_put_contents(MAIL_AUTH_TMPDIR . "/$token.json", json_encode($data, JSON_PRETTY_PRINT));
    return $token;
}

/**
 * Validate token and return associated data if valid
 * @param string $token
 * @param int $expirySeconds (default 24h)
 * @return array|null data or null if invalid/expired
 */
function mail_auth_validate_token(string $token, int $expirySeconds = 86400): ?array {
    $file = MAIL_AUTH_TMPDIR . "/$token.json";
    if (!file_exists($file)) return null;

    $data = json_decode(file_get_contents($file), true);
    if (!$data || !isset($data['created'])) return null;

    if (time() - $data['created'] > $expirySeconds) {
        unlink($file);
        return null;
    }

    return $data;
}

/**
 * Remove token file after use
 * @param string $token
 * @return void
 */
function mail_auth_invalidate_token(string $token): void {
    $file = MAIL_AUTH_TMPDIR . "/$token.json";
    if (file_exists($file)) {
        unlink($file);
    }
}


function mail_auth_send_email(string $to, string $subject, string $body): bool {
    $mail = new PHPMailer(true);

    try {
        // SMTP server
        $mail->isSMTP();
        $mail->Host = 's72.coreserver.jp';
        $mail->SMTPAuth = true;
        $mail->Username = 'admin@kou.1835.jp';
        $mail->Password = 'GK7243qdjves';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = 587;

        // Sender and receiver
        $mail->setFrom('admin@kou.1835.jp', 'SecureStore');
        $mail->addAddress($to);

        // Contents
        $mail->Subject = $subject;
        $mail->Body = $body;
        $mail->CharSet = 'UTF-8';

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Mailer Error: {$mail->ErrorInfo}");
        return false;
    }
}
