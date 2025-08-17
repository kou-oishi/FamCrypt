<?php
// index.php — login page
require_once 'session.php';
require_once 'config_utils.php';
require_once 'mail_auth.php';

$systemName = SYSTEM_NAME;

$error = '';
$message = '';

// Message after password reset
if (isset($_GET['msg']) && $_GET['msg'] === 'passwd_changed') {
    $message = 'パスワードが変更されました。再度ログインしてください。';
}

// Handle POST (login attempt)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    $userFile = __DIR__ . "/users/{$username}.json";
    if (!file_exists($userFile)) {
        $error = 'ユーザーが見つかりません。';
    } else {
        $userData = json_decode(file_get_contents($userFile), true);

        if (!password_verify($password, $userData['password_hash'])) {
            $error = 'パスワードが正しくありません。';
        } else {
            if (USE_URL_AUTH) {
                try {
                    $success = auto_mail_send([
                        'token_data'  => [
                            'username' => $username,
                            'password' => $password
                        ],
                        'expires'     => 600, // Expire in 10 mins
                        'recipient'   => $userData['email'],
                        'target_file' => 'login_token.php',
                        'subject'     => "[" . SYSTEM_NAME . "] ログイン承認",
                        'body'        => <<<EOD
{$username}さん、

{$systemName} へログインを試みました。
以下のリンクをクリックしてログインを完了してください：

__URL__

このメールに心当たりがない場合は無視してください。
EOD
                    ]);

                    if ($success) {
                        $message = '確認用リンクをメールに送信しました。リンクをクリックしてログインを完了してください。';
                    } else {
                        $error = '確認メールの送信に失敗しました。';
                    }
                } catch (Exception $e) {
                    $error = 'エラーが発生しました。';
                }
            } else {
                // Direct login without email confirmation
                if (login($username, $password)) {
                    $redirect = $_SESSION['after_login_redirect'] ?? 'dashboard.php';
                    unset($_SESSION['after_login_redirect']);
                    header("Location: $redirect");
                    exit();
                } else {
                    $error = 'ログインに失敗しました（K_data復元失敗など）。';
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<title>ログイン - <?= htmlspecialchars($systemName) ?></title>
<link href="assets/css/basic-style.css" rel="stylesheet">
</head>
<body>

<div class="container">
    <h2><?= htmlspecialchars($systemName) ?> へログイン</h2>

    <?php if (!empty($message)): ?>
        <div class="message"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>
    <?php if (!empty($error)): ?>
        <div class="error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" class="form">
        <label for="username" class="form-label">ユーザー名</label>
        <input id="username" name="username" type="text" class="form-input" required>

        <label for="password" class="form-label">パスワード</label>
        <input id="password" name="password" type="password" class="form-input" required>

        <ul class="menu">
            <li><button type="submit" class="menu-link">ログイン</button></li>
        </ul>
    </form>
</div>

</body>
</html>
