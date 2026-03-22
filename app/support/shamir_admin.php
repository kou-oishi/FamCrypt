<?php
declare(strict_types=1);

require_once __DIR__ . '/crypto.php';
require_once __DIR__ . '/config.php';

use Unitpay\Shamir\Shamir;

/**
 * Regenerate per-user K_data, redistribute shares, reset encrypted data files,
 * update SHARE_N / SHARE_T, and purge pending disclosure requests.
 *
 * Returns the effective threshold that was applied.
 */
function run_shamir_reset(?int $requestedThreshold = null): int {
    $dataDir    = data_storage_dir();
    $requestDir = request_storage_dir();
    if (!is_dir($dataDir)) {
        @mkdir($dataDir, 0750, true);
    }
    if (!is_dir($requestDir)) {
        @mkdir($requestDir, 0700, true);
    }

    $usersDir  = user_storage_dir();
    $userFiles = glob($usersDir . '*.json') ?: [];
    $users = [];
    foreach ($userFiles as $file) {
        $u = json_decode(file_get_contents($file), true);
        if (!isset($u['username'], $u['public_key'])) {
            continue;
        }
        $users[$u['username']] = $u;
    }

    $names = array_values(array_keys($users));
    $n = count($names);
    if ($n < 1) {
        throw new RuntimeException('Need at least 1 user.');
    }

    if ($requestedThreshold !== null) {
        $t = max(1, min($n, $requestedThreshold));
    } else {
        $t = ($n === 1) ? 1 : max(2, $n - 1);
    }

    foreach ($names as $tIdx => $target) {
        $kData  = random_bytes(32);
        $hexK   = bin2hex($kData);
        $shares = ($n === 1 && $t === 1) ? [$hexK] : Shamir::split($hexK, $n, $t);

        foreach ($names as $oIdx => $owner) {
            if ($owner === $target) {
                continue;
            }

            $ownerData = $users[$owner];
            $pub = openssl_pkey_get_public($ownerData['public_key']);
            if (!$pub) {
                throw new RuntimeException("Invalid public key for {$owner}.");
            }

            $shareForOwner = $shares[$oIdx];
            if (!openssl_public_encrypt($shareForOwner, $enc, $pub)) {
                throw new RuntimeException("Failed to encrypt share for owner={$owner}, target={$target}.");
            }

            if (!isset($ownerData['encshares']) || !is_array($ownerData['encshares'])) {
                $ownerData['encshares'] = [];
            }
            $ownerData['encshares'][$target] = base64_encode($enc);
            $users[$owner] = $ownerData;
        }

        $targetData = $users[$target];
        $tpub = openssl_pkey_get_public($targetData['public_key']);
        if (!$tpub) {
            throw new RuntimeException("Invalid public key for {$target}.");
        }

        $selfHex = ($t === 1) ? [$hexK] : Shamir::split($hexK, $t, $t);
        $encSelf = [];
        foreach ($selfHex as $share) {
            if (!openssl_public_encrypt($share, $enc, $tpub)) {
                throw new RuntimeException("Failed to encrypt self share for {$target}.");
            }
            $encSelf[] = base64_encode($enc);
        }
        $targetData['self_shares'] = $encSelf;
        $users[$target] = $targetData;

        $dataPath = $dataDir . $target . '.dat';
        if (file_exists($dataPath)) {
            @unlink($dataPath);
        }
        if (!encrypt_user_data($target, $kData, '')) {
            throw new RuntimeException("Failed to reset data for {$target}.");
        }
    }

    foreach ($names as $name) {
        unset($users[$name]['encshares_password']);
        if (!save_user($name, $users[$name])) {
            throw new RuntimeException("Failed to save {$name}.json.");
        }
    }

    if (!update_config_defines([
        'SHARE_N' => $n,
        'SHARE_T' => $t,
    ])) {
        throw new RuntimeException('Failed to update config.php with SHARE_N/SHARE_T.');
    }

    foreach (glob($requestDir . '*') ?: [] as $path) {
        if (is_file($path)) {
            @unlink($path);
        }
    }

    return $t;
}
