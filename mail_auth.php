<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/config_utils.php';

// Directory to store temporary tokens
define('MAIL_AUTH_TMPDIR', __DIR__ . '/tmps/email');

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

/**
 * Send email using PHPMailer
 */
function mail_auth_send_email(string $to, string $subject, string $body): bool {
    $mail = new PHPMailer(true);

    try {
        // SMTP server
        $mail->isSMTP();
        $mail->Host = MAILSENDER_HOST;
        $mail->SMTPAuth = true;
        $mail->Username = MAILSENDER_USER;
        $mail->Password = MAILSENDER_PASS;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = MAILSENDER_PORT;

        // Sender and receiver
        $mail->setFrom(MAILSENDER_ADDR, 'SecureStore');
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

/**
 * Automatically generate a confirmation token and send an email
 * with the confirmation URL inserted into the given template.
 *
 * @param array $options {
 *     @type array  $token_data   Data to store with token (e.g. ['username' => 'A', ...])
 *     @type string $recipient    Recipient email address
 *     @type string $target_file  Target PHP file to be used in the URL (e.g. 'login_token.php')
 *     @type string $subject      Email subject
 *     @type string $body         Email body template (must include '__URL__')
 *     @type int    $expires      Expiration time in seconds (default: 86400)
 * }
 * @return bool true on success, false on failure
 */
function auto_mail_send(array $options): bool {
    // Required keys check
    foreach (['token_data', 'recipient', 'target_file', 'subject', 'body'] as $key) {
        if (!isset($options[$key])) {
            throw new InvalidArgumentException("Missing required parameter: $key");
        }
    }

    $token = mail_auth_generate_token($options['token_data']);

    // Build confirm URL
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https" : "http";
    $host = $_SERVER['HTTP_HOST'];
    $basePath = dirname($_SERVER['SCRIPT_NAME']);
    $confirmUrl = "{$scheme}://{$host}{$basePath}/" . ltrim($options['target_file'], '/') . "?token=$token";

    // Check and replace placeholder
    if (strpos($options['body'], '__URL__') === false) {
        throw new InvalidArgumentException("The email body template must include the '__URL__' placeholder.");
    }
    $bodyWithUrl = str_replace('__URL__', $confirmUrl, $options['body']);
    $bodyWithUrl .= "\n\nこの送信アドレスへの直接返信は無効です。\n" . SYSTEM_NAME;

    // Send email
    return mail_auth_send_email($options['recipient'], $options['subject'], $bodyWithUrl);
}

