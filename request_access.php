<?php
// request_access.php — issue a request to open another user's data
require_once 'session.php';
require_login();
require_once 'config/init.php';
require_once 'mail_auth.php';

$username = $_SESSION['username'];
$userDir = __DIR__ . '/users/';
$requestDir = __DIR__ . '/tmps/request/';
$t_required = 3; // Minimum approvals required

if (!is_dir($requestDir)) {
    mkdir($requestDir, 0700, true);
}

// Collect all other users
$users = [];
foreach (glob($userDir . '*.json') as $file) {
    $u = basename($file, '.json');
    if ($u !== $username) {
        $users[] = $u;
    }
}

$error = '';
$success = '';
$infoMessage = '';

// Check existing request statuses
foreach ($users as $targetCandidate) {
    $requestId = $targetCandidate . '__' . $username;
    $requestFile = $requestDir . $requestId . '.json';

    if (!file_exists($requestFile)) continue;

    $data = json_decode(file_get_contents($requestFile), true);
    if (!isset($data['created_at'])) continue;

    $triggered = $data['triggered'] ?? false;
    if ($triggered){
        $success     .= "「{$targetCandidate}」に対する開示リクエストが承認済みです。<br>ダッシュボードから開示情報をご覧ください。<br>";
    }
    else{
        $age = time() - $data['created_at'];
        if ($age > 86400) {
            // Delete expired request file
            unlink($requestFile);
            $error .= "以前の「{$targetCandidate}」に対する開示要求は、必要な認証を得られなかったため破棄されました。<br>";
        } else {
            $approvedCount = count($data['approvals'] ?? []);            
            $infoMessage .= "既に「{$targetCandidate}」の開示リクエスト中です。（{$t_required}人中{$approvedCount}人が承認済み）。<br>";
        }
    }
}

// Handle POST submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $target = $_POST['target_user'] ?? '';

    if (!in_array($target, $users, true)) {
        $error .= '無効な対象ユーザーが選択されました。<br>';
    } elseif (!isset($_SESSION['my_shares'][$target])) {
        $error .= '現在のセッションには対象ユーザーのshareが含まれていません。再ログインしてください。<br>';
    } else {
        $requestId = $target . '__' . $username;
        $requestFile = $requestDir . $requestId . '.json';

        // If file exists, delete and start fresh
        if (file_exists($requestFile)) {
            unlink($requestFile);
        }

        // Prepare request data
        $requestData = [
            'target_user' => $target,
            'initiator' => $username,
            'created_at' => time(),
            'approvals' => [],
            'shares' => [],
        ];

        // Add self-approval using session-stored share
        $requestData['shares'][$username] = base64_encode($_SESSION['my_shares'][$target]);
        $requestData['approvals'][$username] = [
            'time' => time(),
        ];

        // Send approval emails to other users except the target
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
                    'requester'  => $username,
                    'request_id' => $requestId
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

        // Save request file
        file_put_contents($requestFile, json_encode($requestData, JSON_PRETTY_PRINT));
        $success = "「{$target}」さんの情報開示リクエストを作成し、確認メールを送信しました。<br>";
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

    <?php if ($success): ?>
        <div class="message"><?= $success ?></div>
    <?php endif; ?>
    <?php if ($infoMessage): ?>
        <div class="info"><?= $infoMessage ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="error"><?= $error ?></div>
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
