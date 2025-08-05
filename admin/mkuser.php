<?php
// user_keygen.php

$username = $argv[1] ?? null;
$password = $argv[2] ?? null;
$email = $argv[3] ?? null;

if (!$username || !$password || !$email) {
    echo "Usage: php user_keygen.php [username] [password] [email]\n";
    exit(1);
}

// Generate RSA key pair
$config = [
    "private_key_type" => OPENSSL_KEYTYPE_RSA,
    "private_key_bits" => 2048,
];
$res = openssl_pkey_new($config);
if (!$res) {
    die("Failed to generate key pair\n");
}

// Export private key
openssl_pkey_export($res, $privKey);

// Extract public key
$pubKeyDetails = openssl_pkey_get_details($res);
$pubKey = $pubKeyDetails['key'];

// Encrypt private key with user's password using AES-256-CBC
$method = 'AES-256-CBC';
$iv = random_bytes(openssl_cipher_iv_length($method));
$encPrivKey = openssl_encrypt($privKey, $method, hash('sha256', $password, true), OPENSSL_RAW_DATA, $iv);

// Prepare user directory
$userDir = __DIR__ . "/../users/";
if (!is_dir($userDir)) mkdir($userDir, 0750, true);

// Save all user data in one JSON file
$userData = [
    'username' => $username,
    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
    'email' => $email,
    'public_key' => $pubKey,
    'encrypted_private_key' => base64_encode($iv . $encPrivKey),
];

$userFilePath = $userDir . "{$username}.json";
file_put_contents($userFilePath, json_encode($userData, JSON_PRETTY_PRINT));

exec("chmod 750 " . escapeshellarg($userDir));
exec("chmod 640 " . escapeshellarg($userFilePath));

echo "User {$username} created successfully.\n";
