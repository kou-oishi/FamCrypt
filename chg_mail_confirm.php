<?php
// chg_mail_confirm.php (email change confirmation page)
require_once __DIR__ . '/app/support/session.php';
require_login();
require_once __DIR__ . '/app/support/mail_auth.php';
require_once __DIR__ . '/app/support/users.php';
require_once __DIR__ . '/app/support/page.php';

$token = $_GET['token'] ?? '';
$error = '';
$message = '';

if (!$token) {
    $error = "Invalid or missing token.";
} else {
    $data = mail_auth_validate_token($token);

    if ($data === null) {
        $error = "Invalid or expired token.";
    } elseif ($data['username'] !== $_SESSION['username']) {
        $error = "Token does not match the logged-in user.";
    } else {
        // Update user's email address
        $userData = load_user($data['username']);
        if ($userData === false) {
            $error = "User data not found.";
        } else {
            $userData['email'] = $data['new_email'];
            if (!save_user($data['username'], $userData)) {
                $error = "Failed to update email address.";
            } else {
                mail_auth_invalidate_token($token);

                $message = "Your email address has been updated successfully.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>メールアドレス変更の承認</title>
<link href="assets/css/basic-style.css" rel="stylesheet" />
</head>
<body>

<h2>メールアドレス変更を承認しました。</h2>

<div class="container">
<?php if ($error): ?>
    <div class="error"><?= h($error) ?></div>
<?php else: ?>
    <div class="message"><?= h($message) ?></div>
<?php endif; ?>

<ul class="menu">
    <li><a href="dashboard.php" class="menu-link">ダッシュボードに戻る</a></li>
</ul>
</div>

</body>
</html>
