<?php
// chg_passwd.php — Change password and re-encrypt password-protected materials
// UI strings: Japanese; Comments: English only

require_once __DIR__ . '/app/support/session.php';
require_once __DIR__ . '/app/support/crypto.php';
require_once __DIR__ . '/app/support/page.php';
require_login();

$username = $_SESSION['username'];
$error = '';
$success = '';

$userData = load_user($username);
if (!$userData) {
    die("User data not found.");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Read inputs
    $currentPass = $_POST['current_password'] ?? '';
    $newPass1    = $_POST['new_password'] ?? '';
    $newPass2    = $_POST['confirm_password'] ?? '';

    // Basic validations
    if (!password_verify($currentPass, $userData['password_hash'])) {
        $error = "現在のパスワードが正しくありません。";
    } elseif ($newPass1 !== $newPass2) {
        $error = "新しいパスワードと確認用の入力が一致しません。";
    } elseif (strlen($newPass1) < 8) {
        $error = "新しいパスワードは8文字以上にしてください。";
    } else {
        // Ensure fields exist
        $saltB64 = $userData['password_salt'] ?? null;
        $encPrivKeyB64 = $userData['password_enc_privkey'] ?? null;
        if (!$saltB64 || !$encPrivKeyB64) {
            $error = "内部エラー: password_salt または password_enc_privkey が見つかりません。";
        } else {
            // 1) Re-encrypt RSA private key with new password (using utils only)
            //    - Derive AES keys from current/new passwords with the same salt
            $salt = base64_decode($saltB64);
            $curKey = derive_key_from_password($currentPass, $salt);
            $newKey = derive_key_from_password($newPass1,   $salt);

            // Decrypt PEM private key using current password-derived key
            $privKeyPem = decrypt_with_password($encPrivKeyB64, $curKey);
            if ($privKeyPem === null) {
                $error = "パスワード変更処理中に秘密鍵の復号に失敗しました。";
            } else {
                // Re-encrypt PEM with new password-derived key
                $userData['password_enc_privkey'] = encrypt_with_password($privKeyPem, $newKey);

                // Update application login hash
                $userData['password_hash'] = password_hash($newPass1, PASSWORD_DEFAULT);

                // 2) Optional: rebuild encshares_password cache with new password
                //    - Decrypt each RSA-encrypted encshare to raw share, then re-encrypt with AES(newKey)
                $rsaPrivRes = openssl_pkey_get_private($privKeyPem);
                if ($rsaPrivRes) {
                    $ivlen = openssl_cipher_iv_length('AES-256-CBC');
                    $encsharesPassword = [];
                    $encshares = $userData['encshares'] ?? [];

                    foreach ($encshares as $owner => $encB64) {
                        $encShare = base64_decode($encB64);
                        if (!openssl_private_decrypt($encShare, $rawShare, $rsaPrivRes)) {
                            $error = "一部の共有鍵の再暗号化に失敗しました（{$owner}）。";
                            break;
                        }
                        // Re-encrypt raw share with AES newKey: base64( IV||CT )
                        $iv  = random_bytes($ivlen);
                        $ct  = openssl_encrypt($rawShare, 'AES-256-CBC', $newKey, OPENSSL_RAW_DATA, $iv);
                        $encsharesPassword[$owner] = base64_encode($iv . $ct);
                    }

                    if (!$error) {
                        $userData['encshares_password'] = $encsharesPassword;
                    }
                }
                // Note: self_shares are RSA-encrypted in current design; no password re-encryption needed.

                // Persist user data
                if (!$error) {
                    if (!save_user($username, $userData)) {
                        $error = "内部エラー: ユーザーデータの保存に失敗しました。";
                    } else {
                        // Enforce re-login so that session state is refreshed
                        logout();
                        header('Location: index.php?msg=passwd_changed');
                        exit();
                    }
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title><?= h($username) ?> のパスワード変更</title>
<link href="assets/css/basic-style.css" rel="stylesheet">
</head>
<body>
<div class="container">
    <h2><?= h($username) ?> のパスワード変更</h2>

    <?php if ($error): ?>
        <div class="error"><?= h($error) ?></div>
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
            <li><a href="dashboard.php" class="menu-link">ダッシュボードに戻る</a></li>
        </ul>
    </form>
</div>
</body>
</html>
