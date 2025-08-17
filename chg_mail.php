<?php
// chg_mail.php (email change request page)
require_once 'session.php';
require_login();
require_once 'mail_auth.php';

$username = $_SESSION['username'];
$userFile = __DIR__ . "/users/{$username}.json";

if (file_exists($userFile)) {
    $userData = json_decode(file_get_contents($userFile), true);
    if (!empty($userData['email'])) $email = $userData['email'];
} else {
    die("User data not found.");
}

$userData = json_decode(file_get_contents($userFile), true);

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
                'recipient'   => $newEmail,
                'target_file' => 'chg_mail_confirm.php',
                'subject'     => 'Confirm your email change request',
                'body'        => <<<EOD
Hello {$username},

You requested to change your email address for your account.

Please click the link below to confirm this change:

__URL__

If you did not request this change, please ignore this email.

Regards,
SecureStore Team
EOD,
                'expires'     => 3600  // 1 hour expiration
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
<title>Change Email Address - <?=htmlspecialchars($username)?></title>
<link href="assets/css/basic-style.css" rel="stylesheet" />
</head>
<body>

<div class="container">
    <h2><?=htmlspecialchars($username)?>のメールアドレスを更新する。</h2>
    <p class="email">あなたのメールアドレス：<?= htmlspecialchars($email) ?></p>
    
    <?php if ($error): ?>
        <div class="error"><?=htmlspecialchars($error)?></div>
    <?php endif; ?>
    <?php if ($message): ?>
        <div class="message"><?=htmlspecialchars($message)?></div>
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
