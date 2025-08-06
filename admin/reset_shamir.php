<?php
// reset_shamir.php — Admin tool to regenerate shared K_data using Shamir
require_once __DIR__ . '/../crypto_utils.php';

$usersDir = __DIR__ . '/../users/';
$threshold = null;  // null = auto (majority)
$k_data = random_bytes(32);  // AES-256 key
$hexK = bin2hex($k_data);

// 1. Load all users
$userFiles = glob($usersDir . '*.json');
$users = [];
foreach ($userFiles as $file) {
    $data = json_decode(file_get_contents($file), true);
    if (!isset($data['username']) || !isset($data['public_key'])) continue;
    $users[$data['username']] = $data;
}
$numUsers = count($users);
if ($numUsers < 2) {
    echo "At least 2 users are required.\n";
    exit(1);
}

// 2. Determine threshold t 
if ($threshold === null) {
    $threshold = $numUsers - 1;
}
echo "✔️  Generating Shamir shares with n = {$numUsers}, t = {$threshold}\n";

// 3. Generate Shamir shares
$shares = \Unitpay\Shamir\Shamir::split($hexK, $numUsers, $threshold);
$usernames = array_keys($users);

// 4. Assign shares, encrypt with each user's public key
foreach ($usernames as $i => $name) {
    $user = $users[$name];
    $pubKeyRes = openssl_pkey_get_public($user['public_key']);
    if (!$pubKeyRes) {
        echo "❌ Failed to load public key for $name\n";
        continue;
    }

    // Encrypt encshares[*] for other users
    $user['encshares'] = [];
    foreach ($usernames as $j => $target) {
        if ($target === $name) continue;
        $targetShare = $shares[$j];
        $targetPub = openssl_pkey_get_public($users[$target]['public_key']);
        if (!openssl_public_encrypt($targetShare, $enc, $targetPub)) continue;
        $user['encshares'][$target] = base64_encode($enc);
    }

    // 5. Generate self_shares (t-of-t) and encrypt with own RSA public key
    $selfShares = \Unitpay\Shamir\Shamir::split($hexK, $threshold, $threshold);
    $encryptedSelfShares = [];
    foreach ($selfShares as $s) {
        if (!openssl_public_encrypt($s, $enc, $pubKeyRes)) {
            echo "❌ Failed to encrypt self share for $name\n";
            continue;
        }
        $encryptedSelfShares[] = base64_encode($enc);
    }
    $user['self_shares'] = $encryptedSelfShares;

    // Save updated user
    save_user($name, $user);
    echo "🔑 Updated shares for $name\n";
}

echo "✅ Shamir shares reset complete.\n";
