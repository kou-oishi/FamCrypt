<?php
// request_approve.php — Handle approval of a request via emailed token
// - Approver must login and match the token's approver
// - Adds approver's share (hex) to the request JSON
// - Marks triggered if SHARE_T reached
require_once __DIR__ . '/app/support/session.php';
require_once __DIR__ . '/app/support/mail_auth.php';
require_once __DIR__ . '/app/support/config.php';
require_once __DIR__ . '/app/support/requests.php';
require_once __DIR__ . '/app/support/page.php';

$REQUEST_TTL = 86400;
$t_required  = get_share_t() ?? 2;

$token = $_GET['token'] ?? '';
$data  = mail_auth_validate_token($token);

if (!$data || ($data['type'] ?? '') !== 'approval') {
    abort_with_status_page(400, '承認エラー', '無効または期限切れのトークンです。', 'index.php', 'ログイン画面へ戻る');
}

$_SESSION['pending_approval'] = $data;
if (!is_logged_in()) {
    $_SESSION['after_login_redirect'] = 'request_approve.php?token=' . urlencode($token);
    header('Location: index.php'); exit;
}

// After login
$approval = $_SESSION['pending_approval'] ?? null;
unset($_SESSION['pending_approval']);
if (!$approval) abort_with_status_page(400, '承認エラー', '承認情報が見つかりません。');

$approver   = $_SESSION['username'];
$expected   = $approval['approver'] ?? '';
$targetUser = $approval['target'] ?? '';
if ($approver !== $expected) abort_with_status_page(403, '承認エラー', 'このリンクはあなたには無効です。');
if ($targetUser === '')     abort_with_status_page(400, '承認エラー', '対象ユーザー情報が不正です。');

$requestPath = request_file_path($targetUser);
$req = load_request_json($requestPath);
if (!$req) abort_with_status_page(404, '承認エラー', '該当するリクエストが見つかりません。');

if (request_age_seconds($req) > $REQUEST_TTL) {
    @unlink($requestPath);
    abort_with_status_page(410, '承認エラー', 'リクエストは期限切れのため破棄されました。');
}

$approvedBefore = isset($req['approvals'][$approver]) || isset($req['shares'][$approver]);
if (!$approvedBefore) {
    if (!isset($_SESSION['my_shares'][$targetUser])) {
        abort_with_status_page(400, '承認エラー', '対象ユーザーの share がセッションにありません。再ログインしてください。');
    }
    // <<<<<< CHANGED: store as URL-safe base64 >>>>>>
    $raw = (string)$_SESSION['my_shares'][$targetUser];
    $req['approvals'][$approver] = ['time' => time()];
    $req['shares'][$approver]    = pack_request_share($raw);
}

// Threshold check
$approvedCount = request_share_count($req);
if ($approvedCount >= $t_required) $req['triggered'] = true;

// Save
save_request_json_atomic($requestPath, $req);
?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>承認完了</title>
<link href="assets/css/basic-style.css" rel="stylesheet">
</head>
<body>
<div class="container">
    <h2>情報開示の承認</h2>
    <p>あなた（<?= h($approver) ?>）は <strong><?= h($targetUser) ?></strong> さんの情報開示を承認しました。</p>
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
