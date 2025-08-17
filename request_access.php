<?php
// request_access.php — Create/update a disclosure request with reset-confirm UX.
// Policy:
// - One request file per target: tmps/request/{target}.json
// - Shares are stored as URL-safe base64 via pack_request_share()
// - If an active (not expired) request already exists for the selected target,
//   the UI shows a JS confirm() to reset (drop approvals) or cancel submission.
// - Do NOT delete by TTL here; Dashboard will handle expiry display later.
// - Comments in English only.

require_once 'session.php';
require_login();

require_once 'config_utils.php';
require_once 'mail_auth.php';
require_once 'request_utils.php';

$username    = $_SESSION['username'];
$userDir     = __DIR__ . '/users/';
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
    $created   = (int)($req['created_at'] ?? 0);
    $age       = ($created > 0) ? (time() - $created) : PHP_INT_MAX;

    $sharesCount = isset($req['shares']) && is_array($req['shares']) ? count($req['shares']) : 0;
    $triggered   = !empty($req['triggered']) || ($sharesCount >= $t_required);
    
    if ($triggered) {
        $triggeredTargets[$targetCandidate] = true;
        $success .= "「{$initiator}」による「{$targetCandidate}」の開示リクエストは成立済みです。ダッシュボードから閲覧できます。<br>";
    } else {
        if ($age <= $requestTTL) {
            $activeTargets[$targetCandidate] = true;
            $infoMessage .= "「{$initiator}」による「{$targetCandidate}」の開示リクエスト進行中（承認が最低限必要な{$t_required}人中、{$sharesCount}人が承認済み。）。<br>";
        } else {
            $expiredTargets[$targetCandidate] = true;
            $infoMessage .= "「{$initiator}」による「{$targetCandidate}」の過去の開示リクエストは有効期限切れです（再申請でリセット）。<br>";
        }
    }
}

// Handle submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $target = $_POST['target_user'] ?? '';
    $forceReset = isset($_POST['force_reset']) && $_POST['force_reset'] === '1';

    if (!in_array($target, $users, true)) {
        $error .= '無効な対象ユーザーが選択されました。<br>';
    } elseif (!isset($_SESSION['my_shares'][$target])) {
        $error .= '対象ユーザーの share がセッションにありません。再ログインしてください。<br>';
    } else {
        $requestFile = $requestDir . $target . '.json';
        $now = time();

        // Load (no TTL deletion)
        $req = load_request_json($requestFile);
        $created = (int)($req['created_at'] ?? 0);
        $age     = ($created > 0) ? (time() - $created) : PHP_INT_MAX;

        $sharesCount = isset($req['shares']) && is_array($req['shares']) ? count($req['shares']) : 0;
        $isTriggered = !empty($req['triggered']) || ($sharesCount >= $t_required);
        $isActive    = !$isTriggered && ($req && $age <= $requestTTL);

        // If active and not forced, do NOT reset; show info and return
        if ($isActive && !$forceReset) {
            $infoMessage .= "「{$target}」には有効な開示リクエストが進行中です。<br>"
                         .  "再リクエストする場合は、確認ダイアログでリセットを承認してください。<br>";
        } else {
            // Create fresh if: (no file) OR (expired) OR (forced reset), else reuse (triggered)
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
                $sharesCount = count($req['shares']);
                if ($sharesCount >= $t_required) {
                    $req['triggered'] = true;
                    $isTriggered = true;
                }

                // Send approval emails to all except target and already-approved
                foreach ($users as $other) {
                    if ($other === $target) continue;
                    if (isset($req['approvals'][$other])) continue;

                    $udPath = $userDir . $other . '.json';
                    if (!file_exists($udPath)) continue;
                    $ud = json_decode(file_get_contents($udPath), true);
                    $email = $ud['email'] ?? '';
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
                        'subject'     => "[" . SYSTEM_NAME . "] 「{$target}」さんの情報開示の承認依頼",
                        'body'        => <<<EOD
{$other}さん、

{$username}さんによって、{$target}さんのデータ開示の承認依頼が来ました。
以下のリンクをクリックしてログインを完了することで、承認したことになります。
承認しない場合は、無視してください。

__URL__

このメールに心当たりがない場合は無視してください。
EOD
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
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <title>情報開示リクエスト</title>
    <link href="assets/css/basic-style.css" rel="stylesheet">
</head>
<body>
<div class="container">
    <h2>情報開示をリクエストする</h2>

    <?php if ($success): ?><div class="message"><?= $success ?></div><?php endif; ?>
    <?php if ($infoMessage): ?><div class="info"><?= $infoMessage ?></div><?php endif; ?>
    <?php if ($error): ?><div class="error"><?= $error ?></div><?php endif; ?>

    <form method="POST" class="form" id="req-form">
        <label class="form-label">対象ユーザーを選択：</label><br>
        <?php foreach ($users as $u): ?>
            <label>
                <input type="radio" name="target_user" value="<?= htmlspecialchars($u) ?>" required>
                <?= htmlspecialchars($u) ?>
                <?php if (isset($triggeredTargets[$u])): ?>
                    <span class="muted">（成立済み）</span>
                <?php elseif (isset($activeTargets[$u])): ?>
                    <span class="muted">（進行中）</span>
                <?php elseif (isset($expiredTargets[$u])): ?>
                    <span class="muted">（期限切れ）</span>
                <?php endif; ?>
            </label><br>
        <?php endforeach; ?>

        <input type="hidden" name="force_reset" id="force-reset" value="0">

        <ul class="menu">
            <li><button type="submit" class="menu-link" id="btn-submit">リクエスト送信</button></li>
            <li><a href="dashboard.php" class="menu-link">ダッシュボードに戻る</a></li>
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
        "選択した対象には有効な開示リクエストが進行中です。\n" +
        "これをリセットして最初からやり直しますか？\n\n" +
        "※ リセットすると既に集まっている承認は失われます。"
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
