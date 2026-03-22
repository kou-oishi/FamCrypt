#!/usr/bin/env php
<?php
// mkuser.php — Create a new user with encrypted RSA key and password hash
require_once __DIR__ . '/../app/support/crypto.php';
require_once __DIR__ . '/../app/support/mail_auth.php';
require_once __DIR__ . '/../app/support/config.php';
require_once __DIR__ . '/../app/support/shamir_admin.php';

function print_usage(): void {
    $script = basename(__FILE__);
    echo <<<TXT
Usage:
  ./scripts/{$script} <username> <email>

Description:
  Create a user JSON file with password hash, RSA keypair, and encrypted private key.
  The initial password is generated automatically, emailed to the user, and the
  Shamir distribution is refreshed afterwards.

Examples:
  ./scripts/{$script} alice alice@example.com

TXT;
}

function generate_initial_password(int $bytes = 18): string {
    return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
}

$args = $argv;
array_shift($args);

$helpRequested = in_array('-h', $args, true) || in_array('--help', $args, true);
if ($helpRequested) {
    print_usage();
    exit(0);
}

$username = $argv[1] ?? null;
$email = $argv[2] ?? null;

if (count($args) !== 2 || !$username || !$email) {
    print_usage();
    exit(1);
}

if (!preg_match('/^[A-Za-z0-9_\-]+$/', $username)) {
    fwrite(STDERR, "Invalid username. Use only letters, digits, underscore, and hyphen.\n");
    exit(1);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Invalid email address.\n");
    exit(1);
}

$userDir = user_storage_dir();
if (!is_dir($userDir)) mkdir($userDir, 0750, true);

$userFile = $userDir . "{$username}.json";
if (file_exists($userFile)) {
    fwrite(STDERR, "User '{$username}' already exists.\n");
    exit(1);
}

$password = generate_initial_password();
$systemName = SYSTEM_NAME;

// Generate RSA key pair
$keys = generate_rsa_keypair();
$pubKey = $keys['public'];
$privKey = $keys['private'];

// Generate salt and derive AES key from password
$salt = random_bytes(16);
$salt_b64 = base64_encode($salt);
$aesKey = derive_key_from_password($password, $salt);

// Encrypt private key using derived AES key
$encPrivKey = encrypt_with_password($privKey, $aesKey);

// Hash password for login verification
$passwordHash = password_hash($password, PASSWORD_DEFAULT);

// Save user JSON
$userData = [
    'username' => $username,
    'email' => $email,
    'password_hash' => $passwordHash,
    'password_salt' => $salt_b64,
    'public_key' => $pubKey,
    'password_enc_privkey' => $encPrivKey,
];

if (file_put_contents($userFile, json_encode($userData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) === false) {
    fwrite(STDERR, "Failed to write user file.\n");
    exit(1);
}

chmod($userFile, 0640);
chmod($userDir, 0750);

$subject = '[' . SYSTEM_NAME . '] 初期アカウント情報';
$mailLang = system_default_lang();
$subject = $mailLang === 'en'
    ? '[' . SYSTEM_NAME . '] Initial Account Information'
    : '[' . SYSTEM_NAME . '] 初期アカウント情報';
$body = $mailLang === 'en'
    ? "Hello {$username},\n\nAn initial account for {$systemName} has been created.\nYour initial login credentials are below.\n\nUsername: {$username}\nInitial password: {$password}\n\nAfter logging in, please change your password if needed.\nIf this email is unexpected, please contact the administrator."
    : "{$username}さん、\n\n{$systemName} の初期アカウントを作成しました。\n初回ログイン情報は以下のとおりです。\n\nユーザー名: {$username}\n初期パスワード: {$password}\n\nログイン後は、必要に応じてパスワードを変更してください。\nこのメールに心当たりがない場合は、管理者へ連絡してください。";

if (!mail_auth_send_email($email, $subject, $body)) {
    @unlink($userFile);
    fwrite(STDERR, "Failed to send the initial password email. User creation was rolled back.\n");
    exit(1);
}

$requestedThreshold = get_share_t();
try {
    $effectiveThreshold = run_shamir_reset($requestedThreshold);
} catch (RuntimeException $e) {
    fwrite(STDERR, "User was created and the initial password email was sent, but the Shamir reset failed: {$e->getMessage()}\n");
    fwrite(STDERR, "Please inspect the current state and run ./scripts/reset_shamir.php manually.\n");
    exit(1);
}

echo "✅ User '{$username}' created successfully.\n";
echo "Initial password was sent to {$email}.\n";
echo "Shamir data was refreshed with threshold {$effectiveThreshold}.\n";
