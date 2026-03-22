<?php
// chg_mail_confirm.php (email change confirmation page)
require_once __DIR__ . '/app/support/session.php';
require_login();
require_once __DIR__ . '/app/support/mail_auth.php';
require_once __DIR__ . '/app/support/users.php';
require_once __DIR__ . '/app/support/page.php';

$token = $_GET['token'] ?? '';
$error = '';
$message = '';

if (!$token) {
    $error = tr('mail_confirm.invalid_missing');
} else {
    $data = mail_auth_validate_token($token);

    if ($data === null) {
        $error = tr('mail_confirm.invalid_expired');
    } elseif ($data['username'] !== $_SESSION['username']) {
        $error = tr('mail_confirm.user_mismatch');
    } else {
        // Update user's email address
        $userData = load_user($data['username']);
        if ($userData === false) {
            $error = tr('mail_confirm.user_not_found');
        } else {
            $userData['email'] = $data['new_email'];
            if (!save_user($data['username'], $userData)) {
                $error = tr('mail_confirm.update_failed');
            } else {
                mail_auth_invalidate_token($token);

                $message = tr('mail_confirm.updated');
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="<?= h(current_lang()) ?>">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title><?= h(tr('mail_confirm.title')) ?></title>
<link href="assets/css/basic-style.css" rel="stylesheet" />
</head>
<body>
<?php render_language_switcher(); ?>

<div class="container">
<h2><?= h(tr('mail_confirm.heading')) ?></h2>
<?php if ($error): ?>
    <div class="error"><?= h($error) ?></div>
<?php else: ?>
    <div class="message"><?= h($message) ?></div>
<?php endif; ?>

<ul class="menu">
    <li><a href="dashboard.php" class="menu-link"><?= h(tr('nav.back_dashboard')) ?></a></li>
</ul>
</div>

</body>
</html>
