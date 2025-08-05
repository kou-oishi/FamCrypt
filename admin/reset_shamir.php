<?php
// reset_shamir.php
// Generates per-user AES keys (K_data), splits them via Shamir's Secret Sharing,
// and distributes encrypted shares to other users.
// Threshold t is passed via CLI or defaulted to majority.
// Saves config to config/shamir_config.json — no emails are sent.

require_once __DIR__ . '/../vendor/autoload.php';
use Unitpay\Shamir\Shamir;

$usersDir = __DIR__ . '/../users/';
$configDir = __DIR__ . '/../config/';
if (!is_dir($configDir)) mkdir($configDir, 0750, true);

$userFiles = glob($usersDir . '*.json');
if (count($userFiles) < 2) {
    die("At least 2 users are required to initialize Shamir shares.\n");
}

// Load user data
$users = [];
foreach ($userFiles as $file) {
    $username = basename($file, '.json');
    $userData = json_decode(file_get_contents($file), true);
    if (!isset($userData['public_key'])) {
        echo "Missing public_key for user: $username\n";
        continue;
    }
    $users[$username] = $userData;
}

$usernames = array_keys($users);
$n_users = count($usernames);

// Determine threshold t
$t = null;
if (isset($argv[1]) && is_numeric($argv[1])) {
    $t = (int) $argv[1];
    if ($t < 2 || $t > ($n_users - 1)) {
        die("Invalid threshold: must be between 2 and " . ($n_users - 1) . "\n");
    }
} else {
    $t = max(2, (int) ceil(($n_users - 1) / 2));
    echo "No threshold specified. Using default t = $t (majority of n-1).\n";
}

// Save Shamir config
$shamirConfig = [
    'threshold' => $t,
    'n' => $n_users - 1,
    'updated_at' => date('c'),
];
file_put_contents($configDir . 'shamir_config.json', json_encode($shamirConfig, JSON_PRETTY_PRINT));
echo "Shamir config saved to config/shamir_config.json\n";

// Clear encshares for all users
foreach ($usernames as $u) {
    $users[$u]['encshares'] = [];
}

// Generate K_data per user and distribute encrypted shares
foreach ($users as $targetUser => $targetData) {
    echo "Processing $targetUser...\n";

    // Generate random AES-256 key (K_data) and dummy encrypted payload
    $k_data = random_bytes(32);
    $iv = random_bytes(openssl_cipher_iv_length('AES-256-CBC'));
    $dummySecret = "This is placeholder encrypted data for $targetUser.";
    $ciphertext = openssl_encrypt($dummySecret, 'AES-256-CBC', $k_data, OPENSSL_RAW_DATA, $iv);

    // Save K_data (encrypted) to target user
    $users[$targetUser]['my_k_data_encrypted'] = base64_encode($ciphertext);
    $users[$targetUser]['k_data_iv'] = base64_encode($iv);

    // Shamir split to n-1 other users
    $otherUsers = array_filter($usernames, fn($u) => $u !== $targetUser);
    $shares = Shamir::split($k_data, $t, count($otherUsers));

    $i = 0;
    foreach ($otherUsers as $recipient) {
        $pubkey = openssl_pkey_get_public($users[$recipient]['public_key']);
        if (!$pubkey) {
            echo "Failed to load public key for $recipient\n";
            continue;
        }

        $share = $shares[$i++];
        if (!openssl_public_encrypt($share, $encShare, $pubkey)) {
            echo "Failed to encrypt share for $recipient (from $targetUser)\n";
            continue;
        }
        
        $users[$recipient]['encshares'][$targetUser] = base64_encode($encShare);
    }
}

// Write updated user JSON files
foreach ($users as $username => $data) {
    file_put_contents($usersDir . "$username.json", json_encode($data, JSON_PRETTY_PRINT));
}

echo "✅ All K_data generated and shares distributed (RSA-encrypted only, no user interaction required).\n";
