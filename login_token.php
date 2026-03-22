<?php
// login_token.php — confirm login via emailed token (modern flow)
// UI strings: Japanese; Comments: English only

require_once __DIR__ . '/app/support/session.php';
require_once __DIR__ . '/app/support/mail_auth.php';

$error = '';

// Read token from GET
$token = $_GET['token'] ?? '';
if (!$token) {
    $error = tr('login_token.missing');
} else {
    // Validate token (default 10 minutes)
    $data = mail_auth_validate_token($token);
    if (!$data || !isset($data['username'], $data['password'])) {
        $error = tr('login_token.invalid');
    } else {
        $username = (string)$data['username'];
        $password = (string)$data['password'];

        // Use the unified login() which:
        // - verifies password hash,
        // - decrypts RSA private key with password+salt,
        // - reconstructs K_data from self_shares (RSA),
        // - populates $_SESSION.
        if (login($username, $password)) {
            // Invalidate token after successful login to prevent reuse
            mail_auth_invalidate_token($token);

            // Redirect to next page
            $redirect = $_SESSION['after_login_redirect'] ?? 'dashboard.php';
            unset($_SESSION['after_login_redirect']);
            header("Location: {$redirect}");
            exit;
        } else {
            // Login failed due to password/K_data reconstruction, etc.
            $error = tr('login_token.failed');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="<?= h(current_lang()) ?>">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title><?= h(tr('login_token.title')) ?></title>
    <link href="assets/css/basic-style.css" rel="stylesheet" />
</head>
<body>
<?php render_language_switcher(); ?>
<div class="container">
    <h2><?= h(tr('login_token.heading')) ?></h2>
    <p class="error"><?= htmlspecialchars($error) ?></p>
    <p><a href="index.php" class="back-link"><?= h(tr('nav.back_login')) ?></a></p>
</div>
</body>
</html>
