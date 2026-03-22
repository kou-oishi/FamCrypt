#!/usr/bin/env php
<?php
// reset_shamir.php — Regenerate per-user K_data and distribute shares (RSA-only).
// Policy:
// - Each user T has its own K_data[T] (32 bytes AES-256 key for T's data).
// - For each target T: split K_data[T] into Shamir shares with parameters (n, t).
// - For each owner O: store O-specific share for target T into O.json as encshares[T],
//   encrypted with O's RSA public key (base64 of RSA ciphertext).
// - For the target T: also create self_shares[T] as t-of-t, encrypted with T's RSA public key.
// - Deprecated fields (e.g., encshares_password) are removed.
// - Additionally (as requested):
//   - Recreate userdata/data/{user}.dat as an empty encrypted file using the NEW K_data[T].
//   - Purge all files under tmps/request/ (clear disclosure requests).

require_once __DIR__ . '/../app/support/crypto.php';
require_once __DIR__ . '/../app/support/config.php';
use Unitpay\Shamir\Shamir;

function print_usage(): void {
    $script = basename(__FILE__);
    echo <<<TXT
Usage:
  php scripts/{$script} [--threshold=<n>]
  php scripts/{$script} --help

Description:
  Regenerate per-user K_data, redistribute Shamir shares, reset encrypted data files,
  and purge pending disclosure requests.

Options:
  --threshold=<n>  Override the reconstruction threshold. Defaults to max(2, user_count - 1).
  -h, --help       Show this help message.

TXT;
}

$args = $argv;
array_shift($args);

foreach ($args as $arg) {
    if ($arg === '-h' || $arg === '--help') {
        print_usage();
        exit(0);
    }
    if (!preg_match('/^--threshold=(\d+)$/', $arg)) {
        fwrite(STDERR, "Unknown argument: {$arg}\n\n");
        print_usage();
        exit(1);
    }
}

// --- Ensure directories exist (best-effort) ---
$dataDir    = data_storage_dir();
$requestDir = request_storage_dir();
if (!is_dir($dataDir))    @mkdir($dataDir,    0750, true);
if (!is_dir($requestDir)) @mkdir($requestDir, 0700, true);

// --- Load users ---
$usersDir  = user_storage_dir();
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

// --- Determine threshold t ---
$t = null;
foreach ($argv as $arg) {
    if (preg_match('/^--threshold=(\d+)$/', $arg, $m)) {
        $t = max(2, min($n, intval($m[1])));
    }
}
if ($t === null) $t = max(2, $n - 1);
echo "Generating shares with n=$n, t=$t\n";

// --- For each target T: create K_data[T], split, distribute, and recreate userdata/data/T.dat ---
foreach ($names as $tIdx => $target) {
    $kData = random_bytes(32);             // 32 bytes AES-256 key
    $hexK  = bin2hex($kData);
    $shares = Shamir::split($hexK, $n, $t); // textual shares (hex-looking strings)

    // 1) encshares[T] for every owner O (RSA with O's public key)
    foreach ($names as $oIdx => $owner) {
        if ($owner === $target) continue; // do not store encshares[target] into target's own JSON

        $ownerData = $users[$owner];
        $pub = openssl_pkey_get_public($ownerData['public_key']);
        if (!$pub) { echo "Skip {$owner}: invalid public key\n"; continue; }

        $shareForOwner = $shares[$oIdx]; // textual share string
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
        $selfHex = Shamir::split($hexK, $t, $t); // textual shares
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

    // 3) Recreate userdata/data/{target}.dat with EMPTY content encrypted by NEW K_data[T]
    $dataPath = $dataDir . $target . '.dat';
    if (file_exists($dataPath)) @unlink($dataPath); // ensure reset
    if (!encrypt_user_data($target, $kData, '')) {
        echo "Failed to reset data for {$target}\n";
    } else {
        echo "Reset data for {$target}\n";
    }

    echo "Prepared K_data and shares for target {$target}\n";
}

// --- Save users (and remove deprecated fields) ---
foreach ($names as $name) {
    unset($users[$name]['encshares_password']); // deprecated
    $ok = save_user($name, $users[$name]);
    if (!$ok) echo "Failed to save {$name}.json\n"; else echo "Updated {$name}.json\n";
}

// --- Update config.php (defines only) ---
$okCfg = update_config_defines([
    'SHARE_N' => $n,
    'SHARE_T' => $t,
]);
if ($okCfg) {
    echo "config.php updated: SHARE_N={$n}, SHARE_T={$t}\n";
} else {
    fwrite(STDERR, "Failed to update config.php with SHARE_N/SHARE_T\n");
}

// --- Purge tmps/request/* (non-recursive) ---
if (is_dir($requestDir)) {
    $cnt = 0;
    foreach (glob($requestDir . '*') as $p) {
        if (is_file($p) && @unlink($p)) $cnt++;
    }
    echo "Purged {$cnt} files in tmps/request/\n";
}

echo "Done.\n";
