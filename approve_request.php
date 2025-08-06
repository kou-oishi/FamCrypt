<?php
// approve_request.php — Handle approval of a request via emailed token
require_once 'session.php';
require_once 'mail_auth.php';

$token = $_GET['token'] ?? '';
$data = mail_auth_validate_token($token, 3600);  // Token valid for 1 hour

if (!$data || ($data['type'] ?? '') !== 'approval') {
    die("<h1 style='color:red;'>無効または期限切れのトークンです。</h1>");
}

// Save approval info into session until after login
$_SESSION['pending_approval'] = $data;

if (!is_logged_in()) {
    $_SESSION['after_login_redirect'] = 'approve_request.php?token=' . urlencode($token);
    header('Location: index.php');
    exit;
}

// --- After login ---
$approval = $_SESSION['pending_approval'] ?? null;
unset($_SESSION['pending_approval']);

if (!$approval) {
    die("<h1 style='color:red;'>承認情報が見つかりません。</h1>");
}

$approver = $_SESSION['username'];
if ($approver !== $approval['approver']) {
    die("<h1 style='color:red;'>このリンクはあなたには無効です。</h1>");
}

$requestId = $approval['request_id'] ?? '';
$targetUser = $approval['target'] ?? '';
$requester = $approval['requester'] ?? '';
$requestPath = __DIR__ . "/tmps/request/{$requestId}.json";

if (!file_exists($requestPath)) {
    die("<h1 style='color:red;'>該当するリクエストが見つかりません。</h1>");
}

$request = json_decode(file_get_contents($requestPath), true);

// Add approval if not already present
if (!isset($request['approvals'][$approver])) {
    if (!isset($_SESSION['my_shares'][$targetUser])) {
        die("<h1 style='color:red;'>この対象ユーザーのshareがセッションに存在しません。</h1>");
    }

    $share = $_SESSION['my_shares'][$targetUser];
    $request['approvals'][$approver] = [
        'time' => time()
    ];
    $request['shares'][$approver] = base64_encode($share);
}

// Load Shamir config and check threshold
$shamirCfg = json_decode(file_get_contents(__DIR__ . '/config/shamir_config.json'), true);
$threshold = $shamirCfg['threshold'] ?? 2;
$approvedCount = count($request['approvals']);

// Set triggered flag if threshold met
if ($approvedCount >= $threshold) {
    $request['triggered'] = true;
}

file_put_contents($requestPath, json_encode($request, JSON_PRETTY_PRINT));
?>

<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8" />
<title>承認完了</title>
<link href="assets/css/basic-style.css" rel="stylesheet">
</head>
<body>

<div class="container">
    <h2>情報開示の承認</h2>

    <p>あなた（<?= htmlspecialchars($approver) ?>）は <strong><?= htmlspecialchars($targetUser) ?></strong> さんの秘密情報の開示を承認しました。</p>

    <p>現在の承認者数： <strong><?= $approvedCount ?> / <?= $threshold ?></strong></p>

    <?php if ($approvedCount >= $threshold): ?>
        <p style="color:green;">※ しきい値に達しました。リクエスタ（<?= htmlspecialchars($requester) ?>）がデータを閲覧可能になります。</p>
    <?php else: ?>
        <p>※ しきい値に達していません。あと <?= $threshold - $approvedCount ?> 人の承認が必要です。</p>
    <?php endif; ?>

    <p><a href="dashboard.php" class="back-link">ダッシュボードへ戻る</a></p>
</div>

</body>
</html>
