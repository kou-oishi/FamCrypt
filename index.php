<?php
// index.php
require_once 'session.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';

    $userFile = __DIR__ . "/users/{$username}.json";
    if (file_exists($userFile)) {
        $userData = json_decode(file_get_contents($userFile), true);
        if (password_verify($password, $userData['password_hash'])) {
            // Decrypt private key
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
                $error = 'Failed to decrypt private key with provided password.';
            } else {
                // Derive AES key from private key PEM
                $aesKey = hash('sha256', $privKeyPem, true);
                login($username, $aesKey);
                header('Location: dashboard.php');
                exit();
            }
        } else {
            $error = 'Invalid password.';
        }
    } else {
        $error = 'User not found.';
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