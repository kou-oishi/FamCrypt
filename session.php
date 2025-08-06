<?php
// session.php — Session and login handler

require_once __DIR__ . '/crypto_utils.php';

// 30-min session
ini_set('session.gc_maxlifetime', 1800);
session_set_cookie_params(1800);
session_start();

// Check if session is valid
function is_logged_in(): bool {
    return isset($_SESSION['username']) && isset($_SESSION['k_data']);
}

// Require login or redirect to index
function require_login() {
    if (!is_logged_in()) {
        header('Location: index.php');
        exit();
    }
}

// Logout and destroy session
function logout() {
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    session_destroy();
}

// Perform login with password and restore k_data
function login(string $username, string $password): bool {
    $user = load_user($username);
    if (!$user) {
        error_log("❌ login: user not found");
        return false;
    }

    if (!password_verify($password, $user['password_hash'])) {
        error_log("❌ login: password mismatch");
        return false;
    }

    // Derive AES key and decrypt private RSA key
    $salt = base64_decode($user['password_salt']);
    $aesKey = derive_key_from_password($password, $salt);
    $rsaPem = decrypt_with_password($user['password_enc_privkey'], $aesKey);
    if (!$rsaPem) {
        error_log("❌ login: failed to decrypt private key");
        return false;
    }

    $rsaPriv = openssl_pkey_get_private($rsaPem);
    if (!$rsaPriv) {
        error_log("❌ login: invalid RSA private key");
        return false;
    }

    $k_data = recover_kdata_from_self_shares_with_rsa($user, $rsaPriv);
    if (!$k_data) {
        error_log("❌ login: failed to recover k_data from self_shares");
        return false;
    }

    // Set session variables
    $_SESSION['username'] = $username;
    $_SESSION['k_data'] = $k_data;
    $_SESSION['my_shares'] = decrypt_encshares($user, $rsaPriv); // encshares[*] are base64(RSA-enc)

    return true;
}
