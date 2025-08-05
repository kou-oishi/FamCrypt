<?php
require_once 'session.php';
require_login();

$username = $_SESSION['username'];
$userFile = __DIR__ . "/users/{$username}.json";
$email = 'Unknown';

if (file_exists($userFile)) {
    $userData = json_decode(file_get_contents($userFile), true);
    if (!empty($userData['email'])) {
        $email = $userData['email'];
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<title>Dashboard</title>
<link href="assets/css/basic-style.css" rel="stylesheet">
</head>
<body>

<div class="container">
    <h2>Welcome, <?=htmlspecialchars($username)?></h2>
    <p class="email">Email: <?=htmlspecialchars($email)?></p>

    <ul class="menu">
        <li><a href="edit.php">Edit Secure Data</a></li>
        <li><a href="chg_passwd.php">Change Password</a></li>
        <li><a href="chg_mail.php">Change Email Address</a></li>    
        <li><a href="logout.php">Logout</a></li>
    </ul>
</div>

</body>
</html>

