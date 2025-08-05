<?php
// chg_mail.php (email change request page)
require_once 'session.php';
require_login();
require_once 'mail_auth.php';

$username = $_SESSION['username'];
$userFile = __DIR__ . "/users/{$username}.json";

if (!file_exists($userFile)) {
    die("User data not found.");
}

$userData = json_decode(file_get_contents($userFile), true);

$error = '';
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newEmail = trim($_POST['new_email'] ?? '');

    if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
        $error = "Invalid email address.";
    } elseif ($newEmail === $userData['email']) {
        $error = "New email is same as current email.";
    } else {
        // Generate token and save token data
        $token = mail_auth_generate_token([
            'username' => $username,
            'new_email' => $newEmail,
        ]);

        // Generate confirmation URL
        // Get current host and scheme (http or https)
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https" : "http";
        $host = $_SERVER['HTTP_HOST'];  // includes domain and port if any
        $basePath = dirname($_SERVER['SCRIPT_NAME']); // path like "/secure" if placed under subdir
        
        // Generate confirmation URL
        $confirmUrl = "{$scheme}://{$host}{$basePath}/chg_mail_confirm.php?token=$token";

        $subject = "Confirm your email change request";
        $messageBody = <<<EOD
Hello {$username},

You requested to change your email address for your account.

Please click the link below to confirm this change:

$confirmUrl

If you did not request this change, please ignore this email.

Regards,
SecureStore Team
EOD;

        // Send confirmation email
        if (mail_auth_send_email($newEmail, $subject, $messageBody)) {
            $message = "Confirmation email sent to $newEmail. Please check your inbox.";
        } else {
            $error = "Failed to send confirmation email. Please try again later.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<title>Change Email Address - <?=htmlspecialchars($username)?></title>
<link href="assets/css/basic-style.css" rel="stylesheet" />
</head>
<body>

<div class="container">
    <h2>Change Email Address for <?=htmlspecialchars($username)?></h2>

    <?php if ($error): ?>
        <div class="error"><?=htmlspecialchars($error)?></div>
    <?php endif; ?>
    <?php if ($message): ?>
        <div class="message"><?=htmlspecialchars($message)?></div>
    <?php endif; ?>

    <form method="POST" class="form">
        <label for="new_email" class="form-label">New Email</label>
        <input id="new_email" type="email" name="new_email" class="form-input" required>

        <ul class="menu">
            <li><button type="submit" class="menu-link">Send Confirmation Email</button></li>
        </ul>
    </form>

    <p><a href="dashboard.php" class="back-link">Back to Dashboard</a></p>
</div>

</body>
</html>

