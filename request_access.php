<?php
// request_access.php — Create/update a disclosure request with reset-confirm UX.
// Policy:
// - One request file per target: tmps/request/{target}.json
// - Shares are stored as URL-safe base64 via pack_request_share()
// - If an active (not expired) request already exists for the selected target,
//   the UI shows a JS confirm() to reset (drop approvals) or cancel submission.
// - Do NOT delete by TTL here; Dashboard will handle expiry display later.
// - Comments in English only.

require_once __DIR__ . '/app/support/session.php';
require_login();

require_once __DIR__ . '/app/support/config.php';
require_once __DIR__ . '/app/support/mail_auth.php';
require_once __DIR__ . '/app/support/requests.php';
require_once __DIR__ . '/app/support/users.php';
require_once __DIR__ . '/app/support/page.php';

$username    = $_SESSION['username'];
$userDir     = user_storage_dir();
$requestDir  = request_dir();
$requestTTL  = (int) (REQUEST_TTL * 3600.0); // seconds; used only to decide "active" vs "expired" here
$t_required  = get_share_t() ?? 2;

if (!is_dir($requestDir)) {
    mkdir($requestDir, 0700, true);
}

// Enumerate other users (candidates)
$users = [];
foreach (glob($userDir . '*.json') as $file) {
    $u = basename($file, '.json');
    if ($u !== $username) $users[] = $u;
}

$error = $success = $infoMessage = '';

// Build status maps for UI (no deletion by TTL)
$activeTargets   = []; 
$triggeredTargets= []; 
$expiredTargets  = []; 

foreach ($users as $targetCandidate) {
    $requestFile = $requestDir . $targetCandidate . '.json';
    $req = load_request_json($requestFile);
    if (!$req) continue;

    $initiator = $req['initiator'];
    $age        = request_age_seconds($req);
    $sharesCount = request_share_count($req);
    $triggered   = request_is_triggered($req, $t_required);
    
    if ($triggered) {
        $triggeredTargets[$targetCandidate] = true;
        $success .= '[' . h($initiator) . '] ' . h($targetCandidate) . '<br>';
    } else {
        if ($age <= $requestTTL) {
            $activeTargets[$targetCandidate] = true;
            $infoMessage .= '[' . h($initiator) . '] ' . h($targetCandidate) . " ({$sharesCount} / {$t_required})<br>";
        } else {
            $expiredTargets[$targetCandidate] = true;
            $infoMessage .= '[' . h($initiator) . '] ' . h($targetCandidate) . '<br>';
        }
    }
}

// Handle submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $target = $_POST['target_user'] ?? '';
    $forceReset = isset($_POST['force_reset']) && $_POST['force_reset'] === '1';

    if (!in_array($target, $users, true)) {
        $error .= h(tr('request.invalid_target')) . '<br>';
    } elseif (!isset($_SESSION['my_shares'][$target])) {
        $error .= h(tr('request.share_missing')) . '<br>';
    } else {
        $requestFile = request_file_path($target);
        $now = time();

        // Load (no TTL deletion)
        $req = load_request_json($requestFile);
        $age         = $req ? request_age_seconds($req) : PHP_INT_MAX;
        $sharesCount = $req ? request_share_count($req) : 0;
        $isTriggered = $req ? request_is_triggered($req, $t_required) : false;
        $isActive    = $req ? request_is_active($req, $requestTTL, $t_required) : false;

        // If active and not forced, do NOT reset; show info and return
        if ($isActive && !$forceReset) {
            $infoMessage .= "「{$target}」には有効な開示リクエストが進行中です。<br>"
                         .  "再リクエストする場合は、確認ダイアログでリセットを承認してください。<br>";
        } else {
            // Create fresh if: (no file) OR (expired) OR (forced reset), else reuse (triggered)
            $createdFreshRequest = false;
            if (!$req || ($req && !$isTriggered && $age > $requestTTL) || ($isActive && $forceReset)) {
                $req = [
                    'target'       => $target,
                    'initiator'    => $username,
                    'requested_at' => $now,
                    'created_at'   => $now,
                    'approvals'    => [],
                    'shares'       => [],
                ];
                $sharesCount = 0;
                $isTriggered = false;
                $createdFreshRequest = true;
            }

            if ($isTriggered) {
                // Already viewable
                $success .= "「{$target}」の開示リクエストはすでに成立しています。ダッシュボードから閲覧できます。<br>";
            } else {
                // Record initiator's approval/share if missing
                if (!isset($req['approvals'][$username])) {
                    $req['approvals'][$username] = ['time' => $now];
                }
                if (!isset($req['shares'][$username])) {
                    $raw = (string)$_SESSION['my_shares'][$target];
                    $req['shares'][$username] = pack_request_share($raw);
                }

                // Threshold check
                $sharesCount = request_share_count($req);
                if ($sharesCount >= $t_required) {
                    $req['triggered'] = true;
                    $isTriggered = true;
                }

                if ($createdFreshRequest) {
                    $targetUserData = load_user($target);
                    if ($targetUserData !== false) {
                        $targetEmail = user_email($targetUserData, '');
                        if ($targetEmail !== '') {
                            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
                            $basePath = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
                            $dashboardUrl = "{$scheme}://{$host}{$basePath}/dashboard.php";
                            $body = tr('request.target_notice_body', ['target' => $target, 'username' => $username], system_default_lang());
                            $body = str_replace('__URL__', $dashboardUrl, $body);
                            $body .= "\n\n" . tr('mailer.no_reply', [], system_default_lang()) . "\n" . SYSTEM_NAME;
                            mail_auth_send_email(
                                $targetEmail,
                                tr('request.target_notice_subject', ['target' => $target], system_default_lang()),
                                $body
                            );
                        }
                    }
                }

                // Send approval emails to all except target and already-approved
                foreach ($users as $other) {
                    if ($other === $target) continue;
                    if (isset($req['approvals'][$other])) continue;

                    $ud = load_user($other);
                    if ($ud === false) continue;
                    $email = user_email($ud, '');
                    if (!$email) continue;

                    auto_mail_send([
                        'token_data' => [
                            'type'     => 'approval',
                            'approver' => $other,
                            'target'   => $target,
                        ],
                        'expires'     => $requestTTL,
                        'recipient'   => $email,
                        'target_file' => 'request_approve.php',
                        'subject'     => tr('request.approval_subject', ['target' => $target], system_default_lang()),
                        'body'        => tr('request.approval_body', ['approver' => $other, 'username' => $username, 'target' => $target], system_default_lang()),
                    ]);
                }

                // Persist
                if (save_request_json_atomic($requestFile, $req)) {
                    if ($isTriggered) {
                        $success .= "「{$target}」の開示リクエストが成立しました。ダッシュボードから閲覧できます。<br>";
                    } else {
                        $success .= "「{$target}」の開示リクエストを作成/更新し、承認依頼を送信しました。現在 {$sharesCount} / {$t_required} 人承認。<br>";
                    }
                } else {
                    $error .= "リクエストファイルの保存に失敗しました。<br>";
                }
            }
        }
    }
}

// Prepare JS map for active targets (used by confirm dialog)
$activeMap = array_fill_keys(array_keys($activeTargets), true);
?>
<!DOCTYPE html>
<html lang="<?= h(current_lang()) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h(tr('request.title')) ?></title>
    <link href="assets/css/basic-style.css" rel="stylesheet">
</head>
<body>
<?php render_language_switcher(); ?>
<div class="container">
    <h2><?= h(tr('request.heading')) ?></h2>

    <?php if ($success): ?><div class="message"><?= $success ?></div><?php endif; ?>
    <?php if ($infoMessage): ?><div class="info"><?= $infoMessage ?></div><?php endif; ?>
    <?php if ($error): ?><div class="error"><?= $error ?></div><?php endif; ?>

    <form method="POST" class="form" id="req-form">
        <label class="form-label"><?= h(tr('request.choose_target')) ?></label><br>
        <?php foreach ($users as $u): ?>
            <label>
                <input type="radio" name="target_user" value="<?= h($u) ?>" required>
                <?= h($u) ?>
                <?php if (isset($triggeredTargets[$u])): ?>
                    <span class="muted"><?= h(tr('request.status.triggered')) ?></span>
                <?php elseif (isset($activeTargets[$u])): ?>
                    <span class="muted"><?= h(tr('request.status.active')) ?></span>
                <?php elseif (isset($expiredTargets[$u])): ?>
                    <span class="muted"><?= h(tr('request.status.expired')) ?></span>
                <?php endif; ?>
            </label><br>
        <?php endforeach; ?>

        <input type="hidden" name="force_reset" id="force-reset" value="0">

        <ul class="menu">
            <li><button type="submit" class="menu-link" id="btn-submit"><?= h(tr('request.submit')) ?></button></li>
            <li><a href="dashboard.php" class="menu-link"><?= h(tr('nav.back_dashboard')) ?></a></li>
        </ul>
    </form>
</div>

<script>
// English comments only
(function () {
  var form = document.getElementById('req-form');
  var forceField = document.getElementById('force-reset');
  var activeMap = <?=
    json_encode($activeMap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  ?>;

  function getSelectedTarget() {
    var radios = form.querySelectorAll('input[name="target_user"]');
    for (var i=0; i<radios.length; i++) {
      if (radios[i].checked) return radios[i].value;
    }
    return null;
  }

  form.addEventListener('submit', function (ev) {
    var target = getSelectedTarget();
    if (!target) return; // HTML5 required will catch this

    // If an active request exists for the selected target, confirm reset
    if (activeMap && activeMap[target]) {
      var ok = window.confirm(
        <?= json_encode(tr('request.active_confirm')) ?>
      );
      if (!ok) {
        ev.preventDefault();
        return;
      }
      forceField.value = "1"; // server will reset
    } else {
      // No active request; ensure we are not forcing reset
      forceField.value = "0";
    }
  });
})();
</script>

<style>
/* English comments only */
.muted { opacity:.7; font-size: 12px; margin-left: 4px; }
</style>
</body>
</html>
