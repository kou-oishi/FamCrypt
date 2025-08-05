<?php
// chg_passwd.php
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

    if (!password_verify($currentPass, $userData['password_hash'])) {
        $error = "Current password is incorrect.";
    } elseif ($newPass1 !== $newPass2) {
        $error = "New password and confirmation do not match.";
    } elseif (strlen($newPass1) < 8) {
        $error = "New password must be at least 8 characters.";
    } else {
        $encPrivKeyB64 = $userData['encrypted_private_key'];
        $encPrivKeyRaw = base64_decode($encPrivKeyB64);
        $ivLength = openssl_cipher_iv_length('AES-256-CBC');
        $iv = substr($encPrivKeyRaw, 0, $ivLength);
        $encPrivKey = substr($encPrivKeyRaw, $ivLength);

        $privKeyPem = openssl_decrypt($encPrivKey, 'AES-256-CBC', hash('sha256', $currentPass, true), OPENSSL_RAW_DATA, $iv);
        if ($privKeyPem === false) {
            $error = "パスワード変更に伴うセキュリティ情報更新で問題が生じました。";
        } else {
            $newIv = random_bytes($ivLength);
            $newEncPrivKey = openssl_encrypt($privKeyPem, 'AES-256-CBC', hash('sha256', $newPass1, true), OPENSSL_RAW_DATA, $newIv);
            $userData['encrypted_private_key'] = base64_encode($newIv . $newEncPrivKey);
            $userData['password_hash'] = password_hash($newPass1, PASSWORD_DEFAULT);

            $rsaPrivKey = openssl_pkey_get_private($privKeyPem);
            if (!$rsaPrivKey) {
                $error = "秘密鍵の取得に失敗しました。";
            } else {
                $encshares = $userData['encshares'] ?? [];
                $encsharesPassword = [];

                foreach ($encshares as $owner => $encB64) {
                    $encShare = base64_decode($encB64);
                    if (!openssl_private_decrypt($encShare, $rawShare, $rsaPrivKey)) {
                        $error = "Failed to decrypt share from $owner.";
                        break;
                    }

                    $aesIv = random_bytes($ivLength);
                    $encAES = openssl_encrypt($rawShare, 'AES-256-CBC', hash('sha256', $newPass1, true), OPENSSL_RAW_DATA, $aesIv);
                    $encsharesPassword[$owner] = base64_encode($aesIv . $encAES);
                }

                if (!$error) {
                    $userData['encshares_password'] = $encsharesPassword;
                    file_put_contents($userFile, json_encode($userData, JSON_PRETTY_PRINT));

                    // Log out and redirect to login page  <<<<
                    logout();
                    header('Location: index.php?msg=passwd_changed'); // optional message param
                    exit(); // <<<<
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
<title>Change Password - <?=htmlspecialchars($username)?></title>
<link href="assets/css/basic-style.css" rel="stylesheet">
</head>
<body>

<div class="container">
    <h2>Change Password for <?=htmlspecialchars($username)?></h2>

    <?php if ($error): ?>
        <div class="error"><?=htmlspecialchars($error)?></div>
    <?php endif; ?>

    <form method="POST" class="form">
        <label for="current_password" class="form-label">現在のパスワード</label>
        <input id="current_password" type="password" name="current_password" class="form-input" required>

        <label for="new_password" class="form-label">新しいパスワード</label>
        <input id="new_password" type="password" name="new_password" class="form-input" required>

        <label for="confirm_password" class="form-label">新しいパスワード（確認）</label>
        <input id="confirm_password" type="password" name="confirm_password" class="form-input" required>

        <ul class="menu">
            <li><button type="submit" class="menu-link">パスワードを変更する</button></li>
        </ul>
    </form>

    <p><a href="dashboard.php" class="back-link">ダッシュボードに戻る</a></p>
</div>

</body>
</html>
