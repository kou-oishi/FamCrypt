<?php
// profile.php
require_once 'session.php';
require_login();

$username = $_SESSION['username'];
$userFile = __DIR__ . "/users/{$username}.json";

$error = '';
$success = '';

if (!file_exists($userFile)) {
    die("User data not found.");
}

$userData = json_decode(file_get_contents($userFile), true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $currentPass = $_POST['current_password'] ?? '';
    $newPass1 = $_POST['new_password'] ?? '';
    $newPass2 = $_POST['confirm_password'] ?? '';

    // Check current password
    if (!password_verify($currentPass, $userData['password_hash'])) {
        $error = "Current password is incorrect.";
    }
    // Check new password confirmation
    elseif ($newPass1 !== $newPass2) {
        $error = "New password and confirmation do not match.";
    }
    // Check password length or complexity if desired
    elseif (strlen($newPass1) < 8) {
        $error = "New password must be at least 8 characters.";
    } 
    else {
        // Re-encrypt private key with new password

        // Decode encrypted private key
        $encPrivKeyB64 = $userData['encrypted_private_key'];
        $encPrivKeyRaw = base64_decode($encPrivKeyB64);
        $ivLength = openssl_cipher_iv_length('AES-256-CBC');
        $iv = substr($encPrivKeyRaw, 0, $ivLength);
        $encPrivKey = substr($encPrivKeyRaw, $ivLength);

        // Decrypt with current password
        $privKeyPem = openssl_decrypt($encPrivKey, 'AES-256-CBC', hash('sha256', $currentPass, true), OPENSSL_RAW_DATA, $iv);

        if ($privKeyPem === false) {
            $error = "Failed to decrypt private key with current password.";
        } else {
            // Encrypt private key with new password
            $newIv = random_bytes($ivLength);
            $newEncPrivKey = openssl_encrypt($privKeyPem, 'AES-256-CBC', hash('sha256', $newPass1, true), OPENSSL_RAW_DATA, $newIv);
            $userData['encrypted_private_key'] = base64_encode($newIv . $newEncPrivKey);

            // Update password hash
            $userData['password_hash'] = password_hash($newPass1, PASSWORD_DEFAULT);

            // Save updated user data
            file_put_contents($userFile, json_encode($userData, JSON_PRETTY_PRINT));

            $success = "Password changed successfully.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<title>Change Password - <?=htmlspecialchars($username)?></title>
<link href="assets/css/basic-style.css" rel="stylesheet">
</head>
<body>

<div class="container">
    <h2>Change Password for <?=htmlspecialchars($username)?></h2>

    <?php if ($error): ?>
        <div class="error"><?=htmlspecialchars($error)?></div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="message"><?=htmlspecialchars($success)?></div>
    <?php endif; ?>

    <form method="POST" class="form">
        <label for="current_password" class="form-label">Current Password</label>
        <input id="current_password" type="password" name="current_password" class="form-input" required>

        <label for="new_password" class="form-label">New Password</label>
        <input id="new_password" type="password" name="new_password" class="form-input" required>

        <label for="confirm_password" class="form-label">Confirm New Password</label>
        <input id="confirm_password" type="password" name="confirm_password" class="form-input" required>

        <ul class="menu">
            <li><button type="submit" class="menu-link">Change Password</button></li>
        </ul>
    </form>

    <p><a href="dashboard.php" class="back-link">Back to Dashboard</a></p>
</div>

</body>
</html>
