<?php
// mkuser.php — Create a new user with encrypted RSA key and password hash
require_once __DIR__ . '/../crypto_utils.php';

$username = $argv[1] ?? null;
$password = $argv[2] ?? null;
$email = $argv[3] ?? null;

if (!$username || !$password || !$email) {
    echo "Usage: php mkuser.php [username] [password] [email]\n";
    exit(1);
}

$userDir = __DIR__ . '/../users/';
if (!is_dir($userDir)) mkdir($userDir, 0750, true);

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

$userFile = $userDir . "{$username}.json";
file_put_contents($userFile, json_encode($userData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

chmod($userFile, 0640);
chmod($userDir, 0750);

echo "✅ User '{$username}' created successfully.\n";
