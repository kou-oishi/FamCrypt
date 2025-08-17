<?php
// request_approve.php — Handle approval of a request via emailed token
// - Approver must login and match the token's approver
// - Adds approver's share (hex) to the request JSON
// - Marks triggered if SHARE_T reached
require_once 'session.php';
require_once 'mail_auth.php';
require_once 'config.php';
require_once 'config_utils.php';
require_once 'request_utils.php';

$REQUEST_TTL = 86400;
$t_required  = get_share_t() ?? 2;

$token = $_GET['token'] ?? '';
$data  = mail_auth_validate_token($token, 3600);

if (!$data || ($data['type'] ?? '') !== 'approval') {
    die("<h1 style='color:red;'>無効または期限切れのトークンです。</h1>");
}

$_SESSION['pending_approval'] = $data;
if (!is_logged_in()) {
    $_SESSION['after_login_redirect'] = 'request_approve.php?token=' . urlencode($token);
    header('Location: index.php'); exit;
}

// After login
$approval = $_SESSION['pending_approval'] ?? null;
unset($_SESSION['pending_approval']);
if (!$approval) die("<h1 style='color:red;'>承認情報が見つかりません。</h1>");

$approver   = $_SESSION['username'];
$expected   = $approval['approver'] ?? '';
$targetUser = $approval['target'] ?? '';
if ($approver !== $expected) die("<h1 style='color:red;'>このリンクはあなたには無効です。</h1>");
if ($targetUser === '')     die("<h1 style='color:red;'>対象ユーザー情報が不正です。</h1>");

$requestPath = request_dir() . "{$targetUser}.json";
$req = load_request_json($requestPath);
if (!$req) die("<h1 style='color:red;'>該当するリクエストが見つかりません。</h1>");

$age = time() - intval($req['created_at'] ?? 0);
if ($age > $REQUEST_TTL) { @unlink($requestPath); die("<h1 style='color:red;'>リクエストは期限切れのため破棄されました。</h1>"); }

$approvedBefore = isset($req['approvals'][$approver]) || isset($req['shares'][$approver]);
if (!$approvedBefore) {
    if (!isset($_SESSION['my_shares'][$targetUser])) {
        die("<h1 style='color:red;'>対象ユーザーの share がセッションにありません。再ログインしてください。</h1>");
    }
    // <<<<<< CHANGED: store as URL-safe base64 >>>>>>
    $raw = (string)$_SESSION['my_shares'][$targetUser];
    $req['approvals'][$approver] = ['time' => time()];
    $req['shares'][$approver]    = pack_request_share($raw);
}

// Threshold check (unchanged)
$approvedCount = isset($req['shares']) && is_array($req['shares']) ? count($req['shares']) : 0;
if ($approvedCount >= $t_required) $req['triggered'] = true;

// Save
save_request_json_atomic($requestPath, $req);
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
    <p>あなた（<?= htmlspecialchars($approver) ?>）は <strong><?= htmlspecialchars($targetUser) ?></strong> さんの情報開示を承認しました。</p>
    <p>現在の承認者数： <strong><?= (int)$approvedCount ?> / <?= (int)$t_required ?></strong></p>
    <?php if (!empty($req['triggered'])): ?>
        <p style="color:green;">※ しきい値に達しました。ダッシュボードから閲覧できます。</p>
    <?php else: ?>
        <p>※ しきい値に達していません。あと <?= (int)($t_required - $approvedCount) ?> 人の承認が必要です。</p>
    <?php endif; ?>
    <p><a href="dashboard.php" class="back-link">ダッシュボードへ戻る</a></p>
</div>
</body>
</html>
