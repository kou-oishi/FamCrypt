<?php
require_once 'session.php';
require_login();

$username = $_SESSION['username'];
$userFile = __DIR__ . "/users/{$username}.json";
$email = '不明';

if (file_exists($userFile)) {
    $userData = json_decode(file_get_contents($userFile), true);
    if (!empty($userData['email'])) {
        $email = $userData['email'];
    }
}
?>

<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8" />
<title>ダッシュボード</title>
<link href="assets/css/basic-style.css" rel="stylesheet">
</head>
<body>

<div class="container">
    <h2>ようこそ、<?=htmlspecialchars($username)?></h2>
    <p class="email">あなたのメールアドレス：<?=htmlspecialchars($email)?></p>

    <ul class="menu">
        <li><a href="edit.php">秘密ファイルを編集する</a></li>
        <li><a href="chg_passwd.php">パスワードを変更する</a></li>
        <li><a href="chg_mail.php">メールアドレスを変更する</a></li>
        <li><a href="request_access.php">メンバの情報を開示リクエストする</a></li>
        <li><a href="logout.php">ログアウト</a></li>
    </ul>
</div>

</body>
</html>
