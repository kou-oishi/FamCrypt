<?php
// dashboard.php — Show actions and any viewable targets whose request reached threshold
require_once 'session.php';
require_login();

require_once 'config.php';
require_once 'config_utils.php';
require_once 'request_utils.php';

$username     = $_SESSION['username'];
$userFile     = __DIR__ . "/users/{$username}.json";
$email        = '不明';
$REQUEST_TTL  = 86400; // 1 day
$t_required   = get_share_t() ?? 2;

if (file_exists($userFile)) {
    $userData = json_decode(file_get_contents($userFile), true);
    if (!empty($userData['email'])) $email = $userData['email'];
}

// Scan all request files: tmps/request/{target}.json
$viewableTargets = [];
$requestDir = request_dir();
if (is_dir($requestDir)) {
    foreach (glob($requestDir . '*.json') as $file) {
        $req = load_request_json($file);
        if (!$req) continue;

        $target = $req['target'] ?? null;
        $createdAt = intval($req['created_at'] ?? 0);
        if (!$target || $createdAt <= 0) continue;

        // TTL check
        if (time() - $createdAt > $REQUEST_TTL) {
            @unlink($file);
            continue;
        }

        // Threshold check
        $countShares = isset($req['shares']) && is_array($req['shares']) ? count($req['shares']) : 0;
        $triggered = !empty($req['triggered']) || ($countShares >= $t_required);

        if ($triggered) {
            // Everyone can view once triggered
            $viewableTargets[] = $target;
        }
    }
    // De-dup
    $viewableTargets = array_values(array_unique($viewableTargets));
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8" />
<title>ダッシュボード</title>
<link href="assets/css/basic-style.css" rel="stylesheet">
<style>
.view-button {
    background-color: #28a745;
    margin: 0.5rem 0;
}
.view-button:hover { background-color: #218838; }
</style>
</head>
<body>
<div class="container">
    <h2><?= htmlspecialchars($username) ?> のダッシュボード</h2>
    <p class="email">あなたのメールアドレス：<?= htmlspecialchars($email) ?></p>

    <ul class="menu">
        <li><a href="edit.php">秘密ファイルを編集する</a></li>
        <li><a href="chg_passwd.php">パスワードを変更する</a></li>
        <li><a href="chg_mail.php">メールアドレスを変更する</a></li>
        <li><a href="request_access.php">メンバの情報を開示リクエストする</a></li>

        <?php if (!empty($viewableTargets)): ?>
            <br>
            <?php foreach ($viewableTargets as $t): ?>
                <li>
                    <form method="GET" action="request_view.php" style="display:inline;">
                        <input type="hidden" name="target" value="<?= htmlspecialchars($t) ?>">
                        <button type="submit" class="menu-link view-button">
                            <?= htmlspecialchars($t) ?> のファイルを表示する
                        </button>
                    </form>
                </li>
            <?php endforeach; ?>
            <br>
        <?php endif; ?>

        <li style="margin-top:1rem;"><a href="logout.php">ログアウト</a></li>
    </ul>
</div>
</body>
</html>
