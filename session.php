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

// Log in user and store AES key in session
function login($username, $aesKey) {
    $_SESSION['username'] = $username;
    $_SESSION['aes_key'] = $aesKey; // store raw binary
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
