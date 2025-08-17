<?php
// reset_shamir.php — Regenerate per-user K_data and distribute shares (RSA-only).
// Policy:
// - Each user T has its own K_data[T] (32 bytes AES-256 key for T's data).
// - For each target T: split K_data[T] into Shamir shares with parameters (n, t).
// - For each owner O: store O-specific share for target T into O.json as encshares[T],
//   encrypted with O's RSA public key (base64 of RSA ciphertext).
// - For the target T: also create self_shares[T] as t-of-t, encrypted with T's RSA public key.
// - Deprecated fields (e.g., encshares_password) are removed.
// NOTE: This script does NOT re-encrypt existing user data files.

require_once __DIR__ . '/../crypto_utils.php';
require_once __DIR__ . '/../config_util.php';

require_once __DIR__ . '/../vendor/autoload.php';
use Unitpay\Shamir\Shamir;

// --- Load users
$usersDir = __DIR__ . '/../users/';
$userFiles = glob($usersDir . '*.json');
$users = [];
foreach ($userFiles as $file) {
    $u = json_decode(file_get_contents($file), true);
    if (!isset($u['username'], $u['public_key'])) continue;
    $users[$u['username']] = $u;
}
$names = array_values(array_keys($users));
$n = count($names);
if ($n < 2) {
    fwrite(STDERR, "Need at least 2 users.\n");
    exit(1);
}

// --- Determine threshold t
$t = null;
foreach ($argv as $arg) {
    if (preg_match('/^--threshold=(\d+)$/', $arg, $m)) {
        $t = max(2, min($n, intval($m[1])));
    }
}
if ($t === null) $t = max(2, $n - 1);
echo "Generating shares with n=$n, t=$t\n";

// --- For each target T, create K_data[T], split, and distribute
foreach ($names as $tIdx => $target) {
    $kData = random_bytes(32);             // 32 bytes AES-256 key
    $hexK  = bin2hex($kData);
    $shares = Shamir::split($hexK, $n, $t); // owner-indexed shares

    // 1) encshares[T] for every owner O (RSA with O's public key)
    foreach ($names as $oIdx => $owner) {
        if ($owner === $target) {
            // Skip writing encshares[target] into target's own JSON
            continue;
        }
        $ownerData = $users[$owner];
        $pub = openssl_pkey_get_public($ownerData['public_key']);
        if (!$pub) { echo "Skip {$owner}: invalid public key\n"; continue; }

        $shareForOwner = $shares[$oIdx]; // hex string
        if (!openssl_public_encrypt($shareForOwner, $enc, $pub)) {
            echo "Encrypt failed: owner={$owner}, target={$target}\n";
            continue;
        }

        if (!isset($ownerData['encshares']) || !is_array($ownerData['encshares'])) {
            $ownerData['encshares'] = [];
        }
        $ownerData['encshares'][$target] = base64_encode($enc);
        $users[$owner] = $ownerData;
    }

    // 2) self_shares[T] for target user T (t-of-t, RSA with T's public key)
    $targetData = $users[$target];
    $tpub = openssl_pkey_get_public($targetData['public_key']);
    if ($tpub) {
        $selfHex = Shamir::split($hexK, $t, $t);
        $encSelf = [];
        foreach ($selfHex as $s) {
            if (openssl_public_encrypt($s, $enc, $tpub)) {
                $encSelf[] = base64_encode($enc);
            } else {
                echo "Self share encrypt failed for {$target}\n";
            }
        }
        $targetData['self_shares'] = $encSelf;
        $users[$target] = $targetData;
    } else {
        echo "Skip self_shares for {$target}: bad public key\n";
    }

    echo "Prepared K_data and shares for target {$target}\n";
}

// --- Save users (and remove deprecated fields)
foreach ($names as $name) {
    unset($users[$name]['encshares_password']); // deprecated: ensure removed
    $ok = save_user($name, $users[$name]);
    if (!$ok) echo "Failed to save {$name}.json\n"; else echo "Updated {$name}.json\n";
}

$okCfg = update_config_defines([
    'SHARE_N' => $n,
    'SHARE_T' => $t,
]);
if ($okCfg) {
    echo "config.php updated: SHARE_N={$n}, SHARE_T={$t}\n";
} else {
    fwrite(STDERR, "Failed to update config.php with SHARE_N/SHARE_T\n");
}

echo "Done.\n";
