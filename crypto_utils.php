<?php
// crypto_utils.php — Common cryptographic utilities

// add this at the very top
require_once __DIR__ . '/vendor/autoload.php';
use Unitpay\Shamir\Shamir;

/**
 * Derive a 32-byte AES key from password and BINARY salt.
 */
function derive_key_from_password(string $password, string $salt): string {
    return hash_pbkdf2('sha256', $password, $salt, 100000, 32, true);
}

/**
 * Encrypt plaintext with password-derived AES key
 */
function encrypt_with_password(string $plaintext, string $aesKey): string {
    $ivLength = openssl_cipher_iv_length('AES-256-CBC');
    $iv = random_bytes($ivLength);
    $cipher = openssl_encrypt($plaintext, 'AES-256-CBC', $aesKey, OPENSSL_RAW_DATA, $iv);
    return base64_encode($iv . $cipher);
}

/**
 * Decrypt ciphertext with password-derived AES key
 */
function decrypt_with_password(string $ciphertext_b64, string $aesKey): ?string {
    $raw = base64_decode($ciphertext_b64);
    if ($raw === false) return null;

    $ivLength = openssl_cipher_iv_length('AES-256-CBC');
    if (strlen($raw) < $ivLength) return null;

    $iv = substr($raw, 0, $ivLength);
    $ciphertext = substr($raw, $ivLength);
    $pt = openssl_decrypt($ciphertext, 'AES-256-CBC', $aesKey, OPENSSL_RAW_DATA, $iv);

    return ($pt === false) ? null : $pt;
}

/**
 * Generate RSA key pair
 */
function generate_rsa_keypair(): array {
    $config = [
        "private_key_bits" => 2048,
        "private_key_type" => OPENSSL_KEYTYPE_RSA,
    ];
    $res = openssl_pkey_new($config);
    openssl_pkey_export($res, $privKeyPem);
    $pubKeyPem = openssl_pkey_get_details($res)['key'];
    return ['private' => $privKeyPem, 'public' => $pubKeyPem];
}

/**
 * Encrypt a share with recipient's RSA public key
 */
function encrypt_share_with_rsa_public(string $share, string $pubKeyPem): string|false {
    $pubKey = openssl_pkey_get_public($pubKeyPem);
    if (!$pubKey) return false;
    if (!openssl_public_encrypt($share, $encrypted, $pubKey)) return false;
    return base64_encode($encrypted);
}

/**
 * Decrypt self_shares using RSA private key
 */
function decrypt_self_shares_with_rsa(array $encShares, string $privKeyPem): array {
    $privKey = openssl_pkey_get_private($privKeyPem);
    if (!$privKey) return [];
    $shares = [];
    foreach ($encShares as $encB64) {
        $enc = base64_decode($encB64);
        if (openssl_private_decrypt($enc, $raw, $privKey)) {
            $shares[] = $raw;
        }
    }
    return $shares;
}

/**
 * Decrypt encshares[*] from full userData using RSA private key.
 * Returns associative array: target_username => plaintext share hex.
 */
function decrypt_encshares(array $userData, $rsaPrivKey): array {
    $map = $userData['encshares'] ?? [];
    $rsa = is_string($rsaPrivKey) ? openssl_pkey_get_private($rsaPrivKey) : $rsaPrivKey;
    if (!$rsa || !is_array($map)) return [];
    $result = [];
    foreach ($map as $target => $encB64) {
        $enc = base64_decode($encB64);
        if ($enc === false) { error_log("decrypt_encshares: $target base64 decode failed"); continue; }
        if (openssl_private_decrypt($enc, $plain, $rsa)) {
            $result[$target] = $plain; // hex string
        } else {
            error_log("decrypt_encshares: RSA decrypt failed for $target");
        }
    }
    return $result;
}


/**
 * Recover K_data (binary 32 bytes) from userData['self_shares'] using RSA private key.
 * - Accepts $rsaPrivKey as PEM string or OpenSSL key resource.
 * - Decrypts base64(RSA) blobs to plaintext hex shares.
 * - Reindexes shares to 0..N-1 before Shamir::reconstruct().
 * - Returns binary K_data or null on failure.
 */
function recover_kdata_from_self_shares_with_rsa(array $userData, $rsaPrivKey): ?string {
    // Resolve RSA handle
    $rsa = is_string($rsaPrivKey) ? openssl_pkey_get_private($rsaPrivKey) : $rsaPrivKey;
    if (!$rsa) {
        error_log("recover_kdata: invalid RSA private key");
        return null;
    }

    // Pull self_shares
    $encList = $userData['self_shares'] ?? null;
    if (!is_array($encList) || count($encList) === 0) {
        error_log("recover_kdata: no self_shares present");
        return null;
    }

    // Decrypt each share: base64(RSA) -> hex string
    $plainShares = [];
    foreach ($encList as $i => $b64) {
        $raw = base64_decode($b64);
        if ($raw === false) {
            error_log("recover_kdata: self_share[$i] base64 decode failed");
            continue;
        }
        if (!openssl_private_decrypt($raw, $hex, $rsa)) {
            error_log("recover_kdata: self_share[$i] RSA decrypt failed");
            continue;
        }
        if (!is_string($hex) || $hex === '') {
            error_log("recover_kdata: self_share[$i] empty after decrypt");
            continue;
        }
        $plainShares[] = $hex;
    }

    if (count($plainShares) === 0) {
        error_log("recover_kdata: no valid decrypted self shares");
        return null;
    }

    // Reindex to 0..N-1 to avoid 'Undefined array key 0'
    $shares0 = array_values($plainShares);

    try {
        $hexK = Unitpay\Shamir\Shamir::reconstruct($shares0);
        if (!is_string($hexK) || $hexK === '') {
            error_log("recover_kdata: reconstruct returned empty");
            return null;
        }
        $bin = @hex2bin($hexK);
        if ($bin === false || strlen($bin) !== 32) {
            error_log("recover_kdata: reconstructed key size invalid");
            return null;
        }
        return $bin;
    } catch (Throwable $e) {
        error_log("recover_kdata: reconstruct exception: " . $e->getMessage());
        return null;
    }
}

/**
 * Encrypt user's Quill HTML with K_data and save to data/{username}.dat as base64(IV||CT).
 * Returns true on success.
 */
function encrypt_user_data(string $username, string $k_data, string $plaintext): bool {
    $cipher = 'AES-256-CBC';
    $ivlen  = openssl_cipher_iv_length($cipher);
    $iv     = random_bytes($ivlen);
    $ct     = openssl_encrypt($plaintext, $cipher, $k_data, OPENSSL_RAW_DATA, $iv);
    if ($ct === false) return false;
    $blob   = base64_encode($iv . $ct);
    $path   = __DIR__ . "/data/{$username}.dat";
    return file_put_contents($path, $blob) !== false;
}

/**
 * Decrypt user's Quill HTML from data/{username}.dat using K_data.
 * Returns plaintext string or null when not found/decryption failure.
 */
function decrypt_user_data(string $username, string $k_data): ?string {
    $path = __DIR__ . "/data/{$username}.dat";
    if (!file_exists($path)) return null;
    $raw = base64_decode(file_get_contents($path));
    if ($raw === false) return null;

    $cipher = 'AES-256-CBC';
    $ivlen  = openssl_cipher_iv_length($cipher);
    if (strlen($raw) < $ivlen) return null;

    $iv = substr($raw, 0, $ivlen);
    $ct = substr($raw, $ivlen);
    $pt = openssl_decrypt($ct, $cipher, $k_data, OPENSSL_RAW_DATA, $iv);
    return ($pt === false) ? null : $pt;
}

/**
 * Load user data JSON
 */
function load_user(string $username): array|false {
    $file = __DIR__ . "/users/{$username}.json";
    if (!file_exists($file)) return false;
    return json_decode(file_get_contents($file), true);
}

/**
 * Save user data JSON
 */
function save_user(string $username, array $data): bool {
    $file = __DIR__ . "/users/{$username}.json";
    return file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) !== false;
}

/**
 * Unlock user's RSA private key (PEM) using login password.
 * Expects user JSON fields: password_salt (base64), password_enc_privkey (base64(IV||CT)).
 * Returns PEM string on success, or null on failure.
 */
function unlock_user_private_key_pem(array $userData, string $password): ?string {
    $saltB64 = $userData['password_salt'] ?? null;
    $encPriv = $userData['password_enc_privkey'] ?? null;
    if (!$saltB64 || !$encPriv) return null;

    $salt = base64_decode($saltB64);
    if ($salt === false) return null;

    // Derive AES key from password+salt, then decrypt the PEM
    $aesKey = derive_key_from_password($password, $salt);
    $pem = decrypt_with_password($encPriv, $aesKey);
    return $pem === null ? null : $pem;
}

/**
 * Get OpenSSL private key resource from PEM string.
 * Returns resource/object on success, or null on failure.
 */
function get_rsa_private_from_pem(string $pem) {
    $rsa = openssl_pkey_get_private($pem);
    return $rsa ?: null;
}

/**
 * Reconstruct K_data (binary) for the given user using self_shares + RSA private key.
 * Returns 32-byte binary string on success, or null on failure.
 */
function reconstruct_own_kdata(array $userData, $rsaPrivKey): ?string {
    return recover_kdata_from_self_shares_with_rsa($userData, $rsaPrivKey);
}

/**
 * Convenience: load user, unlock RSA private key, and reconstruct K_data in one call.
 * Returns ['user' => array, 'rsa_priv_pem' => string, 'k_data' => string(binary)] or null.
 */
function prepare_login_materials(string $username, string $password): ?array {
    $user = load_user($username);
    if (!$user) return null;

    $pem = unlock_user_private_key_pem($user, $password);
    if ($pem === null) return null;

    $rsa = get_rsa_private_from_pem($pem);
    if (!$rsa) return null;

    $k = reconstruct_own_kdata($user, $rsa);
    if ($k === null) return null;

    return ['user' => $user, 'rsa_priv_pem' => $pem, 'k_data' => $k];
}

