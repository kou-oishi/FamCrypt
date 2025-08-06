<?php
// crypto_utils.php — Unified cryptographic utility
require_once __DIR__ . '/vendor/autoload.php';

use Unitpay\Shamir\Shamir;



// --- AES encryption with IV (base64 encoded)
function encrypt_with_password(string $plaintext, string $password): string {
    $cipher = 'AES-256-CBC';
    $ivlen = openssl_cipher_iv_length($cipher);
    $iv = random_bytes($ivlen);
    $encrypted = openssl_encrypt($plaintext, $cipher, $password, OPENSSL_RAW_DATA, $iv);
    return base64_encode($iv . $encrypted);
}

// --- AES decryption with IV (base64 encoded)
function decrypt_with_password(string $encDataB64, string $password): ?string {
    $cipher = 'AES-256-CBC';
    $raw = base64_decode($encDataB64);
    $ivlen = openssl_cipher_iv_length($cipher);
    $iv = substr($raw, 0, $ivlen);
    $encText = substr($raw, $ivlen);
    $decrypted = openssl_decrypt($encText, $cipher, $password, OPENSSL_RAW_DATA, $iv);
    return $decrypted === false ? null : $decrypted;
}

// --- Derive AES key from password + salt
function derive_key_from_password(string $password, string $salt): string {
    return hash_pbkdf2('sha256', $password, $salt, 100000, 32, true); // 32 bytes
}

// --- Load/save user JSON
function load_user(string $username): ?array {
    $file = __DIR__ . "/users/{$username}.json";
    return file_exists($file) ? json_decode(file_get_contents($file), true) : null;
}

function save_user(string $username, array $data): bool {
    $path = __DIR__ . "/users/{$username}.json";
    return file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) !== false;
}

// --- Generate RSA key pair
function generate_rsa_keypair(): array {
    $config = ["private_key_type" => OPENSSL_KEYTYPE_RSA, "private_key_bits" => 2048];
    $res = openssl_pkey_new($config);
    if (!$res) throw new Exception("RSA key generation failed.");
    openssl_pkey_export($res, $privKey);
    $pubKey = openssl_pkey_get_details($res)['key'];
    return ['public' => $pubKey, 'private' => $privKey];
}

// --- Encrypt Shamir shares with password
function generate_self_shares(string $k_data, int $threshold, string $password): array {
    $shares = Shamir::split(bin2hex($k_data), $threshold, $threshold);
    $result = [];
    foreach ($shares as $share) {
        $enc = encrypt_with_password($share, $password);
        $result[] = base64_encode($enc);  // double base64
    }
    return $result;
}

// Reconstruct k_data from self_shares[*] using RSA private key
function recover_kdata_from_self_shares_with_rsa(array $userData, $rsaPrivKey): ?string {
    $shares = [];

    foreach ($userData['self_shares'] ?? [] as $i => $b64) {
        $enc = base64_decode($b64);
        if (openssl_private_decrypt($enc, $plain, $rsaPrivKey)) {
            $shares[] = $plain;
        } else {
            error_log("❌ self_share[$i] RSA decrypt failed");
        }
    }

    if (count($shares) < 1) {
        error_log("❌ No valid decrypted self shares (RSA)");
        return null;
    }

    try {
        return hex2bin(Shamir::reconstruct($shares));
    } catch (Exception $e) {
        error_log("❌ reconstruct failed: " . $e->getMessage());
        return null;
    }
}


function encrypt_share_with_rsa_public(string $share, string $pubKey): string {
    openssl_public_encrypt($share, $encrypted, $pubKey);
    return base64_encode($encrypted);
}

// --- Decrypt self_shares using RSA private key
function decrypt_self_shares_with_rsa(array $encShares, $rsaPrivKey): array {
    $shares = [];
    foreach ($encShares as $i => $encShareB64) {
        $encShare = base64_decode($encShareB64);
        if (openssl_private_decrypt($encShare, $plain, $rsaPrivKey)) {
            $shares[] = $plain;
        } else {
            error_log("❌ self_share[$i] RSA decrypt failed");
        }
    }
    return $shares;
}

// Decrypt encshares[*] using RSA private key, return array of base64(share)
function decrypt_encshares(array $userData, $rsaPrivKey): array {
    $result = [];
    foreach ($userData['encshares'] ?? [] as $target => $encB64) {
        $enc = base64_decode($encB64);
        if (openssl_private_decrypt($enc, $plain, $rsaPrivKey)) {
            $result[$target] = base64_encode($plain);
        } else {
            error_log("❌ decrypt_encshares: failed for $target");
        }
    }
    return $result;
}

// --- Encrypt user data (Quill HTML) with K_data
function encrypt_user_data(string $username, string $k_data, string $plaintext): bool {
    $iv = random_bytes(openssl_cipher_iv_length('AES-256-CBC'));
    $ciphertext = openssl_encrypt($plaintext, 'AES-256-CBC', $k_data, OPENSSL_RAW_DATA, $iv);
    $data = base64_encode($iv . $ciphertext);
    return file_put_contents(__DIR__ . "/data/{$username}.dat", $data) !== false;
}

// --- Decrypt user data (Quill HTML) with K_data
function decrypt_user_data(string $username, string $k_data): ?string {
    $path = __DIR__ . "/data/{$username}.dat";
    if (!file_exists($path)) return null;
    $raw = base64_decode(file_get_contents($path));
    $ivlen = openssl_cipher_iv_length('AES-256-CBC');
    $iv = substr($raw, 0, $ivlen);
    $enc = substr($raw, $ivlen);
    $plain = openssl_decrypt($enc, 'AES-256-CBC', $k_data, OPENSSL_RAW_DATA, $iv);
    return $plain === false ? null : $plain;
}

// --- Change password: re-encrypt self_shares
function update_password_shares(string $username, string $oldPass, string $newPass): bool {
    $user = load_user($username);
    if (!$user || empty($user['self_shares'])) return false;
    $newShares = [];
    foreach ($user['self_shares'] as $b64) {
        $enc = base64_decode($b64);
        $plain = decrypt_with_password($enc, derive_key_from_password($oldPass, base64_decode($user['password_salt'])));
        if ($plain === null) return false;
        $newEnc = encrypt_with_password($plain, derive_key_from_password($newPass, base64_decode($user['password_salt'])));
        $newShares[] = base64_encode($newEnc);
    }
    $user['self_shares'] = $newShares;
    return save_user($username, $user);
}
