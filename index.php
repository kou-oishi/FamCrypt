<?php
// index.php — login page with optional URL authentication
require_once 'session.php';
require_once 'config/init.php';
require_once 'mail_auth.php';

$error = '';
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    $userFile = __DIR__ . "/users/{$username}.json";
    if (!file_exists($userFile)) {
        $error = 'User not found.';
    } else {
        $userData = json_decode(file_get_contents($userFile), true);
        if (!password_verify($password, $userData['password_hash'])) {
            $error = 'Invalid password.';
        } else {
            if (USE_URL_AUTH) {
                try {
                    $success = auto_mail_send([
                        'token_data'  => [
                            'username' => $username,
                            'password' => $password  // for later decryption
                        ],
                        'recipient'   => $userData['email'],
                        'target_file' => 'login_token.php',
                        'subject'     => 'Complete your login',
                        'body'        => <<<EOD
Hello {$username},

You attempted to log in to your SecureStore account.

Please click the link below to complete your login:

__URL__

If you did not attempt to log in, you may ignore this email.

Regards,
SecureStore Team
EOD,
                        'expires'     => 600  // 10 minutes
                    ]);

                    if ($success) {
                        $message = "A confirmation link has been sent to your email. Please click the link to complete login.";
                    } else {
                        $error = "Failed to send confirmation email. Please try again later.";
                    }
                } catch (Exception $e) {
                    $error = "Error: " . $e->getMessage();
                }
            } else {
                // Direct login (no URL auth)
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
                    $error = 'Failed to decrypt private key with the provided password.';
                } else {
                    $aesKey = hash('sha256', $privKeyPem, true);
                    login($username, $aesKey);
                    header('Location: dashboard.php');
                    exit();
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<title>Login</title>
<link href="assets/css/basic-style.css" rel="stylesheet" />
</head>
<body>

<div class="container">
    <h2>Login</h2>

    <?php if ($error): ?>
        <p class="error"><?=htmlspecialchars($error)?></p>
    <?php endif; ?>
    <?php if ($message): ?>
        <p class="message"><?=htmlspecialchars($message)?></p>
    <?php endif; ?>

    <form method="POST" class="form">
        <label for="username" class="form-label">Username</label>
        <input id="username" name="username" class="form-input" required>

        <label for="password" class="form-label">Password</label>
        <input id="password" name="password" type="password" class="form-input" required>

        <ul class="menu">
            <li><button type="submit" class="menu-link">Login</button></li>
        </ul>
    </form>
</div>

</body>
</html>
