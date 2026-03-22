<?php
// mail_auth.php — Token-based email auth helpers (English comments only)

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once dirname(__DIR__) . '/bootstrap.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/i18n.php';

// Directory to store temporary tokens
define('MAIL_AUTH_TMPDIR', mail_auth_tmp_dir());
// Ensure tmp dir exists
if (!is_dir(MAIL_AUTH_TMPDIR)) {
    mkdir(MAIL_AUTH_TMPDIR, 0700, true);
}

// Gabage collecting expired tokens at include-time.
(function (string $dir): void {
    if (!is_dir($dir)) return;
    $now = time();
    foreach (glob($dir . '/*.json') as $path) {
        $raw  = @file_get_contents($path);
        $data = $raw !== false ? json_decode($raw, true) : null;
        if (!is_array($data)) continue;

        $created = isset($data['created']) ? (int)$data['created'] : 0;
        $ttl     = isset($data['ttl'])     ? (int)$data['ttl']     : 0;
        if ($created > 0 && $ttl > 0 && ($now - $created) > $ttl) {
            @unlink($path);
        }
    }
})(MAIL_AUTH_TMPDIR);

/**
 * Generate and store a token with associated data.
 * - Always stamps 'created' (unix time).
 * - 'ttl' is expected to be provided by caller (via auto_mail_send).
 */
function mail_auth_generate_token(array $data): string {
    $token = bin2hex(random_bytes(16));
    $data['created'] = time();
    file_put_contents(
        MAIL_AUTH_TMPDIR . "/$token.json",
        json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
    );
    return $token;
}

/**
 * Validate token and return associated data if valid.
 * Uses only the token's own 'ttl' to decide expiry. No external fallback.
 * If 'created' or 'ttl' is missing/invalid, the token is invalidated.
 */
// Validate token; delete (consume) only on success.
function mail_auth_validate_token(string $token): ?array {
    $file = MAIL_AUTH_TMPDIR . "/$token.json";
    if (!is_file($file)) return null;

    $raw  = file_get_contents($file);
    $data = $raw !== false ? json_decode($raw, true) : null;
    if (!is_array($data)) return null;

    $created = isset($data['created']) ? (int)$data['created'] : 0;
    $ttl     = isset($data['ttl'])     ? (int)$data['ttl']     : 0;

    // Invalid or expired → do NOT delete here; just return null
    if ($created <= 0 || $ttl <= 0) return null;
    if (time() - $created > $ttl)   return null;

    return $data;
}

/** Remove token file after use */
function mail_auth_invalidate_token(string $token): void {
    $file = MAIL_AUTH_TMPDIR . "/$token.json";
    if (file_exists($file)) @unlink($file);
}

/** Send email using PHPMailer */
function mail_auth_send_email(string $to, string $subject, string $body): bool {
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = MAILSENDER_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = MAILSENDER_USER;
        $mail->Password   = MAILSENDER_PASS;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = MAILSENDER_PORT;

        $mail->setFrom(MAILSENDER_ADDR, 'SecureStore');
        $mail->addAddress($to);

        $mail->Subject = $subject;
        $mail->Body    = $body;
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
 *   @type array  $token_data   Data to store with token (e.g. ['username' => 'A', ...])
 *   @type string $recipient    Recipient email address
 *   @type string $target_file  Target PHP file used in the URL (e.g. 'login_token.php')
 *   @type string $subject      Email subject (supports {SYSTEM_NAME})
 *   @type string $body         Email body template (must include '__URL__'; supports {SYSTEM_NAME})
 *   @type int    $expires      Expiration in seconds (REQUIRED; saved as 'ttl')
 * }
 */
function auto_mail_send(array $options): bool {
    // Enforce required keys
    foreach (['token_data', 'recipient', 'target_file', 'subject', 'body', 'expires'] as $key) {
        if (!isset($options[$key])) {
            throw new InvalidArgumentException("Missing required parameter: $key");
        }
    }
    $expires = (int)$options['expires'];
    if ($expires <= 0) {
        throw new InvalidArgumentException("Parameter 'expires' must be a positive integer (seconds).");
    }

    // Inject ttl for validation/GC
    $tokenData = $options['token_data'];
    $tokenData['ttl'] = $expires;

    $token = mail_auth_generate_token($tokenData);

    // Build confirm URL
    $scheme     = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https" : "http";
    $host       = $_SERVER['HTTP_HOST'];
    $basePath   = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
    $confirmUrl = "{$scheme}://{$host}{$basePath}/" . ltrim($options['target_file'], '/') . "?token=$token";

    if (strpos($options['body'], '__URL__') === false) {
        throw new InvalidArgumentException("The email body template must include the '__URL__' placeholder.");
    }

    // Placeholder expansion
    $repl = [
        '__URL__'       => $confirmUrl,
        '{SYSTEM_NAME}' => (defined('SYSTEM_NAME') ? SYSTEM_NAME : ''),
    ];
    $subject = strtr($options['subject'], $repl);
    $body    = strtr($options['body'],    $repl);
    $body   .= "\n\n" . tr('mailer.no_reply', [], system_default_lang()) . "\n" . (defined('SYSTEM_NAME') ? SYSTEM_NAME : '');

    return mail_auth_send_email($options['recipient'], $subject, $body);
}
