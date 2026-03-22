<?php
// login_token.php — confirm login via emailed token (modern flow)
// UI strings: Japanese; Comments: English only

require_once __DIR__ . '/app/support/session.php';
require_once __DIR__ . '/app/support/mail_auth.php';

$error = '';

// Read token from GET
$token = $_GET['token'] ?? '';
if (!$token) {
    $error = "トークンが指定されていません。";
} else {
    // Validate token (default 10 minutes)
    $data = mail_auth_validate_token($token);
    if (!$data || !isset($data['username'], $data['password'])) {
        $error = "トークンが無効、または有効期限が切れています。";
    } else {
        $username = (string)$data['username'];
        $password = (string)$data['password'];

        // Use the unified login() which:
        // - verifies password hash,
        // - decrypts RSA private key with password+salt,
        // - reconstructs K_data from self_shares (RSA),
        // - populates $_SESSION.
        if (login($username, $password)) {
            // Invalidate token after successful login to prevent reuse
            mail_auth_invalidate_token($token);

            // Redirect to next page
            $redirect = $_SESSION['after_login_redirect'] ?? 'dashboard.php';
            unset($_SESSION['after_login_redirect']);
            header("Location: {$redirect}");
            exit;
        } else {
            // Login failed due to password/K_data reconstruction, etc.
            $error = "ログインに失敗しました（パスワードまたはK_data復元の問題）。";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>ログインエラー</title>
    <link href="assets/css/basic-style.css" rel="stylesheet" />
</head>
<body>
<div class="container">
    <h2>ログインエラー</h2>
    <p class="error"><?= htmlspecialchars($error) ?></p>
    <p><a href="index.php" class="back-link">ログイン画面へ戻る</a></p>
</div>
</body>
</html>
