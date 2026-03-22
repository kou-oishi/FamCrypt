<?php
// index.php — login page
require_once __DIR__ . '/app/support/session.php';
require_once __DIR__ . '/app/support/config.php';
require_once __DIR__ . '/app/support/mail_auth.php';
require_once __DIR__ . '/app/support/users.php';
require_once __DIR__ . '/app/support/page.php';

$systemName = SYSTEM_NAME;

$error = '';
$message = '';

// Message after password reset
if (isset($_GET['msg']) && $_GET['msg'] === 'passwd_changed') {
    $message = tr('login.password_changed');
}

// Handle POST (login attempt)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    $userData = load_user($username);
    if ($userData === false) {
        $error = tr('login.user_not_found');
    } else {
        if (!password_verify($password, $userData['password_hash'])) {
            $error = tr('login.password_incorrect');
        } else {
            if (USE_URL_AUTH) {
                try {
                    $success = auto_mail_send([
                        'token_data'  => [
                            'username' => $username,
                            'password' => $password
                        ],
                        'expires'     => 600, // Expire in 10 mins
                        'recipient'   => $userData['email'],
                        'target_file' => 'login_token.php',
                        'subject'     => tr('login.mail_subject', [], system_default_lang()),
                        'body'        => tr('login.mail_body', ['username' => $username, 'system_name' => $systemName], system_default_lang()),
                    ]);

                    if ($success) {
                        $message = tr('login.mail_sent');
                    } else {
                        $error = tr('login.mail_failed');
                    }
                } catch (Exception $e) {
                    $error = tr('login.generic_error');
                }
            } else {
                // Direct login without email confirmation
                if (login($username, $password)) {
                    $redirect = $_SESSION['after_login_redirect'] ?? 'dashboard.php';
                    unset($_SESSION['after_login_redirect']);
                    header("Location: $redirect");
                    exit();
                } else {
                    $error = tr('login.failed');
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="<?= h(current_lang()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h(tr('login.page_title')) ?> - <?= h($systemName) ?></title>
<link href="assets/css/basic-style.css" rel="stylesheet">
</head>
<body>
<?php render_language_switcher(); ?>

<div class="container">
    <h2><?= h(tr('login.heading')) ?></h2>

    <?php if (!empty($message)): ?>
        <div class="message"><?= h($message) ?></div>
    <?php endif; ?>
    <?php if (!empty($error)): ?>
        <div class="error"><?= h($error) ?></div>
    <?php endif; ?>

    <form method="POST" class="form">
        <label for="username" class="form-label"><?= h(tr('login.username')) ?></label>
        <input id="username" name="username" type="text" class="form-input" required>

        <label for="password" class="form-label"><?= h(tr('login.password')) ?></label>
        <input id="password" name="password" type="password" class="form-input" required>

        <ul class="menu">
            <li><button type="submit" class="menu-link"><?= h(tr('login.submit')) ?></button></li>
        </ul>
    </form>
</div>

</body>
</html>
