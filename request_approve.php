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
    abort_with_status_page(400, tr('approve.error_title'), tr('approve.invalid_token'), 'index.php', tr('nav.back_login'));
}

$_SESSION['pending_approval'] = $data;
if (!is_logged_in()) {
    $_SESSION['after_login_redirect'] = 'request_approve.php?token=' . urlencode($token);
    header('Location: index.php'); exit;
}

// After login
$approval = $_SESSION['pending_approval'] ?? null;
unset($_SESSION['pending_approval']);
if (!$approval) abort_with_status_page(400, tr('approve.error_title'), tr('approve.missing_data'));

$approver   = $_SESSION['username'];
$expected   = $approval['approver'] ?? '';
$targetUser = $approval['target'] ?? '';
if ($approver !== $expected) abort_with_status_page(403, tr('approve.error_title'), tr('approve.invalid_link'));
if ($targetUser === '')     abort_with_status_page(400, tr('approve.error_title'), tr('approve.invalid_target'));

$requestPath = request_file_path($targetUser);
$req = load_request_json($requestPath);
if (!$req) abort_with_status_page(404, tr('approve.error_title'), tr('approve.not_found'));

if (request_age_seconds($req) > $REQUEST_TTL) {
    @unlink($requestPath);
    abort_with_status_page(410, tr('approve.error_title'), tr('approve.expired'));
}

$approvedBefore = isset($req['approvals'][$approver]) || isset($req['shares'][$approver]);
if (!$approvedBefore) {
    if (!isset($_SESSION['my_shares'][$targetUser])) {
        abort_with_status_page(400, tr('approve.error_title'), tr('approve.share_missing'));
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
<html lang="<?= h(current_lang()) ?>">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title><?= h(tr('approve.page_title')) ?></title>
<link href="assets/css/basic-style.css" rel="stylesheet">
</head>
<body>
<?php render_language_switcher(); ?>
<div class="container">
    <h2><?= h(tr('approve.heading')) ?></h2>
    <p><?= tr('approve.done', ['approver' => h($approver), 'target' => h($targetUser)]) ?></p>
    <p><?= tr('approve.count', ['count' => (string)$approvedCount, 'required' => (string)$t_required]) ?></p>
    <?php if (!empty($req['triggered'])): ?>
        <p style="color:green;"><?= h(tr('approve.reached')) ?></p>
    <?php else: ?>
        <p><?= h(tr('approve.remaining', ['remaining' => (string)($t_required - $approvedCount)])) ?></p>
    <?php endif; ?>
    <p><a href="dashboard.php" class="back-link"><?= h(tr('nav.back_dashboard')) ?></a></p>
</div>
</body>
</html>
