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

// Scan all request files: tmps/request/{target}.json
$viewableTargets = [];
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
</style>
</head>
<body>
<?php render_language_switcher(); ?>
<div class="container">
    <h2><?= h(tr('dashboard.heading', ['username' => $username])) ?></h2>
    <p class="email"><?= h(tr('dashboard.email', ['email' => $email])) ?></p>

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
</div>
</body>
</html>
