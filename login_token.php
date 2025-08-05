<?php
// login_token.php — confirm login via emailed token
require_once 'session.php';
require_once 'mail_auth.php';

$error = '';

$token = $_GET['token'] ?? '';
if (!$token) {
    $error = "Missing token.";
} else {
    $data = mail_auth_validate_token($token, 600); // 10 minutes
    if (!$data || !isset($data['username'], $data['password'])) {
        $error = "Invalid or expired token.";
    } else {
        $username = $data['username'];
        $password = $data['password'];

        $userFile = __DIR__ . "/users/{$username}.json";
        if (!file_exists($userFile)) {
            $error = "User not found.";
        } else {
            $userData = json_decode(file_get_contents($userFile), true);

            $encPrivKeyB64 = $userData['encrypted_private_key'];
            $encPrivKeyRaw = base64_decode($encPrivKeyB64);
            $ivLength = openssl_cipher_iv_length('AES-256-CBC');
            $iv = substr($encPrivKeyRaw, 0, $ivLength);
            $encPrivKey = substr($encPrivKeyRaw, $ivLength);

            $privKeyPem = openssl_decrypt(
                $encPrivKey,
                'AES-256-CBC',
                hash('sha256', $password, true),
                OPENSSL_RAW_DATA,
                $iv
            );

            if ($privKeyPem === false) {
                $error = "Failed to decrypt private key.";
            } else {
                $aesKey = hash('sha256', $privKeyPem, true);
                login($username, $aesKey);
                mail_auth_invalidate_token($token);
                
                $redirect = $_SESSION['after_login_redirect'] ?? 'dashboard.php';
                unset($_SESSION['after_login_redirect']);
                header("Location: $redirect");
                exit;
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <title>Login Error</title>
    <link href="assets/css/basic-style.css" rel="stylesheet" />
</head>
<body>

<div class="container">
    <h2>Login Error</h2>

    <p class="error"><?=htmlspecialchars($error)?></p>
    <p><a href="index.php" class="back-link">Back to Login</a></p>
</div>

</body>
</html>
