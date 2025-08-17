<?php
// chg_mail_confirm.php (email change confirmation page)
require_once 'session.php';
require_login();
require_once 'mail_auth.php';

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
        $userFile = __DIR__ . "/users/{$data['username']}.json";
        if (!file_exists($userFile)) {
            $error = "User data not found.";
        } else {
            $userData = json_decode(file_get_contents($userFile), true);
            $userData['email'] = $data['new_email'];
            file_put_contents($userFile, json_encode($userData, JSON_PRETTY_PRINT));

            mail_auth_invalidate_token($token);

            $message = "Your email address has been updated successfully.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<title>メールアドレス変更の承認</title>
<link href="assets/css/edit-style.css" rel="stylesheet" />
</head>
<body>

<h2>メールアドレス変更を承認しました。</h2>

<?php if ($error): ?>
    <div class="error"><?=htmlspecialchars($error)?></div>
<?php else: ?>
    <div class="message"><?=htmlspecialchars($message)?></div>
<?php endif; ?>

<ul class="menu">
    <li><a href="dashboard.php" class="menu-link">ダッシュボードに戻る</a></li>
</ul>

</body>
</html>
