<?php
// chg_mail.php (email change request page)
require_once __DIR__ . '/app/support/session.php';
require_login();
require_once __DIR__ . '/app/support/mail_auth.php';
require_once __DIR__ . '/app/support/users.php';
require_once __DIR__ . '/app/support/page.php';

$username = $_SESSION['username'];
$userData = load_user($username);
if ($userData === false) {
    abort_with_status_page(404, 'メールアドレス変更', 'ユーザーデータが見つかりません。');
}
$email = user_email($userData);

$error = '';
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newEmail = trim($_POST['new_email'] ?? '');

    if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email address.";
    } elseif ($newEmail === $userData['email']) {
        $error = "New email is same as current email.";
    } else {
        try {
            // Use auto_mail_send to generate token, build URL, send mail
            $success = auto_mail_send([
                'token_data'  => [
                    'username'   => $username,
                    'new_email'  => $newEmail
                ],
                'expires'     => 3600,  // 1 hour expiration
                'recipient'   => $newEmail,
                'target_file' => 'chg_mail_confirm.php',
                'subject'     => "[" . SYSTEM_NAME . "] メールアドレス変更の承認",
                'body'        => <<<EOD
{$username}さん、

メールアドレスの変更リクエストを受け付けました。
以下のリンクをクリックして変更を完了してください。

__URL__

このメールに心当たりがない場合は無視してください。
EOD
            ]);

            if ($success) {
                $message = "Confirmation email sent to $newEmail. Please check your inbox.";
            } else {
                $error = "Failed to send confirmation email. Please try again later.";
            }
        } catch (Exception $e) {
            $error = "Error: " . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Change Email Address - <?= h($username) ?></title>
<link href="assets/css/basic-style.css" rel="stylesheet" />
</head>
<body>

<div class="container">
    <h2><?= h($username) ?>のメールアドレスを更新する。</h2>
    <p class="email">あなたのメールアドレス：<?= h($email) ?></p>
    
    <?php if ($error): ?>
        <div class="error"><?= h($error) ?></div>
    <?php endif; ?>
    <?php if ($message): ?>
        <div class="message"><?= h($message) ?></div>
    <?php endif; ?>

    <form method="POST" class="form">
        <label for="new_email" class="form-label">新しいメールアドレス</label>
        <input id="new_email" type="email" name="new_email" class="form-input" required>

        <ul class="menu">
            <li><button type="submit" class="menu-link">このアドレスに承認リンクを送信する</button></li>
            <li><a href="dashboard.php" class="menu-link">ダッシュボードに戻る</a></li>
        </ul>
    </form>
</div>

</body>
</html>
