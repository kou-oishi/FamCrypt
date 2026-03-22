<?php
// chg_mail.php (email change request page)
require_once __DIR__ . '/app/support/session.php';
require_login();
require_once __DIR__ . '/app/support/mail_auth.php';
require_once __DIR__ . '/app/support/users.php';
require_once __DIR__ . '/app/support/page.php';

$username = $_SESSION['username'];
$userData = load_user($username);
if ($userData === false) {
    abort_with_status_page(404, tr('mail_change.page_title'), tr('mail_confirm.user_not_found'));
}
$email = user_email($userData);

$error = '';
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newEmail = trim($_POST['new_email'] ?? '');

    if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
        $error = tr('mail_change.invalid_email');
    } elseif ($newEmail === $userData['email']) {
        $error = tr('mail_change.same_email');
    } else {
        try {
            // Use auto_mail_send to generate token, build URL, send mail
            $success = auto_mail_send([
                'token_data'  => [
                    'username'   => $username,
                    'new_email'  => $newEmail
                ],
                'expires'     => 3600,  // 1 hour expiration
                'recipient'   => $newEmail,
                'target_file' => 'chg_mail_confirm.php',
                'subject'     => tr('mail_change.mail_subject', [], system_default_lang()),
                'body'        => tr('mail_change.mail_body', ['username' => $username], system_default_lang()),
            ]);

            if ($success) {
                $message = tr('mail_change.sent', ['email' => $newEmail]);
            } else {
                $error = tr('mail_change.send_failed');
            }
        } catch (Exception $e) {
            $error = $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="<?= h(current_lang()) ?>">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title><?= h(tr('mail_change.page_title')) ?> - <?= h($username) ?></title>
<link href="assets/css/basic-style.css" rel="stylesheet" />
</head>
<body>
<?php render_language_switcher(); ?>

<div class="container">
    <h2><?= h(tr('mail_change.heading', ['username' => $username])) ?></h2>
    <p class="email"><?= h(tr('mail_change.current_email', ['email' => $email])) ?></p>
    
    <?php if ($error): ?>
        <div class="error"><?= h($error) ?></div>
    <?php endif; ?>
    <?php if ($message): ?>
        <div class="message"><?= h($message) ?></div>
    <?php endif; ?>

    <form method="POST" class="form">
        <label for="new_email" class="form-label"><?= h(tr('mail_change.new_email')) ?></label>
        <input id="new_email" type="email" name="new_email" class="form-input" required>

        <ul class="menu">
            <li><button type="submit" class="menu-link"><?= h(tr('mail_change.submit')) ?></button></li>
            <li><a href="dashboard.php" class="menu-link"><?= h(tr('nav.back_dashboard')) ?></a></li>
        </ul>
    </form>
</div>

</body>
</html>
