<?php
// session.php

// Set session lifetime to 30 minutes
ini_set('session.gc_maxlifetime', 1800);
session_set_cookie_params(1800);
session_start();

// Check if user is logged in
function is_logged_in() {
    return isset($_SESSION['username']) && isset($_SESSION['aes_key']);
}

// Require login, redirect if not logged in
function require_login() {
    if (!is_logged_in()) {
        header('Location: index.php');
        exit();
    }
}

// Get AES key from session
function get_aes_key() {
    return $_SESSION['aes_key'] ?? null;
}

// Log out user and destroy session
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

// Log in user, decrypt private key and available shares
function login($username, $aesKey) {
    $_SESSION['username'] = $username;
    $_SESSION['aes_key'] = $aesKey;

    $userFile = __DIR__ . "/users/{$username}.json";
    if (!file_exists($userFile)) return;
    $userData = json_decode(file_get_contents($userFile), true);

    // Decrypt private key
    $encKeyRaw = base64_decode($userData['encrypted_private_key']);
    $ivLength = openssl_cipher_iv_length('AES-256-CBC');
    $iv = substr($encKeyRaw, 0, $ivLength);
    $encKey = substr($encKeyRaw, $ivLength);
    $privateKeyPem = openssl_decrypt($encKey, 'AES-256-CBC', $aesKey, OPENSSL_RAW_DATA, $iv);
    if (!$privateKeyPem) return;

    $rsaPrivKey = openssl_pkey_get_private($privateKeyPem);
    if (!$rsaPrivKey) return;

    // Decrypt stored encshares[*] from users/USERNAME.json
    $_SESSION['my_shares'] = [];
    foreach ($userData['encshares'] ?? [] as $target => $encB64) {
        $encShare = base64_decode($encB64);
        if (openssl_private_decrypt($encShare, $plainShare, $rsaPrivKey)) {
            $_SESSION['my_shares'][$target] = base64_encode($plainShare);
        }
    }
}

