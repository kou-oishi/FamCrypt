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

// Detect viewable shared file (triggered = true)
$requestDir = __DIR__ . '/tmps/request/';
$viewableTarget = null;

foreach (glob($requestDir . '*__' . $username . '.json') as $file) {
    $json = json_decode(file_get_contents($file), true);
    if (!empty($json['triggered']) && !empty($json['target_user'])) {
        $viewableTarget = $json['target_user'];
        break; // Only one shown
    }
}
?>

<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8" />
<title>ダッシュボード</title>
<link href="assets/css/basic-style.css" rel="stylesheet">
<style>
/* Additional style for view button */
.view-button {
    background-color: #28a745;
    margin: 2rem 0 1rem 0;
}
.view-button:hover {
    background-color: #218838;
}
</style>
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

        <?php if ($viewableTarget): ?>
            <li>
                <form method="GET" action="view_shared.php">
                    <input type="hidden" name="target" value="<?= htmlspecialchars($viewableTarget) ?>">
                    <button type="submit" class="menu-link view-button">
                        <?= htmlspecialchars($viewableTarget) ?>のファイルを表示する
                    </button>
                </form>
            </li>
            <br>
        <?php endif; ?>

        <li><a href="logout.php">ログアウト</a></li>
    </ul>
</div>

</body>
</html>
