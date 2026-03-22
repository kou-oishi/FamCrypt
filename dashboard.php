<?php
// dashboard.php — Show actions and any viewable targets whose request reached threshold
require_once __DIR__ . '/app/support/session.php';
require_login();

require_once __DIR__ . '/app/support/config.php';
require_once __DIR__ . '/app/support/requests.php';
require_once __DIR__ . '/app/support/users.php';
require_once __DIR__ . '/app/support/page.php';

$username     = $_SESSION['username'];
$userData     = load_user($username);
$email        = $userData !== false ? user_email($userData) : '不明';
$REQUEST_TTL  = 86400; // 1 day
$t_required   = get_share_t() ?? 2;
$message      = '';
$error        = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['request_action'] ?? '';
    $target = $_POST['target'] ?? '';

    if ($target !== $username) {
        $error = tr('dashboard.manage.invalid_target');
    } else {
        $req = load_request_json(request_file_path($target));
        if (!$req) {
            $error = tr('dashboard.manage.not_found');
        } elseif (($req['target'] ?? '') !== $username) {
            $error = tr('dashboard.manage.invalid_target');
        } elseif ($action === 'cancel_request') {
            if (request_is_triggered($req, $t_required)) {
                $error = tr('dashboard.manage.cancel_not_available');
            } elseif (delete_request_file($target)) {
                $message = tr('dashboard.manage.cancelled');
            } else {
                $error = tr('dashboard.manage.delete_failed');
            }
        } elseif ($action === 'close_disclosure') {
            if (!request_is_triggered($req, $t_required)) {
                $error = tr('dashboard.manage.close_not_available');
            } elseif (delete_request_file($target)) {
                $message = tr('dashboard.manage.closed');
            } else {
                $error = tr('dashboard.manage.delete_failed');
            }
        }
    }
}

// Scan all request files: tmps/request/{target}.json
$viewableTargets = [];
$incomingRequests = [];
$requestDir = request_dir();
if (is_dir($requestDir)) {
    foreach (glob($requestDir . '*.json') as $file) {
        $req = load_request_json($file);
        if (!$req) continue;

        $target = $req['target'] ?? null;
        if (!$target || request_age_seconds($req) === PHP_INT_MAX) continue;

        // TTL check
        if (request_age_seconds($req) > $REQUEST_TTL) {
            @unlink($file);
            continue;
        }

        if ($target === $username) {
            $incomingRequests[] = [
                'target' => $target,
                'initiator' => (string)($req['initiator'] ?? ''),
                'share_count' => request_share_count($req),
                'triggered' => request_is_triggered($req, $t_required),
            ];
        }

        if (request_is_triggered($req, $t_required)) {
            // Everyone can view once triggered
            $viewableTargets[] = $target;
        }
    }
    // De-dup
    $viewableTargets = array_values(array_unique($viewableTargets));
}
?>
<!DOCTYPE html>
<html lang="<?= h(current_lang()) ?>">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title><?= h(tr('dashboard.page_title')) ?></title>
<link href="assets/css/basic-style.css" rel="stylesheet">
<style>
.view-button {
    background-color: #28a745;
    margin: 0.5rem 0;
}
.view-button:hover { background-color: #218838; }
.danger-button {
    background-color: #c0392b;
    margin: 0.35rem 0;
}
.danger-button:hover { background-color: #a93226; }
.section-title {
    margin-top: 1.5rem;
    margin-bottom: 0.5rem;
}
.request-card {
    margin: 0.75rem 0 1rem;
    padding: 0.9rem 1rem;
    border-radius: 12px;
    background: rgba(255, 255, 255, 0.7);
    border: 1px solid rgba(15, 23, 42, 0.08);
}
.request-card p {
    margin: 0.25rem 0;
}
</style>
</head>
<body>
<?php render_language_switcher(); ?>
<div class="container">
    <h2><?= h(tr('dashboard.heading', ['username' => $username])) ?></h2>
    <p class="email"><?= h(tr('dashboard.email', ['email' => $email])) ?></p>
    <?php if ($message !== ''): ?><div class="message"><?= h($message) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="error"><?= h($error) ?></div><?php endif; ?>

    <ul class="menu">
        <li><a href="edit.php"><?= h(tr('dashboard.edit')) ?></a></li>
        <li><a href="chg_passwd.php"><?= h(tr('dashboard.change_password')) ?></a></li>
        <li><a href="chg_mail.php"><?= h(tr('dashboard.change_email')) ?></a></li>
        <li><a href="request_access.php"><?= h(tr('dashboard.request_access')) ?></a></li>

        <?php if (!empty($viewableTargets)): ?>
            <br>
            <?php foreach ($viewableTargets as $t): ?>
                <li>
                    <form method="GET" action="request_view.php" style="display:inline;">
                        <input type="hidden" name="target" value="<?= h($t) ?>">
                        <button type="submit" class="menu-link view-button">
                            <?= h(tr('dashboard.view_file', ['target' => $t])) ?>
                        </button>
                    </form>
                </li>
            <?php endforeach; ?>
            <br>
        <?php endif; ?>

        <li style="margin-top:1rem;"><a href="logout.php"><?= h(tr('dashboard.logout')) ?></a></li>
    </ul>

    <?php if (!empty($incomingRequests)): ?>
        <h3 class="section-title"><?= h(tr('dashboard.manage.heading')) ?></h3>
        <?php foreach ($incomingRequests as $incoming): ?>
            <div class="request-card">
                <p>
                    <?= h(tr(
                        $incoming['triggered'] ? 'dashboard.manage.triggered_summary' : 'dashboard.manage.pending_summary',
                        [
                            'initiator' => $incoming['initiator'] !== '' ? $incoming['initiator'] : tr('dashboard.email_unknown'),
                            'count' => (string)$incoming['share_count'],
                            'required' => (string)$t_required,
                        ]
                    )) ?>
                </p>
                <form method="POST">
                    <input type="hidden" name="target" value="<?= h($incoming['target']) ?>">
                    <input type="hidden" name="request_action" value="<?= h($incoming['triggered'] ? 'close_disclosure' : 'cancel_request') ?>">
                    <button type="submit" class="menu-link danger-button">
                        <?= h(tr($incoming['triggered'] ? 'dashboard.manage.close_button' : 'dashboard.manage.cancel_button')) ?>
                    </button>
                </form>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
</body>
</html>
