<?php
// request_access.php — issue a request to open another user's data
require_once 'session.php';
require_login();
require_once 'config/init.php';
require_once 'mail_auth.php';

$username = $_SESSION['username'];
$userDir = __DIR__ . '/users/';
$requestDir = __DIR__ . '/tmps/request/';

if (!is_dir($requestDir)) {
    mkdir($requestDir, 0700, true);
}

$users = [];
foreach (glob($userDir . '*.json') as $file) {
    $u = basename($file, '.json');
    if ($u !== $username) {
        $users[] = $u;
    }
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $target = $_POST['target_user'] ?? '';

    error_log("DEBUG target = " . var_export($target, true));
    error_log("DEBUG my_shares keys = " . implode(", ", array_keys($_SESSION['my_shares'])));

    if (!in_array($target, $users, true)) {
        $error = '無効な対象ユーザーが選択されました。';
    } elseif (!isset($_SESSION['my_shares'][$target])) {
        $error = '現在のセッションには対象ユーザーのshareが含まれていません。再ログインしてください。';
    } else {
        $requestFile = $requestDir . $target . '.json';

        $requestData = [
            'target_user' => $target,
            'initiator' => $username,
            'created_at' => time(),
            'approvals' => [],
        ];

        // Add self as approved using session-stored share
        if (!isset($requestData['shares'])) {
            $requestData['shares'] = [];
        }

        $requestData['shares'][$username] = base64_encode($_SESSION['my_shares'][$target]);
        $requestData['approvals'][$username] = [
            'time' => time(),
        ];

        // Send approval emails to other users
        foreach ($users as $other) {
            if ($other === $target) continue;

            $otherFile = $userDir . $other . '.json';
            if (!file_exists($otherFile)) continue;

            $otherData = json_decode(file_get_contents($otherFile), true);
            $email = $otherData['email'] ?? '';
            if (!$email) continue;

            auto_mail_send([
                'token_data' => [
                    'type'       => 'approval',
                    'approver'   => $other,
                    'target'     => $target,
                    'request_id' => $target
                ],
                'recipient'   => $email,
                'target_file' => 'approve_request.php',
                'subject'     => "[SecureStore] 「{$target}」さんの情報開示の承認依頼",
                'body'        => <<<EOT
{$other}さん

「{$target}」さんの暗号化情報について、あなたの承認が求められています。

以下のリンクをクリックし、ログインして承認してください：

__URL__

SecureStore
EOT
            ]);
        }

        file_put_contents($requestFile, json_encode($requestData, JSON_PRETTY_PRINT));
        $success = "「{$target}」さんの情報開示リクエストを作成し、確認メールを送信しました。";
    }
}
?>

<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <title>情報開示リクエスト</title>
    <link href="assets/css/basic-style.css" rel="stylesheet">
</head>
<body>
<div class="container">
    <h2>情報開示をリクエストする</h2>

    <?php if ($error): ?>
        <div class="error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="message"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <form method="POST" class="form">
        <label class="form-label">対象ユーザーを選択：</label><br>
        <?php foreach ($users as $u): ?>
            <label>
                <input type="radio" name="target_user" value="<?= htmlspecialchars($u) ?>" required>
                <?= htmlspecialchars($u) ?>
            </label><br>
        <?php endforeach; ?>

        <ul class="menu">
            <li><button type="submit" class="menu-link">リクエスト送信</button></li>
            <li><a href="dashboard.php" class="menu-link">ダッシュボードに戻る</a></li>
        </ul>
    </form>
</div>
</body>
</html>
